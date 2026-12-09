@extends('layouts.structure')
@section('structure-description', 'Envie um material fictício para uma turma do seu contexto.')

@section('structure-content')
    <form method="POST" action="{{ route('library.store', $filters) }}" enctype="multipart/form-data" class="structure-form structure-page">
        @csrf
        <input type="hidden" name="upload_key" value="{{ old('upload_key', $uploadKey) }}">
        <article class="panel structure-create-page">
            <x-ui.form-header title="Material da turma" icon="book" />
            @if($classrooms->isNotEmpty())
                <fieldset>
                    <x-ui.input name="title" label="Título do arquivo" :value="old('title')" maxlength="120" :error="$errors->first('title')" required />
                    <x-ui.select name="classroom_id" label="Turma que terá acesso" icon="users" :error="$errors->first('classroom_id')" required>
                        <option value="">Selecione uma turma</option>
                        @foreach($classrooms as $classroom)
                            <option value="{{ $classroom->id }}" @selected((int) old('classroom_id', $filters['classroom'] ?? 0) === $classroom->id)>
                                {{ $classroom->name }} · {{ $classroom->localUnit->name }}
                            </option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.input name="file" type="file" label="Arquivo" accept=".pdf,.png,.jpg,.jpeg" hint="PDF, PNG ou JPEG de até 10 MB."
                        :error="$errors->first('file')" required />
                </fieldset>
            @else
                <p>Nenhuma turma disponível para envio neste contexto.</p>
            @endif
        </article>
        <div class="structure-create-page account-actions">
            @if($classrooms->isNotEmpty())
                <x-ui.button type="submit" icon="check">Adicionar ao acervo</x-ui.button>
            @endif
            <x-ui.button :href="route('library.index', $filters)" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
        </div>
    </form>
@endsection
