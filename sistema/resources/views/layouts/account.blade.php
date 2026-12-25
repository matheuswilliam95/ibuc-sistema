<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#326748">
    @include('pwa.head')
    <meta name="referrer" content="no-referrer">
    <title>{{ $title }} · IBUC</title>
    <link rel="icon" type="image/png" href="{{ asset('brand/ibuc-original.png') }}">
    @vite(['resources/css/app.css', 'resources/js/structure.js'])
    @stack('account-head')
</head>
<body class="account-page @yield('account-body-class')" @if(auth()->check()) data-ibuc-private @endif>
    <a href="#conteudo" class="skip-link">Ir para o conteúdo</a>
    @section('account-body')
    <header class="account-topbar">
        <a href="{{ route('accounts.login') }}" class="account-brand">
            <img src="{{ asset('brand/ibuc-original.png') }}" width="101" height="60" alt="IBUC">
            <span>Minha conta</span>
        </a>
        @if(auth()->check())
            @include('partials.session-identity')
        @elseif(\App\Support\EvaluationEnvironment::examplesEnabled())
            <x-ui.badge tone="neutral">Demonstração local</x-ui.badge>
        @elseif(app()->environment('homologation'))
            <x-ui.badge tone="neutral">Homologação</x-ui.badge>
        @endif
    </header>
    <main id="conteudo" class="account-shell" tabindex="-1">
        <article class="panel account-panel">
            <x-ui.form-header :title="$title" :icon="$icon ?? 'lock'" page-title />
            <div class="account-stack">
                @include('accounts.feedback')
                @yield('account-content')
            </div>
            @hasSection('account-actions')
                <nav class="account-actions account-secondary" aria-label="Mais opções de acesso">
                    @yield('account-actions')
                </nav>
            @endif
        </article>
    </main>
    <footer class="account-footer">
        <span>Instituto Bíblico Único Caminho</span>
        @if(session()->has(\App\Accounts\AccountSession::KEY))
            @if(auth()->user()?->isPilotProvisioned() && !request()->routeIs('accounts.credentials'))
                <x-ui.button :href="route('accounts.credentials')" variant="ghost" size="sm" icon="user">Minha conta</x-ui.button>
            @endif
            <form method="POST" action="{{ route('access.logout') }}">
                @csrf
                <x-ui.button type="submit" variant="ghost" size="sm">Sair da conta</x-ui.button>
            </form>
        @elseif(\App\Support\EvaluationEnvironment::examplesEnabled())
            <x-ui.button :href="route('access.demo')" variant="ghost" size="sm">Perfis de demonstração</x-ui.button>
        @endif
    </footer>
    @show
</body>
</html>
