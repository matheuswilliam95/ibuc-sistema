@extends('layouts.structure')
@section('structure-description', 'Analise as denúncias das turmas sob sua responsabilidade.')

@section('structure-actions')
    <x-ui.button :href="route('topics.moderation.hidden', \Illuminate\Support\Arr::only($filters, ['region', 'classroom']))" variant="secondary" icon="eye">Tópicos ocultos</x-ui.button>
    <x-ui.button :href="route('topics.index', \Illuminate\Support\Arr::only($filters, ['region', 'classroom']))" variant="secondary" icon="arrow-left">Voltar aos tópicos</x-ui.button>
@endsection

@section('structure-content')
    <section class="panel" aria-label="Filtrar denúncias">
        <form class="structure-context-form" method="GET" action="{{ route('topics.moderation.index') }}">
            @if($region)<input type="hidden" name="region" value="{{ $region->id }}">@endif
            <x-ui.select name="classroom" label="Turma" icon="users">
                <option value="">Todas as turmas disponíveis</option>
                @include('topics.partials.classroom-options', ['selectedClassroom' => $filters['classroom'] ?? null])
            </x-ui.select>
            <x-ui.select name="status" label="Situação da denúncia" icon="list">
                <option value="pending" @selected($filters['status'] === 'pending')>Pendentes</option>
                <option value="reviewed" @selected($filters['status'] === 'reviewed')>Analisadas</option>
            </x-ui.select>
            <x-ui.button type="submit" variant="secondary" icon="search">Aplicar filtros</x-ui.button>
        </form>
    </section>

    <div class="structure-records">
        @forelse($reports as $case)
            <article class="panel structure-record">
                <div class="structure-record-actions">
                    <x-ui.badge :tone="$case->reviewed_at ? 'success' : 'warning'" dot>{{ $case->reviewed_at ? 'Analisada' : 'Pendente' }}</x-ui.badge>
                    <x-ui.badge>{{ $case->message_id ? 'Mensagem privada' : 'Tópico' }}</x-ui.badge>
                </div>
                <h2>{{ $case->topic->title }}</h2>
                <p>{{ $case->reason->label() }}</p>
                <p>@include('topics.partials.classroom-name', ['classroom' => $case->topic->classroom])</p>
                <time class="announcement-time" datetime="{{ $case->submitted_at->toIso8601String() }}">
                    {{ $case->submitted_at->setTimezone($case->topic->region->timezone)->format('d/m/Y \à\s H:i') }}
                </time>
                <div><x-ui.button :href="route('topics.moderation.report', ['report' => $case->public_id, 'page' => $reports->currentPage()] + $filters)"
                    variant="secondary" icon="arrow-right">Abrir denúncia</x-ui.button></div>
            </article>
        @empty
            <div class="panel structure-empty"><p>Nenhuma denúncia encontrada nesta seleção.</p></div>
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $reports])
@endsection
