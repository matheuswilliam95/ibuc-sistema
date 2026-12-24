@extends('layouts.structure', ['showRegionalSelection' => false, 'isStructureForm' => true])
@section('structure-description', 'Escolha a turma para preparar a matrícula no '.$unit->name.'.')

@section('structure-actions')
    <x-ui.button :href="route('waitlist.entries.show', ['entry' => $entry->id] + $listRoute)" variant="secondary" icon="arrow-left">Voltar à solicitação</x-ui.button>
@endsection

@section('structure-content')
    <article class="panel structure-record">
        <x-ui.form-header :title="$details['child_name']" icon="user" />
        <dl class="structure-details structure-record-details">
            <div><dt>Nascimento</dt><dd>{{ \Illuminate\Support\Carbon::parse($details['birth_date'])->format('d/m/Y') }}</dd></div>
            <div><dt>Responsável informado</dt><dd>{{ $details['guardian_name'] }}</dd></div>
            <div><dt>Telefone principal</dt><dd>{{ $details['guardian_phone'] }}</dd></div>
        </dl>
    </article>

    <article class="panel structure-create-page">
        <x-ui.form-header title="Turma e cadastro do aluno" icon="users" />
        @if($classrooms->isNotEmpty())
            <form method="POST" action="{{ route('waitlist.entries.prepare', ['entry' => $entry->id] + $listRoute) }}" class="structure-form">
                @csrf
                <fieldset>
                    <x-ui.select name="classroom_id" label="Turma" icon="users" :error="$errors->first('classroom_id')" required>
                        <option value="">Selecione a turma</option>
                        @foreach($classrooms as $classroom)
                            <option value="{{ $classroom->id }}" @selected((int) old('classroom_id', $entry->prepared_classroom_id) === $classroom->id)>
                                {{ $classroom->name }} · {{ $classroom->level->name }} · {{ $classroom->offering->name }}
                            </option>
                        @endforeach
                    </x-ui.select>
                    @if($matches->isNotEmpty())
                        @php($chosenPerson = (string) old('person_id', $entry->prepared_person_id ?? ($entry->prepared_new_person ? 0 : '')))
                        <x-ui.select name="person_id" label="Cadastro do aluno" icon="user" :error="$errors->first('person_id')"
                            hint="O núcleo já tem cadastro com este nome e nascimento. Confira se é a mesma pessoa." required>
                            <option value="">Selecione o cadastro</option>
                            @foreach($matches as $match)
                                <option value="{{ $match->id }}" @selected($chosenPerson === (string) $match->id)>{{ $match->name }} · {{ $match->reference }}</option>
                            @endforeach
                            <option value="0" @selected($chosenPerson === '0')>Cadastrar outro aluno com o mesmo nome</option>
                        </x-ui.select>
                    @endif
                    <p>A vaga será conferida quando a Secretaria registrar o documento assinado.</p>
                    <div class="account-actions">
                        <x-ui.button type="submit" icon="check">Salvar preparação</x-ui.button>
                        <x-ui.button type="submit" name="next" value="sheet" variant="secondary" icon="book">Salvar e abrir ficha para impressão</x-ui.button>
                    </div>
                </fieldset>
            </form>
        @else
            <div class="structure-record"><p>A preparação fica disponível quando o núcleo tem uma turma com oferta aberta para matrícula.</p></div>
        @endif
    </article>
@endsection
