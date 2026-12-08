<?php

namespace App\Http\Controllers;

use App\Access\AccessControl;
use App\Accounts\AccountInput;
use App\Accounts\AccountLinks;
use App\Accounts\LinkPurpose;
use App\Models\AccountLink;
use App\Models\Region;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class InvitationsController extends Controller
{
    public function __construct(private readonly AccessControl $access, private readonly AccountLinks $links) {}

    public function index(Request $request): View
    {
        $data = $this->data($request);
        $invitations = AccountLink::where('purpose', LinkPurpose::Invitation)
            ->whereIn('local_unit_id', $data['units']->modelKeys())
            ->with('localUnit:id,name,code')->latest('id')->simplePaginate(20)->withQueryString();

        return view('accounts.invitations', $data + ['invitations' => $invitations, 'structurePageTitle' => 'Convites']);
    }

    public function create(Request $request): View
    {
        return view('accounts.invitation-create', $this->data($request) + ['structurePageTitle' => 'Novo convite']);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => AccountInput::email($request->input('email'))]);
        $data = $request->validate(['email' => AccountInput::emailRules(), 'local_unit_id' => ['required', 'integer', 'min:1']]);
        $viewData = $this->data($request);
        abort_unless($viewData['units']->contains('id', (int) $data['local_unit_id']), 404);
        $this->links->invite($request->user(), $viewData['currentContext'], (int) $data['local_unit_id'], $data['email']);

        return redirect()->route('accounts.invitations', ['region' => $viewData['region']->id])
            ->with('status', 'Convite disponível na caixa de demonstração do destinatário.');
    }

    private function data(Request $request): array
    {
        $user = $request->user();
        $context = $this->access->current($user);
        $units = $this->links->unitsFor($user, $context);
        $filter = $request->validate(['region' => ['nullable', 'integer', 'min:1']]);
        $regions = $this->access->query($user, $context, Region::class);
        $region = isset($filter['region']) ? $regions->findOrFail($filter['region']) : $regions->firstOrFail();

        return [
            'pageKey' => 'invitations', 'regions' => collect(), 'region' => $region,
            'currentContext' => $context, 'contextLabel' => $this->access->label($user, $context),
            'units' => $units->where('region_id', $region->id)->orderBy('name')->get(),
        ];
    }
}
