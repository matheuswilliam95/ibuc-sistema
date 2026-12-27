<section class="panel structure-record">
    <x-ui.form-header title="Pedidos a entregar" icon="package" />
    @forelse($deliveries as $order)
        <div class="access-person">
            <div><strong>{{ $order->product }} · {{ $order->variant }}</strong>
                <p>{{ $order->beneficiary?->name ?? $order->requester->name }} · {{ $order->remaining() }} {{ $order->remaining() === 1 ? 'unidade pendente' : 'unidades pendentes' }}</p>
                <x-ui.badge :tone="$order->status->tone()">{{ $order->status->label() }}</x-ui.badge>
            </div>
            <x-ui.button :href="route('orders.fulfillment.delivery.create', ['order' => $order->public_id, 'region' => $region->id])"
                :aria-label="'Registrar entrega de '.$order->product" variant="secondary" icon="arrow-right">Registrar entrega</x-ui.button>
        </div>
    @empty
        <p>Nenhum pedido disponível para retirada neste núcleo.</p>
    @endforelse
    <div><x-ui.button :href="route('orders.fulfillment.index', ['region' => $region->id])" variant="secondary" icon="list">Atender pedidos</x-ui.button></div>
</section>
