<section class="panel structure-parent-context" aria-labelledby="structure-parents-title">
    <h2 id="structure-parents-title">Vínculos do cadastro</h2>
    <div class="structure-context-form structure-context--featured">
        @include('structure.region-picker', ['regionPickerLabel' => 'Regional do cadastro', 'regionPickerForm' => 'structure-region-switch'])
    </div>

    @if(in_array($formType, ['level', 'module', 'rule', 'offering']))
        <div @class(['structure-form-row' => $formType === 'offering'])>
            @if($formType === 'offering')
                <x-ui.select name="local_unit_id" label="Núcleo" icon="building" :error="$errors->first('local_unit_id')" required>
                    <option value="">Selecione um núcleo</option>
                    @foreach($units as $item)<option value="{{ $item->id }}" @selected(old('local_unit_id') == $item->id)>{{ $item->name }}</option>@endforeach
                </x-ui.select>
            @endif
            <x-ui.select name="curriculum_edition_id" label="Edição do currículo" icon="book" :error="$errors->first('curriculum_edition_id')" required data-edition-selector>
                <option value="">Selecione uma edição</option>
                @foreach($editions as $item)<option value="{{ $item->id }}" @selected(old('curriculum_edition_id') == $item->id)>{{ $item->name }} · v{{ $item->version }}</option>@endforeach
            </x-ui.select>
            @if($formType === 'offering')
                <x-ui.select name="curriculum_module_id" label="Módulo" icon="book" :error="$errors->first('curriculum_module_id')" required data-edition-options>
                    <option value="">Selecione um módulo da edição</option>
                    @foreach($modules as $item)<option value="{{ $item->id }}" data-edition="{{ $item->curriculum_edition_id }}" @selected(old('curriculum_module_id') == $item->id)>{{ $item->name }} · {{ $item->edition->code }} v{{ $item->edition->version }}</option>@endforeach
                </x-ui.select>
                <x-ui.select name="pedagogical_rule_id" label="Regulamento em rascunho" icon="book" :error="$errors->first('pedagogical_rule_id')" required data-edition-options>
                    <option value="">Selecione uma versão da edição</option>
                    @foreach($rules as $item)<option value="{{ $item->id }}" data-edition="{{ $item->curriculum_edition_id }}" @selected(old('pedagogical_rule_id') == $item->id)>Versão {{ $item->version }} · {{ $item->edition->code }} v{{ $item->edition->version }}</option>@endforeach
                </x-ui.select>
            @endif
        </div>
    @elseif($formType === 'classroom')
        <div class="structure-form-row">
            <x-ui.select name="module_offering_id" label="Oferta e núcleo" icon="building" :error="$errors->first('module_offering_id')" required data-offering-selector>
                <option value="">Selecione uma oferta</option>
                @foreach($offerings as $item)<option value="{{ $item->id }}" data-edition="{{ $item->curriculum_edition_id }}" @selected(old('module_offering_id') == $item->id)>{{ $item->localUnit->name }} · {{ $item->name }} · {{ $item->code }} · {{ $item->starts_on->format('d/m/Y') }} · {{ $item->edition->code }} v{{ $item->edition->version }}</option>@endforeach
            </x-ui.select>
            <x-ui.select name="level_id" label="Nível da turma" :error="$errors->first('level_id')" required data-edition-options>
                <option value="">Selecione um nível da edição</option>
                @foreach($levels as $item)<option value="{{ $item->id }}" data-edition="{{ $item->curriculum_edition_id }}" @selected(old('level_id') == $item->id)>{{ $item->code }} · {{ $item->min_age }}–{{ $item->max_age }} anos · {{ $item->edition->code }} v{{ $item->edition->version }}</option>@endforeach
            </x-ui.select>
        </div>
        <p class="structure-form-hint">A turma herda a regional, o núcleo e a edição da oferta escolhida.</p>
    @endif
</section>
