<dl class="structure-details">
    <div><dt>Função</dt><dd>{{ \App\Access\RoleCatalog::LABELS[$record->role] }}</dd></div>
    <div><dt>Lotação</dt><dd>{{ $record->link->localUnit->name }}{{ $record->classroom ? ' · '.$record->classroom->name : '' }}</dd></div>
    <div><dt>Início</dt><dd>{{ $record->starts_at->setTimezone($region->timezone)->format('d/m/Y H:i') }}</dd></div>
    <div><dt>Fim</dt><dd>{{ $record->ends_at?->setTimezone($region->timezone)->format('d/m/Y H:i') ?? 'Sem término definido' }}</dd></div>
</dl>
