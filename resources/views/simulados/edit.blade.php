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

  <fieldset class="mb-3">
    <legend class="form-label">Tópicos</legend>
    <div class="d-flex flex-column gap-2">
      @foreach($topicos as $topico)
        <label class="form-check">
          <input class="form-check-input" type="checkbox" name="ids_topicos[]" value="{{ $topico->id_topico }}"
            @checked(in_array($topico->id_topico, old('ids_topicos', $simulado->topicos->pluck('id_topico')->all())))>
          <span class="form-check-label">{{ $topico->nm_topico }}</span>
        </label>
      @endforeach
    </div>
    @error('ids_topicos')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
  </fieldset>

  <button type="submit" class="btn btn-gs">Salvar alterações</button>
  <a href="{{ route('simulados.index') }}" class="btn btn-gs-ghost">Cancelar</a>
</form>
@endsection
