<?php

namespace App\Http\Controllers;

use App\Services\ApiService;
use App\Services\SimuladoService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;

class MaterialController extends Controller
{
    public function __construct(
        private ApiService $api,
        private SimuladoService $simuladoService
    ) {}

    public function create(Request $request)
    {
        $ambientes = DB::table('tb_ambiente_estudo')
            ->where('id_usuario', auth()->id())
            ->orderByDesc('id_ambiente')
            ->get();

        $idSolicitado = (int) $request->query('ambiente', 0);
        $idAmbienteSelecionado = $ambientes->contains('id_ambiente', $idSolicitado)
            ? $idSolicitado
            : (int) ($ambientes->first()->id_ambiente ?? 0);

        $disciplinas = $request->user()->disciplinas()->orderBy('nm_disciplina')->get();
        $idDisciplinaSelecionada = $disciplinas->firstWhere('id_disciplina', $request->integer('disciplina'))?->id_disciplina;

        $materiais = DB::table('tb_material')
            ->join('tb_ambiente_estudo', 'tb_material.id_ambiente', '=', 'tb_ambiente_estudo.id_ambiente')
            ->where('tb_ambiente_estudo.id_usuario', auth()->id())
            ->when($idAmbienteSelecionado > 0, fn ($q) => $q->where('tb_material.id_ambiente', $idAmbienteSelecionado))
            ->select('tb_material.*')
            ->orderByDesc('tb_material.id_material')
            ->limit(5)
            ->get();

        return view('materiais.create', compact(
            'ambientes', 'materiais', 'idAmbienteSelecionado', 'disciplinas', 'idDisciplinaSelecionada'
        ));
    }

    public function store(Request $request)
    {
        $validado = $request->validate([
            'id_ambiente' => [
                'required',
                'integer',
                Rule::exists('tb_ambiente_estudo', 'id_ambiente')->where('id_usuario', auth()->id()),
            ],
            'id_disciplina' => [
                'nullable',
                'integer',
                Rule::exists('tb_disciplina', 'id_disciplina')->where('id_usuario', auth()->id()),
            ],
            'arquivos'    => 'required|array|min:1',
            'arquivos.*'  => 'file|mimes:pdf,txt,png,jpg,jpeg|max:20480',
        ]);

        $idAmbiente = (int) $validado['id_ambiente'];
        $idDisciplina = $validado['id_disciplina'] ?? null;
        $arquivos = Storage::disk('public');
        $materiaisNovos = [];
        $topicosPorArquivo = [];

        try {
            foreach ($request->file('arquivos') as $arquivo) {
                $nome = mb_substr($arquivo->getClientOriginalName(), 0, 60);
                $chave = mb_strtolower($nome);
                if (isset($materiaisNovos[$chave])) {
                    throw new RuntimeException("Envie apenas um arquivo chamado {$nome} por vez.");
                }

                $caminho = $arquivo->store('materiais', 'public');
                if ($caminho === false) {
                    throw new RuntimeException("Não foi possível armazenar o arquivo {$nome}.");
                }

                $materiaisNovos[$chave] = [
                    'nm_material' => $nome,
                    'ds_caminho_arquivo' => $caminho,
                    'fl_processamento' => false,
                ];

                $topicos = $this->api->extrairTopicos($arquivos->path($caminho));
                if ($topicos === []) {
                    throw new RuntimeException("Nenhum tópico foi encontrado no arquivo {$nome}.");
                }

                $topicosPorArquivo[$chave] = $topicos;
            }

            [$idsPorArquivo, $caminhosAntigos] = DB::transaction(function () use ($idAmbiente, $idDisciplina, $materiaisNovos) {
                DB::table('tb_ambiente_estudo')
                    ->where('id_ambiente', $idAmbiente)
                    ->where('id_usuario', auth()->id())
                    ->lockForUpdate()
                    ->firstOrFail();

                $idsPorArquivo = [];
                $caminhosAntigos = [];

                foreach ($materiaisNovos as $chave => $dados) {
                    $existente = DB::table('tb_material')
                        ->where('id_ambiente', $idAmbiente)
                        ->where('id_disciplina', $idDisciplina)
                        ->whereRaw('LOWER(nm_material) = ?', [(string) $chave])
                        ->orderBy('id_material')
                        ->first();

                    if ($existente) {
                        unset($dados['nm_material']);
                        DB::table('tb_material')->where('id_material', $existente->id_material)->update($dados);
                        $idsPorArquivo[$chave] = $existente->id_material;
                        $caminhosAntigos[] = $existente->ds_caminho_arquivo;
                    } else {
                        $idsPorArquivo[$chave] = DB::table('tb_material')->insertGetId([
                            'id_ambiente' => $idAmbiente,
                            'id_disciplina' => $idDisciplina,
                            ...$dados,
                        ]);
                    }
                }

                return [$idsPorArquivo, $caminhosAntigos];
            });
        } catch (Exception $erro) {
            $arquivos->delete(array_column($materiaisNovos, 'ds_caminho_arquivo'));

            $mensagem = preg_match('/timed out|timeout|curl error 28|tempo limite/i', $erro->getMessage())
                ? 'A IA demorou demais para responder, possivelmente pelo tamanho ou complexidade dos arquivos. Tente enviar arquivos menores ou divididos em partes.'
                : 'Não foi possível concluir o envio. ' . $erro->getMessage();

            return back()->with('erro', $mensagem);
        }

        $arquivos->delete($caminhosAntigos);

        foreach ($idsPorArquivo as $chave => $idMaterial) {
            session()->forget(["lote_ids_{$idMaterial}", "lote_nomes_{$idMaterial}"]);
            session(["topicos_sugeridos_{$idMaterial}" => $topicosPorArquivo[$chave]]);
        }

        $idsLote = array_values($idsPorArquivo);
        $ultimoIdMaterial = end($idsLote);
        session([
            "topicos_sugeridos_{$ultimoIdMaterial}" => array_merge(...array_values($topicosPorArquivo)),
            "lote_ids_{$ultimoIdMaterial}" => $idsLote,
            "lote_nomes_{$ultimoIdMaterial}" => implode(', ', array_column($materiaisNovos, 'nm_material')),
        ]);

        return redirect()
            ->route('materiais.topicos', ['id' => $ultimoIdMaterial])
            ->with('sucesso', 'Revise os tópicos sugeridos para os arquivos enviados.');
    }

