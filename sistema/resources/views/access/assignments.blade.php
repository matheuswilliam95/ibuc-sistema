@extends('layouts.structure')
@section('structure-description', 'Consulte as atribuições que este contexto pode administrar.')

@section('structure-actions')
    @if($canRegisterApprover)
        <x-ui.button :href="route('access.leadership.create', ['kind' => 'segunda-conta', 'region' => $region?->id])" icon="users">Cadastrar segunda conta aprovadora</x-ui.button>
    @endif
    @if($canManageLeadership && $region)
        <x-ui.button :href="route('access.leadership.create', ['kind' => 'direcao-regional', 'region' => $region->id])" :variant="$canRegisterApprover ? 'secondary' : 'primary'" icon="plus">Nomear Direção regional</x-ui.button>
    @endif
@endsection

@section('structure-content')
<div class="structure-records">
    @forelse($assignments as $assignment)
    <article class="panel structure-record"><h2>{{ $assignment->user->name }}</h2><p>{{ \App\Access\RoleCatalog::LABELS[$assignment->role] }} · {{ implode(' · ', array_filter([$assignment->region?->name, $assignment->localUnit?->name, $assignment->classroom?->name])) ?: 'Estrutura global' }}</p>
        <p>Estado: {{ match(true) { $assignment->status === 'revoked' => 'Revogada', $assignment->status === 'pending' => 'Pendente de aprovação', $assignment->ends_at && $assignment->ends_at <= now() => 'Vencida', $assignment->starts_at > now() => 'Programada', default => 'Vigente' } }}. Início: {{ $assignment->starts_at->setTimezone('America/Sao_Paulo')->format('d/m/Y H:i') }}. Fim: {{ $assignment->ends_at?->setTimezone('America/Sao_Paulo')->format('d/m/Y H:i') ?? 'Sem término definido' }}.</p>
        @if($canManageLeadership && ($assignment->initial_approver || $assignment->role === 'regional_director'))
            <div class="structure-record-actions">
                <x-ui.button :href="route('access.leadership.review', ['assignment' => $assignment->id, 'region' => $assignment->region_id ?? $region?->id])"
                    variant="secondary" size="sm" icon="arrow-right">Conferir nomeação</x-ui.button>
            </div>
        @endif
        @if($assignment->status !== 'revoked')
        <details><summary>Revogar acesso</summary><p>As próximas operações que dependem desta atribuição serão recusadas. O histórico será preservado.</p><form method="POST" action="{{ route('access.revoke', ['assignment' => $assignment->id, 'region' => $region?->id]) }}">@csrf<x-ui.button type="submit" variant="danger" icon="lock">Confirmar revogação de {{ explode(' ', $assignment->user->name)[0] }}</x-ui.button></form></details>
        @endif
    </article>
    @empty<div class="panel structure-empty"><p>Nenhuma atribuição administrável neste contexto.</p></div>@endforelse
</div>
@endsection
