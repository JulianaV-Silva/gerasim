@extends('layouts.app')

@section('title', $ambiente->nm_ambiente)

@section('content')
<div class="gs-page-head">
  <div class="d-flex gap-3 align-items-center">
    <div class="gs-icon-tile t-indigo"><x-icon name="grad" class="ic-lg" /></div>
    <div>
      <div class="gs-eyebrow"><a href="{{ route('ambientes.index') }}">Meus ambientes</a></div>
      <h1 class="gs-page-title">{{ $ambiente->nm_ambiente }}</h1>
      @if($ambiente->ds_descricao)
        <div class="text-muted-gs">{{ $ambiente->ds_descricao }}</div>
      @endif
    </div>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <a href="{{ route('materiais.create', ['ambiente' => $ambiente->id_ambiente]) }}" class="btn btn-gs-outline"><x-icon name="upload" />Enviar material</a>
    <a href="{{ route('simulados.create', ['ambiente' => $ambiente->id_ambiente]) }}" class="btn btn-gs"><x-icon name="plus" />Novo simulado</a>
  </div>
</div>

<div class="row g-3 mb-3">
  <div class="col-6 col-lg-3"><div class="gs-kpi bg-white"><div class="lbl">Acertos</div><div class="val">{{ $respostas ? round(100 * $acertos / $respostas).'%' : '—' }}</div></div></div>
  <div class="col-6 col-lg-3"><div class="gs-kpi bg-white"><div class="lbl">Tópicos</div><div class="val">{{ $topicos->count() }}</div></div></div>
  <div class="col-6 col-lg-3"><div class="gs-kpi bg-white"><div class="lbl">Simulados</div><div class="val">{{ $simulados->count() }}</div></div></div>
  <div class="col-6 col-lg-3"><div class="gs-kpi bg-white"><div class="lbl">Materiais</div><div class="val">{{ $ambiente->materiais_count }}</div></div></div>
</div>

<div class="row g-3">
  <div class="col-xl-7">
    <div class="gs-card h-100">
      <div class="gs-card-head"><h2 class="gs-card-title">Simulados</h2></div>
      <div class="d-flex flex-column gap-2">
        @forelse($simulados as $simulado)
          <div class="d-flex align-items-center gap-3 p-3 rounded-4" style="background:#fafaff">
            <div class="gs-icon-tile t-soft"><x-icon name="clipboard" /></div>
            <div class="flex-grow-1 min-w-0">
              <div class="fw-semibold text-dark">{{ $simulado->nm_simulado }}</div>
              <div class="small text-muted-gs">{{ $simulado->questoes_count }} questões</div>
            </div>
            <a href="{{ route('simulados.resolver', ['id' => $simulado->id_simulado]) }}" class="btn btn-gs-outline btn-sm">{{ $simulado->tentativas_count ? 'Refazer' : 'Iniciar' }}</a>
          </div>
        @empty
          <p class="text-muted-gs mb-0">Nenhum simulado neste ambiente.</p>
        @endforelse
      </div>
    </div>
  </div>
  <div class="col-xl-5">
    <div class="gs-card h-100">
      <div class="gs-card-head"><h2 class="gs-card-title">Tópicos dos simulados</h2></div>
      @forelse($topicos as $topico)
        <a class="gs-chip" href="{{ route('questoes.index', ['disciplina' => $ambiente->id_ambiente, 'topico' => $topico->id_topico]) }}">{{ $topico->nm_topico }}</a>
      @empty
        <p class="text-muted-gs mb-0">Nenhum tópico associado aos simulados deste ambiente.</p>
      @endforelse
    </div>
  </div>
</div>
@endsection
