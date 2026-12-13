@extends('layouts.structure', ['showRegionalSelection' => false, 'focusRegionalSelection' => true])
@section('structure-description', $unit->name.' · '.$region->name)

@section('structure-actions')
    <x-ui.button :href="route('structure.units.show', $unitRoute)" variant="secondary" icon="arrow-left">Voltar ao núcleo</x-ui.button>
@endsection

@section('structure-content')
    <section class="panel structure-record" aria-labelledby="waitlist-link-heading">
        <div class="structure-record-heading">
            <span class="structure-record-icon"><x-ui.icon name="link" :size="24" /></span>
            <h2 id="waitlist-link-heading">Link de divulgação</h2>
            <x-ui.badge :tone="$list->is_open ? 'success' : 'neutral'">{{ $list->is_open ? 'Inscrições abertas' : 'Inscrições fechadas' }}</x-ui.badge>
        </div>
        @if($permissions['manage'])
            @if($list->exists)
                @php($publicUrl = route('waitlist.public.show', ['token' => $list->public_token]))
                <x-ui.input name="public_link" id="waitlist-public-link" :label="$list->is_open ? 'Link público' : 'Link reservado'"
                    type="url" :value="$publicUrl" readonly />
            @endif
            <div class="structure-record-actions">
                @if($list->is_open)
                    <x-ui.button type="button" icon="link" data-copy-field="waitlist-public-link" hidden>Copiar link</x-ui.button>
                    <x-ui.button :href="$publicUrl" variant="secondary" icon="arrow-up-right">Abrir formulário</x-ui.button>
                @endif
                <x-ui.button :href="route('waitlist.settings.edit', $unitRoute)" :variant="$list->is_open ? 'secondary' : 'primary'" icon="sliders">Configurar divulgação</x-ui.button>
                @unless($list->is_open)
                    <x-ui.button :href="route('waitlist.preview', $unitRoute)" variant="secondary" icon="arrow-right">Ver prévia do formulário</x-ui.button>
                @endunless
                @if($list->is_open)
                    <form method="POST" action="{{ route('waitlist.pause', $unitRoute) }}">
                        @csrf
                        <x-ui.button type="submit" variant="secondary">Pausar inscrições</x-ui.button>
                    </form>
                @endif
            </div>
        @endif
    </section>

    @if($permissions['read'])
        <section class="structure-section" aria-labelledby="waitlist-entries-heading">
            <h2 id="waitlist-entries-heading">Solicitações por ordem de chegada</h2>
            <div class="structure-records">
                @forelse($entries ?? [] as $entry)
                    @php($requestDetails = $entry->details)
                    <article class="panel structure-record">
                        <h2>{{ $requestDetails['child_name'] }}</h2>
                        <dl class="structure-details structure-record-details">
                            <div><dt>Nascimento</dt><dd>{{ \Illuminate\Support\Carbon::parse($requestDetails['birth_date'])->format('d/m/Y') }}</dd></div>
                            <div><dt>Enviado em</dt><dd>{{ $entry->created_at->setTimezone($region->timezone)->format('d/m/Y H:i') }}</dd></div>
                            <div><dt>Responsável informado</dt><dd>{{ $requestDetails['guardian_name'] }} · {{ \App\Models\UnitWaitlistEntry::RELATIONSHIPS[$requestDetails['guardian_relationship']] }}</dd></div>
                            <div><dt>Telefone</dt><dd>{{ $requestDetails['guardian_phone'] }}</dd></div>
                            @if($requestDetails['guardian_email'])
                                <div><dt>E-mail</dt><dd>{{ $requestDetails['guardian_email'] }}</dd></div>
                            @endif
                        </dl>
                        <div class="structure-record-actions">
                            <x-ui.button :href="route('waitlist.entries.show', ['entry' => $entry->id] + $listRoute)" variant="secondary" icon="arrow-right">Ver dados da solicitação</x-ui.button>
                        </div>
                        <details>
                            <summary>Retirar solicitação</summary>
                            <p>Confirme após atender ao pedido de retirada ou resolver a solicitação. Os dados cadastrais serão excluídos da lista.</p>
                            <form method="POST" action="{{ route('waitlist.entries.remove', ['entry' => $entry->id] + $unitRoute) }}">
                                @csrf
                                @method('DELETE')
                                <x-ui.button type="submit" variant="danger">Confirmar retirada</x-ui.button>
                            </form>
                        </details>
                    </article>
                @empty
                    <div class="panel structure-record"><p>Nenhuma solicitação em espera.</p></div>
                @endforelse
            </div>
            @if($entries)
                @include('enrollment.partials.pagination', ['pages' => $entries])
            @endif
        </section>
    @else
        <p>A secretaria do núcleo acompanha as solicitações recebidas.</p>
    @endif
@endsection
