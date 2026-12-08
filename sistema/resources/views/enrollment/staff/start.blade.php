@extends('layouts.structure')
@section('structure-description', $offering->name.' · '.$offering->module->name)

@section('structure-content')
    <article class="panel structure-create-page">
        <x-ui.form-header title="Início efetivo" icon="calendar" />
        @if($offering->actual_started_at)
            <div class="structure-record">
                <p>Início registrado em {{ $offering->actual_started_at->setTimezone($offering->timezone)->format('d/m/Y H:i') }}.</p>
                <div><x-ui.button :href="route('enrollment.staff.offerings', $filters)" variant="secondary" icon="arrow-left">Voltar às ofertas</x-ui.button></div>
            </div>
        @else
            <form method="POST" action="{{ route('enrollment.staff.start', ['offering' => $offering->id] + $filters) }}" class="structure-form">
                @csrf
                <fieldset>
                    <p>Após o início, solicitações de matrícula para esta oferta seguirão para a fila de espera.</p>
                    <x-ui.switch name="confirmed" id="confirmed" value="1" label="Confirmo que o módulo começou" :checked="(bool) old('confirmed')"
                        :aria-invalid="$errors->has('confirmed') ? 'true' : null" :aria-describedby="$errors->has('confirmed') ? 'confirmed-error' : null" required />
                    @error('confirmed')<p id="confirmed-error" class="field__message field__message--error">{{ $message }}</p>@enderror
                    <div class="account-actions">
                        <x-ui.button type="submit" icon="check">Registrar início agora</x-ui.button>
                        <x-ui.button :href="route('enrollment.staff.offerings', $filters)" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
                    </div>
                </fieldset>
            </form>
        @endif
    </article>
@endsection
