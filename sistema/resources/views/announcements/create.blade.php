@extends('layouts.structure')
@section('structure-description', isset($revision) ? 'Prepare uma nova versão e confira o público antes de republicar.' : 'Escreva o aviso e escolha quem poderá recebê-lo.')

@section('structure-content')
    @php($back = isset($revision) ? route('announcements.published.show', ['announcement' => $revision['announcement']] + $filters) : route('announcements.index', $filters))
    <form class="structure-page structure-form" method="POST" action="{{ isset($revision) ? route('announcements.revise.review', ['announcement' => $revision['announcement'], 'version' => $revision['number']] + $filters) : route('announcements.review', $filters) }}">
        @csrf
        <article class="panel structure-create-page">
            <x-ui.form-header title="Mensagem do aviso" icon="message" />
            <fieldset id="revision">
                @php($title = old('title', $fields['title'] ?? ''))
                @php($message = old('body', $fields['body'] ?? ''))
                <x-ui.input name="title" label="Título" maxlength="140" :value="is_string($title) ? $title : ''"
                    :error="$errors->first('title')" required />
                <x-ui.textarea name="body" label="Mensagem" maxlength="4000"
                    :error="$errors->first('body')" required>{{ is_string($message) ? $message : '' }}</x-ui.textarea>
                <x-ui.select name="priority" label="Importância" icon="bell" :error="$errors->first('priority')" required>
                    @foreach(\App\Announcements\Priority::cases() as $priority)
                        <option value="{{ $priority->value }}" @selected(old('priority', $fields['priority'] ?? 'info') === $priority->value)>{{ $priority->label() }}</option>
                    @endforeach
                </x-ui.select>
                <input type="hidden" name="requires_acknowledgement" value="0">
                <x-ui.switch id="requires_acknowledgement" name="requires_acknowledgement" label="Solicitar confirmação de ciência" value="1"
                    hint="Cada filho ou colaborador terá sua própria confirmação."
                    :checked="($keepAcknowledgement ?? false) || (bool) old('requires_acknowledgement', $fields['requires_acknowledgement'] ?? false)"
                    :disabled="$keepAcknowledgement ?? false" />
                @if($keepAcknowledgement ?? false)
                    <p class="field__message">A nova versão exigirá outra confirmação de ciência.</p>
                @endif
                @error('requires_acknowledgement')<p class="field__message field__message--error">{{ $message }}</p>@enderror
            </fieldset>
        </article>
        <article class="panel structure-create-page">
            <x-ui.form-header title="Público do aviso" icon="users" />
            <fieldset>
                <x-ui.select name="audience" label="Quem vai receber" icon="users" :error="$errors->first('audience')" required>
                    @foreach(\App\Announcements\Audience::cases() as $audience)
                        <option value="{{ $audience->value }}" @selected(old('audience', $fields['audience'] ?? 'community') === $audience->value)>{{ $audience->label() }}</option>
                    @endforeach
                </x-ui.select>
                @php($chosen = (array) old('targets', $fields['targets'] ?? []))
                @php($targetError = $errors->first('targets') ?: $errors->first('targets.*'))
                <fieldset id="targets" tabindex="-1" @if($targetError) aria-describedby="targets-message" @endif>
                    <legend class="field__label">Onde o aviso será entregue</legend>
                    <div class="announcement-choices">
                        @foreach($options as $key => $target)
                            <label class="announcement-choice">
                                <input type="checkbox" name="targets[]" value="{{ $key }}" @checked(in_array($key, $chosen, true))>
                                <span>{{ $target['label'] }}</span>
                            </label>
                        @endforeach
                    </div>
                    @if($targetError)<p id="targets-message" class="field__message field__message--error">{{ $targetError }}</p>@endif
                </fieldset>
            </fieldset>
        </article>
        <div class="structure-create-page account-actions">
            <x-ui.button type="submit" icon="eye">Ver prévia</x-ui.button>
            <x-ui.button :href="$back" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
        </div>
    </form>
@endsection
