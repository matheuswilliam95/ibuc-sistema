<div class="treasury-grid">
    <x-ui.input name="paid_on" type="date" label="Data do pagamento" :value="old('paid_on', $today)" :max="$today" :error="$errors->first('paid_on')" />
    <x-ui.select name="account_id" label="Conta de saída" :error="$errors->first('account_id')">
        <option value="">Selecione</option>
        @foreach($accounts as $account)
            <option value="{{ $account->id }}" @selected((int) old('account_id') === $account->id)>{{ $account->name }}</option>
        @endforeach
    </x-ui.select>
    <x-ui.select name="method" label="Meio de pagamento" :error="$errors->first('method')">
        <option value="">Selecione</option>
        @foreach(\App\Models\TreasuryPayment::METHODS as $method => $label)
            <option value="{{ $method }}" @selected(old('method') === $method)>{{ $label }}</option>
        @endforeach
    </x-ui.select>
</div>
@if($accounts->isEmpty())
    <p class="field__message">Cadastre a conta usada para pagar em <a href="{{ route('treasury.settings.create', 'account') }}">Contas de saída</a>.</p>
@endif
@include('treasury.partials.upload', ['paymentUpload' => true])
