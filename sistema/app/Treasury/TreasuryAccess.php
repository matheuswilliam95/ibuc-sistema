<?php

namespace App\Treasury;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Models\AccessAssignment;
use App\Models\GuardianLink;
use App\Models\LocalUnit;
use App\Models\User;
use App\Organization\ResponsibilityArea;

final class TreasuryAccess
{
    public const VIEW = 'finance.view';

    public const EXPENSES = 'finance.expenses';

    public const SUPPLIERS = 'finance.suppliers';

    public const CONFIGURE = 'finance.configure';

    public const REVIEW = 'finance.review';

    public const PAY = 'finance.pay';

    public const EXPORT = 'finance.export';

    public function __construct(private readonly AccessControl $access) {}

    public static function allows(AccessAssignment|GuardianLink|null $binding, string $ability): bool
    {
        if (! $binding instanceof AccessAssignment || $binding->role !== 'unit_team'
            || $binding->scope !== 'unit' || ! $binding->local_unit_id
            || ! $binding->unit_responsibility_member_id) {
            return false;
        }

        $member = $binding->responsibilityMember;
        $designation = $member?->responsibility;

        return $designation?->area === ResponsibilityArea::Treasury
            && $member->user_id === $binding->user_id
            && $designation->local_unit_id === $binding->local_unit_id
            && $designation->region_id === $binding->region_id
            && in_array($ability, [self::VIEW, self::EXPENSES, self::SUPPLIERS, self::CONFIGURE, self::REVIEW, self::PAY, self::EXPORT], true);
    }

    public function unit(User $actor, AccessContext $context, string $ability, bool $write = false): LocalUnit
    {
        $binding = $this->access->resolve($actor, $context);
        abort_unless(self::allows($binding, $ability), 403);

        // Serialize financial writes within the owning unit, including compound uploads and replays.
        return LocalUnit::where('region_id', $binding->region_id)->when($write, fn ($query) => $query->lockForUpdate())
            ->findOrFail($binding->local_unit_id);
    }
}
