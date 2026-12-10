<?php

namespace App\Http\Controllers;

use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Materials\MaterialAccess;
use App\Materials\MaterialOrderWorkflow;
use App\Materials\OrderAction;
use App\Materials\OrderStatus;
use App\Models\GuardianLink;
use App\Profiles\ProfilePages;
use App\Representation\FamilyPower;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class MaterialOrdersController extends Controller
{
    public function __construct(
        private readonly ProfilePages $pages,
        private readonly MaterialAccess $access,
        private readonly MaterialOrderWorkflow $workflow,
    ) {}

    public function index(Request $request): View
    {
        $data = $this->page($request, $request->routeIs('orders.fulfillment.*') ? 'Atender pedidos' : 'Pedidos de materiais');
        $actor = $request->user();
        $context = $data['currentContext'];
        $fulfillment = $data['fulfillment'];
        $orders = $this->access->orders($actor, $context, $fulfillment)->with(['localUnit:id,name', 'beneficiary:id,name', 'requester:id,name'])
            ->when($data['filters']['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($data['filters']['q'] ?? null, fn ($query, $q) => $query->where('product', 'ilike', ProfilePages::namePattern($q)))
            ->latest('id')->simplePaginate(18)->appends(Arr::except($data['filters'], ['page']));
        if ($fulfillment) {
            AuditTrail::record(AuditAction::MaterialOrderViewed, $actor->id, scope: $data['binding'], context: $context);
        }

        return view('materials.orders.index', $data + compact('orders'));
    }

    public function show(Request $request, string $order): View
    {
        $data = $this->orderPage($request, $order, 'Pedido de material');
        $record = $data['record'];
        $changes = $record->changes()->with('actor:id,name')->latest('version')
            ->simplePaginate(15, pageName: 'history_page')->appends($data['filters']);
        $binding = $data['binding'];
        $canChange = ! $binding instanceof GuardianLink || $binding->allows(FamilyPower::Enroll);
        AuditTrail::record(AuditAction::MaterialOrderViewed, $request->user()->id, $record->id, $record->localUnit, $data['currentContext']);

        return view('materials.orders.show', $data + compact('changes', 'canChange'));
    }

    public function create(Request $request, int $material): View
    {
        $data = $this->page($request, 'Solicitar material');
        $binding = $this->access->requester($request->user(), $data['currentContext'], write: true);
        $variant = $this->access->catalog($binding)->where('active', true)->with('localUnit')->findOrFail($material);
        $beneficiary = $binding instanceof GuardianLink ? $binding->dependent->name : $request->user()->name;

        return view('materials.orders.create', $data + compact('variant', 'beneficiary'));
    }

    public function store(Request $request, int $material): RedirectResponse
    {
        $data = $this->page($request, 'Solicitar material');
        $fields = $request->validate(['request_key' => ['required', 'uuid'], 'quantity' => ['required', 'integer', 'between:1,2147483647']]);
        $order = $this->workflow->request($request->user(), $data['currentContext'], $material, $fields['request_key'], (int) $fields['quantity']);

        return redirect()->route('orders.show', ['order' => $order->public_id])->with('status', 'Solicitação registrada.');
    }

    public function action(Request $request, string $order, string $operation = 'cancelar'): View
    {
        $action = OrderAction::from($operation);
        $data = $this->orderPage($request, $order, $action->label(), write: true);
        abort_unless($action->allows($data['record']->status, $data['fulfillment']), 409);

        return view('materials.orders.action', $data + compact('action'));
    }

    public function transition(Request $request, string $order, string $operation = 'cancelar'): RedirectResponse
    {
        $action = OrderAction::from($operation);
        $reason = $request->input('reason');
        $request->offsetUnset('reason');
        $request->query->remove('reason');
        $data = $this->page($request, $action->label());
        $rules = ['request_key' => ['required', 'uuid'], 'version' => ['required', 'integer', 'min:0']];
        if ($action === OrderAction::Cancel) {
            $rules['reason'] = ['required', 'string', 'between:3,250'];
        }
        $fields = Validator::make($request->all() + ['reason' => $reason], $rules, [
            'reason.required' => 'Informe o motivo do cancelamento.',
        ])->validate();
        $this->workflow->transition($request->user(), $data['currentContext'], $order, $data['fulfillment'], $action, $fields);

        return redirect()->route($data['area'].'.show', ['order' => $order] + $data['filters'])->with('status', 'Pedido atualizado.');
    }

    private function page(Request $request, string $title): array
    {
        $fulfillment = $request->routeIs('orders.fulfillment.*');
        $area = $fulfillment ? 'orders.fulfillment' : 'orders';
        $data = $this->pages->data($request, $title, $fulfillment ? 'material-fulfillment' : 'material-orders');
        $data['filters'] += array_filter($request->validate(['status' => ['nullable', Rule::enum(OrderStatus::class)]]));

        return $data + compact('fulfillment', 'area');
    }

    private function orderPage(Request $request, string $id, string $title, bool $write = false): array
    {
        $data = $this->page($request, $title);
        $record = $this->access->orders($request->user(), $data['currentContext'], $data['fulfillment'], $write)
            ->where('public_id', $id)->with(['localUnit.region', 'beneficiary:id,name', 'requester:id,name'])->firstOrFail();

        return $data + compact('record');
    }
}
