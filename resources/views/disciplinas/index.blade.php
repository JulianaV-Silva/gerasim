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

<div class="row g-3">
  @forelse($ambientes as $ambiente)
    <div class="col-md-6 col-xl-4">
      <div class="gs-card h-100 d-flex flex-column gap-3">
        <div class="d-flex gap-3 align-items-center">
          <div class="gs-icon-tile t-indigo"><x-icon name="book" class="ic-lg" /></div>
          <div>
            <h3 class="h6 m-0">{{ $ambiente->nm_ambiente }}</h3>
            <div class="small text-muted-gs">{{ $ambiente->materiais->count() }} materiais</div>
          </div>
        </div>
        @forelse($ambiente->materiais as $material)
          <a href="{{ route('materiais.topicos', ['id' => $material->id_material]) }}" class="gs-file text-reset py-2">
            <span class="gs-ext">{{ strtoupper(pathinfo($material->ds_caminho_arquivo, PATHINFO_EXTENSION)) }}</span>
            <span class="meta"><span class="name d-block small">{{ $material->nm_material }}</span></span>
            <span @class(['gs-chip', 'gs-chip-ok' => $material->fl_processamento])>{{ $material->fl_processamento ? 'Revisado' : 'Pendente de revisão' }}</span>
          </a>
        @empty
          <p class="small text-muted-gs mb-0">Nenhum material neste ambiente.</p>
        @endforelse
        <a href="{{ route('materiais.create', ['ambiente' => $ambiente->id_ambiente]) }}" class="btn btn-gs-outline btn-sm mt-auto align-self-start"><x-icon name="upload" class="ic-sm" />Enviar material</a>
      </div>
    </div>
  @empty
    <div class="col-12"><p class="gs-card">Crie um ambiente de estudo para organizar seus materiais. <a href="{{ route('ambientes.create') }}">Novo ambiente</a></p></div>
  @endforelse
</div>
@endsection
