<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DisciplinaController extends Controller
{
    public function index(Request $request)
    {
        $usuario = $request->user();
        $disciplinas = $usuario->disciplinas()
            ->orderBy('nm_disciplina')
            ->with(['materiais' => fn ($materiais) => $materiais
                ->whereHas('ambienteEstudo', fn ($ambientes) => $ambientes->where('id_usuario', $usuario->id_usuario))
                ->orderByDesc('id_material')])
            ->get();

        $ambientes = $usuario->ambientesEstudo()
            ->orderBy('nm_ambiente')
            ->with(['materiais' => fn ($materiais) => $materiais->whereNull('id_disciplina')->orderByDesc('id_material')])
            ->get();

        return view('disciplinas.index', compact('disciplinas', 'ambientes'));
    }

    public function store(Request $request)
    {
        $usuario = $request->user();
        $dados = $request->validate([
            'nm_disciplina' => [
                'required',
                'string',
                'max:60',
                Rule::unique('tb_disciplina', 'nm_disciplina')->where('id_usuario', $usuario->id_usuario),
            ],
            'ds_descricao' => 'nullable|string|max:5000',
        ], ['nm_disciplina.unique' => 'Você já possui uma disciplina com esse nome.']);

        $disciplina = $usuario->disciplinas()->firstOrCreate(
            ['nm_disciplina' => $dados['nm_disciplina']],
            ['ds_descricao' => $dados['ds_descricao'] ?? null]
        );

        return redirect()->route('materiais.create', ['disciplina' => $disciplina->id_disciplina])
            ->with('sucesso', 'Disciplina salva. Escolha o ambiente para enviar o material.');
    }
}
