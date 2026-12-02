<?php

namespace App\Http\Controllers;

use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $dados = $request->validate([
            'nm_email' => ['required', 'email'],
            'pwd_senha' => ['required', 'string'],
        ], [
            'nm_email.required' => 'Informe seu e-mail.',
            'nm_email.email' => 'Informe um e-mail válido.',
            'pwd_senha.required' => 'Informe sua senha.',
        ]);

        // A chave da senha em Auth::attempt() precisa ser 'password' para o Laravel validar o hash corretamente
        $autenticado = Auth::attempt([
            'nm_email' => mb_strtolower(trim($dados['nm_email'])),
            'password' => $dados['pwd_senha'],
        ], $request->boolean('remember'));

        if (! $autenticado) {
            return back()
                ->withInput($request->only('nm_email', 'remember'))
                ->withErrors(['nm_email' => 'E-mail ou senha inválidos.']);
        }

        $request->session()->regenerate();

        return redirect()->intended(route('ambientes.index'));
    }

    public function showRegister()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $dados = $request->validate([
            'nm_usuario' => ['required', 'string', 'max:60', 'unique:tb_usuario,nm_usuario'],
            'nm_email' => ['required', 'string', 'email', 'max:60', 'unique:tb_usuario,nm_email'],
            'pwd_senha' => ['required', 'string', 'min:8'],
            'terms' => ['accepted'],
        ], [
            'nm_usuario.required' => 'Informe seu nome.',
            'nm_usuario.max' => 'O nome pode ter no máximo 60 caracteres.',
            'nm_usuario.unique' => 'Este nome de usuário já está em uso.',
            'nm_email.required' => 'Informe seu e-mail.',
            'nm_email.email' => 'Informe um e-mail válido.',
            'nm_email.max' => 'O e-mail pode ter no máximo 60 caracteres.',
            'nm_email.unique' => 'Este e-mail já está cadastrado.',
            'pwd_senha.required' => 'Crie uma senha.',
            'pwd_senha.min' => 'A senha deve ter pelo menos 8 caracteres.',
            'terms.accepted' => 'Você precisa aceitar os termos de uso para continuar.',
        ]);

        $usuario = Usuario::create([
            'nm_usuario' => trim($dados['nm_usuario']),
            'nm_email' => mb_strtolower(trim($dados['nm_email'])),
            'pwd_senha' => Hash::make($dados['pwd_senha']),
        ]);

        Auth::login($usuario);
        $request->session()->regenerate();

        return redirect()
            ->route('ambientes.index')
            ->with('sucesso', 'Conta criada com sucesso! Bem-vindo ao Gerasim.');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}