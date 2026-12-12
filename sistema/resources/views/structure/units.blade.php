@extends('layouts.structure', ['focusRegionalSelection' => true])
@section('structure-description', 'Encontre as igrejas e unidades da regional e acesse suas turmas e ofertas.')

@section('structure-actions')
    @if($units->isNotEmpty())
        @can('create', [\App\Models\Region::class, $currentContext, 'unit', $region])
            <x-ui.button :href="route('structure.create', ['type' => 'unit', 'region' => $region->id])" icon="plus">Novo núcleo</x-ui.button>
        @endcan
    @endif
@endsection

@section('structure-content')
    <section class="structure-records" aria-label="Núcleos da regional">
        @forelse($units as $unit)
            @php($unitQuery = ['region' => $region->id, 'unit' => $unit->id])
            <article class="panel structure-record" aria-labelledby="unit-{{ $unit->id }}-name">
                <div class="structure-record-heading">
                    <span class="structure-record-icon"><x-ui.icon name="building" :size="24" /></span>
                    <div>
                        <h2 id="unit-{{ $unit->id }}-name">{{ $unit->name }}</h2>
                        <p class="structure-record-code"><span class="sr-only">Código do núcleo </span>{{ $unit->code }}</p>
                    </div>
                </div>
                <div class="structure-record-actions structure-record-footer">
                    @if(in_array($unit->id, $responsibilityUnitIds, true))
                        <x-ui.button :href="route('responsibilities.index', ['unit' => $unit->id, 'region' => $region->id])"
                            :aria-label="'Responsáveis do núcleo '.$unit->name" variant="secondary" size="sm" icon="users">Responsáveis do núcleo</x-ui.button>
                    @endif
                    <x-ui.button :href="route('structure.classrooms', $unitQuery)" variant="secondary" size="sm" icon="users"
                        :aria-label="'Ver turmas de '.$unit->name">Ver turmas</x-ui.button>
                    <x-ui.button :href="route('structure.offerings', $unitQuery)" variant="ghost" size="sm" icon="calendar"
                        :aria-label="'Ver ofertas de '.$unit->name">Ver ofertas</x-ui.button>
                </div>
            </article>
        @empty
            <div class="panel structure-record structure-record-empty">
                <img class="structure-registration-art" src="{{ asset('brand/cadastros/unit.webp') }}" width="720" height="480" alt="" decoding="async">
                <div class="structure-record-empty-content">
                    @if($region)
                        <h2>Nenhum núcleo cadastrado</h2>
                        <p>O núcleo é a igreja ou unidade que reúne as turmas do IBUC nesta regional.</p>
                        @can('create', [\App\Models\Region::class, $currentContext, 'unit', $region])
                            <x-ui.button :href="route('structure.create', ['type' => 'unit', 'region' => $region->id])" icon="plus">Novo núcleo</x-ui.button>
                        @endcan
                    @else
                        <h2>Nenhuma regional disponível</h2>
                        <p>Os núcleos são vinculados a uma regional.</p>
                        @can('create', [\App\Models\Region::class, $currentContext, 'region', $region])
                            <x-ui.button :href="route('structure.create', ['type' => 'region', 'back' => 'units'])" icon="plus">Nova regional</x-ui.button>
                        @endcan
                    @endif
                </div>
            </div>
        @endforelse
    </section>
@endsection
