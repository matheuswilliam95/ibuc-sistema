<nav class="account-actions" aria-label="Telas de matrícula">
    @foreach(['direct' => ['enrollment.staff.direct.index', 'Aguardando assinatura', 'clock'],
        'requests' => ['enrollment.staff.index', 'Solicitações', 'list'],
        'memberships' => ['enrollment.staff.memberships', 'Matrículas e histórico', 'users'],
        'offerings' => ['enrollment.staff.offerings', 'Ofertas', 'calendar']] as $key => [$name, $label, $icon])
        <x-ui.button :href="route($name, ['region' => $region->id])" :variant="$section === $key ? 'primary' : 'secondary'"
            :icon="$icon" :aria-current="$section === $key ? 'page' : null">{{ $label }}</x-ui.button>
    @endforeach
</nav>
