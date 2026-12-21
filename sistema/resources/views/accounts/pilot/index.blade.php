@extends('layouts.structure', ['showRegionalSelection' => false])
@section('structure-description', 'Gerencie os acessos cadastrados pela direção para a etapa de implementação.')

@section('structure-actions')
    <x-ui.button :href="route('accounts.pilot.create', $filters)" icon="plus">Cadastrar conta</x-ui.button>
    <x-ui.button :href="route('access.assignments', $filters)" variant="secondary" icon="arrow-left">Atribuições</x-ui.button>
@endsection

@section('structure-content')
    <section class="structure-records" aria-label="Contas cadastradas">
        @forelse($accounts as $account)
            <article class="panel structure-record">
                <div class="structure-record-heading">
                    <span class="structure-record-icon"><x-ui.icon name="user" :size="24" /></span>
                    <h2>{{ $account->name }}</h2>
                    <x-ui.badge :tone="$account->hasVerifiedEmail() ? 'success' : 'warning'">
                        {{ $account->hasVerifiedEmail() ? 'E-mail confirmado' : 'E-mail provisório' }}
                    </x-ui.badge>
                </div>
                <dl class="structure-details structure-record-details">
                    <div><dt>E-mail de entrada</dt><dd>{{ $account->email }}</dd></div>
                    @if($source->scope === 'global' || ($source->region_id === $account->pilot_region_id && ($source->local_unit_id === null || $source->local_unit_id === $account->pilot_local_unit_id)))
                        <div><dt>Cadastro de origem</dt><dd>{{ collect([$account->pilotRegion?->name, $account->pilotUnit?->name])->filter()->implode(' · ') ?: 'Estrutura global' }}</dd></div>
                    @endif
                </dl>
                <h3>Contextos cadastrados diretamente</h3>
                @forelse($account->accessAssignments as $assignment)
                    <div class="account-message">
                        <p><strong>{{ \App\Access\RoleCatalog::LABELS[$assignment->role] }}</strong> · {{ collect([$assignment->region?->name, $assignment->localUnit?->name, $assignment->classroom?->name])->filter()->implode(' · ') ?: 'Estrutura global' }}</p>
                        @if($assignment->status !== 'revoked')
                            <x-ui.badge tone="success">Vigente</x-ui.badge>
                            <details>
                                <summary>Revogar contexto</summary>
                                <p>O acesso a esta função será encerrado.</p>
                                <form method="POST" action="{{ route('accounts.pilot.contexts.revoke', ['account' => $account->id, 'assignment' => $assignment->id] + $filters) }}">
                                    @csrf
                                    <x-ui.button type="submit" variant="danger" size="sm" icon="lock">Confirmar revogação</x-ui.button>
                                </form>
                            </details>
                        @else
                            <x-ui.badge tone="neutral">Revogado</x-ui.badge>
                        @endif
                    </div>
                @empty
                    <p>Nenhum contexto cadastrado diretamente.</p>
                @endforelse
                @if($account->is_active)
                    <div class="structure-record-actions">
                        <x-ui.button :href="route('accounts.pilot.contexts.create', ['account' => $account->id] + $filters)" variant="secondary" icon="plus">Adicionar contexto</x-ui.button>
                    </div>
                @endif
            </article>
        @empty
            <div class="panel structure-empty"><h2>Nenhuma conta cadastrada</h2><p>Use Cadastrar conta para criar o primeiro acesso do piloto.</p></div>
        @endforelse
    </section>
    @include('enrollment.partials.pagination', ['pages' => $accounts])
@endsection
