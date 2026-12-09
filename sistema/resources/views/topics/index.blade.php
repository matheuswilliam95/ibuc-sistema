@extends('layouts.structure')
@section('structure-description', 'Acompanhe os tópicos das turmas do seu contexto.')

@section('structure-actions')
    @if($canPublish)
        <x-ui.button :href="route('topics.create', $filters)" icon="plus">Novo tópico</x-ui.button>
    @endif
    @if($canConverse)
        <x-ui.button :href="route('topics.conversations.index', \Illuminate\Support\Arr::only($filters, ['region', 'classroom']))" variant="secondary" icon="lock">Conversas privadas</x-ui.button>
    @endif
    @if($canModerate)
        <x-ui.button :href="route('topics.moderation.index', \Illuminate\Support\Arr::only($filters, ['region', 'classroom']))" variant="secondary" icon="check">Moderação</x-ui.button>
    @endif
@endsection

@section('structure-content')
    <section class="panel" aria-label="Filtrar tópicos">
        <form class="structure-context-form" method="GET" action="{{ route('topics.index') }}">
            @if($region)<input type="hidden" name="region" value="{{ $region->id }}">@endif
            <x-ui.input name="q" type="search" label="Buscar por título" maxlength="120" :value="$filters['q'] ?? ''" />
            <x-ui.select name="classroom" label="Turma" icon="users">
                <option value="">Todas as turmas disponíveis</option>
                @include('topics.partials.classroom-options', ['selectedClassroom' => $filters['classroom'] ?? null])
            </x-ui.select>
            <x-ui.button type="submit" variant="secondary" icon="search">Buscar</x-ui.button>
        </form>
    </section>

    <div class="structure-records">
        @forelse($topics as $item)
            <article class="panel structure-record">
                <div>
                    <x-ui.badge :tone="$item->acceptsReplies() ? 'success' : 'neutral'" dot>
                        {{ $item->acceptsReplies() ? 'Respostas abertas' : 'Respostas encerradas' }}
                    </x-ui.badge>
                </div>
                <h2>{{ $item->title }}</h2>
                <p>@include('topics.partials.classroom-name', ['classroom' => $item->classroom])</p>
                <time class="announcement-time" datetime="{{ $item->published_at->toIso8601String() }}">
                    {{ $item->published_at->setTimezone($item->region->timezone)->format('d/m/Y') }}
                </time>
                <div><x-ui.button :href="route('topics.show', ['topic' => $item->public_id, 'page' => $topics->currentPage()] + $filters)"
                    variant="secondary" icon="arrow-right">Abrir tópico</x-ui.button></div>
            </article>
        @empty
            <div class="panel structure-empty"><p>Nenhum tópico encontrado neste contexto.</p></div>
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $topics])
@endsection
