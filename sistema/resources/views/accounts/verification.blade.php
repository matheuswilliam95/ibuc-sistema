@extends('layouts.account', ['title' => 'Confirmar e-mail', 'icon' => 'mail'])

@section('account-content')
    <form method="POST" action="{{ route('accounts.verify') }}" class="account-form">
        @csrf
        @include('accounts.partials.link-field', ['label' => 'Código de confirmação'])
        <x-ui.button type="submit" icon="check">Confirmar e-mail</x-ui.button>
    </form>
@endsection

@if(\App\Support\EvaluationEnvironment::examplesEnabled())
    @section('account-actions')
        <x-ui.button :href="route('accounts.mailbox')" variant="ghost" size="sm" icon="mail">Abrir caixa de demonstração</x-ui.button>
    @endsection
@endif
