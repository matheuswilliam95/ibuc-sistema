@extends('layouts.structure')
@section('structure-description', 'Escolha a turma e o módulo para encaminhar à secretaria.')

@section('structure-content')
    <article class="panel structure-create-page">
        <x-ui.form-header title="Turma e módulo" icon="users" />
        @if($classrooms->isEmpty())
            <p>Seu núcleo ainda está preparando as próximas ofertas de demonstração.</p>
        @else
            <form method="POST" action="{{ route('enrollment.family.store') }}" class="structure-form">
                @csrf
                <fieldset>
                    <x-ui.select name="classroom_id" label="Turma e oferta" icon="users" :error="$errors->first('classroom_id')"
                        hint="Ofertas em andamento recebem solicitações na fila de espera." required>
                        <option value="">Selecione a turma</option>
                        @foreach($classrooms->groupBy('offering.module.name') as $module => $options)
                            <optgroup label="{{ $module }}">
                                @foreach($options as $classroom)
                                    <option value="{{ $classroom->id }}" @selected((int) old('classroom_id') === $classroom->id)>
                                        {{ $classroom->name }} · {{ $classroom->offering->name }}{{ $classroom->offering->enrollmentWaitingReason(now()) === 'started' ? ' (fila de espera)' : '' }}
                                    </option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </x-ui.select>
                    <div class="account-actions">
                        <x-ui.button type="submit" icon="arrow-right">Enviar solicitação</x-ui.button>
                        <x-ui.button :href="route('enrollment.family.index')" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
                    </div>
                </fieldset>
            </form>
        @endif
        @if($classrooms->isEmpty())
            <x-ui.button :href="route('enrollment.family.index')" variant="secondary" icon="arrow-left">Voltar às solicitações</x-ui.button>
        @endif
    </article>
@endsection