    public function topicos(int $id)
    {
        $material = DB::table('tb_material')
            ->join('tb_ambiente_estudo', 'tb_material.id_ambiente', '=', 'tb_ambiente_estudo.id_ambiente')
            ->where('tb_material.id_material', $id)
            ->where('tb_ambiente_estudo.id_usuario', auth()->id())
            ->select('tb_material.*', 'tb_ambiente_estudo.nm_ambiente')
            ->firstOrFail();
        $topicosSugeridos = session("topicos_sugeridos_{$id}", []);

        if (empty($topicosSugeridos) && Storage::disk('public')->exists($material->ds_caminho_arquivo)) {
            try {
                $caminhoAbsoluto = Storage::disk('public')->path($material->ds_caminho_arquivo);
                $topicosSugeridos = $this->api->extrairTopicos($caminhoAbsoluto);
                session(["topicos_sugeridos_{$id}" => $topicosSugeridos]);
            } catch (Exception $e) {
                session()->flash('erro', 'Não foi possível extrair os tópicos: ' . $e->getMessage());
            }
        }

        $tituloMateriais = session("lote_nomes_{$id}", $material->nm_material);

        return view('materiais.topicos', compact('material', 'topicosSugeridos', 'tituloMateriais'));
    }

    public function salvarTopicos(Request $request, int $id)
    {
        $request->validate([
            'topicos'                => 'required|array|min:1',
            'topicos.*.nm_topico'    => 'required|string|max:100',
            'topicos.*.ds_descricao' => 'nullable|string',
        ]);

        $topicosSelecionados = array_filter(
            $request->input('topicos', []),
            fn($t) => !empty($t['selecionado'])
        );

        if (empty($topicosSelecionados)) {
            return back()->withInput()->with('erro', 'Selecione pelo menos um tópico para gerar questões.');
        }

        $material = DB::table('tb_material')
            ->join('tb_ambiente_estudo', 'tb_material.id_ambiente', '=', 'tb_ambiente_estudo.id_ambiente')
            ->where('tb_material.id_material', $id)
            ->where('tb_ambiente_estudo.id_usuario', auth()->id())
            ->select('tb_material.*')
            ->firstOrFail();
        $idsLote = session("lote_ids_{$id}", [$id]);

        $caminhosArquivos = DB::table('tb_material')
            ->where('id_ambiente', $material->id_ambiente)
            ->whereIn('id_material', $idsLote)
            ->pluck('ds_caminho_arquivo', 'id_material')
            ->map(fn($caminho) => Storage::disk('public')->path($caminho))
            ->all();

        try {
            $this->simuladoService->salvarTopicosRevisados(
                idMaterial: $id,
                topicos: $topicosSelecionados,
                caminhosArquivos: array_values($caminhosArquivos),
                idsMateriaisLote: array_keys($caminhosArquivos)
            );
        }   
        catch (Exception $e) {
            $mensagem = preg_match('/timed out|timeout|curl error 28|tempo limite/i', $e->getMessage())
                ? 'Tempo demais para gerar as questões, possivelmente por conta do tamanho dos arquivos enviados. Tente com menos arquivos ou documentos menores.'
                : $e->getMessage();

            return redirect()
                ->route('materiais.topicos', ['id' => $id])
                ->withInput($request->only('topicos'))
                ->with('erro', 'A revisão não foi salva. ' . $mensagem);
        }

        session()->forget(["lote_ids_{$id}", "topicos_sugeridos_{$id}", "lote_nomes_{$id}"]);

        if (session()->has('retorno_apos_upload')) {
            $idAmbiente = session()->pull('retorno_apos_upload');
            $ambiente = DB::table('tb_ambiente_estudo')->where('id_ambiente', $idAmbiente)->first();

            return redirect()
                ->route('ambientes.create', ['retornando' => 1])
                ->withInput([
                    'nm_ambiente'  => $ambiente->nm_ambiente ?? '',
                    'ds_descricao' => $ambiente->ds_descricao ?? '',
                ])
                ->with('sucesso', 'Tópicos e questões salvos. Finalize seu ambiente abaixo.');
        }

        return redirect()
            ->route('ambientes.index')
            ->with('sucesso', 'Tópicos e questões salvos no banco.');
    }
}
