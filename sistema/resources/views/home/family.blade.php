@extends('layouts.structure')
@section('structure-description', 'Acompanhe a agenda e as pendências do dependente selecionado.')

@section('structure-actions')
    <x-ui.button :href="route('profiles.students.show', ['person' => $binding->dependent_person_id])" variant="secondary" icon="user">Perfil do aluno</x-ui.button>
@endsection

@section('structure-content')
    @if($dependents->count() > 1)
        <section class="panel structure-record">
            <x-ui.form-header title="Dependente" icon="users" />
            <form class="structure-context-form" method="POST" action="{{ route('access.activate') }}">
                @csrf
                <input type="hidden" name="kind" value="family">
                <x-ui.select name="reference_id" label="Quem você quer acompanhar?" icon="user" required>
                    @foreach($dependents as $link)
                        <option value="{{ $link->id }}" @selected($link->id === $binding->id)>{{ $link->dependent->name }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.button type="submit" icon="arrow-right">Trocar dependente</x-ui.button>
            </form>
        </section>
    @endif

    <div class="structure-records">
        <section class="panel structure-record">
            <x-ui.form-header title="Próximo evento" icon="calendar" />
            @if($nextEvent)
                @php($startsAt = $nextEvent->starts_at->setTimezone($timezone))
                <div class="structure-card-heading">
                    <strong>{{ $nextEvent->title() }}</strong>
                    <x-ui.badge :tone="$nextEvent->event->mandatory ? 'info' : 'neutral'">{{ $nextEvent->event->mandatory ? 'Obrigatório' : 'Facultativo' }}</x-ui.badge>
                </div>
                <p><time datetime="{{ $startsAt->toIso8601String() }}">{{ $startsAt->format('d/m/Y \à\s H:i') }}</time></p>
                @if($nextEvent->location())<p>{{ $nextEvent->location() }}</p>@endif
                <div class="structure-record-actions">
                    <x-ui.button :href="route('calendar.occurrences.show', ['event' => $nextEvent->event->public_id,
                        'occurrence' => $nextEvent->public_id, 'month' => $startsAt->format('Y-m')])" icon="arrow-right">Abrir evento</x-ui.button>
                    <x-ui.button :href="route('calendar.index')" variant="secondary" icon="calendar">Ver agenda</x-ui.button>
                </div>
            @else
                <p>Nenhum evento futuro para este dependente.</p>
                <div><x-ui.button :href="route('calendar.index')" variant="secondary" icon="calendar">Ver agenda</x-ui.button></div>
            @endif
        </section>

        @if($pendingAcknowledgements !== null)
            @include('home.partials.acknowledgements')
        @endif

        <section class="panel structure-record">
            <x-ui.form-header title="Pedidos em andamento" icon="package" />
            @forelse($orders as $order)
                <div class="access-person">
                    <div><strong>{{ $order->product }}</strong><p>{{ $order->variant }}</p>
                        <x-ui.badge :tone="$order->status->tone()">{{ $order->status->label() }}</x-ui.badge>
                    </div>
                    <x-ui.button :href="route('orders.show', ['order' => $order->public_id])" :aria-label="'Ver pedido de '.$order->product" variant="secondary" icon="arrow-right">Ver pedido</x-ui.button>
                </div>
            @empty
                <p>Nenhum pedido em andamento para este dependente.</p>
            @endforelse
            <div><x-ui.button :href="route('orders.index')" variant="secondary" icon="list">Ver meus pedidos</x-ui.button></div>
        </section>
    </div>
@endsection
