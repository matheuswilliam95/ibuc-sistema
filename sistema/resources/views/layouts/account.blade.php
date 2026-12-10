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
</head>
<body class="account-page" @if(auth()->check()) data-ibuc-private @endif>
    <a href="#conteudo" class="skip-link">Ir para o conteúdo</a>
    <header class="account-topbar">
        <a href="{{ route('accounts.login') }}" class="account-brand">
            <img src="{{ asset('brand/ibuc-original.png') }}" width="101" height="60" alt="IBUC">
            <span>Minha conta</span>
        </a>
        <x-ui.badge tone="neutral">Demonstração local</x-ui.badge>
    </header>
    <main id="conteudo" class="account-shell" tabindex="-1">
        <article class="panel account-panel">
            <x-ui.form-header :title="$title" :icon="$icon ?? 'lock'" page-title />
            <div class="account-stack">
                @if(session('status'))
                    <div role="status"><x-ui.alert tone="info" title="Orientação">{{ session('status') }}</x-ui.alert></div>
                @endif
                @if($errors->any())
                    <div role="alert" tabindex="-1" data-error-summary><x-ui.alert tone="danger" title="Confira as informações">{{ $errors->first() }}</x-ui.alert></div>
                @endif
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
            <form method="POST" action="{{ route('access.logout') }}">
                @csrf
                <x-ui.button type="submit" variant="ghost" size="sm">Sair da conta</x-ui.button>
            </form>
        @else
            <x-ui.button :href="route('access.demo')" variant="ghost" size="sm">Perfis de demonstração</x-ui.button>
        @endif
    </footer>
</body>
</html>
