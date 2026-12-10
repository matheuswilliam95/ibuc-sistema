@extends('layouts.structure')
@section('structure-description', $binding->localUnit->name)

@section('structure-content')
    <form class="panel structure-create-page structure-form" method="POST" action="{{ route('orders.fulfillment.catalog.store', $filters) }}">
        @csrf
        <x-ui.form-header title="Cadastro de material" icon="package" />
        <fieldset>
            <x-ui.input name="code" label="Código da variante" icon="text" maxlength="36"
                :value="is_scalar(old('code')) ? old('code') : ''" hint="Use letras, números e hífens." :error="$errors->first('code')" required />
            <x-ui.input name="product" label="Material" icon="package" maxlength="100"
                :value="is_scalar(old('product')) ? old('product') : ''" :error="$errors->first('product')" required />
            <x-ui.input name="variant" label="Variante ou tamanho" icon="list" maxlength="100"
                :value="is_scalar(old('variant')) ? old('variant') : ''" :error="$errors->first('variant')" required />
            <x-ui.input name="pickup_location" label="Local de retirada no núcleo" icon="pin" maxlength="140"
                :value="is_scalar(old('pickup_location')) ? old('pickup_location') : ''" :error="$errors->first('pickup_location')" required />
            <x-ui.input name="on_hand" label="Contagem inicial" type="number" icon="list" min="0" max="2147483647" step="1"
                :value="is_scalar(old('on_hand')) ? old('on_hand') : ''" :error="$errors->first('on_hand')" required />
            <div class="account-actions">
                <x-ui.button type="submit" icon="check">Cadastrar no catálogo</x-ui.button>
                <x-ui.button :href="route('orders.fulfillment.catalog.index', $filters)" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
            </div>
        </fieldset>
    </form>
@endsection
