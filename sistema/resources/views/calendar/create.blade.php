@extends('layouts.structure')
@section('structure-description', $secretary ? 'Escolha quem receberá o evento no seu núcleo.' : 'Escolha a agenda de origem, o público e o horário do evento.')

@section('structure-content')
    @php
        $startsAt = old('starts_at', $fields['starts_at'] ?? '');
        $endsAt = old('ends_at', $fields['ends_at'] ?? '');
    @endphp
    <form class="panel structure-create-page structure-form" method="POST" action="{{ route('calendar.store', $filters) }}">
        @csrf
        <input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">
        <x-ui.form-header title="Dados do evento" icon="calendar" />
        <fieldset>
            <x-ui.input name="title" label="Título" icon="text" maxlength="140" :value="is_string(old('title')) ? old('title') : ''" :error="$errors->first('title')" required />
            <x-ui.select name="origin_scope" label="Agenda de origem" icon="calendar" :error="$errors->first('origin_scope')" required>
                @foreach($scopes as $key => $scope)<option value="{{ $key }}" @selected(old('origin_scope', $fields['origin_scope']) === $key)>{{ $scope->label }}</option>@endforeach
            </x-ui.select>
            <div class="structure-form-row">
                <x-ui.select name="audience" label="Público do evento" icon="users" :error="$errors->first('audience')" required>
                    @if($secretary)<option value="">Selecione o público</option>@endif
                    @foreach(\App\Announcements\Audience::cases() as $audience)
                        <option value="{{ $audience->value }}" @selected(old('audience', $secretary ? '' : 'community') === $audience->value)>{{ $audience->label() }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.select name="mandatory" label="Participação" icon="check" :error="$errors->first('mandatory')" required>
                    <option value="">Selecione a participação</option>
                    <option value="1" @selected(old('mandatory') === '1')>Obrigatória</option>
                    <option value="0" @selected(old('mandatory') === '0')>Facultativa</option>
                </x-ui.select>
            </div>
            @if($secretary)
                @php($recipientScope = old('recipient_scope', $fields['recipient_scope'] ?? ''))
                <x-ui.select name="recipient_scope" label="Grupos que receberão" icon="users"
                    :error="$errors->first('recipient_scope')" data-calendar-recipient-scope
                    :aria-controls="$recipientOptions ? 'calendar-recipient-classrooms' : null" required>
                    <option value="">Selecione os grupos</option>
                    <option value="unit" @selected($recipientScope === 'unit')>Todo o núcleo</option>
                    @if($recipientOptions)
                        <option value="classrooms" @selected($recipientScope === 'classrooms')>Turmas selecionadas</option>
                    @endif
                </x-ui.select>
                @if($recipientOptions)
                    @php($chosen = (array) old('recipient_classroom_ids', $fields['recipient_classroom_ids'] ?? []))
                    @php($recipientError = $errors->first('recipient_classroom_ids') ?: $errors->first('recipient_classroom_ids.*'))
                    <div id="calendar-recipient-classrooms" data-calendar-recipient-classrooms>
                        <fieldset @if($recipientError) aria-describedby="calendar-recipient-error" @endif>
                            <legend class="field__label">Turmas do núcleo</legend>
                            <div class="announcement-choices">
                                @foreach($recipientOptions as $scope)
                                    <label class="announcement-choice">
                                        <input type="checkbox" name="recipient_classroom_ids[]" value="{{ $scope->classroomId }}"
                                            @checked(in_array((string) $scope->classroomId, $chosen, true))>
                                        <span>{{ $scope->label }}</span>
                                    </label>
                                @endforeach
                            </div>
                            @if($recipientError)<p id="calendar-recipient-error" class="field__message field__message--error">{{ $recipientError }}</p>@endif
                        </fieldset>
                    </div>
                @endif
            @endif
            <x-ui.select name="timezone" label="Fuso horário do evento" icon="clock" :error="$errors->first('timezone')" required>
                @foreach($zones as $zone)<option value="{{ $zone }}" @selected(old('timezone', $fields['timezone']) === $zone)>{{ str_replace('_', ' ', $zone) }}</option>@endforeach
            </x-ui.select>
            <div class="structure-form-row">
                <x-ui.input name="starts_at" type="datetime-local" label="Início" icon="calendar" :value="is_string($startsAt) ? $startsAt : ''"
                    :error="$errors->first('starts_at')" required />
                <x-ui.input name="ends_at" type="datetime-local" label="Fim" icon="clock" :value="is_string($endsAt) ? $endsAt : ''"
                    :error="$errors->first('ends_at')" required />
            </div>
            <div class="structure-form-row">
                <x-ui.select name="frequency" label="Repetição" icon="reset" :error="$errors->first('frequency')">
                    @foreach(\App\Calendar\SeriesFrequency::cases() as $frequency)
                        <option value="{{ $frequency->value }}" @selected(old('frequency', 'once') === $frequency->value)>{{ $frequency->label() }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.input name="occurrence_count" type="number" label="Total de datas" icon="hash" min="2" max="156" step="1"
                    hint="Preencha para eventos recorrentes. Inclua a primeira data na contagem."
                    :value="is_scalar(old('occurrence_count')) ? old('occurrence_count') : ''" :error="$errors->first('occurrence_count')" />
            </div>
            <x-ui.input name="location" label="Local" icon="pin" maxlength="180" :value="is_string(old('location')) ? old('location') : ''"
                :error="$errors->first('location')" optional />
            <x-ui.textarea name="body" label="Descrição do evento" icon="message" maxlength="4000" rows="4"
                :error="$errors->first('body')" optional>{{ is_string(old('body')) ? old('body') : '' }}</x-ui.textarea>
            <p class="field__message">Quando o núcleo exige aprovação pastoral, o evento aparece na agenda após a aprovação.</p>
            <div class="account-actions">
                <x-ui.button type="submit" icon="check">Enviar evento</x-ui.button>
                <x-ui.button :href="route('calendar.index', $filters).(isset($filters['day']) ? '#agenda-dia' : '')" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
            </div>
        </fieldset>
    </form>
@endsection
