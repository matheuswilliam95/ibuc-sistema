@extends('treasury.layout')
@inject('treasuryReports', 'App\Treasury\TreasuryReports')

@section('structure-actions')
    @if($reporting)
        <x-ui.button :href="route('treasury.export', $criteria)" icon="text">Exportar CSV</x-ui.button>
    @else
        <x-ui.button :href="route('treasury.expenses.create', ['mode' => 'purchase'] + $criteria)" icon="plus">Lançar compra</x-ui.button>
        <x-ui.button :href="route('treasury.expenses.create', $criteria)" variant="secondary" icon="plus">Nova despesa</x-ui.button>
    @endif
@endsection

@section('treasury-content')
    @php($listRoute = $reporting ? 'treasury.report' : 'treasury.expenses.index')
    <form method="GET" action="{{ route($listRoute) }}" class="panel structure-record treasury-filters">
        @foreach(['coverage', 'movement'] as $detail)
            @if(isset($criteria[$detail]))<input type="hidden" name="{{ $detail }}" value="{{ $criteria[$detail] }}">@endif
        @endforeach
        <div class="treasury-grid">
            <x-ui.input name="q" label="Buscar despesa" type="search" placeholder="Descrição, fornecedor ou nº da nota" :value="$criteria['q'] ?? ''" />
            <x-ui.select name="basis" label="Base das datas">
                @foreach(\App\Treasury\TreasuryReports::DATE_BASES as $value => $label)
                    <option value="{{ $value }}" @selected(($criteria['basis'] ?? 'competence') === $value)>{{ $label }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.input name="from" label="De" type="date" :value="$criteria['from'] ?? ''" :error="$errors->first('from')" />
            <x-ui.input name="to" label="Até" type="date" :value="$criteria['to'] ?? ''" :error="$errors->first('to')" />
        </div>
        <details class="treasury-details" @if(array_intersect_key($criteria, array_flip(['kind', 'status', 'docs', 'supplier', 'category', 'offering', 'area']))) open @endif>
            <summary>Mais filtros</summary>
            <div class="treasury-grid">
                <x-ui.select name="kind" label="Tipo de despesa">
                    <option value="">Todos</option>
                    <option value="purchase" @selected(($criteria['kind'] ?? '') === 'purchase')>Compra</option>
                    <option value="expense" @selected(($criteria['kind'] ?? '') === 'expense')>Outra despesa</option>
                </x-ui.select>
                <x-ui.select name="status" label="Situação da despesa">
                    <option value="">Todas</option>
                    @foreach(['confirmed' => 'Confirmadas'] + \App\Models\TreasuryExpense::STATUSES as $value => $label)
                        <option value="{{ $value }}" @selected(($criteria['status'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.select name="docs" label="Documentação">
                    <option value="">Todas</option>
                    @foreach(\App\Models\TreasuryExpense::DOCUMENT_STATES as $value => $label)
                        <option value="{{ $value }}" @selected(($criteria['docs'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.select name="category" label="Categoria">
                    <option value="">Todas</option>
                    @foreach($categories as $item)<option value="{{ $item->id }}" @selected((int) ($criteria['category'] ?? 0) === $item->id)>{{ $item->name }}</option>@endforeach
                </x-ui.select>
                <x-ui.select name="supplier" label="Fornecedor">
                    <option value="">Todos</option>
                    @foreach($suppliers as $item)<option value="{{ $item->id }}" @selected((int) ($criteria['supplier'] ?? 0) === $item->id)>{{ $item->name }}</option>@endforeach
                </x-ui.select>
                <x-ui.select name="offering" label="Oferta de módulo">
                    <option value="">Todas</option>
                    @foreach($offerings as $item)<option value="{{ $item->id }}" @selected((int) ($criteria['offering'] ?? 0) === $item->id)>{{ $item->name }}</option>@endforeach
                </x-ui.select>
                <x-ui.select name="area" label="Área">
                    <option value="">Todas</option>
                    @foreach(\App\Organization\ResponsibilityArea::cases() as $item)<option value="{{ $item->value }}" @selected((int) ($criteria['area'] ?? 0) === $item->value)>{{ $item->label() }}</option>@endforeach
                </x-ui.select>
            </div>
        </details>
        <div class="structure-record-actions">
            <x-ui.button type="submit" variant="secondary" icon="search">Filtrar despesas</x-ui.button>
            @if($criteria)<x-ui.button :href="route($listRoute)" variant="ghost">Limpar filtros</x-ui.button>@endif
        </div>
    </form>

    <section class="panel structure-record" aria-label="Despesas do núcleo">
        @if($records->isNotEmpty())
            <div class="treasury-table-wrap">
                <table class="treasury-table" role="table">
                    <thead role="rowgroup"><tr role="row">
                        <th scope="col">Descrição</th><th scope="col">Datas</th><th scope="col">Valor</th>
                        <th scope="col">Situação</th><th scope="col">Documentação</th><th scope="col">Ações</th>
                    </tr></thead>
                    <tbody role="rowgroup">
                        @foreach($records as $record)
                            <tr role="row">
                                <td data-label="Descrição" role="cell"><strong>{{ $record->description ?? 'Rascunho sem descrição' }}</strong>
                                    <small>{{ implode(' · ', array_filter([$record->supplier_name, $record->category_name, $record->offering?->name])) }}</small></td>
                                <td data-label="Datas" role="cell">{{ $record->incurred_on?->format('d/m/Y') ?? '—' }}
                                    @if($record->due_on)<small>Vence em {{ $record->due_on->format('d/m/Y') }}</small>@endif
                                    @if($reporting && $record->effectivePayment)<small>Baixa em {{ $record->effectivePayment->paid_on->format('d/m/Y') }}</small>
                                        @if($record->effectivePayment->reversed_on)<small>Estorno em {{ $record->effectivePayment->reversed_on->format('d/m/Y') }}</small>@endif
                                    @endif
                                </td>
                                <td data-label="Valor" role="cell">
                                    {{ $record->amount_cents === null ? '—' : \App\Treasury\TreasuryValues::money($record->amount_cents) }}
                                    @if($reporting && $record->effectivePayment)
                                        @php([$paid, $refunded] = $treasuryReports->cashAmounts($record->effectivePayment, $criteria))
                                        @if($paid > 0)<small>Pago no período {{ \App\Treasury\TreasuryValues::money($paid) }}</small>@endif
                                        @if($refunded > 0)<small>Estornado no período {{ \App\Treasury\TreasuryValues::money($refunded) }}</small>@endif
                                    @endif
                                </td>
                                <td data-label="Situação" role="cell">@include('treasury.partials.expense-status', ['expense' => $record])</td>
                                <td data-label="Documentação" role="cell">
                                    @if($record->document_state)
                                        @include('treasury.partials.document-status', ['expense' => $record])
                                        @if($reporting)<small>{{ \App\Treasury\TreasuryValues::money($record->documented_cents) }} documentados</small>
                                            <small>{{ \App\Treasury\TreasuryValues::money($record->uncovered_cents) }} a comprovar</small>@endif
                                    @else
                                        —
                                    @endif
                                </td>
                                <td data-label="Ações" role="cell">
                                    <x-ui.button :href="route('treasury.expenses.show', ['expense' => $record->id] + ($reporting ? ['return_to' => 'report'] : []) + $criteria)" variant="secondary" size="sm" icon="arrow-right">Abrir despesa</x-ui.button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @include('enrollment.partials.pagination', ['pages' => $records])
        @else
            <p>Nenhuma despesa encontrada para os filtros selecionados.</p>
        @endif
    </section>
@endsection
