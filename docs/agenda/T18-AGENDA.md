# T18 — Agenda hierárquica

O menu **Agenda** abre a visão mensal do contexto ativo. Selecione uma agenda e um mês para consultar eventos. O calendário marca os dias com eventos e leva à lista com título, público, participação e horário. Cadastro, detalhe, publicações, orientações e aprovação têm telas próprias.

## Origem e público

Um evento tem uma única origem. A agenda global é herdada pelas regionais, núcleos e turmas. A agenda regional é herdada pelos núcleos e turmas daquela regional. A agenda do núcleo é herdada por suas turmas. A agenda da turma atende seu próprio grupo. As consultas usam o mesmo identificador de evento em todos os escopos que o recebem.

| Contexto de demonstração | Ações |
|---|---|
| Administração global | Publicar e consultar a agenda global |
| Direção regional | Escolher agendas da regional e de seus grupos, publicar nesse escopo e configurar o fluxo pastoral por núcleo |
| Direção local | Consultar e publicar no núcleo e nas suas turmas, acrescentar orientações locais e aprovar quando designada |
| Coordenação e professor | Consultar e publicar na turma atribuída |
| Auxiliar, secretaria e responsáveis | Consultar as agendas admitidas por sua atribuição ou pelo vínculo com o filho em contexto |

O público pode ser **Famílias e colaboradores**, **Colaboradores** ou **Famílias**. A leitura exige um vínculo atual e um público compatível. O emissor acompanha o que publicou ou enviou para análise em **Meus eventos**. O evento também guarda participação **Obrigatória** ou **Facultativa**. O roteiro da T21 trata do registro de presença.

O início e o fim são informados no fuso do evento. O PostgreSQL guarda os instantes e o evento conserva o identificador do fuso de origem. O calendário usa o horário da agenda consultada. Se o fuso de origem for diferente, o detalhe mostra os dois horários. A validação exige fim posterior ao início e sinaliza horários locais inexistentes ou ambíguos.

## Orientação local e aprovação

Em **Orientações locais**, a direção local pode acrescentar instruções a eventos globais e regionais recebidos pelo núcleo. Cada orientação pertence a um núcleo e é exibida nos seus contextos autorizados. O evento de origem conserva seu horário, público e conteúdo. A orientação vigente continua disponível enquanto outra versão aguarda decisão.

Em **Configurar aprovação**, a direção regional escolhe um núcleo, habilita a exigência e indica uma atribuição vigente de direção local para simular a aprovação pastoral. A exigência se aplica aos novos eventos originados no núcleo ou em suas turmas e às suas orientações locais. Eventos globais e regionais chegam pela agenda de origem.

A pessoa designada usa **Aprovações pastorais** para decidir. Eventos e orientações em análise ficam disponíveis nas telas de acompanhamento. A aprovação libera a publicação e a recusa permanece registrada no histórico. Alterar a exigência afeta os novos envios. Uma pendência anterior continua sujeita à decisão explícita. O servidor revalida a designação antes de gravar a decisão, e a auditoria guarda autoria, escopo e data.

A designação de quem exerce essa aprovação nas igrejas e a aplicação das regras com dados reais seguem em avaliação institucional. [Decisões do projeto](../../IMPLEMENTACAO.md#decisões-que-precisam-de-uma-pessoa-responsável).

## Avaliar com dados fictícios

Na raiz do repositório, prepare o PostgreSQL dedicado e inicie o servidor:

~~~powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Prepare -HttpPort 8003
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Serve -HttpPort 8003
~~~

1. Entre como **Fábio Exemplo**, ative a administração global e publique um evento fictício na **Agenda global**. Escolha **Famílias e colaboradores** e o fuso de Manaus. [Contas de demonstração](http://127.0.0.1:8003/acessos/demonstracao).
2. Como **Renata Exemplo**, confira a publicação na **Regional Aurora**. No detalhe, compare o horário no fuso da regional com o de origem. Em **Configurar aprovação**, habilite a exigência no **Núcleo Jardim** e selecione **Dora Exemplo**.
3. Como **Ana Exemplo**, ative o contexto de professora e envie um evento na agenda da turma. Confira a situação em **Meus eventos**.
4. Como **Dora Exemplo**, abra **Aprovações pastorais** e aprove o evento. Em **Orientações locais**, envie uma orientação fictícia para o evento global. Volte às aprovações, selecione **Orientações locais** e aprove a publicação.
5. Entre como **Bruno Exemplo** no contexto de Lia, consulte a agenda e confira o evento aprovado e a orientação do Jardim no detalhe do evento global. Troque para o contexto de Lucas e abra o mesmo evento global para conferir a separação entre os núcleos.

## Verificação de 09/12/2026

No navegador, um evento às 18h em Manaus apareceu às 19h na Aurora e manteve os dois horários no detalhe. A direção local aprovou um evento enviado pela professora. No contexto de Lia, a agenda mostrou o evento aprovado e a orientação do Jardim. No contexto de Lucas, o mesmo evento global ficou disponível com as informações da origem. A visão mensal e os formulários foram conferidos em larguras de 320 e 390 px e a aprovação foi conferida no computador.

Passaram 179 testes PHP com 3.011 asserções no PostgreSQL, incluindo 11 casos da T18. Eles cobrem herança sem cópias, acesso por turma e público, envio duplicado, conversão entre fusos e meses, orientação por núcleo e aprovação com designação vigente. Vite, Blade, Pint e 10 testes JavaScript passaram. As rotas da agenda estão restritas à demonstração. [Registro de execução](../../IMPLEMENTACAO.md#registro-de-execução).
