@extends('layouts.structure')
@section('structure-description', 'Materiais disponíveis para as turmas do seu contexto.')

@section('structure-actions')
    @if($canUpload)
        <x-ui.button :href="route('library.create', ['page' => $materials->currentPage()] + $filters)" icon="plus">Adicionar arquivo</x-ui.button>
    @endif
@endsection

@section('structure-content')
    <section class="panel" aria-label="Filtrar arquivos">
        <form class="structure-context-form" method="GET" action="{{ route('library.index') }}">
            @if($region)<input type="hidden" name="region" value="{{ $region->id }}">@endif
            <x-ui.input name="q" type="search" label="Buscar por título" maxlength="120" :value="$filters['q'] ?? ''" :error="$errors->first('q')" />
            <x-ui.select name="classroom" label="Turma" icon="users" :error="$errors->first('classroom')">
                <option value="">Todas as turmas do contexto</option>
                @foreach($classrooms as $classroom)
                    <option value="{{ $classroom->id }}" @selected((int) ($filters['classroom'] ?? 0) === $classroom->id)>
                        {{ $classroom->name }} · {{ $classroom->localUnit->name }}
                    </option>
                @endforeach
            </x-ui.select>
            <x-ui.button type="submit" variant="secondary" icon="search">Buscar</x-ui.button>
        </form>
    </section>

    <div class="structure-records">
        @forelse($materials as $material)
            <article class="panel structure-record">
                <div class="structure-card-heading">
                    <h2>{{ $material->title }}</h2>
                    <x-ui.badge>{{ strtoupper($material->format->value) }}</x-ui.badge>
                </div>
                <p>{{ $material->classroom->name }} · {{ $material->classroom->localUnit->name }}</p>
                <div>
                    <x-ui.button :href="route('library.show', ['file' => $material->public_id, 'page' => $materials->currentPage()] + $filters)"
                        variant="secondary" icon="arrow-right">Abrir arquivo</x-ui.button>
                </div>
            </article>
        @empty
            <div class="panel structure-empty"><p>Nenhum arquivo encontrado nesta seleção.</p></div>
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $materials])
@endsection
