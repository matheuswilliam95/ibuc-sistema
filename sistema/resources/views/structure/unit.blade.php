@extends('layouts.structure', ['focusRegionalSelection' => true, 'showRegionalSelection' => false])
@section('structure-description', 'Núcleo da regional '.$region->name)

@php($unitQuery = ['region' => $region->id, 'unit' => $unit->id])

@section('structure-actions')
    @if($canOpenWaitlist)
        <x-ui.button :href="route('waitlist.index', $unitQuery)" icon="list">Lista de espera</x-ui.button>
    @endif
    <x-ui.button :href="route('structure.units', ['region' => $region->id])" variant="secondary" icon="arrow-left">Voltar aos núcleos</x-ui.button>
@endsection

@section('structure-content')
    <div class="structure-records">
        <section class="panel structure-record" aria-labelledby="unit-information">
            <div class="structure-record-heading">
                <span class="structure-record-icon"><x-ui.icon name="building" :size="24" /></span>
                <h2 id="unit-information">Informações do núcleo</h2>
            </div>
            <dl class="structure-details structure-record-details">
                <div><dt>Código do núcleo</dt><dd>{{ $unit->code }}</dd></div>
                <div><dt>Regional</dt><dd>{{ $region->name }}</dd></div>
                <div class="structure-record-full-detail"><dt>Fuso horário da regional</dt><dd>{{ $region->timezone }}</dd></div>
            </dl>
        </section>

        <section class="panel structure-record" aria-labelledby="unit-responsibilities">
            <div class="structure-record-heading">
                <span class="structure-record-icon"><x-ui.icon name="users" :size="24" /></span>
                <h2 id="unit-responsibilities">Equipe e acessos</h2>
            </div>
            <div class="structure-record-actions">
                <x-ui.button :href="route('team.index', $unitQuery)" icon="users">Abrir equipe</x-ui.button>
            </div>
            @if($canViewResponsibilities)
                <p>Consulte a Diretoria, a Coordenação Pedagógica e as equipes deste núcleo.</p>
                <div class="structure-record-actions structure-record-footer">
                    <x-ui.button :href="route('responsibilities.index', $unitQuery)" icon="arrow-right">Ver responsáveis</x-ui.button>
                </div>
            @else
                <p>Para consultar o quadro, selecione um contexto com acesso aos responsáveis deste núcleo.</p>
                <div class="structure-record-actions structure-record-footer">
                    <x-ui.button :href="route('access.contexts')" variant="secondary" icon="users">Trocar contexto</x-ui.button>
                </div>
            @endif
        </section>

        <section class="panel structure-record" aria-labelledby="unit-classrooms">
            <div class="structure-record-heading">
                <span class="structure-record-icon"><x-ui.icon name="users" :size="24" /></span>
                <h2 id="unit-classrooms">Turmas</h2>
            </div>
            <div class="structure-record-actions structure-record-footer">
                <x-ui.button :href="route('structure.classrooms', $unitQuery)" variant="secondary" icon="arrow-right">Ver turmas</x-ui.button>
                <x-ui.button :href="route('structure.curriculum', $unitQuery)" variant="secondary" icon="book">Ver níveis</x-ui.button>
            </div>
        </section>

        <section class="panel structure-record" aria-labelledby="unit-offerings">
            <div class="structure-record-heading">
                <span class="structure-record-icon"><x-ui.icon name="calendar" :size="24" /></span>
                <h2 id="unit-offerings">Ofertas</h2>
            </div>
            <div class="structure-record-actions structure-record-footer">
                <x-ui.button :href="route('structure.offerings', $unitQuery)" variant="secondary" icon="arrow-right">Ver ofertas</x-ui.button>
            </div>
        </section>
    </div>
@endsection
