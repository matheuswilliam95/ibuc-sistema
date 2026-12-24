@extends('layouts.structure', ['showRegionalSelection' => false])
@section('structure-description', 'Gerencie os acessos cadastrados pela direção para a etapa de implementação.')

@section('structure-actions')
    <x-ui.button :href="route('accounts.pilot.create', $filters)" icon="plus">Cadastrar conta</x-ui.button>
    <x-ui.button :href="route('access.assignments', $filters)" variant="secondary" icon="arrow-left">Atribuições</x-ui.button>
@endsection

@section('structure-content')
    @php
        $contextLocation = fn ($assignment) => collect([
            $assignment->region?->name, $assignment->localUnit?->name, $assignment->classroom?->name,
        ])->filter()->implode(' · ') ?: 'Estrutura global';
    @endphp
    @if($accounts->count())
        <div class="panel pilot-accounts-panel">
            <table class="pilot-accounts-table" role="table">
                <caption class="sr-only">Contas cadastradas no piloto</caption>
                <thead role="rowgroup">
                    <tr role="row">
                        <th role="columnheader" scope="col">Conta</th>
                        <th role="columnheader" scope="col">E-mail de entrada</th>
                        <th role="columnheader" scope="col">Contextos</th>
                        <th role="columnheader" scope="col">Ações</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    @foreach($accounts as $account)
                        @php
                            $revocableAssignments = $account->accessAssignments->where('status', '!=', 'revoked');
                            $showOrigin = $source->scope === 'global'
                                || ($source->region_id === $account->pilot_region_id
                                    && ($source->local_unit_id === null || $source->local_unit_id === $account->pilot_local_unit_id));
                        @endphp
                        <tr role="row">
                            <th role="rowheader" scope="row">
                                {{ $account->name }}
                                @if($showOrigin)
                                    <span class="pilot-account-meta">{{ collect([$account->pilotRegion?->name, $account->pilotUnit?->name])->filter()->implode(' · ') ?: 'Estrutura global' }}</span>
                                @endif
                            </th>
                            <td role="cell">
                                <div class="pilot-account-line">
                                    <span>{{ $account->email }}</span>
                                    <x-ui.badge :tone="$account->hasVerifiedEmail() ? 'success' : 'warning'">
                                        {{ $account->hasVerifiedEmail() ? 'E-mail confirmado' : 'E-mail provisório' }}
                                    </x-ui.badge>
                                </div>
                            </td>
                            <td role="cell">
                                @if($account->accessAssignments->isNotEmpty())
                                    <ul class="pilot-account-contexts" role="list">
                                        @foreach($account->accessAssignments as $assignment)
                                            <li>
                                                <div class="pilot-account-line">
                                                    <strong>{{ \App\Access\RoleCatalog::LABELS[$assignment->role] }}</strong>
                                                    <x-ui.badge :tone="$assignment->status === 'revoked' ? 'neutral' : 'success'">
                                                        {{ $assignment->status === 'revoked' ? 'Revogado' : 'Vigente' }}
                                                    </x-ui.badge>
                                                </div>
                                                <span class="pilot-account-meta">{{ $contextLocation($assignment) }}</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                @else
                                    <span class="pilot-account-meta">Sem contexto direto</span>
                                @endif
                            </td>
                            <td role="cell">
                                @if($account->is_active || $revocableAssignments->isNotEmpty())
                                    <details class="pilot-account-actions">
                                        <summary class="button button--secondary button--sm">
                                            Gerenciar<span class="sr-only"> conta de {{ $account->name }}</span>
                                            <x-ui.icon name="chevron-down" :size="16" />
                                        </summary>
                                        <div class="pilot-account-action-list">
                                            @if($account->is_active)
                                                <x-ui.button :href="route('accounts.pilot.contexts.create', ['account' => $account->id] + $filters)" variant="secondary" size="sm" icon="plus">Adicionar contexto</x-ui.button>
                                            @endif
                                            @foreach($revocableAssignments as $assignment)
                                                <form method="POST" action="{{ route('accounts.pilot.contexts.revoke', ['account' => $account->id, 'assignment' => $assignment->id] + $filters) }}">
                                                    @csrf
                                                    <p>Revogar {{ \App\Access\RoleCatalog::LABELS[$assignment->role] }}</p>
                                                    <span class="pilot-account-meta">{{ $contextLocation($assignment) }}</span>
                                                    <x-ui.button type="submit" variant="danger" size="sm" icon="lock">Confirmar revogação</x-ui.button>
                                                </form>
                                            @endforeach
                                        </div>
                                    </details>
                                @else
                                    <span class="pilot-account-meta">Sem ações</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="panel structure-empty"><h2>Nenhuma conta cadastrada</h2><p>Use Cadastrar conta para criar o primeiro acesso do piloto.</p></div>
    @endif
    @include('enrollment.partials.pagination', ['pages' => $accounts])
@endsection
