@extends('layouts.structure', ['showRegionalSelection' => false, 'isStructureForm' => true, 'focusRegionalSelection' => true])
@section('structure-description', $unit->name.' · Anexe a ficha assinada em papel para efetivar a matrícula.')

@section('structure-actions')
    <x-ui.button :href="route('enrollment.staff.direct.index', $filters)" variant="secondary" icon="arrow-left">Aguardando assinatura</x-ui.button>
@endsection

@section('structure-content')
    <article class="panel structure-record">
        <x-ui.form-header :title="$details['child_name']" icon="user" />
        <dl class="structure-details structure-record-details">
            <div><dt>Responsável</dt><dd>{{ $details['guardian_name'] }}</dd></div>
            <div><dt>Turma</dt><dd>{{ $classroom->name }}</dd></div>
            <div><dt>Oferta</dt><dd>{{ $classroom->offering->name }}</dd></div>
            <div><dt>Referência da ficha</dt><dd>{{ $draft->documentReference() }}</dd></div>
        </dl>
        <div class="account-actions">
            <x-ui.button :href="route('enrollment.staff.direct.sheet', $draftRoute)" variant="secondary" icon="book">Abrir ficha para impressão</x-ui.button>
            <x-ui.button :href="route('enrollment.staff.direct.edit', $draftRoute)" variant="ghost" icon="text">Revisar dados ou turma</x-ui.button>
        </div>
    </article>

    <article class="panel waitlist-card">
        <header class="waitlist-card-heading">
            <img class="waitlist-section-art" src="{{ asset('brand/lista-de-espera/uso-dos-dados.webp') }}" width="80" height="80" alt="" decoding="async">
            <h2 id="signed-enrollment-title">Ficha assinada em papel</h2>
        </header>
        @include('enrollment.partials.signature-fields', [
            'action' => route('enrollment.staff.direct.confirm', $draftRoute),
            'version' => $draft->version, 'reference' => $draft->documentReference(), 'illustrated' => true,
        ])
    </article>
@endsection
