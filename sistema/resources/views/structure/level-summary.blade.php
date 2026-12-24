<div class="structure-level-summary">
    <x-ui.badge :tone="$levelTone">{{ $level->code }}</x-ui.badge>
    <strong>{{ $level->name }}</strong>
    <span>
        {{ $level->min_age }}–{{ $level->max_age }} anos
        @if($level->localUnit)
            · {{ $level->localUnit->name }}
        @endif
    </span>
    @can('update', [$level, $currentContext])
        <div class="structure-level-actions">
            <x-ui.button :href="route('structure.levels.edit', ['level' => $level->id, 'region' => $region->id, 'unit' => $curriculumUnit?->id])"
                :aria-label="($level->parent_level_id ? 'Editar subnível ' : 'Editar nível ').$level->code.' '.$level->name"
                variant="secondary" size="sm" icon="text">Editar</x-ui.button>
            @unless($level->parent_level_id)
                <x-ui.button :href="route('structure.create', ['type' => 'level', 'parent' => $level->id] + $editionQuery)"
                    :aria-label="'Novo subnível de '.$level->name" variant="secondary" size="sm" icon="plus">Novo subnível</x-ui.button>
            @endunless
        </div>
    @endcan
</div>
