@extends('layouts.structure')
@section('structure-description', $date->event->scope_label)

@section('structure-actions')
    <x-ui.button :href="route('calendar.occurrences.show', $routeKeys + $filters)" variant="secondary" icon="arrow-left">Voltar ao evento</x-ui.button>
@endsection

@section('structure-content')
    <section class="panel structure-record structure-create-page">
        @include('calendar.attendance.date')
        @if($date->isCancelled())
            <x-ui.alert tone="danger" title="Ocorrência cancelada">A chamada está encerrada para esta data.</x-ui.alert>
        @elseif($date->starts_at->isFuture())
            <x-ui.alert tone="info" title="Chamada agendada">A chamada abre no início da ocorrência.</x-ui.alert>
        @endif
    </section>
    <div class="structure-records">
        @forelse($classes as $class)
            @php($list = $lists->get($class->id))
            <article class="panel structure-record">
                <h2>{{ $class->name }}</h2>
                <p>{{ $class->localUnit->name }}</p>
                @if($list)
                    <div><x-ui.badge :tone="$list->isClosed() ? 'success' : 'warning'" dot>{{ $list->isClosed() ? 'Fechada' : 'Rascunho' }}</x-ui.badge></div>
                    <div><x-ui.button :href="route('calendar.attendance.show', $routeKeys + ['classroom' => $class->id] + $filters)"
                        variant="secondary" icon="list">Abrir chamada</x-ui.button></div>
                @elseif($canDraft && $date->canTakeAttendance())
                    <div><x-ui.button :href="route('calendar.attendance.create', $routeKeys + ['classroom' => $class->id] + $filters)"
                        icon="plus">Gerar chamada</x-ui.button></div>
                @else
                    <div><x-ui.badge tone="neutral">Aguardando geração</x-ui.badge></div>
                @endif
            </article>
        @empty
            <div class="panel structure-empty"><p>Nenhuma turma está disponível neste contexto.</p></div>
        @endforelse
    </div>
@endsection
