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
3. Entre como secretaria com MFA e escolha o contexto do **Núcleo Jardim**. Em **Matrículas → Solicitações**, abra **Analisar solicitação** para a **Oferta de entrada**. Selecione a aprovação e informe uma referência fictícia, como `DEMO-DECISAO-T10`. Com autorização vigente e vaga, o pedido passa a **Aprovada** e surge um vínculo vigente.
4. Em **Matrículas e histórico**, abra **Transferir matrícula** no vínculo vigente. Escolha **Sementes · Próxima oferta**, selecione o motivo e informe `DEMO-TRANSFERENCIA`. O histórico mostra o fim do vínculo de origem, o destino e a referência. A família vê a nova turma vigente.
5. Em **Ofertas**, abra **Registrar início efetivo** em uma oferta dentro do período previsto que já possa começar. Confirme o início. Novos pedidos entram em espera, e os pedidos em análise ficam em espera se a secretaria tentar aprová-los depois do início.

| Solicitação da família | Transferência pela secretaria |
| --- | --- |
| ![Solicitar matrícula no celular](solicitar-matricula-t10-mobile.jpg) | ![Transferir matrícula no celular](transferir-matricula-t10-mobile.jpg) |

## Regras verificadas

| Operação | Regra |
| --- | --- |
| Solicitação | O contexto familiar define o dependente e o núcleo do convite. O servidor verifica o poder de solicitar matrícula e resolve a oferta pela turma. Um pedido aberto por dependente e oferta impede duplicatas. |
| Decisão | A secretaria do núcleo entra com MFA. Na aprovação, o servidor reconfere a autorização familiar e a vaga, cria o vínculo e registra autor, horário, referência e versão da regra na mesma transação. |
| Espera | Início efetivo, fim do período ou falta de vagas deixam o pedido em espera. A data prevista pode passar enquanto o módulo aguarda início. Uma vaga liberada permite nova análise de um pedido em espera por capacidade. |
| Capacidade | A turma e a oferta precisam ter vaga simultaneamente. Aprovações e transferências bloqueiam as ofertas envolvidas em uma ordem comum antes de calcular a ocupação. |
| Transferência | A avaliação aceita destino no mesmo núcleo, nível, módulo e versão da regra, com vaga e sem início efetivo. A origem termina no mesmo instante em que o destino começa. O vínculo anterior e sua decisão ficam disponíveis no histórico. |
| Vigência | O vínculo começa no instante da decisão. O fim planejado é a meia-noite seguinte ao último dia da oferta, no fuso local. A consulta por data usa início inclusivo e fim exclusivo. Professores consultam a lista atual dentro de suas atribuições. |

Os módulos de chamada poderão consultar `Enrollment::effectiveAt()` na data da ocorrência e usar o vínculo de origem para interpretar o diário histórico. A T10 persiste períodos e decisões. O lançamento de presenças está previsto na T21.

## Resultados e pendências

Execute `pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Test -Filter EnrollmentTest` para repetir os 11 testes da entrega. Eles verificam as permissões familiares e profissionais, o início efetivo, a espera, a última vaga, a vigência em microssegundos, a transferência e as restrições no PostgreSQL. O ensaio com dois processos confirmou uma aprovação e um pedido em espera para a mesma vaga. No navegador, conferimos envio, espera, aprovação e transferência, com formulários de 16 px e ações de 48 px em 320 e 390 px.

As autorizações e ofertas habilitadas pertencem à demonstração local. Corte etário, adoção da versão pedagógica, equivalência de lições e mudanças em módulo em andamento ou entre núcleos seguem em validação institucional. [Propostas da T02](../governanca/regras-pedagogicas.md).

Os vínculos vigentes da matrícula servem à consulta de turma no perfil do aluno. [Perfis da T11](T11-PERFIS.md).

## Lista de espera do núcleo

Em **Organização → Núcleos → Abrir núcleo → Lista de espera**, a administração global e as direções autorizadas configuram a divulgação. **Salvar link fechado** reserva um endereço por núcleo. **Ver prévia do formulário** mostra a experiência das famílias com os campos desativados. Para abrir as inscrições, preencha o nome oficial da instituição, o e-mail para pedidos sobre os dados e o prazo de guarda. Registre a confirmação da direção na tela. **Pausar inscrições** fecha o formulário e mantém o endereço para uma reabertura.

O formulário público funciona por HTTPS, sem conta, e recebe uma solicitação por criança ou adolescente. Usa nome e nascimento, já previstos no perfil da T11, e nome, vínculo declarado e telefone do adulto. E-mail é facultativo. A secretaria confere a representação quando atende à família. Endereço, documentos, saúde e imagem ficam fora da coleta da lista.

A solicitação fica vinculada ao núcleo até o prazo indicado no aviso. A tela da secretaria, no contexto do núcleo, mostra a ordem de chegada, os dados para contato e a ação de retirada. A administração global e as direções podem divulgar e pausar sem abrir dados nominais. Os dados do pedido ficam cifrados e o agendador descarta as entradas vencidas. A lista não cria conta, perfil, matrícula, oferta ou vínculo com turma.

O formulário registra a autorização específica para a lista e o contato sobre vagas. O canal de privacidade recebe pedidos de acesso, correção e retirada. Autorizações de captação ou divulgação de imagem são decisões próprias, por atividade e canal, conforme a D09. [Dicionário de dados e retenção](../governanca/dados-e-privacidade.md) · [Representação e autorizações](../governanca/responsabilidade-e-autorizacoes.md).
