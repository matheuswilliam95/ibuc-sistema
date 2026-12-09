@extends('layouts.structure')
@section('structure-description')
    @include('topics.partials.classroom-name', ['classroom' => $item->classroom])
@endsection

@section('structure-content')
    @php($target = ['topic' => $item->public_id, 'conversation' => $thread->public_id] + $filters)
    <section class="panel structure-record structure-create-page">
        <h2>{{ $item->title }}</h2>
        @if($currentContext->kind === 'family')
            <p>Você e a equipe autorizada da turma podem ver as mensagens desta conversa.</p>
        @else
            <p>{{ $thread->familyUser->name }} · Responsável por {{ $thread->guardianLink->dependent->name }}</p>
        @endif
        @if($canReply)
            <div><x-ui.button :href="route('topics.conversations.reply', $target)" icon="message">Escrever resposta</x-ui.button></div>
        @else
            <div><x-ui.badge tone="neutral" dot>{{ $item->acceptsReplies() ? 'Vínculo encerrado' : 'Respostas encerradas' }}</x-ui.badge></div>
        @endif
    </section>

    @foreach($messages->getCollection()->reverse() as $message)
        <article class="panel structure-record structure-create-page">
            @if($message->hidden_at)
                <p>Mensagem ocultada pela moderação.</p>
            @else
                <div class="structure-record-actions">
                    <strong>{{ $message->author->name }}</strong>
                    <x-ui.badge :tone="$message->assignment_id ? 'info' : 'neutral'">{{ $message->assignment_id ? 'Equipe' : 'Família' }}</x-ui.badge>
                </div>
                <time class="announcement-time" datetime="{{ $message->sent_at->toIso8601String() }}">
                    {{ $message->sent_at->setTimezone($item->region->timezone)->format('d/m/Y \à\s H:i') }}
                </time>
                <div class="announcement-message">{{ $message->body }}</div>
                <div><x-ui.button :href="route('topics.report.message.create', ['message' => $message->id] + $target)"
                    variant="ghost" size="sm" icon="info">Denunciar mensagem</x-ui.button></div>
            @endif
        </article>
    @endforeach

    <div class="account-actions structure-create-page">
        @include('enrollment.partials.pagination', ['pages' => $messages])
        @if(isset($filters['from']))
            <x-ui.button :href="route('topics.conversations.index', ($filters['from'] === 'topic' ? ['topic' => $item->public_id] : [])
                + \Illuminate\Support\Arr::except($filters, ['from']))" variant="secondary" icon="arrow-left">Voltar às conversas</x-ui.button>
        @else
            <x-ui.button :href="route('topics.show', ['topic' => $item->public_id] + $filters)" variant="secondary" icon="arrow-left">Voltar ao tópico</x-ui.button>
        @endif
    </div>
@endsection
