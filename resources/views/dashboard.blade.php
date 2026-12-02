@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
<div class="gs-page-head">
  <div><div class="gs-eyebrow">Olá, {{ $usuario->nm_usuario }}. Vamos praticar?</div><h1 class="gs-page-title">Dashboard</h1></div>
  <a href="{{ route('simulados.create') }}" class="btn btn-gs"><x-icon name="plus" />Novo simulado</a>
</div>

<div class="row g-3 mb-3">
  <div class="col-6 col-xl-3"><x-stat-card label="Ambientes" icon="grid" tone="t-indigo">{{ $ambientes->count() }}</x-stat-card></div>
  <div class="col-6 col-xl-3"><x-stat-card label="Tentativas concluídas" icon="clipboard" tone="t-blue">{{ $totais->concluidos }}</x-stat-card></div>
  <div class="col-6 col-xl-3"><x-stat-card label="Questões avaliadas" icon="file" tone="t-violet">{{ $totais->avaliadas }}</x-stat-card></div>
  <div class="col-6 col-xl-3"><x-stat-card label="Acertos gerais" icon="target">{{ $percentualGeral }}%</x-stat-card></div>
</div>

<div class="row g-3 mb-3">
  <div class="col-lg-6">
    <div class="gs-card h-100">
      <div class="gs-card-head gap-2 flex-wrap">
        <h2 class="gs-card-title">Desempenho por tópico</h2>
        @if($ambientes->isNotEmpty())
          <form action="{{ route('dashboard') }}" method="GET" class="d-flex flex-wrap gap-2 align-items-center mw-100">
            <select name="ambiente" class="form-select form-select-sm w-auto mw-100" aria-label="Ambiente">
              <option value="">Todos os ambientes</option>
              @foreach($ambientes as $ambiente)
                <option value="{{ $ambiente->id_ambiente }}" @selected($ambiente->id_ambiente === $ambienteSelecionado?->id_ambiente)>{{ $ambiente->nm_ambiente }}</option>
              @endforeach
            </select>
            <button type="submit" class="btn btn-gs-outline btn-sm">Filtrar</button>
          </form>
        @endif
      </div>
      @forelse($topicos as $topico)
        <x-topic-progress :value="$topico->percentual" :weak="$topico === $topicoParaRevisar">{{ $topico->nm_topico }}</x-topic-progress>
      @empty
        <p class="small text-muted-gs mb-0">Conclua um simulado para ver o desempenho por tópico.</p>
      @endforelse
    </div>
  </div>
  <div class="col-lg-6">
    <div class="gs-card h-100">
      <div class="gs-card-head"><h2 class="gs-card-title">Evolução</h2><span class="small text-muted-gs">Acertos por mês · últimos 6 meses</span></div>
      @forelse($evolucao as $mes)
        <x-topic-progress :value="$mes['percentual']">{{ $mes['mes'] }}</x-topic-progress>
      @empty
        <p class="small text-muted-gs mb-0">Ainda não há tentativas neste período.</p>
      @endforelse
    </div>
  </div>
</div>

<div class="gs-card mb-3">
  <div class="gs-card-head"><h2 class="gs-card-title">Simulados recentes</h2><a href="{{ route('tentativas.index') }}" class="small fw-semibold">Ver histórico</a></div>
  @if($tentativasRecentes->isNotEmpty())
    <div class="gs-table-wrap">
      <table class="gs-table">
        <thead><tr><th>Data</th><th>Simulado</th><th>Ambiente</th><th>Resultado</th></tr></thead>
        <tbody>
          @foreach($tentativasRecentes as $tentativa)
            <tr>
              <td class="tnum">{{ $tentativa->dt_fim->format('d/m/Y') }}</td>
              <td class="fw-semibold"><a href="{{ route('tentativas.resultado', ['id' => $tentativa->id_tentativa]) }}">{{ $tentativa->simulado->nm_simulado }}</a></td>
              <td>{{ $tentativa->simulado->ambienteEstudo->nm_ambiente }}</td>
              <td class="gs-score">{{ $tentativa->qt_acertos }}/{{ $tentativa->qt_acertos + $tentativa->qt_erros }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  @else
    <p class="small text-muted-gs mb-0">Você ainda não concluiu nenhum simulado.</p>
  @endif
</div>

@if($topicoParaRevisar)
  <div class="gs-banner">
    <div><h3>Tópico para revisar: {{ $topicoParaRevisar->nm_topico }}</h3><p>{{ $topicoParaRevisar->percentual }}% de acertos nas suas tentativas.</p></div>
    <a href="{{ route('simulados.create', $ambienteSelecionado ? ['ambiente' => $ambienteSelecionado->id_ambiente] : []) }}" class="btn btn-light text-primary"><x-icon name="refresh" />Praticar agora</a>
  </div>
@endif
@endsection
