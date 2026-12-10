@extends('layouts.structure')
@section('structure-description', 'Escolha uma conta fictícia para avaliar a separação dos acessos.')
@section('structure-actions')
    @include('pwa.install-button')
@endsection
@section('structure-content')
@if(config('accounts.demo_enabled'))
    <div><x-ui.button :href="route('accounts.login')" variant="secondary" icon="lock">Avaliar entrada por convite</x-ui.button></div>
@endif
<div class="structure-destinations">
    @forelse($accounts as $account)
    <article class="panel structure-record"><h2>{{ $account->name }}</h2><form method="POST" action="{{ route('access.enter-demo') }}">@csrf<input type="hidden" name="account" value="{{ $account->demo_code }}"><x-ui.button type="submit" icon="user">Avaliar como {{ explode(' ', $account->name)[0] }}</x-ui.button></form></article>
    @empty<div class="panel structure-empty"><h2>Exemplos ainda não preparados</h2><p>Prepare o ambiente local conforme as instruções da T07.</p></div>@endforelse
</div>
@endsection
