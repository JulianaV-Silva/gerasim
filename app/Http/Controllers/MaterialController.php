<?php

namespace App\Http\Controllers;

use App\Services\ApiService;
use App\Services\SimuladoService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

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

        $materiais = DB::table('tb_material')
            ->join('tb_ambiente_estudo', 'tb_material.id_ambiente', '=', 'tb_ambiente_estudo.id_ambiente')
            ->where('tb_ambiente_estudo.id_usuario', auth()->id())
            ->when($idAmbienteSelecionado > 0, fn ($q) => $q->where('tb_material.id_ambiente', $idAmbienteSelecionado))
            ->select('tb_material.*')
            ->orderByDesc('tb_material.id_material')
            ->limit(5)
            ->get();

        return view('materiais.create', compact('ambientes', 'materiais', 'idAmbienteSelecionado'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'id_ambiente' => [
                'required',
                'integer',
                Rule::exists('tb_ambiente_estudo', 'id_ambiente')->where('id_usuario', auth()->id()),
            ],
            'arquivos'    => 'required|array|min:1',
            'arquivos.*'  => 'file|mimes:pdf,txt,png,jpg,jpeg|max:20480',
        ]);

        $idAmbiente = (int) $request->input('id_ambiente');
        $topicosAgrupados = [];
        $ultimoIdMaterial = null;

        $idsLote = [];
        $nomesLote = [];

        foreach ($request->file('arquivos') as $arquivo) {
            $nomeMaterial = mb_substr($arquivo->getClientOriginalName(), 0, 60);
            $caminhoRelativo = $arquivo->store('materiais', 'public');
            $caminhoAbsoluto = Storage::disk('public')->path($caminhoRelativo);

            $existente = DB::table('tb_material')
                ->where('id_ambiente', $idAmbiente)
                ->whereRaw('LOWER(nm_material) = ?', [mb_strtolower($nomeMaterial)])
                ->first();

            if ($existente) {
                Storage::disk('public')->delete($existente->ds_caminho_arquivo);
                DB::table('tb_material')
                    ->where('id_material', $existente->id_material)
                    ->update([
                        'ds_caminho_arquivo' => $caminhoRelativo,
                        'fl_processamento'   => false,
                    ]);
                $idMaterial = $existente->id_material;
            } else {
                $idMaterial = DB::table('tb_material')->insertGetId([
                    'id_ambiente'        => $idAmbiente,
                    'nm_material'        => $nomeMaterial,
                    'ds_caminho_arquivo' => $caminhoRelativo,
                    'fl_processamento'   => false,
                ]);
            }

            $ultimoIdMaterial = $idMaterial;
            $idsLote[] = $idMaterial;      // <-- ADICIONADO AQUI
            $nomesLote[] = $nomeMaterial;  // <-- ADICIONADO AQUI

            try {
                $topicosDoArquivo = $this->api->extrairTopicos($caminhoAbsoluto);
                session(["topicos_sugeridos_{$idMaterial}" => $topicosDoArquivo]);
                $topicosAgrupados = array_merge($topicosAgrupados, $topicosDoArquivo);
            } catch (Exception $e) {
                $mensagem = preg_match('/timed out|timeout|curl error 28|tempo limite/i', $e->getMessage())
                    ? "Tempo demais para responder ao analisar \"{$nomeMaterial}\", possivelmente pelo tamanho ou complexidade do arquivo. Tente enviar arquivos menores ou divididos em partes."
                    : "Falha ao processar o arquivo {$nomeMaterial}: " . $e->getMessage();

                return back()->with('erro', $mensagem);
            }
        }

        // <-- SUBSTITUÍDO AQUI (no lugar do session antigo)
        session([
            "topicos_sugeridos_{$ultimoIdMaterial}" => $topicosAgrupados,
            "lote_ids_{$ultimoIdMaterial}"          => $idsLote,
            "lote_nomes_{$ultimoIdMaterial}"        => implode(', ', $nomesLote),
        ]);

        return redirect()
            ->route('materiais.topicos', ['id' => $ultimoIdMaterial])
            ->with('sucesso', 'Materiais processados pela IA! Revise os tópicos sugeridos abaixo.');
    }

    public function topicos(int $id)
    {
        $material = DB::table('tb_material')
            ->join('tb_ambiente_estudo', 'tb_material.id_ambiente', '=', 'tb_ambiente_estudo.id_ambiente')
            ->where('tb_material.id_material', $id)
            ->where('tb_ambiente_estudo.id_usuario', auth()->id())
            ->select('tb_material.*')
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
        $ambientes = DB::table('tb_ambiente_estudo')
            ->where('id_usuario', auth()->id())
            ->get();

        return view('materiais.topicos', compact('material', 'topicosSugeridos', 'ambientes', 'tituloMateriais'));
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
            return back()->with('erro', 'Selecione pelo menos um tópico para salvar.');
        }

        $material = DB::table('tb_material')
            ->join('tb_ambiente_estudo', 'tb_material.id_ambiente', '=', 'tb_ambiente_estudo.id_ambiente')
            ->where('tb_material.id_material', $id)
            ->where('tb_ambiente_estudo.id_usuario', auth()->id())
            ->select('tb_material.*')
            ->firstOrFail();
        $idsLote = session("lote_ids_{$id}", [$id]);

        $caminhosArquivos = DB::table('tb_material')
            ->whereIn('id_material', $idsLote)
            ->pluck('ds_caminho_arquivo')
            ->map(fn($caminho) => Storage::disk('public')->path($caminho))
            ->all();

        try {
            $this->simuladoService->salvarTopicosRevisados(
                idMaterial: $id,
                topicos: $topicosSelecionados,
                gerarQuestoes: $request->boolean('gerar_questoes'),
                caminhoArquivo: $caminhosArquivos,
                idsMateriaisLote: $idsLote
            );
        }  catch (Exception $e) {
            if (DB::table('tb_material')->where('id_material', $id)->value('fl_processamento')) {
                session()->forget(["lote_ids_{$id}", "topicos_sugeridos_{$id}", "lote_nomes_{$id}"]);
            }

            $mensagem = preg_match('/timed out|timeout|curl error 28|tempo limite/i', $e->getMessage())
                ? 'Tempo demais para gerar as questões, possivelmente por conta do tamanho dos arquivos enviados. Tente com menos arquivos ou documentos menores.'
                : $e->getMessage();

            return redirect()
                ->route('materiais.create', ['ambiente' => $material->id_ambiente])
                ->with('erro', $mensagem);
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
                ->with('sucesso', 'Tópicos extraídos e adicionados! Finalize seu ambiente abaixo.');
        }

        return redirect()
            ->route('ambientes.index')
            ->with('sucesso', 'Tópicos salvos com sucesso no banco!');
    }
    
    public function index()
    {
        $ambientes = DB::table('tb_ambiente_estudo')
            ->where('id_usuario', auth()->id())
            ->orderByDesc('id_ambiente')
            ->get()
            ->map(function ($amb) {
                $amb->materiais = DB::table('tb_material')
                    ->where('id_ambiente', $amb->id_ambiente)
                    ->orderByDesc('id_material')
                    ->get();

                $amb->qtd_simulados = DB::table('tb_simulado')
                    ->where('id_ambiente', $amb->id_ambiente)
                    ->count();

                return $amb;
            });

        $icones = json_decode(Storage::disk('local')->get('icones_ambientes.json') ?? '{}', true);

        return view('disciplinas.index', compact('ambientes', 'icones'));
    }
}