@extends('layouts.app')

@section('title', 'Tópicos extraídos')

@section('content')
<div class="gs-page-head">
  <div>
    <div class="gs-eyebrow"><a href="{{ route('materiais.create') }}">Materiais</a> / {{ $tituloMateriais }}</div>
    <h1 class="gs-page-title">Tópicos extraídos</h1>
  </div>
</div>

@if(session('erro') || $errors->any())
  <x-alert type="err" icon="alert" class="mb-3">{{ session('erro') ?? $errors->first() }}</x-alert>
@endif

<form class="row g-3" action="{{ route('materiais.salvarTopicos', ['id' => $material->id_material]) }}" method="POST">
  @csrf
  <div class="col-lg-8">
    <div class="gs-card">
      <div class="gs-card-head">
        <h2 class="gs-card-title">{{ count($topicosSugeridos) }} tópicos sugeridos</h2>
        <div class="form-check m-0">
          <input class="form-check-input" type="checkbox" id="tp-all" checked>
          <label class="form-check-label small" for="tp-all">Selecionar todos</label>
        </div>
      </div>

      <div class="d-flex flex-column gap-2" id="tp-list">
        @forelse($topicosSugeridos as $idx => $topico)
          @php
            $nome = old("topicos.$idx.nm_topico");
            $descricao = old("topicos.$idx.ds_descricao", $topico['ds_descricao'] ?? '');
          @endphp
          <div class="d-flex align-items-center gap-3 p-2 px-3 rounded-4" style="background:#fafaff">
            <input class="form-check-input m-0 tp-check" type="checkbox" name="topicos[{{ $idx }}][selecionado]" value="1" @checked(!session()->hasOldInput('topicos') || old("topicos.$idx.selecionado"))>
            <div class="flex-grow-1">
              <input type="text" name="topicos[{{ $idx }}][nm_topico]" class="form-control form-control-sm fw-semibold text-dark mb-1" value="{{ is_string($nome) ? $nome : $topico['nm_topico'] }}" required>
              <input type="text" name="topicos[{{ $idx }}][ds_descricao]" class="form-control form-control-sm text-muted-gs" value="{{ is_string($descricao) ? $descricao : '' }}">
            </div>
            <span class="gs-chip gs-chip-ai d-none d-sm-inline-flex"><x-icon name="sparkles" class="ic-sm" />IA</span>
          </div>
        @empty
          <p class="small text-muted-gs mb-0">Nenhum tópico em sessão para este material. Tente enviar novamente.</p>
        @endforelse
      </div>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="gs-card">
      <h2 class="gs-card-title mb-3">{{ $material->nm_ambiente }}</h2>
      <p class="small text-muted-gs">Os tópicos serão salvos quando cada tópico selecionado tiver pelo menos uma questão no banco deste material.</p>

      <button type="submit" class="btn btn-gs w-100" id="tp-submit" @disabled(empty($topicosSugeridos))>
        Gerar questões e salvar
      </button>
    </div>
  </div>
</form>

{{-- Overlay de carregamento enquanto a IA processa --}}
<div id="loading-overlay" class="d-none position-fixed top-0 start-0 w-100 h-100 align-items-center justify-content-center"
     style="background: rgba(15, 23, 42, 0.65); backdrop-filter: blur(4px); z-index: 9999;">
  <div class="bg-white rounded-4 p-4 p-md-5 text-center shadow-lg" style="max-width: 420px; width: 90%;">
    <div class="spinner-border text-primary mb-3" style="width: 3rem; height: 3rem;" role="status">
      <span class="visually-hidden">Carregando...</span>
    </div>
    <h5 class="fw-bold text-dark mb-2">Preparando as questões...</h5>
    <p class="small text-muted-gs mb-0">
      A revisão será salva após a geração do banco de questões.
    </p>
  </div>
</div>

<script>
  document.addEventListener('DOMContentLoaded', () => {
    const formTopicos = document.querySelector('form[action*="topicos"]');
    const overlay = document.getElementById('loading-overlay');
    const btnSubmit = document.getElementById('tp-submit');
    const checkTodos = document.getElementById('tp-all');
    const checkboxesTopicos = document.querySelectorAll('.tp-check');

    function atualizarEstadoBotao() {
      if (!btnSubmit) return;
      const total = checkboxesTopicos.length;
      const selecionados = document.querySelectorAll('.tp-check:checked').length;

      btnSubmit.disabled = selecionados === 0;

      if (checkTodos && total > 0) {
        checkTodos.checked = selecionados === total;
        checkTodos.indeterminate = selecionados > 0 && selecionados < total;
      }
    }

    if (checkTodos) {
      checkTodos.addEventListener('change', () => {
        checkboxesTopicos.forEach(c => c.checked = checkTodos.checked);
        atualizarEstadoBotao();
      });
    }

    checkboxesTopicos.forEach(cb => cb.addEventListener('change', atualizarEstadoBotao));
    atualizarEstadoBotao();

    if (formTopicos && overlay) {
      formTopicos.addEventListener('submit', () => {
        if (btnSubmit) {
          btnSubmit.disabled = true;
          btnSubmit.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Processando...';
        }

        overlay.classList.remove('d-none');
        overlay.classList.add('d-flex');
      });
    }
  });
</script>
@endsection
