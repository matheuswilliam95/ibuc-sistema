# T10 — Matrículas por turma e módulo

**Em validação local com dados fictícios.** A T10 registra a solicitação da família, a decisão da secretaria, a ocupação de vaga e o histórico de transferência. A matrícula usa a pessoa do dependente e pode existir sem uma conta infantil.

## Avaliar o fluxo

Na raiz do repositório, prepare a base local e inicie o servidor.

```powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Prepare
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Serve
```

Abra [Entrar no IBUC](http://127.0.0.1:8001/conta/entrar). Para usar a porta 8002, passe `-HttpPort 8002` ao comando `Serve`. A preparação inclui três ofertas fictícias do Núcleo Jardim com as turmas **Sementes** e **Descobertas**. A oferta **Em andamento** já tem início efetivo, a oferta **De entrada** está disponível para análise, e a **Próxima oferta** permite testar uma nova solicitação ou transferência.

1. Com a conta fictícia da família, peça a conferência do vínculo para `LIA` ou `MATEUS`. Em **Representação**, a secretaria concede **Solicitar matrícula e fazer inscrições** e, se quiser exibir o nome no contexto familiar, **Acompanhar o dependente**. [Roteiro da T09](../acessos/T09-REPRESENTACAO.md).
2. Entre como família, escolha o dependente e abra **Minhas matrículas → Solicitar matrícula**. Selecione **Sementes · Oferta em andamento** para ver **Em espera**. Envie outro pedido para **Sementes · Oferta de entrada** para ver **Aguardando análise**.
3. Entre como secretaria e escolha o contexto do **Núcleo Jardim**. Em **Matrículas → Solicitações**, abra **Analisar solicitação** para a **Oferta de entrada**. Selecione a aprovação e informe uma referência fictícia, como `DEMO-DECISAO-T10`. Com autorização vigente e vaga, o pedido passa a **Aprovada** e surge um vínculo vigente.
4. Em **Matrículas e histórico**, abra **Transferir matrícula** no vínculo vigente. Escolha **Sementes · Próxima oferta**, selecione o motivo e informe `DEMO-TRANSFERENCIA`. O histórico mostra o fim do vínculo de origem, o destino e a referência. A família vê a nova turma vigente.
5. Em **Ofertas**, abra **Registrar início efetivo** em uma oferta dentro do período previsto que já possa começar. Confirme o início. Novos pedidos entram em espera, e os pedidos em análise ficam em espera se a secretaria tentar aprová-los depois do início.

| Solicitação da família | Transferência pela secretaria |
| --- | --- |
| ![Solicitar matrícula no celular](solicitar-matricula-t10-mobile.jpg) | ![Transferir matrícula no celular](transferir-matricula-t10-mobile.jpg) |

## Regras verificadas

| Operação | Regra |
| --- | --- |
| Solicitação | O contexto familiar define o dependente e o núcleo do convite. O servidor verifica o poder de solicitar matrícula e resolve a oferta pela turma. Um pedido aberto por dependente e oferta impede duplicatas. |
| Decisão | A secretaria entra no contexto autorizado do núcleo. Na aprovação, o servidor reconfere a autorização familiar e a vaga, cria o vínculo e registra autor, horário, referência e versão da regra na mesma transação. |
| Espera | Início efetivo, fim do período ou falta de vagas deixam o pedido em espera. A data prevista pode passar enquanto o módulo aguarda início. Uma vaga liberada permite nova análise de um pedido em espera por capacidade. |
| Capacidade | A turma e a oferta precisam ter vaga simultaneamente. Aprovações e transferências bloqueiam as ofertas envolvidas em uma ordem comum antes de calcular a ocupação. |
| Transferência | A avaliação aceita destino no mesmo núcleo, nível, módulo e versão da regra, com vaga e sem início efetivo. A origem termina no mesmo instante em que o destino começa. O vínculo anterior e sua decisão ficam disponíveis no histórico. |
| Vigência | O vínculo começa no instante da decisão. O fim planejado é a meia-noite seguinte ao último dia da oferta, no fuso local. A consulta por data usa início inclusivo e fim exclusivo. Professores consultam a lista atual dentro de suas atribuições. |

Os módulos de chamada poderão consultar `Enrollment::effectiveAt()` na data da ocorrência e usar o vínculo de origem para interpretar o diário histórico. A T10 persiste períodos e decisões. O lançamento de presenças está previsto na T21.

## Resultados e pendências

Execute `pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Test -Filter EnrollmentTest` para repetir os 11 testes da entrega. Eles verificam as permissões familiares e profissionais, o início efetivo, a espera, a última vaga, a vigência em microssegundos, a transferência e as restrições no PostgreSQL. O ensaio com dois processos confirmou uma aprovação e um pedido em espera para a mesma vaga. No navegador, conferimos envio, espera, aprovação e transferência, com formulários de 16 px e ações de 48 px em 320 e 390 px.

As autorizações e ofertas habilitadas pertencem à demonstração local. Corte etário, adoção da versão pedagógica, equivalência de lições e mudanças em módulo em andamento ou entre núcleos seguem em validação institucional. [Propostas da T02](../governanca/regras-pedagogicas.md).

Os vínculos vigentes da matrícula servem à consulta de turma no perfil do aluno. [Perfis da T11](T11-PERFIS.md).

## Matrícula presencial pela Secretaria

Em **Meu trabalho → Nova matrícula**, a Secretaria abre o formulário do núcleo em que está atuando. Os cartões ilustrados separam **Dados do aluno**, **Dados do responsável legal** e **Turma do núcleo**. Informe nome e nascimento do aluno, nome, vínculo e telefone principal do responsável. O segundo telefone e o e-mail são opcionais e aparecem na ficha quando informados. Os telefones e o nascimento têm máscara e validação no servidor. Os dados de contato, identificação e turma bastam para preparar a ficha presencial.

1. Selecione uma turma com oferta aberta e vaga. Se houver um cadastro do núcleo com o mesmo nome e data de nascimento, o formulário pede que a Secretaria confirme qual cadastro usar.
2. Em **Salvar e abrir ficha para impressão**, imprima a ficha A4 Modelo 2 com o pedido de matrícula e o termo separado e facultativo de imagem e voz. Uma alteração nos dados ou na turma gera uma nova versão da ficha.
3. Depois da assinatura em papel, abra **Registrar assinatura**. Confira o vínculo do responsável, a assinatura e a referência da ficha. Anexe a digitalização em PDF, JPG ou PNG de até 10 MB e use **Registrar assinatura e efetivar**. A vaga é conferida novamente, e a matrícula e o documento assinado aparecem em **Matrículas e histórico**.

**Aguardando assinatura** reúne as preparações abertas do núcleo, disponíveis por sete dias. A preparação cifrada é descartada ao efetivar ou ao vencer. A matrícula efetivada mantém a origem presencial, o vínculo de contato e o documento assinado protegido. A família atende presencialmente e o cadastro segue direto para esse fluxo, sem pedido na fila de espera ou criação de conta para a criança. O prazo de guarda dos documentos de matrícula segue na D06.

## Lista de espera do núcleo

Em **Organização → Núcleos → Abrir núcleo → Lista de espera**, a administração global e as direções autorizadas configuram a divulgação. **Salvar link fechado** reserva um endereço por núcleo. **Ver prévia do formulário** mostra a experiência das famílias com os campos desativados. Para abrir as inscrições, preencha a identificação da instituição responsável, o e-mail do núcleo para pedidos sobre os dados e o prazo de guarda. O formulário destaca esse e-mail para as famílias que querem retirar o nome da lista. Registre a confirmação da direção na tela. **Pausar inscrições** fecha o formulário e mantém o endereço para uma reabertura.

O formulário público funciona por HTTPS, sem conta, e recebe uma solicitação por criança ou adolescente. Em **Dados do responsável**, a mãe, o pai ou o responsável legal informa o próprio nome, vínculo e telefone principal. E-mail, segundo telefone e endereço residencial são facultativos. Em **Dados da criança ou adolescente**, a família informa nome, data de nascimento e pode indicar o sexo como Masculino ou Feminino. A secretaria confere a representação quando atende à família.

As opções de saúde e de igreja ou denominação abrem separadamente na seção da criança. Alergias e condições de saúde relevantes para o cuidado em eventual participação têm autorização facultativa própria. Igreja ou denominação, usada para orientar o atendimento da família, tem outra autorização facultativa. O servidor confere cada escolha antes de gravar a informação e registra o texto aceito na solicitação cifrada. Essas escolhas não alteram a posição na fila. A coleta de documentos e imagem pertence a fluxos próprios.

A solicitação fica vinculada ao núcleo até o prazo indicado no aviso. Em **Lista de espera → Ver fila de espera**, a direção acompanha os totais do núcleo. A secretaria autorizada abre a fila pelo mesmo botão **Lista de espera** na página do núcleo. Ela consulta os pedidos em ordem de chegada, filtra pela situação e usa **Registrar contato** depois de atender à família. **Marcar como pendente** desfaz esse registro. As duas ações preservam a posição e o prazo da solicitação.

Em **Ver dados da solicitação**, a secretaria consulta os detalhes. O acesso e as ações são auditados. O canal de privacidade recebe pedidos de acesso, correção e retirada. Após conferir a representação, a secretaria pode retirar a solicitação ou registrar a revogação de cada autorização. A revogação elimina os dados correspondentes e preserva a posição na fila e a outra escolha. O agendador descarta as entradas vencidas.

O formulário registra a autorização específica para a lista e o contato sobre vagas junto à versão do aviso e seu prazo de guarda. Autorizações de imagem são decisões próprias, por atividade e canal, conforme a D09. [Dicionário de dados e retenção](../governanca/dados-e-privacidade.md) · [Representação e autorizações](../governanca/responsabilidade-e-autorizacoes.md).

### Efetivar uma matrícula da fila

1. Na solicitação, a Secretaria do núcleo abre **Preparar matrícula** e escolhe a turma da oferta. Se houver um perfil do mesmo núcleo com nome e nascimento correspondentes, a Secretaria confere e escolhe se deve usar esse perfil. A ação **Salvar e abrir ficha para impressão** registra a preparação, abre a ficha preenchida e deixa a solicitação em **Aguardando assinatura**.
2. Use **Imprimir ficha e termo** para imprimir em A4 ou salvar como PDF pelo navegador. Em **Registrar assinatura**, o atalho **Imprimir ficha preenchida** reabre a ficha da preparação atual. Se a turma mudar, imprima a ficha atualizada para assinatura.
3. Após o responsável assinar a matrícula em papel, em **Registrar assinatura**, confira os dados e a referência da preparação. Anexe a digitalização em PDF, JPG ou PNG de até 10 MB. Um PDF pode reunir as páginas assinadas. O sistema reconfere a preparação, o período e as vagas da turma e da oferta no momento da efetivação.
4. O aluno passa a constar na turma. A solicitação aparece no filtro **Matriculadas** enquanto estiver dentro do seu prazo de guarda. Em **Matrículas e histórico**, a Secretaria do núcleo consulta o vínculo e baixa o documento assinado por um link privativo com validade curta.

### Conteúdo da ficha impressa

O modelo usa os termos revisados do Núcleo Ana Rita como referência. A ficha traz a identificação do aluno, do responsável e da turma, o pedido de matrícula e a ciência sobre o uso dos dados.

A impressão em A4 separa os dados do aluno e do responsável dos dados da turma. Os parágrafos ficam justificados, as páginas são numeradas e o termo reserva espaço para anotações e assinatura. Cada área de assinatura traz a referência da solicitação e da preparação.

O **Modelo 2** explica por que o IBUC registra momentos de aulas, cultos, confraternizações, retiros e visitas. A Secretaria informa a atividade, a data ou o período e por quanto tempo guardará os originais. Antes da divulgação, apresenta à família a foto, o vídeo ou o áudio e informa o motivo do uso, quem poderá ver e por quanto tempo. O responsável marca suas escolhas para fotografar, gravar e divulgar, e assina o termo opcional em separado. [Representação e autorizações](../governanca/responsabilidade-e-autorizacoes.md#5-imagem-e-mídia--d09) · [LGPD, artigos 8 e 14](https://www.planalto.gov.br/ccivil_03/_ato2015-2018/2018/lei/l13709compilado.htm) · [ECA, artigo 17](https://www.planalto.gov.br/ccivil_03/leis/l8069.htm#art17).

O cadastro da matrícula reaproveita o nome e nascimento do aluno, o nome do responsável e o telefone principal. Esses dados sustentam a identificação e o contato do núcleo. A criação de contas e a autorização de acesso familiar seguem o fluxo de representação. As informações facultativas da fila mantêm as condições da coleta original.

A digitalização fica cifrada na área privada e vinculada à matrícula. A conferência registra a conta da Secretaria, o horário e a turma. O descarte da solicitação no prazo do aviso preserva o histórico da matrícula e seu documento. A definição do prazo de guarda dos documentos da matrícula segue na D06.
