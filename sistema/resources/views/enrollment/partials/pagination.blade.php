@if($pages->hasPages())
    <nav class="account-actions" aria-label="Paginação">
        @if($pages->previousPageUrl())
            <x-ui.button :href="$pages->previousPageUrl()" variant="secondary" icon="arrow-left">Anterior</x-ui.button>
        @endif
        @if($pages->nextPageUrl())
            <x-ui.button :href="$pages->nextPageUrl()" variant="secondary" icon="arrow-right">Próxima</x-ui.button>
        @endif
    </nav>
@endif
