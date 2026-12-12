@extends('layouts.structure', ['focusRegionalSelection' => true])
@section('structure-description', 'Encontre as turmas desta regional por nome ou núcleo.')

@php
    $classroomFormUrl = route('structure.create', ['type' => 'classroom', 'region' => $region?->id, 'back' => 'classrooms']
        + array_intersect_key($filters, array_flip(['unit', 'q'])));
    $canViewStudents = app(\App\Access\AccessControl::class)->permits(auth()->user(), $currentContext, 'students.view');
@endphp

@section('structure-actions')
    @if($classrooms->isNotEmpty())
        @can('create', [\App\Models\Region::class, $currentContext, 'classroom', $region])
            <x-ui.button :href="$classroomFormUrl" icon="plus">Nova turma</x-ui.button>
        @endcan
    @endif
@endsection

@section('structure-content')
    @if($region && $units->isNotEmpty())
        <section class="panel" id="turmas" aria-label="Filtros das turmas">
            <form method="GET" action="{{ route('structure.classrooms') }}#turmas" class="structure-search">
                <input type="hidden" name="region" value="{{ $region->id }}">
                <div class="structure-context--featured">
                    <x-ui.select name="unit" label="Núcleo" icon="building">
                        <option value="">Todos os núcleos da regional</option>
                        @foreach($units as $unit)<option value="{{ $unit->id }}" @selected(($filters['unit'] ?? null) === $unit->id)>{{ $unit->name }}</option>@endforeach
                    </x-ui.select>
                </div>
                <x-ui.input name="q" type="search" label="Nome da turma" placeholder="Ex. Sementes" :value="$filters['q'] ?? ''" maxlength="120" />
                <x-ui.button type="submit" icon="search" variant="secondary">Buscar</x-ui.button>
            </form>
        </section>
    @endif

    @if($classrooms->count() === 100)
        <p class="structure-form-hint">A busca mostra até 100 turmas. Use o nome ou o núcleo para refinar os resultados.</p>
    @endif

    <section class="structure-records" aria-label="Turmas da regional">
        @forelse($classrooms as $classroom)
            <article class="panel structure-record" data-classroom="{{ $classroom->id }}" aria-labelledby="classroom-{{ $classroom->id }}-name">
                <div class="structure-record-heading">
                    <span class="structure-record-icon"><x-ui.icon name="users" :size="24" /></span>
                    <div>
                        <h2 id="classroom-{{ $classroom->id }}-name">{{ $classroom->name }}</h2>
                        <p class="structure-record-code"><span class="sr-only">Código da turma </span>{{ $classroom->code }}</p>
                    </div>
                    <x-ui.badge class="structure-classroom-status">Rascunho</x-ui.badge>
                </div>

                <p class="structure-classroom-scope">
                    <x-ui.icon name="building" :size="16" /> {{ $classroom->localUnit->name }} · {{ $classroom->region->name }}
                </p>
                <dl class="structure-details structure-classroom-details">
                    <div><dt>Nível</dt><dd>{{ $classroom->level->code }} · {{ $classroom->level->min_age }}–{{ $classroom->level->max_age }} anos</dd></div>
                    <div><dt>Capacidade proposta</dt><dd>{{ $classroom->capacity }} alunos</dd></div>
                    <div class="structure-classroom-offering"><dt>Oferta</dt><dd>{{ $classroom->offering->name }} · {{ $classroom->offering->module->name }}</dd></div>
                    <div><dt>Período proposto</dt><dd>{{ $classroom->offering->starts_on->format('d/m/Y') }} a {{ $classroom->offering->ends_on->format('d/m/Y') }}</dd></div>
                    <div><dt>Edição</dt><dd>{{ $classroom->edition->code }} v{{ $classroom->edition->version }}</dd></div>
                </dl>
                @if($canViewStudents)
                    <div class="structure-record-actions structure-record-footer">
                        <x-ui.button :href="route('access.roster', ['classroom' => $classroom->id])" variant="secondary" size="sm" icon="users"
                            :aria-label="'Ver alunos de '.$classroom->name">Ver alunos</x-ui.button>
                    </div>
                @endif
            </article>
        @empty
            <div class="panel structure-record structure-record-empty">
                <img class="structure-registration-art" src="{{ asset('brand/cadastros/classroom.webp') }}" width="720" height="480" alt="" decoding="async">
                <div class="structure-record-empty-content">
                    @if(!$region)
                        <h2>Nenhuma regional disponível</h2>
                        <p>Crie uma regional para começar a organizar seus núcleos e turmas.</p>
                        @can('create', [\App\Models\Region::class, $currentContext, 'region', $region])
                            <x-ui.button :href="route('structure.create', ['type' => 'region', 'back' => 'classrooms'])" icon="plus">Nova regional</x-ui.button>
                        @endcan
                    @elseif($units->isEmpty())
                        <h2>Nenhum núcleo disponível</h2>
                        <p>As turmas ficam vinculadas a um núcleo da regional.</p>
                        <x-ui.button :href="route('structure.units', ['region' => $region->id])" variant="secondary" icon="building">Ver núcleos</x-ui.button>
                    @else
                        <h2>Nenhuma turma encontrada</h2>
                        @if(filled($filters['q'] ?? null))
                            <p>Tente outro nome ou confira o núcleo selecionado.</p>
                        @endif
                        @can('create', [\App\Models\Region::class, $currentContext, 'classroom', $region])
                            <x-ui.button :href="$classroomFormUrl" icon="plus">Nova turma</x-ui.button>
                        @endcan
                    @endif
                </div>
            </div>
        @endforelse
    </section>
@endsection
