@extends('layouts.structure')
@section('structure-description', $variant->localUnit->name)

@section('structure-content')
    <form class="panel structure-create-page structure-form" method="POST"
        action="{{ route('orders.store', ['material' => $variant->id] + $filters) }}">
        @csrf
        <input type="hidden" name="request_key" value="{{ is_string(old('request_key')) ? old('request_key') : (string) \Illuminate\Support\Str::uuid() }}">
        <x-ui.form-header :title="$variant->product" icon="package" />
        <fieldset>
            <dl class="structure-details">
                <div><dt>Variante</dt><dd>{{ $variant->variant }}</dd></div>
                <div><dt>Beneficiário</dt><dd>{{ $beneficiary }}</dd></div>
                <div><dt>Retirada</dt><dd>{{ $variant->pickup_location }}</dd></div>
                <div><dt>Unidades disponíveis</dt><dd>{{ $variant->available() }}</dd></div>
            </dl>
            @if($variant->available() > 0)
                <x-ui.input name="quantity" label="Quantidade" type="number" icon="list" min="1" :max="$variant->available()" step="1"
                    :value="is_scalar(old('quantity', 1)) ? old('quantity', 1) : ''" :error="$errors->first('quantity')"
                    hint="A secretaria separa as unidades após confirmar o pedido." required />
            @else
                <p>O estoque disponível para esta variante foi reservado.</p>
            @endif
            <div class="account-actions">
                @if($variant->available() > 0)<x-ui.button type="submit" icon="check">Enviar solicitação</x-ui.button>@endif
                <x-ui.button :href="route('orders.catalog.index', $filters)" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
            </div>
        </fieldset>
    </form>
@endsection
