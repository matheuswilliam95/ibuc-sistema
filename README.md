# Sistema IBUC

Sistema em desenvolvimento para aproximar famílias, colaboradores e igrejas participantes do IBUC. O projeto prevê administrações regionais independentes, comunicação com confirmação de ciência, agenda, presença e acompanhamento pedagógico.

A aplicação apresenta a identidade visual em Laravel e três jornadas interativas com estado temporário no navegador. A T06 acrescenta cadastros de organização e currículo no PostgreSQL local. A T07 protege consultas e gravações por papel, escopo, vigência e contexto. A T08 implementa a entrada por convite com confirmação de e-mail, recuperação de senha e MFA para a equipe. A T09 acrescenta a conferência da representação pela secretaria e os poderes por dependente. A T10 acrescenta solicitações de matrícula, decisões por turma e módulo, fila de espera e transferências com histórico. A T11 acrescenta telas próprias para perfis de alunos e colaboradores.

![Identidade visual no computador](docs/identidade-visual/previa-inicial.jpg)

![Formulários com ícones](docs/identidade-visual/campos-com-icones.jpg)

## Executar a prévia

Requisitos: PHP 8.3 ou 8.4 com as extensões do Laravel, Composer 2, Node.js 22.12 ou superior e npm. A prévia não precisa de PostgreSQL ou Redis: seu ambiente de demonstração usa sessão/cache temporários e não envia os formulários.

Clone o repositório e instale as dependências:

```powershell
git clone https://github.com/matheuswilliam95/ibuc-sistema.git
Set-Location -LiteralPath ibuc-sistema/sistema
composer install
```

Em uma instalação nova, prepare a configuração local:

```powershell
Copy-Item -LiteralPath .env.example -Destination .env
php artisan key:generate
npm ci
npm run build
```

Se já houver um `.env` local, mantenha-o. Para esta prévia, o ambiente deve ser `APP_ENV=local`, com `SESSION_DRIVER=array`, `CACHE_STORE=array` e `QUEUE_CONNECTION=sync`, conforme o exemplo versionado.

## Abrir no navegador

Na pasta `sistema/`, com as dependências instaladas:

```powershell
$env:IBUC_STRUCTURE_EXAMPLES = 'true'
php artisan serve --host=127.0.0.1 --port=8000 --no-reload
```

