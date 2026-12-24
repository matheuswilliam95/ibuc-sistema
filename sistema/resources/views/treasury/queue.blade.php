@extends('treasury.layout')
@section('treasury-content')
    <div class="structure-records">
        <section class="panel structure-record">
            <x-ui.form-header title="Documentos recebidos" icon="list" />
            @forelse($pending as $note)
                <div class="access-person">
                    <div><strong>{{ $note->expense->description }}</strong>
                        <p>Notinha #{{ $note->id }} · {{ $note->issuer ?: $note->expense->supplier_name ?: 'Emitente a informar' }}</p>
                    </div>
                    <x-ui.button :href="route('treasury.documents.show', $note)" variant="secondary" size="sm" icon="arrow-right">Conferir notinha</x-ui.button>
                </div>
            @empty
                <p>Nenhuma notinha aguardando conferência.</p>
            @endforelse
            @include('enrollment.partials.pagination', ['pages' => $pending])
        </section>
        <section class="panel structure-record">
            <x-ui.form-header title="Divergências de valor" icon="alert" />
            @forelse($differences as $expense)
                <div class="access-person">
                    <div><strong>{{ $expense->description }}</strong>
                        <p>Compra de {{ \App\Treasury\TreasuryValues::money($expense->amount_cents) }} · {{ \App\Treasury\TreasuryValues::money($expense->documented_cents) }} documentados</p>
                    </div>
                    <x-ui.button :href="route('treasury.expenses.show', $expense)" variant="secondary" size="sm" icon="arrow-right">Abrir despesa</x-ui.button>
                </div>
            @empty
                <p>Nenhum valor divergente.</p>
            @endforelse
            @include('enrollment.partials.pagination', ['pages' => $differences])
        </section>
    </div>
@endsection
