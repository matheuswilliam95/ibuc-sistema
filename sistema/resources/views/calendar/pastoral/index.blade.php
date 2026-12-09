@extends('layouts.structure')
@section('structure-description', $unit->name)

@section('structure-actions')
    <x-ui.button :href="route('calendar.index', \Illuminate\Support\Arr::except($filters, ['kind', 'status', 'page']))"
        variant="secondary" icon="arrow-left">Voltar à agenda</x-ui.button>
@endsection

@section('structure-content')
    <section class="panel" aria-label="Filtrar aprovações">
        <form class="structure-context-form" method="GET" action="{{ route('calendar.pastoral.index') }}">
            @foreach(\Illuminate\Support\Arr::only($filters, ['region', 'calendar', 'month']) as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <x-ui.select name="kind" label="Tipo de publicação" icon="list">
                <option value="evento" @selected($kind === 'evento')>Eventos</option>
                <option value="orientacao" @selected($kind === 'orientacao')>Orientações locais</option>
                <option value="alteracao" @selected($kind === 'alteracao')>Alterações de data</option>
            </x-ui.select>
            <x-ui.select name="status" label="Situação" icon="check">
                <option value="pending" @selected($state === 'pending')>Pendentes</option>
                <option value="published" @selected($state === 'published')>Aprovadas</option>
                <option value="rejected" @selected($state === 'rejected')>Recusadas</option>
            </x-ui.select>
            <x-ui.button type="submit" variant="secondary" icon="search">Aplicar filtros</x-ui.button>
        </form>
    </section>
    <div class="structure-records">
        @forelse($items as $record)
            <article class="panel structure-record">
                <div><x-ui.badge :tone="$record->status->tone()" dot>{{ $record->status->label() }}</x-ui.badge></div>
                <h2>{{ match ($kind) {
                    'evento' => $record->title, 'alteracao' => $record->data['title'], default => $record->event->title,
                } }}</h2>
                <p>{{ $record->author->name }} · {{ match ($kind) {
                    'evento' => $record->scope_label, 'alteracao' => $record->scope->label(), default => 'Orientação local, versão '.$record->version,
                } }}</p>
                <div><x-ui.button :href="route('calendar.pastoral.show', [
                    'kind' => $kind, 'publication' => $record->public_id, 'page' => $items->currentPage(),
                ] + $filters)" variant="secondary" icon="arrow-right">Abrir análise</x-ui.button></div>
            </article>
        @empty
            <div class="panel structure-empty"><p>Nenhuma publicação encontrada com esses filtros.</p></div>
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $items])
@endsection
