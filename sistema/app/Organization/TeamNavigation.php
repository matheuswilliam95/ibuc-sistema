<?php

namespace App\Organization;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class TeamNavigation
{
    public static function origin(Request $request): array
    {
        if (! $request->boolean('from_team')) {
            return [];
        }

        $input = Validator::make($request->query(), [
            'team_account' => ['nullable', 'integer', 'min:1'], 'team_region' => ['nullable', 'integer', 'min:1'],
            'team_unit' => ['nullable', 'integer', 'min:1'], 'team_q' => ['nullable', 'string', 'max:120'],
            'team_page' => ['nullable', 'integer', 'min:1'],
        ])->validate();

        return ['from_team' => 1] + array_filter($input, fn ($value) => $value !== null && $value !== '');
    }

    public static function fromFilters(array $filters, ?int $account = null): array
    {
        return ['from_team' => 1] + array_filter([
            'team_account' => $account, 'team_region' => $filters['region'] ?? null, 'team_unit' => $filters['unit'] ?? null,
            'team_q' => $filters['q'] ?? null, 'team_page' => $filters['page'] ?? null,
        ], fn ($value) => $value !== null);
    }

    public static function destination(array $origin, ?int $region, ?int $unit, ?int $account = null): string
    {
        return route($account ? 'team.show' : 'team.index', array_filter([
            'account' => $account, 'region' => $region, 'unit' => $unit,
            'q' => $origin['team_q'] ?? null, 'page' => $origin['team_page'] ?? null,
        ], fn ($value) => $value !== null));
    }
}
