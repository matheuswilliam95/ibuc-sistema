@extends('layouts.structure')
@section('structure-description', 'Pedidos de vínculo recebidos pelo '.$unit->name.'.')
@section('structure-content')
    <div class="structure-records">
        @forelse($cases as $case)
            <article class="panel structure-record">
                <div class="representation-record-heading">
                    <h2>{{ $case->registrationRequest->user->name }}</h2>
                    <x-ui.badge :tone="$case->status === 'pending' ? 'warning' : 'neutral'" dot>{{ $case->statusLabel() }}</x-ui.badge>
                </div>
                <p>Atendimento {{ $case->dependent_code }} · {{ $case->created_at->setTimezone($region->timezone)->format('d/m/Y') }}</p>
                <div><x-ui.button :href="route('representation.review.show', ['case' => $case->id, 'region' => $region->id])"
                    variant="secondary" icon="arrow-right">Abrir pedido</x-ui.button></div>
            </article>
        @empty
            <div class="panel structure-empty"><p>Nenhum pedido de vínculo neste núcleo.</p></div>
        @endforelse
    </div>
    @if($cases->hasPages())
        <nav class="account-actions" aria-label="Páginas de pedidos">
            @if($cases->previousPageUrl())
                <x-ui.button :href="$cases->previousPageUrl()" variant="secondary" icon="arrow-left">Anterior</x-ui.button>
            @endif
            @if($cases->nextPageUrl())
                <x-ui.button :href="$cases->nextPageUrl()" variant="secondary" icon="arrow-right">Próxima</x-ui.button>
            @endif
        </nav>
    @endif
@endsection
