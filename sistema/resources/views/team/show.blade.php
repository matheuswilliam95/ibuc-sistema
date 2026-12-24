@extends('layouts.structure', ['showRegionalSelection' => false])
@section('structure-description', $unit ? $unit->name.' · '.$region->name : ($region?->name ?? 'Equipe e acessos'))

@section('structure-actions')
    @if($person->is_active && $person->id !== auth()->id() && ($managementAreas !== [] || $pilotIds->has($person->id)))
        <x-ui.button :href="route('team.functions.create', ['account' => $person->id] + $filters)" icon="plus">Adicionar função</x-ui.button>
    @endif
    <x-ui.button :href="route('team.index', $filters)" variant="secondary" icon="arrow-left">Voltar à equipe</x-ui.button>
@endsection

@section('structure-content')
    @if(!$person->is_active || $pilotIds->has($person->id))
        <section class="panel structure-record" aria-label="Situação da conta">
            <x-ui.form-header title="Conta de acesso" icon="user" />
            @if(!$person->is_active)
                <x-ui.badge tone="neutral">Conta desativada</x-ui.badge>
            @else
                <x-ui.badge :tone="$person->hasVerifiedEmail() ? 'success' : 'warning'">{{ $person->hasVerifiedEmail() ? 'E-mail confirmado' : 'Conta provisória' }}</x-ui.badge>
            @endif
            @if($pilotIds->has($person->id))
                <div class="structure-record-actions">
                    <x-ui.button :href="route('accounts.pilot.index', array_filter(['region' => $region?->id]))" variant="secondary" size="sm">Gerenciar contas do piloto</x-ui.button>
                </div>
            @endif
        </section>
    @endif

    <section class="panel structure-record" aria-labelledby="team-history">
        <h2 id="team-history">Funções e histórico</h2>
        @forelse($functions->get($person->id, collect()) as $item)
            <article class="team-history-row">
                <div>
                    <h3>{{ $item['name'] }}</h3>
                    <p>{{ $item['kind'] }} · {{ $item['scope'] }}</p>
                    <p>Início em {{ $item['start'] }}@if($item['end']) · Fim previsto em {{ $item['end'] }}@endif</p>
                </div>
                <x-ui.badge :tone="$item['tone']">{{ $item['state'] }}</x-ui.badge>
                <div class="team-actions">
                    @if($item['profile'])
                        <x-ui.button :href="$item['profile']" variant="secondary" size="sm" icon="user">Ver perfil</x-ui.button>
                    @endif
                    @if($item['link'])
                        <x-ui.button :href="$item['link']" variant="secondary" size="sm" icon="arrow-right">{{ $item['action'] }}</x-ui.button>
                    @endif
                </div>
            </article>
        @empty
            <p>Nenhuma função cadastrada para esta conta no escopo selecionado.</p>
        @endforelse
    </section>
@endsection
