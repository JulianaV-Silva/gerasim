@extends('layouts.app')

@section('title', 'Histórico')

@section('content')
<div class="gs-page-head">
  <div><div class="gs-eyebrow">Prática</div><h1 class="gs-page-title">Histórico de simulados</h1></div>
  <a href="{{ route('simulados.create') }}" class="btn btn-gs"><x-icon name="plus" />Novo simulado</a>
</div>
<div class="gs-card">
  <div class="gs-table-wrap">
    <table class="gs-table">
      <thead><tr><th>Data</th><th>Simulado</th><th>Ambiente</th><th>Questões</th><th>Resultado</th><th></th></tr></thead>
      <tbody>
        @forelse($tentativas as $tentativa)
          @php
            $totalQuestoes = $tentativa->qt_acertos + $tentativa->qt_erros;
            $percentual = $totalQuestoes > 0 ? (int) round(($tentativa->qt_acertos / $totalQuestoes) * 100) : 0;
          @endphp
          <tr role="link" tabindex="0" onclick="window.location='{{ route('tentativas.resultado', ['id' => $tentativa->id_tentativa]) }}'">
            <td class="tnum">{{ $tentativa->dt_fim->format('d/m/Y H:i') }}</td>
            <td class="fw-semibold text-dark">{{ $tentativa->simulado->nm_simulado }}</td>
            <td>{{ $tentativa->simulado->ambienteEstudo->nm_ambiente ?? 'Ambiente removido' }}</td>
            <td class="tnum">{{ $totalQuestoes }}</td>
            <td><span class="gs-score">{{ $tentativa->qt_acertos }}/{{ $totalQuestoes }}</span> <span class="gs-chip {{ $percentual >= 70 ? 'gs-chip-ok' : 'gs-chip-warn' }} ms-1">{{ $percentual }}%</span></td>
            <td class="text-end"><x-icon name="chev" class="text-muted-gs" /></td>
          </tr>
        @empty
          <tr><td colspan="6" class="text-center text-muted-gs">Você ainda não concluiu nenhum simulado.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
  {{ $tentativas->links() }}
</div>
@endsection
