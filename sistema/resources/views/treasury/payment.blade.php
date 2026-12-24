@extends('treasury.layout')
@section('treasury-content')
    <form method="POST" action="{{ route('treasury.expenses.pay', ['expense' => $expense->id] + $criteria) }}"
        enctype="multipart/form-data" class="panel structure-record treasury-form" data-treasury-form>
        @csrf
        <input type="hidden" name="payment_key" value="{{ old('payment_key', $paymentKey) }}">
        <x-ui.form-header :title="$expense->description" :description="'Baixa integral de '.\App\Treasury\TreasuryValues::money($expense->amount_cents)" icon="check" />
        @include('treasury.partials.payment-fields')
        <p role="status" data-treasury-sending hidden>Registrando pagamento…</p>
        <div class="structure-record-actions">
            <x-ui.button type="submit" icon="check">Confirmar baixa</x-ui.button>
            <x-ui.button :href="route('treasury.expenses.show', ['expense' => $expense->id] + $criteria)" variant="ghost">Cancelar</x-ui.button>
        </div>
    </form>
@endsection
