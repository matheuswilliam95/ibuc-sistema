<?php

namespace Tests\Concerns;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Actions\Structure\CreateStructureRecord;
use App\Models\AccessAssignment;
use App\Models\Region;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

trait HasStructureAccess
{
    private ?User $structureAdmin = null;

    private ?AccessContext $adminContext = null;

    private function structureActor(): User
    {
        if (! $this->structureAdmin) {
            $this->structureAdmin = User::factory()->create(['name' => 'Administrador Fictício', 'is_active' => true, 'demo_code' => 'fabio']);
            $requester = User::factory()->create(['is_active' => true]);
            $reviewer = User::factory()->create(['is_active' => true]);
            $assignment = AccessAssignment::create(['user_id' => $this->structureAdmin->id, 'role' => 'global_admin', 'scope' => 'global',
                'starts_at' => now()->subDay(), 'status' => 'active', 'requested_by' => $requester->id,
                'approved_by' => $reviewer->id, 'approved_at' => now()->subDay(), 'reason' => 'Dados fictícios para testes de estrutura.', 'decision_reference' => 'TEST-ONLY']);
            $this->adminContext = new AccessContext($this->structureAdmin->id, 'assignment', $assignment->id);
        }

        return $this->structureAdmin;
    }

    private function structureContext(): AccessContext
    {
        $this->structureActor();

        return $this->adminContext;
    }

    private function signInStructureAdmin(): void
    {
        $this->actingAs($this->structureActor())->withSession([AccessControl::SESSION_KEY => $this->structureContext()->toArray()]);
    }

    private function createStructure(string $type, ?Region $region, array $data): Model
    {
        return app(CreateStructureRecord::class)->handle($this->structureActor(), $this->structureContext(), $type, $region, $data);
    }
}
