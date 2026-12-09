@extends('layouts.structure')
@section('structure-description', $item->scope_label)

@section('structure-content')
    <article class="panel structure-record structure-create-page">
        <x-ui.form-header title="Situação do evento" icon="calendar" />
        <div><x-ui.badge :tone="$item->status->tone()" dot>{{ $item->status->label() }}</x-ui.badge></div>
        @include('calendar.partials.event-details')
    </article>
    <div class="structure-create-page">
        <x-ui.button :href="route('calendar.publications.index', $filters)" variant="secondary" icon="arrow-left">Voltar aos meus eventos</x-ui.button>
    </div>
@endsection
