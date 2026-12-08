<section class="panel" aria-label="Alunos autorizados">
    <x-ui.form-header :title="$classroom->name" :eyebrow="$classroom->localUnit->name" icon="users" />
    <form wire:submit.prevent="$refresh" class="structure-context-form">
        <x-ui.input name="search" type="search" label="Buscar aluno nesta turma" wire:model="search" maxlength="120" :error="$errors->first('search')" />
        <x-ui.button type="submit" icon="search">Buscar aluno</x-ui.button>
    </form>
    <p class="structure-form-hint">{{ $people->count() }} resultado(s) autorizado(s). Vínculos de demonstração; não são matrículas aprovadas.</p>
    <div class="access-people-list">
        @forelse($people as $person)
        <div class="access-person" wire:key="person-{{ $person->id }}"><strong>{{ $person->name }}</strong><x-ui.button type="button" variant="secondary" wire:click="openPerson({{ $person->id }})" icon="arrow-right">Ver acompanhamento</x-ui.button></div>
        @empty<p>Nenhum aluno encontrado nesta turma.</p>@endforelse
    </div>
</section>
