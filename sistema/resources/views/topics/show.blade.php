@extends('layouts.structure')
@section('structure-description')
    @include('topics.partials.classroom-name', ['classroom' => $item->classroom])
@endsection

@section('structure-content')
    @php($target = ['topic' => $item->public_id] + $filters)
    <article class="panel structure-record structure-create-page">
        <div>
            <x-ui.badge :tone="$item->acceptsReplies() ? 'success' : 'neutral'" dot>
                {{ $item->acceptsReplies() ? 'Respostas abertas' : 'Respostas encerradas' }}
            </x-ui.badge>
        </div>
        <h2>{{ $item->title }}</h2>
        <p class="announcement-time">
            {{ $item->author->name }} · <time datetime="{{ $item->published_at->toIso8601String() }}">
                {{ $item->published_at->setTimezone($item->region->timezone)->format('d/m/Y \à\s H:i') }}
            </time>
        </p>
        <div class="announcement-message">{{ $item->body }}</div>
        <div class="account-actions">
            @if($canConverse && $currentContext->kind === 'assignment')
                <x-ui.button :href="route('topics.conversations.index', \Illuminate\Support\Arr::except($target, ['page']))" icon="lock">Ver respostas privadas</x-ui.button>
            @elseif($conversation)
                <x-ui.button :href="route('topics.conversations.show', ['conversation' => $conversation->public_id] + $target)" icon="lock">Minha conversa</x-ui.button>
            @elseif($canConverse && $item->acceptsReplies())
                <x-ui.button :href="route('topics.conversations.start', $target)" icon="lock">Responder em privado</x-ui.button>
            @endif
            <x-ui.button :href="route('topics.report.create', $target)" variant="secondary" icon="info">Denunciar tópico</x-ui.button>
            @if($canModerate)
                <x-ui.button :href="route('topics.moderation.topic', $target)" variant="secondary" icon="check">Moderar tópico</x-ui.button>
            @endif
        </div>
    </article>
    <div class="structure-create-page">
        <x-ui.button :href="route('topics.index', $filters)" variant="secondary" icon="arrow-left">Voltar aos tópicos</x-ui.button>
    </div>
@endsection
