<?php

namespace App\Http\Controllers;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Access\DemoAccounts;
use App\Accounts\AccountSession;
use App\Accounts\HomologationAccess;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\AccessAssignment;
use App\Models\GuardianLink;
use App\Models\User;
use App\Representation\FamilyPower;
use App\Support\EvaluationEnvironment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class AccessContextController extends Controller
{
    private function viewData(string $title): array
    {
        return ['structurePageTitle' => $title, 'pageKey' => 'contexts', 'regions' => collect(), 'region' => null, 'currentContext' => null, 'contextLabel' => null, 'canCreateStructure' => false];
    }

    public function demo(): View|RedirectResponse
    {
        if (! EvaluationEnvironment::examplesEnabled()) {
            return redirect()->route('pwa.start');
        }

        return view('access.demo', $this->viewData('Avaliar os acessos') + [
            'accounts' => User::whereIn('demo_code', array_keys(DemoAccounts::NAMES))->where('is_active', true)->select('id', 'name', 'demo_code')->orderBy('name')->get(),
        ]);
    }

    public function enterDemo(Request $request): RedirectResponse
    {
        abort_unless(EvaluationEnvironment::examplesEnabled(), 404);
        $data = $request->validate(['account' => ['required', 'string', Rule::in(array_keys(DemoAccounts::NAMES))]]);
        $user = User::where('demo_code', $data['account'])->where('is_active', true)->firstOrFail();
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('access.contexts');
    }

    public function contexts(Request $request, AccessControl $access): View|RedirectResponse
    {
        if (! $request->user()) {
            return redirect()->route(EvaluationEnvironment::examplesEnabled() ? 'access.demo' : 'accounts.login');
        }

        $user = $request->user();

        return view('access.contexts', $this->viewData('Escolher contexto') + [
            'contexts' => $access->contexts($user),
            'pendingLeadership' => $access->hasPendingLeadership($user),
        ]);
    }

    public function start(Request $request, AccessControl $access): RedirectResponse
    {
        $actor = $request->user();
        if (! $actor) {
            return redirect()->route(! config('accounts.demo_enabled') && EvaluationEnvironment::examplesEnabled()
                ? 'access.demo' : 'accounts.login');
        }

        try {
            $context = $access->current($actor);
            $binding = $access->resolve($actor, $context);
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 403) {
                throw $exception;
            }
            $request->session()->forget(AccessControl::SESSION_KEY);

            return redirect()->route('access.contexts');
        }

        return redirect()->route($this->landing($binding));
    }

    public function activate(Request $request, AccessControl $access): RedirectResponse
    {
        abort_unless($request->user(), 401);
        $data = $request->validate(['kind' => ['required', Rule::in(['assignment', 'family'])], 'reference_id' => ['required', 'integer', 'min:1']]);
        $context = new AccessContext($request->user()->id, $data['kind'], (int) $data['reference_id']);
        $binding = $access->resolve($request->user(), $context);
        AuditTrail::record(AuditAction::ContextActivated, $request->user()->id, scope: $binding, context: $context);
        $request->session()->regenerate();
        $request->session()->put(AccessControl::SESSION_KEY, $context->toArray());

        return redirect()->route($this->landing($binding));
    }

    private function landing(AccessAssignment|GuardianLink $binding): string
    {
        return match (true) {
            $binding instanceof AccessAssignment => 'home.work',
            $binding->allows(FamilyPower::View) => 'home.family',
            default => 'access.family',
        };
    }

    public function logout(Request $request): RedirectResponse
    {
        $accountLogin = config('accounts.demo_enabled') && $request->session()->has(AccountSession::KEY);
        $accountGate = app(HomologationAccess::class)->grantedByAccount($request);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $response = redirect()->route(! $accountLogin && EvaluationEnvironment::examplesEnabled() ? 'access.demo' : 'accounts.login');
        if ($accountGate) {
            $response->withCookie(Cookie::forget(HomologationAccess::COOKIE, '/'));
        }

        return $response;
    }
}
