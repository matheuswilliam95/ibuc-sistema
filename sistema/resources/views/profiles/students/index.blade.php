@extends('layouts.structure')
@section('structure-description', 'Consulte os alunos nas turmas do seu contexto.')

@section('structure-content')
    @include('profiles.partials.search', ['action' => route('profiles.students.index')])
    <div class="structure-records">
        @forelse($students as $student)
            <article class="panel structure-record">
                <h2>{{ $student->name }}</h2>
                <div><x-ui.button :href="route('profiles.students.show', ['person' => $student->id, 'page' => $students->currentPage()] + $filters)"
                    variant="secondary" icon="arrow-right">Abrir perfil do aluno</x-ui.button></div>
            </article>
        @empty
            <div class="panel structure-empty"><p>Nenhum aluno encontrado nesta seleção.</p></div>
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $students])
@endsection
