<?php

namespace App\Profiles;

use App\Access\AccessControl;
use App\Models\AccessAssignment;
use Illuminate\Http\Request;

final class ProfilePages
{
    public const PHONE = 'regex:/\A[0-9+(). -]{8,24}\z/';

    public function __construct(private readonly AccessControl $access) {}

    public function data(Request $request, string $title, string $section): array
    {
        $actor = $request->user();
        $context = $this->access->current($actor);
        $binding = $this->access->resolve($actor, $context);
        $region = $binding instanceof AccessAssignment ? $binding->region : null;
        $filters = $request->validate(['region' => ['nullable', 'integer', 'min:1'], 'q' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1']]);
        abort_if(isset($filters['region']) && (int) $filters['region'] !== $region?->id, 404);

        return ['structurePageTitle' => $title, 'pageKey' => $section, 'region' => $region, 'regions' => collect(),
            'currentContext' => $context, 'contextLabel' => $this->access->label($actor, $context), 'binding' => $binding,
            'filters' => array_filter(['region' => $region?->id] + $filters, fn ($value) => $value !== null && $value !== '')];
    }

    public static function namePattern(string $search): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
    }
}
