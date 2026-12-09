@extends('layouts.structure')
@section('structure-description', 'Acompanhe o aceite, a confirmação de e-mail e a decisão sobre cada atribuição.')
@section('structure-actions')
    <x-ui.button :href="route('accounts.staff.create', $filters)" icon="plus">Convidar colaborador</x-ui.button>
@endsection

@section('structure-content')
    <div class="structure-records">
        @forelse($invitations as $record)
            <article class="panel structure-record">
                <h2>{{ $record->name }}</h2>
                <p>{{ $record->link->recipient }}</p>
                <div><x-ui.badge :tone="$record->statusLabel() === 'Vigente' ? 'success' : 'neutral'" dot>{{ $record->statusLabel() }}</x-ui.badge></div>
                @include('staff.placement')
                @if($record->replaces_assignment_id)<p>Substituição temporária</p>@endif
                @if($record->assignment)
                    <div><x-ui.button :href="route('accounts.staff.review', ['invitation' => $record->id, 'page' => $invitations->currentPage()] + $filters)"
                        variant="secondary" icon="arrow-right">{{ $record->assignment->status === 'pending' ? 'Conferir atribuição' : 'Consultar atribuição' }}</x-ui.button></div>
                @elseif(!$record->link->revoked_at && $record->link->expires_at > now())
                    <details>
                        <summary>Cancelar convite</summary>
                        <form method="POST" action="{{ route('accounts.staff.cancel', ['invitation' => $record->id, 'page' => $invitations->currentPage()] + $filters) }}">
                            @csrf<x-ui.button type="submit" variant="danger" icon="lock">Confirmar cancelamento</x-ui.button>
                        </form>
                    </details>
                @endif
            </article>
        @empty
            <div class="panel structure-empty"><p>Nenhum convite de colaborador neste contexto.</p></div>
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $invitations])
@endsection
