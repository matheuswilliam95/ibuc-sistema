# Responsáveis do núcleo

O quadro integra a F1 e está disponível na homologação web desde 12/12/2026. O aceite técnico da revisão `3691702` foi executado com dados fictícios. O aceite institucional e a operação com cadastros reais dependem da D01. [Homologação](https://ibuc.vitrineshow.com/app) · [Registro de execução](../../IMPLEMENTACAO.md#retomada).

## Avaliar o quadro

Na raiz do projeto, em dois terminais separados, prepare a base de demonstração e inicie o servidor.

```powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Prepare
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Serve
```

1. Entre com a conta fictícia de direção local da T12, com e-mail verificado e MFA. Vá a **Organização → Núcleos**, escolha **Abrir núcleo** no cartão do Núcleo Jardim e clique em **Ver responsáveis**. A nomeação de diretores é avaliada com um contexto de direção regional. [Preparar a conta da T12](../acessos/T12-COLABORADORES.md).
2. Use **Nova designação** para registrar um casal em Eventos ou uma pessoa na Secretaria. Selecione colaboradores já conhecidos no núcleo ou informe nomes e endereços fictícios em `@example.invalid`. Cada convite fica na caixa de demonstração. Para professores, escolha o nível da edição curricular e, se houver, as turmas a atribuir a cada integrante.
3. Abra **Ver designação** para conferir quem aceitou e quem confirmou o e-mail. Após a conferência de todos os integrantes, registre a referência da nomeação e aprove. Diretoria e Secretaria têm uma opção explícita para conceder também as permissões operacionais do papel. As áreas de cadastro usam **Minhas designações** em **Meu trabalho**.
4. Use **Alterar turmas** para ajustar uma lotação pedagógica. Para trocar a composição, encerre a designação e use **Registrar nova composição**. O histórico guarda a designação anterior e as datas. **Conferir lotações existentes** ajuda a reaproveitar colaboradores com papéis já aprovados.

A suíte focada exercita o cadastro, o aceite individual, convites simultâneos, escopo, a chamada compartilhada, o encerramento e as restrições do PostgreSQL.

```powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Test -Filter UnitResponsibilityTest
```

## Estrutura e composição

Cada núcleo apresenta as duas áreas principais e suas equipes, inclusive quando ainda estiverem sem responsáveis. As equipes respondem pela hierarquia do próprio núcleo.

| Área principal | Equipes que respondem a ela |
| --- | --- |
| Diretoria do Núcleo | Secretaria, Marketing e Mídia, Patrocínio, Porteiros, Assistentes, Tesouraria, Eventos, Patrimônio e Cantina. |
| Coordenação Pedagógica | Professores de cada nível do currículo adotado. |

- Uma **designação individual** tem uma pessoa. Na **designação em casal**, duas pessoas ocupam a função em conjunto, com contas próprias. A lista mostra os dois nomes juntos e conta a designação uma vez.
- A **composição de referência** é de dois casais para a Diretoria e dois para os professores de cada nível. A proposta permite outras quantidades e composições, inclusive pessoas individuais nessas áreas. Eventos e as demais áreas podem combinar designações individuais e em casal na mesma equipe.
- A mesma pessoa pode **acumular funções**. Por exemplo, uma integrante de um casal na Diretoria pode também ter uma designação individual em Marketing e Mídia. Os mesmos integrantes podem ser selecionados juntos em outra função, com aprovação e vigência próprias.
- A referência de Ana Rita mostra **Patrimônio vinculado à Secretaria**. Se as duas funções forem exercidas pelas mesmas pessoas, cadastre-as em ambas. Caso o núcleo também delegue a supervisão à Secretaria, a D01 precisa prever esse vínculo operacional local. No quadro comum, Patrimônio integra o ramo da Diretoria.

## Modelo e autorização

| Registro | Conteúdo e regra |
| --- | --- |
| Área do núcleo | Identificador estável da função, núcleo, regional e área superior do catálogo comum. Criar ou consultar o quadro de forma idempotente, inclusive para núcleos existentes. A supervisão aponta para a área superior e seus responsáveis vigentes, mesmo quando há mais de um casal nessa chefia. |
| Designação | Núcleo, área, tipo individual ou casal, início inclusivo, fim opcional exclusivo e situação. Para professores, ligar ao nível e à edição curricular da regional pelos identificadores da T06. Quando o currículo distinguir níveis como 4.0 e 4.1, o quadro deve exibi-los separadamente. Validar na D02 a representação de subdivisões que ainda não existam no currículo cadastrado. |
| Membro | Identidade individual da conta existente, com o vínculo à pessoa cadastral preservado. Enquanto a conta estiver em abertura, usar a referência ao convite nominal da T12 e vinculá-la à conta no aceite. Registrar a composição expressamente, com uma pessoa por designação individual ou duas pessoas e contas distintas por casal vigente. |
| Atribuição de acesso | Reutilizar `access_assignments` para as permissões individuais aprovadas e associar ao membro as atribuições correspondentes. Uma pessoa pode ter várias atribuições. A seleção de contexto e a autorização continuam sendo avaliadas por conta, ação, recurso, escopo e vigência. |

A designação de professor pode ser registrada assim que houver um nível válido, inclusive antes da criação das turmas. A operação pedagógica exige atribuição individual a cada turma escolhida, da mesma unidade e do nível e edição da designação. A coordenação também opera nas turmas expressamente atribuídas. Uma turma criada depois exige lotação explícita de quem vai atuar nela.

Para áreas que ainda carecem de funções próprias na aplicação, prever um contexto profissional mínimo de consulta à própria designação, com MFA. Atribuir permissões operacionais somente por ação aprovada. **Assistentes da Diretoria** são uma área administrativa, distinta do papel **Auxiliar de turma**. Portaria, mídia, eventos, patrimônio, patrocínio, cantina e tesouraria começam pelo cadastro da equipe. A operação de retirada, publicação, reserva ou finanças exige designação e poderes próprios nas entregas correspondentes.

Para a D01, a proposta é que a direção regional nomeie a Diretoria dos núcleos da sua regional e que a direção local cadastre e encaminhe as funções delegáveis do seu núcleo. A Coordenação Pedagógica acompanha os professores da sua lotação. Cabe à D01 decidir em quais etapas a coordenação pode indicar ou aprovar docentes e quem pode ver a composição nominal de cada equipe. O servidor verifica autoridade e escopo ao listar, buscar, contar, convidar, aprovar e encerrar. A aprovação exige uma pessoa distinta do beneficiário. Em um casal, o aprovador precisa ser distinto dos dois integrantes.

## Jornada de cadastro

1. Em **Organização → Núcleos → Abrir núcleo**, use **Ver responsáveis** com um contexto autorizado. O quadro mostra os dois ramos, áreas vagas, responsáveis vigentes e professores agrupados por nível. Filtros por área, nível, situação e pessoa permitem encontrar também as demais funções de um mesmo colaborador. **Voltar ao núcleo** retorna aos dados da mesma unidade.
2. **Nova designação** abre um formulário próprio com regional e núcleo de origem, área, nível quando aplicável, tipo de designação, um ou dois membros e vigência. A seleção de conta existente consulta apenas colaboradores no alcance permitido. Para uma pessoa que ainda não aparece ali, o formulário oferece o convite nominal da T12. Editar a composição, conferir convites, encerrar e consultar histórico têm ações e telas próprias. Salvar ou cancelar volta ao quadro com os filtros de origem.
3. Cada pessoa aceita seu próprio convite, verifica o e-mail e usa o MFA no contexto profissional. A autoridade competente aprova as atribuições com referência à nomeação. O casal entra em vigor quando os dois membros estiverem aptos e o início for atingido. Até lá, a tela de gestão indica qual etapa falta para cada membro.
4. Convites pendentes para **a mesma pessoa em funções diferentes** coexistem. O reenvio substitui o link da própria proposta individual. Após concluir a abertura da conta, a pessoa aceita as outras funções com a mesma conta e seu e-mail já verificado.
5. Ao sair um integrante, a direção encerra a composição conjunta e pode registrar a continuidade individual ou uma nova composição ligada ao histórico. O encerramento revoga as atribuições geradas por aquela designação. Os vínculos aprovados de outras funções conservam sua vigência.

No computador e no celular, manter a seção ativa, o seletor de regional, os rótulos e os componentes `x-ui.*` com ícones. Usar 16 px no texto e nos campos, 14 px em rótulos e botões, pelo menos 12 px nos textos de apoio e ações principais de pelo menos 48 px. [Guia visual](../identidade-visual/GUIA.md).

## Como o casal atua em conjunto

- Os dois professores autorizados a atuar na mesma turma veem a mesma chamada em **Meu trabalho**. O primeiro fechamento válido encerra a pendência para ambos e registra qual conta agiu. A chamada continua sendo um único registro por turma e ocorrência.
- Aceite de convite, MFA, presença de colaborador e ciência pessoal identificam quem realizou cada ação. Eventuais aprovações conjuntas ou tarefas que precisem de assinatura de cada integrante exigem regra própria, definida com a direção na D01. A T16/D04 rege as confirmações de ciência.
- A chamada permanece ligada à turma e à ocorrência. A direção pode atribuir a turma à nova composição para que ela assuma a chamada em andamento. O histórico guarda o autor de cada ação, e a operação exige atribuição vigente.

## Ordem de implementação

| Ordem | Entregas existentes | Mudança e verificação |
| --- | --- | --- |
| 1 | T01 / D01 | Revisar quem nomeia e acompanha cada ramo, autoridades de aprovação, visibilidade do quadro e o vínculo operacional entre áreas. Usar a estrutura recebida e dados fictícios para revisar as propostas. [Matriz de acesso](../governanca/matriz-de-acesso.md). |
| 2 | T06 / T13 | Criar catálogo, designações e membros com vigência e trilha de alterações. Restringir no PostgreSQL combinações incompatíveis de núcleo, regional, nível, edição e membro. Impedir períodos sobrepostos para a mesma pessoa, área, nível e núcleo. Proteger alterações concorrentes em transação. Ensaiar a migração em uma base fictícia com núcleos e atribuições existentes. [Estrutura](T06-ESTRUTURA.md) · [Auditoria](../infraestrutura/T13-AUDITORIA-E-RESTAURACAO.md). |
| 3 | T07 / T08 / T12 | Integrar autorização, nomeação, convite individual, MFA, aprovação e revogação. Na T07, conferir catálogo de papéis, regras de delegação, restrições de banco e consultas. Na T12, revisar a chave de reenvio e permitir retomar um cadastro de casal com apenas um convite aceito. Exercitar tudo no PostgreSQL isolado. [Acesso](../acessos/T07-CONTROLE-DE-ACESSO.md) · [Entrada](../acessos/T08-ENTRADA-RESTRITA.md) · [Convites](../acessos/T12-COLABORADORES.md). |
| 4 | T06 / T11 / T12 | Entregar atalho no núcleo, quadro, telas de designação, aprovação e histórico. Na ficha de colaborador, apresentar suas funções, níveis, turmas e períodos autorizados e o vínculo em casal onde houver. Preservar os links ligados à atribuição atual. [Perfis](T11-PERFIS.md). |
| 5 | T21 / T26 | Demonstrar as duas contas de um casal abrindo a mesma chamada e a atualização dos dois painéis após o fechamento. Testar perda de acesso em sessão aberta, contexto de quem acumula cargos e navegação por teclado e em 320, 390 e 1280 px. [Chamada](../agenda/T21-CHAMADA.md) · [Meu trabalho](../jornadas/T26-MINHA-FAMILIA-E-MEU-TRABALHO.md). |

**Conferir lotações existentes** lista as atribuições vigentes de diretoria, secretaria, coordenação e professor, com nível e turma quando aplicável. A direção registra expressamente cada composição. As atribuições vigentes que cobrem a lotação e vigência aprovadas são reaproveitadas como acessos independentes. O anexo serviu para analisar os casos de uso. Os ensaios e os registros do repositório usam exemplos fictícios.

## Critérios de aceite com dados fictícios

| Cenário | Resultado esperado |
| --- | --- |
| Núcleo novo ou já cadastrado | O quadro mostra as duas chefias e todas as áreas. Uma área vazia orienta a abertura do formulário, conforme permissão. |
| Dois casais na Diretoria, dois casais no Nível 1 e equipe mista de Eventos | Cada casal aparece uma vez com dois membros. Há espaço para designações individuais e as quantidades podem variar. |
| Secretaria e Marketing e Mídia exercidos pela mesma pessoa | Uma conta, duas designações independentes. Reenviar, aprovar ou encerrar uma delas preserva a outra e seu estado. |
| Cadastro de casal em andamento | O primeiro aceite mantém a designação pendente. O segundo completa a composição após as aprovações aplicáveis. Contas iguais no mesmo casal e reenvio da mesma operação são tratados sem duplicar membros ou atribuições. |
| Professores de um nível com duas turmas | Somente as turmas expressamente atribuídas ficam operáveis. A tentativa de abrir a outra turma pelo endereço direto é recusada. Um nível de outra regional ou edição incompatível também é recusado. |
| Casal conclui a mesma chamada | Uma lista fechada sai dos dois painéis, com a conta autora registrada. Duas ações simultâneas ou repetidas mantêm o mesmo fechamento. |
| Substituição ou saída de um integrante | A sessão aberta deixa de autorizar ações dependentes da lotação encerrada. O histórico mostra a composição anterior e as outras funções conservam sua vigência. |
| Hierarquia e escopo | A chefia autorizada acompanha sua equipe no próprio núcleo. Busca, contagem, detalhe e alteração em outro núcleo, com papel insuficiente ou em contexto familiar são recusados, inclusive por requisição direta. Patrimônio e Secretaria podem ter os mesmos integrantes com designações próprias. |

Na validação institucional, a D01 abrange a autoridade de nomeação e supervisão, a visibilidade nominal, a composição de referência, a eventual delegação de Patrimônio à Secretaria e ações que exijam assinatura própria. A supervisão local adicional e as permissões de módulos futuros dependem dessas decisões. A D02 trata das subdivisões que ainda precisem de definição curricular.
