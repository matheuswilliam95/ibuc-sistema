@extends('treasury.layout')

@section('structure-actions')
    <x-ui.button :href="route('treasury.expenses.show', ['expense' => $expense->id] + $criteria)" variant="secondary" icon="arrow-left">Abrir despesa</x-ui.button>
@endsection

@section('treasury-content')
    <section class="panel structure-record">
        <x-ui.form-header :title="'Notinha #'.$document->id" :description="($expense->description ?: 'Rascunho').' · '.\App\Treasury\TreasuryValues::money($expense->amount_cents ?? 0)" icon="text" />
        <x-ui.badge :tone="$document->status === 'accepted' ? 'success' : 'warning'">{{ \App\Models\TreasuryDocument::STATUSES[$document->status] }}</x-ui.badge>
        @include('treasury.partials.files', ['linkedFiles' => $document->files])
        @if($repeated)
            <x-ui.alert tone="warning" title="Arquivo repetido no núcleo">Confira se os arquivos correspondem à mesma notinha antes de aceitar.</x-ui.alert>
        @endif
    </section>

    @if(in_array($expense->status, ['open', 'paid', 'reversed'], true))
        <form method="POST" action="{{ route('treasury.documents.review', ['document' => $document->id] + $criteria) }}" class="panel structure-record treasury-form">
            @csrf
            @if($document->status === 'pending')
                <x-ui.form-header title="Dados para conferência" icon="check-circle" />
                @include('treasury.partials.document-fields')
                <x-ui.textarea name="reason" label="Observação ou motivo da recusa" maxlength="500" :error="$errors->first('reason')">{{ old('reason') }}</x-ui.textarea>
                <div class="structure-record-actions">
                    <x-ui.button type="submit" name="decision" value="accepted" icon="check">Aceitar documento</x-ui.button>
                    <x-ui.button type="submit" name="decision" value="rejected" variant="danger">Recusar documento</x-ui.button>
                </div>
            @else
                <dl class="structure-details structure-record-details">
                    <div><dt>Tipo</dt><dd>{{ \App\Models\TreasuryDocument::KINDS[$document->kind] ?? 'A informar' }}</dd></div>
                    <div><dt>Emitente</dt><dd>{{ $document->issuer ?? '—' }}</dd></div>
                    <div><dt>Emissão</dt><dd>{{ $document->issued_on?->format('d/m/Y') ?? '—' }}</dd></div>
                    <div><dt>Valor</dt><dd>{{ $document->amount_cents ? \App\Treasury\TreasuryValues::money($document->amount_cents) : '—' }}</dd></div>
                </dl>
                <x-ui.textarea name="reason" label="Motivo da reabertura" maxlength="500" :error="$errors->first('reason')" required>{{ old('reason') }}</x-ui.textarea>
                <div class="structure-record-actions"><x-ui.button type="submit" name="decision" value="pending" variant="secondary">Reabrir conferência</x-ui.button></div>
            @endif
        </form>
    @else
        <p>A conferência fica disponível após confirmar a despesa.</p>
    @endif
@endsection
