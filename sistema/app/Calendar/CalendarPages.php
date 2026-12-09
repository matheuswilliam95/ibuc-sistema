<?php

namespace App\Calendar;

use App\Access\AccessControl;
use App\Profiles\ProfilePages;
use Illuminate\Http\Request;

final class CalendarPages
{
    public function __construct(private readonly ProfilePages $pages, private readonly AccessControl $access) {}

    public function data(Request $request, string $title): array
    {
        $data = $this->pages->data($request, $title, 'calendar');
        abort_unless($this->access->permits($request->user(), $data['currentContext'], CalendarAccess::VIEW), 403);
        $filters = $request->validate(['month' => ['nullable', 'regex:/\A[1-9][0-9]{3}-(?:0[1-9]|1[0-2])\z/'],
            'calendar' => ['nullable', 'string', 'max:32']]);
        $data['filters'] += array_filter($filters);

        return $data;
    }
}
