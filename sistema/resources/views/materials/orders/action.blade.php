@extends('layouts.structure')
@section('structure-description', $record->localUnit->name)

@php
    $orderRoute = ['order' => $record->public_id] + $filters;
    $cancelling = $action === \App\Materials\OrderAction::Cancel;
@endphp

@section('structure-content')
    <form class="panel structure-create-page structure-form" method="POST"
        action="{{ route($area.'.transition', $orderRoute + ($fulfillment ? ['operation' => $action->value] : [])) }}">
        @csrf
        <input type="hidden" name="request_key" value="{{ is_string(old('request_key')) ? old('request_key') : (string) \Illuminate\Support\Str::uuid() }}">
        <input type="hidden" name="version" value="{{ is_scalar(old('version')) ? old('version') : $record->version }}">
        <x-ui.form-header :title="$action->label()" :icon="$cancelling ? 'close' : 'check'" />
        <fieldset>
            @include('materials.orders.summary')
            @if($cancelling)
                <p>O cancelamento afeta as {{ $record->remaining() }} unidade(s) pendente(s).</p>
                <x-ui.textarea name="reason" label="Motivo do cancelamento" icon="message" rows="3" minlength="3" maxlength="250"
                    :error="$errors->first('reason')" required />
            @else
                <p>Situação após salvar · {{ $action->destination()->label() }}</p>
            @endif
            <div class="account-actions">
                <x-ui.button type="submit" :variant="$cancelling ? 'danger' : 'primary'" :icon="$cancelling ? 'close' : 'check'">{{ $action->label() }}</x-ui.button>
                <x-ui.button :href="route($area.'.show', $orderRoute)" variant="secondary" icon="arrow-left">Voltar ao pedido</x-ui.button>
            </div>
        </fieldset>
    </form>
@endsection
