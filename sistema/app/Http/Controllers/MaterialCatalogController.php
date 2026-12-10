<?php

namespace App\Http\Controllers;

use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Materials\MaterialAccess;
use App\Models\GuardianLink;
use App\Models\MaterialVariant;
use App\Profiles\ProfilePages;
use App\Representation\FamilyPower;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class MaterialCatalogController extends Controller
{
    public function __construct(private readonly ProfilePages $pages, private readonly MaterialAccess $access) {}

    public function index(Request $request): View
    {
        $managed = $request->routeIs('orders.fulfillment.*');
        $data = $this->pages->data($request, $managed ? 'Catálogo do núcleo' : 'Catálogo de materiais', $managed ? 'material-fulfillment' : 'material-orders');
        $actor = $request->user();
        $context = $data['currentContext'];
        $binding = $managed ? $this->access->operator($actor, $context) : $this->access->requester($actor, $context);
        $canRequest = ! $managed && (! $binding instanceof GuardianLink || $binding->allows(FamilyPower::Enroll));
        $variants = $this->access->catalog($binding)->with('localUnit:id,name')
            ->when(! $managed, fn ($query) => $query->where('active', true))
            ->when($data['filters']['q'] ?? null, fn ($query, $q) => $query->where(fn ($search) => $search
                ->where('product', 'ilike', ProfilePages::namePattern($q))->orWhere('variant', 'ilike', ProfilePages::namePattern($q))))
            ->orderBy('product')->orderBy('variant')->orderBy('id')->simplePaginate(18)->appends(Arr::except($data['filters'], ['page']));

        return view('materials.catalog.index', $data + compact('managed', 'canRequest', 'variants'));
    }

    public function create(Request $request): View
    {
        $data = $this->operatorPage($request, 'Novo material');

        return view('materials.catalog.create', $data);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->operatorPage($request, 'Novo material');
        $fields = $request->validate([
            'code' => ['required', 'string', 'regex:/\A[A-Za-z0-9][A-Za-z0-9-]{1,35}\z/'],
            'product' => ['required', 'string', 'max:100'],
            'variant' => ['required', 'string', 'max:100'],
            'pickup_location' => ['required', 'string', 'max:140'],
            'on_hand' => ['required', 'integer', 'between:0,2147483647'],
        ], ['code.regex' => 'Use de 2 a 36 letras, números ou hífens no código.']);
        $actor = $request->user();
        $context = $data['currentContext'];
        DB::transaction(function () use ($actor, $context, $fields) {
            $binding = $this->access->operator($actor, $context);
            $variant = MaterialVariant::firstOrCreate(['local_unit_id' => $binding->local_unit_id, 'code' => Str::upper($fields['code'])],
                Arr::except($fields, ['code']));
            if ($variant->wasRecentlyCreated) {
                AuditTrail::record(AuditAction::MaterialCatalogUpdated, $actor->id, $variant->id, $binding, $context);
            } else {
                throw ValidationException::withMessages(['code' => 'Este código já está cadastrado no núcleo.']);
            }
        }, 3);

        return redirect()->route('orders.fulfillment.catalog.index', $data['filters'])->with('status', 'Material cadastrado.');
    }

    public function edit(Request $request, int $material): View
    {
        $data = $this->operatorPage($request, 'Estoque e disponibilidade');
        $variant = $this->access->catalog($data['binding'])->findOrFail($material);

        return view('materials.catalog.edit', $data + compact('variant'));
    }

    public function update(Request $request, int $material): RedirectResponse
    {
        $data = $this->operatorPage($request, 'Estoque e disponibilidade');
        $fields = $request->validate(['version' => ['required', 'integer', 'min:0'],
            'on_hand' => ['required', 'integer', 'between:0,2147483647'], 'active' => ['required', 'boolean']]);
        $actor = $request->user();
        $context = $data['currentContext'];
        DB::transaction(function () use ($actor, $context, $material, $fields) {
            $binding = $this->access->operator($actor, $context);
            $variant = $this->access->catalog($binding)->lockForUpdate()->findOrFail($material);
            if ($variant->on_hand === (int) $fields['on_hand'] && $variant->active === (bool) $fields['active']) {
                return;
            }
            abort_unless($variant->version === (int) $fields['version'], 409, 'O estoque mudou. Abra novamente o material antes de ajustar.');
            if ($variant->reserved > (int) $fields['on_hand']) {
                throw ValidationException::withMessages(['on_hand' => 'A contagem precisa cobrir as unidades já reservadas.']);
            }
            $variant->update(['on_hand' => $fields['on_hand'], 'active' => $fields['active'], 'version' => $variant->version + 1]);
            AuditTrail::record(AuditAction::MaterialCatalogUpdated, $actor->id, $variant->id, $binding, $context);
        }, 3);

        return redirect()->route('orders.fulfillment.catalog.index', $data['filters'])->with('status', 'Estoque atualizado.');
    }

    private function operatorPage(Request $request, string $title): array
    {
        $data = $this->pages->data($request, $title, 'material-fulfillment');
        $this->access->operator($request->user(), $data['currentContext']);

        return $data;
    }
}
