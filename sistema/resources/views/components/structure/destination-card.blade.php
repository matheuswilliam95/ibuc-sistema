@props(['title', 'illustration', 'summary', 'href', 'action', 'actionLabel' => null, 'actionIcon' => 'arrow-right', 'helpId', 'help', 'countLabel' => null])
@php($illustrationUrl = asset('brand/cadastros/'.$illustration.'.webp'))

<article class="panel structure-registration-choice">
    <div class="structure-registration-content">
        <div class="structure-registration-title">
            <h2>{{ $title }}</h2>
            <button type="button" class="icon-button structure-registration-help-trigger" data-open-dialog="{{ $helpId }}"
                aria-label="{{ $help['label'] ?? $help['title'] }}" aria-haspopup="dialog" aria-controls="{{ $helpId }}">
                <x-ui.icon name="info" :size="22" />
            </button>
        </div>
        <p>{{ $summary }}</p>
        @if($countLabel)
            <x-ui.badge class="structure-registration-count">{{ $countLabel }}</x-ui.badge>
        @endif
        <x-ui.button :href="$href" size="sm" :icon="$actionIcon" class="structure-registration-create" :aria-label="$actionLabel">{{ $action }}</x-ui.button>
    </div>
    <div class="structure-registration-visual">
        <img class="structure-registration-art" src="{{ $illustrationUrl }}" width="720" height="480"
            alt="" loading="lazy" decoding="async">
    </div>
    <dialog id="{{ $helpId }}" class="structure-registration-help" aria-labelledby="{{ $helpId }}-titulo" aria-describedby="{{ $helpId }}-descricao">
        <div class="dialog-heading">
            <h2 id="{{ $helpId }}-titulo">{{ $help['title'] }}</h2>
            <button type="button" class="icon-button" data-close-dialog aria-label="Fechar ajuda" autofocus>
                <x-ui.icon name="close" />
            </button>
        </div>
        <img src="{{ $illustrationUrl }}" width="720" height="480"
            alt="{{ $help['alt'] }}" loading="lazy" decoding="async">
        <p id="{{ $helpId }}-descricao">{{ $help['description'] }}</p>
        @if(\App\Support\EvaluationEnvironment::examplesEnabled())
            <p class="structure-registration-example"><strong>Exemplo</strong> {{ $help['example'] }}</p>
        @endif
    </dialog>
</article>
