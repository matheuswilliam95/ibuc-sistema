<section class="panel structure-parent-context" aria-labelledby="level-placement-title">
    <h2 id="level-placement-title">Vínculos do cadastro</h2>
    <dl class="structure-details structure-record-details">
        <div><dt>Regional</dt><dd>{{ $region->name }}</dd></div>
        <div><dt>Edição do currículo</dt><dd>{{ $selectedEdition->name }} · v{{ $selectedEdition->version }}</dd></div>
        @if($parentLevel)
            <div><dt>Nível principal</dt><dd>{{ $parentLevel->name }} · {{ $parentLevel->min_age }}–{{ $parentLevel->max_age }} anos</dd></div>
        @endif
        @if($level?->localUnit)
            <div><dt>Núcleo</dt><dd>{{ $level->localUnit->name }}</dd></div>
        @endif
    </dl>
    @unless($level)
        <input type="hidden" name="curriculum_edition_id" value="{{ $selectedEdition->id }}">
        <input type="hidden" name="parent_level_id" value="{{ $parentLevel->id }}">
        @php($defaultUnitId = $filters['unit'] ?? ($units->count() === 1 ? $units->first()->id : null))
        <div class="structure-context--featured">
            <x-ui.select name="local_unit_id" label="Núcleo do subnível" icon="building" :error="$errors->first('local_unit_id')" required>
                <option value="">Selecione um núcleo</option>
                @foreach($units as $item)
                    <option value="{{ $item->id }}" @selected((int) old('local_unit_id', $defaultUnitId) === $item->id)>{{ $item->name }}</option>
                @endforeach
            </x-ui.select>
        </div>
        @if($units->isEmpty())
            <div class="structure-form-help">
                <p class="structure-form-hint">Cadastre um núcleo nesta regional para criar o subnível.</p>
                <x-ui.button :href="route('structure.units', ['region' => $region->id])" variant="secondary" icon="building">Ver núcleos</x-ui.button>
            </div>
        @endif
    @endunless
</section>
