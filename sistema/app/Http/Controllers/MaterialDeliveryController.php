<?php

namespace App\Http\Controllers;

use App\Materials\MaterialAccess;
use App\Materials\MaterialOrderWorkflow;
use App\Materials\OrderStatus;
use App\Profiles\ProfilePages;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use JsonException;

final class MaterialDeliveryController extends Controller
{
    public function __construct(
        private readonly ProfilePages $pages,
        private readonly MaterialAccess $access,
        private readonly MaterialOrderWorkflow $workflow,
    ) {}

    public function create(Request $request, string $order): View
    {
        $data = $this->page($request, $order, 'Registrar entrega');
        abort_unless($data['record']->status->allowsDelivery(), 409, 'Libere a retirada antes de registrar uma entrega.');

        return view('materials.delivery.create', $data);
    }

    public function preview(Request $request, string $order): View
    {
        $receiver = $request->input('receiver');
        $request->offsetUnset('receiver');
        $request->query->remove('receiver');
        $data = $this->page($request, $order, 'Conferir entrega');
        $fields = Validator::make($request->all() + ['receiver' => $receiver], [
            'request_key' => ['required', 'uuid'], 'version' => ['required', 'integer', 'min:0'],
            'quantity' => ['required', 'integer', 'between:1,2147483647'],
            'receiver' => ['required', 'string', 'between:3,100'],
        ], [
            'receiver.required' => 'Informe quem recebeu o material.',
            'receiver.between' => 'Use de 3 a 100 caracteres para o nome do recebedor.',
        ])->validate();
        $quantity = (int) $fields['quantity'];
        $version = (int) $fields['version'];
        $this->workflow->checkDelivery($data['record'], $version, $quantity);
        $ticket = Crypt::encryptString(json_encode([
            'order' => $order, 'context' => $data['currentContext']->key(), 'request_key' => $fields['request_key'],
            'quantity' => $quantity, 'version' => $version, 'receiver' => $fields['receiver'],
        ], JSON_THROW_ON_ERROR));
        $receiver = $fields['receiver'];

        return view('materials.delivery.preview', $data + compact('quantity', 'receiver', 'ticket'));
    }

    public function store(Request $request, string $order): RedirectResponse
    {
        $data = $this->page($request, $order, 'Registrar entrega');
        $ticket = $request->validate(['confirmation' => ['required', 'string', 'max:3000']]);
        try {
            $fields = json_decode(Crypt::decryptString($ticket['confirmation']), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            abort(409, 'Abra a conferência da entrega novamente.');
        }
        abort_unless(is_array($fields) && ($fields['order'] ?? null) === $order
            && ($fields['context'] ?? null) === $data['currentContext']->key(), 403);
        $this->workflow->deliver($request->user(), $data['currentContext'], $order, $fields);

        return redirect()->route('orders.fulfillment.show', ['order' => $order] + $data['filters'])->with('status', 'Entrega registrada.');
    }

    private function page(Request $request, string $id, string $title): array
    {
        $data = $this->pages->data($request, $title, 'material-fulfillment');
        $data['filters'] += array_filter($request->validate(['status' => ['nullable', Rule::enum(OrderStatus::class)]]));
        $record = $this->access->orders($request->user(), $data['currentContext'], fulfillment: true)
            ->where('public_id', $id)->with(['localUnit.region', 'beneficiary:id,name', 'requester:id,name'])->firstOrFail();

        return $data + compact('record');
    }
}
