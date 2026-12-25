# T18 — Agenda hierárquica

O menu **Agenda** abre na visão mensal do contexto ativo. O calendário mostra a quantidade de eventos por dia e oferece três visualizações.

- **Mensal** mostra o mês de referência e a lista de seus eventos.
- **Trimestral** mostra o mês anterior, o de referência e o seguinte. As setas deslocam a referência um mês por vez.
- **Anual** mostra os doze meses do ano. O título de cada mês leva à visão mensal correspondente.

Os domingos usam o destaque coral. Os feriados recebem fundo azul-claro no quadrado inteiro e um ponto azul nas três visualizações. Um feriado de domingo combina o fundo azul com o número em coral. Ao selecionar um feriado, o contorno verde indica a seleção. O mês e o dia selecionado mostram o nome e a abrangência de cada feriado, enquanto o contador da data continua indicando os eventos do IBUC. **Ocultar feriados** e **Mostrar feriados** acompanham o período e a agenda selecionados durante a navegação.

Em **Agenda → Municípios dos feriados → Adicionar município**, a busca carrega o catálogo nacional do IBGE ao abrir o formulário. Digite pelo menos duas letras do nome. As sugestões mostram a UF e também aceitam uma busca como **São Domingos GO**. Cidades já vinculadas ficam disponíveis na lista da regional. A regional pode vincular várias cidades, inclusive de estados diferentes. Os feriados locais acompanham o contexto autorizado e a agenda global permite escolher a regional usada para exibi-los em **Filtros**.

O comando `php artisan agenda:atualizar-feriados` importa os arquivos JSON nacionais, estaduais e municipais da base aberta [Feriados Brasil](https://github.com/luishw12/feriados-app/tree/main/data/seed). A atualização semanal ocorre quando o agendador do Laravel está ativo. A Agenda consulta o último catálogo válido armazenado no PostgreSQL. As datas locais que a fonte ainda está verificando aparecem como **A confirmar**. Confira os casos de Timóteo de 2026 e 2027 nas [datas publicadas pelo TJMG](https://www8.tjmg.jus.br/institucional/at/pdf/pc18142026.pdf#page=31) e pela [Prefeitura de Timóteo](https://intranet.timoteo.mg.gov.br/Arquivos/diariooficial/058288.pdf#page=3).

Abra **Filtros** para mudar a agenda ou o mês de referência. Selecione um dia em qualquer visualização para abrir seus eventos, com agenda de origem, horário, público e participação. **Novo evento nesta data** aparece para quem tem permissão de publicar e abre o formulário com o dia preenchido. Cancelar o formulário ou voltar do detalhe mantém a agenda, a visualização e o dia consultado. Cadastro, detalhe, publicações, orientações e aprovação têm telas próprias.

## Origem e público

Um evento tem uma única origem. A agenda global é herdada pelas regionais, núcleos e turmas. A agenda regional é herdada pelos núcleos e turmas daquela regional. A agenda do núcleo é herdada por suas turmas. A agenda da turma atende seu próprio grupo. As consultas usam o mesmo identificador de evento em todos os escopos que o recebem.

A consulta de uma agenda superior reúne os eventos publicados de seus níveis subordinados compatíveis com o público do contexto da equipe. A família consulta as turmas vigentes do dependente e os eventos herdados por elas. As autorizações de publicação, inscrição e chamada continuam vinculadas ao contexto e às atribuições da pessoa.

| Contexto de demonstração | Ações |
|---|---|
| Administração global | Publicar na agenda global e consultar os eventos publicados da hierarquia destinados à comunidade ou aos colaboradores |
| Direção regional | Escolher agendas da regional e de seus grupos, publicar nesse escopo e configurar o fluxo pastoral por núcleo |
| Direção local | Consultar e publicar no núcleo e nas suas turmas, acrescentar orientações locais e aprovar quando designada |
| Coordenação e professor | Consultar e publicar na turma atribuída |
| Secretaria | Publicar no núcleo da atribuição ativa, com destino a todo o núcleo ou a turmas escolhidas |
| Auxiliar e responsáveis | Consultar as agendas admitidas por sua atribuição ou pelo vínculo com o filho em contexto |

O público pode ser **Famílias e colaboradores**, **Colaboradores** ou **Famílias**. A leitura exige um vínculo atual e um público compatível. O emissor acompanha o que publicou ou enviou para análise em **Meus eventos**. O evento também guarda participação **Obrigatória** ou **Facultativa**. O roteiro da T21 trata do registro de presença.

Em **Agenda → Novo evento**, a Secretaria escolhe o público e, em **Grupos que receberão**, seleciona **Todo o núcleo** ou **Turmas selecionadas**. Ao abrir o formulário pela agenda de uma turma, ela já vem marcada. As turmas escolhidas compartilham o mesmo evento e as mesmas ocorrências. A seleção limita a exibição nas agendas das turmas, a elegibilidade para inscrições e presenças e os avisos de cancelamento. A equipe que acompanha a agenda do núcleo mantém a visão de sua programação conforme as permissões do contexto. A exigência de aprovação pastoral do núcleo também se aplica a esse fluxo.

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
