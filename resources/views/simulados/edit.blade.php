@extends('layouts.app')

@section('title', 'Editar simulado')

@section('content')
<div class="gs-page-head">
  <div>
    <div class="gs-eyebrow"><a href="{{ route('simulados.index') }}">Simulados</a> / Editar</div>
    <h1 class="gs-page-title">Editar simulado</h1>
  </div>
</div>

<form class="gs-card" method="POST" action="{{ route('simulados.update', ['id' => $simulado->id_simulado]) }}">
  @csrf
  @method('PUT')

  <div class="mb-3">
    <label class="form-label" for="sim-name">Nome do simulado</label>
    <input id="sim-name" name="nm_simulado" class="form-control" maxlength="100" value="{{ old('nm_simulado', $simulado->nm_simulado) }}" required>
    @error('nm_simulado')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
  </div>

  <div class="mb-3">
    <label class="form-label" for="sim-environment">Ambiente</label>
    <select id="sim-environment" name="id_ambiente" class="form-select" required>
      @foreach($ambientes as $ambiente)
        <option value="{{ $ambiente->id_ambiente }}" @selected(old('id_ambiente', $simulado->id_ambiente) == $ambiente->id_ambiente)>
          {{ $ambiente->nm_ambiente }}
        </option>
      @endforeach
    </select>
    @error('id_ambiente')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
  </div>

  <div class="mb-3">
    <h2 class="form-label">Tópicos das questões</h2>
    <div class="d-flex flex-wrap gap-2">
      @forelse($simulado->topicosDasQuestoes as $topico)
        <span class="gs-chip">{{ $topico->nm_topico }}</span>
      @empty
        <p class="small text-muted-gs mb-0">Este simulado ainda não possui questões.</p>
      @endforelse
    </div>
    <a class="small d-inline-block mt-2" href="{{ route('simulados.create', ['ambiente' => $simulado->id_ambiente]) }}">Criar simulado com outros tópicos</a>
  </div>

  <button type="submit" class="btn btn-gs">Salvar alterações</button>
  <a href="{{ route('simulados.index') }}" class="btn btn-gs-ghost">Cancelar</a>
</form>
@endsection
