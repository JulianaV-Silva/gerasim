@extends('layouts.app')

@section('title', 'Resultado de '.$tentativa->simulado->nm_simulado)

@section('content')
<div class="gs-page-head">
  <div>
    <div class="gs-eyebrow"><a href="{{ route('tentativas.index') }}">Histórico</a> / {{ $tentativa->simulado->nm_simulado }}</div>
    <h1 class="gs-page-title">Resultado</h1>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <a href="#attempt-list" class="btn btn-gs-outline"><x-icon name="eye" />Ver respostas</a>
    <a href="{{ route('simulados.create', ['ambiente' => $tentativa->simulado->id_ambiente]) }}" class="btn btn-gs"><x-icon name="refresh" />Novo simulado</a>
  </div>
</div>
<div class="row g-3 mb-4">
  <div class="col-lg-5">
    <div class="gs-card h-100">
      <div class="d-flex align-items-center gap-4 flex-wrap mb-4">
        <div class="gs-ring" style="--p:{{ $percentual }}"><div><div><b class="tnum">{{ $tentativa->qt_acertos }}/{{ $total }}</b><small>acertos</small></div></div></div>
        <div>
          <div class="gs-chip {{ $percentual >= 70 ? 'gs-chip-ok' : 'gs-chip-warn' }} mb-2">{{ $percentual }}%</div>
          <h2 class="h5 mb-1">{{ $tentativa->simulado->nm_simulado }}</h2>
          <p class="small text-muted-gs mb-0">{{ $tentativa->simulado->ambienteEstudo->nm_ambiente ?? 'Ambiente removido' }}</p>
        </div>
      </div>
      <div class="row g-2">
        <div class="col-4"><div class="gs-kpi"><div class="lbl">Acertos</div><div class="val" style="color:var(--gs-ok)">{{ $tentativa->qt_acertos }}</div></div></div>
        <div class="col-4"><div class="gs-kpi"><div class="lbl">Erros</div><div class="val" style="color:var(--gs-bad)">{{ $tentativa->qt_erros }}</div></div></div>
        <div class="col-4"><div class="gs-kpi"><div class="lbl">Tempo</div><div class="val">{{ $tempoFormatado }}</div></div></div>
      </div>
    </div>
  </div>
  <div class="col-lg-7">
    <div class="gs-card h-100">
      <div class="gs-card-head"><h2 class="gs-card-title">Desempenho por tópico</h2></div>
      @forelse($desempenhoTopicos as $desempenho)
        <x-topic-progress :value="$desempenho['percentual']" :display="$desempenho['acertos'].'/'.$desempenho['total']" :weak="$desempenho['percentual'] < 50">
          {{ $desempenho['nome'] }}
        </x-topic-progress>
      @empty
        <p class="small text-muted-gs mb-0">Sem questões para exibir.</p>
      @endforelse
    </div>
  </div>
</div>

<div class="gs-pills mb-3" role="group" aria-label="Filtrar respostas">
  <button class="active">Todas ({{ $total }})</button>
  <button>Erradas ({{ $tentativa->qt_erros }})</button>
  <button>Certas ({{ $tentativa->qt_acertos }})</button>
</div>
<div class="d-flex flex-column gap-3" id="attempt-list">
  @foreach($questoes as $i => $questao)
    <div class="gs-card" data-result="{{ $questao['acertou'] ? 'right' : 'wrong' }}">
      <div class="d-flex justify-content-between align-items-center gap-2 mb-2 flex-wrap">
        <h3 class="h6 m-0">Questão {{ $i + 1 }}</h3>
        <div class="d-flex gap-2">
          <span class="gs-chip">{{ $questao['topico'] }}</span>
          <span class="gs-chip {{ $questao['acertou'] ? 'gs-chip-ok' : 'gs-chip-bad' }}">{{ $questao['acertou'] ? 'Acertou' : 'Errou' }}</span>
        </div>
      </div>
      <x-question :statement="$questao['enunciado']" :alternatives="$questao['alternativas']"
                  :correct="$questao['correta']" :answer="$questao['resposta']" review />
    </div>
  @endforeach
</div>
@endsection
