@extends('layouts.structure')
@section('structure-description', $record->localUnit->name)

@php($orderRoute = ['order' => $record->public_id] + $filters)

@section('structure-actions')
    <x-ui.button :href="route($area.'.index', $filters)" variant="secondary" icon="arrow-left">Voltar aos pedidos</x-ui.button>
@endsection

@section('structure-content')
    <section class="panel structure-record structure-create-page">
        <x-ui.form-header title="Situação do pedido" icon="package" />
        <div><x-ui.badge :tone="$record->status->tone()" dot>{{ $record->status->label() }}</x-ui.badge></div>
        @include('materials.orders.summary')
        <div class="account-actions">
            @if($fulfillment && $record->status->allowsDelivery())
                <x-ui.button :href="route('orders.fulfillment.delivery.create', $orderRoute)" icon="package">Registrar entrega</x-ui.button>
            @endif
            @foreach(\App\Materials\OrderAction::cases() as $action)
                @if($canChange && $action->allows($record->status, $fulfillment))
                    <x-ui.button :href="route($area.'.action', $orderRoute + ($fulfillment ? ['operation' => $action->value] : []))"
                        :variant="$action === \App\Materials\OrderAction::Cancel ? 'secondary' : 'primary'"
                        :icon="$action === \App\Materials\OrderAction::Cancel ? 'close' : 'check'">
                        {{ $action === \App\Materials\OrderAction::Cancel && $record->delivered_quantity > 0 ? 'Cancelar saldo pendente' : $action->label() }}
                    </x-ui.button>
                @endif
            @endforeach
        </div>
    </section>
    <section class="structure-records" aria-label="Histórico do pedido">
        @foreach($changes as $change)
            <article class="panel structure-record">
                <h2>{{ $change->status->label() }}</h2>
                <p><time datetime="{{ $change->recorded_at->toIso8601String() }}">{{ $change->recorded_at->setTimezone($record->localUnit->region->timezone)->format('d/m/Y \à\s H:i') }}</time></p>
                @if($change->quantity !== null)<p>{{ $change->quantity }} unidade(s) nesta entrega</p>@endif
                @if($fulfillment)
                    @if($change->receiver)
                        <dl class="structure-details">
                            <div><dt>Recebedor</dt><dd>{{ $change->receiver }}</dd></div>
                            <div><dt>Atendente</dt><dd>{{ $change->actor->name }}</dd></div>
                        </dl>
                    @else
                        <p>Registro feito por {{ $change->actor->name }}</p>
                    @endif
                    @if($change->reason)<p>{{ $change->reason }}</p>@endif
                @endif
            </article>
        @endforeach
        @if(!$changes->hasMorePages())
            <article class="panel structure-record">
                <h2>Solicitação registrada</h2>
                <p>{{ $record->created_at->setTimezone($record->localUnit->region->timezone)->format('d/m/Y \à\s H:i') }}</p>
                @if($fulfillment)<p>Solicitante {{ $record->requester->name }}</p>@endif
            </article>
        @endif
    </section>
    @include('enrollment.partials.pagination', ['pages' => $changes])
@endsection
