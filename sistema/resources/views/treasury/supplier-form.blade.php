@extends('treasury.layout')
@section('treasury-content')
    <form method="POST" action="{{ route($supplier->exists ? 'treasury.suppliers.update' : 'treasury.suppliers.store', ($supplier->exists ? ['supplier' => $supplier->id] : []) + $filters) }}" class="panel structure-record treasury-form">
        @csrf
        @if($supplier->exists) @method('PUT') @endif
        <div class="treasury-grid">
            <x-ui.input name="name" label="Nome do fornecedor" maxlength="160" :value="old('name', $supplier->name)" :error="$errors->first('name')" required />
            <x-ui.input name="cnpj" label="CNPJ" maxlength="24" :value="old('cnpj', $supplier->cnpj)" :error="$errors->first('cnpj')" optional />
            <x-ui.input name="contact" label="Contato comercial" maxlength="120" :value="old('contact', $supplier->contact)" :error="$errors->first('contact')" optional />
            <x-ui.input name="phone" type="tel" label="Telefone" maxlength="24" :value="old('phone', $supplier->phone)" :error="$errors->first('phone')" optional />
            <x-ui.input name="email" type="email" label="E-mail" maxlength="160" :value="old('email', $supplier->email)" :error="$errors->first('email')" optional />
        </div>
        <div class="structure-record-actions">
            <x-ui.button type="submit" icon="check">Salvar fornecedor</x-ui.button>
            <x-ui.button :href="route('treasury.suppliers.index', $filters)" variant="ghost">Cancelar</x-ui.button>
        </div>
    </form>
@endsection
