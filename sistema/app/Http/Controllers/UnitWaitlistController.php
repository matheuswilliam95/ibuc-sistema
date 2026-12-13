<?php

namespace App\Http\Controllers;

use App\Access\AccessControl;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\LocalUnit;
use App\Models\UnitWaitlist;
use App\Waitlist\UnitWaitlists;
use App\Waitlist\WaitlistAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\View\View;

final class UnitWaitlistController extends Controller
{
    public function __construct(
        private readonly AccessControl $contexts,
        private readonly WaitlistAccess $access,
        private readonly UnitWaitlists $waitlists,
    ) {}

    public function index(Request $request, int $unit): View
    {
        $data = $this->data($request, $unit, 'Lista de espera do núcleo');
        $list = $data['list'];
        $entries = null;
        if ($data['permissions']['read'] && $list->exists) {
            AuditTrail::record(AuditAction::WaitlistViewed, $request->user()->id, $list->id, $data['unit'], $data['currentContext']);
            $entries = $list->entries()->unexpired()->oldest('created_at')->orderBy('id')->simplePaginate(20)
                ->appends(['region' => $data['region']->id]);
        }

        return view('waitlist.index', $data + compact('entries'));
    }

    public function edit(Request $request, int $unit): View
    {
        $data = $this->data($request, $unit, 'Configurar divulgação', 'manage');

        return view('waitlist.settings', $data);
    }

    public function show(Request $request, int $unit, int $entry): View
    {
        $data = $this->data($request, $unit, 'Solicitação da lista de espera', 'read');
        $list = $data['list'];
        abort_unless($list->exists, 404);
        $record = $list->entries()->unexpired()->findOrFail($entry);
        AuditTrail::record(AuditAction::WaitlistEntryViewed, $request->user()->id, $record->id, $data['unit'], $data['currentContext']);

        return view('waitlist.show', $data + ['entry' => $record, 'details' => $record->details]);
    }

    public function update(Request $request, int $unit): RedirectResponse
    {
        $data = $this->data($request, $unit, 'Configurar divulgação', 'manage');
        $fields = $request->validate([
            'operation' => ['required', 'in:save,open'],
            'controller_name' => ['required_if:operation,open', 'nullable', 'string', 'min:2', 'max:160'],
            'privacy_email' => ['required_if:operation,open', 'nullable', 'string', 'max:254', 'email:rfc'],
            'retention_days' => ['required', 'integer', 'between:1,365'],
            'authorized' => ['accepted_if:operation,open'],
        ], ['authorized.accepted_if' => 'Confirme a autorização da direção e os dados do aviso de privacidade.'], [
            'controller_name' => 'instituição responsável', 'privacy_email' => 'e-mail oficial', 'retention_days' => 'prazo de guarda',
        ]);
        $open = $fields['operation'] === 'open';
        $this->waitlists->configure($request->user(), $data['currentContext'], $data['unit'],
            Arr::only($fields, ['controller_name', 'privacy_email', 'retention_days']), $open);

        return $this->back($data, $open ? 'Inscrições abertas. O link está pronto para divulgação.' : 'Link reservado. Ative as inscrições para receber solicitações.');
    }

    public function preview(Request $request, int $unit): View
    {
        $data = $this->data($request, $unit, 'Prévia do formulário', 'manage');

        return view('waitlist.form', $data + ['preview' => true]);
    }

    public function pause(Request $request, int $unit): RedirectResponse
    {
        $data = $this->data($request, $unit, 'Lista de espera do núcleo', 'manage');
        $this->waitlists->pause($request->user(), $data['currentContext'], $data['unit']);

        return $this->back($data, 'Inscrições pausadas. Os pedidos recebidos continuam disponíveis para a secretaria.');
    }

    public function remove(Request $request, int $unit, int $entry): RedirectResponse
    {
        $data = $this->data($request, $unit, 'Lista de espera do núcleo', 'read');
        $this->waitlists->remove($request->user(), $data['currentContext'], $data['unit'], $entry);

        return $this->back($data, 'Solicitação retirada da lista.');
    }

    public function withdrawConsent(Request $request, int $unit, int $entry, string $purpose): RedirectResponse
    {
        $data = $this->data($request, $unit, 'Solicitação da lista de espera', 'read');
        $this->waitlists->withdrawConsent($request->user(), $data['currentContext'], $data['unit'], $entry, $purpose);

        return redirect()->route('waitlist.entries.show', ['entry' => $entry] + $data['listRoute'])
            ->with('status', 'Dados removidos a pedido da família. A solicitação permanece na lista.');
    }

    private function data(Request $request, int $id, string $title, ?string $ability = null): array
    {
        $actor = $request->user();
        $context = $this->contexts->current($actor);
        $filters = $request->validate(['region' => ['nullable', 'integer', 'min:1'], 'page' => ['nullable', 'integer', 'min:1']]);
        $unit = $this->contexts->query($actor, $context, LocalUnit::class)->with('region')->findOrFail($id);
        abort_if(isset($filters['region']) && (int) $filters['region'] !== $unit->region_id, 404);
        $permissions = $this->access->permissions($actor, $context, $unit);
        abort_unless($ability !== null ? $permissions[$ability] : in_array(true, $permissions, true), 403);
        $list = UnitWaitlist::where('local_unit_id', $unit->id)->first() ?? new UnitWaitlist;

        $unitRoute = ['unit' => $unit->id, 'region' => $unit->region_id];

        return [
            'structurePageTitle' => $title, 'pageKey' => 'units', 'unit' => $unit, 'region' => $unit->region, 'regions' => collect(),
            'currentContext' => $context, 'contextLabel' => $this->contexts->label($actor, $context),
            'unitRoute' => $unitRoute, 'listRoute' => $unitRoute + Arr::only($filters, ['page']),
            'permissions' => $permissions, 'list' => $list,
        ];
    }

    private function back(array $data, string $status): RedirectResponse
    {
        return redirect()->route('waitlist.index', $data['unitRoute'])->with('status', $status);
    }
}
