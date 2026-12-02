@forelse($materiais as $material)
  <a href="{{ route('materiais.topicos', ['id' => $material->id_material]) }}" class="gs-file text-reset py-2">
    <span class="gs-ext">{{ strtoupper(pathinfo($material->ds_caminho_arquivo, PATHINFO_EXTENSION)) }}</span>
    <span class="meta"><span class="name d-block small">{{ $material->nm_material }}</span></span>
    <span @class(['gs-chip', 'gs-chip-ok' => $material->fl_processamento])>{{ $material->fl_processamento ? 'Revisado' : 'Pendente de revisão' }}</span>
  </a>
@empty
  <p class="small text-muted-gs mb-0">Nenhum material enviado.</p>
@endforelse
