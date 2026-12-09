@extends('layouts.structure')
@section('structure-description', isset($filters['version']) ? 'Histórico da versão '.$filters['version'].' do aviso.' : 'Consulte as confirmações solicitadas na versão vigente de cada aviso.')

@section('structure-actions')
    <x-ui.button :href="route('announcements.index', ['region' => $region?->id])" variant="secondary" icon="arrow-left">Voltar ao mural</x-ui.button>
@endsection

@section('structure-content')
    <section class="panel" aria-label="Filtrar ciências">
        <form class="structure-context-form" method="GET" action="{{ route('announcements.acknowledgements.index') }}">
            <input type="hidden" name="region" value="{{ $region->id }}">
            @if(isset($filters['notice']))<input type="hidden" name="notice" value="{{ $filters['notice'] }}">@endif
            @if(isset($filters['version']))<input type="hidden" name="version" value="{{ $filters['version'] }}">@endif
            <x-ui.select name="scope" label="Regional, núcleo ou turma" icon="building">
                @foreach($options as $key => $scope)
                    <option value="{{ $key }}" @selected($key === $selected['scope_key'])>{{ $scope['label'] }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.select name="status" label="Situação da ciência" icon="check">
                <option value="pending" @selected($filters['status'] === 'pending')>Pendentes</option>
                <option value="confirmed" @selected($filters['status'] === 'confirmed')>Confirmadas</option>
                <option value="all" @selected($filters['status'] === 'all')>Todas</option>
            </x-ui.select>
            <x-ui.button type="submit" variant="secondary" icon="search">Aplicar filtros</x-ui.button>
        </form>
    </section>

    @if(isset($filters['notice']))
        <div><x-ui.button :href="route('announcements.acknowledgements.index', \Illuminate\Support\Arr::except($filters, ['notice', 'version', 'page']))"
            variant="secondary" icon="list">Ver ciências de todos os avisos</x-ui.button></div>
    @endif
    <p>{{ $obligations->total() }} {{ $obligations->total() === 1 ? 'ciência encontrada' : 'ciências encontradas' }}</p>
    <div class="structure-records">
        @forelse($obligations as $record)
            <article class="panel structure-record">
                <div class="structure-record-actions">
                    @if($record->confirmation)
                        <x-ui.badge tone="success" dot>Confirmada</x-ui.badge>
                    @else
                        <x-ui.badge tone="warning" dot>Pendente</x-ui.badge>
                    @endif
                    <x-ui.badge>Versão {{ $record->version->number }}</x-ui.badge>
                </div>
                <h2>{{ $record->subjectName() }}</h2>
                <p>{{ $record->version->title }}</p>
                <div><x-ui.button :href="route('announcements.acknowledgements.show', ['obligation' => $record->id, 'page' => $obligations->currentPage()] + $filters)"
                    variant="secondary" icon="arrow-right">Acompanhar ciência</x-ui.button></div>
            </article>
        @empty
            <div class="panel structure-empty"><p>Nenhuma ciência encontrada com estes filtros.</p></div>
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $obligations])
@endsection
