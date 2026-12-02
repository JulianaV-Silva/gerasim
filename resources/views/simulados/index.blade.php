@extends('layouts.app')

@section('title', 'Simulados')

@section('content')
<div class="gs-page-head">
  <div>
    <div class="gs-eyebrow">Prática</div>
    <h1 class="gs-page-title">Simulados</h1>
  </div>
  <a href="{{ route('simulados.create') }}" class="btn btn-gs"><x-icon name="plus" />Novo simulado</a>
</div>

@if(session('sucesso'))
  <x-alert type="ok" icon="check" class="mb-3">{{ session('sucesso') }}</x-alert>
@endif

<div class="gs-card">
  @forelse($simulados as $simulado)
    <div class="d-flex align-items-center gap-3 p-3 rounded-4 mb-2" style="background:#fafaff">
      <div class="gs-icon-tile t-soft"><x-icon name="clipboard" /></div>
      <div class="flex-grow-1 min-w-0">
        <div class="fw-semibold text-dark">{{ $simulado->nm_simulado }}</div>
        <div class="small text-muted-gs">
          {{ $simulado->questoes_count }} questões · {{ $simulado->ambienteEstudo->nm_ambiente ?? 'Ambiente removido' }}
          @if($simulado->topicosDasQuestoes->isNotEmpty())
            · {{ $simulado->topicosDasQuestoes->pluck('nm_topico')->join(', ') }}
          @endif
        </div>
      </div>
      <a href="{{ route('simulados.resolver', ['id' => $simulado->id_simulado]) }}" class="btn btn-gs-outline btn-sm">Abrir</a>
      <a href="{{ route('simulados.edit', ['id' => $simulado->id_simulado]) }}" class="btn btn-gs-outline btn-sm">Editar</a>
      <form method="POST" action="{{ route('simulados.destroy', ['id' => $simulado->id_simulado]) }}" onsubmit="return confirm('Excluir este simulado e seu histórico?')">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn btn-gs-outline btn-sm">Excluir</button>
      </form>
    </div>
  @empty
    <p class="small text-muted-gs mb-0">Nenhum simulado criado ainda.</p>
  @endforelse
</div>
@endsection
