@extends('layouts.structure')
@section('structure-description', 'Acompanhe os contatos com as famílias após faltas sem justificativa em lições da turma.')

@section('structure-actions')
    <x-ui.button :href="route('calendar.index', \Illuminate\Support\Arr::only($filters, ['region', 'month', 'calendar']))"
        variant="secondary" icon="arrow-left">Voltar à agenda</x-ui.button>
    @if($binding->role === 'coordinator' && \App\Support\EvaluationEnvironment::examplesEnabled())
        <x-ui.button :href="route('calendar.followups.simulation', $filters)" variant="secondary" icon="bell">Simular alertas</x-ui.button>
    @endif
@endsection

@section('structure-content')
    <section class="panel" aria-label="Filtrar tarefas de contato">
        <form method="GET" class="structure-context-form" action="{{ route('calendar.followups.index') }}">
            @foreach(\Illuminate\Support\Arr::only($filters, ['region', 'month', 'calendar']) as $field => $value)
                <input type="hidden" name="{{ $field }}" value="{{ $value }}">
            @endforeach
            <x-ui.select name="tarefa" label="Situação das tarefas" icon="list">
                <option value="abertas" @selected($filter === 'abertas')>Em aberto</option>
                <option value="todas" @selected($filter === 'todas')>Todas, incluindo o histórico</option>
            </x-ui.select>
            <x-ui.button type="submit" variant="secondary" icon="search">Filtrar</x-ui.button>
        </form>
    </section>
    <div class="structure-records">
        @forelse($contacts as $contact)
            @php($list = $contact->lesson->attendanceList)
            <article class="panel structure-record">
                <h2>{{ $contact->mark->person->name }}</h2>
                <p>{{ $list->classroom->name }} · Lição {{ $contact->lesson->number }}
                    · {{ $list->occurrence->starts_at->setTimezone($list->occurrence->event->timezone)->format('d/m/Y') }}</p>
                <div><x-ui.badge :tone="$contact->isOpen() ? 'warning' : 'neutral'" dot>{{ $contact->state() }}</x-ui.badge></div>
                @if($contact->isOpen() && $contact->latestAttempt?->next_contact_on)
                    <p>Próximo contato em {{ $contact->latestAttempt->next_contact_on->format('d/m/Y') }}</p>
                @endif
                <div><x-ui.button :href="route('calendar.followups.show', ['contact' => $contact->id] + $filters + ['contacts_page' => $contacts->currentPage()])"
                    variant="secondary" icon="arrow-right">Abrir tarefa</x-ui.button></div>
            </article>
        @empty
            <div class="panel structure-empty"><h2>Nenhuma tarefa {{ $filter === 'abertas' ? 'em aberto' : 'encontrada' }}</h2>
                <p>As tarefas aparecem quando uma chamada fechada e vinculada a uma lição tem faltas sem justificativa.</p></div>
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $contacts])
@endsection
