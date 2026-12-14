@extends('layouts.structure', ['showRegionalSelection' => false, 'focusRegionalSelection' => true])
@section('structure-description', $unit->name.' · '.$region->name)

@section('structure-actions')
    @if($permissions['manage'])
        <x-ui.button :href="route('waitlist.index', $unitRoute)" variant="secondary" icon="arrow-left">Voltar à divulgação</x-ui.button>
    @else
        <x-ui.button :href="route('structure.units.show', $unitRoute)" variant="secondary" icon="arrow-left">Voltar ao núcleo</x-ui.button>
    @endif
@endsection

@section('structure-content')
    <section class="panel structure-record" aria-labelledby="waitlist-queue-summary">
        <div class="structure-record-heading waitlist-queue-heading">
            <span class="structure-record-icon"><x-ui.icon name="list" :size="24" /></span>
            <h2 id="waitlist-queue-summary">Resumo da fila</h2>
            <x-ui.badge :tone="$list->is_open ? 'success' : 'neutral'">{{ $list->is_open ? 'Inscrições abertas' : 'Inscrições fechadas' }}</x-ui.badge>
        </div>
        <dl class="structure-details waitlist-queue-metrics">
            <div><dt>Total na fila</dt><dd>{{ $total }}</dd></div>
            <div><dt>Aguardando contato</dt><dd>{{ $total - $contacted }}</dd></div>
            <div><dt>Contato registrado</dt><dd>{{ $contacted }}</dd></div>
        </dl>
    </section>

    @if($permissions['read'])
        <section class="structure-section" aria-labelledby="waitlist-queue-entries">
            <h2 id="waitlist-queue-entries">Solicitações por ordem de chegada</h2>
            <form class="waitlist-queue-filter" method="GET" action="{{ route('waitlist.queue', ['unit' => $unit->id]) }}">
                <input type="hidden" name="region" value="{{ $region->id }}">
                <x-ui.select name="situacao" label="Situação do contato" icon="sliders">
                    <option value="">Todas as solicitações</option>
                    <option value="aguardando" @selected($filter === 'aguardando')>Aguardando contato</option>
                    <option value="contato" @selected($filter === 'contato')>Contato registrado</option>
                </x-ui.select>
                <x-ui.button type="submit" variant="secondary" icon="search">Filtrar</x-ui.button>
            </form>

            <div class="structure-records waitlist-queue-records">
                @forelse($entries ?? [] as $entry)
                    @php($requestDetails = $entry->details)
                    <article class="panel structure-record waitlist-queue-record">
                        <header class="structure-record-heading waitlist-queue-heading">
                            <div>
                                <h3>{{ $requestDetails['child_name'] }}</h3>
                                <p class="structure-record-code">Posição {{ $entry->queue_position }} · Recebida em {{ $entry->created_at->setTimezone($region->timezone)->format('d/m/Y H:i') }}</p>
                            </div>
                            <x-ui.badge class="structure-record-status" :tone="$entry->contacted_at ? 'success' : 'warning'">
                                {{ $entry->contacted_at ? 'Contato registrado' : 'Aguardando contato' }}
                            </x-ui.badge>
                        </header>
                        <dl class="structure-details structure-record-details">
                            <div><dt>Nascimento</dt><dd>{{ \Illuminate\Support\Carbon::parse($requestDetails['birth_date'])->format('d/m/Y') }}</dd></div>
                            <div><dt>Responsável informado</dt><dd>{{ $requestDetails['guardian_name'] }} · {{ \App\Models\UnitWaitlistEntry::RELATIONSHIPS[$requestDetails['guardian_relationship']] }}</dd></div>
                            <div><dt>Telefone</dt><dd>{{ $requestDetails['guardian_phone'] }}</dd></div>
                            @if($requestDetails['guardian_email'] ?? null)
                                <div><dt>E-mail</dt><dd>{{ $requestDetails['guardian_email'] }}</dd></div>
                            @endif
                            @if($entry->contacted_at)
                                <div><dt>Contato em</dt><dd>{{ $entry->contacted_at->setTimezone($region->timezone)->format('d/m/Y H:i') }}</dd></div>
                            @endif
                        </dl>
                        <div class="structure-record-actions">
                            <x-ui.button :href="route('waitlist.entries.show', ['entry' => $entry->id] + $listRoute)" variant="secondary" icon="arrow-right">Ver dados da solicitação</x-ui.button>
                            <form method="POST" action="{{ route('waitlist.entries.contact', ['entry' => $entry->id] + $listRoute) }}">
                                @csrf
                                @method('PATCH')
                                <x-ui.button type="submit" name="contacted" :value="$entry->contacted_at ? '0' : '1'" variant="secondary"
                                    :icon="$entry->contacted_at ? 'clock' : 'phone'">{{ $entry->contacted_at ? 'Marcar como pendente' : 'Registrar contato' }}</x-ui.button>
                            </form>
                        </div>
                        <details>
                            <summary>Retirar solicitação</summary>
                            <p>Confirme após atender ao pedido de retirada ou resolver a solicitação. Os dados cadastrais serão excluídos da fila.</p>
                            <form method="POST" action="{{ route('waitlist.entries.remove', ['entry' => $entry->id] + $listRoute) }}">
                                @csrf
                                @method('DELETE')
                                <x-ui.button type="submit" variant="danger">Confirmar retirada</x-ui.button>
                            </form>
                        </details>
                    </article>
                @empty
                    <div class="panel structure-record"><p>{{ $filter ? 'Nenhuma solicitação para exibir com este filtro.' : 'Nenhuma solicitação em espera nesta página.' }}</p></div>
                @endforelse
            </div>
            @if($entries)
                @include('enrollment.partials.pagination', ['pages' => $entries])
            @endif
        </section>
    @else
        <x-ui.alert tone="info" title="Atendimento pela secretaria">
            A secretaria do núcleo pode consultar as solicitações e registrar os contatos com as famílias.
            <a href="{{ route('access.contexts') }}" class="text-link">Trocar contexto</a>
        </x-ui.alert>
    @endif
@endsection
