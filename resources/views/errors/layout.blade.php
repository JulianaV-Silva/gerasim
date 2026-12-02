<!DOCTYPE html>
<html lang="pt-BR">
<head>
    @include('layouts.partials.head')
</head>
<body>
    @include('layouts.partials.icons')
    <main class="container min-vh-100 d-flex align-items-center justify-content-center py-5">
        <div class="gs-card text-center p-4 p-md-5" style="max-width: 520px; width: 100%;">
            <div class="mb-4 d-flex justify-content-center">
                @include('layouts.partials.brand')
            </div>
            <div class="gs-chip mb-3">Erro @yield('code')</div>
            <h1 class="gs-page-title mb-2">@yield('heading')</h1>
            <p class="text-muted-gs mb-4">@yield('message')</p>
            <div class="d-flex gap-2 justify-content-center flex-wrap">
                <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('home') }}" class="btn btn-gs-outline">
                    Voltar
                </a>
                <a href="{{ auth()->check() ? route('ambientes.index') : route('home') }}" class="btn btn-gs">
                    Ir para o início
                </a>
            </div>
        </div>
    </main>
    @include('layouts.partials.scripts')
</body>
</html>