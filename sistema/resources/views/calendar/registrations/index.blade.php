@extends('layouts.structure')
@section('structure-description', $guardian->dependent->name)

@section('structure-actions')
    <x-ui.button :href="route('calendar.index', \Illuminate\Support\Arr::except($filters, ['page']))" variant="secondary" icon="arrow-left">Voltar à agenda</x-ui.button>
@endsection

@section('structure-content')
    <div class="structure-records">
        @forelse($registrations as $entry)
            <article class="panel structure-record">
                <div><x-ui.badge :tone="$entry->status->tone()" dot>{{ $entry->status->label() }}</x-ui.badge></div>
                @include('calendar.registrations.date', ['date' => $entry->occurrence, 'timezone' => $entry->occurrence->event->timezone])
                <p>{{ $entry->classroom->name }}</p>
            </article>
        @empty
            <div class="panel structure-empty"><p>Este dependente ainda não tem inscrições em eventos.</p></div>
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $registrations])
@endsection
