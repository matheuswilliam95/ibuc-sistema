@extends('layouts.structure')
@section('structure-description', 'Publique orientações para uma das suas turmas.')

@section('structure-content')
    <form class="panel structure-create-page structure-form" method="POST" action="{{ route('topics.store', $filters) }}">
        @csrf
        <input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">
        <x-ui.form-header title="Publicação para a turma" icon="message" />
        <fieldset>
            <x-ui.select name="classroom_id" label="Turma" :error="$errors->first('classroom_id')" required>
                <option value="">Selecione a turma</option>
                @include('topics.partials.classroom-options', ['selectedClassroom' => old('classroom_id', $filters['classroom'] ?? ($classrooms->count() === 1 ? $classrooms->first()->id : null))])
            </x-ui.select>
            <x-ui.input name="topic_title" label="Título" icon="text" maxlength="140" :error="$errors->first('topic_title')" required />
            <x-ui.textarea name="topic_body" label="Mensagem para a turma" icon="message" maxlength="4000" rows="5"
                hint="Os responsáveis e a equipe autorizados da turma poderão ler esta mensagem. Use apenas dados fictícios."
                :error="$errors->first('topic_body')" required />
            <div class="account-actions">
                <x-ui.button type="submit" icon="check">Publicar tópico</x-ui.button>
                <x-ui.button :href="route('topics.index', $filters)" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
            </div>
        </fieldset>
    </form>
@endsection
