@extends('layouts.account', ['title' => 'Aceitar convite de direção', 'icon' => 'users'])

@section('account-content')
    <p>Use o e-mail e o código do convite.</p>
    @unless($signedIn)
        <p>Se já tem conta, entre com ela antes de aceitar.</p>
    @endunless
    <form method="POST" action="{{ route('accounts.accept-leadership') }}" class="account-form">
        @csrf
        <x-ui.input name="email" type="email" label="E-mail do convite" autocomplete="username" maxlength="254"
            :error="$errors->first('email')" required />
        @include('accounts.partials.link-field', ['label' => 'Código do convite'])
        @unless($signedIn)
            @include('accounts.partials.password-fields')
        @endunless
        <x-ui.button type="submit" icon="check">Aceitar convite</x-ui.button>
    </form>
@endsection

@section('account-actions')
    <x-ui.button :href="route('accounts.login')" variant="ghost" icon="arrow-left">Voltar à entrada</x-ui.button>
@endsection
