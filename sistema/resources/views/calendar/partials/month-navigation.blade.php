<nav class="account-actions" aria-label="Navegação por mês">
    <x-ui.button :href="route($monthRoute, ['month' => $month->subMonth()->format('Y-m')] + \Illuminate\Support\Arr::except($filters, ['page']))"
        variant="secondary" icon="arrow-left">Mês anterior</x-ui.button>
    <x-ui.button :href="route($monthRoute, ['month' => $month->addMonth()->format('Y-m')] + \Illuminate\Support\Arr::except($filters, ['page']))"
        variant="secondary" icon="arrow-right">Próximo mês</x-ui.button>
</nav>
