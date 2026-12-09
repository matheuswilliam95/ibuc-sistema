<?php

namespace App\Audit;

use App\Access\AccessContext;
use App\Models\AccessAssignment;
use App\Models\Classroom;
use App\Models\GuardianLink;
use App\Models\LocalUnit;
use App\Models\ModuleOffering;
use App\Models\Region;
use Illuminate\Support\Facades\DB;

final class AuditTrail
{
    public static function record(
        AuditAction $action,
        ?int $actorId,
        ?int $resourceId = null,
        AccessAssignment|Classroom|GuardianLink|LocalUnit|ModuleOffering|Region|null $scope = null,
        ?AccessContext $context = null,
        AuditResult $result = AuditResult::Succeeded,
    ): void {
        if ($context && $context->userId !== $actorId) {
            throw new \InvalidArgumentException('Ator e contexto de auditoria incompatíveis.');
        }
        if ($scope instanceof GuardianLink) {
            $scope = $scope->representationRequest?->registrationRequest->invitation->localUnit;
        }

        DB::table('audit_events')->insert([
            'actor_id' => $actorId,
            'context_kind' => $context?->kind,
            'context_id' => $context?->id,
            'region_id' => $scope instanceof Region ? $scope->id : $scope?->region_id,
            'local_unit_id' => $scope instanceof LocalUnit ? $scope->id : ($scope?->local_unit_id),
            'classroom_id' => match (true) {
                $scope instanceof Classroom => $scope->id,
                $scope instanceof AccessAssignment => $scope->classroom_id,
                default => null,
            },
            'action' => $action->value,
            'resource_id' => $resourceId,
            'result' => $result->value,
            'occurred_at' => now()->utc()->format('Y-m-d H:i:s.uP'),
        ]);
    }
}
