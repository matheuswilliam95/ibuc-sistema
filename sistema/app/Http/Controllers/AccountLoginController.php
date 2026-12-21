<?php

namespace App\Http\Controllers;

use App\Accounts\AccountInput;
use App\Accounts\AccountSession;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class AccountLoginController extends Controller
{
    public function __construct(private readonly AccountSession $session) {}

    public function login(Request $request): View|RedirectResponse
    {
        $user = $this->session->user($request);

        return $user ? redirect()->route($this->session->next($request, $user)) : view('accounts.login');
    }

    public function authenticate(Request $request): RedirectResponse
    {
        $request->merge(['email' => AccountInput::email($request->input('email'))]);
        $data = $request->validate(['email' => AccountInput::loginEmailRules(), 'password' => ['required', 'string', 'max:72']]);
        $user = $this->session->authenticate($data['email'], $data['password']);
        if (! $user) {
            throw ValidationException::withMessages(['email' => 'Confira o e-mail e a senha.']);
        }
        AuditTrail::record(AuditAction::Login, $user->id, $user->id);
        $this->session->start($request, $user);

        return redirect()->route($this->session->next($request, $user));
    }

    public function home(Request $request): RedirectResponse
    {
        return redirect()->route($this->session->next($request, $request->user()));
    }

    public function pending(Request $request): View|RedirectResponse
    {
        $next = $this->session->next($request, $request->user());
        if (! in_array($next, ['accounts.request', 'access.contexts'], true)) {
            return redirect()->route($next);
        }

        $registration = $request->user()->registrationRequest()->with([
            'invitation.localUnit.region', 'representationRequests.guardianLink', 'representationRequests.disputes',
        ])->first();
        if (! $registration) {
            return redirect()->route($next);
        }

        return view('accounts.request', ['registration' => $registration, 'unit' => $registration->invitation->localUnit,
            'hasFamilyContext' => $next === 'access.contexts']);
    }
}
