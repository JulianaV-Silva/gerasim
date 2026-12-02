<?php

namespace App\Http\Controllers;

use App\Models\Simulado;
use App\Services\SimuladoService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class SimuladoController extends Controller
{
    public function __construct(
        private SimuladoService $simuladoService
    ) {}

    public function create(Request $request)
    {
        $ambientes = DB::table('tb_ambiente_estudo')
            ->where('id_usuario', auth()->id())
            ->get();
        $idAmbiente = $request->query('ambiente', $ambientes->first()->id_ambiente ?? null);

        // Lista tópicos e conta quantas questões já existem no banco para cada tópico
        $topicos = DB::table('tb_topico')
            ->leftJoin('tb_questoes', 'tb_topico.id_topico', '=', 'tb_questoes.id_topico')
            ->select('tb_topico.id_topico', 'tb_topico.nm_topico', DB::raw('COUNT(DISTINCT tb_questoes.ds_enunciado) as qtd_banco'))
            ->groupBy('tb_topico.id_topico', 'tb_topico.nm_topico')
            ->get();

        $materiais = DB::table('tb_material')
            ->join('tb_ambiente_estudo', 'tb_material.id_ambiente', '=', 'tb_ambiente_estudo.id_ambiente')
            ->where('tb_ambiente_estudo.id_usuario', auth()->id())
            ->select('tb_material.*', 'tb_ambiente_estudo.nm_ambiente')
            ->orderBy('tb_ambiente_estudo.nm_ambiente')
            ->get();

        return view('simulados.create', compact('ambientes', 'idAmbiente', 'topicos', 'materiais'));
    }

    public function index()
    {
        $simulados = Simulado::with(['ambienteEstudo', 'topicos'])
            ->whereHas('ambienteEstudo', fn ($query) => $query->where('id_usuario', auth()->id()))
            ->withCount('questoes')
            ->orderByDesc('dt_criacao')
            ->get();

        return view('simulados.index', compact('simulados'));
    }

    public function store(Request $request)
    {
        $request->validate([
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
            'ids_topicos.*' => 'required|integer|distinct|exists:tb_topico,id_topico',
            'qtd_questoes' => 'required|integer|min:1|max:50',
        ]);

        $material = DB::table('tb_material')->where('id_material', $request->input('id_material'))->firstOrFail();

        $caminhoAbsoluto = Storage::disk('public')->path($material->ds_caminho_arquivo);

        try {
            $idSimulado = $this->simuladoService->criarSimuladoComIA(
                idAmbiente: (int) $request->input('id_ambiente'),
                nmSimulado: $request->input('nm_simulado'),
                idsTopicos: $request->input('ids_topicos'),
                caminhoArquivo: $caminhoAbsoluto,
                qtdQuestoes: (int) $request->input('qtd_questoes')
            );

            return redirect()
                ->route('simulados.resolver', ['id' => $idSimulado])
                ->with('sucesso', 'Simulado gerado com sucesso!');

        } catch (Exception $e) {
            return back()
                ->withInput()
                ->with('erro', 'Não foi possível gerar o simulado agora: '.$e->getMessage());
        }
    }

    public function edit(int $id)
    {
        $simulado = Simulado::with('topicos')
            ->whereHas('ambienteEstudo', fn ($query) => $query->where('id_usuario', auth()->id()))
            ->findOrFail($id);
        $ambientes = DB::table('tb_ambiente_estudo')
            ->where('id_usuario', auth()->id())
            ->orderBy('nm_ambiente')
            ->get();
        $topicos = DB::table('tb_topico')->orderBy('nm_topico')->get();

        return view('simulados.edit', compact('simulado', 'ambientes', 'topicos'));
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
            'ids_topicos' => 'required|array|min:1',
            'ids_topicos.*' => 'required|integer|distinct|exists:tb_topico,id_topico',
        ]);

        $simulado = Simulado::whereHas('ambienteEstudo', fn ($query) => $query->where('id_usuario', auth()->id()))
            ->findOrFail($id);

        $simulado->update([
            'id_ambiente' => $dados['id_ambiente'],
            'nm_simulado' => trim($dados['nm_simulado']),
        ]);
        $simulado->topicos()->sync($dados['ids_topicos']);

        return redirect()
            ->route('simulados.index')
            ->with('sucesso', 'Simulado atualizado com sucesso.');
    }

    public function destroy(int $id)
    {
        Simulado::whereHas('ambienteEstudo', fn ($query) => $query->where('id_usuario', auth()->id()))
            ->findOrFail($id)
            ->delete();

        return redirect()
            ->route('simulados.index')
            ->with('sucesso', 'Simulado excluído com sucesso.');
    }

    public function resolver(int $id)
    {
        $simulado = Simulado::with(['ambienteEstudo', 'topicos'])
            ->whereHas('ambienteEstudo', fn ($query) => $query->where('id_usuario', auth()->id()))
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
