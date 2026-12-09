@extends('layouts.structure')
@section('structure-description', $contact->lesson->attendanceList->classroom->name)

@php($date = $contact->lesson->attendanceList->occurrence)

@section('structure-actions')
    <x-ui.button :href="route('calendar.followups.index', \Illuminate\Support\Arr::except($filters, ['page']))"
        variant="secondary" icon="arrow-left">Voltar às tarefas</x-ui.button>
    <x-ui.button :href="route('calendar.attendance.show', ['classroom' => $contact->lesson->classroom_id,
        'event' => $date->event->public_id, 'occurrence' => $date->public_id] + \Illuminate\Support\Arr::only($filters, ['region', 'month', 'calendar']))"
        variant="secondary" icon="list">Ver chamada</x-ui.button>
    @if($contact->isOpen())
        <x-ui.button :href="route('calendar.followups.create', ['contact' => $contact->id] + $filters)"
            icon="plus">Registrar tentativa</x-ui.button>
    @endif
@endsection

@section('structure-content')
    <section class="panel structure-record structure-create-page">
        <x-ui.form-header :title="$contact->mark->person->name" icon="message" />
        <div><x-ui.badge :tone="$contact->isOpen() ? 'warning' : 'neutral'" dot>{{ $contact->state() }}</x-ui.badge></div>
        <dl class="structure-details">
            <div><dt>Encontro</dt><dd>{{ $date->title() }}</dd></div>
            <div><dt>Lição</dt><dd>{{ $contact->lesson->number }}</dd></div>
            <div><dt>Data da aula</dt><dd>{{ $date->starts_at->setTimezone($date->event->timezone)->format('d/m/Y') }}</dd></div>
            <div><dt>Marcação atual</dt><dd>{{ $contact->mark->status->label() }}</dd></div>
            @if($contact->isOpen() && $contact->latestAttempt?->next_contact_on)
                <div><dt>Próximo contato</dt><dd>{{ $contact->latestAttempt->next_contact_on->format('d/m/Y') }}</dd></div>
            @endif
        </dl>
    </section>
    <section class="structure-records" aria-label="Histórico de tentativas">
        @forelse($attempts as $attempt)
            <article class="panel structure-record">
                <h2>{{ \App\Models\AbsenceContactAttempt::OUTCOMES[$attempt->outcome] }}</h2>
                <p>{{ $attempt->author->name }} · {{ $attempt->recorded_at->setTimezone($date->event->timezone)->format('d/m/Y \à\s H:i') }}</p>
                @if($attempt->note)<p>{{ $attempt->note }}</p>@endif
                @if($attempt->next_contact_on)<p>Retorno previsto em {{ $attempt->next_contact_on->format('d/m/Y') }}</p>@endif
            </article>
        @empty
            <div class="panel structure-empty"><h2>Histórico de tentativas</h2><p>Nenhum contato registrado.</p></div>
        @endforelse
    </section>
    @include('enrollment.partials.pagination', ['pages' => $attempts])
@endsection
