@extends('treasury.layout')

@section('structure-actions')
    <x-ui.button :href="route('treasury.expenses.create', ['mode' => 'purchase'])" icon="plus">Lançar compra</x-ui.button>
    <x-ui.button :href="route('treasury.expenses.create')" variant="secondary" icon="plus">Nova despesa</x-ui.button>
@endsection

@section('treasury-content')
    <form method="GET" action="{{ route('treasury.overview') }}" class="panel structure-record treasury-filters">
        <div class="treasury-grid treasury-period">
            <x-ui.input name="from" label="Período de" type="date" :value="$period['from']" :error="$errors->first('from')" required />
            <x-ui.input name="to" label="Até" type="date" :value="$period['to']" :error="$errors->first('to')" required />
            <x-ui.button type="submit" variant="secondary" icon="search">Aplicar período</x-ui.button>
        </div>
    </form>

    <section class="treasury-metric-section" aria-labelledby="treasury-spending">
        <h2 id="treasury-spending">Gastos do núcleo</h2>
        <div class="treasury-metrics">
            @foreach([
                'competence' => ['Despesas por competência', ['status' => 'confirmed']],
                'outstanding' => ['Em aberto', ['status' => 'open']],
                'paid' => ['Pagamentos', ['basis' => 'cash', 'movement' => 'payment']],
                'refunded' => ['Estornos', ['basis' => 'cash', 'movement' => 'refund']],
                'net' => ['Gasto líquido no caixa', ['basis' => 'cash']],
            ] as $key => [$label, $filter])
                <a class="panel treasury-metric" href="{{ route('treasury.report', $period + $filter) }}">
                    <span>{{ $label }}</span>
                    <strong>{{ \App\Treasury\TreasuryValues::money($totals[$key]) }}</strong>
                </a>
            @endforeach
        </div>
    </section>

    <section class="treasury-metric-section" aria-labelledby="treasury-documentation">
        <h2 id="treasury-documentation">Documentação das compras</h2>
        <div class="treasury-metrics">
            @foreach([
                'documented' => ['Valor documentado', 'documented'],
                'uncovered' => ['A comprovar', 'uncovered'],
                'exceptions' => ['Encerrado com justificativa', 'exception'],
            ] as $key => [$label, $coverage])
                <a class="panel treasury-metric" href="{{ route('treasury.report', $period + ['kind' => 'purchase', 'status' => 'confirmed', 'coverage' => $coverage]) }}">
                    <span>{{ $label }}</span>
                    <strong>{{ \App\Treasury\TreasuryValues::money($totals[$key]) }}</strong>
                </a>
            @endforeach
        </div>
    </section>
@endsection
