<x-ui.select name="region" id="context-region" :label="$regionPickerLabel ?? 'Regional em que você está trabalhando'"
    icon="building" :form="$regionPickerForm ?? null" required>
    @foreach($regions as $item)
        <option value="{{ $item->id }}" @selected($region?->id === $item->id)>{{ $item->name }} · {{ $item->code }}</option>
    @endforeach
</x-ui.select>
<x-ui.button type="submit" variant="secondary" icon="arrow-right" :form="$regionPickerForm ?? null">Abrir regional</x-ui.button>
