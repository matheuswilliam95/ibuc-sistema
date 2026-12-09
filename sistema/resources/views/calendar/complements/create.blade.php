@extends('layouts.structure')
@section('structure-description', $unit->name)

@section('structure-content')
    <article class="panel structure-record structure-create-page">
        <x-ui.form-header title="Evento de origem" icon="calendar" />
        @include('calendar.partials.event-details')
    </article>
    @if($pending)
        <div class="structure-create-page">
            <x-ui.alert tone="warning" title="Orientação em análise">
                A pessoa designada precisa concluir a análise para que você envie outra versão.
            </x-ui.alert>
        </div>
    @else
        <form class="panel structure-create-page structure-form" method="POST" action="{{ route('calendar.complements.store', ['event' => $item->public_id] + $filters) }}">
            @csrf
            <input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">
            <x-ui.form-header title="Orientação do núcleo" icon="pin" />
            <fieldset>
                @php($body = old('body', $history->currentPage() === 1 ? $history->first()?->body : ''))
                <x-ui.textarea name="body" label="Orientação local" icon="message" maxlength="2000" rows="4" :error="$errors->first('body')"
                    hint="Inclua detalhes do seu núcleo, como ponto de encontro e orientações de chegada." required>{{ is_string($body) ? $body : '' }}</x-ui.textarea>
                <div class="account-actions"><x-ui.button type="submit" icon="check">Enviar orientação</x-ui.button></div>
            </fieldset>
        </form>
    @endif
    @if($history->count())
        <section class="panel structure-record structure-create-page">
            <x-ui.form-header title="Histórico de orientações" icon="list" />
            @foreach($history as $version)
                <div class="structure-record">
                    <div class="structure-record-actions">
                        <x-ui.badge>Versão {{ $version->version }}</x-ui.badge>
                        <x-ui.badge :tone="$version->status->tone()">{{ $version->status->label() }}</x-ui.badge>
                    </div>
                    <div class="announcement-message">{{ $version->body }}</div>
                </div>
            @endforeach
            @include('enrollment.partials.pagination', ['pages' => $history])
        </section>
    @endif
    <div class="structure-create-page">
        <x-ui.button :href="route('calendar.complements.index', $filters)" variant="secondary" icon="arrow-left">Voltar às orientações</x-ui.button>
    </div>
@endsection
