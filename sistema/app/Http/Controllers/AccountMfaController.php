<?php

namespace App\Http\Controllers;

use App\Access\AccessControl;
use App\Accounts\AccountSession;
use App\Accounts\MultiFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;

final class AccountMfaController extends Controller
{
    private const SECRET = 'ibuc.mfa_enrollment';

    private const CODES = 'ibuc.mfa_new_codes';

    public function __construct(
        private readonly AccountSession $session,
        private readonly MultiFactor $factor,
    ) {}

    public function setup(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->checkpoint($request, 'accounts.mfa.setup')) {
            return $redirect;
        }
        $encrypted = $request->session()->get(self::SECRET);
        $secret = $encrypted ? Crypt::decryptString($encrypted) : null;

        return view('accounts.mfa-setup', [
            'secret' => $secret,
            'qr' => $secret ? $this->factor->qr($request->user(), $secret) : null,
        ]);
    }

    public function start(Request $request): RedirectResponse
    {
        if ($redirect = $this->checkpoint($request, 'accounts.mfa.setup')) {
            return $redirect;
        }
        if (! $request->session()->has(self::SECRET)) {
            $request->session()->put(self::SECRET, Crypt::encryptString($this->factor->newSecret()));
        }

        return redirect()->route('accounts.mfa.setup');
    }

    public function enable(Request $request): RedirectResponse
    {
        if ($redirect = $this->checkpoint($request, 'accounts.mfa.setup')) {
            return $redirect;
        }
        $encrypted = $request->session()->get(self::SECRET);
        abort_unless($encrypted, 403);
        $data = $request->validate(['mfa_code' => ['required', 'string', 'regex:/\A[0-9]{6}\z/']],
            ['mfa_code.regex' => 'Digite os seis dígitos do autenticador.']);
        [$user, $codes] = $this->factor->enable($request->user(), Crypt::decryptString($encrypted), $data['mfa_code']);
        $request->session()->forget(self::SECRET);
        $this->session->passMfa($request, $user);
        $request->session()->flash(self::CODES, Crypt::encryptString(json_encode($codes, JSON_THROW_ON_ERROR)));

        return redirect()->route('accounts.mfa.codes');
    }

    public function codes(Request $request): View|RedirectResponse
    {
        $encrypted = $request->session()->pull(self::CODES);
        if (! $encrypted || ! $request->session()->get(AccountSession::KEY.'.mfa')
            || ! app(AccessControl::class)->requiresGlobalMfa($request->user())) {
            return redirect()->route('accounts.home');
        }

        return view('accounts.mfa-codes', ['codes' => json_decode(Crypt::decryptString($encrypted), true, flags: JSON_THROW_ON_ERROR)]);
    }

    public function challenge(Request $request): View|RedirectResponse
    {
        return $this->challengeForm($request, false);
    }

    public function recovery(Request $request): View|RedirectResponse
    {
        return $this->challengeForm($request, true);
    }

    public function verify(Request $request): RedirectResponse
    {
        return $this->submitChallenge($request, false);
    }

    public function useRecovery(Request $request): RedirectResponse
    {
        return $this->submitChallenge($request, true);
    }

    private function challengeForm(Request $request, bool $recovery): View|RedirectResponse
    {
        return $this->checkpoint($request, 'accounts.mfa.challenge') ?? view('accounts.mfa-challenge', ['recovery' => $recovery]);
    }

    private function submitChallenge(Request $request, bool $recovery): RedirectResponse
    {
        if ($redirect = $this->checkpoint($request, 'accounts.mfa.challenge')) {
            return $redirect;
        }
        $field = $recovery ? 'recovery_code' : 'mfa_code';
        $pattern = $recovery ? '/\A[0-9a-fA-F]{20}\z/' : '/\A[0-9]{6}\z/';
        $data = $request->validate([$field => ['required', 'string', 'regex:'.$pattern]],
            [$field.'.regex' => $recovery ? 'Confira o código de recuperação de 20 caracteres.' : 'Digite os seis dígitos do autenticador.']);
        $user = $this->factor->challenge($request->user(), $data[$field], $recovery);
        $this->session->passMfa($request, $user);

        return redirect()->route('access.contexts');
    }

    private function checkpoint(Request $request, string $step): ?RedirectResponse
    {
        $next = $this->session->next($request, $request->user());
        if ($next !== $step) {
            return redirect()->route($next);
        }
        if ($this->session->recentlyAuthenticated($request)) {
            return null;
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('accounts.login')->with('status', 'Entre novamente para concluir a autenticação.');
    }
}
