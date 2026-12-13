@extends('layouts.account', ['title' => 'Lista de espera'])

@section('account-body-class', 'waitlist-page')

@section('account-body')
    @php
        $preview = $preview ?? false;
        $values = $values ?? [];
    @endphp
    <header class="account-topbar waitlist-topbar">
        <div class="account-brand">
            <img src="{{ asset('brand/ibuc-original.png') }}" width="101" height="60" alt="IBUC">
            <span>Instituto Bíblico Único Caminho</span>
        </div>
    </header>

    <main id="conteudo" class="waitlist-shell" tabindex="-1">
        <header class="panel waitlist-hero">
            <div class="waitlist-hero-copy">
                <p class="waitlist-location"><x-ui.icon name="pin" :size="18" /> {{ $unit->name }} · {{ $unit->region->name }}</p>
                <h1>Lista de espera do IBUC</h1>
                @unless($received ?? false)
                    <p>Quer uma vaga no IBUC? Envie um pedido por criança ou adolescente. A secretaria vai falar com você quando houver vaga.</p>
                @endunless
            </div>
            <div class="waitlist-hero-visual">
                <img src="{{ asset('brand/entrada-estudo-biblico.webp') }}" width="1122" height="1402" alt="">
            </div>
        </header>

        @if($preview)
            <x-ui.alert tone="info" title="Prévia interna">Os campos estão desativados para a apresentação.</x-ui.alert>
        @endif

        @if($received ?? false)
            <div role="status">
                <x-ui.alert tone="success" title="Solicitação recebida">Quando houver vaga, a secretaria fará contato e conferirá a representação da criança ou adolescente.</x-ui.alert>
            </div>
            <div>
                <x-ui.button :href="route('waitlist.public.show', ['token' => $list->public_token])" variant="secondary" icon="plus">Enviar pedido para outra criança</x-ui.button>
            </div>
        @else
            <div id="waitlist-errors" class="waitlist-error-notice" role="alert" tabindex="-1" @unless($errors->any()) hidden @endunless>
                <x-ui.alert tone="danger" title="Confira os campos antes de enviar">
                    <ul class="waitlist-error-list" data-waitlist-errors>
                        @foreach($errors->getMessages() as $field => $messages)
                            @foreach($messages as $error)
                                <li data-waitlist-error-field="{{ $field }}">{{ $error }}</li>
                            @endforeach
                        @endforeach
                    </ul>
                </x-ui.alert>
                <button type="button" class="icon-button waitlist-error-dismiss" aria-label="Fechar o alerta de preenchimento" data-waitlist-dismiss hidden>
                    <x-ui.icon name="close" :size="18" />
                </button>
            </div>

            <form method="POST" @unless($preview) action="{{ route('waitlist.public.store', ['token' => $list->public_token]) }}" data-waitlist-form @endunless class="waitlist-form">
                @unless($preview)
                    @csrf
                    <input type="hidden" name="notice_version" value="{{ $list->notice_version }}">
                    <input type="hidden" name="notice_text_version" value="{{ \App\Waitlist\UnitWaitlists::NOTICE_TEXT_VERSION }}">
                @endunless

                <div class="panel waitlist-card waitlist-card--guardian">
                    <header class="waitlist-card-heading">
                        <img class="waitlist-section-art" src="{{ asset('brand/lista-de-espera/responsaveis.webp') }}"
                            width="80" height="80" alt="" decoding="async">
                        <div>
                            <h2 id="waitlist-guardian-title">Dados do responsável</h2>
                            <p>Coloque aqui os seus dados, como mãe, pai ou responsável legal.</p>
                        </div>
                    </header>
                    <fieldset class="waitlist-fields" aria-labelledby="waitlist-guardian-title" @disabled($preview)>
                        <div class="waitlist-field-grid">
                            <x-ui.input name="guardian_name" label="Nome completo do responsável" icon="user" minlength="2" maxlength="120" autocomplete="section-responsavel name"
                                :value="$values['guardian_name'] ?? ''" :error="$errors->first('guardian_name')" required />
                            <x-ui.select name="guardian_relationship" label="Seu vínculo com a criança ou adolescente" icon="users"
                                :error="$errors->first('guardian_relationship')" required>
                                <option value="">Selecione seu vínculo</option>
                                @foreach(\App\Models\UnitWaitlistEntry::RELATIONSHIPS as $key => $label)
                                    <option value="{{ $key }}" @selected(($values['guardian_relationship'] ?? null) === $key)>{{ $label }}</option>
                                @endforeach
                            </x-ui.select>
                            <x-ui.input type="tel" name="guardian_phone" label="Seu telefone ou WhatsApp com DDD" maxlength="24" autocomplete="section-responsavel tel"
                                placeholder="(00) 00000-0000" data-waitlist-mask="phone"
                                :value="$values['guardian_phone'] ?? ''" :error="$errors->first('guardian_phone')" required />
                            <x-ui.input type="tel" name="guardian_additional_phone" label="Segundo telefone de contato com DDD" maxlength="24"
                                placeholder="(00) 00000-0000" data-waitlist-mask="phone"
                                :value="$values['guardian_additional_phone'] ?? ''" :error="$errors->first('guardian_additional_phone')" optional />
                        </div>
                        <x-ui.input type="email" name="guardian_email" label="Seu e-mail" maxlength="254" autocomplete="section-responsavel email"
                            :value="$values['guardian_email'] ?? ''" :error="$errors->first('guardian_email')" optional />
                        <x-ui.textarea name="address" label="Endereço residencial do responsável" icon="pin" maxlength="254" :rows="2"
                            hint="Informe rua, número, complemento, bairro, cidade e UF." :error="$errors->first('address')" optional>{{ $values['address'] ?? '' }}</x-ui.textarea>
                    </fieldset>
                </div>

                <div class="panel waitlist-card waitlist-card--child">
                    <header class="waitlist-card-heading">
                        <img class="waitlist-section-art" src="{{ asset('brand/lista-de-espera/criancas.webp') }}"
                            width="80" height="80" alt="" decoding="async">
                        <div>
                            <h2 id="waitlist-child-title">Dados da criança ou adolescente</h2>
                            <p>Escreva os dados de quem vai participar das atividades do IBUC.</p>
                        </div>
                    </header>
                    <fieldset class="waitlist-fields" aria-labelledby="waitlist-child-title" @disabled($preview)>
                        <x-ui.input name="child_name" label="Nome completo da criança ou adolescente" icon="user" minlength="2" maxlength="120" autocomplete="off"
                            :value="$values['child_name'] ?? ''" :error="$errors->first('child_name')" required />
                        <div class="waitlist-field-grid">
                            <x-ui.input name="birth_date" label="Data de nascimento" icon="calendar" inputmode="numeric" maxlength="10" autocomplete="off"
                                placeholder="DD/MM/AAAA" hint="Digite os números na ordem de dia, mês e ano."
                                pattern="(?:[0-9]{2}/[0-9]{2}/[0-9]{4}|[0-9]{8})"
                                data-waitlist-mask="date" data-latest-date="{{ now($unit->region->timezone)->toDateString() }}"
                                :value="$values['birth_date'] ?? ''" :error="$errors->first('birth_date')" required />
                            <x-ui.select name="child_sex" label="Sexo da criança ou adolescente" icon="user" hint="Campo opcional." :error="$errors->first('child_sex')">
                                <option value="" disabled hidden @selected(! isset(\App\Models\UnitWaitlistEntry::SEXES[$values['child_sex'] ?? '']))>Selecione</option>
                                @foreach(\App\Models\UnitWaitlistEntry::SEXES as $key => $label)
                                    <option value="{{ $key }}" @selected(($values['child_sex'] ?? null) === $key)>{{ $label }}</option>
                                @endforeach
                            </x-ui.select>
                        </div>

                        <div class="waitlist-extras">
                            <p>Saúde e denominação são opcionais, têm autorizações próprias e não mudam a posição na lista.</p>
                            @if($errors->any() && ! $preview)
                                <p>Ao reenviar, preencha novamente as informações de saúde ou denominação que deseja autorizar.</p>
                            @endif

                            <details class="waitlist-disclosure" @if($errors->hasAny(['health_consent', 'health'])) open @endif>
                                <summary>
                                    <x-ui.icon name="heart" :size="20" />
                                    <span>Saúde e alergias <small>Opcional</small></span>
                                    <x-ui.icon class="waitlist-chevron" name="chevron-down" :size="16" />
                                </summary>
                                <div class="waitlist-disclosure-body">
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
                                        data-waitlist-consent="health_consent" data-consent-message="Marque a autorização de saúde para enviar estas informações."
                                        :error="$errors->first('health')" optional />
                                </div>
                            </details>

                            <details class="waitlist-disclosure" @if($errors->hasAny(['denomination_consent', 'denomination'])) open @endif>
                                <summary>
                                    <x-ui.icon name="building" :size="20" />
                                    <span>Igreja ou denominação <small>Opcional</small></span>
                                    <x-ui.icon class="waitlist-chevron" name="chevron-down" :size="16" />
                                </summary>
                                <div class="waitlist-disclosure-body">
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
                                        data-waitlist-consent="denomination_consent" data-consent-message="Marque a autorização de denominação para enviar esta informação."
                                        :error="$errors->first('denomination')" optional />
                                </div>
                            </details>
                        </div>
                    </fieldset>
                </div>

                <div class="panel waitlist-card">
                    <header class="waitlist-card-heading">
                        <img class="waitlist-section-art" src="{{ asset('brand/lista-de-espera/uso-dos-dados.webp') }}"
                            width="80" height="80" alt="" decoding="async">
                        <h2 id="waitlist-privacy-title">Uso dos dados</h2>
                    </header>
                    <fieldset class="waitlist-fields waitlist-privacy" aria-labelledby="waitlist-privacy-title" @disabled($preview)>
                        <p>A instituição responsável é {{ $list->controller_name ?? 'Instituição a confirmar' }}. A secretaria autorizada do núcleo usa os dados de identificação e contato para manter a lista e avisar sobre vagas.</p>
                        <p>O pedido fica guardado por até {{ $list->retention_days }} dias a partir do envio.</p>
                        @if($list->privacy_email)
                            <div class="waitlist-privacy-contact">
                                <x-ui.icon name="mail" :size="20" />
                                <div>
                                    <p><strong>Quer retirar o nome da lista?</strong></p>
                                    <p>Escreva para o e-mail do núcleo <a href="mailto:{{ $list->privacy_email }}">{{ $list->privacy_email }}</a>. Por esse endereço você também pode consultar ou corrigir seus dados e revogar uma autorização.</p>
                                </div>
                            </div>
                        @endif
                        <label class="representation-choice waitlist-required-consent" for="consent">
                            <input type="checkbox" id="consent" name="consent" value="1" required
                                @if($errors->has('consent')) aria-invalid="true" aria-describedby="consent-error" @endif>
                            <span class="waitlist-consent-copy">
                                <strong>Consentimento obrigatório</strong>
                                <span>Confirmo que sou mãe, pai ou responsável legal e autorizo o uso dos dados para a lista de espera e o contato sobre vagas.</span>
                            </span>
                        </label>
                        @if($errors->has('consent'))
                            <p id="consent-error" class="field__message field__message--error">{{ $errors->first('consent') }}</p>
                        @endif
                        <x-ui.button type="submit" icon="check" :disabled="$preview">Enviar solicitação</x-ui.button>
                    </fieldset>
                </div>
            </form>
        @endif

        @if($preview)
            <div>
                <x-ui.button :href="route('waitlist.index', $unitRoute)" variant="secondary" icon="arrow-left">Voltar à lista de espera</x-ui.button>
            </div>
        @endif
    </main>
@endsection
