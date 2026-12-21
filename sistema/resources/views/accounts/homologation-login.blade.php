@extends('layouts.account-entry', ['title' => 'Entrar no IBUC', 'description' => 'Use o e-mail e a senha da sua conta ou as credenciais da homologação.'])

@section('entry-content')
    <form method="POST" action="{{ route('homologation.enter') }}" class="account-form login-form">
        @csrf
        <x-ui.input name="homologation_user" label="Usuário ou e-mail" icon="user" autocomplete="username" maxlength="254"
            :value="old('homologation_user')" :error="$errors->first('homologation_user')" required />
        <x-ui.input name="homologation_password" type="password" label="Senha" autocomplete="current-password"
            maxlength="160" :error="$errors->first('homologation_password')" reveal-password required />
        <x-ui.button type="submit" icon="arrow-right" size="lg">Acessar homologação</x-ui.button>
    </form>
@endsection
