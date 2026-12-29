@extends('layouts.structure', ['showRegionalSelection' => false, 'focusRegionalSelection' => true, 'customErrorSummary' => true])
@section('structure-description', $unit->name.' · Preencha os dados e escolha a turma para imprimir a ficha de assinatura.')

@section('structure-actions')
    <div class="account-actions">
        <x-ui.button :href="route('enrollment.staff.direct.index', $filters)" variant="secondary" icon="list">Aguardando assinatura</x-ui.button>
        <x-ui.button :href="route('home.work', $filters)" variant="ghost" icon="arrow-left">Meu trabalho</x-ui.button>
    </div>
@endsection

@section('structure-content')
    <div id="waitlist-errors" class="waitlist-error-notice" role="alert" tabindex="-1" @unless($errors->any()) hidden @endunless>
        <x-ui.alert tone="danger" title="Confira os campos antes de salvar">
            <ul class="waitlist-error-list" data-waitlist-errors>
                @foreach($errors->messages() as $field => $messages)
                    <li data-waitlist-error-field="{{ $field }}">{{ $messages[0] }}</li>
                @endforeach
            </ul>
        </x-ui.alert>
        <button type="button" class="icon-button waitlist-error-dismiss" aria-label="Fechar o alerta de preenchimento" data-waitlist-dismiss hidden>
            <x-ui.icon name="close" :size="18" />
        </button>
    </div>

    @if($errors->has('version') && $draft)
        <x-ui.button :href="route('enrollment.staff.direct.edit', ['intake' => $draft->id] + $filters)" variant="secondary" icon="arrow-right">Reabrir a preparação atual</x-ui.button>
    @endif

    @if($available->filter()->isEmpty())
        <div class="panel structure-record">
            <x-ui.form-header title="Sem turmas com vaga" icon="users" />
            <p>As turmas com oferta aberta e vaga aparecem aqui.</p>
            <x-ui.button :href="route('structure.classrooms', ['unit' => $unit->id] + $filters)" variant="secondary" icon="users">Consultar turmas do núcleo</x-ui.button>
        </div>
    @else
        <form method="POST" action="{{ $draft ? route('enrollment.staff.direct.update', ['intake' => $draft->id] + $filters) : route('enrollment.staff.direct.store', $filters) }}"
            class="waitlist-form direct-enrollment-form" data-waitlist-form autocomplete="off">
            @csrf
            @if($draft)
                <input type="hidden" name="version" value="{{ $values['version'] ?? '' }}">
            @else
                <input type="hidden" name="submission_key" value="{{ $values['submission_key'] }}">
            @endif

            <section class="panel waitlist-card waitlist-card--child" aria-labelledby="enrollment-child-title">
                <header class="waitlist-card-heading">
                    <img class="waitlist-section-art" src="{{ asset('brand/lista-de-espera/criancas.webp') }}" width="80" height="80" alt="" decoding="async">
                    <h2 id="enrollment-child-title">Dados do aluno</h2>
                </header>
                <fieldset class="waitlist-fields" aria-labelledby="enrollment-child-title">
                    <x-ui.input name="child_name" label="Nome completo do aluno" icon="user" minlength="2" maxlength="120"
                        :value="$values['child_name'] ?? ''" :error="$errors->first('child_name')" required />
                    <x-ui.input name="birth_date" label="Data de nascimento do aluno" icon="calendar" inputmode="numeric" maxlength="10"
                        placeholder="DD/MM/AAAA" pattern="(?:[0-9]{2}/[0-9]{2}/[0-9]{4}|[0-9]{8})"
                        data-waitlist-mask="date" :data-latest-date="$today" :value="$values['birth_date'] ?? ''" :error="$errors->first('birth_date')" required />
                    @if($matches->isNotEmpty())
                        <x-ui.select name="person_id" label="Cadastro do aluno" icon="user" :error="$errors->first('person_id')"
                            hint="Confira o cadastro com o mesmo nome e nascimento antes de continuar." required>
                            <option value="">Selecione o cadastro</option>
                            @foreach($matches as $match)
                                <option value="{{ $match->id }}" @selected((string) ($values['person_id'] ?? '') === (string) $match->id)>{{ $match->name }} · {{ $match->reference }}</option>
                            @endforeach
                            <option value="0" @selected((string) ($values['person_id'] ?? '') === '0')>Cadastrar outro aluno com o mesmo nome</option>
                        </x-ui.select>
                    @endif
                </fieldset>
            </section>

            <section class="panel waitlist-card waitlist-card--guardian" aria-labelledby="enrollment-guardian-title">
                <header class="waitlist-card-heading">
                    <img class="waitlist-section-art" src="{{ asset('brand/lista-de-espera/responsaveis.webp') }}" width="80" height="80" alt="" decoding="async">
                    <h2 id="enrollment-guardian-title">Dados do responsável legal</h2>
                </header>
                <fieldset class="waitlist-fields" aria-labelledby="enrollment-guardian-title">
                    <x-ui.input name="guardian_name" label="Nome completo do responsável" icon="user" minlength="2" maxlength="120"
                        :value="$values['guardian_name'] ?? ''" :error="$errors->first('guardian_name')" required />
                    <x-ui.select name="guardian_relationship" label="Vínculo com o aluno" icon="users" :error="$errors->first('guardian_relationship')" required>
                        <option value="">Selecione o vínculo</option>
                        @foreach(\App\Models\UnitWaitlistEntry::RELATIONSHIPS as $key => $label)
                            <option value="{{ $key }}" @selected(($values['guardian_relationship'] ?? '') === $key)>{{ $label }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.input type="tel" name="guardian_phone" label="Telefone principal com DDD" maxlength="24" placeholder="(00) 00000-0000"
                        data-waitlist-mask="phone" :value="$values['guardian_phone'] ?? ''" :error="$errors->first('guardian_phone')" required />
                    <div class="waitlist-field-grid">
                        <x-ui.input type="tel" name="guardian_additional_phone" label="Segundo telefone com DDD" maxlength="24" placeholder="(00) 00000-0000"
                            data-waitlist-mask="phone" :value="$values['guardian_additional_phone'] ?? ''" :error="$errors->first('guardian_additional_phone')" optional />
                        <x-ui.input type="email" name="guardian_email" label="E-mail do responsável" maxlength="254"
                            :value="$values['guardian_email'] ?? ''" :error="$errors->first('guardian_email')" optional />
                    </div>
                </fieldset>
            </section>

            <section class="panel waitlist-card direct-enrollment-form__classroom" aria-labelledby="enrollment-classroom-title">
                <header class="waitlist-card-heading">
                    <img class="waitlist-section-art" src="{{ asset('brand/cadastros/classroom.webp') }}" width="80" height="80" alt="" decoding="async">
                    <h2 id="enrollment-classroom-title">Turma do núcleo</h2>
                </header>
                <fieldset class="waitlist-fields" aria-labelledby="enrollment-classroom-title">
                    <x-ui.select name="classroom_id" label="Turma" icon="users" :error="$errors->first('classroom_id')" required>
                        <option value="">Selecione a turma</option>
                        @foreach($classrooms as $classroom)
                            @php($seats = $available[$classroom->id])
                            <option value="{{ $classroom->id }}" @disabled($seats === 0) @selected($seats > 0 && (int) ($values['classroom_id'] ?? 0) === $classroom->id)>
                                {{ $classroom->name }} · {{ $classroom->level->name }} · {{ $classroom->offering->name }} · {{ $seats === 1 ? '1 vaga' : $seats.' vagas' }}
                            </option>
                        @endforeach
                    </x-ui.select>
                    <div class="direct-enrollment-form__actions">
                        <p>A turma é confirmada após o registro da ficha assinada.</p>
                        <x-ui.button type="submit" icon="book">Salvar e abrir ficha para impressão</x-ui.button>
                    </div>
                </fieldset>
            </section>
        </form>
    @endif
@endsection
