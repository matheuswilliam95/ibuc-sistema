@extends('layouts.structure')
@section('structure-description', $item ? $item->title : 'Acompanhe as respostas privadas disponíveis no seu contexto.')

@section('structure-actions')
    <x-ui.button :href="$item ? route('topics.show', ['topic' => $item->public_id] + $filters) : route('topics.index', $filters)" variant="secondary" icon="arrow-left">
        {{ $item ? 'Voltar ao tópico' : 'Voltar aos tópicos' }}
    </x-ui.button>
@endsection

@section('structure-content')
    <div class="structure-records">
        @forelse($conversations as $thread)
            <article class="panel structure-record">
                <h2>{{ $thread->topic->title }}</h2>
                <p>@include('topics.partials.classroom-name', ['classroom' => $thread->topic->classroom])</p>
                @if($currentContext->kind === 'assignment')
                    <p>{{ $thread->familyUser->name }} · Responsável por {{ $thread->guardianLink->dependent->name }}</p>
                @endif
                <time class="announcement-time" datetime="{{ $thread->last_message_at->toIso8601String() }}">
                    {{ $thread->last_message_at->setTimezone($thread->topic->region->timezone)->format('d/m/Y \à\s H:i') }}
                </time>
                <div><x-ui.button :href="route('topics.conversations.show', [
                    'topic' => $thread->topic->public_id, 'conversation' => $thread->public_id,
                    'from' => $item ? 'topic' : 'conversations',
                ] + $filters)" variant="secondary" icon="arrow-right">Abrir conversa</x-ui.button></div>
            </article>
        @empty
            <div class="panel structure-empty"><p>Nenhuma conversa disponível nesta seleção.</p></div>
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $conversations])
@endsection
