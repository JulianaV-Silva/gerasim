<?php

namespace App\Http\Controllers;

use App\Models\Simulado;
use App\Models\Topico;
use App\Services\SimuladoService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SimuladoController extends Controller
{
    public function __construct(
        private SimuladoService $simuladoService
    ) {}

    public function create(Request $request)
    {
        $ambientes = $request->user()->ambientesEstudo()->with('topicos')->get();
        $ambienteSelecionado = $ambientes->firstWhere('id_ambiente', $request->integer('ambiente')) ?? $ambientes->first();
        $idAmbiente = $ambienteSelecionado?->id_ambiente;

        $topicos = Topico::comQuantidadeDeQuestoes(auth()->id())->get();
        $idsTopicosSugeridos = $ambienteSelecionado?->topicos->isNotEmpty()
            ? $ambienteSelecionado->topicos->modelKeys()
            : $topicos->modelKeys();

        $materiais = DB::table('tb_material')
            ->join('tb_ambiente_estudo', 'tb_material.id_ambiente', '=', 'tb_ambiente_estudo.id_ambiente')
            ->where('tb_ambiente_estudo.id_usuario', auth()->id())
            ->select('tb_material.*', 'tb_ambiente_estudo.nm_ambiente')
            ->orderBy('tb_ambiente_estudo.nm_ambiente')
            ->get();

        return view('simulados.create', compact('ambientes', 'idAmbiente', 'topicos', 'materiais', 'idsTopicosSugeridos'));
    }

    public function index()
    {
        $simulados = Simulado::with(['ambienteEstudo', 'topicosDasQuestoes'])
            ->doUsuario(auth()->id())
            ->withCount('questoes')
            ->orderByDesc('dt_criacao')
            ->get();

        return view('simulados.index', compact('simulados'));
    }

    public function store(Request $request)
    {
        $dados = $request->validate([
            'id_ambiente' => [
                'required',
                'integer',
                Rule::exists('tb_ambiente_estudo', 'id_ambiente')->where('id_usuario', auth()->id()),
            ],
            'id_material' => [
                'required',
                'integer',
                Rule::exists('tb_material', 'id_material')->where('id_ambiente', $request->input('id_ambiente')),
            ],
            'nm_simulado' => 'required|string|max:100',
            'ids_topicos' => 'required|array|min:1',
            'ids_topicos.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('tb_topico', 'id_topico')->where('id_usuario', auth()->id()),
            ],
            'qtd_questoes' => 'required|integer|min:1|max:50',
            'distribuicao' => 'sometimes|array|min:1',
            'distribuicao.*' => 'required|integer|min:0|max:50',
        ]);

        $distribuicao = isset($dados['distribuicao']) ? array_map('intval', $dados['distribuicao']) : null;
        if ($distribuicao !== null) {
            $ids = $dados['ids_topicos'];
            $chaves = array_keys($distribuicao);
            if (array_diff($ids, $chaves) !== [] || array_diff($chaves, $ids) !== []
                || array_sum($distribuicao) !== (int) $dados['qtd_questoes']) {
                throw ValidationException::withMessages([
                    'distribuicao' => 'Defina a quantidade de cada tópico selecionado. A soma precisa ser igual ao total de questões.',
                ]);
            }
        }

        $material = DB::table('tb_material')->where('id_material', $request->input('id_material'))->firstOrFail();

        $caminhoAbsoluto = Storage::disk('public')->path($material->ds_caminho_arquivo);

        try {
            $idSimulado = $this->simuladoService->criarSimuladoComIA(
                idAmbiente: (int) $request->input('id_ambiente'),
                nmSimulado: $request->input('nm_simulado'),
                idsTopicos: $request->input('ids_topicos'),
                caminhoArquivo: $caminhoAbsoluto,
                qtdQuestoes: (int) $dados['qtd_questoes'],
                distribuicao: $distribuicao
            );

            $resposta = redirect()->route('simulados.resolver', ['id' => $idSimulado]);
            $total = Simulado::findOrFail($idSimulado)->qtd_questoes;
            if ($total < (int) $dados['qtd_questoes']) {
                return $resposta->with('aviso', "O simulado ficou com {$total} das {$dados['qtd_questoes']} questões solicitadas.");
            }

            return $resposta;

        } catch (Exception $e) {
            return back()
                ->withInput()
                ->with('erro', 'Não foi possível gerar o simulado agora: '.$e->getMessage());
        }
    }

    public function edit(int $id)
    {
        $simulado = Simulado::with('topicosDasQuestoes')
            ->doUsuario(auth()->id())
            ->findOrFail($id);
        $ambientes = DB::table('tb_ambiente_estudo')
            ->where('id_usuario', auth()->id())
            ->orderBy('nm_ambiente')
            ->get();
        return view('simulados.edit', compact('simulado', 'ambientes'));
    }

    public function update(Request $request, int $id)
    {
        $dados = $request->validate([
            'id_ambiente' => [
                'required',
                'integer',
                Rule::exists('tb_ambiente_estudo', 'id_ambiente')->where('id_usuario', auth()->id()),
            ],
            'nm_simulado' => 'required|string|max:100',
            'ids_topicos' => 'sometimes|array',
            'ids_topicos.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('tb_topico', 'id_topico')->where('id_usuario', auth()->id()),
            ],
        ]);

        $simulado = Simulado::with('topicosDasQuestoes')->doUsuario(auth()->id())
            ->findOrFail($id);

        if (isset($dados['ids_topicos']) && !$simulado->temMesmosTopicos($dados['ids_topicos'])) {
            throw ValidationException::withMessages([
                'ids_topicos' => 'Crie um novo simulado para escolher outros tópicos.',
            ]);
        }

        $simulado->update([
            'id_ambiente' => $dados['id_ambiente'],
            'nm_simulado' => trim($dados['nm_simulado']),
        ]);
        return redirect()
            ->route('simulados.index')
            ->with('sucesso', 'Simulado atualizado com sucesso.');
    }

    public function destroy(int $id)
    {
        Simulado::doUsuario(auth()->id())
            ->findOrFail($id)
            ->delete();

        return redirect()
            ->route('simulados.index')
            ->with('sucesso', 'Simulado excluído com sucesso.');
    }

    public function resolver(int $id)
    {
        $simulado = Simulado::with(['ambienteEstudo', 'topicosDasQuestoes'])
            ->doUsuario(auth()->id())
            ->findOrFail($id);
        $startedAt = now()->timestamp;
        session()->put('simulado_inicio_'.$id, $startedAt);

        $questoes = DB::table('tb_questoes')
            ->join('tb_topico', 'tb_questoes.id_topico', '=', 'tb_topico.id_topico')
            ->where('tb_questoes.id_simulado', $id)
            ->select('tb_questoes.*', 'tb_topico.nm_topico')
            ->get()
            ->map(function ($q) {
                $alternativas = DB::table('tb_alternativas')
                    ->where('id_questao', $q->id_questao)
                    ->orderBy('id_alternativa')
                    ->get(['id_alternativa', 'ds_alternativa'])
                    ->map(fn ($alternativa) => [
                        'id' => $alternativa->id_alternativa,
                        'text' => $alternativa->ds_alternativa,
                    ])
                    ->all();

                return [
                    'id' => $q->id_questao,
                    't' => $q->nm_topico,
                    'q' => $q->ds_enunciado,
                    'a' => $alternativas,
                ];
            });

        return view('simulados.resolver', compact('simulado', 'questoes', 'startedAt'));
    }
}
