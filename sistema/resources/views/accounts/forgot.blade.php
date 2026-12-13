@extends('layouts.account', ['title' => 'Recuperar acesso', 'icon' => 'lock'])

@section('account-content')
    <p class="account-description">Informe o e-mail que você usa para entrar.</p>
    <form method="POST" action="{{ route('accounts.send-reset') }}" class="account-form">
        @csrf
        <x-ui.input name="email" type="email" label="E-mail" autocomplete="email" maxlength="254"
            placeholder="nome@example.invalid" :value="old('email')" :error="$errors->first('email')" required />
        <x-ui.button type="submit" icon="mail">Solicitar redefinição</x-ui.button>
    </form>
@endsection

@section('account-actions')
    <x-ui.button :href="route('accounts.login')" variant="ghost" size="sm">Voltar à entrada</x-ui.button>
    @if(\App\Support\EvaluationEnvironment::examplesEnabled())
        <x-ui.button :href="route('accounts.mailbox')" variant="ghost" size="sm" icon="mail">Abrir caixa de demonstração</x-ui.button>
    @endif
@endsection
