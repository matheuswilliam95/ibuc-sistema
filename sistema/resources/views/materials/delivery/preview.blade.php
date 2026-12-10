@extends('layouts.structure')
@section('structure-description', $record->localUnit->name)

@php($orderRoute = ['order' => $record->public_id] + $filters)

@section('structure-content')
    <form class="panel structure-create-page structure-form" method="POST" action="{{ route('orders.fulfillment.delivery.store', $orderRoute) }}">
        @csrf
        <input type="hidden" name="confirmation" value="{{ $ticket }}">
        <x-ui.form-header title="Confirmação de entrega" icon="check" />
        <fieldset>
            @include('materials.orders.summary')
            <dl class="structure-details">
                <div><dt>Recebedor</dt><dd>{{ $receiver }}</dd></div>
                <div><dt>Unidades nesta entrega</dt><dd>{{ $quantity }}</dd></div>
                <div><dt>Saldo após confirmar</dt><dd>{{ $record->remaining() - $quantity }}</dd></div>
            </dl>
            <div class="account-actions">
                <x-ui.button type="submit" icon="check">Confirmar entrega</x-ui.button>
                <x-ui.button :href="route('orders.fulfillment.delivery.create', $orderRoute)" variant="secondary" icon="arrow-left">Voltar à entrega</x-ui.button>
            </div>
        </fieldset>
    </form>
@endsection
