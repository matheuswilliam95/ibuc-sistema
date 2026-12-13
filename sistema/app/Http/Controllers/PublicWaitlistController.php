<?php

namespace App\Http\Controllers;

use App\Models\UnitWaitlist;
use App\Models\UnitWaitlistEntry;
use App\Profiles\ProfilePages;
use App\Waitlist\UnitWaitlists;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class PublicWaitlistController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        $list = $this->openList($token);

        return response()->view('waitlist.form', [
            'list' => $list,
            'unit' => $list->localUnit,
            'received' => $request->session()->get('waitlist_received') === $token,
        ]);
    }

    public function store(Request $request, string $token, UnitWaitlists $waitlists): RedirectResponse|Response
    {
        $list = $this->openList($token);
        $input = Arr::only($request->post(), [
            'guardian_name', 'guardian_relationship', 'guardian_phone', 'guardian_additional_phone', 'guardian_email', 'address',
            'child_name', 'birth_date', 'child_sex', 'health', 'health_consent', 'denomination', 'denomination_consent',
            'consent', 'notice_version', 'notice_text_version',
        ]);
        $data = $input;
        if (is_string($data['birth_date'] ?? null)) {
            $data['birth_date'] = preg_replace('/\A([0-9]{2})(\/?)([0-9]{2})\2([0-9]{4})\z/', '$4-$3-$1', $data['birth_date']);
        }
        $today = now($list->localUnit->region->timezone)->toDateString();
        $validator = Validator::make($data, [
            'guardian_name' => ['required', 'string', 'min:2', 'max:120'],
            'guardian_relationship' => ['required', Rule::in(array_keys(UnitWaitlistEntry::RELATIONSHIPS))],
            'guardian_phone' => ['bail', 'required', 'string', ProfilePages::PHONE, 'regex:/\d/'],
            'guardian_additional_phone' => ['bail', 'nullable', 'string', ProfilePages::PHONE, 'regex:/\d/'],
            'guardian_email' => ['nullable', 'string', 'max:254', 'email:rfc'],
            'address' => ['nullable', 'string', 'max:254'],
            'child_name' => ['required', 'string', 'min:2', 'max:120'],
            'birth_date' => ['required', 'date_format:Y-m-d', 'after:1900-01-01', 'before_or_equal:'.$today],
            'child_sex' => ['nullable', Rule::in(array_keys(UnitWaitlistEntry::SEXES))],
            'health_consent' => ['sometimes', 'accepted'],
            'health' => ['prohibited_unless:health_consent,yes,on,1,true', 'nullable', 'string', 'max:500'],
            'denomination_consent' => ['sometimes', 'accepted'],
            'denomination' => ['prohibited_unless:denomination_consent,yes,on,1,true', 'nullable', 'string', 'max:160'],
            'consent' => ['accepted'],
            'notice_version' => ['required', 'integer', 'min:1'],
            'notice_text_version' => ['required', 'integer', Rule::in(UnitWaitlists::NOTICE_TEXT_VERSION)],
        ], [
            'guardian_name.required' => 'Preencha o nome completo do responsável.',
            'guardian_relationship.required' => 'Selecione seu vínculo com a criança ou adolescente.',
            'child_name.required' => 'Preencha o nome completo da criança ou adolescente.',
            'guardian_phone.*' => 'Informe um telefone com DDD.',
            'guardian_additional_phone.*' => 'Informe um segundo telefone com DDD.',
            'guardian_email.email' => 'Informe um e-mail válido.',
            'birth_date.required' => 'Preencha a data de nascimento da criança ou adolescente.',
            'birth_date.*' => 'Informe uma data de nascimento válida.',
            'child_sex.in' => 'Selecione Masculino ou Feminino no campo sexo da criança ou adolescente.',
            'health.prohibited_unless' => 'Para informar dados de saúde, marque a autorização de saúde.',
            'health_consent.accepted' => 'Marque a autorização de saúde ou deixe essa opção em branco.',
            'denomination.prohibited_unless' => 'Para informar a denominação, marque a autorização de denominação.',
            'denomination_consent.accepted' => 'Marque a autorização de denominação ou deixe essa opção em branco.',
            'consent.accepted' => 'Confirme que é responsável legal e autorize o uso dos dados para esta lista.',
            'notice_version.*' => 'O aviso de privacidade precisa ser conferido antes do envio.',
            'notice_text_version.*' => 'O aviso de privacidade mudou. Leia o novo aviso e confirme antes de enviar.',
        ], [
            'guardian_name' => 'nome do responsável', 'guardian_relationship' => 'vínculo com a criança',
            'guardian_email' => 'e-mail', 'child_name' => 'nome da criança ou adolescente',
            'address' => 'endereço', 'child_sex' => 'sexo da criança ou adolescente',
            'health' => 'informações de saúde', 'denomination' => 'denominação',
        ]);

        $phones = [];
        $validator->after(function ($validator) use ($input, &$phones): void {
            foreach (['guardian_phone' => 'Informe um telefone com DDD.', 'guardian_additional_phone' => 'Informe um segundo telefone com DDD.'] as $field => $error) {
                if (! isset($input[$field]) || $validator->errors()->has($field)) {
                    continue;
                }
                $phone = $this->phone($input[$field]);
                if ($phone === null) {
                    $validator->errors()->add($field, $error);
                } else {
                    $phones[$field] = $phone;
                }
            }
        });

        try {
            $fields = $validator->validate();
            $waitlists->submit($token, array_replace($fields, $phones));
        } catch (ValidationException $exception) {
            $list = $this->openList($token);
            $values = array_filter(Arr::only($input, [
                'guardian_name', 'guardian_relationship', 'guardian_phone', 'guardian_additional_phone',
                'guardian_email', 'address', 'child_name', 'birth_date', 'child_sex',
            ]), 'is_string');
            if (isset($values['birth_date'])) {
                $values['birth_date'] = preg_replace('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', '$3/$2/$1', $values['birth_date']);
            }

            return response()->view('waitlist.form', [
                'list' => $list, 'unit' => $list->localUnit,
                'values' => array_map(fn (string $value): string => mb_substr($value, 0, 254), $values),
                'errors' => new MessageBag($exception->errors()),
            ], 422);
        }

        return redirect()->route('waitlist.public.show', ['token' => $token], 303)->with('waitlist_received', $token);
    }

    private function openList(string $token): UnitWaitlist
    {
        return UnitWaitlist::where('public_token', $token)->where('is_open', true)->with('localUnit.region')->firstOrFail();
    }

    private function phone(string $input): ?string
    {
        $compact = preg_replace('/[(). -]/', '', $input);
        $phone = match (true) {
            preg_match('/\A[1-9]\d{9,10}\z/', $compact) === 1 => '+55'.$compact,
            preg_match('/\A55[1-9]\d{9,10}\z/', $compact) === 1 => '+'.$compact,
            default => $compact,
        };
        $pattern = str_starts_with($phone, '+55') ? '/\A\+55[1-9]\d{9,10}\z/' : '/\A\+[1-9]\d{9,14}\z/';

        return preg_match($pattern, $phone) === 1 ? $phone : null;
    }
}
