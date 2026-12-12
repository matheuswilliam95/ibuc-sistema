@extends('layouts.structure')
@section('structure-description', $item->scope_label)

@section('structure-content')
    <article class="panel structure-record structure-create-page">
        @include('calendar.partials.event-details')
        @if($date->isCancelled())
            <x-ui.alert tone="danger" title="Encontro cancelado nesta data">
                <p>{{ $date->cancellation->data['reason'] }}</p>
                <p>As inscrições estão encerradas e a chamada está bloqueada para esta data.</p>
            </x-ui.alert>
        @endif
    </article>
    @if($window && !$date->isCancelled())
        @php($registrationRoute = ['event' => $item->public_id, 'occurrence' => $date->public_id] + $filters)
        <section class="panel structure-record structure-create-page">
            <x-ui.form-header title="Inscrições nesta data" icon="users" />
            @if($window->isOpenFor($date))
                <p>Inscrições abertas até {{ $window->deadline($date)->setTimezone($timezone)->format('d/m/Y \à\s H:i') }}.</p>
            @elseif($date->acceptsRegistration() && $window->opens_at->isFuture() && $window->opens_at < $window->deadline($date))
                <p>Abertura em {{ $window->opens_at->setTimezone($timezone)->format('d/m/Y \à\s H:i') }}.</p>
            @else
                <p>Inscrições encerradas.</p>
            @endif
            @if($canRegister)
                <div><x-ui.button :href="route('calendar.registrations.create', $registrationRoute)" icon="check">Fazer inscrição</x-ui.button></div>
            @endif
            @if($canViewRoster)
                <div><x-ui.button :href="route('calendar.registrations.roster', $registrationRoute)" variant="secondary" icon="list">Ver inscrições</x-ui.button></div>
            @endif
        </section>
    @elseif($window && $canViewRoster)
        <div class="structure-create-page">
            <x-ui.button :href="route('calendar.registrations.roster', ['event' => $item->public_id, 'occurrence' => $date->public_id] + $filters)"
                variant="secondary" icon="list">Ver inscrições</x-ui.button>
        </div>
    @endif
    @foreach($complements as $complement)
        <section class="panel structure-record structure-create-page">
            <x-ui.form-header :title="'Orientação · '.$complement->localUnit->name" icon="pin" />
            <div class="announcement-message">{{ $complement->body }}</div>
        </section>
    @endforeach
    <div class="structure-create-page account-actions">
        <x-ui.button :href="route('calendar.index', $filters).(isset($filters['day']) ? '#agenda-dia' : '')" variant="secondary" icon="arrow-left">Voltar à agenda</x-ui.button>
        @if($canViewAttendance)
            <x-ui.button :href="route('calendar.attendance.index', ['event' => $item->public_id, 'occurrence' => $date->public_id] + $filters)"
                variant="secondary" icon="list">Chamadas por turma</x-ui.button>
        @endif
        @if($canManageStaff)
            <x-ui.button :href="route('calendar.staff.index', ['event' => $item->public_id, 'occurrence' => $date->public_id] + $filters)"
                variant="secondary" icon="users">Equipe na ocorrência</x-ui.button>
        @endif
        @if($canViewOwnParticipation)
            <x-ui.button :href="route('calendar.staff.mine', ['event' => $item->public_id, 'occurrence' => $date->public_id] + $filters)"
                variant="secondary" icon="check">Minha participação</x-ui.button>
        @endif
        @if($canManage)
            <x-ui.button :href="route('calendar.publications.show', ['event' => $item->public_id] + $filters)" variant="secondary" icon="list">Gerenciar datas</x-ui.button>
        @endif
    </div>
@endsection
