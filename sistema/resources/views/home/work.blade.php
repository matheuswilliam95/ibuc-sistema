@extends('layouts.structure')
@section('structure-description', 'Acesse as pendências e os atalhos da sua função.')

@section('structure-actions')
    <x-ui.button :href="route('profiles.collaborators.show', ['assignment' => $binding->id, 'region' => $region?->id])" variant="secondary" icon="user">Meu perfil</x-ui.button>
@endsection

@section('structure-content')
    @if($calls !== null || $deliveries !== null || $pendingAcknowledgements !== null)
        <div class="structure-records">
            @if($calls !== null)
                <section class="panel structure-record">
                    <x-ui.form-header title="Chamadas pendentes" icon="list" />
                    @forelse($calls as $call)
                        @php($startsAt = $call->starts_at->setTimezone($region->timezone))
                        <div class="access-person">
                            <div><strong>{{ $call->title() }}</strong>
                                <p><time datetime="{{ $startsAt->toIso8601String() }}">{{ $startsAt->format('d/m/Y \à\s H:i') }}</time></p>
                                <x-ui.badge :tone="$call->has_classroom_list ? 'warning' : 'neutral'">{{ $call->has_classroom_list ? 'Em andamento' : 'A iniciar' }}</x-ui.badge>
                            </div>
                            <x-ui.button :href="route($call->has_classroom_list ? 'calendar.attendance.show' : 'calendar.attendance.create', [
                                'event' => $call->event->public_id, 'occurrence' => $call->public_id, 'classroom' => $binding->classroom_id,
                                'region' => $region->id, 'month' => $startsAt->format('Y-m'), 'calendar' => 'classroom:'.$binding->classroom_id,
                            ])" :aria-label="'Abrir chamada de '.$call->title()" variant="secondary" icon="arrow-right">Abrir chamada</x-ui.button>
                        </div>
                    @empty
                        <p>Nenhuma chamada pendente na sua turma.</p>
                    @endforelse
                </section>
            @endif

            @if($deliveries !== null)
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
            @endif

            @if($pendingAcknowledgements !== null)
                @include('home.partials.acknowledgements')
            @endif
        </div>
    @endif

    <section class="panel structure-record">
        <x-ui.form-header title="Atalhos do cargo" icon="grid" />
        <div class="structure-record-actions">
            @if(\App\Treasury\TreasuryAccess::allows($binding, \App\Treasury\TreasuryAccess::VIEW))
                <x-ui.button :href="route('treasury.overview')" icon="text">Abrir Tesouraria</x-ui.button>
            @endif
            @if($canReadWorkCalendar)
                <x-ui.button :href="route('calendar.index', ['region' => $region?->id])" variant="secondary" icon="calendar">Abrir agenda</x-ui.button>
            @endif
            @if($responsibilityUnit)
                <x-ui.button :href="route('responsibilities.index', ['unit' => $responsibilityUnit->id, 'region' => $region->id])" variant="secondary" icon="users">{{ $binding->role === 'unit_team' ? 'Minhas designações' : 'Responsáveis do núcleo' }}</x-ui.button>
            @endif
            @if($canFollowUp)
                <x-ui.button :href="route('calendar.followups.index', ['region' => $region?->id])" variant="secondary" icon="users">Acompanhar faltas</x-ui.button>
            @endif
            @if($canTrackAcknowledgements)
                <x-ui.button :href="route('announcements.acknowledgements.index', ['region' => $region?->id])" variant="secondary" icon="check">Acompanhar ciências</x-ui.button>
            @endif
            @if($canReviewCalendar)
                <x-ui.button :href="route('calendar.pastoral.index', ['region' => $region?->id])" variant="secondary" icon="calendar">Aprovações pastorais</x-ui.button>
            @endif
            @if($canManageOrganization)
                <x-ui.button :href="route('structure.index', ['region' => $region?->id])" variant="secondary" icon="building">Organização</x-ui.button>
            @endif
        </div>
    </section>
@endsection
