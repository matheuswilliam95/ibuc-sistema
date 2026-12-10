<dl class="structure-details">
    <div><dt>Material</dt><dd>{{ $record->product }} · {{ $record->variant }}</dd></div>
    <div><dt>Beneficiário</dt><dd>{{ $record->beneficiary?->name ?? $record->requester->name }}</dd></div>
    <div><dt>Retirada</dt><dd>{{ $record->localUnit->name }} · {{ $record->pickup_location }}</dd></div>
    <div><dt>Unidades solicitadas</dt><dd>{{ $record->quantity }}</dd></div>
    <div><dt>Unidades entregues</dt><dd>{{ $record->delivered_quantity }}</dd></div>
    <div><dt>{{ $record->status === \App\Materials\OrderStatus::Cancelled ? 'Unidades canceladas' : 'Unidades pendentes' }}</dt>
        <dd>{{ $record->remaining() }}</dd></div>
</dl>
