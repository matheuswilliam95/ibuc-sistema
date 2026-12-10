@extends('layouts.structure')
@section('structure-description', $date->title())

@section('structure-content')
    <form class="panel structure-create-page structure-form" method="POST" action="{{ route('calendar.staff.attendance.save', $routeKeys + $filters) }}">
        @csrf
        <x-ui.form-header title="Presença por colaborador" icon="list" />
        <fieldset>
            @include('calendar.attendance.date')
            @if($members->hasPages())<p>Salve as marcações desta página antes de avançar.</p>@endif
            @forelse($members as $member)
                @php($field = 'rows.'.$member->id.'.status')
                <input type="hidden" name="rows[{{ $member->id }}][version]" value="{{ $member->version }}">
                <x-ui.select :id="$field" :name="'rows['.$member->id.'][status]'" :label="$member->user->name"
                    icon="check" :error="$errors->first($field)" required>
                    @foreach(\App\Attendance\AttendanceStatus::cases() as $state)
                        @if($state !== \App\Attendance\AttendanceStatus::Unmarked || $member->version === 0)
                            <option value="{{ $state->value }}" @selected(old($field, $member->status->value) === $state->value)>{{ $state->label() }}</option>
                        @endif
                    @endforeach
                </x-ui.select>
            @empty
                <p>Nenhum convocado ou inscrito tinha atribuição vigente no início desta ocorrência.</p>
            @endforelse
            <div class="account-actions">
                @if($members->isNotEmpty())<x-ui.button type="submit" icon="check">Salvar presenças</x-ui.button>@endif
                <x-ui.button :href="route('calendar.staff.index', $routeKeys + $filters)" variant="secondary" icon="arrow-left">Voltar à equipe</x-ui.button>
            </div>
            @include('enrollment.partials.pagination', ['pages' => $members])
        </fieldset>
    </form>
@endsection
