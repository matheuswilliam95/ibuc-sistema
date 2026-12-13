@extends('layouts.structure', ['showRegionalSelection' => false, 'focusRegionalSelection' => true, 'isStructureForm' => true])
@section('structure-description', $unit->name.' · '.$region->name)

@section('structure-content')
    <form method="POST" action="{{ route('waitlist.settings.update', $unitRoute) }}" class="structure-form structure-create-record">
        @csrf
        @method('PATCH')
        <section class="panel">
            <x-ui.form-header title="Aviso de privacidade" icon="lock" />
            <fieldset>
                <p class="structure-form-hint">A instituição, o canal de contato e o prazo de guarda aparecem no formulário das famílias.</p>
                <x-ui.input name="controller_name" label="Identificação da instituição responsável" icon="building"
                    maxlength="160" hint="Informe o nome oficial e o CNPJ, se houver."
                    :value="old('controller_name', $list->controller_name)" :error="$errors->first('controller_name')" />
                <x-ui.input type="email" name="privacy_email" label="E-mail do núcleo para pedidos sobre os dados" maxlength="254"
                    :value="old('privacy_email', $list->privacy_email)" :error="$errors->first('privacy_email')" />
                <x-ui.input type="number" name="retention_days" label="Prazo de guarda em dias" min="1" max="365" icon="calendar"
                    :value="old('retention_days', $list->retention_days)" :error="$errors->first('retention_days')" required />
                <label class="representation-choice" for="authorized">
                    <input type="checkbox" id="authorized" name="authorized" value="1" @checked(old('authorized'))
                        @if($errors->has('authorized')) aria-invalid="true" aria-describedby="waitlist-authorization-error" @endif>
                    <span>A direção autorizou esta coleta e confirmou os dados deste aviso.</span>
                </label>
                @if($errors->has('authorized'))
                    <p id="waitlist-authorization-error" class="field__message field__message--error">{{ $errors->first('authorized') }}</p>
                @endif
            </fieldset>
        </section>
        <div class="structure-record-actions">
            @unless($list->is_open)
                <x-ui.button type="submit" name="operation" value="save" variant="secondary" icon="link">Salvar link fechado</x-ui.button>
            @endunless
            <x-ui.button type="submit" name="operation" value="open" icon="check">{{ $list->is_open ? 'Atualizar aviso e manter aberto' : 'Abrir inscrições' }}</x-ui.button>
            <x-ui.button :href="route('waitlist.index', $unitRoute)" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
        </div>
    </form>
@endsection
