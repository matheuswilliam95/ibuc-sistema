@extends('layouts.structure')
@section('structure-description', 'Escolha o grupo e o público que terão acesso ao material.')

@section('structure-content')
    <form method="POST" action="{{ route('library.store', $filters) }}" enctype="multipart/form-data" class="structure-form structure-page">
        @csrf
        <input type="hidden" name="upload_key" value="{{ old('upload_key', $uploadKey) }}">
        <article class="panel structure-create-page">
            <x-ui.form-header title="Material do acervo" icon="book" />
            @if($destinations !== [])
                <fieldset>
                    <x-ui.input name="title" label="Título do arquivo" :value="old('title')" maxlength="120" :error="$errors->first('title')" required />
                    <x-ui.select name="scope" label="Grupo que terá acesso" icon="users" :error="$errors->first('scope')" required>
                        <option value="">Selecione um grupo</option>
                        @foreach($destinations as $key => $destination)
                            <option value="{{ $key }}" @selected(old('scope', 'classroom:'.($filters['classroom'] ?? '')) === $key)>
                                {{ match (true) { $destination['classroom_id'] !== null => 'Turma', $destination['local_unit_id'] !== null => 'Núcleo', default => 'Regional' } }} · {{ $destination['label'] }}
                            </option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.select name="audience" label="Quem terá acesso" icon="users" :error="$errors->first('audience')" required>
                        @foreach(\App\Announcements\Audience::cases() as $audience)
                            <option value="{{ $audience->value }}" @selected(old('audience', 'community') === $audience->value)>{{ $audience->label() }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.input name="file" type="file" label="Arquivo" accept=".pdf,.png,.jpg,.jpeg"
                        hint="Até 10 MB. Envie PDF para qualquer grupo disponível. PNG e JPEG são aceitos para famílias e colaboradores de uma turma."
                        :error="$errors->first('file')" required />
                </fieldset>
            @else
                <p>Nenhum grupo disponível para envio neste contexto.</p>
            @endif
        </article>
        <div class="structure-create-page account-actions">
            @if($destinations !== [])
                <x-ui.button type="submit" icon="check">Adicionar ao acervo</x-ui.button>
            @endif
            <x-ui.button :href="route('library.index', $filters)" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
        </div>
    </form>
@endsection
