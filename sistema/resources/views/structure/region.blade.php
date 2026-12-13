@extends('layouts.structure', ['focusRegionalSelection' => true, 'showRegionalSelection' => false])
@section('structure-description', 'Administração da regional')

@php($regionQuery = ['region' => $region->id])

@section('structure-actions')
    <x-ui.button :href="route('structure.regions', $regionQuery)" variant="secondary" icon="arrow-left">Voltar às regionais</x-ui.button>
@endsection

@section('structure-content')
    <div class="structure-records">
        <section class="panel structure-record" aria-labelledby="region-information">
            <div class="structure-record-heading">
                <span class="structure-record-icon"><x-ui.icon name="building" :size="24" /></span>
                <h2 id="region-information">Informações da regional</h2>
            </div>
            <dl class="structure-details structure-record-details">
                <div><dt>Código da regional</dt><dd>{{ $region->code }}</dd></div>
                <div><dt>Fuso horário</dt><dd>{{ $region->timezone }}</dd></div>
            </dl>
        </section>

        @if($canManageAssignments)
            <section class="panel structure-record" aria-labelledby="region-assignments">
                <div class="structure-record-heading">
                    <span class="structure-record-icon"><x-ui.icon name="users" :size="24" /></span>
                    <h2 id="region-assignments">Direção e atribuições</h2>
                </div>
                <div class="structure-record-actions structure-record-footer">
                    @if($canNominateDirector)
                        <x-ui.button :href="route('access.leadership.create', ['kind' => 'direcao-regional'] + $regionQuery)" icon="plus">Nomear Direção regional</x-ui.button>
                    @endif
                    <x-ui.button :href="route('access.assignments.regional', $regionQuery)" variant="secondary" icon="arrow-right">Ver atribuições</x-ui.button>
                </div>
            </section>
        @endif
    </div>

    <section class="panel structure-record" aria-labelledby="region-organization">
        <h2 id="region-organization">Organização da regional</h2>
        <div class="structure-record-actions">
            <x-ui.button :href="route('structure.units', $regionQuery)" variant="secondary" icon="building">Ver núcleos</x-ui.button>
            <x-ui.button :href="route('structure.classrooms', $regionQuery)" variant="secondary" icon="users">Ver turmas</x-ui.button>
            <x-ui.button :href="route('structure.offerings', $regionQuery)" variant="secondary" icon="calendar">Ver ofertas</x-ui.button>
            <x-ui.button :href="route('structure.curriculum', $regionQuery)" variant="secondary" icon="book">Ver currículo</x-ui.button>
        </div>
    </section>
@endsection
