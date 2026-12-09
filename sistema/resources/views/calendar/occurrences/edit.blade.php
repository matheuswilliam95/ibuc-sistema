@extends('layouts.structure')
@section('structure-description', $item->scope_label)

@section('structure-content')
    <form class="panel structure-create-page structure-form" method="POST"
        action="{{ route('calendar.occurrences.update', ['event' => $item->public_id, 'occurrence' => $date->public_id] + $filters) }}">
        @include('calendar.occurrences.fields')
        <x-ui.form-header title="Alterar data do evento" icon="calendar" />
        <fieldset>
            @if($item->series)
                <x-ui.select name="scope" label="Aplicar alteração a" icon="list" required
                    hint="Na edição de várias datas, o deslocamento em dias e os novos horários valem para as próximas datas selecionadas. O histórico é preservado."
                    :error="$errors->first('scope')">
                    @foreach(\App\Calendar\OccurrenceScope::cases() as $scope)
                        <option value="{{ $scope->value }}" @selected(old('scope', 'one') === $scope->value)>{{ $scope->label() }}</option>
                    @endforeach
                </x-ui.select>
            @else
                <input type="hidden" name="scope" value="one">
            @endif
            <x-ui.input name="title" label="Título" icon="text" maxlength="140" required
                :value="is_string(old('title', $date->title())) ? old('title', $date->title()) : ''" :error="$errors->first('title')" />
            <p class="field__message">Horários em {{ $item->timezone }}</p>
            <div class="structure-form-row">
                @foreach(['starts_at' => 'Início', 'ends_at' => 'Fim'] as $field => $label)
                    @php($value = old($field, $date->{$field}->setTimezone($item->timezone)->format('Y-m-d\TH:i')))
                    <x-ui.input :name="$field" type="datetime-local" :label="$label" icon="calendar"
                        :value="is_string($value) ? $value : ''" :error="$errors->first($field)" required />
                @endforeach
            </div>
            <x-ui.input name="location" label="Local" icon="pin" maxlength="180" optional
                :value="is_string(old('location', $date->location())) ? old('location', $date->location()) : ''" :error="$errors->first('location')" />
            <x-ui.textarea name="body" label="Descrição do evento" icon="message" rows="4" maxlength="4000" optional
                :error="$errors->first('body')">{{ is_string(old('body', $date->body())) ? old('body', $date->body()) : '' }}</x-ui.textarea>
            <div class="account-actions">
                <x-ui.button type="submit" icon="check">Salvar alteração</x-ui.button>
                <x-ui.button :href="route('calendar.publications.show', ['event' => $item->public_id] + $filters)" variant="secondary" icon="arrow-left">Voltar às datas</x-ui.button>
            </div>
        </fieldset>
    </form>
@endsection
