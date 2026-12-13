@extends('layouts.account', ['title' => 'Confira seu e-mail', 'icon' => 'mail'])

@section('account-content')
    <p>Use o código de confirmação para verificar seu e-mail.</p>
    @unless(str_ends_with(auth()->user()->email, '@example.invalid'))
        <p>A custódia encaminha o código ao e-mail do cadastro.</p>
    @endunless
    <form method="POST" action="{{ route('accounts.verification.resend') }}" class="account-form">
        @csrf
        <x-ui.button type="submit" variant="secondary" icon="mail">{{ str_ends_with(auth()->user()->email, '@example.invalid') ? 'Reenviar confirmação' : 'Solicitar novo código' }}</x-ui.button>
    </form>
@endsection

@section('account-actions')
    @if(\App\Support\EvaluationEnvironment::examplesEnabled())
        <x-ui.button :href="route('accounts.mailbox', ['email' => auth()->user()->email])" variant="ghost" size="sm">Abrir caixa de demonstração</x-ui.button>
    @endif
    <x-ui.button :href="route('accounts.verification')" variant="ghost" size="sm">Tenho um código</x-ui.button>
@endsection
