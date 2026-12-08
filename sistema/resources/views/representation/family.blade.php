@extends('layouts.structure')
@section('structure-description', 'Poderes vigentes no vínculo selecionado.')
@section('structure-content')
    <article class="panel structure-record">
        <x-ui.form-header :title="$person?->name ?? 'Vínculo familiar'" icon="user" />
        <ul class="representation-grants" aria-label="Poderes vigentes">
            @foreach($powers as $power)
                <li><x-ui.icon name="check" :size="18" />{{ $power->label() }}</li>
            @endforeach
        </ul>
        @if($person)
            <div><x-ui.button :href="route('profiles.students.show', ['person' => $person->id])" variant="secondary" icon="user">Ver perfil do aluno</x-ui.button></div>
        @endif
        @if(auth()->user()->demo_code === null)
            <div class="account-actions">
                @if(in_array(\App\Representation\FamilyPower::Enroll, $powers, true))
                    <x-ui.button :href="route('enrollment.family.index')" icon="list">Minhas matrículas</x-ui.button>
                @endif
                <x-ui.button :href="route('accounts.request')" variant="secondary" icon="list">Acompanhar meus pedidos</x-ui.button>
            </div>
        @endif
    </article>
@endsection
