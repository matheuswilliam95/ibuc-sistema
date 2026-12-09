@foreach($classrooms as $classroom)
    <option value="{{ $classroom->id }}" @selected((string) $selectedClassroom === (string) $classroom->id)>
        {{ $classroom->name }} · {{ $classroom->localUnit->name }} · {{ $classroom->offering->name }}
    </option>
@endforeach
