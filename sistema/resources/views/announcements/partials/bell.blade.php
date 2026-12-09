<a href="{{ route('announcements.notifications', ['region' => $region?->id]) }}"
    class="icon-button notification-button" aria-label="Notificações, {{ $unread }} {{ $unread === 1 ? 'aviso novo' : 'avisos novos' }}"
    data-announcement-bell="{{ route('announcements.count', ['context' => hash('sha256', $currentContext->key())]) }}">
    <x-ui.icon name="bell" />
    <span class="announcement-bell-count" data-announcement-count aria-hidden="true" @if(!$unread) hidden @endif>{{ $unread > 99 ? '99+' : $unread }}</span>
</a>
