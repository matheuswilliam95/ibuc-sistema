@extends('layouts.structure', ['focusRegionalSelection' => true])
@section('structure-description', 'Consulte os módulos planejados nos núcleos desta regional.')

@php
    $offeringFormUrl = route('structure.create', ['type' => 'offering', 'region' => $region?->id, 'back' => 'offerings']
        + array_intersect_key($filters, ['unit' => true]));
@endphp

@section('structure-actions')
    @if($offerings->isNotEmpty())
        @can('create', [\App\Models\Region::class, $currentContext, 'offering', $region])
            <x-ui.button :href="$offeringFormUrl" icon="plus">Nova oferta</x-ui.button>
        @endcan
    @endif
@endsection

@section('structure-content')
    @if($region && $units->isNotEmpty())
        <section class="panel" id="ofertas" aria-label="Filtrar ofertas">
            <form method="GET" action="{{ route('structure.offerings') }}#ofertas" class="structure-context-form structure-context--featured">
                <input type="hidden" name="region" value="{{ $region->id }}">
                <x-ui.select name="unit" label="Núcleo" icon="building">
                    <option value="">Todos os núcleos da regional</option>
                    @foreach($units as $unit)
                        <option value="{{ $unit->id }}" @selected(($filters['unit'] ?? null) === $unit->id)>{{ $unit->name }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.button type="submit" variant="secondary" icon="search">Filtrar</x-ui.button>
            </form>
        </section>
    @endif

    @include('structure.offering-help')

    <section class="structure-records" aria-label="Ofertas da regional">
        @forelse($offerings as $offering)
            <article class="panel structure-record" aria-labelledby="offering-{{ $offering->id }}-name">
                <div class="structure-record-heading">
                    <span class="structure-record-icon"><x-ui.icon name="calendar" :size="24" /></span>
                    <div>
                        <h2 id="offering-{{ $offering->id }}-name">{{ $offering->name }}</h2>
                        <p class="structure-record-code"><span class="sr-only">Código da oferta </span>{{ $offering->code }}</p>
                    </div>
                    <x-ui.badge class="structure-record-status">Rascunho</x-ui.badge>
                </div>
                <p class="structure-record-scope">
                    <x-ui.icon name="building" :size="16" /> {{ $offering->localUnit->name }} · {{ $region->name }}
                </p>
                <dl class="structure-details structure-record-details">
                    <div class="structure-record-full-detail"><dt>Módulo e edição</dt><dd>{{ $offering->module->name }} · {{ $offering->edition->code }} v{{ $offering->edition->version }}</dd></div>
                    <div><dt>Período previsto</dt><dd>{{ $offering->starts_on->format('d/m/Y') }} a {{ $offering->ends_on->format('d/m/Y') }}</dd></div>
                    <div><dt>Vagas planejadas</dt><dd>{{ $offering->capacity }}</dd></div>
                    <div><dt>Regulamento</dt><dd>Versão {{ $offering->rule->version }} · rascunho</dd></div>
                </dl>
                <div class="structure-record-actions structure-record-footer">
                    <x-ui.button :href="route('structure.classrooms', ['region' => $region->id, 'unit' => $offering->local_unit_id])" variant="secondary" size="sm" icon="users">Ver turmas do núcleo</x-ui.button>
                </div>
            </article>
        @empty
            <div class="panel structure-record structure-record-empty">
                <img class="structure-registration-art" src="{{ asset('brand/cadastros/offering.webp') }}" width="720" height="480" alt="" decoding="async">
                <div class="structure-record-empty-content">
                    @if(!$region)
                        <h2>Nenhuma regional disponível</h2>
                        <p>Crie uma regional para cadastrar os núcleos e planejar suas ofertas.</p>
                        @can('create', [\App\Models\Region::class, $currentContext, 'region', $region])
                            <x-ui.button :href="route('structure.create', ['type' => 'region', 'back' => 'offerings'])" icon="plus">Nova regional</x-ui.button>
                        @endcan
                    @elseif($units->isEmpty())
                        <h2>Nenhum núcleo disponível</h2>
                        <p>Cadastre um núcleo nesta regional para planejar a primeira oferta.</p>
                        <x-ui.button :href="route('structure.units', ['region' => $region->id])" variant="secondary" icon="building">Ver núcleos</x-ui.button>
                    @else
                        <h2>Nenhuma oferta encontrada</h2>
                        <p>Cadastre uma oferta para começar a organizar as turmas do próximo módulo.</p>
                        @can('create', [\App\Models\Region::class, $currentContext, 'offering', $region])
                            <x-ui.button :href="$offeringFormUrl" icon="plus">Nova oferta</x-ui.button>
                        @endcan
                    @endif
                </div>
            </div>
        @endforelse
    </section>
@endsection
