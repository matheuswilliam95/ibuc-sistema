@extends('layouts.structure')
@section('structure-description', 'Consulta básica da turma autorizada. Dados restritos não fazem parte desta lista.')
@section('structure-actions')
<x-ui.button :href="route('structure.classrooms', ['region' => $region?->id])" variant="secondary" icon="arrow-left">Voltar às turmas</x-ui.button>
@endsection
@section('structure-content')
<livewire:classroom-roster :classroom-id="$classroom->id" />
@endsection
