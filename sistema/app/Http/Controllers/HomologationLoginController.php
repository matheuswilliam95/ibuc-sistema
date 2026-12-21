<?php

namespace App\Http\Controllers;

use App\Accounts\AccountInput;
use App\Accounts\AccountSession;
use App\Accounts\HomologationAccess;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Http\Middleware\EnsureStructureDemo;
use App\Support\EvaluationEnvironment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class HomologationLoginController extends Controller
{
    public function __construct(private readonly HomologationAccess $access) {}

    public function show(Request $request): View|RedirectResponse
    {
        $this->assertAvailable($request);

        return $this->access->allows($request) ? redirect()->route('accounts.login') : view('accounts.homologation-login');
    }

    public function enter(Request $request, AccountSession $session): RedirectResponse
    {
        $this->assertAvailable($request);
        $credentials = $request->validate([
            'homologation_user' => ['required', 'string', 'max:254'],
            'homologation_password' => ['required', 'string', 'max:160'],
        ]);
        $cookie = $this->access->grant($credentials['homologation_user'], $credentials['homologation_password']);

        if ($cookie) {
            return redirect()->route('accounts.login')->withCookie($cookie);
        }
        if (config('accounts.demo_enabled') && str_contains($credentials['homologation_user'], '@')) {
            app(EnsureStructureDemo::class)->assertDedicatedDatabase();
            $email = AccountInput::email($credentials['homologation_user']);
            $account = $session->authenticate($email, $credentials['homologation_password'], pilotOnly: true);
            if ($account) {
                AuditTrail::record(AuditAction::Login, $account->id, $account->id);
                $session->start($request, $account);

                return redirect()->route($session->next($request, $account))->withCookie($this->access->grantAccount($account));
            }
        }

        throw ValidationException::withMessages(['homologation_password' => 'Confira o usuário ou e-mail e a senha.']);
    }

    public function verify(Request $request): Response
    {
        abort_unless($request->server('IBUC_HOMOLOGATION_CHECK') === '1' && EvaluationEnvironment::isHomologationOrigin($request), 404);

        return response('', $this->access->allows($request) ? 204 : 401, ['Cache-Control' => 'no-store']);
    }

    private function assertAvailable(Request $request): void
    {
        abort_unless(EvaluationEnvironment::isHomologationOrigin($request) && $this->access->configured(), 404);
    }
}
