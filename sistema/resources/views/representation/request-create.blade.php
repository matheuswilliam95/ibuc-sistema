@extends('layouts.account', ['title' => 'Solicitar vínculo', 'icon' => 'users'])

@section('account-content')
    <p>Seu pedido será enviado ao {{ $unit->name }}.</p>
    <form method="POST" action="{{ route('representation.request.store') }}" class="account-form">
        @csrf
        <x-ui.input name="dependent_code" label="Código de atendimento" icon="hash" maxlength="32"
            autocapitalize="characters" autocomplete="off" :value="old('dependent_code')" :error="$errors->first('dependent_code')"
            :hint="\App\Support\EvaluationEnvironment::examplesEnabled() ? 'Na demonstração, use LIA ou MATEUS no Núcleo Jardim.' : 'Informe o código recebido do núcleo.'" required />
        <x-ui.button type="submit" icon="arrow-right">Enviar para conferência</x-ui.button>
    </form>
@endsection

@section('account-actions')
    <x-ui.button :href="route('accounts.request')" variant="ghost" icon="arrow-left">Voltar ao meu pedido</x-ui.button>
@endsection
