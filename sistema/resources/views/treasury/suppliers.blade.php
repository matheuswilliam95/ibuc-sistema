@extends('treasury.layout')

@section('structure-actions')
    <x-ui.button :href="route('treasury.suppliers.create', $filters)" icon="plus">Cadastrar fornecedor</x-ui.button>
@endsection

@section('treasury-content')
    <form method="GET" action="{{ route('treasury.suppliers.index') }}" class="panel structure-record treasury-filters">
        <div class="treasury-grid treasury-period">
            <x-ui.input name="q" type="search" label="Nome ou CNPJ" :value="$search" maxlength="120" />
            <x-ui.button type="submit" variant="secondary" icon="search">Buscar fornecedor</x-ui.button>
            @if($search !== '')<x-ui.button :href="route('treasury.suppliers.index')" variant="ghost">Limpar busca</x-ui.button>@endif
        </div>
    </form>
    <section class="panel structure-record" aria-label="Lista de fornecedores">
        @if($suppliers->isNotEmpty())
            <div class="treasury-table-wrap">
                <table class="treasury-table" role="table">
                    <thead role="rowgroup"><tr role="row"><th scope="col">Fornecedor</th><th scope="col">Contato</th><th scope="col">Situação</th><th scope="col">Ações</th></tr></thead>
                    <tbody role="rowgroup">
                        @foreach($suppliers as $supplier)
                            <tr role="row">
                                <td role="cell" data-label="Fornecedor"><strong>{{ $supplier->name }}</strong><small>{{ $supplier->cnpj }}</small></td>
                                <td role="cell" data-label="Contato">{{ $supplier->contact ?: ($supplier->phone || $supplier->email ? '' : '—') }}<small>{{ $supplier->phone }}</small><small>{{ $supplier->email }}</small></td>
                                <td role="cell" data-label="Situação"><x-ui.badge :tone="$supplier->active ? 'success' : 'neutral'">{{ $supplier->active ? 'Ativo' : 'Inativo' }}</x-ui.badge></td>
                                <td role="cell" data-label="Ações">
                                    <div class="structure-record-actions">
                                        <x-ui.button :href="route('treasury.suppliers.edit', ['supplier' => $supplier->id] + $filters)" variant="secondary" size="sm" icon="text" :aria-label="'Editar '.$supplier->name">Editar</x-ui.button>
                                        <form method="POST" action="{{ route('treasury.suppliers.state', ['supplier' => $supplier->id] + $filters) }}">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="active" value="{{ $supplier->active ? '0' : '1' }}">
                                            <x-ui.button type="submit" variant="ghost" size="sm" :aria-label="($supplier->active ? 'Desativar ' : 'Reativar ').$supplier->name">{{ $supplier->active ? 'Desativar' : 'Reativar' }}</x-ui.button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @include('enrollment.partials.pagination', ['pages' => $suppliers])
        @else
            <p>Nenhum fornecedor encontrado.</p>
        @endif
    </section>
@endsection
