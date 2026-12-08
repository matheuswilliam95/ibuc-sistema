@extends('layouts.structure')
@section('structure-description', 'Escolha uma conta fictícia para avaliar a separação dos acessos.')
@section('structure-content')
<x-ui.alert tone="info" title="Avaliação com exemplos">Esta escolha existe somente na demonstração local. A entrada real por convite e a verificação de identidade serão implementadas na T08.</x-ui.alert>
<div class="structure-destinations">
    @forelse($accounts as $account)
    <article class="panel structure-record"><h2>{{ $account->name }}</h2><form method="POST" action="{{ route('access.enter-demo') }}">@csrf<input type="hidden" name="account" value="{{ $account->demo_code }}"><x-ui.button type="submit" icon="user">Avaliar como {{ explode(' ', $account->name)[0] }}</x-ui.button></form></article>
    @empty<div class="panel structure-empty"><h2>Exemplos ainda não preparados</h2><p>Prepare o ambiente local conforme as instruções da T07.</p></div>@endforelse
</div>
@endsection
