@extends('layouts.structure')
@section('structure-description', 'Escolha uma função ou um dependente. Os acessos de cada contexto permanecem separados.')
@section('structure-actions')
@if(auth()->user()->isPilotProvisioned())
    <x-ui.button :href="route('accounts.credentials')" variant="secondary" icon="user">Minha conta</x-ui.button>
    @if(auth()->user()->registrationRequest()->exists())
        <x-ui.button :href="route('accounts.request')" variant="secondary" icon="users">Meu pedido familiar</x-ui.button>
    @endif
@endif
<form method="POST" action="{{ route('access.logout') }}">@csrf<x-ui.button type="submit" variant="secondary" icon="lock">Sair da conta</x-ui.button></form>
@endsection
@section('structure-content')
@if($pendingLeadership)
    <x-ui.alert tone="info" title="Nomeação em conferência">O contexto da direção aparecerá após a aprovação, a partir do início da vigência.</x-ui.alert>
@endif
<div class="structure-destinations">
    @forelse($contexts as $item)
    <article class="panel structure-record"><h2>{{ $item['label'] }}</h2><form method="POST" action="{{ route('access.activate') }}">@csrf<input type="hidden" name="kind" value="{{ $item['reference']->kind }}"><input type="hidden" name="reference_id" value="{{ $item['reference']->id }}"><x-ui.button type="submit" icon="arrow-right">Usar este contexto</x-ui.button></form></article>
    @empty<div class="panel structure-empty"><h2>Nenhum contexto vigente</h2><p>A conta não tem atribuição ou vínculo familiar disponível. O sistema não libera outro grupo automaticamente.</p></div>@endforelse
</div>
@endsection
