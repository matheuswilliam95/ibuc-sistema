<?php

namespace App\Models;

use App\Calendar\CalendarStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CalendarOccurrence extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'staff_registration_enabled' => 'boolean'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(CalendarEvent::class);
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(CalendarOccurrenceChange::class);
    }

    public function cancellation(): BelongsTo
    {
        return $this->belongsTo(CalendarOccurrenceChange::class);
    }

    public function registrationWindow(): HasOne
    {
        return $this->hasOne(EventRegistrationWindow::class, 'occurrence_id');
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class, 'occurrence_id');
    }

    public function attendanceLists(): HasMany
    {
        return $this->hasMany(AttendanceList::class, 'occurrence_id');
    }

    public function attendanceMarks(): HasMany
    {
        return $this->hasMany(AttendanceMark::class, 'occurrence_id');
    }

    public function staffParticipations(): HasMany
    {
        return $this->hasMany(StaffParticipation::class, 'occurrence_id');
    }

    public function decisions(): HasMany
    {
        return $this->hasMany(Announcement::class, 'meeting_occurrence_id');
    }

    public function scopeInMonth(Builder $query, CarbonImmutable $month): Builder
    {
        return $this->scopeOverlapping($query, $month, $month->addMonth()->startOfMonth());
    }

    public function scopeOverlapping(Builder $query, CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return $query->where('starts_at', '<', $end->toIso8601String())
            ->where('ends_at', '>', $start->toIso8601String());
    }

    public function isCancelled(): bool
    {
        return $this->cancellation_id !== null;
    }

    public function acceptsRegistration(): bool
    {
        return $this->allowsAttendance() && $this->starts_at->isFuture();
    }

    public function allowsAttendance(): bool
    {
        return $this->event->status === CalendarStatus::Published && ! $this->isCancelled();
    }

    public function canTakeAttendance(): bool
    {
        return $this->allowsAttendance() && ! $this->starts_at->isFuture();
    }

    public function canChange(): bool
    {
        return $this->allowsAttendance() && $this->starts_at->isFuture();
    }

    public function title(): string
    {
        return $this->revision ? $this->revision->data['title'] : $this->event->title;
    }

    public function body(): ?string
    {
        return $this->revision ? $this->revision->data['body'] : $this->event->body;
    }

    public function location(): ?string
    {
        return $this->revision ? $this->revision->data['location'] : $this->event->location;
    }
}
