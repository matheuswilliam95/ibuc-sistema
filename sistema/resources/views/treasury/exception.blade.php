@extends('treasury.layout')
@section('treasury-content')
    <form method="POST" action="{{ route('treasury.documents.exception', ['expense' => $expense->id] + $criteria) }}" class="panel structure-record treasury-form">
        @csrf
        <x-ui.form-header :title="$expense->description" icon="text" />
        @include('treasury.partials.document-status')
        @if($expense->document_exception)
            <p>Justificativa: {{ $expense->document_exception }}</p>
        @else
            <x-ui.textarea name="reason" label="Justificativa para encerrar a pendência" maxlength="500" :error="$errors->first('reason')" required>{{ old('reason') }}</x-ui.textarea>
        @endif
        <div class="structure-record-actions">
            <x-ui.button type="submit" name="decision" :value="$expense->document_exception ? 'reopen' : 'close'" icon="check">
                {{ $expense->document_exception ? 'Reabrir pendência' : 'Encerrar com justificativa' }}
            </x-ui.button>
            <x-ui.button :href="route('treasury.expenses.show', ['expense' => $expense->id] + $criteria)" variant="ghost">Cancelar</x-ui.button>
        </div>
    </form>
@endsection
