@extends('layouts.structure')
@section('structure-description', 'Consulte a equipe e as atribuições vigentes no seu contexto.')

@section('structure-content')
    @include('profiles.partials.search', ['action' => route('profiles.collaborators.index')])
    <div class="structure-records">
        @forelse($members as $member)
            <article class="panel structure-record">
                <h2>{{ $member->user->name }}</h2>
                <p>{{ \App\Access\RoleCatalog::LABELS[$member->role] }} · {{ $member->classroom?->name ?? $member->localUnit?->name ?? $member->region?->name ?? 'Estrutura global' }}</p>
                <div><x-ui.button :href="route('profiles.collaborators.show', ['assignment' => $member->id, 'page' => $members->currentPage()] + $filters)"
                    variant="secondary" icon="arrow-right">Abrir perfil do colaborador</x-ui.button></div>
            </article>
        @empty
            <div class="panel structure-empty"><p>Nenhum colaborador encontrado nesta seleção.</p></div>
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $members])
@endsection
