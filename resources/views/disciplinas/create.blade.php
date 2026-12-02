@extends('layouts.app')

@section('title', 'Adicionar disciplina')

@section('content')
<div class="gs-page-head">
  <div>
    <div class="gs-eyebrow"><a href="{{ route('disciplinas.index') }}">Disciplinas</a> / Nova</div>
    <h1 class="gs-page-title">Adicionar disciplina</h1>
  </div>
</div>
<div class="row">
  <div class="col-lg-7 col-xl-6">
    <form class="gs-card" method="POST" action="{{ route('disciplinas.store') }}">
      @csrf
      <div class="mb-3">
        <label class="form-label" for="disc-nome">Nome da disciplina</label>
        <input id="disc-nome" name="nm_disciplina" class="form-control" value="{{ old('nm_disciplina') }}" maxlength="60" required placeholder="Ex.: Português">
      </div>
      <div class="mb-4">
        <label class="form-label" for="disc-desc">Descrição <span class="text-muted-gs fw-normal">(opcional)</span></label>
        <textarea id="disc-desc" name="ds_descricao" class="form-control" rows="2" maxlength="5000">{{ old('ds_descricao') }}</textarea>
      </div>
      <div class="d-flex gap-2 flex-wrap">
        <button class="btn btn-gs" type="submit">Salvar e enviar material</button>
        <a href="{{ route('disciplinas.index') }}" class="btn btn-gs-ghost">Cancelar</a>
      </div>
    </form>
  </div>
</div>
@endsection
