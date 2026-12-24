<x-ui.badge :tone="match($expense->status) { 'paid' => 'success', 'open' => 'warning', 'cancelled', 'reversed' => 'danger', default => 'neutral' }">
    {{ \App\Models\TreasuryExpense::STATUSES[$expense->status] }}
</x-ui.badge>
