<?php

namespace App\Http\Controllers;

use App\Accounts\AccountCredentials;
use App\Accounts\AccountInput;
use App\Accounts\AccountSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class AccountCredentialsController extends Controller
{
    public function __construct(
        private readonly AccountSession $session,
        private readonly AccountCredentials $credentials,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        return $this->checkpoint($request) ?? view('accounts.credentials', ['account' => $request->user()]);
    }

    public function password(Request $request): RedirectResponse
    {
        if ($redirect = $this->checkpoint($request)) {
            return $redirect;
        }
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:72'],
            'password' => AccountInput::passwordRules(),
        ]);
        $this->credentials->changePassword($request->user(), $data['current_password'], $data['password']);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('accounts.login')->with('status', 'Senha alterada. Entre novamente com a nova senha.');
    }

    public function email(Request $request): RedirectResponse
    {
        if ($redirect = $this->checkpoint($request)) {
            return $redirect;
        }
        $request->merge(['new_email' => AccountInput::email($request->input('new_email'))]);
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:72'],
            'new_email' => AccountInput::loginEmailRules(),
        ]);
        $this->credentials->requestEmailChange($request->user(), $data['current_password'], $data['new_email']);

        return redirect()->route('accounts.credentials')->with('status', 'Solicitação de confirmação registrada. Use o código destinado ao novo endereço.');
    }

    private function checkpoint(Request $request): ?RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->isPilotProvisioned(), 403);
        $next = $this->session->next($request, $actor);

        return in_array($next, ['accounts.mfa.setup', 'accounts.mfa.challenge'], true) ? redirect()->route($next) : null;
    }
}
