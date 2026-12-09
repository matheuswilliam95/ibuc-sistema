@extends('layouts.structure')
@section('structure-description', $item->scope_label)

@section('structure-content')
    <form class="panel structure-create-page structure-form" method="POST"
        action="{{ route('calendar.occurrences.cancel.store', ['event' => $item->public_id, 'occurrence' => $date->public_id] + $filters) }}">
        @include('calendar.occurrences.fields')
        <x-ui.form-header title="Cancelar somente esta data" icon="calendar" />
        <fieldset>
            <x-ui.alert tone="warning" :title="$date->title()">
                <time datetime="{{ $date->starts_at->toIso8601String() }}">{{ $date->starts_at->setTimezone($item->timezone)->format('d/m/Y \à\s H:i') }}</time>
                · {{ $item->timezone }}
            </x-ui.alert>
            <p>Esta data ficará indisponível para inscrições e chamada. Os destinatários receberão um aviso com o motivo.</p>
            <x-ui.textarea name="reason" label="Motivo para os participantes" icon="message" rows="4" maxlength="500"
                :error="$errors->first('reason')" required>{{ is_string(old('reason')) ? old('reason') : '' }}</x-ui.textarea>
            <div class="account-actions">
                <x-ui.button type="submit" variant="danger" icon="close">Confirmar cancelamento</x-ui.button>
                <x-ui.button :href="route('calendar.publications.show', ['event' => $item->public_id] + $filters)" variant="secondary" icon="arrow-left">Voltar às datas</x-ui.button>
            </div>
        </fieldset>
    </form>
@endsection
