@extends('layouts.structure')
@section('structure-description', $date->title())

@section('structure-actions')
    <x-ui.button :href="route('calendar.occurrences.show', $routeKeys + \Illuminate\Support\Arr::except($filters, ['page']))"
        variant="secondary" icon="arrow-left">Voltar à ocorrência</x-ui.button>
    @if($date->acceptsRegistration())
        <x-ui.button :href="route('calendar.staff.invitation', $routeKeys + $filters)" icon="users">Convocar colaborador</x-ui.button>
        <x-ui.button :href="route('calendar.staff.settings', $routeKeys + $filters)" variant="secondary" icon="sliders">Configurar inscrições</x-ui.button>
    @endif
    @if($date->canTakeAttendance() && $members->isNotEmpty())
        <x-ui.button :href="route('calendar.staff.attendance', $routeKeys + $filters)" icon="check">Lançar presença</x-ui.button>
    @endif
    @if($canPublishMinutes)
        <x-ui.button :href="route('calendar.minutes.index', $routeKeys + \Illuminate\Support\Arr::except($filters, ['page']))"
            variant="secondary" icon="book">Abrir ata</x-ui.button>
    @endif
@endsection

@section('structure-content')
    <section class="panel structure-record">
        @include('calendar.attendance.date')
        @if($date->isCancelled())
            <div><x-ui.badge tone="danger" dot>Ocorrência cancelada</x-ui.badge></div>
        @elseif($date->acceptsRegistration())
            <div><x-ui.badge :tone="$date->staff_registration_enabled ? 'success' : 'neutral'" dot>
                {{ $date->staff_registration_enabled ? 'Inscrições abertas' : 'Inscrições fechadas' }}
            </x-ui.badge></div>
        @endif
    </section>
    <div class="structure-records">
        @forelse($members as $member)
            <article class="panel structure-record">
                <h2>{{ $member->user->name }}</h2>
                <p>{{ \App\Access\RoleCatalog::LABELS[$member->assignment->role] }} · {{ $member->source === 'invitation' ? 'Convocado' : 'Inscrito' }}</p>
                <div><x-ui.badge :tone="$member->status->tone()" dot>{{ $member->status->label() }}</x-ui.badge></div>
                @if($member->recorded_at)
                    <p>Registro atualizado em {{ $member->recorded_at->setTimezone($date->event->timezone)->format('d/m/Y \à\s H:i') }}</p>
                @endif
            </article>
        @empty
            <div class="panel structure-empty"><h2>Nenhum colaborador na lista</h2><p>As convocações e inscrições são registradas antes do início da ocorrência.</p></div>
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $members])
@endsection
