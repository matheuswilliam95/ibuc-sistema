@extends('treasury.layout')
@section('treasury-content')
    <form method="POST" action="{{ route('treasury.expenses.adjust', ['expense' => $expense->id, 'decision' => $decision] + $criteria) }}" class="panel structure-record treasury-form">
        @csrf
        @if($expense->effectivePayment)<input type="hidden" name="payment_id" value="{{ $expense->effectivePayment->id }}">@endif
        <x-ui.form-header :title="$expense->description" :description="\App\Treasury\TreasuryValues::money($expense->amount_cents)" icon="text" />
        @if($decision === 'reverse')
            <x-ui.input name="reversed_on" type="date" label="Data da devolução efetiva" :value="old('reversed_on', $today)"
                :min="$expense->effectivePayment->paid_on->toDateString()" :max="$today" :error="$errors->first('reversed_on')" required />
        @endif
        <x-ui.textarea name="reason" label="Motivo" maxlength="500" :error="$errors->first('reason')" required>{{ old('reason') }}</x-ui.textarea>
        <div class="structure-record-actions">
            <x-ui.button type="submit" :variant="$decision === 'cancel' ? 'danger' : 'primary'" icon="check">{{ $structurePageTitle }}</x-ui.button>
            <x-ui.button :href="route('treasury.expenses.show', ['expense' => $expense->id] + $criteria)" variant="ghost">Voltar à despesa</x-ui.button>
        </div>
    </form>
@endsection
