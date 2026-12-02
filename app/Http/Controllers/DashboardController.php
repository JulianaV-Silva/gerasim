<?php

namespace App\Http\Controllers;

use App\Models\Tentativa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $usuario = $request->user();
        $ambientes = $usuario->ambientesEstudo()
            ->orderBy('nm_ambiente')
            ->get(['id_ambiente', 'nm_ambiente']);
        $ambienteSelecionado = $ambientes->firstWhere('id_ambiente', $request->integer('ambiente'));

        $tentativas = Tentativa::whereHas('simulado', fn ($simulados) => $simulados->doUsuario($usuario->id_usuario));

        $totais = (clone $tentativas)->toBase()->selectRaw(
            'COUNT(*) as concluidos, COALESCE(SUM(qt_acertos), 0) as acertos, COALESCE(SUM(qt_acertos + qt_erros), 0) as avaliadas'
        )->first();

        $tentativasRecentes = (clone $tentativas)
            ->with('simulado.ambienteEstudo')
            ->orderByDesc('dt_fim')
            ->orderByDesc('id_tentativa')
            ->limit(5)
            ->get();

        $tentativasPorAmbiente = (clone $tentativas)->when($ambienteSelecionado, fn ($query, $ambiente) => $query
            ->whereHas('simulado', fn ($simulados) => $simulados->where('id_ambiente', $ambiente->id_ambiente)));

        $topicos = DB::table('tb_tentativa_questao as resposta')
            ->join('tb_questoes as questao', 'questao.id_questao', '=', 'resposta.id_questao')
            ->join('tb_topico as topico', 'topico.id_topico', '=', 'questao.id_topico')
            ->whereIn('resposta.id_tentativa', $tentativasPorAmbiente->select('id_tentativa')->toBase())
            ->groupBy('topico.id_topico', 'topico.nm_topico')
            ->orderBy('topico.nm_topico')
            ->selectRaw('topico.nm_topico, COUNT(*) as avaliadas, SUM(CASE WHEN resposta.bl_resposta THEN 1 ELSE 0 END) as acertos')
            ->get()
            ->each(fn ($topico) => $topico->percentual = $this->percentual($topico->acertos, $topico->avaliadas));
        $topicoParaRevisar = $topicos->filter(fn ($topico) => $topico->acertos < $topico->avaliadas)
            ->sortBy(fn ($topico) => $topico->acertos / $topico->avaliadas)
            ->first();

        $inicio = now()->startOfMonth()->subMonths(5);
        $evolucao = (clone $tentativas)
            ->where('dt_fim', '>=', $inicio)
            ->where('dt_fim', '<', $inicio->copy()->addMonths(6))
            ->orderBy('dt_fim')
            ->get(['dt_fim', 'qt_acertos', 'qt_erros'])
            ->groupBy(fn (Tentativa $tentativa) => $tentativa->dt_fim->format('Y-m'))
            ->map(function ($tentativasDoMes) {
                $acertos = $tentativasDoMes->sum('qt_acertos');
                $avaliadas = $acertos + $tentativasDoMes->sum('qt_erros');

                return [
                    'mes' => $tentativasDoMes->first()->dt_fim->locale('pt_BR')->isoFormat('MMM YYYY'),
                    'percentual' => $this->percentual($acertos, $avaliadas),
                ];
            });

        return view('dashboard', [
            'usuario' => $usuario,
            'ambientes' => $ambientes,
            'ambienteSelecionado' => $ambienteSelecionado,
            'totais' => $totais,
            'percentualGeral' => $this->percentual($totais->acertos, $totais->avaliadas),
            'tentativasRecentes' => $tentativasRecentes,
            'topicos' => $topicos,
            'topicoParaRevisar' => $topicoParaRevisar,
            'evolucao' => $evolucao,
        ]);
    }

    private function percentual(int $acertos, int $avaliadas): int
    {
        return $avaliadas > 0 ? (int) round(100 * $acertos / $avaliadas) : 0;
    }
}
