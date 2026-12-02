<?php

namespace App\Services;

use App\Models\AmbienteEstudo;
use App\Models\Questao;
use App\Models\Topico;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SimuladoService
{
    public function __construct(
        private ApiService $api
    ) {}

    public function salvarTopicosRevisados(
        int $idMaterial,
        array $topicos,
        array $caminhosArquivos,
        array $idsMateriaisLote = []
    ): void {
        DB::transaction(function () use ($idMaterial, $topicos, $caminhosArquivos, $idsMateriaisLote) {
            $material = DB::table('tb_material')->where('id_material', $idMaterial)->firstOrFail();
            $idUsuario = AmbienteEstudo::findOrFail($material->id_ambiente)->id_usuario;
            $topicosPorId = [];

            foreach ($topicos as $t) {
                $nome = mb_substr(trim($t['nm_topico']), 0, 100);
                if ($nome === '') {
                    continue;
                }

                $topico = Topico::doUsuario($idUsuario)
                    ->whereRaw('LOWER(nm_topico) = ?', [mb_strtolower($nome)])
                    ->first() ?? Topico::firstOrCreate(
                        ['id_usuario' => $idUsuario, 'nm_topico' => $nome],
                        ['ds_descricao' => $t['ds_descricao'] ?? null]
                    );

                $topicosPorId[$topico->id_topico] = $topico->nm_topico;
            }

            if ($topicosPorId === []) {
                throw new Exception('Selecione pelo menos um tópico válido.');
            }

            if (count($topicosPorId) > 50) {
                throw new Exception('Selecione até 50 tópicos por revisão para que cada um possa receber uma questão.');
            }

            $idSimulado = $this->criarSimuladoComIA(
                idAmbiente: $material->id_ambiente,
                nmSimulado: 'Banco de Questões - ' . $material->nm_material,
                idsTopicos: array_keys($topicosPorId),
                caminhoArquivo: $caminhosArquivos,
                qtdQuestoes: min(50, count($topicosPorId) * 5)
            );

            $idsComQuestoes = DB::table('tb_questoes')
                ->where('id_simulado', $idSimulado)
                ->distinct()
                ->pluck('id_topico');
            $topicosSemQuestoes = array_diff_key($topicosPorId, array_flip($idsComQuestoes->all()));

            if ($topicosSemQuestoes !== []) {
                throw new Exception('Não foi possível obter questões para: ' . implode(', ', $topicosSemQuestoes) . '.');
            }

            DB::table('tb_material')
                ->where('id_ambiente', $material->id_ambiente)
                ->whereIn('id_material', [$idMaterial, ...$idsMateriaisLote])
                ->update(['fl_processamento' => true]);
        });
    }

    /**
     * RF006 / RNF005 / RNF006: Reaproveita questões únicas existentes no banco
     * e gera com IA apenas o que faltar (com fallback caso a API esteja indisponível).
     */
    public function criarSimuladoComIA(
        int $idAmbiente,
        string $nmSimulado,
        array $idsTopicos,
        string|array $caminhoArquivo,
        int $qtdQuestoes,
        ?array $distribuicao = null
    ): int {
        $idUsuario = AmbienteEstudo::findOrFail($idAmbiente)->id_usuario;
        $topicos = Topico::doUsuario($idUsuario)->whereKey($idsTopicos)->pluck('nm_topico', 'id_topico')->all();
        if ($topicos === [] || count($topicos) !== count(array_unique($idsTopicos))) {
            throw new Exception('Selecione apenas tópicos disponíveis na sua conta.');
        }

        $banco = Questao::visiveisPara($idUsuario)
            ->comAlternativasValidas()
            ->whereIn('id_topico', array_keys($topicos));

        $pendentes = $distribuicao ?? [];
        $reaproveitadas = collect();

        if ($distribuicao === null) {
            $reaproveitadas = $this->selecionarQuestoes($banco, $qtdQuestoes);
        } else {
            foreach ($distribuicao as $idTopico => $quantidade) {
                if ($quantidade === 0) {
                    continue;
                }

                $doTopico = $this->selecionarQuestoes(
                    (clone $banco)->where('id_topico', $idTopico)
                        ->whereNotIn('ds_enunciado', $reaproveitadas->pluck('ds_enunciado')),
                    $quantidade
                );
                $reaproveitadas = $reaproveitadas->concat($doTopico);
                $pendentes[$idTopico] -= $doTopico->count();
            }
        }

        $faltam = $qtdQuestoes - $reaproveitadas->count();
        $geradas = [];
        if ($faltam > 0) {
            $topicosParaIA = $distribuicao === null ? $topicos : array_intersect_key($topicos, array_filter($pendentes));
            $nomes = array_values($topicosParaIA);
            $metas = [];
            $idsPorNome = [];
            foreach ($topicosParaIA as $idTopico => $nome) {
                $idsPorNome[mb_strtolower(trim($nome))] = $idTopico;
                if ($distribuicao !== null) {
                    $metas[$nome] = $pendentes[$idTopico];
                }
            }

            try {
                $resposta = $metas === []
                    ? $this->api->gerarQuestoes($caminhoArquivo, $nomes, $faltam)
                    : $this->api->gerarQuestoes($caminhoArquivo, $nomes, $faltam, $metas);
            } catch (Exception $erro) {
                if ($reaproveitadas->isEmpty()) {
                    throw new Exception('A IA está indisponível e não há questões salvas para os tópicos selecionados. '.$erro->getMessage(), previous: $erro);
                }
                if ($distribuicao !== null) {
                    throw new Exception('Não foi possível completar a distribuição por tópico. '.$erro->getMessage(), previous: $erro);
                }

                Log::warning('Simulado gerado com questões do banco após falha na geração.', ['motivo' => $erro->getMessage()]);
                $resposta = [];
            }

            $enunciados = $reaproveitadas->pluck('ds_enunciado')->all();
            foreach ($resposta as $questao) {
                if (count($geradas) === $faltam) {
                    break;
                }
                if (!$this->questaoGeradaValida($questao)) {
                    continue;
                }

                $idTopico = $idsPorNome[mb_strtolower(trim($questao['nm_topico']))] ?? null;
                $enunciado = trim($questao['ds_enunciado']);
                if ($idTopico === null || in_array($enunciado, $enunciados, true)
                    || ($distribuicao !== null && $pendentes[$idTopico] === 0)) {
                    continue;
                }

                $geradas[] = [...$questao, 'id_topico' => $idTopico, 'ds_enunciado' => $enunciado];
                $enunciados[] = $enunciado;
                if ($distribuicao !== null) {
                    $pendentes[$idTopico]--;
                }
            }
        }

        if ($distribuicao !== null && array_sum($pendentes) > 0) {
            $resumo = [];
            foreach (array_filter($pendentes) as $idTopico => $quantidade) {
                $resumo[] = $topicos[$idTopico].' ('.$quantidade.')';
            }
            throw new Exception('Faltaram questões para completar a distribuição: '.implode(', ', $resumo).'.');
        }

        $totalReal = $reaproveitadas->count() + count($geradas);
        if ($totalReal === 0) {
            throw new Exception('A geração não retornou nenhuma questão válida para os tópicos selecionados.');
        }

        // 3. Salva o simulado, replica as questões reaproveitadas e insere as novas geradas pela IA
        return DB::transaction(function () use (
            $idAmbiente,
            $nmSimulado,
            $reaproveitadas,
            $geradas,
            $totalReal
        ) {
            $idSimulado = DB::table('tb_simulado')->insertGetId([
                'id_ambiente' => $idAmbiente,
                'nm_simulado' => mb_substr(trim($nmSimulado), 0, 100),
                'qtd_questoes' => $totalReal,
            ]);

            foreach ($reaproveitadas->pluck('id_topico')->merge(array_column($geradas, 'id_topico'))->unique() as $idTopico) {
                DB::table('tb_simulado_topico')->insert([
                    'id_simulado' => $idSimulado,
                    'id_topico' => $idTopico,
                ]);
            }

            // Reaproveita questões do banco vinculando-as ao novo simulado
            foreach ($reaproveitadas as $qExistente) {
                $novoIdQuestao = DB::table('tb_questoes')->insertGetId([
                    'id_simulado' => $idSimulado,
                    'ds_enunciado' => $qExistente->ds_enunciado,
                    'id_topico' => $qExistente->id_topico,
                    'nu_peso' => $qExistente->nu_peso,
                ]);

                $alternativasOriginais = DB::table('tb_alternativas')
                    ->where('id_questao', $qExistente->id_questao)
                    ->get()
                    ->shuffle();

                foreach ($alternativasOriginais as $altOrig) {
                    DB::table('tb_alternativas')->insert([
                        'id_questao' => $novoIdQuestao,
                        'ds_alternativa' => $altOrig->ds_alternativa,
                        'fl_correta' => (bool) $altOrig->fl_correta,
                    ]);
                }
            }

            // Insere as questões inéditas geradas pela IA
            foreach ($geradas as $q) {
                $peso = max(1, min(3, (int) ($q['nu_peso'] ?? 1)));

                $idQuestao = DB::table('tb_questoes')->insertGetId([
                    'id_simulado' => $idSimulado,
                    'ds_enunciado' => $q['ds_enunciado'],
                    'id_topico' => $q['id_topico'],
                    'nu_peso' => $peso,
                ]);

                $temCorreta = false;
                foreach ($q['alternativas'] as $index => $alt) {
                    $correta = (bool) $alt['fl_correta'] && !$temCorreta;
                    if ($correta) {
                        $temCorreta = true;
                    }

                    if (!$temCorreta && $index === array_key_last($q['alternativas'])) {
                        $correta = true;
                    }

                    DB::table('tb_alternativas')->insert([
                        'id_questao' => $idQuestao,
                        'ds_alternativa' => $alt['ds_alternativa'],
                        'fl_correta' => $correta,
                    ]);
                }
            }

            return $idSimulado;
        });
    }

    private function selecionarQuestoes(Builder $banco, int $quantidade): Collection
    {
        $ids = $banco->selectRaw('MIN(id_questao) as id_questao')->groupBy('ds_enunciado')->toBase();

        return DB::table('tb_questoes')
            ->whereIn('id_questao', $ids)
            ->inRandomOrder()
            ->limit($quantidade)
            ->get();
    }

    private function questaoGeradaValida(mixed $questao): bool
    {
        if (!is_array($questao)
            || !is_string($questao['nm_topico'] ?? null)
            || !is_string($questao['ds_enunciado'] ?? null)
            || trim($questao['ds_enunciado']) === ''
            || !is_array($questao['alternativas'] ?? null)
            || count($questao['alternativas']) < 2) {
            return false;
        }

        foreach ($questao['alternativas'] as $alternativa) {
            if (!is_array($alternativa)
                || !is_string($alternativa['ds_alternativa'] ?? null)
                || trim($alternativa['ds_alternativa']) === ''
                || !is_bool($alternativa['fl_correta'] ?? null)) {
                return false;
            }
        }

        return true;
    }
}
