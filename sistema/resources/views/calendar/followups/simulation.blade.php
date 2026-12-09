@extends('layouts.structure')
@section('structure-description', 'Compare as opções de contagem antes da decisão pedagógica D05.')

@section('structure-actions')
    <x-ui.button :href="route('calendar.followups.index', $filters)" variant="secondary" icon="arrow-left">Voltar às tarefas</x-ui.button>
@endsection

@section('structure-content')
    <x-ui.alert tone="info" title="{{ \App\Attendance\AbsenceRulePreview::VERSION }}">
        A simulação usa lições e marcações fictícias. As escolhas valem para esta consulta. Alertas automáticos aguardam a validação da D05.
    </x-ui.alert>
    <form method="GET" action="{{ route('calendar.followups.simulation') }}" class="panel structure-form structure-create-page">
        @foreach($filters as $field => $value)
            <input type="hidden" name="{{ $field }}" value="{{ $value }}">
        @endforeach
        <x-ui.form-header title="Regras da simulação" icon="sliders" />
        <fieldset>
            <x-ui.select name="scenario" label="Cenário fictício" icon="book">
                @foreach(\App\Attendance\AbsenceRulePreview::SCENARIOS as $key => $label)
                    <option value="{{ $key }}" @selected($fields['scenario'] === $key)>{{ $label }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.select name="period" label="Período de contagem" icon="calendar">
                <option value="module" @selected($fields['period'] === 'module')>Acumulado do módulo</option>
                <option value="block" @selected($fields['period'] === 'block')>Blocos de seis lições</option>
            </x-ui.select>
            <x-ui.select name="alert_excused" label="Contar justificadas para o alerta?" icon="bell">
                <option value="0" @selected(!$fields['alert_excused'])>Não</option>
                <option value="1" @selected($fields['alert_excused'])>Sim</option>
            </x-ui.select>
            <x-ui.select name="review_excused" label="Contar justificadas para a revisão?" icon="check">
                <option value="0" @selected(!$fields['review_excused'])>Não</option>
                <option value="1" @selected($fields['review_excused'])>Sim</option>
            </x-ui.select>
            <div><x-ui.button type="submit" icon="check">Simular regra</x-ui.button></div>
        </fieldset>
    </form>
    <section class="panel structure-record structure-create-page">
        <x-ui.form-header title="Alerta à coordenação" icon="bell" />
        @forelse($results['alerts'] as $start => $number)
            <p>Lição {{ $number }} · Limiar de 3 faltas atingido no período iniciado na lição {{ $start }}.</p>
        @empty
            <p>Nenhum alerta apurado no cenário.</p>
        @endforelse
    </section>
    <div class="structure-records">
        @foreach($results['checkpoints'] as $checkpoint)
            <section class="panel structure-record">
                <h2>Revisão na lição {{ $checkpoint['number'] }}{{ $checkpoint['final'] ? ' · Final' : '' }}</h2>
                <p>Período da lição {{ $checkpoint['start'] }} à {{ $checkpoint['number'] }}</p>
                <div>
                    @if($checkpoint['pending'])
                        <x-ui.badge tone="warning" dot>Apuração pendente</x-ui.badge>
                    @elseif($checkpoint['review'])
                        <x-ui.badge tone="warning" dot>Revisar para intensivão</x-ui.badge>
                    @else
                        <x-ui.badge tone="neutral" dot>Sem indicação de revisão</x-ui.badge>
                    @endif
                </div>
                <dl class="structure-details">
                    <div><dt>Sem justificativa</dt><dd>{{ $checkpoint['absent'] }}</dd></div>
                    <div><dt>Justificadas</dt><dd>{{ $checkpoint['excused'] }}</dd></div>
                    <div><dt>Chamadas pendentes</dt><dd>{{ $checkpoint['pending'] }}</dd></div>
                    <div><dt>Contáveis para alerta</dt><dd>{{ $checkpoint['alertCount'] }}</dd></div>
                    <div><dt>Contáveis para revisão</dt><dd>{{ $checkpoint['reviewCount'] }}</dd></div>
                </dl>
            </section>
        @endforeach
    </div>
@endsection
