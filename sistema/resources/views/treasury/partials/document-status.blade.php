<x-ui.badge :tone="match($expense->document_state) { 'complete' => 'success', 'difference' => 'danger', 'exception' => 'neutral', default => 'warning' }">
    {{ \App\Models\TreasuryExpense::DOCUMENT_STATES[$expense->document_state] }}
</x-ui.badge>
