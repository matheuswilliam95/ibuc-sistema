<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ficha de matrícula · IBUC</title>
    @vite(['resources/css/app.css', 'resources/js/structure.js'])
</head>
<body class="waitlist-sheet-page">
    @php
        $relationship = \App\Models\UnitWaitlistEntry::RELATIONSHIPS[$details['guardian_relationship']] ?? 'Responsável legal';
        $reference .= ' · Modelo 2';
        $offering = $classroom->offering;
    @endphp

    <main class="waitlist-sheet-pages">
        <div class="account-actions waitlist-sheet-toolbar">
            <x-ui.button type="button" icon="book" data-print-document>Imprimir ficha e termo</x-ui.button>
            <x-ui.button :href="$returnUrl" icon="check" variant="secondary">{{ $returnLabel }}</x-ui.button>
            @isset($editUrl)
                <x-ui.button :href="$editUrl" icon="text" variant="ghost">Revisar dados</x-ui.button>
            @endisset
            <noscript>Use o comando de impressão do navegador.</noscript>
        </div>

        <article class="waitlist-sheet" aria-labelledby="enrollment-sheet-title">
            <header class="waitlist-sheet-header">
                <img src="{{ asset('brand/ibuc-original.png') }}" width="90" height="65" alt="IBUC">
                <div>
                    <p>Instituto Bíblico Único Caminho</p>
                    <h1 id="enrollment-sheet-title">Ficha de matrícula</h1>
                    <p>{{ $unit->name }} · {{ $region->name }}</p>
                </div>
            </header>
            <p class="waitlist-sheet-reference">{{ $reference }}</p>

            <section class="waitlist-sheet-section" aria-labelledby="enrollment-people-title">
                <h2 id="enrollment-people-title">Aluno e responsável</h2>
                <dl class="waitlist-sheet-fields waitlist-sheet-fields--people">
                    <div><dt>Aluno</dt><dd>{{ $details['child_name'] }}</dd></div>
                    <div><dt>Responsável</dt><dd>{{ $details['guardian_name'] }}</dd></div>
                    <div><dt>Data de nascimento</dt><dd>{{ \Illuminate\Support\Carbon::parse($details['birth_date'])->format('d/m/Y') }}</dd></div>
                    <div><dt>Vínculo</dt><dd>{{ $relationship }}</dd></div>
                    <div><dt>Telefone principal</dt><dd>{{ $details['guardian_phone'] }}</dd></div>
                    <div><dt>E-mail</dt><dd>{{ $details['guardian_email'] ?? 'Não informado' }}</dd></div>
                    @if(! empty($details['guardian_additional_phone']))
                        <div><dt>Segundo telefone</dt><dd>{{ $details['guardian_additional_phone'] }}</dd></div>
                    @endif
                </dl>
            </section>

            <section class="waitlist-sheet-section" aria-labelledby="enrollment-class-title">
                <h2 id="enrollment-class-title">Dados da turma</h2>
                <dl class="waitlist-sheet-fields">
                    <div><dt>Turma</dt><dd>{{ $classroom->name }}</dd></div>
                    <div><dt>Módulo</dt><dd>{{ $offering->module->name }}</dd></div>
                    <div><dt>Nível</dt><dd>{{ $classroom->level->name }}</dd></div>
                    <div><dt>Período da oferta</dt><dd>{{ $offering->starts_on->format('d/m/Y') }} a {{ $offering->ends_on->format('d/m/Y') }}</dd></div>
                </dl>
            </section>

            <section class="waitlist-sheet-section" aria-labelledby="enrollment-request-title">
                <h2 id="enrollment-request-title">Pedido de matrícula e ciência do aviso</h2>
                <p class="waitlist-sheet-text">Solicito a matrícula do aluno identificado nesta turma do curso de ensino bíblico infantojuvenil do IBUC. Declaro atuar como mãe, pai ou responsável legal e confirmo os dados informados. A Secretaria confere a representação, a assinatura e a vaga antes de efetivar a matrícula.</p>
                <p class="waitlist-sheet-text">Comprometo-me a acompanhar a programação da turma, manter os contatos atualizados e informar à Secretaria ausências ou mudanças na representação da criança ou do adolescente.</p>
                <p class="waitlist-sheet-text">Estou ciente de que {{ $institution }} usa os dados necessários para conferir o vínculo do responsável, registrar a matrícula, organizar a turma e acompanhar as atividades, a frequência e a comunicação com a família. O acesso é limitado à equipe autorizada de acordo com sua função.</p>
                <p class="waitlist-sheet-text">Para consultar ou corrigir os dados e exercer os demais direitos de privacidade, fale com
                    @if($privacyEmail)
                        a Secretaria pelo e-mail <span class="waitlist-sheet-email">{{ $privacyEmail }}.</span>
                    @else
                        a Secretaria.
                    @endif
                </p>
            </section>

            <div class="waitlist-sheet-confirmation">
                <div class="waitlist-sheet-signatures">
                    <div><span class="waitlist-sheet-line"></span><span>Assinatura da mãe, do pai ou do responsável legal</span></div>
                    <div><span class="waitlist-sheet-line"></span><span>Local e data</span></div>
                </div>

                <section class="waitlist-sheet-section" aria-labelledby="enrollment-office-title">
                    <h2 id="enrollment-office-title">Registro da Secretaria</h2>
                    <div class="waitlist-sheet-metadata">
                        <div><span class="waitlist-sheet-line"></span><span>Conferência da representação e responsável pela conferência</span></div>
                        <div><span class="waitlist-sheet-line"></span><span>Data da conferência</span></div>
                    </div>
                    <p class="waitlist-sheet-reference">Ficha de matrícula · {{ $reference }}</p>
                </section>
            </div>
        </article>

        <article class="waitlist-sheet waitlist-sheet--image-term" aria-labelledby="image-term-title">
            <header class="waitlist-sheet-header">
                <img src="{{ asset('brand/ibuc-original.png') }}" width="90" height="65" alt="IBUC">
                <div>
                    <p>Instituto Bíblico Único Caminho</p>
                    <h2 id="image-term-title" class="waitlist-sheet-title">Autorização de imagem e voz</h2>
                    <p>{{ $unit->name }} · Autorização opcional</p>
                </div>
            </header>
            <p class="waitlist-sheet-reference">{{ $reference }}</p>

            <dl class="waitlist-sheet-fields waitlist-sheet-fields--term">
                <div><dt>Aluno</dt><dd>{{ $details['child_name'] }}</dd></div>
                <div><dt>Responsável</dt><dd>{{ $details['guardian_name'] }} · {{ $relationship }}</dd></div>
                <div><dt>Turma</dt><dd>{{ $classroom->name }}</dd></div>
                <div><dt>Instituição responsável</dt><dd>{{ $institution }}</dd></div>
            </dl>

            <section class="waitlist-sheet-section" aria-labelledby="image-purpose-title">
                <h3 id="image-purpose-title">Fotos e vídeos no dia a dia do IBUC</h3>
                <p class="waitlist-sheet-text">As fotos e gravações ajudam as famílias a acompanhar o que a turma aprende e a guardar lembranças. Em aulas, cultos, confraternizações, retiros e visitas, o aluno pode aparecer em algumas fotos ou vídeos que mostrem sua participação nas atividades bíblicas do IBUC.</p>
                <p class="waitlist-sheet-text">A autorização é livre e gratuita. A matrícula e a participação seguem normalmente com qualquer escolha.</p>
                <p class="waitlist-sheet-field-instructions">A Secretaria preenche os dados abaixo.</p>
                <div class="waitlist-sheet-blank-fields">
                    <div><span>Atividade, local e data ou período</span><span class="waitlist-sheet-line"></span></div>
                    <div><span>Qual foto, vídeo ou áudio foi mostrado à família</span><span class="waitlist-sheet-line"></span></div>
                    <div><span>Para que o IBUC vai usar esse conteúdo</span><span class="waitlist-sheet-line"></span></div>
                    <div><span>Por quanto tempo o núcleo guardará os arquivos originais</span><span class="waitlist-sheet-line"></span></div>
                </div>
            </section>

            <section class="waitlist-sheet-section waitlist-sheet-capture" aria-labelledby="image-capture-title">
                <div>
                    <h3 id="image-capture-title">O que pode ser fotografado ou gravado</h3>
                    <p class="waitlist-sheet-text">Marque uma opção por linha. Para vídeo com som, escolha também se autoriza gravar a voz.</p>
                </div>
                <table class="waitlist-sheet-choices">
                    <thead><tr><th scope="col">Na atividade descrita acima</th><th scope="col">Autorizo</th><th scope="col">Recuso</th></tr></thead>
                    <tbody>
                        @foreach(['Tirar fotos em que o aluno aparece', 'Fazer vídeos em que o aluno aparece', 'Gravar a voz do aluno'] as $type)
                            <tr><th scope="row">{{ $type }}</th><td><span class="waitlist-sheet-box" aria-label="Campo para autorizar"></span></td><td><span class="waitlist-sheet-box" aria-label="Campo para recusar"></span></td></tr>
                        @endforeach
                    </tbody>
                </table>
            </section>

            <section class="waitlist-sheet-section" aria-labelledby="image-use-title">
                <h3 id="image-use-title">Onde fotos e gravações podem aparecer</h3>
                <p class="waitlist-sheet-text">O IBUC mostra o conteúdo à família antes de divulgar. Marque uma opção por linha e informe os detalhes. Se mudar o conteúdo, o motivo ou onde ele será divulgado, o IBUC pede nova autorização.</p>
                <table class="waitlist-sheet-choices waitlist-sheet-choices--channels">
                    <thead>
                        <tr>
                            <th scope="col"><span class="waitlist-sheet-channel"><span>Onde pode aparecer</span><span>Quem vai ver, encontro ou link</span></span></th>
                            <th scope="col">Autorizo</th>
                            <th scope="col">Recuso</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach([
                            'Ficha interna de identificação',
                            'Galeria privada do IBUC',
                            'Exibição em encontro interno',
                            'Site público do IBUC',
                            'Rede social pública do IBUC',
                        ] as $channel)
                            <tr>
                                <th scope="row"><span class="waitlist-sheet-channel"><span>{{ $channel }}</span><span class="waitlist-sheet-line"></span></span></th>
                                <td><span class="waitlist-sheet-box" aria-label="Campo para autorizar"></span></td>
                                <td><span class="waitlist-sheet-box" aria-label="Campo para recusar"></span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="waitlist-sheet-validity">Uso autorizado de <span class="waitlist-sheet-date"></span> até <span class="waitlist-sheet-date"></span></p>
            </section>

            <section class="waitlist-sheet-section" aria-labelledby="image-signature-title">
                <h3 id="image-signature-title">Confirmação do responsável</h3>
                <p class="waitlist-sheet-text">Declaro que posso decidir pelo aluno. Autorizo apenas as opções preenchidas e marcadas em “Autorizo”, nas datas indicadas. O IBUC respeita a recusa do aluno. Outras pessoas podem copiar o conteúdo publicado em páginas abertas. Posso retirar a autorização a qualquer momento, sem custo, e pedir a retirada do conteúdo dos canais do IBUC. Para isso, falo com
                    @if($privacyEmail)
                        a Secretaria pelo e-mail <span class="waitlist-sheet-email">{{ $privacyEmail }}.</span>
                    @else
                        a Secretaria.
                    @endif
                </p>
                <div class="waitlist-sheet-inline-choices">
                    <strong>Escolha do aluno</strong>
                    <span><span class="waitlist-sheet-box"></span> Concorda em aparecer</span>
                    <span><span class="waitlist-sheet-box"></span> Prefere ficar fora</span>
                    <span><span class="waitlist-sheet-box"></span> Sem resposta</span>
                </div>
                <div class="waitlist-sheet-signatures">
                    <div><span class="waitlist-sheet-line"></span><span>Assinatura da mãe, do pai ou do responsável legal</span></div>
                    <div><span class="waitlist-sheet-line"></span><span>Local e data</span></div>
                </div>
                <p class="waitlist-sheet-reference">Autorização de imagem e voz · {{ $reference }}</p>
            </section>
        </article>
    </main>
</body>
</html>
