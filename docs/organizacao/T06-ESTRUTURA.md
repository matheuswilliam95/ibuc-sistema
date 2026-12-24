# T06 — Organização, currículo e turmas

**Estado:** Em validação técnica e institucional. **Data:** 14/11/2026; continuidade atualizada em 07/12/2026. Esta entrega implementa a estrutura no Laravel e no PostgreSQL, com telas próprias para consulta e cadastro local. A [autorização T07](../acessos/T07-CONTROLE-DE-ACESSO.md) já protege essas operações; o uso real continua dependendo do acesso restrito T08 e das decisões da F0 aplicáveis ao fluxo.

## 1. O que pode ser experimentado

Em [Organização](http://127.0.0.1:8001/estrutura), escolha a regional e a área que deseja abrir. A pedido do usuário, listagens e criação foram separadas em páginas próprias:

| Tela | Endereço local | Finalidade |
|---|---|---|
| Organização | `/estrutura` | Acessos às áreas e quantidades de registros da regional |
| Regionais | `/estrutura/regionais` | Regionais acessíveis no contexto ativo e acesso à página de cada uma |
| Página da regional | `/estrutura/regionais/{region}` | Código, fuso horário e acessos à direção, às atribuições e às áreas da organização |
| Núcleos | `/estrutura/nucleos` | Unidades da regional, com acesso à página de cada núcleo |
| Página do núcleo | `/estrutura/nucleos/{unit}` | Dados do cadastro e acessos a responsáveis, turmas, ofertas e níveis |
| Turmas | `/estrutura/turmas` | Busca por nome e filtro por núcleo, sem formulário de criação |
| Ofertas | `/estrutura/ofertas` | Módulo, edição, regulamento, período e capacidade propostos |
| Currículo | `/estrutura/curriculo` | Edições, níveis, faixas, módulos e regulamentos em rascunho |
| Novo cadastro | `/estrutura/novo-cadastro` | Escolha do tipo com ajuda ilustrada e link para o formulário |
| Formulário escolhido | `/estrutura/novo-cadastro/{type}` | Uma tela exclusiva para cada um dos oito tipos, com a ilustração do cartão no cabeçalho e o seletor da regional em destaque |

Nas telas de formulário, o título, as ações e os painéis ocupam a mesma coluna, com largura máxima de 850 px. A seção **Vínculos do cadastro** reúne a regional e as escolhas aplicáveis ao item, como a edição de um módulo ou a oferta e o nível de uma turma. A criação de regional começa pelos dados da própria regional.

Os links mantêm a regional selecionada. O menu destaca a seção atual; “Nova turma” abre somente seu formulário. Cancelar retorna aos filtros de origem; salvar leva à listagem da área correspondente. Links antigos com `?form=...`, busca ou núcleo são encaminhados para a nova página adequada.

Em **Regionais**, use **Abrir regional** no cartão. A página mantém a regional selecionada ao abrir núcleos, turmas, ofertas ou currículo. O quadro **Direção e atribuições** reúne as ações permitidas pelo contexto. [Nomeação e conferência da Direção regional](../acessos/T07-CONTROLE-DE-ACESSO.md#habilitar-a-segunda-conta-e-nomear-a-direção-regional).

Em **Núcleos**, o seletor em verde-lima identifica a regional. Use **Abrir núcleo** no cartão para ver código, regional e fuso horário da regional. **Ver responsáveis** abre o quadro quando o contexto atual autoriza sua consulta. Os atalhos **Ver turmas** e **Ver ofertas** mantêm o núcleo e a regional selecionados. Quando a regional está sem núcleos, a ilustração apresenta o cadastro e a ação **Novo núcleo** aparece para quem tem permissão. O formulário explica como preencher nome e código, sinaliza duplicidade no próprio campo e retorna à lista da regional ao salvar ou cancelar.

Em **Turmas**, os seletores da regional e do núcleo ficam em destaque. Os cartões usam o padrão de **Núcleos** e identificam regional, núcleo, nível, edição, oferta, período e capacidade. A busca continua limitada à regional autorizada. Em **Nova turma**, o núcleo escolhido na lista vem selecionado e filtra as ofertas. O cadastro também orienta o caminho quando ainda falta uma oferta. Salvar mantém a regional e o núcleo na listagem, e cancelar retorna aos filtros de origem.

Em **Ofertas**, cada cartão mostra o módulo planejado, o núcleo, o período previsto e o total de vagas para as turmas. **Nova oferta** mantém em destaque a regional e o núcleo escolhido na lista. O formulário da Direção local seleciona o núcleo da atribuição ativa e oferece os módulos cadastrados no currículo da regional. Para criar uma oferta, a edição do currículo precisa ter um módulo e um regulamento cadastrados. Após salvar o rascunho, use a oferta para vincular as turmas do período.

Em **Currículo**, a regional fica em destaque e cada edição em rascunho reúne suas faixas etárias, módulos com a quantidade de lições e versões do regulamento. Os atalhos **Novo nível**, **Novo módulo** e **Novo regulamento** abrem formulários separados com a edição selecionada. Ao cancelar, o formulário volta ao cartão da edição. A lista vazia orienta o cadastro da primeira edição.

Com permissão de gestão do currículo, use **Novo subnível** no nível principal e escolha o núcleo, o código e a faixa etária. O subnível aparece nas turmas e nas designações de professores do núcleo escolhido. Use **Editar** para alterar nome, código, ordem ou idades de um nível ou subnível. A edição preserva as turmas e designações vinculadas.

Há oito formulários: regional, núcleo, edição, nível, módulo, regulamento, oferta e turma. Eles enviam ao Laravel, validam no servidor e persistem no PostgreSQL. Recarregar a página preserva os registros. As prévias `/identidade-visual` e `/jornadas` continuam usando seus próprios exemplos; a T06 não converte ciência, chamada ou entrega da T04 em operações reais.

Os componentes `x-ui.*`, ícones e gradientes suaves foram reutilizados. O seletor compartilhado agora também aceita erro e o associa ao campo. Os campos mantêm 16 px; rótulos/botões, 14 px; apoio, pelo menos 12 px. No celular há acesso direto a “Novo cadastro”, navegação em janela e uma coluna de conteúdo.

Em **Novo cadastro**, a ilustração fica à esquerda e o título e o resumo ficam à direita. O botão **Criar novo** fica alinhado à direita, abaixo do texto. O ícone de informação, no canto superior direito, abre um balão com a função do cadastro e um exemplo fictício. O balão aparece no centro da área visível, em qualquer posição de rolagem. Em telas baixas, o conteúdo rola dentro do balão. O botão **Fechar ajuda** e a tecla Escape devolvem o foco ao ícone. **Criar novo** leva à tela de criação com a regional e os filtros escolhidos.

<details>
<summary>Prompts e arquivos das ilustrações</summary>

As oito imagens do ImageGen integrado foram preparadas em WebP de 720 × 480 em [public/brand/cadastros](../../sistema/public/brand/cadastros/). Cada geração combinou o prompt comum e o tema da tabela.

> Create a single landscape 3:2 editorial illustration for a small contextual help balloon in an IBUC (Instituto Bíblico Único Caminho) web application. Consistent style for an eight-image educational series: refined matte gouache and cut-paper shapes, hand-drawn detail kept sparse and legible at a thumbnail, gentle depth, ivory background #F7F8F5, forest green #326748, soft sage, lime #D9EC9A and small muted coral and slate blue accents. Use a clean centered horizontal composition with a little breathing room on all edges. The idea should be understandable in one glance at 320px wide. An illustration only, no interface chrome, no typography, no labels, no letters, no numbers, no watermark, no logo. No text is to appear anywhere.

| Arquivo | Tema enviado |
|---|---|
| `region.webp` | Visualize a fictitious organizational regional hub, using an overhead folded map with one large soft green outlined territory and three distinct small illustrated church buildings at separate points INSIDE the territory. Each church stands for a local branch (núcleo). A curved dotted path or gentle lines unite the three, so their shared regional boundary is obvious. A soft coral location marker on one of them helps read the map. Avoid any real geographic outline or administrative names. |
| `unit.webp` | Visualize one local branch (núcleo) serving multiple classrooms. Center a welcoming modest Brazilian neighborhood church with a green roof, a small cross and a clear front entrance. Immediately beside it, three small coherent classroom spaces/furnished lesson tables loosely arranged as little cutaway vignettes, clearly linked to the same building by clean subtle paths. One building is the dominant landmark. No map and no text. |
| `edition.webp` | Visualize an edition of a curriculum as a specific version. An upright forest-green ring binder with a subtle book motif, open to reveal three broad color-coded divider tabs and different sets of lesson pages. A smaller closed muted earlier binder rests behind, suggesting previous and current editions. Keep bold simple organized shapes, not dense sheets or mock text. |
| `level.webp` | Visualize a level in a child and teen educational curriculum. Show a row of four low stepped platforms increasing from left to right, each clearly holding a differently colored study book, the second platform subtly singled out with a sage halo. The books become progressively more advanced through form, from a picture-book to a thicker open study Bible. Use easily readable shapes and no badges, numerals or text. |
| `module.webp` | Visualize a module as one ordered study block in a larger curriculum. A featured open green study workbook with a small ribbon at the center, and a simple progression of three large light-colored illustrated lesson cards laid out alongside it in sequence with subtle connecting dots. Emphasize that these pages are a single coherent course segment. Do not depict a schedule or a calendar. Keep pages free of text and marks resembling words. |
| `rule.webp` | Visualize a written version of pedagogical rules. Center a broad cream document on a dark sage clipboard with three simple clearly legible large checkmarks and softly stylized horizontal lines that must not form text; a small date marker and a distinct verification seal next to it. Focus on approval and criteria without badges or legal imagery. No letters or numbers. |
| `offering.webp` | Visualize a module offered in a real period at a local branch. Place a dark green study book next to an upright desk calendar with a visible unlettered date grid and a soft coral highlighted range of several consecutive slots. A small church above or beside the calendar anchors the offering in a particular place. Three items together tell the story: content, dates, location. No numbers or text anywhere. |
| `classroom.webp` | Visualize an IBUC class from inside a welcoming church classroom. A friendly adult teacher and four diverse fictional children around one low lesson table with an open Bible in the center, in an uncluttered room with soft warm light. Calm, age-appropriate school setting, stylized gouache illustration with well-defined silhouettes and readable faces, focus on this one group together. No text. |

</details>

Capturas atuais: [listagem de turmas no computador](telas-separadas-turmas-desktop.jpg) e [formulário no celular](telas-separadas-cadastro-mobile.jpg). As capturas iniciais de [computador](estrutura-desktop.jpg) e [celular](estrutura-mobile.jpg) preservam a proposta anterior à separação. Os cadastros “Turma de avaliação visual” e “Turma de navegação” são fictícios e foram incluídos no banco de demonstração para conferir envio, persistência e retorno à lista; não são adicionados pelo seeder.

## 2. Modelo implementado

```mermaid
flowchart LR
    R["Regional"] --> U["Núcleo"]
    R --> E["Edição regional / versão"]
    E --> L["Níveis / faixas"]
    E --> M["Módulos / quantidade de lições"]
    E --> P["Regulamento em rascunho"]
    U --> O["Oferta / período previsto"]
    M --> O
    P --> O
    O --> T["Turma / capacidade proposta"]
    L --> T
```

| Registro | Identidade e vínculos | Garantia principal |
|---|---|---|
| `regions` | Código único, nome e fuso IANA | Contexto explícito para os demais cadastros |
| `local_units` | Regional, código e nome | Código único dentro da regional |
| `curriculum_editions` | Regional dona, código, versão, nome e referência | Código/versão únicos por regional; estado rascunho |
| `levels` | Regional e edição, código, ordem, faixa etária e, para subníveis, nível principal e núcleo | Níveis principais têm código e ordem únicos por edição. Subníveis têm código único por edição e núcleo, ordem única por nível principal e núcleo e idades contidas na faixa principal. |
| `curriculum_modules` | Regional/edição, código, ordem e quantidade de lições | Identidade por edição e contagem positiva |
| `pedagogical_rules` | Regional/edição e versão | Rascunho sem corte, transição, 29/02 ou vigência escolhidos automaticamente |
| `module_offerings` | Regional/núcleo/edição/módulo/regulamento, período, fuso e capacidade | Módulo e regulamento pertencem à mesma edição/regional; início efetivo permanece vazio |
| `classrooms` | Oferta, regional/núcleo/edição herdados, nível, código, nome e capacidade | Oferta e nível são compatíveis; nome pode se repetir em outras unidades |

A edição tem dona regional explícita nesta entrega. Um futuro catálogo nacional poderá fornecer a referência de origem para uma adoção regional versionada; a T06 não publica nem distribui um currículo nacional oficial.

## 3. Proteção no servidor e no banco

`CreateStructureRecord` aceita apenas os campos previstos para cada cadastro. Na criação de turma, regional é o contexto local selecionado; núcleo e edição são derivados da oferta, não aceitos de campos ocultos extras. Nível, módulo, regulamento e opções relacionadas são conferidos dentro da regional e edição correspondentes. Erros conhecidos retornam em português sem expor SQL.

O PostgreSQL também verifica as relações por **chaves estrangeiras compostas**: trocar apenas o ID de regional, núcleo, edição, oferta ou nível não produz um registro válido. Excluir uma referência em uso ou mudar o núcleo de regional com ofertas vinculadas é recusado. Restrições `CHECK` protegem estado de rascunho, datas, quantidades, faixas e identidade dos registros.

Restrições de exclusão GiST impedem faixas etárias sobrepostas entre níveis principais de uma edição e entre subníveis do mesmo nível principal no mesmo núcleo. Elas usam os tipos de intervalo nativos do PostgreSQL. O banco também confere a faixa do nível principal e o núcleo ao gravar turmas e designações de professores. [Restrições do PostgreSQL 17](https://www.postgresql.org/docs/17/ddl-constraints.html).

`ClassroomDirectory` exige a regional e confere o núcleo opcional dentro dela. A busca trata `%` e `_` como caracteres literais, usa parâmetros e retorna até 100 turmas por consulta. Os seletores usam IDs e identificam os contextos; nomes não funcionam como chave de vínculo.

**Atualização T07:** selecionar regional não comprova permissão. Agora a conta fictícia precisa escolher um contexto vigente; Policies, consultas e ações verificam papel, escopo e vínculo no servidor, inclusive contagens, filtros, URL direta e Livewire. A entrada HTTP permanece restrita por ambiente, opção explícita, loopback e base dedicada. O acesso definitivo de participantes depende da T08.

## 4. Decisões pedagógicas preservadas

O seeder usa as faixas escolhidas pelo usuário: N1 2–5, N2 6–8, N3 9–11 e N4 12–17 anos. A escolha não decide data de corte, remanejamento, vigência ou edição completa. Todas as edições, regulamentos, ofertas e turmas permanecem em **rascunho**; o banco recusa sua ativação nesta etapa.

Os regulamentos criados pela tela começam com decisões e vigência vazias. Uma edição em rascunho pode estar incompleta: a T06 impede sobreposição, mas a conferência de cobertura completa, aprovação, publicação e imutabilidade de versão adotada entrará antes da matrícula real. Não há enquadramento automático por idade.

As datas de fevereiro–abril de 2027, 12 lições, capacidades de 25/50 e nomes do cenário são exemplos, sem confirmação de calendário, lotação ou conteúdo oficial. A T10 usa ofertas fictícias próprias para verificar a ocupação de vagas por turma e por oferta, mantendo os rascunhos dessa estrutura em avaliação. [Matrículas](T10-MATRICULAS.md).

## 5. Executar no Windows com PostgreSQL isolado

Requisitos: PHP/Composer/npm da aplicação, extensão `pdo_pgsql`, **PowerShell 7** e binários PostgreSQL **17.12** utilizados nesta execução. O [site oficial do PostgreSQL para Windows](https://www.postgresql.org/download/windows/) aponta para os [arquivos de binários da EDB](https://www.enterprisedb.com/download-postgresql-binaries). O runtime não integra o repositório.

O auxiliar `sistema/scripts/local-postgres.ps1` usa por padrão os binários em `%LOCALAPPDATA%/IBUC/postgresql-17.12/pgsql/bin`. Se já houver uma instalação compatível, informe `-PostgresBin` com a pasta dos executáveis; ele prepara seu próprio cluster, sem usar o banco de outro projeto.

Na raiz do repositório, depois de instalar as dependências Laravel e compilar o frontend conforme o README:

```powershell
# Use um processo separado: a configuração não altera o .env existente.
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Prepare
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Serve
```

Abra [Avaliar os acessos](http://127.0.0.1:8001/acessos/demonstracao), selecione uma conta fictícia e um contexto. A partir daí, navegue por Organização, Turmas e cadastros permitidos. `Prepare` migra e adiciona o cenário T06/T07 sem apagar a base ou reativar acessos retirados. `Serve` fica executando no terminal até Ctrl+C. O `StructureDemoSeeder` continua sem criar usuários; as contas de avaliação são acrescentadas pelo `AccessDemoSeeder`.

| Recurso do auxiliar | Configuração |
|---|---|
| Dados, logs e custódia local | `%LOCALAPPDATA%/IBUC/structure-development`, fora do OneDrive e do Git |
| Escuta do banco | `127.0.0.1:55432` por padrão; `-Port` altera a porta do cluster dedicado |
| Demonstração | Banco/papel `ibuc_structure_demo` |
| Testes | Banco/papel `ibuc_structure_test`, separado da demonstração |
| Credenciais | Geradas localmente, cifradas por DPAPI para a conta Windows e guardadas no diretório restrito; não impressas ou versionadas |
| Papéis da aplicação | Sem superusuário, criação de base ou criação de papel; conexão cruzada entre demo/test recusada |
| Navegador | Loopback, sessão cifrada e cache no PostgreSQL dedicado, caixa local para mensagens fictícias da T08 |

O auxiliar confere o diretório do cluster antes de preparar bancos e recusa configuração Laravel em cache. Ele não registra serviço do Windows, altera DNS ou acessa o Hetzner. `Stop` encerra o PostgreSQL dedicado, preservando os dados:

```powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Stop
```

Em outra estação, mantenha desenvolvimento e testes separados, sem `DB_URL` sobrepondo o destino. A entrada HTTP só aceita PostgreSQL de loopback nos bancos `ibuc_structure_demo`/`ibuc_structure_test`, ambiente `local`/`testing` e `IBUC_STRUCTURE_DEMO=true`; a opção é desativada por padrão. Em produção, as rotas `/estrutura` não são registradas.

## 6. Conferir a entrega

```powershell
# Raiz do repositório: suíte completa com a conexão dedicada de teste.
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Test

# Dentro de sistema/: frontend e estilo.
npm test
php vendor/bin/pint --test
npm run build
php artisan view:cache
php artisan route:list --env=production --path=estrutura --json
```

O teste do banco confere driver, host, ausência de URL substituta e nome real do banco antes de migrar. Os casos usam transações revertidas ao final; não executam limpeza sobre um banco compartilhado. `php artisan test` sem o ambiente de PostgreSQL isolado informa os casos T06 como **ignorados**, não como integridade aprovada em SQLite. A migração T06 exige PostgreSQL explicitamente.

As verificações abrangem criação dos oito registros, seeder repetido, homônimos, busca literal, campos extras, referências incompatíveis entre regionais e entre edições da mesma regional, atualização/exclusão de referências, faixas sobrepostas, valores inválidos, ativação recusada, entrada local protegida e reversão/reaplicação da migração em transação isolada. O exercício de backup/restauração T13 ainda não foi feito.

**Resultado da implementação inicial:** 39 testes PHP, com 345 asserções, passaram no PostgreSQL dedicado. **Após a separação solicitada:** 42 testes PHP, com 395 asserções, passaram, incluindo ausência de formulário nas consultas, criação em tela exclusiva, cancelamento com filtros, regional nos links e redirecionamento dos endereços anteriores. Os 10 testes Node das jornadas, o build Vite, a compilação Blade e a formatação Pint também passaram. As rotas de estrutura continuam ausentes em produção (`[]`); não houve alteração de esquema nesta revisão.

No navegador foram conferidos cadastro persistido, busca da turma depois de navegar entre regionais, erro de faixa com foco e descrição, filtros de opções e menu móvel com Escape/retorno do foco. Os oito formulários foram medidos em 320 px; a tela de turma também em 390, 768 e 1440 px, sem rolagem horizontal. Textos medidos: 16/14/12 px; campos e botões principais: mínimo 48 px. Nenhum aviso/erro de console foi observado na inspeção final. Leitor de tela real, ampliação de texto a 200%, rede limitada, Android físico e aceite da equipe continuam pendentes.

Na revisão das telas separadas, as seis páginas e os oito formulários foram novamente medidos em 320 px, sem rolagem horizontal. Cadastro foi conferido também em 390/768/1440 px e a listagem em computador. Foram verificados cancelamento com a busca preservada, salvamento seguido da listagem, seção ativa, menu móvel e Escape com retorno do foco; a inspeção final de console não mostrou avisos/erros.

## 7. Continuidade

- [x] Modelo, integridade PostgreSQL, consulta por regional e oito formulários locais implementados.
- [x] Cenário fictício reutilizável, testes de servidor/banco e conferência responsiva executados.
- [ ] Decisões institucionais aplicáveis e avaliação com a equipe registradas.
- [x] T07: atribuições, vigência, contexto autorizado e Policies implementados e verificados com dados fictícios; aceite institucional pendente.
- [ ] T08–T12: acesso restrito, representação, matrícula e colaboradores.
- [ ] T13/T14: auditoria, recuperação ensaiada e acervo privado.

A [T08](../acessos/T08-ENTRADA-RESTRITA.md) implementa a avaliação de entrada restrita. O próximo ID é **T09**. Os detalhes do Hetzner podem ser incorporados quando o usuário os fornecer, conforme a T05.
