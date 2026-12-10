@extends('layouts.structure')
@section('structure-description', $date->title())

@php
    $decisionRoute = $routeKeys + ($subject ? ['subject' => $subject] : []);
    $back = $subject ? route('calendar.minutes.show', $decisionRoute + $filters) : route('calendar.minutes.index', $routeKeys + $filters);
    $selected = $errors->any() ? old('participants', []) : $members->whereIn('user_id', $assigned)->pluck('id')->all();
    $titleValue = old('title', $base?->title);
    $bodyValue = old('body', $base?->body);
@endphp

@section('structure-content')
    <form class="panel structure-create-page structure-form" method="POST"
        action="{{ route($subject ? 'calendar.minutes.revise' : 'calendar.minutes.store', $decisionRoute + $filters) }}">
        @csrf
        <input type="hidden" name="request_key" value="{{ is_string(old('request_key')) ? old('request_key') : (string) \Illuminate\Support\Str::uuid() }}">
        @if($base)<input type="hidden" name="version" value="{{ $base->number }}">@endif
        <x-ui.form-header :title="$base ? 'Revisão da decisão' : 'Decisão da reunião'" icon="book" />
        <fieldset>
            <x-ui.input name="title" label="Assunto" icon="book" :value="is_string($titleValue) ? $titleValue : ''"
                maxlength="140" :error="$errors->first('title')" required />
            <x-ui.textarea name="body" label="Decisão" icon="text" rows="5" maxlength="4000"
                :error="$errors->first('body')" hint="Registre o que foi decidido e os encaminhamentos para a equipe."
                required>{{ is_string($bodyValue) ? $bodyValue : '' }}</x-ui.textarea>
            @if($base)
                <x-ui.alert tone="info" title="Nova versão da decisão">Os colaboradores selecionados recebem uma nova solicitação de ciência.</x-ui.alert>
            @endif
            <fieldset id="participants" @if($errors->has('participants') || $errors->has('participants.*')) aria-describedby="participants-error" @endif>
                <legend class="field__label">Quem precisa confirmar ciência</legend>
                @if($errors->has('participants') || $errors->has('participants.*'))
                    <p class="field__message field__message--error" id="participants-error">{{ $errors->first('participants') ?: $errors->first('participants.*') }}</p>
                @endif
                @forelse($members as $member)
                    <label class="checkbox-label">
                        <input type="checkbox" name="participants[]" value="{{ $member->id }}"
                            @checked(is_array($selected) && in_array($member->id, $selected))>
                        <span class="field__label">{{ $member->user->name }}</span>
                    </label>
                @empty
                    <p>Nenhum convocado ou inscrito tem uma atribuição elegível para receber esta decisão.</p>
                @endforelse
            </fieldset>
            <div class="account-actions">
                @if($members->isNotEmpty())<x-ui.button type="submit" icon="check">{{ $base ? 'Publicar nova versão' : 'Publicar decisão' }}</x-ui.button>@endif
                <x-ui.button :href="$back" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
            </div>
        </fieldset>
    </form>
@endsection
