@extends('layouts.structure')
@section('structure-description', $class->name.' · '.$class->localUnit->name)

@section('structure-content')
    <form class="panel structure-create-page structure-form" method="POST"
          action="{{ route('calendar.attendance.save', $routeKeys + $filters) }}">
        @csrf
        <x-ui.form-header title="Marcar presença e faltas" icon="list" />
        <fieldset>
            @include('calendar.attendance.date')
            @if($marks->hasPages())
                <p>Salve as marcações desta página antes de avançar.</p>
            @endif
            @foreach($marks as $mark)
                @if($mark->is_finalized)
                    <div class="structure-record-actions">
                        <strong>{{ $mark->person->name }}</strong>
                        <x-ui.badge :tone="$mark->status->tone()">{{ $mark->status->label() }}</x-ui.badge>
                    </div>
                @else
                    @php($field = 'rows.'.$mark->id.'.status')
                    <input type="hidden" name="rows[{{ $mark->id }}][version]" value="{{ $mark->version }}">
                    <x-ui.select :id="$field" :name="'rows['.$mark->id.'][status]'" :label="$mark->person->name"
                        icon="check" :error="$errors->first($field)" required>
                        @foreach(\App\Attendance\AttendanceStatus::cases() as $state)
                            <option value="{{ $state->value }}" @selected(old($field, $mark->status->value) === $state->value)>{{ $state->label() }}</option>
                        @endforeach
                    </x-ui.select>
                @endif
            @endforeach
            @if($marks->getCollection()->contains('is_finalized', true))
                <p>Marcações finalizadas podem ser corrigidas após o fechamento da chamada da turma.</p>
            @endif
            <div class="account-actions">
                @if($marks->getCollection()->contains('is_finalized', false))
                    <x-ui.button type="submit" icon="check">Salvar rascunho</x-ui.button>
                @endif
                <x-ui.button :href="route('calendar.attendance.show', $routeKeys + $filters)" variant="secondary" icon="arrow-left">Voltar à chamada</x-ui.button>
            </div>
            @include('enrollment.partials.pagination', ['pages' => $marks])
        </fieldset>
    </form>
@endsection
