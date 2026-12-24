@extends('treasury.layout')

@section('structure-actions')
    @if($expense->status === 'open')
        <x-ui.button :href="route('treasury.expenses.payment', ['expense' => $expense->id] + $criteria)" icon="check">Registrar pagamento</x-ui.button>
    @elseif($expense->status === 'draft')
        <x-ui.button :href="route('treasury.expenses.edit', ['expense' => $expense->id] + $criteria)" icon="text">Retomar rascunho</x-ui.button>
    @endif
    <x-ui.button :href="route(isset($criteria['return_to']) ? 'treasury.report' : 'treasury.expenses.index', \Illuminate\Support\Arr::except($criteria, 'return_to'))" variant="secondary" icon="arrow-left">Voltar à lista</x-ui.button>
@endsection

@section('treasury-content')
    <div class="structure-records">
        <section class="panel structure-record">
            <x-ui.form-header :title="$expense->description ?: 'Rascunho sem descrição'" :description="'Despesa #'.$expense->id" icon="text" />
            <dl class="structure-details structure-record-details">
                <div><dt>Valor</dt><dd>{{ $expense->amount_cents === null ? 'A informar' : \App\Treasury\TreasuryValues::money($expense->amount_cents) }}</dd></div>
                <div><dt>Situação</dt><dd>@include('treasury.partials.expense-status')</dd></div>
                <div><dt>Fornecedor</dt><dd>{{ $expense->supplier_name ?? '—' }}</dd></div>
                <div><dt>Categoria</dt><dd>{{ $expense->category_name ?? '—' }}</dd></div>
                <div><dt>Competência</dt><dd>{{ $expense->incurred_on?->format('d/m/Y') ?? '—' }}</dd></div>
                <div><dt>Vencimento</dt><dd>{{ $expense->due_on?->format('d/m/Y') ?? '—' }}</dd></div>
                @foreach(['Área' => $expense->area?->label(), 'Evento' => $expense->event_name, 'Módulo' => $expense->offering?->name, 'Observações' => $expense->notes] as $label => $value)
                    @if($value)<div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>@endif
                @endforeach
            </dl>
            @if($expense->status === 'open')
                <div class="structure-record-actions">
                    <x-ui.button :href="route('treasury.expenses.adjustment', ['expense' => $expense->id, 'decision' => 'cancel'] + $criteria)" variant="ghost">Cancelar despesa</x-ui.button>
                </div>
            @endif
        </section>

        <section class="panel structure-record">
            <x-ui.form-header title="Pagamentos" icon="check-circle" />
            @forelse($expense->payments as $payment)
                <div class="treasury-entry">
                    <strong>{{ \App\Treasury\TreasuryValues::money($payment->amount_cents) }} · {{ $payment->paid_on->format('d/m/Y') }}</strong>
                    <p>{{ $payment->account_name }} · {{ \App\Models\TreasuryPayment::METHODS[$payment->method] }}
                        @if($payment->status === 'invalidated') · Baixa invalidada @elseif($payment->reversed_on) · Estornada em {{ $payment->reversed_on->format('d/m/Y') }} @endif
                    </p>
                    @include('treasury.partials.files', ['linkedFiles' => $payment->files])
                </div>
            @empty
                <p>Nenhum pagamento registrado.</p>
            @endforelse
            @if($expense->effectivePayment)
                <details class="treasury-details" @if($errors->hasAny(['payment_files', 'files'])) open @endif>
                    <summary>Anexar comprovante da baixa</summary>
                    <form method="POST" enctype="multipart/form-data" action="{{ route('treasury.expenses.proof', ['expense' => $expense->id] + $criteria) }}" class="treasury-form" data-treasury-form>
                        @csrf
                        @include('treasury.partials.upload', ['paymentUpload' => true])
                        <p role="status" data-treasury-sending hidden>Enviando comprovante…</p>
                        <x-ui.button type="submit" variant="secondary" size="sm" icon="plus">Salvar comprovante</x-ui.button>
                    </form>
                </details>
            @endif
            @if($expense->status === 'paid')
                <div class="structure-record-actions">
                    <x-ui.button :href="route('treasury.expenses.adjustment', ['expense' => $expense->id, 'decision' => 'invalidate'] + $criteria)" variant="ghost">Corrigir baixa</x-ui.button>
                    <x-ui.button :href="route('treasury.expenses.adjustment', ['expense' => $expense->id, 'decision' => 'reverse'] + $criteria)" variant="secondary">Registrar estorno</x-ui.button>
                </div>
            @endif
        </section>
    </div>

    <section class="panel structure-record">
        <x-ui.form-header title="Notinhas e documentos" icon="text" />
        @if($expense->document_state)
            <div class="treasury-document-summary">
                @include('treasury.partials.document-status')
                <span>Documentado <strong>{{ \App\Treasury\TreasuryValues::money($expense->documented_cents) }}</strong></span>
                <span>A comprovar <strong>{{ \App\Treasury\TreasuryValues::money($expense->uncovered_cents) }}</strong></span>
            </div>
            @if($expense->document_exception)<p>Justificativa: {{ $expense->document_exception }}</p>@endif
        @endif
        @forelse($expense->documents as $document)
            <article class="treasury-entry">
                <div class="treasury-entry-heading">
                    <div>
                        <strong>{{ \App\Models\TreasuryDocument::KINDS[$document->kind] ?? 'Notinha' }} {{ $document->number ?: '#'.$document->id }}</strong>
                        <p>{{ implode(' · ', array_filter([$document->issuer, $document->issued_on?->format('d/m/Y'), $document->amount_cents ? \App\Treasury\TreasuryValues::money($document->amount_cents) : null])) }}</p>
                    </div>
                    <x-ui.badge :tone="match($document->status) { 'accepted' => 'success', 'rejected' => 'danger', default => 'warning' }">{{ \App\Models\TreasuryDocument::STATUSES[$document->status] }}</x-ui.badge>
                </div>
                @include('treasury.partials.files', ['linkedFiles' => $document->files])
                <div class="structure-record-actions">
                    @if(!in_array($expense->status, ['draft', 'cancelled'], true))
                        <x-ui.button :href="route('treasury.documents.show', ['document' => $document->id] + $criteria)" variant="secondary" size="sm" icon="arrow-right">Abrir conferência</x-ui.button>
                    @endif
                </div>
                @if($document->status !== 'rejected' && $expense->status !== 'cancelled')
                    <details class="treasury-details">
                        <summary>Acrescentar outra via</summary>
                        <form method="POST" enctype="multipart/form-data" action="{{ route('treasury.documents.append', ['document' => $document->id] + $criteria) }}" class="treasury-form" data-treasury-form>
                            @csrf
                            @include('treasury.partials.upload', ['uploadId' => 'files-'.$document->id, 'photoId' => 'photo-'.$document->id])
                            <p role="status" data-treasury-sending hidden>Enviando arquivo…</p>
                            <x-ui.button type="submit" variant="secondary" size="sm" icon="plus">Adicionar arquivos</x-ui.button>
                        </form>
                    </details>
                @endif
            </article>
        @empty
            <p>Nenhuma notinha anexada.</p>
        @endforelse
        <div class="structure-record-actions">
            @if($expense->status !== 'cancelled')
                <x-ui.button :href="route('treasury.documents.create', ['expense' => $expense->id] + $criteria)" variant="secondary" icon="plus">Anexar notinha</x-ui.button>
            @endif
            @if(in_array($expense->document_state, ['missing', 'partial', 'difference', 'exception'], true))
                <x-ui.button :href="route('treasury.documents.exception-form', ['expense' => $expense->id] + $criteria)" variant="ghost">Tratar pendência documental</x-ui.button>
            @endif
        </div>
    </section>

    <section class="panel structure-record">
        <x-ui.form-header title="Histórico" icon="list" />
        <ol class="treasury-history">
            @foreach($expense->activity as $event)
                <li><strong>{{ $event->action }}</strong>
                    <p>{{ $event->actor->name }} · {{ $event->created_at->setTimezone($region->timezone)->format('d/m/Y H:i') }}</p>
                    @if($event->reason)<p>{{ $event->reason }}</p>@endif
                </li>
            @endforeach
        </ol>
    </section>
@endsection
