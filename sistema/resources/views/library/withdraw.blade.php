@extends('layouts.structure')
@section('structure-description', $material->classroom->name.' · '.$material->classroom->localUnit->name)

@section('structure-content')
    <form method="POST" action="{{ route('library.withdraw', ['file' => $material->public_id] + $filters) }}" class="structure-form structure-page">
        @csrf
        <article class="panel structure-record structure-create-page">
            <x-ui.form-header :title="$material->title" icon="lock" />
            <p>Ao confirmar, o arquivo sai da lista da turma e os links de download já emitidos perdem o acesso.</p>
        </article>
        <div class="structure-create-page account-actions">
            <x-ui.button type="submit" variant="danger" icon="lock">Confirmar retirada</x-ui.button>
            <x-ui.button :href="route('library.show', ['file' => $material->public_id] + $filters)" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
        </div>
    </form>
@endsection
