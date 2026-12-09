@extends('layouts.structure')
@section('structure-description', 'Acompanhe as publicações feitas neste contexto.')

@section('structure-actions')
    <x-ui.button :href="route('calendar.create', $filters)" icon="plus">Novo evento</x-ui.button>
    <x-ui.button :href="route('calendar.index', $filters)" variant="secondary" icon="arrow-left">Voltar à agenda</x-ui.button>
@endsection

@section('structure-content')
    <div class="structure-records">
        @forelse($events as $item)
            <article class="panel structure-record">
                <div><x-ui.badge :tone="$item->status->tone()" dot>{{ $item->status->label() }}</x-ui.badge></div>
                <h2>{{ $item->title }}</h2>
                <p>{{ $item->scope_label }}</p>
                <div><x-ui.button :href="route('calendar.publications.show', ['event' => $item->public_id, 'page' => $events->currentPage()] + $filters)"
                    variant="secondary" icon="arrow-right">Abrir publicação</x-ui.button></div>
            </article>
        @empty
            <div class="panel structure-empty"><p>Nenhum evento publicado ou enviado neste contexto.</p></div>
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $events])
@endsection
