@extends('treasury.layout')
@section('treasury-content')
    <form method="POST" enctype="multipart/form-data" action="{{ route('treasury.documents.store', ['expense' => $expense->id] + $criteria) }}"
        class="panel structure-record treasury-form" data-treasury-form>
        @csrf
        <input type="hidden" name="submission_key" value="{{ old('submission_key', $submissionKey) }}">
        <x-ui.form-header :title="$expense->description ?: 'Despesa #'.$expense->id" icon="text" />
        @include('treasury.partials.upload')
        <details class="treasury-details" @if($errors->hasAny(['kind', 'issuer', 'number', 'amount', 'issued_on', 'access_key', 'issuer_tax_id', 'recipient_tax_id'])) open @endif>
            <summary>Preencher os dados da notinha agora</summary>
            @include('treasury.partials.document-fields')
        </details>
        <p role="status" data-treasury-sending hidden>Enviando notinha…</p>
        <div class="structure-record-actions">
            <x-ui.button type="submit" icon="plus">Enviar notinha</x-ui.button>
            <x-ui.button :href="route('treasury.expenses.show', ['expense' => $expense->id] + $criteria)" variant="ghost">Cancelar</x-ui.button>
        </div>
    </form>
@endsection
