@extends('treasury.layout')

@section('treasury-content')
    @php($editing = $expense->exists)
    @php($purchase = $expense->kind === 'purchase')
    <form method="POST" enctype="multipart/form-data" action="{{ route($editing ? 'treasury.expenses.update' : 'treasury.expenses.store', ($editing ? ['expense' => $expense->id] : []) + $criteria) }}"
        class="panel structure-record treasury-form" data-treasury-form>
        @csrf
        @if($editing) @method('PUT') @endif
        <input type="hidden" name="kind" value="{{ $expense->kind }}">
        <input type="hidden" name="submission_key" value="{{ old('submission_key', $submissionKey) }}">
        <input type="hidden" name="document_key" value="{{ old('document_key', $documentKey) }}">
        <input type="hidden" name="payment_key" value="{{ old('payment_key', $paymentKey) }}">
        <x-ui.form-header :title="$purchase ? 'Dados da compra' : 'Dados da despesa'" icon="text" />
        <x-ui.input name="description" :label="$purchase ? 'O que foi comprado?' : 'Descrição da despesa'" maxlength="250"
            :value="old('description', $expense->description)" :error="$errors->first('description')" required />
        <div class="treasury-grid">
            <x-ui.input name="amount" label="Valor em reais" inputmode="decimal" placeholder="0,00" maxlength="25"
                :value="old('amount', $expense->amount_cents === null ? '' : \App\Treasury\TreasuryValues::decimal($expense->amount_cents))" :error="$errors->first('amount')" required />
            <x-ui.select name="category_id" label="Categoria" :error="$errors->first('category_id')" required>
                <option value="">Selecione</option>
                @foreach($categories as $category)
                    <option value="{{ $category->id }}" @selected((int) old('category_id', $expense->category_id) === $category->id)>{{ $category->name }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.input name="incurred_on" type="date" :label="$purchase ? 'Data da compra (competência)' : 'Data de competência'"
                :value="old('incurred_on', $expense->incurred_on?->toDateString() ?? $today)" :error="$errors->first('incurred_on')" required />
            <x-ui.input name="due_on" type="date" label="Vencimento" :value="old('due_on', $expense->due_on?->toDateString())" :error="$errors->first('due_on')" optional />
        </div>
        @if($categories->isEmpty())
            <p class="field__message">Para confirmar a despesa, <a href="{{ route('treasury.settings.create', 'category') }}">cadastre uma categoria</a>. Você pode salvar um rascunho agora.</p>
        @endif

        <div class="treasury-grid" data-treasury-supplier>
            <div hidden data-treasury-supplier-search>
                <label class="field__label" for="filter-treasury-supplier">Buscar fornecedor</label>
                <input id="filter-treasury-supplier" class="input" type="search" placeholder="Nome ou CNPJ" aria-controls="supplier_id">
            </div>
            <x-ui.select name="supplier_id" label="Fornecedor cadastrado" :error="$errors->first('supplier_id')">
                <option value="">Selecione um fornecedor</option>
                @foreach($suppliers as $supplier)
                    <option value="{{ $supplier->id }}" data-tax-id="{{ $supplier->cnpj }}" @selected((int) old('supplier_id', $expense->supplier_id) === $supplier->id)>
                        {{ $supplier->name }}{{ $supplier->cnpj ? ' · '.$supplier->cnpj : '' }}
                    </option>
                @endforeach
            </x-ui.select>
        </div>
        <details class="treasury-details" @if(old('new_supplier') || $errors->has('new_supplier')) open @endif>
            <summary>Cadastrar fornecedor durante o lançamento</summary>
            <x-ui.input name="new_supplier" label="Nome do novo fornecedor" maxlength="160" :value="old('new_supplier')" :error="$errors->first('new_supplier')" />
        </details>

        <details class="treasury-details" @if(old('area', $expense->area?->value) || old('notes', $expense->notes) || old('event_name', $expense->event_name) || old('module_offering_id', $expense->module_offering_id)) open @endif>
            <summary>Área, evento e outras informações</summary>
            <div class="treasury-grid">
                <x-ui.select name="area" label="Área" :error="$errors->first('area')">
                    <option value="">Selecione se aplicável</option>
                    @foreach(\App\Organization\ResponsibilityArea::cases() as $area)
                        <option value="{{ $area->value }}" @selected((int) old('area', $expense->area?->value) === $area->value)>{{ $area->label() }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.input name="event_name" label="Evento" maxlength="140" :value="old('event_name', $expense->event_name)" :error="$errors->first('event_name')" optional />
                <x-ui.select name="module_offering_id" label="Oferta de módulo" :error="$errors->first('module_offering_id')">
                    <option value="">Selecione se aplicável</option>
                    @foreach($offerings as $offering)
                        <option value="{{ $offering->id }}" @selected((int) old('module_offering_id', $expense->module_offering_id) === $offering->id)>{{ $offering->name }} · {{ $offering->code }}</option>
                    @endforeach
                </x-ui.select>
            </div>
            <x-ui.textarea name="notes" label="Observações" maxlength="1000" :error="$errors->first('notes')">{{ old('notes', $expense->notes) }}</x-ui.textarea>
        </details>

        <x-ui.form-header :title="$purchase ? 'Notinha da compra' : 'Documento da despesa'" icon="text" />
        @include('treasury.partials.upload')
        <p class="field__message">Os arquivos enviados juntos formam um documento. Para outra notinha, use <strong>Anexar notinha</strong> após salvar.</p>

        <details class="treasury-details" @if(old('record_payment') || $errors->hasAny(['paid_on', 'account_id', 'method', 'payment_files'])) open @endif>
            <summary>Pagamento já realizado</summary>
            <label class="treasury-checkbox"><input type="checkbox" name="record_payment" id="record_payment" value="1" @checked(old('record_payment'))> Registrar a baixa ao confirmar a despesa</label>
            @include('treasury.partials.payment-fields')
        </details>
        <p role="status" data-treasury-sending hidden>Salvando os dados e os arquivos selecionados…</p>
        <div class="structure-record-actions">
            <x-ui.button type="submit" name="intent" value="confirm" icon="check">Confirmar {{ $purchase ? 'compra' : 'despesa' }}</x-ui.button>
            <x-ui.button type="submit" name="intent" value="draft" variant="secondary" formnovalidate>Salvar rascunho</x-ui.button>
            <x-ui.button :href="$editing ? route('treasury.expenses.show', ['expense' => $expense->id] + $criteria) : route('treasury.expenses.index', $criteria)" variant="ghost">Cancelar</x-ui.button>
        </div>
    </form>
@endsection
