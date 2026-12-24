<?php

namespace App\Treasury;

use App\Access\AccessContext;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\LocalUnit;
use App\Models\TreasuryExpense;
use App\Models\User;

final class TreasuryHistory
{
    public static function add(
        TreasuryExpense $expense,
        User $actor,
        AccessContext $context,
        LocalUnit $unit,
        AuditAction $action,
        string $label,
        ?string $reason = null,
    ): void {
        $expense->activity()->create(['actor_id' => $actor->id, 'action' => $label, 'reason' => $reason]);
        AuditTrail::record($action, $actor->id, $expense->id, $unit, $context);
    }
}
