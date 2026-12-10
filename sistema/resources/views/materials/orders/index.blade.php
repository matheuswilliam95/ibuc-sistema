@extends('layouts.structure')
@section('structure-description', $fulfillment ? $binding->localUnit->name : 'Acompanhe as solicitações feitas neste contexto.')

@section('structure-actions')
    <x-ui.button :href="route($area.'.catalog.index', \Illuminate\Support\Arr::only($filters, ['region']))" icon="package">
        {{ $fulfillment ? 'Catálogo do núcleo' : 'Ver catálogo' }}
    </x-ui.button>
@endsection

@section('structure-content')
    <section class="panel" aria-label="Filtrar pedidos">
        <form method="GET" action="{{ route($area.'.index') }}" class="structure-context-form">
            @if($region)<input type="hidden" name="region" value="{{ $region->id }}">@endif
            <x-ui.input name="q" label="Buscar material" icon="search" :value="$filters['q'] ?? ''" maxlength="120" />
            <x-ui.select name="status" label="Situação do pedido" icon="list">
                <option value="">Todas as situações</option>
                @foreach(\App\Materials\OrderStatus::cases() as $status)
                    <option value="{{ $status->value }}" @selected(($filters['status'] ?? null) === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.button type="submit" variant="secondary" icon="search">Filtrar</x-ui.button>
        </form>
    </section>
    <div class="structure-records">
        @forelse($orders as $order)
            <article class="panel structure-record">
                <h2>{{ $order->product }}</h2>
                <p>{{ $order->variant }} · {{ $order->localUnit->name }}</p>
                @if($fulfillment)<p>Para {{ $order->beneficiary?->name ?? $order->requester->name }}</p>@endif
                <div><x-ui.badge :tone="$order->status->tone()" dot>{{ $order->status->label() }}</x-ui.badge></div>
                <p>{{ $order->delivered_quantity }} de {{ $order->quantity }} unidade(s) entregue(s)</p>
                <div><x-ui.button :href="route($area.'.show', ['order' => $order->public_id] + $filters)"
                    variant="secondary" icon="arrow-right">Abrir pedido</x-ui.button></div>
            </article>
        @empty
            <div class="panel structure-empty"><h2>Nenhum pedido encontrado</h2></div>
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $orders])
@endsection
