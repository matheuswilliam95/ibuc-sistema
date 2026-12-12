    <fieldset>
        @if($formType === 'unit')
        <x-ui.input name="name" label="Nome do núcleo" icon="building" placeholder="Ex. Núcleo Jardim"
            hint="Use o nome pelo qual a igreja ou unidade é conhecida." :value="old('name')" :error="$errors->first('name')" maxlength="120" required />
        <x-ui.input name="code" label="Código do núcleo" icon="hash" placeholder="Ex. JARDIM-01" autocapitalize="characters" spellcheck="false"
            hint="Escolha um código único na regional. Comece com uma letra ou número e use letras sem acento, números, hífen ou sublinhado."
            :value="old('code')" :error="$errors->first('code')" maxlength="40" required />
        @elseif($formType === 'classroom')
        <x-ui.input name="name" label="Nome da turma" icon="users" placeholder="Ex. Sementes"
            :value="old('name')" :error="$errors->first('name')" maxlength="120" required />
        <x-ui.input name="code" label="Código da turma" icon="hash" placeholder="Ex. SEMENTES-N1" autocapitalize="characters" spellcheck="false"
            hint="Use um código único nesta oferta. Comece com uma letra ou número e use letras sem acento, números, hífen ou sublinhado."
            :value="old('code')" :error="$errors->first('code')" maxlength="40" required />
        @elseif($formType === 'offering')
        <x-ui.input name="name" label="Nome da oferta" icon="calendar" placeholder="Ex. Histórias de Jesus · março a maio"
            hint="Dê um nome que ajude a reconhecer o módulo e o período." :value="old('name')" :error="$errors->first('name')" maxlength="120" required />
        <x-ui.input name="code" label="Código da oferta" icon="hash" placeholder="Ex. HISTORIAS-MAR-MAI" autocapitalize="characters" spellcheck="false"
            hint="Escolha um código único no núcleo. Comece com uma letra ou número e use letras sem acento, números, hífen ou sublinhado."
            :value="old('code')" :error="$errors->first('code')" maxlength="40" required />
        @elseif($formType !== 'rule')
        <x-ui.input name="name" label="Nome" :icon="match($formType) { 'region' => 'building', 'level' => 'users', default => 'book' }" :value="old('name')" :error="$errors->first('name')" maxlength="120" required />
        <x-ui.input name="code" label="Código" :value="old('code')" :error="$errors->first('code')" hint="Identificação curta, com letras sem acentos e números. Ex.: SEMENTES-N1." maxlength="40" icon="hash" required />
        @endif

        @if($formType === 'region')
        <x-ui.select name="timezone" label="Fuso horário" icon="clock" :error="$errors->first('timezone')" required>
            @foreach(['America/Sao_Paulo' => 'Brasília', 'America/Manaus' => 'Manaus', 'America/Rio_Branco' => 'Rio Branco', 'America/Noronha' => 'Fernando de Noronha'] as $value => $label)<option value="{{ $value }}" @selected(old('timezone', 'America/Sao_Paulo') === $value)>{{ $label }} · {{ $value }}</option>@endforeach
        </x-ui.select>
        @endif

        @if(in_array($formType, ['edition', 'rule']))
        <x-ui.input name="version" label="Versão" type="number" min="1" max="32767" :value="old('version', 1)" :error="$errors->first('version')" required />
        @endif
        @if($formType === 'edition')
        <x-ui.textarea name="source_reference" label="Referência da edição" :error="$errors->first('source_reference')" hint="Fonte ou documento a conferir pela coordenação." maxlength="500" rows="3" optional>{{ old('source_reference') }}</x-ui.textarea>
        @endif

        @if(in_array($formType, ['level', 'module']))
        <x-ui.input name="position" label="Ordem na edição" type="number" min="1" max="32767" :value="old('position')" :error="$errors->first('position')" required />
        @endif
        @if($formType === 'level')
        <div class="structure-form-row">
            <x-ui.input name="min_age" label="Idade mínima" type="number" min="0" max="120" :value="old('min_age')" :error="$errors->first('min_age')" required />
            <x-ui.input name="max_age" label="Idade máxima" type="number" min="0" max="120" :value="old('max_age')" :error="$errors->first('max_age')" required />
        </div>
        <p class="structure-form-hint">Faixas de uma mesma edição não podem se sobrepor. Uma edição em rascunho pode estar incompleta; não enquadra alunos.</p>
        @endif
        @if($formType === 'module')
        <x-ui.input name="lesson_count" label="Quantidade de lições" type="number" min="1" max="1000" :value="old('lesson_count')" :error="$errors->first('lesson_count')" required />
        @endif
        @if($formType === 'rule')
        <x-ui.alert tone="info" title="Preparação para revisão">Esta versão começa sem corte, transição, regra de 29/02 ou vigência. Essas decisões serão registradas e validadas antes da ativação.</x-ui.alert>
        @endif

        @if($formType === 'offering')
        <div class="structure-form-row">
            <x-ui.input name="starts_on" label="Início previsto" type="date" :value="old('starts_on')" :error="$errors->first('starts_on')" required />
            <x-ui.input name="ends_on" label="Fim previsto" type="date" :value="old('ends_on')" :error="$errors->first('ends_on')" required />
        </div>
        <p class="structure-form-hint">As datas previstas seguem o fuso da regional ({{ $region->timezone }}).</p>
        @endif

        @if(in_array($formType, ['offering', 'classroom']))
        <x-ui.input name="capacity" :label="$formType === 'offering' ? 'Total de vagas planejadas' : 'Capacidade proposta'" type="number" min="1" max="10000"
            :hint="$formType === 'offering' ? 'Some as vagas que serão distribuídas entre as turmas da oferta.' : null"
            :value="old('capacity')" :error="$errors->first('capacity')" required />
        @endif
        @if($formType !== 'region')
            @php
                $canSave = match($formType) {
                    'classroom' => $offerings->isNotEmpty(),
                    'offering' => $units->isNotEmpty() && $offeringEditions->isNotEmpty(),
                    default => !$isEditionChild || $editions->isNotEmpty(),
                };
            @endphp
            <div class="structure-record-actions">
                <x-ui.button type="submit" icon="check" :disabled="!$canSave">Salvar {{ mb_strtolower($formLabels[$formType]) }}</x-ui.button>
                <x-ui.button :href="$backUrl" variant="secondary">Cancelar e voltar</x-ui.button>
            </div>
        @else
            <x-ui.button type="submit" icon="check">Salvar {{ mb_strtolower($formLabels[$formType]) }}</x-ui.button>
        @endif
    </fieldset>
