@extends('layouts.account', ['title' => 'Guarde seus códigos', 'icon' => 'lock'])

@section('account-content')
    <p>Guarde os códigos em local seguro. Cada código funciona uma vez e será mostrado somente nesta tela.</p>
    <ul class="account-codes" aria-label="Códigos de recuperação">
        @foreach($codes as $code)
            <li><code class="account-secret">{{ $code }}</code></li>
        @endforeach
    </ul>
    <x-ui.button :href="route('access.contexts')" icon="arrow-right">Continuar para o IBUC</x-ui.button>
@endsection
