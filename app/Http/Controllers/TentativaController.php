<?php

namespace App\Http\Controllers;

use App\Models\Tentativa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TentativaController extends Controller
{
    public function index()
    {
        $tentativas = Tentativa::with(['simulado.ambienteEstudo'])
            ->whereHas('simulado.ambienteEstudo', fn ($query) => $query->where('id_usuario', auth()->id()))
            ->orderByDesc('dt_fim')
            ->paginate(15);

        return view('tentativas.index', compact('tentativas'));
    }

    public function resultado(int $id)
    {
        $tentativa = Tentativa::with(['simulado.ambienteEstudo'])
            ->whereHas('simulado.ambienteEstudo', fn ($query) => $query->where('id_usuario', auth()->id()))
            ->findOrFail($id); 

        $questoesTentativa = DB::table('tb_tentativa_questao')
            ->join('tb_questoes', 'tb_tentativa_questao.id_questao', '=', 'tb_questoes.id_questao')
            ->join('tb_topico', 'tb_questoes.id_topico', '=', 'tb_topico.id_topico')
            ->where('tb_tentativa_questao.id_tentativa', $id)
            ->select(
                'tb_questoes.id_questao',
                'tb_questoes.ds_enunciado',
                'tb_topico.nm_topico',
                'tb_tentativa_questao.id_alternativa'
            )
            ->orderBy('tb_questoes.id_questao')
            ->get();

        $alternativasPorQuestao = DB::table('tb_alternativas')
            ->whereIn('id_questao', $questoesTentativa->pluck('id_questao'))
            ->orderBy('id_alternativa')
            ->get()
            ->groupBy('id_questao');

        $questoes = $questoesTentativa->map(function ($questao) use ($alternativasPorQuestao) {
            $alternativas = ($alternativasPorQuestao->get($questao->id_questao) ?? collect())->values();
            $correta = $alternativas->search(fn ($alternativa) => (bool) $alternativa->fl_correta);
            $resposta = $questao->id_alternativa === null
                ? null
                : $alternativas->search(fn ($alternativa) => (int) $alternativa->id_alternativa === (int) $questao->id_alternativa);

            return [
                'topico' => $questao->nm_topico,
                'enunciado' => $questao->ds_enunciado,
                'alternativas' => $alternativas->pluck('ds_alternativa')->all(),
                'correta' => $correta === false ? null : $correta,
                'resposta' => $resposta === false ? null : $resposta,
                'acertou' => $correta !== false && $resposta !== false && $resposta === $correta,
            ];
        });

        $total = $questoes->count();
        $percentual = $total > 0 ? (int) round(($tentativa->qt_acertos / $total) * 100) : 0;
        $duracao = max(0, (int) $tentativa->dt_inicio->diffInSeconds($tentativa->dt_fim, false));
        $tempoFormatado = sprintf('%02d:%02d', intdiv($duracao, 60), $duracao % 60);
        $desempenhoTopicos = $questoes->groupBy('topico')->map(function ($questoesDoTopico, $nomeTopico) {
            $totalTopico = $questoesDoTopico->count();
            $acertosTopico = $questoesDoTopico->where('acertou', true)->count();

            return [
                'nome' => $nomeTopico,
                'total' => $totalTopico,
                'acertos' => $acertosTopico,
                'percentual' => $totalTopico > 0 ? (int) round(($acertosTopico / $totalTopico) * 100) : 0,
            ];
        })->values();

        return view('tentativas.resultado', compact(
            'tentativa',
            'questoes',
            'total',
            'percentual',
            'tempoFormatado',
            'desempenhoTopicos'
        ));
    }

    public function finalizar(Request $request, int $id)
    {
        $simuladoDoUsuario = DB::table('tb_simulado')
            ->join('tb_ambiente_estudo', 'tb_simulado.id_ambiente', '=', 'tb_ambiente_estudo.id_ambiente')
            ->where('tb_simulado.id_simulado', $id)
            ->where('tb_ambiente_estudo.id_usuario', auth()->id())
            ->exists();

        abort_if(! $simuladoDoUsuario, 404);

        $dados = $request->validate([
            'answers' => 'sometimes|nullable|array',
            'answers.*' => 'nullable|integer',
        ]);
        $answers = $dados['answers'] ?? [];

        $questoes = DB::table('tb_questoes')
            ->where('id_simulado', $id)
            ->orderBy('id_questao')
            ->get();

        if ($questoes->isEmpty()) {
            throw ValidationException::withMessages([
                'answers' => 'Este simulado não possui questões para finalizar.',
            ]);
        }

        $idsQuestoes = $questoes->pluck('id_questao')->map(fn ($questionId) => (int) $questionId)->all();
        $alternativas = DB::table('tb_alternativas')
            ->whereIn('id_questao', $idsQuestoes)
            ->get()
            ->groupBy('id_questao');

        foreach ($answers as $idQuestao => $idAlternativa) {
            if (! in_array((int) $idQuestao, $idsQuestoes, true)) {
                throw ValidationException::withMessages([
                    'answers' => 'Uma resposta enviada não pertence a este simulado.',
                ]);
            }

            if ($idAlternativa !== null && ! $alternativas
                ->get((int) $idQuestao, collect())
                ->contains(fn ($alternativa) => (int) $alternativa->id_alternativa === (int) $idAlternativa)) {
                throw ValidationException::withMessages([
                    'answers' => 'Uma alternativa enviada não pertence à questão correspondente.',
                ]);
            }
        }

        $sessionKey = 'simulado_inicio_'.$id;
        $startedAt = session()->pull($sessionKey, now()->timestamp);
        $startedAt = is_numeric($startedAt) && (int) $startedAt <= now()->timestamp
            ? (int) $startedAt
            : now()->timestamp;
        $dtFim = now();

        $idTentativa = DB::transaction(function () use ($id, $questoes, $alternativas, $answers, $startedAt, $dtFim) {
            $acertos = 0;
            $respostas = [];

            foreach ($questoes as $questao) {
                $idQuestao = (int) $questao->id_questao;
                $idAlternativa = $answers[$idQuestao] ?? null;
                $alternativasDaQuestao = $alternativas->get($idQuestao, collect());
                $alternativaCorreta = $alternativasDaQuestao->first(fn ($alternativa) => (bool) $alternativa->fl_correta);
                $acertou = $idAlternativa !== null
                    && $alternativaCorreta
                    && (int) $alternativaCorreta->id_alternativa === (int) $idAlternativa;

                if ($acertou) {
                    $acertos++;
                }

                $respostas[] = [
                    'id_questao' => $idQuestao,
                    'id_alternativa' => $idAlternativa,
                    'bl_resposta' => (bool) $acertou,
                ];
            }

            $idTentativa = DB::table('tb_tentativa')->insertGetId([
                'id_simulado' => $id,
                'dt_inicio' => now()->setTimestamp($startedAt)->toDateTimeString(),
                'dt_fim' => $dtFim->toDateTimeString(),
                'qt_acertos' => $acertos,
                'qt_erros' => $questoes->count() - $acertos,
            ]);

            foreach ($respostas as $resposta) {
                DB::table('tb_tentativa_questao')->insert([
                    'id_tentativa' => $idTentativa,
                    ...$resposta,
                ]);
            }

            return $idTentativa;
        });

        return redirect()->route('tentativas.resultado', ['id' => $idTentativa]);
    }
}
