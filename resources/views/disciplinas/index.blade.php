@extends('layouts.app')

@section('title', 'Disciplinas e materiais')

@section('content')
<div class="gs-page-head">
  <div>
    <div class="gs-eyebrow">Seu conteúdo</div>
    <h1 class="gs-page-title">Disciplinas e materiais</h1>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <a href="{{ route('materiais.create') }}" class="btn btn-gs-outline"><x-icon name="upload" />Enviar material</a>
    <a href="{{ route('ambientes.create') }}" class="btn btn-gs"><x-icon name="plus" />Novo ambiente</a>
  </div>
</div>

@if($ambientes->isEmpty())
  <div class="gs-card text-center py-5">
    <p class="text-muted-gs mb-3">Você ainda não possui ambientes cadastrados.</p>
    <a href="{{ route('ambientes.create') }}" class="btn btn-gs"><x-icon name="plus" />Criar primeiro ambiente</a>
  </div>
@else
  <div class="row g-3">
    @foreach($ambientes as $amb)
      @php
        $icone = $icones[$amb->id_ambiente] ?? 'book';
        $qtdMateriais = $amb->materiais->count();
      @endphp
      <div class="col-md-6 col-xl-4">
        <div class="gs-card h-100 d-flex flex-column gap-3">
          <div class="d-flex gap-3 align-items-center">
            <div class="gs-icon-tile t-indigo"><x-icon :name="$icone" class="ic-lg" /></div>
            <div style="min-width:0">
              <h3 class="h6 m-0 text-truncate">{{ $amb->nm_ambiente }}</h3>
              <div class="small text-muted-gs">{{ $qtdMateriais }} {{ $qtdMateriais === 1 ? 'material' : 'materiais' }} · {{ $amb->qtd_simulados }} {{ $amb->qtd_simulados === 1 ? 'simulado' : 'simulados' }}</div>
            </div>
          </div>

          @if($amb->materiais->isEmpty())
            <div class="small text-muted-gs">Nenhum material ainda. Envie um arquivo para a IA identificar os tópicos.</div>
          @else
            <div>
              @foreach($amb->materiais as $mat)
                @php
                  $ext = strtoupper(pathinfo($mat->nm_material, PATHINFO_EXTENSION) ?: 'ARQ');
                  $extClass = match($ext) {
                      'TXT' => 'txt',
                      'PPT', 'PPTX' => 'ppt',
                      default => '',
                  };
                @endphp
                <a href="{{ route('materiais.topicos', ['id' => $mat->id_material]) }}" class="gs-file text-reset py-2">
                  <span class="gs-ext {{ $extClass }}" style="width:32px;height:32px;font-size:.6rem">{{ \Illuminate\Support\Str::limit($ext, 4, '') }}</span>
                  <span class="meta"><span class="name d-block small text-truncate">{{ $mat->nm_material }}</span></span>
                  @if($mat->fl_processamento)
                    <span class="gs-chip gs-chip-ok">Salvo</span>
                  @else
                    <span class="gs-chip gs-chip-plain">Revisar</span>
                  @endif
                </a>
              @endforeach
            </div>
          @endif

          <a href="{{ route('materiais.create', ['ambiente' => $amb->id_ambiente]) }}" class="btn btn-gs-outline btn-sm mt-auto align-self-start">
            <x-icon name="upload" class="ic-sm" />{{ $amb->materiais->isEmpty() ? 'Enviar primeiro material' : 'Enviar material' }}
          </a>
        </div>
      </div>
    @endforeach
  </div>
@endif
@endsection