@extends('layouts.structure')
@section('structure-description', $variant->product.' · '.$variant->variant)

@section('structure-content')
    <form class="panel structure-create-page structure-form" method="POST"
        action="{{ route('orders.fulfillment.catalog.update', ['material' => $variant->id] + $filters) }}">
        @csrf
        <input type="hidden" name="version" value="{{ is_scalar(old('version')) ? old('version') : $variant->version }}">
        <x-ui.form-header title="Contagem de estoque" icon="package" />
        <fieldset>
            <p>{{ $variant->reserved }} unidade(s) reservada(s) para pedidos confirmados.</p>
            <x-ui.input name="on_hand" type="number" label="Unidades no estoque" icon="list" min="0" max="2147483647" step="1"
                :value="is_scalar(old('on_hand', $variant->on_hand)) ? old('on_hand', $variant->on_hand) : ''"
                hint="Inclua as unidades reservadas na contagem." :error="$errors->first('on_hand')" required />
            <x-ui.select name="active" label="Disponibilidade no catálogo" icon="check" :error="$errors->first('active')" required>
                <option value="1" @selected(old('active', $variant->active))>Publicado</option>
                <option value="0" @selected(!old('active', $variant->active))>Pausado</option>
            </x-ui.select>
            <div class="account-actions">
                <x-ui.button type="submit" icon="check">Salvar estoque</x-ui.button>
                <x-ui.button :href="route('orders.fulfillment.catalog.index', $filters)" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
            </div>
        </fieldset>
    </form>
@endsection
