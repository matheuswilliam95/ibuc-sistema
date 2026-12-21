<?php

namespace App\Http\Controllers;

use App\Access\LeadershipAppointments;
use App\Accounts\AccountInput;
use App\Accounts\AccountLinks;
use App\Accounts\AccountSession;
use App\Accounts\LinkPurpose;
use App\Accounts\StaffInvitations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;

final class AccountLinkController extends Controller
{
    public function __construct(private readonly AccountLinks $links) {}

    public function invitation(Request $request): View
    {
        return $this->form($request, LinkPurpose::Invitation, 'invitation');
    }

    public function accept(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'unit_code' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'password' => AccountInput::passwordRules(),
        ]);
        $this->links->accept($this->token($request, LinkPurpose::Invitation), $data['unit_code'], $data['name'], $data['password']);
        $this->forget($request, LinkPurpose::Invitation);

        return redirect()->route('accounts.login')
            ->with('status', 'Se o cadastro pôde ser encaminhado, a confirmação foi enviada ao e-mail do convite.');
    }

    public function verification(Request $request): View
    {
        return $this->form($request, LinkPurpose::Verification, 'verification');
    }

    public function staffInvitation(Request $request, AccountSession $session): View
    {
        return $this->form($request, LinkPurpose::StaffInvitation, 'staff-invitation')
            ->with('signedIn', $session->user($request) !== null);
    }

    public function acceptStaff(Request $request, AccountSession $session, StaffInvitations $invitations): RedirectResponse
    {
        $user = $session->user($request);
        if ($user && $session->next($request, $user) === 'accounts.mfa.challenge') {
            return redirect()->route('accounts.mfa.challenge');
        }
        $data = $request->validate(['unit_code' => ['required', 'string', 'max:40'],
            'password' => $user ? ['exclude'] : AccountInput::passwordRules()]);
        $invitations->accept($user, $this->token($request, LinkPurpose::StaffInvitation), $data['unit_code'], $data['password'] ?? null);
        $this->forget($request, LinkPurpose::StaffInvitation);

        return redirect()->route($user ? 'accounts.home' : 'accounts.login')
            ->with('status', 'Convite aceito. Depois de confirmar o e-mail, aguarde a decisão sobre a atribuição.');
    }

    public function leadershipInvitation(Request $request, AccountSession $session): View
    {
        return $this->form($request, LinkPurpose::LeadershipInvitation, 'leadership-invitation')
            ->with('signedIn', $session->user($request) !== null);
    }

    public function acceptLeadership(Request $request, AccountSession $session, LeadershipAppointments $appointments): RedirectResponse
    {
        $user = $session->user($request);
        abort_if($request->user() && ! $user, 403);
        if ($user && $session->next($request, $user) === 'accounts.mfa.challenge') {
            return redirect()->route('accounts.mfa.challenge');
        }
        $request->merge(['email' => AccountInput::email($request->input('email'))]);
        $data = $request->validate(['email' => AccountInput::loginEmailRules(), 'password' => $user ? ['exclude'] : AccountInput::passwordRules()]);
        $appointments->accept($user, $this->token($request, LinkPurpose::LeadershipInvitation), $data['email'], $data['password'] ?? null);
        $this->forget($request, LinkPurpose::LeadershipInvitation);

        return redirect()->route($user ? 'accounts.home' : 'accounts.login')
            ->with('status', 'Conta confirmada. Entre para configurar o segundo fator e aguardar a aprovação da sua atribuição.');
    }

    public function verify(Request $request, AccountSession $session): RedirectResponse
    {
        $this->links->verify($this->token($request, LinkPurpose::Verification));
        $this->forget($request, LinkPurpose::Verification);
        $destination = $session->user($request) ? 'accounts.home' : 'accounts.login';

        return redirect()->route($destination)->with('status', 'E-mail confirmado. Entre para acompanhar seu pedido ou acessar seus contextos.');
    }

    public function notice(Request $request, AccountSession $session): View|RedirectResponse
    {
        $next = $session->next($request, $request->user());

        return $next === 'accounts.verification.notice' ? view('accounts.verification-notice') : redirect()->route($next);
    }

    public function resend(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->links->resendVerification($user);

        return redirect()->route('accounts.verification.notice')
            ->with('status', str_ends_with($user->pending_email ?? $user->email, '@example.invalid')
                ? 'Confira a mensagem mais recente para confirmar seu e-mail.'
                : 'Solicite à custódia a entrega do código mais recente.');
    }

    public function forgot(): View
    {
        return view('accounts.forgot');
    }

    public function sendReset(Request $request): RedirectResponse
    {
        $request->merge(['email' => AccountInput::email($request->input('email'))]);
        $data = $request->validate(['email' => AccountInput::emailRules()]);
        $this->links->requestReset($data['email']);

        return redirect()->route('accounts.forgot')
            ->with('status', 'Se for possível recuperar o acesso com esse e-mail, você receberá uma mensagem.');
    }

    public function resetForm(Request $request): View
    {
        return $this->form($request, LinkPurpose::PasswordReset, 'reset');
    }

    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate(['password' => AccountInput::passwordRules()]);
        $this->links->reset($this->token($request, LinkPurpose::PasswordReset), $data['password']);
        $this->forget($request, LinkPurpose::PasswordReset);

        return redirect()->route('accounts.login')->with('status', 'Senha atualizada. Entre com a nova senha.');
    }

    private function form(Request $request, LinkPurpose $purpose, string $view): View
    {
        return view('accounts.'.$view, [
            'imported' => $request->session()->has('ibuc.account_links.'.$purpose->value),
        ]);
    }

    private function token(Request $request, LinkPurpose $purpose): string
    {
        $key = 'ibuc.account_links.'.$purpose->value;
        if ($request->filled('link_token')) {
            $this->forget($request, $purpose);

            return $request->validate(['link_token' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/']],
                ['link_token.regex' => AccountLinks::UNAVAILABLE])['link_token'];
        }
        if ($request->session()->has($key)) {
            return Crypt::decryptString($request->session()->get($key));
        }

        return $request->validate(['link_token' => ['required']], ['link_token.required' => 'Informe o código da mensagem.'])['link_token'];
    }

    private function forget(Request $request, LinkPurpose $purpose): void
    {
        $request->session()->forget('ibuc.account_links.'.$purpose->value);
    }
}
