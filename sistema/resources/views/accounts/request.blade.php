@extends('layouts.account', ['title' => 'Meu pedido', 'icon' => 'user'])

@section('account-content')
    @php($cases = $registration->representationRequests)
    <div><x-ui.badge :tone="$hasFamilyContext ? 'success' : 'warning'" dot>{{ match (true) {
        $hasFamilyContext => 'Acesso familiar disponível',
        $cases->isEmpty(), $cases->contains('status', 'pending') => 'Aguardando conferência',
        default => 'Acesso familiar indisponível',
    } }}</x-ui.badge></div>
    <dl class="structure-details">
        <div><dt>Núcleo</dt><dd>{{ $unit->name }} · {{ $unit->region->name }}</dd></div>
        <div><dt>Enviado em</dt><dd>{{ $registration->created_at->setTimezone($unit->region->timezone)->format('d/m/Y H:i') }}</dd></div>
    </dl>
    @if($cases->isNotEmpty())
        <ul class="account-messages" aria-label="Solicitações de vínculo">
            @foreach($cases as $case)
                <li class="account-message">
                    <h2>Atendimento {{ $case->dependent_code }}</h2>
                    <p>{{ $case->statusLabel() }}</p>
                </li>
            @endforeach
        </ul>
    @else
        <p>Informe o código de atendimento de um dependente para a secretaria conferir o vínculo.</p>
    @endif
@endsection

@section('account-actions')
    <x-ui.button :href="route('representation.request.create')" icon="plus">Solicitar vínculo</x-ui.button>
    @if($hasFamilyContext)
        <x-ui.button :href="route('access.contexts')" variant="secondary" icon="users">Escolher dependente</x-ui.button>
    @endif
@endsection
