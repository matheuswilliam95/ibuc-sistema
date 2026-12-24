@extends('treasury.layout')
@section('treasury-content')
    <div class="structure-records">
        @foreach(['category' => ['Categorias de despesas', 'Nova categoria'], 'account' => ['Contas de saída', 'Nova conta']] as $kind => [$title, $action])
            <section class="panel structure-record">
                <x-ui.form-header :title="$title" icon="list" />
                @forelse($options->get($kind, collect()) as $option)
                    <div class="access-person">
                        <div><strong>{{ $option->name }}</strong>
                            <x-ui.badge :tone="$option->active ? 'success' : 'neutral'">{{ $option->active ? 'Ativa' : 'Inativa' }}</x-ui.badge>
                        </div>
                        <x-ui.button :href="route('treasury.settings.edit', ['kind' => $kind, 'option' => $option->id])" variant="secondary" size="sm" icon="text">Editar</x-ui.button>
                    </div>
                @empty
                    <p>{{ $kind === 'category' ? 'Cadastre as categorias usadas no núcleo, como materiais ou eventos.' : 'Cadastre os nomes do caixa ou das contas usados para os pagamentos do núcleo.' }}</p>
                @endforelse
                <x-ui.button :href="route('treasury.settings.create', $kind)" variant="secondary" icon="plus">{{ $action }}</x-ui.button>
            </section>
        @endforeach
    </div>
@endsection
