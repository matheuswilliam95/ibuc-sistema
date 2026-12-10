<section class="panel structure-record">
    <x-ui.form-header title="Ciências pendentes" icon="bell" />
    @forelse($pendingAcknowledgements as $delivery)
        <div class="access-person">
            <strong>{{ $delivery->version->title }}</strong>
            <x-ui.button :href="route('announcements.show', ['announcement' => $delivery->version->announcement->public_id,
                'version' => $delivery->version->number, 'region' => $region?->id])" :aria-label="'Ler aviso '.$delivery->version->title"
                variant="secondary" icon="arrow-right">Ler aviso</x-ui.button>
        </div>
    @empty
        <p>Nenhuma ciência pendente neste contexto.</p>
    @endforelse
    <div><x-ui.button :href="route('announcements.notifications', ['region' => $region?->id])" variant="secondary" icon="bell">Ver notificações</x-ui.button></div>
</section>
