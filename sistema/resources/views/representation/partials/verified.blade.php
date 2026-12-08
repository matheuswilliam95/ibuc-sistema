<article class="panel structure-record">
    <x-ui.form-header title="Poderes do vínculo" icon="lock" />
    <p>Vigência de {{ $link->starts_at->setTimezone($region->timezone)->format('d/m/Y') }}
        {{ $link->ends_at ? 'até a véspera de '.$link->ends_at->setTimezone($region->timezone)->format('d/m/Y') : 'sem término definido' }}.</p>
    <ul class="representation-grants">
        @foreach($powers as $power)
            @php($granted = $link->getAttribute($power->column()))
            <li>
                <span>{{ $power->label() }}</span>
                @if(!$granted)
                    <x-ui.badge tone="neutral">Sem concessão</x-ui.badge>
                @elseif($openDisputes->has($power->value))
                    <x-ui.badge tone="warning" dot>Em revisão</x-ui.badge>
                @elseif($link->allows($power))
                    <x-ui.badge tone="success" dot>Vigente</x-ui.badge>
                @else
                    <x-ui.badge tone="neutral">Sem vigência</x-ui.badge>
                @endif
            </li>
        @endforeach
    </ul>
    @if($link->status === 'verified')
        <div class="account-actions">
            @if(collect($powers)->contains(fn ($power) => $link->getAttribute($power->column())))
                <x-ui.button :href="route('representation.review.action.form', $parameters + ['operation' => 'contestar'])"
                    variant="secondary" icon="alert">Registrar contestação</x-ui.button>
            @endif
            <x-ui.button :href="route('representation.review.action.form', $parameters + ['operation' => 'encerrar'])"
                variant="danger">Encerrar vínculo</x-ui.button>
        </div>
    @endif
</article>

<article class="panel structure-record">
    <div class="representation-record-heading">
        <h2>Contatos de apoio</h2>
        @if(\App\Models\GuardianLink::inEffect()->whereKey($link->id)->exists())
            <x-ui.button :href="route('representation.review.contacts.create', $parameters)"
                variant="secondary" icon="plus">Adicionar contato</x-ui.button>
        @endif
    </div>
    <ul class="account-messages">
        @forelse($link->supportContacts as $contact)
            <li class="account-message">
                <strong>{{ $contact->guardian->name }}</strong>
                <p>{{ $contact->kind === 'emergency' ? 'Contato de emergência' : 'Pessoa autorizada a buscar' }}</p>
                @if($contact->status === 'revoked')
                    <x-ui.badge tone="neutral">Encerrado</x-ui.badge>
                @else
                    @if($contact->kind === 'pickup')
                        @php($pickupIsActive = $contact->allows(\App\Representation\FamilyPower::PickUp))
                        <x-ui.badge :tone="$pickupIsActive ? 'success' : 'warning'">
                            {{ $pickupIsActive ? 'Retirada vigente' : 'Retirada indisponível' }}
                        </x-ui.badge>
                    @endif
                    <x-ui.button :href="route('representation.review.action.form', $parameters + ['operation' => 'encerrar', 'contact' => $contact->id])"
                        variant="ghost" size="sm">Encerrar contato</x-ui.button>
                @endif
            </li>
        @empty
            <li>Nenhum contato de apoio registrado.</li>
        @endforelse
    </ul>
</article>
