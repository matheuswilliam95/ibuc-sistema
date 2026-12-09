@extends('layouts.structure')
@section('structure-description', $class->name.' · '.$class->localUnit->name)

@section('structure-content')
    <form class="panel structure-create-page structure-form" method="POST"
          action="{{ route('calendar.attendance.store', $routeKeys + $filters) }}">
        @csrf
        <x-ui.form-header title="Lista de alunos da ocorrência" icon="users" />
        <fieldset>
            @include('calendar.attendance.date')
            @if($eligible > 0)
                <p>{{ $eligible }} {{ $eligible === 1 ? 'aluno com matrícula vigente' : 'alunos com matrícula vigente' }} no início do encontro.</p>
            @else
                <x-ui.alert tone="info" title="Turma sem alunos elegíveis">Confira a vigência das matrículas nesta data.</x-ui.alert>
            @endif
            <div class="account-actions">
                @if($eligible > 0)<x-ui.button type="submit" icon="check">Confirmar geração</x-ui.button>@endif
                <x-ui.button :href="route('calendar.attendance.index', \Illuminate\Support\Arr::except($routeKeys, ['classroom']) + $filters)"
                    variant="secondary" icon="arrow-left">Voltar às turmas</x-ui.button>
            </div>
        </fieldset>
    </form>
@endsection
