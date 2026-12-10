@extends('layouts.account', ['title' => 'Entrar no IBUC', 'icon' => 'lock'])

@section('account-content')
    <p class="account-description">Use o e-mail e a senha da sua conta de avaliação.</p>
    <form method="POST" action="{{ route('accounts.authenticate') }}" class="account-form">
        @csrf
        <x-ui.input name="email" type="email" label="E-mail" autocomplete="username" maxlength="254"
            placeholder="nome@example.invalid" :value="old('email')" :error="$errors->first('email')" required />
        <x-ui.input name="password" type="password" label="Senha" autocomplete="current-password"
            maxlength="72" :error="$errors->first('password')" required />
        <x-ui.button type="submit" icon="arrow-right">Entrar</x-ui.button>
    </form>
@endsection

@section('account-actions')
    @include('pwa.install-button')
    <x-ui.button :href="route('accounts.forgot')" variant="ghost" size="sm">Esqueci a senha</x-ui.button>
    <x-ui.button :href="route('accounts.invitation')" variant="ghost" size="sm" icon="link">Tenho um convite</x-ui.button>
    <x-ui.button :href="route('accounts.mailbox')" variant="ghost" size="sm" icon="mail">Caixa de demonstração</x-ui.button>
@endsection
