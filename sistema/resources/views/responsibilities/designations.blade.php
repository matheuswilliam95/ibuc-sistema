@forelse($records as $record)
    @php($names = $record->members->map->displayName()->implode(' e '))
    <div class="access-person">
        <div>
            <strong>{{ $names }}</strong>
            <p class="structure-record-code">{{ $record->member_count === 2 ? 'Casal' : 'Individual' }}</p>
            <x-ui.badge :tone="match ($record->state()) { 'active' => 'success', 'pending', 'interrupted' => 'warning', default => 'neutral' }">
                {{ \App\Models\UnitResponsibility::STATES[$record->state()] }}
            </x-ui.badge>
        </div>
        <x-ui.button :href="route('responsibilities.show', $boardRoute + ['designation' => $record->id])"
            :aria-label="'Ver designação de '.$names" variant="secondary" size="sm" icon="arrow-right">Ver designação</x-ui.button>
    </div>
@empty
    <p class="structure-record-code">{{ $boardFilters ? 'Nenhuma designação nesta consulta.' : 'Sem responsáveis no quadro.' }}</p>
@endforelse
