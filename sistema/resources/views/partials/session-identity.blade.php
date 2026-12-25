<div class="session-identity" role="group" aria-label="Conta e contexto atual">
    <strong>{{ auth()->user()->name }}</strong>
    <span>{{ $contextLabel ?? app(\App\Access\AccessControl::class)->currentLabel(auth()->user()) ?? 'Nenhum contexto selecionado' }}</span>
</div>
