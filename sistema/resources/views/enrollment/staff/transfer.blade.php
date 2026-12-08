@extends('layouts.structure')
@section('structure-description', 'A transferência encerra a vigência da turma de origem e abre a do destino no mesmo instante.')

@section('structure-content')
    <article class="panel structure-record">
        <h2>{{ $record->dependent->name }} · Turma de origem</h2>
        @include('enrollment.partials.classroom', ['classroom' => $record->classroom, 'member' => $record])
    </article>
    <article class="panel structure-create-page">
        <x-ui.form-header title="Turma de destino" icon="arrow-right" />
        @if($destinations->isNotEmpty())
            <form method="POST" action="{{ route('enrollment.staff.transfer', ['enrollment' => $record->id] + $filters) }}" class="structure-form">
                @csrf
                <fieldset>
                    <x-ui.select name="classroom_id" label="Destino" icon="users" :error="$errors->first('classroom_id')"
                        hint="O destino precisa ter vaga no mesmo nível, módulo e núcleo." required>
                        <option value="">Selecione a turma de destino</option>
                        @foreach($destinations as $classroom)
                            <option value="{{ $classroom->id }}" @selected((int) old('classroom_id') === $classroom->id)>
                                {{ $classroom->name }} · {{ $classroom->offering->name }}
                            </option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.select name="transfer_reason" label="Motivo da transferência" :error="$errors->first('transfer_reason')" required>
                        <option value="">Selecione o motivo</option>
                        @foreach(\App\Models\Enrollment::TRANSFER_REASONS as $value => $label)
                            <option value="{{ $value }}" @selected(old('transfer_reason') === $value)>{{ $label }}</option>
                        @endforeach
                    </x-ui.select>
                    @include('enrollment.partials.reference')
                    <div class="account-actions">
                        <x-ui.button type="submit" icon="check">Confirmar transferência</x-ui.button>
                        <x-ui.button :href="route('enrollment.staff.memberships', $filters)" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
                    </div>
                </fieldset>
            </form>
        @else
            <div class="structure-record">
                <p>Aguarde uma oferta compatível para realizar a transferência.</p>
                <div><x-ui.button :href="route('enrollment.staff.memberships', $filters)" variant="secondary" icon="arrow-left">Voltar ao histórico</x-ui.button></div>
            </div>
        @endif
    </article>
@endsection