Abra [a prévia visual](http://127.0.0.1:8000/identidade-visual) ou [as três jornadas](http://127.0.0.1:8000/jornadas). Para alterar CSS ou JavaScript, execute `npm run build` e recarregue a página. Nas jornadas, use as abas Família, Professor e Secretaria; recarregar ou reiniciar descarta as simulações.

Esse endereço é local à máquina que executa o Laravel. O repositório compartilha o código, a documentação e as imagens; ele não hospeda o servidor PHP. Os exemplos da interface são acessíveis no laboratório local e nos testes.

Consulte [o guia da identidade](docs/identidade-visual/GUIA.md) para instalar as dependências, reutilizar componentes e orientar as próximas telas.

## Executar organização e turmas

Para abrir o sistema local com uma base nova e vazia, use `-SemExemplos` na preparação e na abertura. As duas ações usam a base local dedicada e a entrada em `/app`.

```powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Prepare -SemExemplos
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Serve -SemExemplos
```

A T06 possui oito formulários com validação no servidor, busca por regional/núcleo e proteção das relações no PostgreSQL. Ela exige um banco local dedicado e permanece desativada por padrão. As [instruções da T06](docs/organizacao/T06-ESTRUTURA.md) explicam os binários PostgreSQL 17.12 e o auxiliar para PowerShell 7.

Com as dependências da aplicação e os binários preparados, execute **da raiz do repositório**:

```powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Prepare
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Serve
```

Abra [Avaliar os acessos](http://127.0.0.1:8001/acessos/demonstracao), escolha uma conta fictícia e depois o contexto. Ana possui contextos separados de professora e responsável; Fábio administra a estrutura global sem acesso nominal a alunos. O [guia da T07](docs/acessos/T07-CONTROLE-DE-ACESSO.md) apresenta os demais exemplos e as regras verificadas.

Núcleos, [Turmas](http://127.0.0.1:8001/estrutura/turmas), Ofertas e Currículo têm telas próprias. Cada formulário de criação também possui sua página e aparece conforme a permissão. A navegação mantém a regional autorizada; cancelar preserva os filtros de origem. A lista Livewire mostra somente alunos da turma permitida.

O auxiliar mantém banco, credenciais, sessões e dados fora do projeto/OneDrive, com bases separadas para demonstração e testes. Os cadastros pedagógicos ficam em rascunho.

Para avaliar a T08, abra [Entrar no IBUC](http://127.0.0.1:8001/conta/entrar). Na caixa de demonstração, consulte `familia.t08@example.invalid` e abra o convite do Núcleo Jardim, com código **JARDIM**. O [guia da T08](docs/acessos/T08-ENTRADA-RESTRITA.md) mostra como confirmar o contato, recuperar o acesso e entrar como equipe com MFA. A demonstração aceita endereços fictícios e usa uma caixa de e-mail local.

Na T09, a família abre **Solicitar vínculo** em **Meu pedido**. A secretaria designada confere o caso em **Representação**. Use `LIA` ou `MATEUS` para avaliar pedidos fictícios do Núcleo Jardim. [Roteiro e telas da T09](docs/acessos/T09-REPRESENTACAO.md).

Na T10, o contexto familiar com poder de matrícula abre **Minhas matrículas**. No contexto da secretaria, **Matrículas** reúne links para as telas de solicitações, histórico e ofertas. [Roteiro e telas da T10](docs/organizacao/T10-MATRICULAS.md).

Na T11, entre como **Eva** na demonstração e use as entradas **Alunos** e **Colaboradores**. A ficha de Lia exemplifica dois responsáveis. A ficha de Ana mostra função, lotação e turma. [Roteiro e telas da T11](docs/organizacao/T11-PERFIS.md).

Na T12, entre com a conta fictícia `direcao.t12@example.invalid`, conclua o MFA e abra **Convites de colaboradores**. [Roteiro da T12](docs/acessos/T12-COLABORADORES.md).

Na T14, escolha **Ana Exemplo**, ative o contexto de professora e abra **Acervo privado**. O envio de um material fictício e seu download podem ser avaliados na própria turma. [Roteiro da T14](docs/infraestrutura/T14-ACERVO-PRIVADO.md).

Na T15, escolha **Renata Exemplo**, ative a direção regional e abra **Mural de avisos** para criar e conferir uma publicação fictícia. O sininho também está disponível no contexto do responsável. [Roteiro da T15](docs/comunicacao/T15-AVISOS.md).

Na T16, ative **Solicitar confirmação de ciência** no formulário de aviso. Use os contextos de Bruno para avaliar a confirmação de cada filho. A equipe acompanha as pendências, envia lembretes e registra retornos em telas próprias. [Roteiro da T16](docs/comunicacao/T16-CIENCIA.md).

Na T17, abra **Tópicos de turma**. A direção, a coordenação e os professores publicam no escopo atribuído. Cada responsável abre sua conversa privada a partir do tópico. As denúncias chegam à fila **Moderação**. [Roteiro da T17](docs/comunicacao/T17-TOPICOS.md).

Na T18, abra **Agenda** e selecione o mês e a agenda do contexto. Os eventos superiores aparecem nas agendas que os herdam. A direção local acompanha orientações e aprovações do núcleo em telas próprias. [Roteiro da T18](docs/agenda/T18-AGENDA.md).

Na T19, escolha a repetição em **Novo evento** e gerencie as datas em **Meus eventos**. Cada ocorrência pode ser editada ou cancelada em sua própria tela. O cancelamento chega ao sininho do público da data e solicita ciência. [Roteiro da T19](docs/agenda/T19-RECORRENCIA.md).

Na T20, use **Configurar inscrições** na data do evento para definir vagas e período. No contexto de responsável, o formulário aproveita o cadastro do dependente. **Minhas inscrições** mostra a confirmação, a espera ou o cancelamento. [Roteiro da T20](docs/agenda/T20-INSCRICOES.md).

Na T21, abra **Chamadas por turma** na data da agenda. A lista usa as matrículas vigentes no início da ocorrência. O professor fecha a chamada completa e registra correções com motivo em uma tela própria. [Roteiro da T21](docs/agenda/T21-CHAMADA.md).

Na T22, vincule a chamada fechada à **lição realizada**. A tela **Acompanhamento de faltas** reúne as tarefas de contato com as famílias da turma e o histórico de tentativas. No contexto da coordenação, **Simular alertas** compara as alternativas da D05 com dados fictícios. [Roteiro da T22](docs/agenda/T22-ACOMPANHAMENTO-DE-FALTAS.md).

Na T23, abra **Equipe na ocorrência** para convocar colaboradores, configurar inscrições ou lançar presença em uma data. A **Ata da ocorrência** publica decisões por assunto e solicita ciência dos colaboradores selecionados. [Roteiro da T23](docs/agenda/T23-PRESENCA-E-ATAS.md).

Na T24, abra **Pedidos de materiais** para consultar o catálogo e solicitar uma variante no contexto do dependente ou do colaborador. Em **Atender pedidos**, a secretaria confirma, separa, libera a retirada e registra entregas parciais ou totais. [Roteiro da T24](docs/materiais/T24-PEDIDOS-E-ENTREGAS.md).

Na T25, envie um PDF fictício para uma regional, núcleo ou turma no **Acervo privado**. Em **Mural de avisos → Novo aviso**, escolha **Orientação** ou **Aviso** e selecione os PDFs disponíveis para todo o público. A família pode buscar pelo título do anexo. [Roteiro da T25](docs/comunicacao/T25-ORIENTACOES-E-PDFS.md).

Na T26, escolher um contexto abre **Minha família** ou **Meu trabalho**. A família troca de dependente pela própria tela e acompanha a agenda, as ciências e os pedidos. A professora abre a chamada da turma e a secretaria encontra os pedidos liberados para retirada. [Roteiro da T26](docs/jornadas/T26-MINHA-FAMILIA-E-MEU-TRABALHO.md).

Na T27, a entrada `/app` pode ser instalada pelo navegador e usa uma tela pública durante falhas de conexão. O projeto Android reutiliza essa entrada e tem preparação para assinatura e associação HTTPS. [Roteiro da T27](docs/infraestrutura/T27-PWA-E-ANDROID.md).

## Seguir a implementação

O [roteiro de implementação](IMPLEMENTACAO.md) organiza as 46 entregas. A T04 tem base visual e três jornadas demonstráveis, com [roteiro de avaliação](docs/jornadas/ROTEIRO-DE-AVALIACAO.md); o aceite com participantes está pendente. As propostas T01–T03 estão prontas para avaliação: acesso, regras pedagógicas, dicionário de dados e autorizações. O usuário escolheu as faixas de 2–5, 6–8, 9–11 e 12–17 anos para o piloto; as demais decisões aplicáveis continuam identificadas. Os módulos posteriores deverão aplicar a autorização da T07 em suas próprias operações.

A T05 propõe o piloto para **100–300 alunos**, considerando o **servidor Hetzner existente**. A T27 tem homologação HTTPS com entrada por conta em `ibuc.vitrineshow.com`. Os perfis e cadastros fictícios ficam no laboratório local. A assinatura Android institucional, os testes nos aparelhos do piloto e o aceite das unidades reais seguem pendentes. A apuração e os alertas automáticos da T22 aguardam a D05. [Abrir o IBUC](https://ibuc.vitrineshow.com/app)

| Material | Conteúdo |
|---|---|
| [Aplicação Laravel](sistema) | Código da prévia e componentes compartilhados |
| [Guia visual](docs/identidade-visual/GUIA.md) | Cores, tipografia e uso dos componentes |
| [Jornadas interativas](docs/jornadas/ROTEIRO-DE-AVALIACAO.md) | T04: passos de avaliação, evidências e capturas de computador/celular |
| [Roteiro](IMPLEMENTACAO.md) | Fases, dependências e critérios de aceite |
| [Matriz de acesso](docs/governanca/matriz-de-acesso.md) | Proposta T01 de permissões, nomeação e substituição, com decisões pendentes |
| [Regras pedagógicas](docs/governanca/regras-pedagogicas.md) | Proposta T02 de currículo, idade, matrícula, remanejamento e faltas |
| [Dados e privacidade](docs/governanca/dados-e-privacidade.md) | T03: campos, finalidade, hipótese legal em análise, leitores e retenção |
| [Responsabilidade e autorizações](docs/governanca/responsabilidade-e-autorizacoes.md) | T03: representação, retirada, ciência, imagem e minutas por finalidade |
| [Fontes e decisões](docs/governanca/fontes-e-decisoes.md) | Evidências dos anexos, referências oficiais e situação das escolhas institucionais |
| [Plano do piloto](docs/piloto/PLANO-DO-PILOTO.md) | T05: público, núcleos/turmas fictícios, ondas, custódia, atendimento e critérios de expansão |
| [Arquitetura e custos](docs/infraestrutura/ARQUITETURA-E-CUSTOS.md) | T05: inventário Hetzner pendente, ambientes, capacidade e custos adicionais/total |
| [Recuperação e operação](docs/infraestrutura/RECUPERACAO-E-OPERACAO.md) | T05: metas propostas, cópias, alertas e roteiro de restauração |
| [Organização e currículo](docs/organizacao/T06-ESTRUTURA.md) | T06: modelo PostgreSQL, oito cadastros locais, isolamento dos testes e evidências da interface |
| [Controle de acesso](docs/acessos/T07-CONTROLE-DE-ACESSO.md) | T07: papéis, escopo, vigência, contextos, Policies e proteção Livewire |
| [Entrada restrita](docs/acessos/T08-ENTRADA-RESTRITA.md) | T08: convite, contato verificado, pedido pendente, recuperação e MFA |
| [Representação familiar](docs/acessos/T09-REPRESENTACAO.md) | T09: conferência, poderes por dependente, revisão de guarda e contatos de apoio |
| [Matrículas](docs/organizacao/T10-MATRICULAS.md) | T10: solicitação, aprovação, capacidade, espera e transferência por turma e módulo |
| [Perfis](docs/organizacao/T11-PERFIS.md) | T11: alunos, colaboradores, responsáveis e acesso por finalidade |
| [Convites de colaboradores](docs/acessos/T12-COLABORADORES.md) | T12: convites nominais, aprovação, vigência e substituição |
| [Auditoria e restauração](docs/infraestrutura/T13-AUDITORIA-E-RESTAURACAO.md) | T13: operações registradas, ensaio com revogações e evidências de recuperação |
| [Acervo privado](docs/infraestrutura/T14-ACERVO-PRIVADO.md) | T14: envio por turma, autoria, download autorizado e retirada |
| [Mural e notificações](docs/comunicacao/T15-AVISOS.md) | T15 — publicação, prévia de público e entrega interna |
| [Confirmação de ciência](docs/comunicacao/T16-CIENCIA.md) | T16 — recibos, revisões, acompanhamento por escopo e atendimento por telefone |
| [Tópicos de turma](docs/comunicacao/T17-TOPICOS.md) | T17 — conversas privadas, denúncias e moderação |
| [Agenda hierárquica](docs/agenda/T18-AGENDA.md) | T18 — eventos por escopo, fusos horários, complementos e aprovação pastoral |
| [Séries e ocorrências](docs/agenda/T19-RECORRENCIA.md) | T19 · repetição, edição de datas e avisos de cancelamento |
| [Inscrições em eventos](docs/agenda/T20-INSCRICOES.md) | T20 · vagas, lista de espera e inscrição pelo dependente do contexto |
| [Chamada por turma](docs/agenda/T21-CHAMADA.md) | T21 · matrículas vigentes na data, presença única e histórico de correções |
| [Acompanhamento de faltas](docs/agenda/T22-ACOMPANHAMENTO-DE-FALTAS.md) | T22 · lições realizadas, tarefas privadas de contato e simulação da D05 |
| [Presença da equipe e atas](docs/agenda/T23-PRESENCA-E-ATAS.md) | T23 · convocações, inscrições, marcações e ciência por assunto |
| [Pedidos e entregas de materiais](docs/materiais/T24-PEDIDOS-E-ENTREGAS.md) | T24 · catálogo por núcleo, reserva de estoque, retirada e histórico de entregas |
| [Orientações e PDFs](docs/comunicacao/T25-ORIENTACOES-E-PDFS.md) | T25 · acervo por grupo, anexos por versão, busca e download autorizado |
| [Minha família e Meu trabalho](docs/jornadas/T26-MINHA-FAMILIA-E-MEU-TRABALHO.md) | T26 · páginas iniciais por contexto, agenda e pendências, chamada e entregas |
| [PWA e Android](docs/infraestrutura/T27-PWA-E-ANDROID.md) | T27 · instalação, tela sem conexão, assinatura e associação HTTPS |
| [Plano do sistema](<output/pdf/Plano de implantação do sistema IBUC.pdf>) | Planejamento funcional e técnico |
| [Backlog](<outputs/01a1da34-6809-7471-91a3-bee58d1ea8c0/Backlog de implantação IBUC.xlsx>) | Entregas e decisões acompanháveis |

## Verificar uma alteração

Execute dentro de `sistema/`:

```powershell
php artisan test
npm test
php vendor/bin/pint --test
npm run build
```

Para incluir os testes PostgreSQL, execute da raiz `pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Test`. Use `-Filter AnnouncementTest` para repetir os testes do mural e das notificações. A execução comum do PHP sinaliza como ignorados os casos que exigem a base dedicada.

As instruções de desenvolvimento estão em [AGENTS.md](AGENTS.md). Credenciais, dependências, logs, banco de dados e arquivos gerados ficam fora do versionamento. A identidade e os materiais institucionais mantêm os direitos de seus respectivos titulares.
