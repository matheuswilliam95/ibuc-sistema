<?php

namespace App\Topics;

use App\Profiles\ProfilePages;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class TopicPages
{
    public function __construct(private readonly ProfilePages $pages, private readonly TopicAccess $access) {}

    public function data(Request $request, string $title, string $ability = TopicAccess::VIEW): array
    {
        $data = $this->pages->data($request, $title, 'topics');
        $classrooms = $this->access->classrooms($request->user(), $data['currentContext'], $ability);
        $filters = $request->validate(['classroom' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', Rule::in(['topic', 'conversations'])]]);
        $selected = $filters['classroom'] ?? null;
        if ($selected !== null) {
            abort_unless((clone $classrooms)->whereKey((int) $selected)->exists(), 404);
            $data['filters']['classroom'] = (int) $selected;
        }
        if (isset($filters['from'])) {
            $data['filters']['from'] = $filters['from'];
        }

        return $data + ['classroomOptions' => $classrooms->with(['localUnit:id,name', 'offering:id,name'])->orderBy('name')->orderBy('id')];
    }
}
