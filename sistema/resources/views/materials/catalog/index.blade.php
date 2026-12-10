@extends('layouts.structure')
@section('structure-description', $managed ? $binding->localUnit->name : 'Consulte as variantes disponíveis e o local de retirada.')

@php($listRoute = $managed ? 'orders.fulfillment.catalog.index' : 'orders.catalog.index')

@section('structure-actions')
    <x-ui.button :href="route($managed ? 'orders.fulfillment.index' : 'orders.index', \Illuminate\Support\Arr::only($filters, ['region']))"
        variant="secondary" icon="arrow-left">{{ $managed ? 'Voltar ao atendimento' : 'Voltar aos meus pedidos' }}</x-ui.button>
    @if($managed)
        <x-ui.button :href="route('orders.fulfillment.catalog.create', $filters)" icon="plus">Novo material</x-ui.button>
    @endif
@endsection

@section('structure-content')
    <section class="panel" aria-label="Buscar material">
        <form action="{{ route($listRoute) }}" method="GET" class="structure-context-form">
            @if($region)<input type="hidden" name="region" value="{{ $region->id }}">@endif
            <x-ui.input name="q" label="Buscar material ou variante" icon="search" :value="$filters['q'] ?? ''" maxlength="120" />
            <x-ui.button type="submit" variant="secondary" icon="search">Buscar</x-ui.button>
        </form>
    </section>
    <div class="structure-records">
        @forelse($variants as $variant)
            <article class="panel structure-record">
                <h2>{{ $variant->product }}</h2>
                <p>{{ $variant->variant }} · {{ $variant->localUnit->name }}</p>
                <p>Retirada em {{ $variant->pickup_location }}</p>
                @if($managed)
                    <div><x-ui.badge :tone="$variant->active ? 'success' : 'neutral'" dot>{{ $variant->active ? 'Publicado' : 'Pausado' }}</x-ui.badge></div>
                    <dl class="structure-details">
                        <div><dt>No estoque</dt><dd>{{ $variant->on_hand }}</dd></div>
                        <div><dt>Reservado</dt><dd>{{ $variant->reserved }}</dd></div>
                        <div><dt>Disponível</dt><dd>{{ $variant->available() }}</dd></div>
                    </dl>
                    <div><x-ui.button :href="route('orders.fulfillment.catalog.edit', ['material' => $variant->id] + $filters)"
                        variant="secondary" icon="sliders">Ajustar estoque</x-ui.button></div>
                @else
                    <div><x-ui.badge :tone="$variant->available() > 0 ? 'success' : 'neutral'" dot>
                        {{ $variant->available() > 0 ? $variant->available().' em estoque' : 'Sem saldo disponível' }}
                    </x-ui.badge></div>
                    @if($canRequest && $variant->available() > 0)
                        <div><x-ui.button :href="route('orders.create', ['material' => $variant->id] + $filters)" icon="package">Solicitar material</x-ui.button></div>
                    @endif
                @endif
            </article>
        @empty
            <div class="panel structure-empty"><h2>Nenhum material encontrado</h2></div>
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $variants])
@endsection
