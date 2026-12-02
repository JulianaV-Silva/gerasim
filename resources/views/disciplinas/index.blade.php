@extends('layouts.app')

@section('title', 'Disciplinas e materiais')

@section('content')
<div class="gs-page-head">
  <div><div class="gs-eyebrow">Seu conteúdo</div><h1 class="gs-page-title">Disciplinas e materiais</h1></div>
  <div class="d-flex gap-2 flex-wrap">
    <a href="{{ route('materiais.create') }}" class="btn btn-gs-outline"><x-icon name="upload" />Enviar material</a>
    <a href="{{ route('disciplinas.create') }}" class="btn btn-gs"><x-icon name="plus" />Adicionar disciplina</a>
  </div>
</div>

@if($disciplinas->isNotEmpty())
  <div class="row g-3 mb-4">
    @foreach($disciplinas as $disciplina)
      <div class="col-md-6 col-xl-4">
        <div class="gs-card h-100 d-flex flex-column gap-3">
          <div>
            <h2 class="h6 mb-1">{{ $disciplina->nm_disciplina }}</h2>
            @if($disciplina->ds_descricao)
              <p class="small text-muted-gs mb-0">{{ $disciplina->ds_descricao }}</p>
            @endif
          </div>
          @include('disciplinas.materiais', ['materiais' => $disciplina->materiais])
          <a href="{{ route('materiais.create', ['disciplina' => $disciplina->id_disciplina]) }}" class="btn btn-gs-outline btn-sm mt-auto align-self-start"><x-icon name="upload" class="ic-sm" />Enviar material</a>
        </div>
      </div>
    @endforeach
  </div>
@endif

@if($ambientes->isNotEmpty())
  <h2 class="h5 mb-3">Materiais sem disciplina</h2>
  <div class="row g-3">
    @foreach($ambientes as $ambiente)
      <div class="col-md-6 col-xl-4">
        <div class="gs-card h-100 d-flex flex-column gap-3">
          <div class="d-flex gap-3 align-items-center">
            <div class="gs-icon-tile t-indigo"><x-icon name="book" class="ic-lg" /></div>
            <h3 class="h6 m-0">{{ $ambiente->nm_ambiente }}</h3>
          </div>
          @include('disciplinas.materiais', ['materiais' => $ambiente->materiais])
          <a href="{{ route('materiais.create', ['ambiente' => $ambiente->id_ambiente]) }}" class="btn btn-gs-outline btn-sm mt-auto align-self-start"><x-icon name="upload" class="ic-sm" />Enviar material</a>
        </div>
      </div>
    @endforeach
  </div>
@elseif($disciplinas->isEmpty())
  <p class="gs-card">Crie um ambiente para organizar seus materiais. <a href="{{ route('ambientes.create') }}">Novo ambiente</a></p>
@endif
@endsection
