@extends('layouts.account', ['title' => 'Entrar no IBUC'])

@section('account-body-class', 'login-page')

@section('account-body')
    <main id="conteudo" class="login-layout" tabindex="-1">
        <div class="login-entry">
            <div class="login-brand">
                <img src="{{ asset('brand/ibuc-original.png') }}" width="101" height="60" alt="IBUC">
                <span>Instituto Bíblico<br>Único Caminho</span>
            </div>

            <article class="panel login-panel">
                <x-ui.form-header title="Entrar no IBUC" description="Use o e-mail em que recebeu seu convite." icon="lock" page-title />

                <div class="account-stack">
                    @include('accounts.feedback')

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
                </div>
            </article>

            <nav class="login-tools" aria-label="Opções de acesso">
                @include('pwa.install-button')
                @if(session()->has(\App\Accounts\AccountSession::KEY))
                    <form method="POST" action="{{ route('access.logout') }}">
                        @csrf
                        <x-ui.button type="submit" variant="ghost" size="sm">Sair da conta</x-ui.button>
                    </form>
                @else
                    <x-ui.button :href="route('access.demo')" variant="ghost" size="sm">Perfis de demonstração</x-ui.button>
                @endif
                <x-ui.button :href="route('accounts.mailbox')" variant="ghost" size="sm">Caixa de demonstração</x-ui.button>
            </nav>
        </div>

        <aside class="login-story">
            <img src="{{ asset('brand/entrada-estudo-biblico.webp') }}" width="1122" height="1402" alt="" decoding="async">
            <div class="login-story-copy">
                <p class="login-story-title">Aprender a Bíblia, <span>crescer juntos.</span></p>
                <p>Ensino bíblico para crianças e adolescentes.</p>
            </div>
        </aside>
    </main>
@endsection
