@extends('layouts.structure', ['focusRegionalSelection' => true])
@section('structure-description', $unit->name.' · '.$region->name)

@section('structure-actions')
    @if($managementAreas)
        <x-ui.button :href="route('responsibilities.create', $boardRoute)" icon="plus">Nova designação</x-ui.button>
    @endif
    @if($binding->role !== 'unit_team')
        <x-ui.button :href="route('structure.units.show', ['unit' => $unit->id, 'region' => $region->id])" variant="secondary" icon="arrow-left">Voltar ao núcleo</x-ui.button>
    @endif
@endsection

@section('structure-content')
    <form method="GET" action="{{ route('responsibilities.index', ['unit' => $unit->id]) }}" class="panel structure-record" aria-label="Filtrar responsáveis">
        <input type="hidden" name="region" value="{{ $region->id }}">
        <div class="structure-form-row">
            <x-ui.input name="search" type="search" label="Nome do responsável" :value="$boardFilters['search'] ?? ''" maxlength="120" />
            <x-ui.select name="area_filter" label="Área" icon="users">
                <option value="">Todas as áreas</option>
                @foreach(\App\Organization\ResponsibilityArea::cases() as $area)
                    <option value="{{ $area->value }}" @selected((int) ($boardFilters['area_filter'] ?? 0) === $area->value)>{{ $area->label() }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.select name="level_filter" label="Nível de ensino" icon="book">
                <option value="">Todos os níveis</option>
                @foreach($levels as $level)
                    <option value="{{ $level->id }}" @selected((int) ($boardFilters['level_filter'] ?? 0) === $level->id)>{{ $level->displayName() }} · {{ $level->edition->name }} v{{ $level->edition->version }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.select name="state" label="Situação" icon="list">
                <option value="open" @selected(($boardFilters['state'] ?? 'open') === 'open')>Em aberto</option>
                @foreach(\App\Models\UnitResponsibility::STATES as $value => $label)
                    <option value="{{ $value }}" @selected(($boardFilters['state'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </x-ui.select>
        </div>
        <div class="structure-record-actions">
            <x-ui.button type="submit" variant="secondary" icon="search">Filtrar responsáveis</x-ui.button>
            @if($boardFilters)
                <x-ui.button :href="route('responsibilities.index', ['unit' => $unit->id, 'region' => $region->id])" variant="ghost">Limpar filtros</x-ui.button>
            @endif
        </div>
    </form>

    @php($areas = array_filter(\App\Organization\ResponsibilityArea::cases(), fn ($area) => $fullBoard || $designations->has($area->value)))
    @if(!$areas)
        <x-ui.alert tone="info" title="Nenhuma designação nesta consulta">Ajuste os filtros para consultar as designações da sua lotação.</x-ui.alert>
    @endif
    @foreach([\App\Organization\ResponsibilityArea::Directorate, \App\Organization\ResponsibilityArea::Pedagogy] as $branch)
        @php($branchAreas = array_filter($areas, fn ($area) => $area->branch() === $branch
            && (!isset($boardFilters['area_filter']) || (int) $boardFilters['area_filter'] === $area->value)
            && (!isset($boardFilters['level_filter']) || $area === \App\Organization\ResponsibilityArea::Teachers)))
        @if($branchAreas)
            <section class="panel structure-record" aria-label="{{ $branch->label() }}">
                <x-ui.form-header :title="$branch->label()" :icon="$branch === \App\Organization\ResponsibilityArea::Directorate ? 'building' : 'book'" />
                <div class="responsibility-areas">
                    @foreach($branchAreas as $area)
                        @php($records = $designations->get($area->value, collect()))
                        <section class="responsibility-area" aria-labelledby="area-{{ $area->value }}">
                            <h3 id="area-{{ $area->value }}">{{ match ($area) {
                                \App\Organization\ResponsibilityArea::Directorate => 'Diretores',
                                \App\Organization\ResponsibilityArea::Pedagogy => 'Coordenadores',
                                default => $area->label(),
                            } }}</h3>
                            @if($area === \App\Organization\ResponsibilityArea::Teachers)
                                @php($byLevel = $records->groupBy('level_id'))
                                @forelse($levels->when(isset($boardFilters['level_filter']), fn ($all) => $all->where('id', (int) $boardFilters['level_filter'])) as $level)
                                    <div class="responsibility-level">
                                        <h4>{{ $level->displayName() }}</h4>
                                        <p class="structure-record-code">{{ $level->edition->name }} · versão {{ $level->edition->version }}</p>
                                        @include('responsibilities.designations', ['records' => $byLevel->get($level->id, collect())])
                                    </div>
                                @empty
                                    <p class="structure-record-code">Nenhum nível disponível para esta seleção.</p>
                                @endforelse
                            @else
                                @include('responsibilities.designations')
                            @endif
                        </section>
                    @endforeach
                </div>
            </section>
        @endif
    @endforeach
    @if(!$managementAreas && in_array($binding->role, ['regional_director', 'local_director'], true))
        <x-ui.alert tone="info" title="Cadastro de responsáveis">Use uma conta de direção autorizada para fazer designações.</x-ui.alert>
    @elseif($managementAreas)
        <div><x-ui.button :href="route('responsibilities.suggestions', $boardRoute)" variant="secondary" icon="list">Conferir lotações existentes</x-ui.button></div>
    @endif
@endsection
