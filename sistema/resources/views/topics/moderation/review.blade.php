@extends('layouts.structure')
@section('structure-description')
    @include('topics.partials.classroom-name', ['classroom' => $case->topic->classroom])
@endsection

@section('structure-content')
    @php($target = ['report' => $case->public_id, 'status' => $statusFilter] + $filters)
    <article class="panel structure-record structure-create-page">
        <x-ui.form-header :title="$case->message_id ? 'Mensagem denunciada' : 'Tópico denunciado'" icon="info" />
        <h2>{{ $case->topic->title }}</h2>
        <div class="announcement-message">{{ ($case->message ?? $case->topic)->body }}</div>
        @if(($case->message ?? $case->topic)->hidden_at)
            <div><x-ui.badge tone="warning">Conteúdo oculto</x-ui.badge></div>
        @endif
    </article>

    <section class="panel structure-record structure-create-page">
        <x-ui.form-header title="Denúncia e análise" icon="check" />
        <dl class="structure-details">
            <div><dt>Motivo</dt><dd>{{ $case->reason->label() }}</dd></div>
            @if($case->details)<div><dt>Detalhes informados</dt><dd class="announcement-message">{{ $case->details }}</dd></div>@endif
            @if($case->reviewed_at)
                <div><dt>Decisão registrada</dt><dd>{{ $case->decision === 'hide' ? 'Ocultar conteúdo' : 'Manter conteúdo' }}</dd></div>
                <div><dt>Data da análise</dt><dd>{{ $case->reviewed_at->setTimezone($case->topic->region->timezone)->format('d/m/Y \à\s H:i') }}</dd></div>
            @endif
        </dl>
        @if(!$case->reviewed_at)
            <form method="POST" class="account-actions" action="{{ route('topics.moderation.review', $target) }}">
                @csrf
                <x-ui.button type="submit" name="decision" value="keep" icon="check">Manter conteúdo</x-ui.button>
                <x-ui.button type="submit" name="decision" value="hide" variant="danger" icon="lock">Ocultar conteúdo</x-ui.button>
            </form>
        @elseif($case->message?->hidden_at)
            <form method="POST" action="{{ route('topics.moderation.restore-message', $target) }}">
                @csrf
                <x-ui.button type="submit" variant="secondary" icon="eye">Restaurar mensagem</x-ui.button>
            </form>
        @elseif(!$case->message_id)
            <div><x-ui.button :href="route('topics.moderation.topic', ['topic' => $case->topic->public_id] + $filters)" variant="secondary" icon="check">Moderar tópico</x-ui.button></div>
        @endif
    </section>
    <div class="structure-create-page">
        <x-ui.button :href="route('topics.moderation.index', ['status' => $statusFilter] + $filters)" variant="secondary" icon="arrow-left">Voltar às denúncias</x-ui.button>
    </div>
@endsection
