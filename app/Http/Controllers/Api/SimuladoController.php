<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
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

    public function index()
    {
        $simulados = Simulado::with(['ambienteEstudo', 'topicos'])
            ->doUsuario(auth()->id())
            ->withCount('questoes')
            ->orderByDesc('dt_criacao')
            ->paginate(15);

        return response()->json($simulados);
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
            'ids_topicos.*' => 'required|integer|distinct|exists:tb_topico,id_topico',
            'qtd_questoes' => 'required|integer|min:1|max:50',
        ]);

        $material = DB::table('tb_material')->where('id_material', $dados['id_material'])->firstOrFail();
        $caminhoArquivo = Storage::disk('public')->path($material->ds_caminho_arquivo);

        try {
            $idSimulado = $this->simuladoService->criarSimuladoComIA(
                idAmbiente: (int) $dados['id_ambiente'],
                nmSimulado: $dados['nm_simulado'],
                idsTopicos: $dados['ids_topicos'],
                caminhoArquivo: $caminhoArquivo,
                qtdQuestoes: (int) $dados['qtd_questoes']
            );
        } catch (Exception $exception) {
            return response()->json([
                'message' => 'Não foi possível gerar o simulado.',
                'error' => $exception->getMessage(),
            ], 503);
        }

        $simulado = Simulado::with(['ambienteEstudo', 'topicos'])
            ->doUsuario(auth()->id())
            ->withCount('questoes')
            ->findOrFail($idSimulado);

        return response()->json(['data' => $simulado], 201);
    }

    public function show(int $simulado)
    {
        $registro = Simulado::with(['ambienteEstudo', 'topicos', 'questoes.alternativas'])
            ->doUsuario(auth()->id())
            ->withCount('questoes')
            ->findOrFail($simulado);

        return response()->json(['data' => $registro]);
    }

    public function update(Request $request, int $simulado)
    {
        $registro = Simulado::doUsuario(auth()->id())->findOrFail($simulado);

        $dados = $request->validate([
            'id_ambiente' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('tb_ambiente_estudo', 'id_ambiente')->where('id_usuario', auth()->id()),
            ],
            'nm_simulado' => 'sometimes|required|string|max:100',
            'ids_topicos' => 'sometimes|required|array|min:1',
            'ids_topicos.*' => 'required|integer|distinct|exists:tb_topico,id_topico',
        ]);

        DB::transaction(function () use ($registro, $dados) {
            if (array_key_exists('id_ambiente', $dados)) {
                $registro->id_ambiente = $dados['id_ambiente'];
            }
            if (array_key_exists('nm_simulado', $dados)) {
                $registro->nm_simulado = trim($dados['nm_simulado']);
            }
            $registro->save();

            if (array_key_exists('ids_topicos', $dados)) {
                $registro->topicos()->sync($dados['ids_topicos']);
            }
        });

        return response()->json([
            'data' => $registro->load(['ambienteEstudo', 'topicos'])->loadCount('questoes'),
        ]);
    }

    public function destroy(int $simulado)
    {
        Simulado::doUsuario(auth()->id())->findOrFail($simulado)->delete();

        return response()->noContent();
    }
}
