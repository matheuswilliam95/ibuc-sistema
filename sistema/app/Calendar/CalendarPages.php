<?php

namespace App\Calendar;

use App\Access\AccessControl;
use App\Profiles\ProfilePages;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class CalendarPages
{
    public function __construct(
        private readonly ProfilePages $pages,
        private readonly AccessControl $access,
        private readonly StaffOccurrenceAccess $staff,
    ) {}

    public function data(Request $request, string $title): array
    {
        $data = $this->pages->data($request, $title, 'calendar');
        abort_unless($this->access->permits($request->user(), $data['currentContext'], CalendarAccess::VIEW), 403);
        $filters = $request->validate([
            'month' => ['nullable', 'regex:/\A[1-9][0-9]{3}-(?:0[1-9]|1[0-2])\z/'],
            'calendar' => ['nullable', 'string', 'max:32'],
            'view' => ['nullable', Rule::in(array_keys(CalendarPeriod::MODES))],
            'day' => ['nullable', 'date_format:Y-m-d', 'regex:/\A[1-9][0-9]{3}-/'],
            'holidays' => ['nullable', Rule::in(['0', '1'])],
            'holiday_region' => ['nullable', 'integer', 'min:0'],
        ]);
        $data['filters'] += array_filter($filters, fn ($value) => $value !== null && $value !== '');

        return $data;
    }

    public function staffOccurrence(Request $request, string $title, string $event, string $occurrence, bool $organizer = true): array
    {
        $data = $this->data($request, $title);
        $actor = $request->user();
        $context = $data['currentContext'];
        $date = $this->staff->date($actor, $context, $event, $occurrence);
        abort_if($organizer && ! $this->staff->canManage($actor, $context, $date->event), 403);

        return $data + ['date' => $date, 'routeKeys' => compact('event', 'occurrence')];
    }
}
