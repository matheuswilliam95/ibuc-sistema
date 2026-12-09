@extends('layouts.structure')
@section('structure-description', $class->name.' · '.$class->localUnit->name)

@section('structure-actions')
    <x-ui.button :href="route('calendar.attendance.index', \Illuminate\Support\Arr::except($routeKeys, ['classroom']) + \Illuminate\Support\Arr::except($filters, ['marks_page']))"
        variant="secondary" icon="arrow-left">Voltar às turmas</x-ui.button>
@endsection

@section('structure-content')
    <section class="panel structure-record structure-create-page">
        <x-ui.form-header title="Situação da chamada" icon="list" />
        @include('calendar.attendance.date')
        <div>
            @if($date->isCancelled())
                <x-ui.badge tone="danger" dot>Ocorrência cancelada</x-ui.badge>
            @else
                <x-ui.badge :tone="$list->isClosed() ? 'success' : 'warning'" dot>{{ $list->isClosed() ? 'Chamada fechada' : 'Rascunho' }}</x-ui.badge>
            @endif
        </div>
        <dl class="structure-details">
            @foreach(\App\Attendance\AttendanceStatus::cases() as $state)
                <div><dt>{{ $state->label() }}</dt><dd>{{ $totals->get($state->value, 0) }}</dd></div>
            @endforeach
        </dl>
        @if($list->isClosed())
            @if($lesson)
                <p>Lição {{ $lesson->number }} vinculada à chamada.</p>
            @endif
            <div class="account-actions">
                <x-ui.button :href="route('calendar.attendance.history', $routeKeys + $filters)" variant="secondary" icon="clock">Histórico de correções</x-ui.button>
                @if($canRecordLesson && !$lesson)
                    <x-ui.button :href="route('calendar.attendance.lesson.create', $routeKeys + $filters)" variant="secondary" icon="book">Vincular lição realizada</x-ui.button>
                @endif
                @if($lesson && ($canManage || $binding->role === 'coordinator'))
                    <x-ui.button :href="route('calendar.followups.index', \Illuminate\Support\Arr::except($filters, ['marks_page']))" variant="secondary" icon="message">Acompanhamento de faltas</x-ui.button>
                @endif
            </div>
        @elseif($canDraft && $date->canTakeAttendance())
            <div class="account-actions">
                <x-ui.button :href="route('calendar.attendance.edit', $routeKeys + $filters)" icon="check">Lançar presença</x-ui.button>
                @if($canClose)
                    <form method="POST" action="{{ route('calendar.attendance.close', $routeKeys + $filters) }}">
                        @csrf
                        <input type="hidden" name="revision_token" value="{{ $token }}">
                        <x-ui.button type="submit" variant="secondary" icon="lock">Fechar chamada</x-ui.button>
                    </form>
                @endif
            </div>
            @if($canManage && !$canClose)
                <p>{{ $totals->has('unmarked') ? 'Preencha todas as marcações para fechar a chamada.' : 'O fechamento fica disponível após o término da ocorrência.' }}</p>
            @endif
        @endif
    </section>

    <div class="structure-records">
        @foreach($marks as $mark)
            <article class="panel structure-record">
                <h2>{{ $mark->person->name }}</h2>
                <div><x-ui.badge :tone="$mark->status->tone()" dot>{{ $mark->status->label() }}</x-ui.badge></div>
                @if($list->isClosed() && $canManage && $date->canTakeAttendance())
                    <div><x-ui.button :href="route('calendar.attendance.correction', $routeKeys + ['mark' => $mark->id] + $filters)"
                        variant="secondary" icon="text">Corrigir presença</x-ui.button></div>
                @endif
            </article>
        @endforeach
    </div>
    @include('enrollment.partials.pagination', ['pages' => $marks])
@endsection
