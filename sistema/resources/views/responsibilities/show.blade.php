@extends('layouts.structure')
@section('structure-description', $unit->name.' · '.$region->name)

@section('structure-actions')
    @if($teamBack ?? null)
        <x-ui.button :href="$teamBack" variant="secondary" icon="arrow-left">Voltar à equipe</x-ui.button>
    @endif
    <x-ui.button :href="route('responsibilities.index', $boardRoute)" variant="secondary" icon="arrow-left">Voltar ao quadro</x-ui.button>
@endsection

@section('structure-content')
    @php($state = $designation->state())
    <article class="panel structure-record">
        <x-ui.form-header :title="$designation->area->label()" icon="users" />
        <div class="structure-record-actions">
            <x-ui.badge :tone="$state === 'active' ? 'success' : 'neutral'">{{ \App\Models\UnitResponsibility::STATES[$state] }}</x-ui.badge>
            <x-ui.badge tone="neutral">{{ $designation->member_count === 2 ? 'Casal' : 'Individual' }}</x-ui.badge>
        </div>
        <dl class="structure-details">
            @if($designation->area->branch() !== $designation->area)
                <div><dt>Responde a</dt><dd>{{ $designation->area->branch()->label() }}</dd></div>
            @endif
            @if($designation->level)
                <div><dt>Nível e edição</dt><dd>{{ $designation->level->displayName() }} · {{ $designation->level->edition->name }} v{{ $designation->level->edition->version }}</dd></div>
            @endif
            <div><dt>Início</dt><dd>{{ $designation->starts_at->setTimezone($region->timezone)->format('d/m/Y \à\s H:i') }}</dd></div>
            <div><dt>Fim previsto</dt><dd>{{ $designation->ends_at?->setTimezone($region->timezone)->format('d/m/Y \à\s H:i') ?? 'Por tempo indeterminado' }}</dd></div>
            @if($designation->area->usesClassrooms())
                <div><dt>Turmas atribuídas</dt><dd>{{ $designation->classrooms->pluck('name')->implode(', ') ?: 'A definir' }}</dd></div>
            @endif
        </dl>
    </article>
    <section class="panel structure-record" aria-label="Integrantes">
        <x-ui.form-header title="Integrantes" icon="users" />
        @foreach($designation->members as $member)
            <div class="access-person">
                <div>
                    <strong>{{ $member->displayName() }}</strong>
                    @if($state === 'pending')
                        <p>{{ $member->invitation?->statusLabel() ?? ($member->ready() ? ($member->user->hasVerifiedEmail() ? 'Conta verificada' : 'Conta do piloto') : 'Aguardando confirmação de e-mail') }}</p>
                    @elseif($state === 'interrupted' && !$member->ready())
                        <p>Conta indisponível</p>
                    @endif
                </div>
                @if($canManage && $state === 'pending' && !$member->user_id && $member->invitation)
                    @unless(str_ends_with($member->invitation->link->recipient, '@example.invalid'))
                        <p>Convite {{ $member->invitation->link->id }} para entrega pela custódia.</p>
                    @endunless
                    <form method="POST" action="{{ route('responsibilities.resend', $recordRoute + ['position' => $member->position]) }}">
                        @csrf
                        <input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                        <x-ui.button type="submit" variant="secondary" size="sm" icon="mail"
                            :aria-label="'Reenviar convite de '.$member->displayName()">Reenviar convite</x-ui.button>
                    </form>
                @endif
            </div>
        @endforeach
    </section>

    @if($canManage && $state === 'pending')
        <form method="POST" action="{{ route('responsibilities.approve', $recordRoute) }}" class="panel structure-record">
            @csrf
            <x-ui.form-header title="Conferir e aprovar" icon="check" />
            @if(!$designation->members->every(fn ($member) => $member->ready()))
                <p>A aprovação fica disponível quando todos os integrantes tiverem conta e e-mail verificado.</p>
            @else
                <x-ui.input name="reference" label="Referência da nomeação" :value="old('reference')" :error="$errors->first('reference')" maxlength="250" required />
                @if(!$designation->area->usesClassrooms() && $designation->area->operationalRole() !== null)
                    <x-ui.switch name="unit_operations" value="1" label="Aprovar também as permissões operacionais da função"
                        :hint="'A seleção concede o papel de '.$designation->area->label().' a cada conta neste núcleo.'" :checked="(bool) old('unit_operations')" />
                @endif
                <div><x-ui.button type="submit" icon="check">Aprovar designação</x-ui.button></div>
            @endif
        </form>
    @endif
    <div class="structure-record-actions">
        <x-ui.button :href="route('responsibilities.history', $recordRoute)" variant="secondary" icon="list">Ver histórico</x-ui.button>
        @if($canManage && $designation->area->usesClassrooms() && !in_array($state, ['ended', 'interrupted'], true))
            <x-ui.button :href="route('responsibilities.classrooms.edit', $recordRoute)" variant="secondary" icon="book">Alterar turmas</x-ui.button>
        @endif
        @if($canManage && $state === 'ended')
            <x-ui.button :href="route('responsibilities.create', $boardRoute + ['previous' => $designation->id])" icon="plus">Registrar nova composição</x-ui.button>
        @elseif($canManage)
            <x-ui.button :href="route('responsibilities.end.confirm', $recordRoute)" variant="danger" icon="close">Encerrar designação</x-ui.button>
        @endif
    </div>
@endsection
