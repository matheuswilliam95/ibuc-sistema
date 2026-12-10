@extends('layouts.structure')
@section('structure-description', 'Acompanhe os avisos e as orientações do seu contexto.')

@section('structure-actions')
    @if($canPublish)
        <x-ui.button :href="route('announcements.create', $filters)" icon="plus">{{ ($filters['kind'] ?? '') === 'guidance' ? 'Nova orientação' : 'Novo aviso' }}</x-ui.button>
        <x-ui.button :href="route('announcements.published.index', ['region' => $region?->id])" variant="secondary" icon="list">Minhas publicações</x-ui.button>
        <x-ui.button :href="route('announcements.acknowledgements.index', ['region' => $region?->id])" variant="secondary" icon="check">Acompanhamento de ciências</x-ui.button>
    @endif
@endsection

@section('structure-content')
    <section class="panel" aria-label="Filtrar avisos">
        <form class="structure-context-form" method="GET" action="{{ route('announcements.index') }}">
            @if($region)<input type="hidden" name="region" value="{{ $region->id }}">@endif
            <x-ui.input name="q" type="search" label="Buscar no mural" maxlength="120" :value="$filters['q'] ?? ''" />
            <x-ui.select name="kind" label="Tipo de publicação" icon="book">
                <option value="">Todos</option>
                @foreach(\App\Announcements\AnnouncementKind::cases() as $kind)
                    <option value="{{ $kind->value }}" @selected(($filters['kind'] ?? '') === $kind->value)>{{ $kind->label() }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.select name="priority" label="Importância" icon="bell">
                <option value="">Todas</option>
                @foreach(\App\Announcements\Priority::cases() as $priority)
                    <option value="{{ $priority->value }}" @selected(($filters['priority'] ?? '') === $priority->value)>{{ $priority->label() }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.button type="submit" variant="secondary" icon="search">Buscar</x-ui.button>
        </form>
    </section>

    <div class="structure-records">
        @forelse($deliveries as $delivery)
            @include('announcements.partials.delivery', ['detailsFilters' => ['page' => $deliveries->currentPage()] + $filters])
        @empty
            <div class="panel structure-empty"><p>Nenhuma publicação encontrada nesta seleção.</p></div>
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $deliveries])
@endsection
