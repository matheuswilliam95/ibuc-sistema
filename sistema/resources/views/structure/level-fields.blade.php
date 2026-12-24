<x-ui.input name="name" :label="$parentLevel ? 'Nome do subnível' : 'Nome do nível'" icon="users"
    :value="old('name', $level?->name)" :error="$errors->first('name')" maxlength="120" required />
<x-ui.input name="code" label="Código" icon="hash" autocapitalize="characters" spellcheck="false"
    :placeholder="$parentLevel ? 'Ex. 4.1' : 'Ex. N4'" :value="old('code', $level?->code)" :error="$errors->first('code')" maxlength="40" required />
<x-ui.input name="position" :label="$parentLevel ? 'Ordem no nível principal' : 'Ordem na edição'" type="number" min="1" max="32767"
    :value="old('position', $level?->position)" :error="$errors->first('position')" required />
<div class="structure-form-row">
    <x-ui.input name="min_age" label="Idade mínima" type="number" :min="$parentLevel?->min_age ?? 0" :max="$parentLevel?->max_age ?? 120"
        :value="old('min_age', $level?->min_age)" :error="$errors->first('min_age')" required />
    <x-ui.input name="max_age" label="Idade máxima" type="number" :min="$parentLevel?->min_age ?? 0" :max="$parentLevel?->max_age ?? 120"
        :value="old('max_age', $level?->max_age)" :error="$errors->first('max_age')" required />
</div>
@if($parentLevel)
    <p class="structure-form-hint">Use uma faixa de {{ $parentLevel->min_age }} a {{ $parentLevel->max_age }} anos. As faixas dos subníveis deste nível e núcleo devem ficar separadas.</p>
@else
    <p class="structure-form-hint">Use faixas etárias distintas para os níveis principais desta edição.</p>
@endif
