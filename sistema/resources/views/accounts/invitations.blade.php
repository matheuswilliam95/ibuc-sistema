@extends('layouts.structure')
@section('structure-description', 'Acompanhe os convites dos núcleos autorizados.')
@section('structure-actions')
    <x-ui.button :href="route('accounts.invitations.create', ['region' => $region->id])" icon="plus">Novo convite</x-ui.button>
@endsection
@section('structure-content')
    <div class="structure-records">
        @forelse($invitations as $invite)
            <article class="panel structure-record">
                <h2>{{ $invite->recipient }}</h2>
                <p>{{ $invite->localUnit->name }} · {{ $invite->localUnit->code }}</p>
                @if($invite->consumed_at)
                    <div><x-ui.badge tone="success" dot>Utilizado</x-ui.badge></div>
                @elseif($invite->revoked_at)
                    <div><x-ui.badge tone="neutral" dot>Substituído</x-ui.badge></div>
                @elseif($invite->expires_at <= now())
                    <div><x-ui.badge tone="neutral" dot>Vencido</x-ui.badge></div>
                @else
                    <div><x-ui.badge tone="warning" dot>Aguardando uso</x-ui.badge></div>
                @endif
                <p>Validade até {{ $invite->expires_at->setTimezone($region->timezone)->format('d/m/Y H:i') }}</p>
            </article>
        @empty
            <div class="panel structure-empty"><p>Nenhum convite emitido neste contexto.</p></div>
        @endforelse
    </div>
    @if($invitations->hasPages())
        <nav class="account-actions" aria-label="Páginas de convites">
            @if($invitations->previousPageUrl())
                <x-ui.button :href="$invitations->previousPageUrl()" variant="secondary" icon="arrow-left">Anterior</x-ui.button>
            @endif
            @if($invitations->nextPageUrl())
                <x-ui.button :href="$invitations->nextPageUrl()" variant="secondary" icon="arrow-right">Próxima</x-ui.button>
            @endif
        </nav>
    @endif
@endsection
