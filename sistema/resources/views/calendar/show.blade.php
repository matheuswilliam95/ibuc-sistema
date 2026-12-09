@extends('layouts.structure')
@section('structure-description', $item->scope_label)

@section('structure-content')
    <article class="panel structure-record structure-create-page">
        @include('calendar.partials.event-details')
        @if($date->isCancelled())
            <x-ui.alert tone="danger" title="Encontro cancelado nesta data">
                <p>{{ $date->cancellation->data['reason'] }}</p>
                <p>As inscrições estão encerradas e a chamada está bloqueada para esta data.</p>
            </x-ui.alert>
        @endif
    </article>
    @foreach($complements as $complement)
        <section class="panel structure-record structure-create-page">
            <x-ui.form-header :title="'Orientação · '.$complement->localUnit->name" icon="pin" />
            <div class="announcement-message">{{ $complement->body }}</div>
        </section>
    @endforeach
    <div class="structure-create-page account-actions">
        <x-ui.button :href="route('calendar.index', $filters)" variant="secondary" icon="arrow-left">Voltar à agenda</x-ui.button>
        @if($canManage)
            <x-ui.button :href="route('calendar.publications.show', ['event' => $item->public_id] + $filters)" variant="secondary" icon="list">Gerenciar datas</x-ui.button>
        @endif
    </div>
@endsection
