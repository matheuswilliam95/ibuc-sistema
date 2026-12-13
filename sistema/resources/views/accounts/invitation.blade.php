@extends('layouts.account', ['title' => 'Aceitar convite', 'icon' => 'link'])

@section('account-content')
    <p class="account-description">Use o convite que chegou ao seu e-mail para abrir o pedido no núcleo indicado.</p>
    <form method="POST" action="{{ route('accounts.accept') }}" class="account-form">
        @csrf
        @include('accounts.partials.link-field', ['label' => 'Código do convite'])
        <x-ui.input name="unit_code" label="Código do núcleo" icon="building" autocomplete="off" maxlength="40"
            :value="old('unit_code')" :error="$errors->first('unit_code')" required />
        <x-ui.input name="name" label="Seu nome" autocomplete="name" maxlength="120"
            :value="old('name')" :error="$errors->first('name')" required />
        @include('accounts.partials.password-fields')
        <x-ui.button type="submit" icon="arrow-right">Enviar pedido</x-ui.button>
    </form>
@endsection

@section('account-actions')
    <x-ui.button :href="route('accounts.login')" variant="ghost" size="sm">Voltar à entrada</x-ui.button>
    @if(\App\Support\EvaluationEnvironment::examplesEnabled())
        <x-ui.button :href="route('accounts.mailbox')" variant="ghost" size="sm" icon="mail">Abrir caixa de demonstração</x-ui.button>
    @endif
@endsection
