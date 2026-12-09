@extends('layouts.structure')
@section('structure-description', $selected['label'])

@section('structure-content')
    <section class="panel structure-record structure-create-page">
        <x-ui.form-header :title="$record->version->title" icon="check" />
        <div class="structure-record-actions">
            <x-ui.badge :tone="$record->confirmation ? 'success' : 'warning'" dot>{{ $record->confirmation ? 'Confirmada' : 'Pendente' }}</x-ui.badge>
            <x-ui.badge>Versão {{ $record->version->number }}</x-ui.badge>
            @if(!$current)<x-ui.badge>Versão anterior</x-ui.badge>@endif
        </div>
        <h2>{{ $record->subjectName() }}</h2>
        @if($receipts->isNotEmpty())
            <dl class="structure-details">
                @foreach($receipts as $receipt)
                    <div>
                        <dt>Confirmada no aplicativo por {{ $receipt->actor->name }}</dt>
                        <dd>{{ $receipt->confirmed_at->setTimezone($region->timezone)->format('d/m/Y \à\s H:i') }}</dd>
                    </div>
                @endforeach
            </dl>
        @elseif($record->confirmation)
            <p>Ciência registrada no aplicativo em {{ $record->confirmation->confirmed_at->setTimezone($region->timezone)->format('d/m/Y \à\s H:i') }}.</p>
        @elseif($current && !$canRemind)
            <p>Nenhum destinatário deste escopo pode confirmar no aplicativo neste momento.</p>
        @endif
        @if($lastReminder)
            <p>Último lembrete em {{ $lastReminder->sent_at->setTimezone($region->timezone)->format('d/m/Y \à\s H:i') }}.</p>
        @endif
        <div class="account-actions">
            @if($canRemind)
                <form method="POST" action="{{ route('announcements.acknowledgements.remind', ['obligation' => $record->id] + $filters) }}">
                    @csrf
                    <input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <x-ui.button type="submit" icon="bell">Enviar lembrete</x-ui.button>
                </form>
            @endif
            <x-ui.button :href="route('announcements.acknowledgements.phone', ['obligation' => $record->id] + $filters)" variant="secondary" icon="phone">Retorno por telefone</x-ui.button>
        </div>
    </section>
    <div class="structure-create-page">
        <x-ui.button :href="route('announcements.acknowledgements.index', $filters)" variant="secondary" icon="arrow-left">Voltar ao acompanhamento</x-ui.button>
    </div>
@endsection
