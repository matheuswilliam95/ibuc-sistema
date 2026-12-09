@extends('layouts.structure')
@section('structure-description', $class->name.' · '.$class->localUnit->name)

@section('structure-actions')
    <x-ui.button :href="route('calendar.attendance.show', $routeKeys + \Illuminate\Support\Arr::except($filters, ['page']))"
        variant="secondary" icon="arrow-left">Voltar à chamada</x-ui.button>
@endsection

@section('structure-content')
    <section class="panel structure-record structure-create-page">
        @include('calendar.attendance.date')
    </section>
    <div class="structure-records">
        @forelse($corrections as $correction)
            <article class="panel structure-record">
                <h2>{{ $correction->mark->person->name }}</h2>
                <p>{{ $correction->previous_status->label() }} para {{ $correction->status->label() }}</p>
                <p>{{ $correction->reason }}</p>
                <p>{{ $correction->author->name }} · <time datetime="{{ $correction->corrected_at->toIso8601String() }}">
                    {{ $correction->corrected_at->setTimezone($date->event->timezone)->format('d/m/Y \à\s H:i') }}</time></p>
            </article>
        @empty
            <div class="panel structure-empty"><p>A chamada ainda não tem correções registradas nesta turma.</p></div>
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $corrections])
@endsection
