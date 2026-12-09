@extends('layouts.structure')
@section('structure-description')
    @include('topics.partials.classroom-name', ['classroom' => $item->classroom])
@endsection

@section('structure-content')
    @php($target = ['topic' => $item->public_id] + $filters)
    <section class="panel structure-record structure-create-page">
        <x-ui.form-header :title="$item->title" icon="check" />
        <div class="structure-record-actions">
            <x-ui.badge :tone="$item->hidden_at ? 'warning' : 'success'">{{ $item->hidden_at ? 'Tópico oculto' : 'Tópico visível' }}</x-ui.badge>
            <x-ui.badge>{{ $item->closed_at ? 'Respostas encerradas' : 'Respostas abertas' }}</x-ui.badge>
        </div>
        <div class="announcement-message">{{ $item->body }}</div>
        <form method="POST" class="account-actions" action="{{ route('topics.moderation.change-topic', $target) }}">
            @csrf
            @if($item->hidden_at)
                <x-ui.button type="submit" name="change" value="restore" icon="eye">{{ \App\Topics\TopicChange::Restore->label() }}</x-ui.button>
            @else
                @php($change = $item->closed_at ? \App\Topics\TopicChange::Reopen : \App\Topics\TopicChange::Close)
                <x-ui.button type="submit" name="change" :value="$change->value" icon="message">{{ $change->label() }}</x-ui.button>
                <x-ui.button type="submit" name="change" value="hide" variant="danger" icon="lock">{{ \App\Topics\TopicChange::Hide->label() }}</x-ui.button>
            @endif
        </form>
    </section>
    <div class="structure-create-page account-actions">
        @unless($item->hidden_at)
            <x-ui.button :href="route('topics.show', $target)" variant="secondary" icon="arrow-left">Voltar ao tópico</x-ui.button>
        @endunless
        <x-ui.button :href="route('topics.moderation.hidden', \Illuminate\Support\Arr::only($filters, ['region', 'classroom']))" variant="secondary" icon="eye">Ver tópicos ocultos</x-ui.button>
    </div>
@endsection
