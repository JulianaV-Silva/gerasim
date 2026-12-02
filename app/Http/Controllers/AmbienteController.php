<?php

namespace App\Http\Controllers;

use App\Models\Topico;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class AmbienteController extends Controller
{
    public function index()
    {
        // Garante que qualquer rascunho abandonado ao navegar pelo menu seja descartado ou limpo da sessão
        session()->forget(['rascunho_ambiente_id', 'retorno_apos_upload', 'icone_rascunho']);

        $ambientes = DB::table('tb_ambiente_estudo')
            ->where('id_usuario', auth()->id())
            ->orderByDesc('id_ambiente')
            ->get()
            ->map(function ($amb) {
                $amb->qtd_simulados = DB::table('tb_simulado')
                    ->where('id_ambiente', $amb->id_ambiente)
                    ->count();

                $amb->qtd_materiais = DB::table('tb_material')
                    ->where('id_ambiente', $amb->id_ambiente)
                    ->count();

                return $amb;
            });

        $icones = json_decode(Storage::disk('local')->get('icones_ambientes.json') ?? '{}', true);

        return view('ambientes.index', compact('ambientes', 'icones'));
    }

    public function show(Request $request, int $id)
    {
        $ambiente = $request->user()->ambientesEstudo()
            ->with('topicos')
            ->withCount('materiais')
            ->findOrFail($id);

        $simulados = $ambiente->simulados()
            ->with('topicosDasQuestoes')
            ->withCount(['questoes', 'tentativas'])
            ->withSum('tentativas', 'qt_acertos')
            ->withSum('tentativas', 'qt_erros')
            ->orderByDesc('dt_criacao')
            ->get();

        $topicos = $ambiente->topicos->concat($simulados->flatMap->topicosDasQuestoes)
            ->unique('id_topico')->sortBy('nm_topico');
        $acertos = $simulados->sum('tentativas_sum_qt_acertos');
        $respostas = $acertos + $simulados->sum('tentativas_sum_qt_erros');

        return view('ambientes.show', compact('ambiente', 'simulados', 'topicos', 'acertos', 'respostas'));
    }

    public function create(Request $request)
    {
        // Se NÃO veio do retorno do upload de material, limpa qualquer rascunho anterior da sessão
        if (!$request->boolean('retornando')) {
            session()->forget(['rascunho_ambiente_id', 'retorno_apos_upload', 'icone_rascunho']);
        }

        $topicos = Topico::comQuantidadeDeQuestoes(auth()->id())->get();
        $rascunho = $request->user()->ambientesEstudo()->with('topicos')->find(session('rascunho_ambiente_id'));
        $idsTopicosRascunho = $rascunho?->topicos->modelKeys() ?? [];
        $disciplinaDoEnvio = $request->filled('disciplina')
            ? $request->user()->disciplinas()->find($request->integer('disciplina'))
            : null;

        return view('ambientes.create', compact('topicos', 'idsTopicosRascunho', 'disciplinaDoEnvio'));
    }

    public function store(Request $request)
    {
        $idUsuario = auth()->id();
        $validado = $request->validate([
            'nm_ambiente'  => 'required|string|max:60',
            'ds_descricao' => 'nullable|string',
            'ds_icone'     => 'nullable|string|max:30',
            'id_disciplina' => [
                'nullable',
                'integer',
                Rule::exists('tb_disciplina', 'id_disciplina')->where('id_usuario', $idUsuario),
            ],
            'ids_topicos' => 'sometimes|array',
            'ids_topicos.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('tb_topico', 'id_topico')->where('id_usuario', $idUsuario),
            ],
        ]);

        $nomeLimpo = mb_substr(trim($request->input('nm_ambiente')), 0, 60);
        $idRascunho = session('rascunho_ambiente_id');
        $icone = $request->input('ds_icone', 'grad');

        // Valida se o mesmo usuário já possui outro ambiente com esse mesmo nome
        $jaExiste = DB::table('tb_ambiente_estudo')
            ->where('id_usuario', $idUsuario)
            ->whereRaw('LOWER(nm_ambiente) = ?', [mb_strtolower($nomeLimpo)])
            ->when($idRascunho, fn($query) => $query->where('id_ambiente', '!=', $idRascunho))
            ->exists();

        if ($jaExiste) {
            return back()
                ->withInput()
                ->withErrors(['nm_ambiente' => 'Você já possui um ambiente de estudo com este nome.']);
        }

        $dados = [
            'id_usuario'   => $idUsuario,
            'nm_ambiente'  => $nomeLimpo,
            'ds_descricao' => $request->input('ds_descricao'),
        ];

        $idAmbiente = DB::transaction(function () use ($request, $idRascunho, $dados, $validado) {
            $ambientes = $request->user()->ambientesEstudo();
            $ambiente = $idRascunho ? $ambientes->lockForUpdate()->find($idRascunho) : null;
            if ($ambiente === null) {
                $ambiente = $ambientes->create($dados);
            } else {
                $ambiente->update($dados);
            }

            $ambiente->topicos()->sync($validado['ids_topicos'] ?? []);

            return $ambiente->id_ambiente;
        });

        // Salva o ícone escolhido vinculado ao ID do ambiente no JSON local
        $icones = json_decode(Storage::disk('local')->get('icones_ambientes.json') ?? '{}', true);
        $icones[$idAmbiente] = $icone;
        Storage::disk('local')->put('icones_ambientes.json', json_encode($icones));

        $idDisciplina = $validado['id_disciplina'] ?? null;
        $envio = ['ambiente' => $idAmbiente];
        if ($idDisciplina !== null) {
            $envio['disciplina'] = $idDisciplina;
        }

        // Se clicou em "Enviar material", guarda o ID e o ícone como rascunho e vai para o upload
        if ($request->input('acao') === 'enviar_material') {
            session([
                'rascunho_ambiente_id' => $idAmbiente,
                'retorno_apos_upload'  => $idAmbiente,
                'icone_rascunho'       => $icone,
            ]);

            return redirect()
                ->route('materiais.create', $envio)
                ->with('sucesso', 'Rascunho salvo! Envie o material para extrair os tópicos.');
        }

        // Concluiu a criação: remove a marcação de rascunho e redireciona
        session()->forget(['rascunho_ambiente_id', 'retorno_apos_upload', 'icone_rascunho']);

        if ($idDisciplina !== null && !$idRascunho) {
            return redirect()->route('materiais.create', $envio)
                ->with('sucesso', 'Ambiente criado. Agora você pode enviar material para a disciplina.');
        }

        return redirect()
            ->route('ambientes.index')
            ->with('sucesso', 'Ambiente de estudo criado com sucesso!');
    }

    public function cancelarRascunho(int $id)
    {
        abort_unless((int) session('rascunho_ambiente_id') === $id, 404);

        $this->excluirAmbiente($id);
        session()->forget(['rascunho_ambiente_id', 'retorno_apos_upload', 'icone_rascunho']);

        return redirect()
            ->route('ambientes.index')
            ->with('sucesso', 'Criação cancelada e rascunho descartado.');
    }

    public function destroy(int $id)
    {
        $this->excluirAmbiente($id);

        return redirect()
            ->route('ambientes.index')
            ->with('sucesso', 'Ambiente de estudo excluído com sucesso.');
    }

    private function excluirAmbiente(int $id): void
    {
        $ambiente = auth()->user()->ambientesEstudo()->findOrFail($id);
        $arquivos = $ambiente->materiais()->pluck('ds_caminho_arquivo')->all();

        $ambiente->delete();
        Storage::disk('public')->delete($arquivos);
        $this->removerIcone($id);
    }

    private function removerIcone(int $id): void
    {
        $icones = json_decode(Storage::disk('local')->get('icones_ambientes.json') ?? '{}', true);
        if (isset($icones[$id])) {
            unset($icones[$id]);
            Storage::disk('local')->put('icones_ambientes.json', json_encode($icones));
        }
    }
}
