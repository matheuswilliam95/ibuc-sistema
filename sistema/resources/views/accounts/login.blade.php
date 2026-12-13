@extends('layouts.account-entry', ['title' => 'Entrar no IBUC', 'description' => 'Use o e-mail em que recebeu seu convite.'])

@section('entry-content')
    <form method="POST" action="{{ route('accounts.authenticate') }}" class="account-form login-form">
        @csrf
        <x-ui.input name="email" type="email" label="E-mail" autocomplete="username" maxlength="254"
            placeholder="seu@email.com" :value="old('email')" :error="$errors->first('email')" required />
        <x-ui.input name="password" type="password" label="Senha" autocomplete="current-password"
            maxlength="72" :error="$errors->first('password')" reveal-password required />
        <x-ui.button :href="route('accounts.forgot')" variant="ghost" size="sm" class="login-recovery">Esqueci a senha</x-ui.button>
        <x-ui.button type="submit" icon="arrow-right" size="lg">Entrar</x-ui.button>
    </form>

    <div class="login-invite">
        <x-ui.button :href="route('accounts.invitation')" variant="secondary" icon="link">Tenho um convite</x-ui.button>
    </div>
@endsection

@section('entry-tools')
    <nav class="login-tools" aria-label="Opções de acesso">
        @include('pwa.install-button')
        @if(session()->has(\App\Accounts\AccountSession::KEY))
            <form method="POST" action="{{ route('access.logout') }}">
                @csrf
                <x-ui.button type="submit" variant="ghost" size="sm">Sair da conta</x-ui.button>
            </form>
        @elseif(\App\Support\EvaluationEnvironment::examplesEnabled())
            <x-ui.button :href="route('access.demo')" variant="ghost" size="sm">Perfis de demonstração</x-ui.button>
        @endif
        @if(\App\Support\EvaluationEnvironment::examplesEnabled())
            <x-ui.button :href="route('accounts.mailbox')" variant="ghost" size="sm">Caixa de demonstração</x-ui.button>
        @endif
    </nav>
@endsection
