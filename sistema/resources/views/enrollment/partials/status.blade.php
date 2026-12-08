<x-ui.badge :tone="match ($entry->status) {'approved' => 'success', 'waiting' => 'warning', 'declined' => 'danger', default => 'info'}" dot>
    {{ \App\Models\EnrollmentRequest::LABELS[$entry->status] }}
</x-ui.badge>
@if($entry->waiting_reason)
    <p>{{ \App\Models\EnrollmentRequest::WAITING_LABELS[$entry->waiting_reason] }}</p>
@endif
