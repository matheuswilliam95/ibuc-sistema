# Tesouraria e controle financeiro dos núcleos

Escopo da F7, com prioridade para o controle de despesas na T45. A primeira entrega publicada em homologação abrange lançamento de compras com notinhas, cadastro de fornecedores, conferência de documentos, registro de pagamentos e prestação de contas por núcleo. A Tesouraria e a Direção validam as regras de operação e o aceite institucional do piloto. [F7 no roteiro](../../IMPLEMENTACAO.md#f7) · [Publicação em homologação](https://ibuc.vitrineshow.com/tesouraria).

## Situação antes da primeira entrega

**Tesouraria** existe como área do quadro de responsáveis, subordinada à Diretoria do Núcleo. O caminho atual é **Núcleos → Abrir núcleo → Ver responsáveis**. Após a aprovação da designação e durante sua vigência, a pessoa pode selecionar o contexto de Tesouraria em **Trocar contexto** e consultar suas designações. Quando a função é de um casal, cada integrante usa a própria conta. A área é atribuída pelo quadro e está ausente do seletor **Contas do piloto → Adicionar contexto**. [Quadro de responsáveis](../organizacao/RESPONSAVEIS-DO-NUCLEO.md) · [Área de responsabilidade](../../sistema/app/Organization/ResponsibilityArea.php) · [Contextos do piloto](../../sistema/app/Accounts/PilotAccounts.php).

Na revisão `89f4fb7`, a designação concedia `responsibilities.own` e a aplicação ainda aguardava as rotas e os registros financeiros. A matriz de acesso já previa permissões financeiras expressas, detalhadas na primeira entrega da T45. [Catálogo de permissões](../../sistema/app/Access/RoleCatalog.php) · [Designação aprovada](../../sistema/app/Organization/UnitResponsibilities.php) · [Matriz de acesso da T01](../governanca/matriz-de-acesso.md).

## Ferramentas do Controle de Custos em Máquinas

A leitura do `PLANO_DE_IMPLEMENTACAO.md`, das rotas, dos formulários e de `tests/Feature/MillWorkflowTest.php` do projeto **CONTROLE DE CUSTOS EM MÁQUINAS**, no diretório `Mill Custos`, confirmou os fluxos abaixo no código. Os dois projetos usam Laravel 13. A normalização de fornecedores, a identificação de documentos repetidos e o cálculo dos valores em centavos são candidatos a reaproveitamento de código. As telas, a autorização e os anexos usam a base do IBUC.

| Recurso encontrado | Aplicação no IBUC | Referência no Mill Custos |
|---|---|---|
| Compra avulsa com rascunho, fornecedor no próprio formulário, câmera, seleção de vários arquivos e envio rápido de nota para compra existente | Registrar a compra de balcão pelo celular e juntar a notinha na hora ou depois. Oferecer seleção de arquivos em qualquer dispositivo e arrastar e soltar no computador. | `app/Http/Controllers/ProcurementController.php`, `resources/views/procurements/purchase-uploads.blade.php`, `app/Http/Controllers/FiscalController.php` |
| Cadastro, busca e edição de fornecedores, com consulta de CNPJ que sugere dados e permite completar o cadastro manualmente | Reutilizar fornecedores do núcleo, cadastrar um novo durante o lançamento e oferecer consulta opcional de dados empresariais quando o provedor estiver definido. | `app/Http/Controllers/VendorController.php`, `app/Support/CnpjLookup.php`, `resources/views/vendors/purchase-dialog.blade.php` |
| Vários documentos por compra, fila de conferência, rejeição, reabertura, exceção com motivo e totais documentados | Conferir nota fiscal, cupom ou recibo, sinalizar duplicidades e divergências e abrir os lançamentos que compõem os totais. | `app/Http/Controllers/FiscalController.php`, `app/Models/FiscalDocument.php`, `app/Models/Procurement.php` |

O fluxo de cotações convertidas em compras e a importação de XLSX com prévia e revisão por linha ficam como referência para uma evolução da T45, conforme a necessidade de compras planejadas ou de migração de histórico.

## Primeira entrega da T45

| Tela | O que a equipe consegue fazer |
|---|---|
| **Resumo** | Ver os totais de competência e caixa, o valor em aberto e a cobertura documental das compras do núcleo ativo. Abrir a lista que compõe cada total. |
| **Despesas** | Navegar em tabela compacta com data, descrição, fornecedor, categoria, valor, vencimento e situações de pagamento e documentação. Buscar pelo fornecedor, pela descrição ou pelo número da nota. Filtrar por período, categoria, situação, módulo ou área. |
| **Nova despesa / Lançar compra** | Registrar uma despesa a pagar ou já paga fora do aplicativo. O atalho de compra usa o mesmo registro financeiro, com escolha ou cadastro de fornecedor, foto ou arquivo da notinha e opção de salvar rascunho. Após confirmar, abrir a compra ou lançar outra. |
| **Detalhe da despesa** | Consultar documentos de compra, comprovante da baixa e histórico. Registrar pagamento, cancelar uma despesa em aberto, corrigir um pagamento registrado por engano ou registrar estorno efetivo, conforme a permissão. |
| **Anexar notinha** | Fotografar ou anexar um documento durante o lançamento ou em uma compra existente. Quando os dados estiverem disponíveis, preenchê-los no envio. Quando houver só o arquivo, encaminhá-lo à conferência para completar os dados depois. |
| **Conferir documentos** | Filtrar os recebidos e as divergências. Abrir o documento junto com o valor da compra, completar os dados e aceitar, recusar ou reabrir a conferência conforme a permissão. |
| **Fornecedores** | Buscar, cadastrar, editar e desativar fornecedores do núcleo. Abrir o cadastro a partir da compra e voltar ao formulário com o fornecedor selecionado e os demais campos preservados. |
| **Configurações** | Manter as categorias e as contas de caixa ou banco que identificam de onde saiu o dinheiro. Preservar os nomes e referências usados no histórico ao desativar um item. |
| **Prestação de contas** | Consultar e exportar em CSV despesas, pagamentos, fornecedor, valor documentado e pendências do recorte autorizado. Identificar filtros, base de datas, regional, núcleo e data de emissão. |

A lista, o formulário, a conferência e o detalhe têm rotas próprias. A navegação mantém a regional, o núcleo e os filtros de origem. A interface reaproveita os componentes `x-ui.*` e os tokens do projeto, com rótulos legíveis, prévia dos arquivos selecionados e indicação de envio ou erro no computador e no celular. [Guia visual](../identidade-visual/GUIA.md).

### Dados e regras de lançamento

- **Despesa.** A regional e o núcleo são resolvidos no servidor. São obrigatórios descrição, categoria, valor positivo em reais e data de competência, que indica quando o gasto foi reconhecido. Vencimento, observação, área ou evento e módulo são informados quando úteis. Um módulo selecionado deve ser válido para o escopo. Materiais, eventos, cantina e manutenção são categorias iniciais sugeridas para validação.
- **Compra.** É uma despesa com fornecedor vinculado na confirmação. O rascunho pode começar pela foto. A descrição identifica o material ou serviço comprado, e o formulário sugere a data da compra como competência. A data de emissão do documento e a data do pagamento são campos próprios. O gasto confirmado pode receber documentos depois. O formulário oferece a mesma baixa para compras já pagas fora do aplicativo.
- **Fornecedor.** O nome é obrigatório. CNPJ, contato comercial, telefone e e-mail são facultativos. Buscar pelo nome ou CNPJ na lista e sugerir cadastros existentes durante o lançamento. Tratar duplicidade pelo CNPJ normalizado no escopo e sinalizar possíveis duplicatas por nome quando faltar CNPJ. A desativação preserva os históricos e retira o fornecedor das opções de novas compras. A consulta externa, quando adotada, preenche sugestões para revisão, com limite de requisições, cache de respostas válidas e preenchimento manual disponível em caso de falha.
- **Pagamento.** Guarda valor, data efetiva, conta de saída, meio empregado e comprovante quando disponível ou exigido pela regra aprovada. A baixa é um registro vinculado à despesa. A primeira entrega recebe uma baixa integral por despesa, inclusive para gasto já pago. Parcelas, pagamentos parciais e estornos parciais podem usar registros próprios numa etapa posterior da T45.
- **Situação.** Um rascunho confirmado passa a **Em aberto**. A confirmação da baixa passa a despesa a **Paga**. Uma despesa em aberto pode ser **Cancelada** com motivo. Uma devolução integral gera um estorno vinculado na data da devolução e passa a despesa a **Estornada**. Um pagamento lançado por engano é invalidado com motivo e a despesa volta a ficar em aberto. Pagamentos, correções e estornos preservam o histórico.
- **Totais.** A visão de competência mostra o valor originalmente reconhecido na data do gasto e a situação de cada despesa confirmada, excluindo cancelamentos. A visão de caixa usa a data efetiva de pagamento ou estorno, exclui os pagamentos invalidados e mostra pagamentos, estornos e gasto líquido em separado. **Em aberto** soma os compromissos pendentes do recorte indicado. O saldo de caixa ou banco entra quando houver saldo inicial e registro das entradas e saídas.

### Notinhas e conferência

- **Registro documental.** Uma compra pode ter várias notas fiscais, cupons ou recibos. Cada documento pode ter mais de um arquivo, como o PDF e o XML de uma mesma nota. Aceitar imagens da câmera ou galeria e PDF. Receber XML como anexo de nota fiscal, com validação específica do formato. Na conferência, registrar tipo, emitente, data de emissão e valor. Registrar número e série, chave de acesso e identificação fiscal do emitente ou destinatário quando aplicáveis.
- **Conferência e exceções.** Um envio rápido começa em **Aguardando conferência**. Quem tem autorização completa os dados, confere o arquivo e aceita ou recusa. Recusar, reabrir ou encerrar uma pendência por exceção exige motivo e autoria. Exibir na compra **Falta documento**, **Aguardando conferência**, **Parcial**, **Completa**, **Valor em divergência** ou **Encerrada com justificativa**, conforme os registros. A situação do pagamento é independente. O comprovante da baixa fica vinculado ao pagamento.
- **Cobertura documental.** Somar uma vez o valor de cada documento de compra aceito. O saldo a comprovar é a diferença positiva entre o valor da compra e o total aceito, calculada por compra. Mostrar valores aceitos acima do lançamento como divergência. Exibir separadamente as pendências encerradas por exceção, com valor e justificativa. A aceitação ou reabertura de uma nota atualiza os totais documentais. A despesa e sua baixa continuam com os valores registrados nas respectivas operações.
- **Repetição e correção.** Reaproveitar o identificador da operação ao reenviar o formulário ou o anexo. Detectar documentos repetidos por chave fiscal ou pela combinação de emitente, tipo, série e número no núcleo. Se a única evidência for a repetição do mesmo arquivo, sinalizar para conferência. Uma nota repetida em outro formato deve ser vinculada ao documento existente. Um erro de envio preserva o rascunho ou a compra existente e permite retomar o anexo sem gerar outra despesa.
- **Arquivos privados.** Aplicar os controles da T14 ao escopo financeiro. Validar conteúdo, formato e tamanho no servidor, armazenar os arquivos em privado e revalidar a autorização da despesa na prévia e no download. Registrar as operações conforme a T13. A exportação é auditada e contém apenas os campos autorizados do relatório. [Acervo privado da T14](../infraestrutura/T14-ACERVO-PRIVADO.md) · [Auditoria da T13](../infraestrutura/T13-AUDITORIA-E-RESTAURACAO.md) · [Dados e retenção da T03](../governanca/dados-e-privacidade.md).

### Acesso por núcleo e rastreabilidade

Usar a designação aprovada do quadro para o contexto financeiro do núcleo. Uma conta pode ter a designação de Tesouraria junto a outras funções. O contexto ativo e o vínculo vigente determinam as permissões de cada operação. Conceder explicitamente consulta, lançamento de despesas e anexos, manutenção de fornecedores, conferência de documentos, baixa e estorno, configuração e exportação. Caso a Direção delegue lançamentos a outras áreas, limitar o envio aos registros autorizados do núcleo. Quando exigir aprovação prévia, aplicar a regra formalizada e registrar quem aprovou. A consulta pela Direção local ou regional depende de permissão própria e do escopo delegado. A visão global segue a consolidação da T44, com dados agregados. [Matriz da T01](../governanca/matriz-de-acesso.md) · [Controle de acesso da T07](../acessos/T07-CONTROLE-DE-ACESSO.md) · [Consolidação da T44](../../IMPLEMENTACAO.md#f6).

Aplicar o mesmo filtro de escopo a telas, totais, seletores, exportações, arquivos e URLs diretas. Revogação ou término de vigência produz efeito na próxima requisição. Guardar valores em centavos de real e usar chaves que impeçam misturar registros de regionais e núcleos. Gravar mudanças e eventos de auditoria em transação, com ator, horário, ação, escopo e referência. Bloquear baixa ou estorno duplicado no banco, inclusive se duas contas enviarem ao mesmo tempo. [Auditoria da T13](../infraestrutura/T13-AUDITORIA-E-RESTAURACAO.md).

## Sequência da F7

1. **T45, despesas e notinhas por núcleo.** Modelar categorias, contas, fornecedores, despesas, baixas, estornos e documentos. Entregar o contexto financeiro, o lançamento móvel, a lista, a fila de conferência e a prestação de contas. Ensaiar com dados fictícios em PostgreSQL e no navegador.
2. **T45, razão completo.** Acrescentar contribuições, ofertas, patrocínios, saldos iniciais e movimentações de caixa e banco. Permitir lançamentos no escopo regional quando expressamente autorizados e consolidação por regional, núcleo e módulo. Pedido entregue, valor de referência e moeda pedagógica seguem sem efeito automático no razão. [Pedidos e entregas da T24](../materiais/T24-PEDIDOS-E-ENTREGAS.md).
3. **T46, pagamentos integrados.** Com provedor escolhido e T45 concluída, ensaiar cobrança, confirmação verificada de recebimento, estorno e conciliação em ambiente de teste. Repetir um retorno e comprovar que existe um único lançamento. A Tesouraria concilia um ciclo com o extrato, explica divergências e aprova a prestação de contas antes de liberar cobranças reais.

O detalhamento da primeira entrega mantém a estabilização da operação e as dependências T24 e T44 registradas para a T45. A T46 mantém a dependência da T45. [Roteiro da F7](../../IMPLEMENTACAO.md#f7) · [Plano de implantação, páginas 13 e 17](<../../output/pdf/Plano de implantação do sistema IBUC.pdf>) · [Planilha do backlog, T45 e T46](<../../outputs/01a1da34-6809-7471-91a3-bee58d1ea8c0/Backlog de implantação IBUC.xlsx>).

## Critérios de aceite da primeira entrega

1. Dois integrantes de uma designação aprovada operam com contas individuais. Uma despesa lançada por um e baixada pelo outro preserva ambos os autores. Ao trocar para outra função ou revogar o vínculo, os poderes financeiros desse contexto deixam de valer.
2. Duas pessoas de núcleos fictícios diferentes só consultam e alteram o próprio escopo. A mesma restrição se mantém ao trocar identificadores na URL ou solicitar um CSV ou comprovante. A consulta regional autorizada abrange somente os núcleos delegados.
3. Uma despesa fictícia de R$ 120,00 de janeiro, paga em fevereiro, aparece na competência de janeiro e no caixa de fevereiro. Antes da baixa, compõe o total em aberto. Depois da baixa, sai desse total. A lista filtrada e o CSV reproduzem os mesmos valores.
4. Duas confirmações simultâneas da mesma baixa produzem um pagamento e um evento de sucesso. Um cancelamento ou uma correção exige motivo. Um estorno efetivo em março aparece no caixa de março com vínculo ao pagamento de fevereiro. O histórico permite conferir os dois movimentos.
5. Uma entrega de material da T24 preserva seu fluxo habitual e gera zero lançamentos financeiros. A lista e o formulário de despesas funcionam no celular e por teclado, mantendo os filtros ao voltar.
6. No celular, cadastrar um fornecedor somente com nome, voltar à compra com os campos preenchidos, fotografar um cupom e retomar o rascunho. Confirmar a compra uma vez, reenviar após uma falha simulada e encontrá-la pelo fornecedor na lista. Quando a consulta de CNPJ estiver ativa, simular indisponibilidade e concluir o cadastro manualmente.
7. Em uma compra fictícia de R$ 100,00 já paga, uma nota de R$ 60,00 aceita e outra de R$ 40,00 aguardando conferência mostram R$ 60,00 documentados e R$ 40,00 a comprovar. Aceitar a segunda completa a documentação. Anexar PDF e XML da mesma nota preserva os totais. Reabrir a conferência devolve R$ 40,00 ao saldo documental. O caixa permanece em R$ 100,00 pagos e o CSV apresenta os R$ 40,00 a comprovar.
8. Repetir a chave de uma nota em outra compra do mesmo núcleo e verificar o bloqueio. Conferir um documento acima do valor da compra e verificar que a diferença fica visível. Encerrar uma pendência por exceção e conferir autor, motivo e valor no histórico. Uma conta sem permissão de conferência ou de outro núcleo recebe recusa na ação e no acesso ao anexo.

## Decisões para o piloto

| Quem valida | O que formalizar |
|---|---|
| Direção e Tesouraria | Quem pode lançar, manter fornecedores, conferir documentos, dar baixa e exportar, a quem esses poderes podem ser delegados e o que a Direção local e regional pode consultar. Registrar junto à D01. |
| Tesouraria do piloto | Categorias e contas iniciais, despesas já pagas a incluir, quando aceitar cupom ou recibo, como tratar divergências e documentos de compras compartilhadas entre núcleos e se haverá aprovação prévia ou limites por valor. |
| Tesouraria, tecnologia e responsáveis pela privacidade | Prazo de guarda, leitores e recuperação de registros e anexos, conforme D06 e D11. Definir o provedor se a consulta de CNPJ for adotada. |

A validação técnica registra os cenários acima com dados fictícios. O aceite institucional registra o escopo e a unidade autorizados antes do uso com despesas reais. [Decisões do roteiro](../../IMPLEMENTACAO.md#decisões-que-precisam-de-uma-pessoa-responsável).

## Uso da primeira entrega

1. Em **Núcleos → Abrir núcleo → Ver responsáveis**, cadastre a designação na área **Tesouraria** e conclua a aprovação do quadro. Se a função for de um casal, indique as duas contas individuais.
2. Na conta designada, abra **Trocar contexto → Tesouraria** e consulte o núcleo no cabeçalho. Em **Configurações**, cadastre as categorias e as contas de saída usadas pela unidade.
3. Use **Lançar compra** para selecionar ou cadastrar o fornecedor, informar o valor e anexar a notinha. **Salvar rascunho** permite retomar o preenchimento. Para uma segunda notinha, abra a despesa e use **Anexar notinha**. Use **Acrescentar outra via** para anexar o PDF e o XML de uma mesma nota ao mesmo documento.
4. Em **Conferir documentos**, abra o arquivo, complete os dados e registre a decisão. Em **Detalhes da despesa**, use **Registrar pagamento** para dar baixa de um pagamento já realizado e anexar seu comprovante.
5. Em **Prestação de contas**, escolha o período e a base de datas. Use **Exportar CSV** para obter os lançamentos do recorte, com os valores financeiros e documentais.

Os poderes financeiros desta entrega são concedidos à designação vigente de Tesouraria do núcleo. A consulta externa de CNPJ depende da escolha do provedor. No cadastro inicial, o preenchimento do CNPJ é manual.

## Publicação em 24/12/2026

A revisão `t45-dc1e7157eff6e7db` está ativa em homologação. A migração das tabelas financeiras foi aplicada após a verificação da cópia cifrada do PostgreSQL. A homologação passou a usar um diretório privado dedicado aos anexos, com gravação, leitura e remoção técnica verificadas.

No navegador, uma conta fictícia selecionou o contexto de Tesouraria, cadastrou um fornecedor no lançamento, anexou a foto de uma notinha, aceitou o documento, registrou a baixa e conferiu o CSV. As larguras verificadas foram 320, 390 e 1280 px. Os cenários com dados fictícios ocorreram no laboratório isolado. No endereço publicado, saúde, entrada, manifesto e redirecionamento para autenticação nas rotas de Tesouraria, conferência e exportação responderam conforme o esperado.

O aceite técnico da entrega inclui 13 testes de Tesouraria e Pedidos, com 390 asserções no PostgreSQL. O ensaio de concorrência fez duas confirmações aguardarem o bloqueio do mesmo núcleo e registrou uma única baixa. Passaram os 20 testes JavaScript, a compilação de assets e Blade e a verificação de estilo PHP.

A suíte geral foi interrompida após o aceite focado. O cenário de revisão de anexos de avisos que falhou durante as execuções paralelas passou na reexecução com disco de teste isolado, com 33 asserções.
