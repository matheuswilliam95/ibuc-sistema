@extends('layouts.structure')
@section('structure-description', $item->scope_label)

@section('structure-content')
    <article class="panel structure-record structure-create-page">
        @include('calendar.partials.event-details')
    </article>
    @foreach($complements as $complement)
        <section class="panel structure-record structure-create-page">
            <x-ui.form-header :title="'Orientação · '.$complement->localUnit->name" icon="pin" />
            <div class="announcement-message">{{ $complement->body }}</div>
        </section>
    @endforeach
    <div class="structure-create-page">
        <x-ui.button :href="route('calendar.index', $filters)" variant="secondary" icon="arrow-left">Voltar à agenda</x-ui.button>
    </div>
@endsection
