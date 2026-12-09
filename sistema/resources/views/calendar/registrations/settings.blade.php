@extends('layouts.structure')
@section('structure-description', $item->scope_label)

@section('structure-content')
    <form class="panel structure-create-page structure-form" method="POST"
        action="{{ route('calendar.registrations.update', ['event' => $item->public_id, 'occurrence' => $date->public_id] + $filters) }}">
        @csrf
        <x-ui.form-header title="Vagas e período de inscrição" icon="calendar" />
        <fieldset>
            @include('calendar.registrations.date')
            <x-ui.input name="capacity" type="number" label="Total de vagas" icon="users" min="1" max="10000" step="1" required
                hint="Quando as vagas acabam, os próximos participantes entram na lista de espera."
                :value="is_scalar(old('capacity', $window?->capacity)) ? old('capacity', $window?->capacity) : ''" :error="$errors->first('capacity')" />
            <div class="structure-form-row">
                @php
                    $opens = old('opens_at', ($window?->opens_at ?? now())->setTimezone($timezone)->format('Y-m-d\TH:i'));
                    $closes = old('closes_at', ($window?->deadline($date) ?? $date->starts_at)->setTimezone($timezone)->format('Y-m-d\TH:i'));
                @endphp
                <x-ui.input name="opens_at" label="Abertura das inscrições" type="datetime-local" icon="calendar" required
                    :value="is_string($opens) ? $opens : ''" :error="$errors->first('opens_at')" />
                <x-ui.input name="closes_at" label="Encerramento das inscrições" type="datetime-local" icon="clock" required
                    :value="is_string($closes) ? $closes : ''" :error="$errors->first('closes_at')" />
            </div>
            <div class="account-actions">
                <x-ui.button type="submit" icon="check">Salvar inscrições</x-ui.button>
                <x-ui.button :href="route('calendar.publications.show', ['event' => $item->public_id] + $filters)" variant="secondary" icon="arrow-left">Voltar às datas</x-ui.button>
            </div>
        </fieldset>
    </form>
@endsection
