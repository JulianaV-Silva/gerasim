<nav class="gs-sidebar" aria-label="Menu principal">
    @include('layouts.partials.brand')
    <ul class="gs-nav">
        <li><a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard')])><x-icon name="chart" />Dashboard</a></li>
        <li><a href="{{ route('ambientes.index') }}" @class(['active' => request()->routeIs('ambientes.*', 'simulados.*', 'tentativas.resultado')])><x-icon name="grid" />Meus ambientes</a></li>
        <li class="gs-nav-label">Conteúdo</li>
        <li><a href="{{ route('disciplinas.index') }}" @class(['active' => request()->routeIs('disciplinas.*', 'materiais.*')])><x-icon name="book" />Disciplinas e materiais</a></li>
        <li><a href="{{ route('questoes.index') }}" @class(['active' => request()->routeIs('questoes.*')])><x-icon name="list" />Banco de questões</a></li>
        <li class="gs-nav-label">Prática</li>
        <li><a href="{{ route('tentativas.index') }}" @class(['active' => request()->routeIs('tentativas.index', 'tentativas.show', 'tentativas.resultado')])><x-icon name="history" />Histórico</a></li>
    </ul>
    <div class="gs-user">
        @auth
            @php
                $usuario = auth()->user();
                $iniciais = collect(preg_split('/\s+/', trim($usuario->nm_usuario)))
                    ->filter()
                    ->take(2)
                    ->map(fn ($parte) => mb_strtoupper(mb_substr($parte, 0, 1)))
                    ->implode('') ?: 'GS';
            @endphp
            <div class="gs-avatar">{{ $iniciais }}</div>
            <div class="flex-grow-1 lh-sm" style="min-width:0">
                <div class="fw-semibold text-truncate">{{ $usuario->nm_usuario }}</div>
                <small class="d-block text-truncate" style="color:#aeb0e6">{{ $usuario->nm_email }}</small>
            </div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="btn btn-icon" style="color:#cfd0f3" title="Sair" aria-label="Sair">
                    <x-icon name="logout" />
                </button>
            </form>
        @else
            <div class="gs-avatar">?</div>
            <div class="flex-grow-1 lh-sm" style="min-width:0">
                <div class="fw-semibold">Visitante</div>
                <small class="d-block text-truncate" style="color:#aeb0e6">Entre para salvar dados</small>
            </div>
            <a href="{{ route('login') }}" class="btn btn-icon" style="color:#cfd0f3" title="Entrar" aria-label="Entrar">
                <x-icon name="logout" />
            </a>
        @endauth
    </div>
</nav>
<div class="gs-backdrop" data-nav-close></div>
