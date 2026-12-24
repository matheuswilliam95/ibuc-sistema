<?php

namespace App\Http\Controllers;

use App\Models\TreasuryOption;
use App\Models\TreasurySupplier;
use App\Profiles\ProfilePages;
use App\Treasury\TreasuryAccess;
use App\Treasury\TreasuryDirectory;
use App\Treasury\TreasuryPages;
use App\Treasury\TreasuryValues;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class TreasuryDirectoryController extends Controller
{
    public function __construct(private readonly TreasuryPages $pages, private readonly TreasuryDirectory $directory) {}

    public function suppliers(Request $request): View
    {
        $data = $this->pages->data($request, 'Fornecedores', 'suppliers');
        $search = $data['filters']['q'] ?? '';
        $suppliers = TreasurySupplier::where('local_unit_id', $data['unit']->id)
            ->when($search !== '', function ($query) use ($search) {
                $term = TreasuryValues::name($search);
                $id = TreasuryValues::compactTaxId($search);
                $query->where(fn ($match) => $match->where('normalized_name', 'like', ProfilePages::namePattern($term ?: $search))
                    ->orWhere('cnpj', 'like', ProfilePages::namePattern($id ?: $search)));
            })->orderBy('name')->paginate(20)->withQueryString();

        return view('treasury.suppliers', $data + compact('suppliers', 'search'));
    }

    public function supplierForm(Request $request, ?int $supplier = null): View
    {
        $data = $this->pages->data($request, $supplier ? 'Editar fornecedor' : 'Cadastrar fornecedor', 'suppliers', TreasuryAccess::SUPPLIERS);
        $supplier = $supplier ? TreasurySupplier::where('local_unit_id', $data['unit']->id)->findOrFail($supplier) : new TreasurySupplier;

        return view('treasury.supplier-form', $data + ['supplier' => $supplier]);
    }

    public function saveSupplier(Request $request, ?int $supplier = null): RedirectResponse
    {
        $page = $this->pages->data($request, 'Cadastrar fornecedor', 'suppliers', TreasuryAccess::SUPPLIERS);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'], 'cnpj' => ['nullable', 'string', 'max:24'],
            'contact' => ['nullable', 'string', 'max:120'], 'phone' => ['nullable', ProfilePages::PHONE],
            'email' => ['nullable', 'email', 'max:160'],
        ]);
        $this->directory->saveSupplier($request->user(), $page['currentContext'], $data, $supplier);

        return to_route('treasury.suppliers.index', $this->supplierFilters($request))->with('status', 'Fornecedor salvo.');
    }

    public function supplierState(Request $request, int $supplier): RedirectResponse
    {
        $page = $this->pages->data($request, 'Atualizar fornecedor', 'suppliers', TreasuryAccess::SUPPLIERS);
        $data = $request->validate(['active' => ['required', 'boolean']]);
        $this->directory->setSupplierState($request->user(), $page['currentContext'], $supplier, (bool) $data['active']);

        return to_route('treasury.suppliers.index', $this->supplierFilters($request))->with('status', 'Situação do fornecedor atualizada.');
    }

    public function configurations(Request $request): View
    {
        $data = $this->pages->data($request, 'Configurações da Tesouraria', 'settings', TreasuryAccess::CONFIGURE);
        $options = TreasuryOption::where('local_unit_id', $data['unit']->id)->orderBy('name')->get()->groupBy('kind');

        return view('treasury.settings', $data + compact('options'));
    }

    public function optionForm(Request $request, string $kind, ?int $option = null): View
    {
        $data = $this->pages->data($request, $option ? 'Editar '.mb_strtolower(TreasuryOption::LABELS[$kind])
            : 'Cadastrar '.mb_strtolower(TreasuryOption::LABELS[$kind]), 'settings', TreasuryAccess::CONFIGURE);
        $record = $option ? TreasuryOption::where('local_unit_id', $data['unit']->id)->where('kind', $kind)->findOrFail($option)
            : new TreasuryOption(['kind' => $kind, 'active' => true]);

        return view('treasury.option-form', $data + ['option' => $record]);
    }

    public function saveOption(Request $request, string $kind, ?int $option = null): RedirectResponse
    {
        $page = $this->pages->data($request, 'Salvar configuração', 'settings', TreasuryAccess::CONFIGURE);
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'active' => [Rule::requiredIf($option !== null), 'nullable', 'boolean']]);
        if ($option !== null) {
            TreasuryOption::where('local_unit_id', $page['unit']->id)->where('kind', $kind)->findOrFail($option);
        }
        $this->directory->saveOption($request->user(), $page['currentContext'], $data + ['kind' => $kind], $option);

        return to_route('treasury.settings.index')->with('status', 'Configuração salva.');
    }

    private function supplierFilters(Request $request): array
    {
        return array_filter($request->only(['q', 'page']), fn ($value) => $value !== null && $value !== '');
    }
}
