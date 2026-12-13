@extends('layouts.account', ['title' => 'Aceitar convite de colaborador', 'icon' => 'users'])

@section('account-content')
    <p class="account-description">O nome, a função e o local são os informados no convite. A atribuição passa pela aprovação da direção.</p>
    @unless($signedIn)
        <p>Já tem conta? Entre e reabra o convite.</p>
    @endunless
    <form method="POST" action="{{ route('accounts.accept-staff') }}" class="account-form">
        @csrf
        @include('accounts.partials.link-field', ['label' => 'Código do convite'])
        <x-ui.input name="unit_code" label="Código do núcleo" icon="building" autocomplete="off" maxlength="40"
            :value="old('unit_code')" :error="$errors->first('unit_code')" required />
        @unless($signedIn)
            @include('accounts.partials.password-fields')
        @endunless
        <x-ui.button type="submit" icon="check">Aceitar convite</x-ui.button>
    </form>
@endsection

@section('account-actions')
    <x-ui.button :href="route('accounts.login')" variant="ghost" size="sm">Entrar na minha conta</x-ui.button>
    @if(\App\Support\EvaluationEnvironment::examplesEnabled())
        <x-ui.button :href="route('accounts.mailbox')" variant="ghost" size="sm" icon="mail">Abrir caixa de demonstração</x-ui.button>
    @endif
@endsection
