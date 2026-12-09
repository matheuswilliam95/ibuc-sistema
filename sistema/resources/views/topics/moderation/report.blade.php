@extends('layouts.structure')
@section('structure-description', $item->title)

@section('structure-content')
    @php($links = $target
        ? ['topic' => $item->public_id, 'conversation' => $thread->public_id, 'message' => $target->id]
        : ['topic' => $item->public_id])
    @if($target)
        <article class="panel structure-record structure-create-page">
            <h2>Mensagem a denunciar</h2>
            <div class="announcement-message">{{ $target->body }}</div>
        </article>
    @endif
    <form class="panel structure-create-page structure-form" method="POST" action="{{ route($target ? 'topics.report.message.store' : 'topics.report.store', $links + $filters) }}">
        @csrf
        <x-ui.form-header :title="$target ? 'Denunciar mensagem' : 'Denunciar tópico'" icon="info" />
        <fieldset>
            <x-ui.select name="reason" label="Motivo" icon="list" :error="$errors->first('reason')" required>
                <option value="">Selecione o motivo</option>
                @foreach(\App\Topics\ReportReason::cases() as $reason)
                    <option value="{{ $reason->value }}" @selected(old('reason') === $reason->value)>{{ $reason->label() }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.textarea name="report_details" label="Detalhes" icon="message" maxlength="500"
                hint="Descreva o que a moderação precisa avaliar. Use apenas dados fictícios."
                :error="$errors->first('report_details')" optional />
            <div class="account-actions">
                <x-ui.button type="submit" icon="check">Enviar denúncia</x-ui.button>
                <x-ui.button :href="route($thread ? 'topics.conversations.show' : 'topics.show', \Illuminate\Support\Arr::except($links, ['message']) + $filters)"
                    variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
            </div>
        </fieldset>
    </form>
@endsection
