@extends('layouts.structure', ['isStructureForm' => true])
@section('structure-description', $unit->name.' · '.$region->name)

@section('structure-content')
    <form method="POST" action="{{ route('responsibilities.store', $boardRoute + $teamOrigin) }}" class="structure-form structure-page" data-responsibility-form>
        @csrf
        <input type="hidden" name="request_key" value="{{ old('request_key', $requestKey) }}">
        @if($previous)
            <input type="hidden" name="previous_id" value="{{ $previous->id }}">
        @endif
        <article class="panel structure-create-page">
            <x-ui.form-header title="Área e composição" icon="users" />
            <fieldset>
                <x-ui.select name="area" label="Área do núcleo" icon="building" data-responsibility-area :error="$errors->first('area')" required>
                    <option value="">Selecione a área</option>
                    @foreach($managementAreas as $area)
                        <option value="{{ $area->value }}" data-uses-level="{{ (int) ($area === \App\Organization\ResponsibilityArea::Teachers) }}"
                            data-uses-classes="{{ (int) $area->usesClassrooms() }}"
                            @selected((int) old('area', $previous?->area->value ?? $boardFilters['area_filter'] ?? 0) === $area->value)>{{ $area->label() }}</option>
                    @endforeach
                </x-ui.select>
                <div data-responsibility-level>
                    <x-ui.select name="level_id" label="Nível de ensino" icon="book" :error="$errors->first('level_id')">
                        <option value="">Selecione o nível dos professores</option>
                        @foreach($levels as $level)
                            <option value="{{ $level->id }}" @selected((int) old('level_id', $previous?->level_id ?? ($teamOrigin ? ($boardFilters['level_filter'] ?? 0) : 0)) === $level->id)>{{ $level->displayName() }} · {{ $level->edition->name }} v{{ $level->edition->version }}</option>
                        @endforeach
                    </x-ui.select>
                </div>
                <x-ui.select name="member_count" label="Composição" icon="users" :error="$errors->first('member_count')" required>
                    <option value="1" @selected((int) old('member_count', 1) === 1)>Individual</option>
                    <option value="2" @selected((int) old('member_count', 1) === 2)>Casal</option>
                </x-ui.select>
            </fieldset>
        </article>

        @foreach([0, 1] as $position)
            <article class="panel structure-create-page" data-responsibility-member="{{ $position }}">
                <x-ui.form-header :title="$position === 0 ? 'Primeiro integrante' : 'Segundo integrante'" icon="user" />
                <fieldset data-member-fields>
                    <x-ui.select :name="'members['.$position.'][user_id]'" :id="'members-'.$position.'-user_id'" label="Colaborador cadastrado" icon="user"
                        data-member-account :error="$errors->first('members.'.$position.'.user_id')">
                        <option value="">Convidar pelo nome e e-mail</option>
                        @foreach($collaborators as $collaborator)
                            <option value="{{ $collaborator->id }}" @selected((int) old('members.'.$position.'.user_id', $position === 0 ? $memberId : null) === $collaborator->id)>{{ $collaborator->name }}</option>
                        @endforeach
                    </x-ui.select>
                    <div class="structure-form-row" data-member-invitation>
                        <x-ui.input :name="'members['.$position.'][name]'" :id="'members-'.$position.'-name'" label="Nome para o convite" icon="user"
                            :value="old('members.'.$position.'.name')" :error="$errors->first('members.'.$position.'.name')" maxlength="120" />
                        <x-ui.input :name="'members['.$position.'][email]'" :id="'members-'.$position.'-email'" label="E-mail do convite" type="email"
                            :value="old('members.'.$position.'.email')" :error="$errors->first('members.'.$position.'.email')" maxlength="254"
                            hint="A equipe de custódia entrega o código individual ao endereço informado." />
                    </div>
                </fieldset>
            </article>
        @endforeach

        <article class="panel structure-create-page" data-responsibility-classrooms>
            <x-ui.form-header title="Lotação em turmas" icon="book" />
            <fieldset>
                <legend class="sr-only">Turmas da designação</legend>
                <p>As turmas escolhidas serão atribuídas a cada integrante depois da aprovação.</p>
                @include('responsibilities.classroom-options', ['selected' => old('classrooms', [])])
            </fieldset>
        </article>

        <article class="panel structure-create-page">
            <x-ui.form-header title="Vigência" icon="calendar" />
            <fieldset>
                <p>Horários no fuso da regional {{ $region->name }}.</p>
                <div class="structure-form-row">
                    <x-ui.input name="starts_at" label="Início da designação" type="datetime-local" :value="old('starts_at', now()->setTimezone($region->timezone)->format('Y-m-d\TH:i'))"
                        :error="$errors->first('starts_at')" required />
                    <x-ui.input name="ends_at" label="Fim da designação" type="datetime-local" :value="old('ends_at')" :error="$errors->first('ends_at')" optional />
                </div>
            </fieldset>
        </article>
        <div class="structure-record-actions structure-create-page">
            <x-ui.button type="submit" icon="check">Registrar designação</x-ui.button>
            <x-ui.button :href="$teamBack ?? route('responsibilities.index', $boardRoute)" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
        </div>
    </form>
@endsection
