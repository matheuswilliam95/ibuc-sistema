@extends('layouts.structure')
@section('structure-description', $record->name.' · '.$record->link->recipient)
@section('structure-actions')
    <x-ui.button :href="route('accounts.staff.index', $filters)" variant="secondary" icon="arrow-left">Voltar aos convites</x-ui.button>
@endsection

@section('structure-content')
    <article class="panel structure-record">
        <x-ui.form-header title="Atribuição proposta" icon="users" />
        <h2>{{ $record->assignment->user->name }}</h2>
        <div><x-ui.badge tone="neutral" dot>{{ $record->statusLabel() }}</x-ui.badge></div>
        @include('staff.placement')
        @if($record->replaces)<p>Substituição de {{ $record->replaces->user->name }}.</p>@endif
        @if($record->assignment->decision_reference)<p>Referência da decisão · {{ $record->assignment->decision_reference }}</p>@endif
        @if($record->assignment->status !== 'revoked')
            <div><x-ui.button :href="route('access.assignments', ['region' => $region->id])" variant="secondary" icon="lock">Gerenciar atribuições</x-ui.button></div>
        @endif
    </article>

    @if($record->statusLabel() === 'Aguardando aprovação')
        <article class="panel structure-create-page">
            <x-ui.form-header title="Decisão da direção" icon="check-circle" />
            <form method="POST" action="{{ route('accounts.staff.approve', ['invitation' => $record->id] + $filters) }}" class="structure-form">
                @csrf
                <fieldset>
                    <x-ui.input name="reference" label="Referência fictícia" icon="hash" :value="old('reference')" :error="$errors->first('reference')"
                        hint="Use DEMO- seguido de letras, números ou hífens." maxlength="40" autocomplete="off" required />
                    <x-ui.button type="submit" icon="check">Aprovar atribuição</x-ui.button>
                </fieldset>
            </form>
        </article>
    @endif
@endsection
