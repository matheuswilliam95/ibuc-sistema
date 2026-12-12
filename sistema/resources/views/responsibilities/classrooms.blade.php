@extends('layouts.structure', ['isStructureForm' => true])
@section('structure-description', $designation->area->label().' · '.$unit->name)

@section('structure-content')
    <form method="POST" action="{{ route('responsibilities.classrooms.update', $recordRoute) }}" class="panel structure-record structure-create-page">
        @csrf
        @method('PATCH')
        <x-ui.form-header title="Turmas da designação" icon="book" />
        <p>A seleção vale para cada integrante. As atribuições concedidas em outros fluxos conservam sua vigência.</p>
        @include('responsibilities.classroom-options', ['selected' => old('classrooms', $designation->classrooms->modelKeys())])
        <div class="structure-record-actions">
            <x-ui.button type="submit" icon="check">Salvar lotação</x-ui.button>
            <x-ui.button :href="route('responsibilities.show', $recordRoute)" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
        </div>
    </form>
@endsection
