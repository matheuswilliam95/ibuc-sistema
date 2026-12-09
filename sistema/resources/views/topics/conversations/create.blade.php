@extends('layouts.structure')
@section('structure-description', $item->title)

@section('structure-content')
    @php($target = array_filter(['topic' => $item->public_id, 'conversation' => $thread?->public_id]) + $filters)
    <form class="panel structure-create-page structure-form" method="POST" action="{{ route($thread ? 'topics.conversations.store' : 'topics.conversations.send', $target) }}">
        @csrf
        <input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">
        <x-ui.form-header title="Resposta privada" icon="lock" />
        <fieldset>
            <x-ui.textarea name="message_body" label="Sua resposta" icon="message" maxlength="2000" rows="5"
                :hint="$currentContext->kind === 'family' ? 'Esta resposta será enviada à equipe autorizada da turma.' : 'Esta resposta será enviada à família desta conversa.'"
                :error="$errors->first('message_body')" required />
            <div class="account-actions">
                <x-ui.button type="submit" icon="message">Enviar resposta</x-ui.button>
                <x-ui.button :href="route($thread ? 'topics.conversations.show' : 'topics.show', $target)" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
            </div>
        </fieldset>
    </form>
@endsection
