@extends('layouts.structure')
@section('structure-description', $unit->name.' · '.$region->name)

@section('structure-actions')
    <x-ui.button :href="route('responsibilities.index', $boardRoute)" variant="secondary" icon="arrow-left">Voltar ao quadro</x-ui.button>
@endsection

@section('structure-content')
    <section class="panel structure-record">
        <x-ui.form-header title="Atribuições vigentes cadastradas anteriormente" icon="list" />
        <p>Confira os nomes e as lotações antes de registrar a composição no quadro.</p>
        @forelse($assignments as $assignment)
            <div class="access-person">
                <div>
                    <strong>{{ $assignment->user->name }}</strong>
                    <p>{{ \App\Access\RoleCatalog::LABELS[$assignment->role] }}{{ $assignment->classroom ? ' · '.$assignment->classroom->name.' · '.$assignment->classroom->level->name : '' }}</p>
                </div>
                <time datetime="{{ $assignment->starts_at->toIso8601String() }}">{{ $assignment->starts_at->setTimezone($region->timezone)->format('d/m/Y') }}</time>
            </div>
        @empty
            <p>Nenhuma lotação anterior para conferência neste núcleo.</p>
        @endforelse
    </section>
@endsection
