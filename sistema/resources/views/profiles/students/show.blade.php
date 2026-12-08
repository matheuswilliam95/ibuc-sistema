@extends('layouts.structure')
@section('structure-actions')
    <x-ui.button :href="$currentContext->kind === 'family' ? route('access.family') : route('profiles.students.index', $filters)"
        variant="secondary" icon="arrow-left">{{ $currentContext->kind === 'family' ? 'Voltar ao dependente' : 'Voltar aos alunos' }}</x-ui.button>
@endsection

@section('structure-content')
    <article class="panel structure-record">
        <x-ui.form-header :title="$student->name" icon="user" />
        <h2>Turmas vigentes</h2>
        <ul class="account-messages">
            @forelse($classrooms as $classroom)
                <li class="account-message">{{ $classroom->name }} · {{ $classroom->localUnit->name }}</li>
            @empty
                <li>Nenhuma turma vigente neste contexto.</li>
            @endforelse
        </ul>
    </article>

    @if($unit)
        <article class="panel structure-record">
            <x-ui.form-header title="Dados cadastrais" icon="list" />
            <dl class="structure-details">
                <div><dt>Núcleo do cadastro</dt><dd>{{ $unit->name }}</dd></div>
                <div><dt>Nascimento</dt><dd>{{ $profile?->birth_date ? \Illuminate\Support\Carbon::parse($profile->birth_date)->format('d/m/Y') : 'A preencher' }}</dd></div>
                <div><dt>Idade</dt><dd>{{ $profile?->birth_date ? $profile->age($unit->region->timezone).' anos' : 'A preencher' }}</dd></div>
                <div><dt>Cidade e UF</dt><dd>{{ $profile?->city ? $profile->city.' · '.$profile->state : 'A preencher' }}</dd></div>
            </dl>
            @if($canEdit)
                <div><x-ui.button :href="route('profiles.students.edit', ['person' => $student->id] + $filters)" icon="text">Editar dados cadastrais</x-ui.button></div>
            @endif
        </article>
        <article class="panel structure-record">
            <x-ui.form-header title="Responsáveis vigentes" icon="users" />
            <ul class="account-messages">
                @forelse($guardians as $guardian)
                    <li class="account-message"><strong>{{ $guardian->guardian->name }}</strong><p>{{ $contacts->get($guardian->id)?->phone ?? 'Telefone a preencher' }}</p></li>
                @empty
                    <li>Nenhum responsável vigente neste contexto.</li>
                @endforelse
            </ul>
        </article>
    @endif
@endsection
