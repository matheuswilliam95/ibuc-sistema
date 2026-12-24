@extends('layouts.structure')
@section('structure-actions')
    <x-ui.button :href="$teamBack ?? route('profiles.collaborators.index', $filters)" variant="secondary" icon="arrow-left">{{ $teamBack ? 'Voltar à ficha' : 'Voltar aos colaboradores' }}</x-ui.button>
@endsection

@section('structure-content')
    <article class="panel structure-record">
        <x-ui.form-header :title="$member->user->name" icon="user" />
        <dl class="structure-details">
            <div><dt>Função</dt><dd>{{ \App\Access\RoleCatalog::LABELS[$member->role] }}</dd></div>
            <div><dt>Lotação</dt><dd>{{ $member->region?->name ?? 'Estrutura global' }}{{ $member->localUnit ? ' · '.$member->localUnit->name : '' }}</dd></div>
            @if($member->classroom)<div><dt>Turma atribuída</dt><dd>{{ $member->classroom->name }}</dd></div>@endif
            <div><dt>Início da atribuição</dt><dd>{{ $member->starts_at->setTimezone($member->region?->timezone ?? config('app.timezone'))->format('d/m/Y') }}</dd></div>
            @if($member->ends_at)<div><dt>Fim da atribuição</dt><dd>{{ $member->ends_at->setTimezone($member->region?->timezone ?? config('app.timezone'))->format('d/m/Y H:i') }}</dd></div>@endif
        </dl>
    </article>
    @if($designations->isNotEmpty())
        <article class="panel structure-record">
            <x-ui.form-header title="Designações no núcleo" icon="users" />
            @foreach($designations as $designation)
                <div class="access-person">
                    <div>
                        <strong>{{ $designation->area->label() }}{{ $designation->level ? ' · '.$designation->level->name : '' }}</strong>
                        @if($designation->member_count === 2)<p>{{ $designation->members->map->displayName()->implode(' e ') }}</p>@endif
                        @if($designation->classrooms->isNotEmpty())<p>{{ $designation->classrooms->pluck('name')->implode(', ') }}</p>@endif
                        <p>{{ $designation->starts_at->setTimezone($region->timezone)->format('d/m/Y') }}{{ $designation->ends_at ? ' a '.$designation->ends_at->setTimezone($region->timezone)->format('d/m/Y') : '' }}</p>
                        <x-ui.badge>{{ \App\Models\UnitResponsibility::STATES[$designation->state()] }}</x-ui.badge>
                    </div>
                    <x-ui.button :href="route('responsibilities.show', ['unit' => $designation->local_unit_id, 'region' => $designation->region_id, 'designation' => $designation->id])"
                        variant="secondary" size="sm" icon="arrow-right">Ver designação</x-ui.button>
                </div>
            @endforeach
        </article>
    @endif
    @if($canEdit)
        <article class="panel structure-record">
            <x-ui.form-header title="Contato operacional" icon="phone" />
            <dl class="structure-details">
                <div><dt>Nome de preferência</dt><dd>{{ $profile?->preferred_name ?? 'A preencher' }}</dd></div>
                <div><dt>Telefone</dt><dd>{{ $profile?->phone ?? 'A preencher' }}</dd></div>
            </dl>
            <div><x-ui.button :href="route('profiles.collaborators.edit', ['assignment' => $member->id] + $filters)" icon="text">Editar contato</x-ui.button></div>
        </article>
    @endif
@endsection
