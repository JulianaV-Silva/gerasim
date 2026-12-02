<?php

namespace App\Services;

use App\Models\AmbienteEstudo;
use App\Models\Questao;
use Exception;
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
            $topicosPorId = [];

            foreach ($topicos as $t) {
                $nome = mb_substr(trim($t['nm_topico']), 0, 100);
                if ($nome === '') {
                    continue;
                }

                $existe = DB::table('tb_topico')
                    ->whereRaw('LOWER(nm_topico) = ?', [mb_strtolower($nome)])
                    ->first();

                if ($existe) {
                    $idTopico = $existe->id_topico;
                } else {
                    $idTopico = DB::table('tb_topico')->insertGetId([
                        'nm_topico'    => $nome,
                        'ds_descricao' => $t['ds_descricao'] ?? '',
                    ]);
                }

                $topicosPorId[$idTopico] = $nome;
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
        int $qtdQuestoes
    ): int {
        $registrosTopicos = DB::table('tb_topico')
            ->whereIn('id_topico', $idsTopicos)
            ->get(['id_topico', 'nm_topico']);

        if ($registrosTopicos->isEmpty()) {
            throw new Exception("Nenhum tópico válido foi encontrado para gerar o simulado.");
        }

        // 1. Busca apenas 1 exemplar de cada enunciado distinto no banco para evitar questões duplicadas no mesmo simulado
        $idUsuario = AmbienteEstudo::findOrFail($idAmbiente)->id_usuario;
        $idsUnicosPorEnunciado = Questao::visiveisPara($idUsuario)
            ->selectRaw('MIN(id_questao) as id_questao')
            ->has('alternativas', '>=', 2)
            ->whereHas('alternativas', fn ($alternativas) => $alternativas->where('fl_correta', true))
            ->whereIn('id_topico', $idsTopicos)
            ->groupBy('ds_enunciado')
            ->toBase();

        $questoesReaproveitadas = DB::table('tb_questoes')
            ->whereIn('id_questao', $idsUnicosPorEnunciado)
            ->inRandomOrder()
            ->limit($qtdQuestoes)
            ->get();

        $qtdFaltante = max(0, $qtdQuestoes - $questoesReaproveitadas->count());

        // 2. Se ainda faltam questões, chama a IA apenas para a diferença (com fallback para RNF006)
        $questoesGeradas = [];
        $mapaTopicos = [];

        if ($qtdFaltante > 0) {
            $nomesTopicos = [];
            foreach ($registrosTopicos as $t) {
                $mapaTopicos[mb_strtolower(trim($t->nm_topico))] = $t->id_topico;
                $nomesTopicos[] = $t->nm_topico;
            }

            try {
                $questoesGeradas = array_filter(
                    $this->api->gerarQuestoes($caminhoArquivo, $nomesTopicos, $qtdFaltante),
                    fn ($questao) => $this->questaoGeradaValida($questao)
                );
            } catch (Exception $e) {
                // RNF006: Se a API falhar mas já houver questões no banco, segue com o que tem
                if ($questoesReaproveitadas->isEmpty()) {
                    throw new Exception("A IA está indisponível no momento e não há questões salvas para os tópicos selecionados. Detalhe: " . $e->getMessage());
                }

                Log::warning("Fallback RNF006 ativado ao gerar simulado: " . $e->getMessage());
            }
        }

        $totalReal = $questoesReaproveitadas->count() + count($questoesGeradas);
        if ($totalReal === 0) {
            throw new Exception('A geração não retornou nenhuma questão válida para os tópicos selecionados.');
        }

        // 3. Salva o simulado, replica as questões reaproveitadas e insere as novas geradas pela IA
        return DB::transaction(function () use (
            $idAmbiente,
            $nmSimulado,
            $idsTopicos,
            $questoesReaproveitadas,
            $questoesGeradas,
            $mapaTopicos,
            $totalReal
        ) {
            $idSimulado = DB::table('tb_simulado')->insertGetId([
                'id_ambiente' => $idAmbiente,
                'nm_simulado' => mb_substr(trim($nmSimulado), 0, 100),
                'qtd_questoes' => $totalReal,
            ]);

            foreach (array_unique($idsTopicos) as $idTopico) {
                DB::table('tb_simulado_topico')->insert([
                    'id_simulado' => $idSimulado,
                    'id_topico' => $idTopico,
                ]);
            }

            // Reaproveita questões do banco vinculando-as ao novo simulado
            foreach ($questoesReaproveitadas as $qExistente) {
                $novoIdQuestao = DB::table('tb_questoes')->insertGetId([
                    'id_simulado' => $idSimulado,
                    'ds_enunciado' => $qExistente->ds_enunciado,
                    'id_topico' => $qExistente->id_topico,
                    'nu_peso' => $qExistente->nu_peso,
                ]);

                // correção de suposto bug 
                $alternativasOriginais = DB::table('tb_alternativas')
                 ->where('id_questao', $qExistente->id_questao)
                 ->get()
                 ->shuffle();

                foreach ($alternativasOriginais as $altOrig) {
                 DB::table('tb_alternativas')->insert([
                     'id_questao'     => $novoIdQuestao,
                     'ds_alternativa' => $altOrig->ds_alternativa,
                     'fl_correta'     => (bool) $altOrig->fl_correta,
                 ]);
                }
            }

            // Insere as questões inéditas geradas pela IA
            foreach ($questoesGeradas as $q) {
                $chaveTopico = mb_strtolower(trim($q['nm_topico']));
                $idTopicoQuestao = $mapaTopicos[$chaveTopico] ?? $idsTopicos[0];
                $peso = max(1, min(3, (int) ($q['nu_peso'] ?? 1)));

                $idQuestao = DB::table('tb_questoes')->insertGetId([
                    'id_simulado' => $idSimulado,
                    'ds_enunciado' => $q['ds_enunciado'],
                    'id_topico' => $idTopicoQuestao,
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
