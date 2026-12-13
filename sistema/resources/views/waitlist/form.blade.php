@extends('layouts.account', ['title' => 'Lista de espera'])

@section('account-body')
    @php
        $preview = $preview ?? false;
        $values = $values ?? [];
    @endphp
    <header class="account-topbar">
        <div class="account-brand">
            <img src="{{ asset('brand/ibuc-original.png') }}" width="101" height="60" alt="IBUC">
            <span>Instituto Bíblico Único Caminho</span>
        </div>
    </header>
    <main id="conteudo" class="account-shell" tabindex="-1">
        <article class="panel account-panel">
            <x-ui.form-header title="Lista de espera" :description="$unit->name.' · '.$unit->region->name" icon="list" page-title />
            <div class="account-stack">
                @if($preview)
                    <x-ui.alert tone="info" title="Prévia interna">Os campos estão desativados para a apresentação.</x-ui.alert>
                @endif
                @if($received ?? false)
                    <div role="status"><x-ui.alert tone="success" title="Solicitação recebida">Quando houver vaga, a secretaria fará contato e conferirá a representação da criança ou adolescente.</x-ui.alert></div>
                    <x-ui.button :href="route('waitlist.public.show', ['token' => $list->public_token])" variant="secondary" icon="plus">Inscrever outro filho</x-ui.button>
                @else
                    @include('accounts.feedback')
                    <p>Envie um pedido para cada criança ou adolescente. A matrícula será tratada em outra etapa, conforme a disponibilidade de vagas.</p>

                    <form method="POST" @unless($preview) action="{{ route('waitlist.public.store', ['token' => $list->public_token]) }}" @endunless class="account-form">
                        @unless($preview)
                            @csrf
                            <input type="hidden" name="notice_version" value="{{ $list->notice_version }}">
                            <input type="hidden" name="notice_text_version" value="{{ \App\Waitlist\UnitWaitlists::NOTICE_TEXT_VERSION }}">
                        @endunless
                        <fieldset class="account-stack" @disabled($preview)>
                            <legend><strong>Dados do responsável</strong></legend>
                            <x-ui.input name="guardian_name" label="Seu nome completo" maxlength="120" autocomplete="name"
                                :value="$values['guardian_name'] ?? ''" :error="$errors->first('guardian_name')" required />
                            <x-ui.select name="guardian_relationship" label="Seu vínculo com a criança ou adolescente" icon="users"
                                :error="$errors->first('guardian_relationship')" required>
                                <option value="">Selecione seu vínculo</option>
                                @foreach(\App\Models\UnitWaitlistEntry::RELATIONSHIPS as $key => $label)
                                    <option value="{{ $key }}" @selected(($values['guardian_relationship'] ?? null) === $key)>{{ $label }}</option>
                                @endforeach
                            </x-ui.select>
                            <x-ui.input type="tel" name="guardian_phone" label="Telefone ou WhatsApp com DDD" maxlength="24" autocomplete="tel"
                                :value="$values['guardian_phone'] ?? ''" :error="$errors->first('guardian_phone')" required />
                            <x-ui.input type="tel" name="guardian_additional_phone" label="Segundo telefone de contato com DDD" maxlength="24"
                                :value="$values['guardian_additional_phone'] ?? ''" :error="$errors->first('guardian_additional_phone')" optional />
                            <x-ui.input type="email" name="guardian_email" label="Seu e-mail" maxlength="254" autocomplete="email"
                                :value="$values['guardian_email'] ?? ''" :error="$errors->first('guardian_email')" optional />
                            <x-ui.textarea name="address" label="Endereço residencial" icon="pin" maxlength="254" :rows="2"
                                hint="Informe rua, número, complemento, bairro, cidade e UF." :error="$errors->first('address')" optional>{{ $values['address'] ?? '' }}</x-ui.textarea>
                        </fieldset>
                        <fieldset class="account-stack" @disabled($preview)>
                            <legend><strong>Dados da criança ou adolescente</strong></legend>
                            <x-ui.input name="child_name" label="Nome completo da criança ou adolescente" maxlength="120" autocomplete="off"
                                :value="$values['child_name'] ?? ''" :error="$errors->first('child_name')" required />
                            <x-ui.input type="date" name="birth_date" label="Data de nascimento" :max="now($unit->region->timezone)->toDateString()"
                                :value="$values['birth_date'] ?? ''" :error="$errors->first('birth_date')" required />
                            <x-ui.select name="child_sex" label="Sexo da criança ou adolescente" icon="user" :error="$errors->first('child_sex')">
                                <option value="">Prefiro não informar</option>
                                @foreach(\App\Models\UnitWaitlistEntry::SEXES as $key => $label)
                                    <option value="{{ $key }}" @selected(($values['child_sex'] ?? null) === $key)>{{ $label }}</option>
                                @endforeach
                            </x-ui.select>
                        </fieldset>
                        <fieldset class="account-stack" @disabled($preview)>
                            <legend><strong>Uso dos dados</strong></legend>
                            <p>A instituição responsável é {{ $list->controller_name ?? 'Instituição a confirmar' }}. A secretaria autorizada do núcleo usa os dados de identificação e contato para manter a lista e avisar sobre vagas.</p>
                            <p>Saúde e denominação são opcionais, têm autorizações próprias e não mudam a posição na lista.</p>
                            <p>O pedido fica guardado por até {{ $list->retention_days }} dias a partir do envio.
                                @if($list->privacy_email)
                                    Para consultar ou corrigir seus dados, revogar uma autorização ou retirar o pedido, escreva para <a href="mailto:{{ $list->privacy_email }}">{{ $list->privacy_email }}</a>.
                                @endif
                            </p>
                            <label class="representation-choice" for="consent">
                                <input type="checkbox" id="consent" name="consent" value="1" required
                                    @if($errors->has('consent')) aria-invalid="true" aria-describedby="consent-error" @endif>
                                <span>Confirmo que sou mãe, pai ou responsável legal e autorizo o uso dos dados para a lista de espera e o contato sobre vagas.</span>
                            </label>
                            @if($errors->has('consent'))
                                <p id="consent-error" class="field__message field__message--error">{{ $errors->first('consent') }}</p>
                            @endif
                        </fieldset>
                        @if($errors->any() && ! $preview)
                            <p>Ao reenviar, preencha novamente as informações de saúde ou denominação que deseja autorizar.</p>
                        @endif
                        <fieldset class="account-stack" @disabled($preview)>
                            <legend><strong>Autorização para dados de saúde</strong></legend>
                            <label class="representation-choice" for="health_consent">
                                <input type="checkbox" id="health_consent" name="health_consent" value="1"
                                    @if($errors->has('health_consent')) aria-invalid="true" aria-describedby="health-consent-error" @endif>
                                <span>{{ \App\Waitlist\UnitWaitlists::HEALTH_CONSENT }}</span>
                            </label>
                            @if($errors->has('health_consent'))
                                <p id="health-consent-error" class="field__message field__message--error">{{ $errors->first('health_consent') }}</p>
                            @endif
                            <x-ui.textarea name="health" label="Alergias ou condições de saúde" icon="heart" maxlength="500" autocomplete="off"
                                hint="Se autorizou, informe apenas condições relevantes para o cuidado, como alergias, asma ou intolerância à lactose."
                                :error="$errors->first('health')" optional />
                        </fieldset>
                        <fieldset class="account-stack" @disabled($preview)>
                            <legend><strong>Autorização para dados de denominação</strong></legend>
                            <label class="representation-choice" for="denomination_consent">
                                <input type="checkbox" id="denomination_consent" name="denomination_consent" value="1"
                                    @if($errors->has('denomination_consent')) aria-invalid="true" aria-describedby="denomination-consent-error" @endif>
                                <span>{{ \App\Waitlist\UnitWaitlists::DENOMINATION_CONSENT }}</span>
                            </label>
                            @if($errors->has('denomination_consent'))
                                <p id="denomination-consent-error" class="field__message field__message--error">{{ $errors->first('denomination_consent') }}</p>
                            @endif
                            <x-ui.input name="denomination" label="Igreja ou denominação que a criança ou adolescente frequenta" icon="building"
                                maxlength="160" autocomplete="off" hint="Preencha se tiver marcado a autorização de denominação."
                                :error="$errors->first('denomination')" optional />
                        </fieldset>
                        <x-ui.button type="submit" icon="check" :disabled="$preview">Enviar solicitação</x-ui.button>
                    </form>
                @endif
                @if($preview)
                    <x-ui.button :href="route('waitlist.index', $unitRoute)" variant="secondary" icon="arrow-left">Voltar à lista de espera</x-ui.button>
                @endif
            </div>
        </article>
    </main>
@endsection
