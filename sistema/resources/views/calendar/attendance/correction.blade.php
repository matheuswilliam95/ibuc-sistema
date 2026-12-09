@extends('layouts.structure')
@section('structure-description', $class->name.' · '.$class->localUnit->name)

@section('structure-content')
    <form class="panel structure-create-page structure-form" method="POST"
          action="{{ route('calendar.attendance.correct', $routeKeys + ['mark' => $entry->id] + $filters) }}">
        @csrf
        <input type="hidden" name="request_key" value="{{ is_string(old('request_key')) ? old('request_key') : (string) \Illuminate\Support\Str::uuid() }}">
        <input type="hidden" name="version" value="{{ $entry->version }}">
        <x-ui.form-header title="Correção após fechamento" icon="clock" />
        <fieldset>
            @include('calendar.attendance.date')
            <dl class="structure-details">
                <div><dt>Aluno</dt><dd>{{ $entry->person->name }}</dd></div>
                <div><dt>Marcação atual</dt><dd>{{ $entry->status->label() }}</dd></div>
            </dl>
            <x-ui.select name="status" label="Nova marcação" icon="check" :error="$errors->first('status')" required>
                <option value="">Selecione a marcação</option>
                @foreach(\App\Attendance\AttendanceStatus::cases() as $state)
                    @if($state !== \App\Attendance\AttendanceStatus::Unmarked && $state !== $entry->status)
                        <option value="{{ $state->value }}" @selected(old('status') === $state->value)>{{ $state->label() }}</option>
                    @endif
                @endforeach
            </x-ui.select>
            <x-ui.textarea name="reason" label="Motivo da correção" icon="message" rows="3" minlength="3" maxlength="300"
                hint="Registre o motivo administrativo. A chamada usa apenas os dados necessários ao registro de presença."
                :error="$errors->first('reason')" required>{{ is_string(old('reason')) ? old('reason') : '' }}</x-ui.textarea>
            <div class="account-actions">
                <x-ui.button type="submit" icon="check">Registrar correção</x-ui.button>
                <x-ui.button :href="route('calendar.attendance.show', $routeKeys + $filters)" variant="secondary" icon="arrow-left">Voltar à chamada</x-ui.button>
            </div>
        </fieldset>
    </form>
@endsection
