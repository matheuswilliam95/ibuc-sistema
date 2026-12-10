@extends('layouts.structure')
@section('structure-description', $version->announcement->region->name)

@section('structure-content')
    <article class="panel structure-record structure-create-page">
        <div class="structure-record-actions">
            @if($version->kind === \App\Announcements\AnnouncementKind::Guidance)<x-ui.badge>Orientação</x-ui.badge>@endif
            <x-ui.badge :tone="$version->priority->tone()" dot>{{ $version->priority->label() }}</x-ui.badge>
            <x-ui.badge>Versão {{ $version->number }}</x-ui.badge>
            @if(!$current)<x-ui.badge tone="neutral">Versão anterior</x-ui.badge>@endif
        </div>
        <h2>{{ $version->title }}</h2>
        <time class="announcement-time" datetime="{{ $version->published_at->toIso8601String() }}">
            {{ $version->published_at->setTimezone($version->announcement->region->timezone)->format('d/m/Y \à\s H:i') }}
        </time>
        <div class="announcement-message">{{ $version->body }}</div>
        @if($change = $version->announcement->calendarCancellation)
            <div><x-ui.button :href="route('calendar.occurrences.show', [
                'event' => $change->event->public_id, 'occurrence' => $change->anchor->public_id,
                'month' => $change->anchor->starts_at->setTimezone($version->announcement->region->timezone)->format('Y-m'),
            ])" variant="secondary" icon="calendar">Ver data na agenda</x-ui.button></div>
        @endif
        @if($meeting = $version->announcement->meetingOccurrence)
            <p>Decisão da ata · {{ $meeting->title() }}</p>
            <div><x-ui.button :href="route('calendar.staff.mine', [
                'event' => $meeting->event->public_id, 'occurrence' => $meeting->public_id,
                'region' => $version->announcement->region_id,
            ])" variant="secondary" icon="calendar">Minha participação</x-ui.button></div>
        @endif
    </article>
    @if($attachments->isNotEmpty())
        <section class="panel structure-record structure-create-page">
            <x-ui.form-header title="Anexos em PDF" icon="book" />
            <ul class="announcement-attachments">
                @foreach($attachments as $attachment)
                    <li>
                        <div><strong>{{ $attachment['title'] }}</strong><p class="field__message">{{ number_format($attachment['size'] / 1024, 1, ',', '.') }} KB</p></div>
                        <x-ui.button :href="$attachment['url']" :aria-label="'Baixar PDF '.$attachment['title']" variant="secondary" icon="arrow-right">Baixar PDF</x-ui.button>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
    @if($participant)
        @php($obligation = $participant->obligation)
        <section class="panel structure-record structure-create-page">
            <x-ui.form-header title="Confirmação de ciência" icon="check" />
            <h2>{{ $obligation->subjectName() }}</h2>
            @if($ownReceipt)
                <x-ui.badge tone="success" dot>Ciência confirmada por você</x-ui.badge>
                <time class="announcement-time" datetime="{{ $ownReceipt->confirmed_at->toIso8601String() }}">
                    {{ $ownReceipt->confirmed_at->setTimezone($version->announcement->region->timezone)->format('d/m/Y \à\s H:i') }}
                </time>
            @else
                @if($obligation->confirmation)
                    <div><x-ui.badge tone="success" dot>Ciência confirmada por outro responsável</x-ui.badge></div>
                @elseif($current)
                    <div><x-ui.badge tone="warning" dot>Ciência pendente</x-ui.badge></div>
                @else
                    <p>A ciência agora é registrada na versão vigente do aviso.</p>
                @endif
                @if($reminder)
                    <x-ui.alert tone="info" title="Lembrete de ciência">A equipe aguarda sua confirmação para esta versão.</x-ui.alert>
                @endif
                @if($canConfirm)
                    @if($obligation->dependent_person_id)<p>Ao confirmar, você registra sua ciência por {{ $obligation->subjectName() }} para esta versão.</p>@endif
                    <form method="POST" action="{{ route('announcements.acknowledgements.confirm', [
                        'announcement' => $version->announcement->public_id, 'version' => $version->number, 'obligation' => $obligation->id,
                        'from' => $returnRoute === 'announcements.notifications' ? 'notifications' : null,
                    ] + $filters) }}">
                        @csrf
                        <x-ui.button type="submit" icon="check">Estou ciente</x-ui.button>
                    </form>
                @elseif($current && !$obligation->confirmation)
                    <p>Um responsável habilitado para confirmar a ciência deve concluir esta etapa.</p>
                @endif
            @endif
        </section>
    @endif
    <div class="structure-create-page"><x-ui.button :href="route($returnRoute, $filters)" variant="secondary" icon="arrow-left">Voltar aos avisos</x-ui.button></div>
@endsection
