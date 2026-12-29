@extends('layouts.structure', ['showRegionalSelection' => false, 'isStructureForm' => true])
@section('structure-description', 'Digitalize o documento após a assinatura em papel.')

@section('structure-actions')
    <x-ui.button :href="route('waitlist.entries.sheet', ['entry' => $entry->id] + $listRoute)" variant="secondary" icon="book">Imprimir ficha preenchida</x-ui.button>
    <x-ui.button :href="route('waitlist.entries.show', ['entry' => $entry->id] + $listRoute)" variant="secondary" icon="arrow-left">Voltar à solicitação</x-ui.button>
@endsection

@section('structure-content')
    <article class="panel structure-record">
        <x-ui.form-header :title="$details['child_name']" icon="user" />
        <dl class="structure-details structure-record-details">
            <div><dt>Turma</dt><dd>{{ $entry->preparedClassroom->name }}</dd></div>
            <div><dt>Oferta</dt><dd>{{ $entry->preparedClassroom->offering->name }}</dd></div>
            <div><dt>Responsável informado</dt><dd>{{ $details['guardian_name'] }}</dd></div>
        </dl>
        <x-ui.button :href="route('waitlist.entries.enroll.form', ['entry' => $entry->id] + $listRoute)" variant="secondary" icon="users">Revisar turma e cadastro</x-ui.button>
    </article>

    <article class="panel structure-create-page">
        <x-ui.form-header title="Documento assinado em papel" icon="book" />
        @include('enrollment.partials.signature-fields', [
            'action' => route('waitlist.entries.enroll', ['entry' => $entry->id] + $listRoute),
            'version' => $entry->preparation_version,
            'reference' => 'Solicitação '.$entry->id.' · Preparação '.$entry->preparation_version,
        ])
    </article>
@endsection
