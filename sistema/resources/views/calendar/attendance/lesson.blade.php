@extends('layouts.structure')
@section('structure-description', $class->name.' · '.$class->localUnit->name)

@section('structure-content')
    <form class="panel structure-create-page structure-form" method="POST" action="{{ route('calendar.attendance.lesson.store', $routeKeys + $filters) }}">
        @csrf
        <x-ui.form-header title="Lição do módulo" icon="book" />
        <fieldset>
            @include('calendar.attendance.date')
            <p>{{ $class->offering->module->name }} · {{ $class->offering->module->lesson_count }} lições</p>
            <x-ui.input name="number" label="Número da lição realizada" type="number" icon="list"
                :value="old('number')" min="1" :max="$class->offering->module->lesson_count" step="1" required
                hint="Use esta opção somente quando a turma tiver executado uma lição do módulo. As faltas sem justificativa nessa chamada abrem tarefas privadas de contato."
                :error="$errors->first('number')" />
            <div class="account-actions">
                <x-ui.button type="submit" icon="check">Vincular lição</x-ui.button>
                <x-ui.button :href="route('calendar.attendance.show', $routeKeys + $filters)" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
            </div>
        </fieldset>
    </form>
@endsection
