@extends('layouts.structure', ['showRegionalSelection' => false])
@section('structure-description', $unit ? $unit->name.' · '.$region->name : ($region?->name ?? 'Administração e regionais'))

@section('structure-actions')
    @if($sources['canManagePilot'])
        <x-ui.button :href="route('accounts.pilot.create', array_filter(['region' => $region?->id, 'from_team' => 1, 'team_unit' => $unit?->id, 'team_q' => $filters['q'] ?? null, 'team_page' => $filters['page'] ?? null, 'preset_role' => $unit ? 'unit_team' : null]))" icon="plus">Cadastrar conta do piloto</x-ui.button>
    @endif
@endsection

@section('structure-content')
    <div class="team-shortcuts" aria-label="Gestão da equipe">
        @if($canViewBoard)
            <x-ui.button :href="route('responsibilities.index', ['unit' => $unit->id, 'region' => $region->id])" variant="secondary" icon="users">Quadro de funções</x-ui.button>
        @endif
        @if($sources['canManage'])
            <x-ui.button :href="$region ? route('access.assignments.regional', ['region' => $region->id]) : route('access.assignments')" variant="secondary" icon="lock">Atribuições e aprovações</x-ui.button>
        @endif
        @if($sources['canManagePilot'])
            <x-ui.button :href="route('accounts.pilot.index', array_filter(['region' => $region?->id]))" variant="secondary" icon="user">Gerenciar contas do piloto</x-ui.button>
        @endif
    </div>

    <form class="panel structure-record team-filters" action="{{ route('team.index') }}" method="GET" data-team-filters aria-label="Filtrar colaboradores">
        <div class="team-filter-fields">
            <x-ui.input name="q" label="Nome do colaborador" type="search" :value="$filters['q'] ?? ''" maxlength="120" />
            @if($binding->scope === 'global')
                <x-ui.select name="region" label="Regional" data-team-region>
                    <option value="">Todas as regionais</option>
                    @foreach($regions as $item)
                        <option value="{{ $item->id }}" @selected($region?->id === $item->id)>{{ $item->name }}</option>
                    @endforeach
                </x-ui.select>
            @elseif($region)
                <input type="hidden" name="region" value="{{ $region->id }}">
            @endif
            @if(!$binding->local_unit_id && $units->isNotEmpty())
                <x-ui.select name="unit" label="Núcleo" data-team-unit>
                    <option value="">Todos os núcleos</option>
                    @foreach($units as $item)
                        <option value="{{ $item->id }}" data-region="{{ $item->region_id }}" @selected($unit?->id === $item->id)>{{ $region ? $item->name : $item->region->name.' · '.$item->name }}</option>
                    @endforeach
                </x-ui.select>
            @elseif($unit)
                <input type="hidden" name="unit" value="{{ $unit->id }}">
            @endif
        </div>
        <div class="structure-record-actions">
            <x-ui.button type="submit" variant="secondary" icon="search">Filtrar equipe</x-ui.button>
            @if(isset($filters['q']))
                <x-ui.button :href="route('team.index', \Illuminate\Support\Arr::except($filters, ['q', 'page']))" variant="ghost">Limpar busca</x-ui.button>
            @endif
        </div>
    </form>

    <section class="panel structure-record" aria-label="Lista de colaboradores">
        @if($people->isEmpty())
            <p>Nenhum colaborador encontrado neste escopo.</p>
        @else
            <div class="team-table-wrap">
                <table class="team-table" role="table">
                    <thead role="rowgroup"><tr role="row">
                        <th scope="col">Colaborador</th><th scope="col">Funções e acessos</th><th scope="col">Ações</th>
                    </tr></thead>
                    <tbody role="rowgroup">
                        @foreach($people as $person)
                            @php($rows = $functions->get($person->id, collect())->unique(fn ($row) => [$row['name'], $row['scope'], $row['state']]))
                            <tr role="row" data-team-person="{{ $person->id }}">
                                <td role="cell" data-label="Colaborador">
                                    <strong>{{ $person->name }}</strong>
                                    @if(!$person->is_active)
                                        <div><x-ui.badge tone="neutral">Conta desativada</x-ui.badge></div>
                                    @elseif($pilotIds->has($person->id) && !$person->hasVerifiedEmail())
                                        <div><x-ui.badge tone="warning">Conta provisória</x-ui.badge></div>
                                    @endif
                                </td>
                                <td role="cell" data-label="Funções e acessos">
                                    @foreach($rows->take(3) as $item)
                                        <div class="team-function-line">
                                            <span><strong>{{ $item['name'] }}</strong><small>{{ $item['scope'] }}</small></span>
                                            <x-ui.badge :tone="$item['tone']">{{ $item['state'] }}</x-ui.badge>
                                        </div>
                                    @endforeach
                                    @if($rows->count() > 3)<small>Mais {{ $rows->count() - 3 }} na ficha</small>@endif
                                    @if($rows->isEmpty())<span>Sem função vigente ou pendente neste escopo.</span>@endif
                                </td>
                                <td role="cell" data-label="Ações">
                                    <div class="team-actions">
                                        <x-ui.button :href="route('team.show', ['account' => $person->id] + $filters)" :aria-label="'Abrir ficha de '.$person->name" variant="secondary" size="sm" icon="arrow-right">Abrir ficha</x-ui.button>
                                        @if($person->is_active && $person->id !== auth()->id() && ($managementAreas !== [] || $pilotIds->has($person->id)))
                                            <x-ui.button :href="route('team.functions.create', ['account' => $person->id] + $filters)" :aria-label="'Adicionar função para '.$person->name" variant="ghost" size="sm" icon="plus">Adicionar função</x-ui.button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @include('enrollment.partials.pagination', ['pages' => $people])
        @endif
    </section>
@endsection
