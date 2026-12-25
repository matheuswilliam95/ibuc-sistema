@php
    $account = auth()->user();
    $activeContextLabel = $contextLabel ?? app(\App\Access\AccessControl::class)->currentLabel($account) ?? 'Nenhum contexto selecionado';
@endphp
<div class="session-identity" role="group" aria-label="Contexto atual e conta">
    <span>{{ $activeContextLabel }}</span> - <strong>{{ $account->name }}</strong>
</div>
