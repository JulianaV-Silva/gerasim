@extends('layouts.auth')

@section('title', 'Criar conta')
@section('side_title')
Estude com<br>o que você<br>já tem.
@endsection
@section('side_text', 'Envie seus materiais e receba simulados sob medida, com análise dos seus pontos fracos.')

@section('content')
<form method="POST" action="{{ route('register.store') }}">
  @csrf
  <h2>Crie sua conta</h2>

  <div class="mb-3">
    <label class="form-label" for="reg-name">Nome de usuário / completo</label>
    <div class="gs-input-icon">
      <x-icon name="user" />
      <input id="reg-name" name="nm_usuario" class="form-control @error('nm_usuario') is-invalid @enderror" maxlength="60" placeholder="Seu nome" value="{{ old('nm_usuario') }}" required>
    </div>
    @error('nm_usuario')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
  </div>

  <div class="mb-3">
    <label class="form-label" for="reg-email">Email</label>
    <div class="gs-input-icon">
      <x-icon name="mail" />
      <input id="reg-email" name="nm_email" type="email" class="form-control @error('nm_email') is-invalid @enderror" maxlength="60" placeholder="voce@email.com" value="{{ old('nm_email') }}" required>
    </div>
    @error('nm_email')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
  </div>

  <div class="mb-3">
    <label class="form-label" for="reg-pass">Senha</label>
    <div class="gs-input-icon">
      <x-icon name="lock" />
      <input id="reg-pass" name="pwd_senha" type="password" class="form-control @error('pwd_senha') is-invalid @enderror" minlength="8" placeholder="Mínimo de 8 caracteres" required>
    </div>
    @error('pwd_senha')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
  </div>

  <div class="form-check mb-4 small">
    <input class="form-check-input" type="checkbox" id="reg-terms" name="terms" value="1" @checked(old('terms', true))>
    <label class="form-check-label" for="reg-terms">Li e aceito os <a href="{{ route('register') }}">termos de uso</a> e a <a href="{{ route('register') }}">política de privacidade</a></label>
    @error('terms')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
  </div>

  <button class="btn btn-gs w-100 py-2" type="submit">Criar conta</button>
  <div class="gs-divider">ou</div>
  <button class="btn btn-google py-2" type="button" disabled title="Em breve">@include('layouts.partials.google-icon') Continuar com sua conta Google</button>
  <p class="text-center mt-4 mb-0 small">Já tem conta? <a href="{{ route('login') }}" class="fw-semibold">Entrar</a></p>
</form>
@endsection
