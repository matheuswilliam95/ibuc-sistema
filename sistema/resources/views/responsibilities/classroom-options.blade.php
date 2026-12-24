<div class="responsibility-choices" id="classrooms">
    @if($errors->has('classrooms') || $errors->has('classrooms.*'))
        <x-ui.alert tone="danger" title="Confira a lotação">{{ $errors->first('classrooms') ?: $errors->first('classrooms.*') }}</x-ui.alert>
    @endif
    @foreach($classrooms as $classroom)
        <label class="responsibility-choice" data-responsibility-class="{{ $classroom->level_id }}">
            <input type="checkbox" name="classrooms[]" value="{{ $classroom->id }}"
                @checked(in_array((string) $classroom->id, array_map('strval', (array) $selected), true)) />
            <span>{{ $classroom->name }} <small>{{ $classroom->level->displayName() }} · {{ $classroom->offering->name }}</small></span>
        </label>
    @endforeach
    <p class="structure-record-code" data-responsibility-no-classrooms @if($classrooms->isNotEmpty()) hidden @endif>Nenhuma turma disponível para esta seleção. A lotação pode ser indicada depois.</p>
</div>
