@php($version = $delivery->version)
<article class="panel structure-record">
    <div class="structure-record-actions">
        @if($version->kind === \App\Announcements\AnnouncementKind::Guidance)<x-ui.badge>Orientação</x-ui.badge>@endif
        <x-ui.badge :tone="$version->priority->tone()" dot>{{ $version->priority->label() }}</x-ui.badge>
        @if(!$delivery->opened_at)<x-ui.badge tone="success">Novo</x-ui.badge>@endif
        @if($delivery->has_pending_reminder)
            <x-ui.badge tone="warning" icon="bell">Lembrete de ciência</x-ui.badge>
        @elseif($version->requires_acknowledgement)
            <x-ui.badge tone="neutral">Aviso com ciência</x-ui.badge>
        @endif
    </div>
    <h2>{{ $version->title }}</h2>
    <p>{{ \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish($version->body), 140) }}</p>
    <div><x-ui.button :href="route('announcements.show', ['announcement' => $version->announcement->public_id, 'version' => $version->number] + $detailsFilters)"
        variant="secondary" icon="arrow-right">{{ $version->kind === \App\Announcements\AnnouncementKind::Guidance ? 'Abrir orientação' : 'Abrir aviso' }}</x-ui.button></div>
</article>
