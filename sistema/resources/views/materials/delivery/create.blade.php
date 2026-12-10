@extends('layouts.structure')
@section('structure-description', $record->localUnit->name)

@php($orderRoute = ['order' => $record->public_id] + $filters)

@section('structure-content')
    <form class="panel structure-create-page structure-form" method="POST" action="{{ route('orders.fulfillment.delivery.preview', $orderRoute) }}">
        @csrf
        <input type="hidden" name="request_key" value="{{ is_string(old('request_key')) ? old('request_key') : (string) \Illuminate\Support\Str::uuid() }}">
        <input type="hidden" name="version" value="{{ is_scalar(old('version')) ? old('version') : $record->version }}">
        <x-ui.form-header title="Entrega de material" icon="package" />
        <fieldset>
            @include('materials.orders.summary')
            <x-ui.input name="quantity" label="Quantidade a entregar" type="number" icon="list" min="1" :max="$record->remaining()" step="1"
                :value="is_scalar(old('quantity', 1)) ? old('quantity', 1) : ''" :error="$errors->first('quantity')" required />
            <x-ui.input name="receiver" label="Nome do recebedor" icon="user" minlength="3" maxlength="100"
                :error="$errors->first('receiver')" required />
            <div class="account-actions">
                <x-ui.button type="submit" icon="list">Conferir entrega</x-ui.button>
                <x-ui.button :href="route('orders.fulfillment.show', $orderRoute)" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
            </div>
        </fieldset>
    </form>
@endsection
