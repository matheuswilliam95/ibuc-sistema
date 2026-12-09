@extends('layouts.structure')
@section('structure-description', 'Consulte os tópicos ocultados nas turmas do seu escopo.')

@section('structure-actions')
    <x-ui.button :href="route('topics.moderation.index', \Illuminate\Support\Arr::only($filters, ['region', 'classroom']))" variant="secondary" icon="arrow-left">Voltar à moderação</x-ui.button>
@endsection

@section('structure-content')
    <section class="panel" aria-label="Filtrar tópicos ocultos">
        <form class="structure-context-form" method="GET" action="{{ route('topics.moderation.hidden') }}">
            @if($region)<input type="hidden" name="region" value="{{ $region->id }}">@endif
            <x-ui.select name="classroom" label="Turma" icon="users">
                <option value="">Todas as turmas disponíveis</option>
                @include('topics.partials.classroom-options', ['selectedClassroom' => $filters['classroom'] ?? null])
            </x-ui.select>
            <x-ui.button type="submit" variant="secondary" icon="search">Aplicar filtro</x-ui.button>
        </form>
    </section>

    <div class="structure-records">
        @forelse($topics as $item)
            <article class="panel structure-record">
                <h2>{{ $item->title }}</h2>
                <p>@include('topics.partials.classroom-name', ['classroom' => $item->classroom])</p>
                <div><x-ui.button :href="route('topics.moderation.topic', ['topic' => $item->public_id] + $filters)"
                    variant="secondary" icon="arrow-right">Abrir moderação do tópico</x-ui.button></div>
            </article>
        @empty
            <div class="panel structure-empty"><p>Nenhum tópico oculto encontrado nesta seleção.</p></div>
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $topics])
@endsection
