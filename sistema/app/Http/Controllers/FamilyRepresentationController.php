<?php

namespace App\Http\Controllers;

use App\Accounts\AccountSession;
use App\Representation\RepresentationReviews;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class FamilyRepresentationController extends Controller
{
    public function create(Request $request, AccountSession $session): View|RedirectResponse
    {
        $next = $session->next($request, $request->user());
        if (! in_array($next, ['accounts.request', 'access.contexts'], true)) {
            return redirect()->route($next);
        }
        $registration = $request->user()->registrationRequest()->with('invitation.localUnit')->firstOrFail();

        return view('representation.request-create', ['unit' => $registration->invitation->localUnit]);
    }

    public function store(Request $request, AccountSession $session, RepresentationReviews $reviews): RedirectResponse
    {
        $next = $session->next($request, $request->user());
        if (! in_array($next, ['accounts.request', 'access.contexts'], true)) {
            return redirect()->route($next);
        }
        $data = $request->validate(['dependent_code' => ['required', 'string', 'alpha_num:ascii', 'max:32']]);
        $reviews->submit($request->user(), $data['dependent_code']);

        return redirect()->route('accounts.request')->with('status', 'Seu pedido de vínculo está na fila de conferência do núcleo.');
    }
}
