@extends('layouts.exam')

@section('title', $simulado->nm_simulado)
@section('exam_title', $simulado->nm_simulado)
@section('exit_url', route('simulados.index'))

@section('content')
@if(session('aviso'))
  <div class="gs-exam pb-0">
    <x-alert type="warn" class="mb-3">{{ session('aviso') }}</x-alert>
  </div>
@endif
@if($questoes->isEmpty())
<div class="gs-page-head">
  <div>
    <div class="gs-eyebrow"><a href="{{ route('simulados.index') }}">Simulados</a> / Resolver</div>
    <h1 class="gs-page-title">{{ $simulado->nm_simulado }}</h1>
  </div>
</div>
<x-alert type="info" icon="sparkles" class="mb-3">Este simulado ainda não possui questões.</x-alert>
<a href="{{ route('simulados.index') }}" class="btn btn-gs-outline">Voltar aos simulados</a>
@else
<form id="exam-form" method="POST" action="{{ route('simulados.finalizar', ['id' => $simulado->id_simulado]) }}">
  @csrf
  <div id="exam-answers"></div>
  <div class="gs-exam" id="exam" data-started-at="{{ $startedAt }}">
    <div class="d-flex justify-content-between align-items-end mb-2">
      <h1 class="h3 m-0">{{ $simulado->nm_simulado }}</h1>
      <b class="text-primary tnum" id="ex-count">Questão 1 de {{ $questoes->count() }}</b>
    </div>
    <div class="gs-steps mb-4" id="ex-steps"></div>
    <div class="row g-3">
      <div class="col-lg-8">
        <div class="gs-card p-4">
          <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
            <h2 class="h5 m-0" id="ex-qtitle">Questão 1</h2>
            <span class="gs-chip" id="ex-qtopic"></span>
          </div>
          <p class="gs-q-statement mb-4" id="ex-qtext"></p>
          <div class="gs-alts" id="ex-alts" role="radiogroup" aria-labelledby="ex-qtitle"></div>
          <div class="d-flex justify-content-between mt-4 gap-2">
            <button type="button" class="btn btn-gs-outline" id="ex-prev"><x-icon name="arrow-l" />Anterior</button>
            <button type="button" class="btn btn-gs" id="ex-next">Próxima<x-icon name="arrow-r" /></button>
          </div>
        </div>
      </div>
      <div class="col-lg-4">
        <div class="gs-card mb-3">
          <h2 class="gs-card-title mb-3" style="font-size:.9rem">Navegação das questões</h2>
          <div class="gs-qgrid mb-3" id="ex-grid"></div>
          <div class="gs-legend mb-3">
            <span><i style="background:#7d79e0"></i>Respondida</span>
            <span><i style="border:1.5px solid #6c6ad8;background:#fff"></i>Questão atual</span>
            <span><i style="background:var(--gs-soft)"></i>Em branco</span>
            <span><i style="background:var(--gs-warn);border-radius:50%;width:8px;height:8px"></i>Marcada para revisar</span>
          </div>
          <button type="button" class="btn btn-gs-outline w-100 btn-sm" id="ex-flag"><x-icon name="flag" class="ic-sm" />Marcar para revisar</button>
        </div>
        <div id="ex-finish-box" class="mb-3">
          <button type="button" class="btn btn-gs-dark w-100" id="ex-finish">Finalizar simulado</button>
        </div>
        <div class="gs-card">
          <h2 class="gs-card-title mb-2" style="font-size:.9rem">Sobre este simulado</h2>
          <div class="d-flex justify-content-between py-2 border-bottom small">
            <span class="text-muted-gs">Ambiente</span>
            <b class="text-dark">{{ $simulado->ambienteEstudo->nm_ambiente ?? 'Ambiente removido' }}</b>
          </div>
          <div class="d-flex justify-content-between py-2 border-bottom small">
            <span class="text-muted-gs">Questões</span><b class="text-dark">{{ $questoes->count() }}</b>
          </div>
          <div class="d-flex justify-content-between py-2 small">
            <span class="text-muted-gs">Tópicos</span>
            <b class="text-dark text-end">{{ $simulado->topicosDasQuestoes->pluck('nm_topico')->join(', ') }}</b>
          </div>
        </div>
      </div>
    </div>
  </div>
</form>
<script>window.GERASIM_QUESTOES = @json($questoes);</script>
@endif
@endsection
