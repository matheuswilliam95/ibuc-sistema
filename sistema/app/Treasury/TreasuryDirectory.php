<?php

namespace App\Treasury;

use App\Access\AccessContext;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\LocalUnit;
use App\Models\TreasuryOption;
use App\Models\TreasurySupplier;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TreasuryDirectory
{
    public function __construct(private readonly TreasuryAccess $access) {}

    public function saveSupplier(User $actor, AccessContext $context, array $data, ?int $id): TreasurySupplier
    {
        return DB::transaction(function () use ($actor, $context, $data, $id) {
            $unit = $this->access->unit($actor, $context, TreasuryAccess::SUPPLIERS, write: true);
            $supplier = $id === null ? new TreasurySupplier(['local_unit_id' => $unit->id, 'active' => true])
                : TreasurySupplier::where('local_unit_id', $unit->id)->findOrFail($id);
            $this->updateSupplier($supplier, $data);
            AuditTrail::record(AuditAction::TreasurySupplierSaved, $actor->id, $supplier->id, $unit, $context);

            return $supplier;
        });
    }

    public function supplierForExpense(User $actor, AccessContext $context, LocalUnit $unit, array $data): ?TreasurySupplier
    {
        if (isset($data['supplier_id'], $data['new_supplier'])) {
            throw ValidationException::withMessages(['supplier_id' => 'Escolha um fornecedor existente ou informe um novo fornecedor.']);
        }
        if (isset($data['new_supplier'])) {
            $this->access->unit($actor, $context, TreasuryAccess::SUPPLIERS);
            $supplier = new TreasurySupplier(['local_unit_id' => $unit->id, 'active' => true]);
            $this->updateSupplier($supplier, ['name' => $data['new_supplier']], 'new_supplier');
            AuditTrail::record(AuditAction::TreasurySupplierSaved, $actor->id, $supplier->id, $unit, $context);

            return $supplier;
        }
        if (isset($data['supplier_id'])) {
            return TreasurySupplier::where('local_unit_id', $unit->id)->where('active', true)
                ->find($data['supplier_id']) ?? throw ValidationException::withMessages(['supplier_id' => 'Escolha um fornecedor ativo deste núcleo.']);
        }

        return null;
    }

    public function setSupplierState(User $actor, AccessContext $context, int $id, bool $active): void
    {
        DB::transaction(function () use ($actor, $context, $id, $active) {
            $unit = $this->access->unit($actor, $context, TreasuryAccess::SUPPLIERS, write: true);
            $supplier = TreasurySupplier::where('local_unit_id', $unit->id)->findOrFail($id);
            if ($supplier->active !== $active) {
                $supplier->update(['active' => $active]);
                AuditTrail::record(AuditAction::TreasurySupplierSaved, $actor->id, $supplier->id, $unit, $context);
            }
        });
    }

    public function saveOption(User $actor, AccessContext $context, array $data, ?int $id): void
    {
        DB::transaction(function () use ($actor, $context, $data, $id) {
            $unit = $this->access->unit($actor, $context, TreasuryAccess::CONFIGURE, write: true);
            $option = $id === null ? new TreasuryOption(['local_unit_id' => $unit->id, 'kind' => $data['kind'], 'active' => true])
                : TreasuryOption::where('local_unit_id', $unit->id)->findOrFail($id);
            $name = TreasuryValues::name($data['name']);
            if ($name === '' || TreasuryOption::where('local_unit_id', $unit->id)->where('kind', $option->kind)
                ->where('normalized_name', $name)->when($option->exists, fn ($query) => $query->whereKeyNot($option->id))->exists()) {
                throw ValidationException::withMessages(['name' => 'Informe um nome válido e diferente dos que já existem neste núcleo.']);
            }
            $option->fill(['name' => $data['name'], 'normalized_name' => $name, 'active' => $data['active'] ?? $option->active])->save();
            AuditTrail::record(AuditAction::TreasuryOptionSaved, $actor->id, $option->id, $unit, $context);
        });
    }

    public function activeOption(LocalUnit $unit, string $kind, int $id, string $field): TreasuryOption
    {
        return TreasuryOption::where('local_unit_id', $unit->id)->where('kind', $kind)->where('active', true)
            ->find($id) ?? throw ValidationException::withMessages([$field => 'Escolha uma opção ativa deste núcleo.']);
    }

    private function updateSupplier(TreasurySupplier $supplier, array $data, string $nameField = 'name'): void
    {
        $name = TreasuryValues::name($data['name']);
        $cnpj = TreasuryValues::taxId($data['cnpj'] ?? null);
        $otherSuppliers = TreasurySupplier::where('local_unit_id', $supplier->local_unit_id)
            ->when($supplier->exists, fn ($query) => $query->whereKeyNot($supplier->id));
        if ($cnpj !== null && (clone $otherSuppliers)->where('cnpj', $cnpj)->exists()) {
            throw ValidationException::withMessages(['cnpj' => 'Já existe um fornecedor com este CNPJ no núcleo.']);
        }
        if ($name === '' || ($cnpj === null && $otherSuppliers->where('normalized_name', $name)->exists())) {
            throw ValidationException::withMessages([$nameField => 'Confira o nome e selecione o fornecedor existente se ele já estiver cadastrado.']);
        }

        $supplier->fill([
            'name' => $data['name'], 'normalized_name' => $name, 'cnpj' => $cnpj,
            'contact' => $data['contact'] ?? null, 'phone' => $data['phone'] ?? null, 'email' => $data['email'] ?? null,
        ])->save();
    }
}
