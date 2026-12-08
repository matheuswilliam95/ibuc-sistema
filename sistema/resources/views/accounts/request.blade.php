@extends('layouts.account', ['title' => 'Meu pedido', 'icon' => 'user'])

@section('account-content')
    <div><x-ui.badge tone="warning" dot>Aguardando conferência</x-ui.badge></div>
    <p>Seu e-mail foi confirmado. A equipe do núcleo fará a conferência do pedido.</p>
    <dl class="structure-details">
        <div><dt>Núcleo</dt><dd>{{ $unit->name }} · {{ $unit->region->name }}</dd></div>
        <div><dt>Enviado em</dt><dd>{{ $registration->created_at->setTimezone($unit->region->timezone)->format('d/m/Y H:i') }}</dd></div>
    </dl>
@endsection
