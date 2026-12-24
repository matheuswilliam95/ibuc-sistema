@extends('layouts.structure', ['showRegionalSelection' => false, 'focusRegionalSelection' => true])
@section('structure-description', $unit->name.' · '.$region->name)

@section('structure-actions')
    <x-ui.button :href="route('waitlist.queue', $listRoute)" variant="secondary" icon="arrow-left">Voltar à fila</x-ui.button>
    @if($entry->enrollment)
        <x-ui.button :href="route('enrollment.staff.memberships', ['region' => $region->id])" variant="secondary" icon="list">Ver matrículas</x-ui.button>
    @elseif($entry->prepared_classroom_id)
        <x-ui.button :href="route('waitlist.entries.signature.form', ['entry' => $entry->id] + $listRoute)" icon="check">Registrar assinatura</x-ui.button>
    @else
        <x-ui.button :href="route('waitlist.entries.enroll.form', ['entry' => $entry->id] + $listRoute)" icon="users">Preparar matrícula</x-ui.button>
    @endif
@endsection

@section('structure-content')
    @php
        $recordedSex = $details['child_sex'] ?? '';
        $sexLabels = \App\Models\UnitWaitlistEntry::SEXES + ['other' => 'Outro'];
    @endphp
    <section class="panel structure-record">
        <x-ui.form-header :title="$details['child_name']" icon="user" />
        <dl class="structure-details structure-record-details">
            <div><dt>Data de nascimento</dt><dd>{{ \Illuminate\Support\Carbon::parse($details['birth_date'])->format('d/m/Y') }}</dd></div>
            <div><dt>Sexo</dt><dd>{{ $sexLabels[$recordedSex] ?? 'Não informado' }}</dd></div>
            <div><dt>Responsável informado</dt><dd>{{ $details['guardian_name'] }} · {{ \App\Models\UnitWaitlistEntry::RELATIONSHIPS[$details['guardian_relationship']] }}</dd></div>
            <div><dt>Telefone principal</dt><dd>{{ $details['guardian_phone'] }}</dd></div>
            <div><dt>Segundo telefone</dt><dd>{{ $details['guardian_additional_phone'] ?? 'Não informado' }}</dd></div>
            <div><dt>E-mail</dt><dd>{{ $details['guardian_email'] ?? 'Não informado' }}</dd></div>
            <div><dt>Endereço residencial</dt><dd>{{ $details['address'] ?? 'Não informado' }}</dd></div>
            <div><dt>Recebida em</dt><dd>{{ $entry->created_at->setTimezone($region->timezone)->format('d/m/Y H:i') }}</dd></div>
            <div><dt>Contato com a família</dt><dd>{{ $entry->contacted_at?->setTimezone($region->timezone)->format('d/m/Y H:i') ?? 'Aguardando contato' }}</dd></div>
            @if($entry->enrollment)
                <div><dt>Matrícula</dt><dd>{{ $entry->enrollment->classroom->name }} · Assinatura registrada</dd></div>
                <div><dt>Conferida em</dt><dd>{{ $entry->enrollment->approved_at->setTimezone($region->timezone)->format('d/m/Y H:i') }}</dd></div>
            @elseif($entry->preparedClassroom)
                <div><dt>Turma escolhida</dt><dd>{{ $entry->preparedClassroom->name }} · Aguardando assinatura</dd></div>
            @endif
            <div><dt>Prazo de guarda até</dt><dd>{{ $entry->expires_at->setTimezone($region->timezone)->format('d/m/Y H:i') }}</dd></div>
        </dl>
    </section>

    @foreach(['health' => ['saude', 'Alergias ou condições de saúde', 'heart'], 'denomination' => ['denominacao', 'Igreja ou denominação', 'building']] as $key => [$purpose, $heading, $icon])
        @if(isset($details[$key]))
            <section class="panel structure-record">
                <x-ui.form-header :title="$heading" :icon="$icon" />
                <p>{{ $details[$key]['value'] }}</p>
                <details>
                    <summary>Registrar revogação</summary>
                    <p>Com a revogação da família, os dados desta seção são removidos. A posição da solicitação na lista é preservada.</p>
                    <form method="POST" action="{{ route('waitlist.entries.consent.withdraw', ['entry' => $entry->id, 'purpose' => $purpose] + $listRoute) }}">
                        @csrf
                        @method('DELETE')
                        <x-ui.button type="submit" variant="danger">Confirmar revogação</x-ui.button>
                    </form>
                </details>
            </section>
        @endif
    @endforeach
@endsection
