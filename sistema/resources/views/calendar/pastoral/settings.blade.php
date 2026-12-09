@extends('layouts.structure')
@section('structure-description', 'Defina quais núcleos precisam de aprovação para publicar eventos e orientações locais.')

@section('structure-actions')
    <x-ui.button :href="route('calendar.index', $filters)" variant="secondary" icon="arrow-left">Voltar à agenda</x-ui.button>
@endsection

@section('structure-content')
    <div class="structure-records">
        @forelse($units as $item)
            @php($required = $settings->get($item->id)?->requires_approval)
            <article class="panel structure-record">
                <div><x-ui.badge :tone="$required ? 'warning' : 'neutral'">{{ $required ? 'Aprovação exigida' : 'Publicação direta' }}</x-ui.badge></div>
                <h2>{{ $item->name }}</h2>
                <div><x-ui.button :href="route('calendar.pastoral.edit', ['unit' => $item->id, 'page' => $units->currentPage()] + $filters)"
                    variant="secondary" icon="sliders">Configurar núcleo</x-ui.button></div>
            </article>
        @empty
            <div class="panel structure-empty"><p>Nenhum núcleo disponível nesta regional.</p></div>
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $units])
@endsection
