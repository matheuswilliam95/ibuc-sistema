<dl class="structure-details">
    <div><dt>Turma</dt><dd>{{ $classroom->name }}</dd></div>
    <div><dt>Módulo e oferta</dt><dd>{{ $classroom->offering->module->name }} · {{ $classroom->offering->name }}</dd></div>
    @if(isset($member))
        <div><dt>Início do vínculo</dt><dd>{{ $member->starts_at->setTimezone($classroom->offering->timezone)->format('d/m/Y H:i') }}</dd></div>
        <div><dt>Fim do vínculo</dt><dd>{{ $member->ends_at->setTimezone($classroom->offering->timezone)->format('d/m/Y H:i') }}</dd></div>
    @endif
</dl>
