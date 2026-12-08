@extends('layouts.structure')
@section('structure-actions')
    <x-ui.button :href="route('profiles.collaborators.index', $filters)" variant="secondary" icon="arrow-left">Voltar aos colaboradores</x-ui.button>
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
