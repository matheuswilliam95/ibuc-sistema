@extends('layouts.structure', ['focusRegionalSelection' => true, 'showRegionalSelection' => false])
@section('structure-description', 'Abra uma regional para consultar suas informações e acessar a administração.')

@section('structure-actions')
    @can('create', [\App\Models\Region::class, $currentContext, 'region', $region])
        <x-ui.button :href="route('structure.create', ['type' => 'region', 'region' => $region?->id, 'back' => 'regions'])" icon="plus">Nova regional</x-ui.button>
    @endcan
@endsection

@section('structure-content')
    <section class="structure-records" aria-label="Regionais disponíveis">
        @forelse($regions as $listedRegion)
            <article class="panel structure-record" aria-labelledby="region-{{ $listedRegion->id }}-name">
                <div class="structure-record-heading">
                    <span class="structure-record-icon"><x-ui.icon name="building" :size="24" /></span>
                    <div>
                        <h2 id="region-{{ $listedRegion->id }}-name">{{ $listedRegion->name }}</h2>
                        <p class="structure-record-code"><span class="sr-only">Código da regional </span>{{ $listedRegion->code }}</p>
                    </div>
                </div>
                <div class="structure-record-actions structure-record-footer">
                    <x-ui.button :href="route('structure.regions.show', ['region' => $listedRegion->id])" size="sm" icon="arrow-right"
                        :aria-label="'Abrir regional '.$listedRegion->name">Abrir regional</x-ui.button>
                </div>
            </article>
        @empty
            <div class="panel structure-record structure-record-empty"><h2>Nenhuma regional cadastrada</h2></div>
        @endforelse
    </section>
@endsection
