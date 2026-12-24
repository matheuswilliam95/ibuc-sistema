<section class="panel structure-parent-context" aria-labelledby="structure-parents-title">
    <h2 id="structure-parents-title">Vínculos do cadastro</h2>
    <div class="structure-context-form structure-context--featured">
        @include('structure.region-picker', ['regionPickerLabel' => 'Regional do cadastro', 'regionPickerForm' => 'structure-region-switch'])
    </div>

    @if($formType === 'offering')
        @php
            $defaultUnitId = $filters['unit'] ?? ($units->count() === 1 ? $units->first()->id : null);
            $selectedUnitId = filter_var(old('local_unit_id', $defaultUnitId), FILTER_VALIDATE_INT);
        @endphp
        <div class="structure-context--featured">
            <x-ui.select name="local_unit_id" label="Núcleo da oferta" icon="building" :error="$errors->first('local_unit_id')" required>
                <option value="">Selecione um núcleo</option>
                @foreach($units as $item)
                    <option value="{{ $item->id }}" @selected($selectedUnitId === $item->id)>{{ $item->name }}</option>
                @endforeach
            </x-ui.select>
        </div>
    @endif

    @if($isEditionChild || $formType === 'offering')
        @php
            $editionId = filter_var(old('curriculum_edition_id', $selectedEdition?->id), FILTER_VALIDATE_INT);
        @endphp
        <div @class(['structure-context--featured' => $isEditionChild])>
            <x-ui.select name="curriculum_edition_id" label="Edição do currículo" icon="book" :error="$errors->first('curriculum_edition_id')" required data-edition-selector>
                <option value="">Selecione uma edição</option>
                @foreach($formType === 'offering' ? $offeringEditions : $editions as $item)
                    <option value="{{ $item->id }}" @selected($editionId === $item->id)>{{ $item->name }} · v{{ $item->version }}</option>
                @endforeach
            </x-ui.select>
        </div>
        @if($isEditionChild && $editions->isEmpty())
            <div class="structure-form-help">
                <p class="structure-form-hint">Cadastre uma edição nesta regional para vincular {{ match($formType) { 'level' => 'o nível', 'module' => 'o módulo', 'rule' => 'o regulamento' } }}.</p>
                @can('create', [\App\Models\Region::class, $currentContext, 'edition', $region])
                    <x-ui.button :href="route('structure.create', ['type' => 'edition', 'region' => $region->id, 'back' => 'curriculum'])" variant="secondary" icon="book">Nova edição</x-ui.button>
                @endcan
            </div>
        @endif
        @if($formType === 'offering')
            <div class="structure-form-row">
                <x-ui.select name="curriculum_module_id" label="Módulo" icon="book" :error="$errors->first('curriculum_module_id')" required data-edition-options>
                    <option value="">Selecione um módulo da edição</option>
                    @foreach($modules as $item)<option value="{{ $item->id }}" data-edition="{{ $item->curriculum_edition_id }}" @selected(old('curriculum_module_id') == $item->id)>{{ $item->name }} · {{ $item->edition->code }} v{{ $item->edition->version }}</option>@endforeach
                </x-ui.select>
                <x-ui.select name="pedagogical_rule_id" label="Regulamento em rascunho" icon="book" :error="$errors->first('pedagogical_rule_id')" required data-edition-options>
                    <option value="">Selecione uma versão da edição</option>
                    @foreach($rules as $item)<option value="{{ $item->id }}" data-edition="{{ $item->curriculum_edition_id }}" @selected(old('pedagogical_rule_id') == $item->id)>Versão {{ $item->version }} · {{ $item->edition->code }} v{{ $item->edition->version }}</option>@endforeach
                </x-ui.select>
            </div>
            @if($units->isEmpty())
                <div class="structure-form-help">
                    <p class="structure-form-hint">Cadastre um núcleo nesta regional para vincular a oferta.</p>
                    <x-ui.button :href="route('structure.units', ['region' => $region->id])" variant="secondary" icon="building">Ver núcleos</x-ui.button>
                </div>
            @elseif($offeringEditions->isEmpty())
                <div class="structure-form-help">
                    <p class="structure-form-hint">Para criar uma oferta, cadastre um módulo e um regulamento na mesma edição do currículo.</p>
                    <x-ui.button :href="route('structure.curriculum', ['region' => $region->id])" variant="secondary" icon="book">Ver currículo</x-ui.button>
                </div>
            @endif
        @endif
    @elseif($formType === 'classroom')
        @php
            $oldOfferingId = filter_var(old('module_offering_id'), FILTER_VALIDATE_INT);
            $defaultUnitId = $offerings->firstWhere('id', $oldOfferingId)?->local_unit_id
                ?? $filters['unit'] ?? ($units->count() === 1 ? $units->first()->id : null);
            $unitId = filter_var(old('classroom_unit_id', $defaultUnitId), FILTER_VALIDATE_INT);
            $selectedUnit = $units->firstWhere('id', $unitId);
            $showOfferingHelp = $offerings->isEmpty() || ($selectedUnit && !$offerings->contains('local_unit_id', $selectedUnit->id));
        @endphp
        <div class="structure-context--featured">
            <x-ui.select name="classroom_unit_id" label="Núcleo da turma" icon="building" :error="$errors->first('classroom_unit_id')" required data-classroom-unit>
                <option value="">Selecione um núcleo</option>
                @foreach($units as $item)
                    <option value="{{ $item->id }}" @selected($selectedUnit?->id === $item->id)>{{ $item->name }}</option>
                @endforeach
            </x-ui.select>
        </div>
        <div class="structure-form-row">
            <x-ui.select name="module_offering_id" label="Oferta" icon="calendar" :error="$errors->first('module_offering_id')" required data-offering-selector>
                <option value="">Selecione uma oferta</option>
                @foreach($offerings as $item)
                    <option value="{{ $item->id }}" data-unit="{{ $item->local_unit_id }}" data-edition="{{ $item->curriculum_edition_id }}"
                        @selected($oldOfferingId === $item->id)>{{ $item->name }} · {{ $item->code }} · {{ $item->localUnit->name }} · {{ $item->starts_on->format('d/m/Y') }} · {{ $item->edition->code }} v{{ $item->edition->version }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.select name="level_id" label="Nível da turma" :error="$errors->first('level_id')" required data-edition-options>
                <option value="">Selecione um nível da edição</option>
                @foreach($levels as $item)<option value="{{ $item->id }}" data-edition="{{ $item->curriculum_edition_id }}" data-unit="{{ $item->local_unit_id }}" @selected(old('level_id') == $item->id)>{{ $item->code }}{{ $item->parent_level_id ? ' · '.$item->name : '' }} · {{ $item->min_age }}–{{ $item->max_age }} anos · {{ $item->edition->code }} v{{ $item->edition->version }}</option>@endforeach
            </x-ui.select>
        </div>
        @if($units->isEmpty())
            <div class="structure-form-help">
                <p class="structure-form-hint">Cadastre um núcleo nesta regional antes de vincular a turma a uma oferta.</p>
                <x-ui.button :href="route('structure.units', ['region' => $region->id])" variant="secondary" icon="building">Ver núcleos</x-ui.button>
            </div>
        @else
            <div class="structure-form-help" data-no-offerings @unless($showOfferingHelp) hidden @endunless>
                <p class="structure-form-hint">Para cadastrar a turma, primeiro cadastre uma oferta no núcleo escolhido.</p>
                <x-ui.button :href="route('structure.offerings', ['region' => $region->id])" variant="secondary" icon="calendar">Ver ofertas</x-ui.button>
            </div>
        @endif
    @endif
</section>
