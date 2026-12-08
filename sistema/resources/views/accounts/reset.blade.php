@extends('layouts.account', ['title' => 'Redefinir senha', 'icon' => 'lock'])

@section('account-content')
    <form method="POST" action="{{ route('accounts.reset-password') }}" class="account-form">
        @csrf
        @include('accounts.partials.link-field', ['label' => 'Código de redefinição'])
        @include('accounts.partials.password-fields')
        <x-ui.button type="submit" icon="check">Salvar nova senha</x-ui.button>
    </form>
@endsection

@section('account-actions')
    <x-ui.button :href="route('accounts.forgot')" variant="ghost" size="sm">Solicitar outro código</x-ui.button>
    <x-ui.button :href="route('accounts.login')" variant="ghost" size="sm">Voltar à entrada</x-ui.button>
@endsection
