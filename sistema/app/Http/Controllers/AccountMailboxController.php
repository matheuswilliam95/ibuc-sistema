<?php

namespace App\Http\Controllers;

use App\Accounts\AccountInput;
use App\Accounts\LocalAccountMailbox;
use App\Support\EvaluationEnvironment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\ViewErrorBag;
use Illuminate\View\View;

final class AccountMailboxController extends Controller
{
    public function index(Request $request, LocalAccountMailbox $mailbox): View
    {
        abort_unless(EvaluationEnvironment::examplesEnabled(), 404);
        $email = AccountInput::email($request->query('email'));
        if ($email !== '') {
            $validation = validator(['email' => $email], ['email' => AccountInput::emailRules()]);
            if ($validation->fails()) {
                return view('accounts.mailbox', ['email' => '', 'messages' => collect()])
                    ->with('errors', (new ViewErrorBag)->put('default', $validation->errors()));
            }
        }

        return view('accounts.mailbox', ['email' => $email, 'messages' => $email ? $mailbox->messages($email) : collect()]);
    }

    public function open(Request $request, LocalAccountMailbox $mailbox): RedirectResponse
    {
        abort_unless(EvaluationEnvironment::examplesEnabled(), 404);
        $request->merge(['email' => AccountInput::email($request->input('email'))]);
        $data = $request->validate(['email' => AccountInput::emailRules(), 'message' => ['required', 'integer', 'min:1']]);
        $link = $mailbox->messages($data['email'])->firstWhere('id', (int) $data['message']);
        abort_unless($link, 404);
        $request->session()->put('ibuc.account_links.'.$link->purpose->value, Crypt::encryptString($mailbox->token($link)));

        return redirect()->route($link->purpose->route());
    }
}
