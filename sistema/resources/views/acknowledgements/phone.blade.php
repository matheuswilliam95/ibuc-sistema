@extends('layouts.structure')
@section('structure-description', $selected['label'])

@section('structure-content')
    @if($current)
    <form class="panel structure-create-page structure-form" method="POST"
        action="{{ route('announcements.acknowledgements.phone.store', ['obligation' => $record->id] + $filters) }}">
        @csrf
        <input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">
        <x-ui.form-header title="Registrar retorno" icon="phone" />
        <fieldset>
            <h2>{{ $record->subjectName() }}</h2>
            <p>{{ $record->version->title }} · Versão {{ $record->version->number }}</p>
            @if($contacts->isNotEmpty())
                <x-ui.select name="contact" label="Pessoa contatada" icon="users" :error="$errors->first('contact')" required>
                    <option value="">Selecione a pessoa</option>
                    @foreach($contacts as $contact)
                        <option value="{{ $contact->id }}" @selected((string) old('contact') === (string) $contact->id)>
                            {{ $contact->delivery->user->name }}
                        </option>
                    @endforeach
                </x-ui.select>
                <x-ui.select name="outcome" label="Resultado do contato" icon="message" :error="$errors->first('outcome')" required>
                    <option value="">Selecione o resultado</option>
                    @foreach(\App\Announcements\PhoneOutcome::cases() as $outcome)
                        <option value="{{ $outcome->value }}" @selected(old('outcome') === $outcome->value)>{{ $outcome->label() }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.alert tone="info" title="Registro de atendimento">A confirmação de ciência é feita no aplicativo.</x-ui.alert>
                <div class="account-actions"><x-ui.button type="submit" icon="check">Salvar retorno</x-ui.button></div>
            @else
                <p>Nenhum contato vinculado a esta entrega está disponível neste escopo.</p>
            @endif
        </fieldset>
    </form>
    @endif

    <section class="panel structure-record structure-create-page">
        <x-ui.form-header title="Histórico de retornos" icon="clock" />
        @unless($current)
            <p>{{ $record->subjectName() }} · {{ $record->version->title }} · Versão {{ $record->version->number }}</p>
        @endunless
        @forelse($history as $call)
            <dl class="structure-details">
                <div><dt>Resultado</dt><dd>{{ $call->outcome->label() }}</dd></div>
                <div><dt>Pessoa contatada</dt><dd>{{ $call->participant->delivery->user->name }}</dd></div>
                <div><dt>Registro de {{ $call->operator->name }}</dt><dd>{{ $call->recorded_at->setTimezone($region->timezone)->format('d/m/Y \à\s H:i') }}</dd></div>
            </dl>
        @empty
            <p>Nenhum retorno registrado neste escopo.</p>
        @endforelse
        @include('enrollment.partials.pagination', ['pages' => $history])
    </section>
    <div class="structure-create-page">
        <x-ui.button :href="route('announcements.acknowledgements.show', ['obligation' => $record->id] + $filters)"
            variant="secondary" icon="arrow-left">Voltar à ciência</x-ui.button>
    </div>
@endsection
