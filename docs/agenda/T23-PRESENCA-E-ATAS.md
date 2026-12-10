# T23 · Presença da equipe e atas

A equipe tem uma lista por ocorrência. Antes do início, quem publicou a ocorrência pode convocar colaboradores ou abrir inscrições naquele dia. O colaborador elegível pode se inscrever pelo seu contexto profissional. A lista guarda a origem da participação e a atribuição usada.

## Avaliar com os exemplos locais

~~~powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Prepare -HttpPort 8004
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Serve -HttpPort 8004
~~~

1. Entre como **Renata Exemplo** no contexto **Direção regional · Regional Aurora** em [Contas de demonstração](http://127.0.0.1:8004/acessos/demonstracao). Na **Agenda**, abra **Encontro da equipe · demonstração T23**. Em **Equipe na ocorrência**, use **Configurar inscrições** ou **Convocar colaborador**. No contexto do colaborador, **Minha participação** mostra a convocação ou a inscrição disponível.
2. Volte ao contexto de Renata e abra **Reunião realizada · demonstração T23**. Em **Equipe na ocorrência → Lançar presença**, marque Ana como presente e Gabi com falta. Confira as duas marcações após salvar.
3. Na equipe, abra **Abrir ata → Nova decisão**. Informe um assunto e uma decisão fictícios. Selecione Ana e Gabi. Para processar a fila na demonstração, execute em outro terminal o comando abaixo.

   ~~~powershell
   pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action DeliverAnnouncements -HttpPort 8004
   ~~~

4. Entre como **Gabi Exemplo** no contexto **Auxiliar · Regional Aurora · Núcleo Jardim · Sementes**. Abra a decisão pelo sininho e toque em **Estou ciente**. Em **Minha participação**, a falta e a ciência aparecem juntas. Na ata, Renata vê Ana com ciência pendente e Gabi com ciência confirmada.
5. Em **Revisar decisão**, altere o encaminhamento e publique. A nova versão tem confirmações próprias. Use **Versão da decisão** para consultar a versão anterior com seu recibo.

O preparo preserva as ocorrências e os registros já lançados. Para repetir a inscrição depois do início do encontro fictício, Renata pode publicar outra ocorrência futura para **Colaboradores** e abrir inscrições na data desejada.

## Escopo e histórico

- A demonstração permite a gestão pelo autor da ocorrência em sua atribuição vigente, em agendas regionais, de núcleo e de turma. A participação exige atribuição no público profissional da ocorrência. Cada conta tem um registro na lista por data, vinculado a um único contexto profissional.
- Inscrição e presença têm registros separados. A presença usa a vigência da atribuição no início do encontro. A chamada da equipe fica disponível a partir desse instante. As marcações guardam situação, última autoria, instante e revisão. Registros pendentes permanecem como **Não lançado**.
- Sempre que a ata publica um assunto, o público selecionado recebe uma obrigação pelo fluxo da T16. Entrega, abertura e **Estou ciente** ficam registrados em momentos distintos. Uma ausência pode confirmar ciência posteriormente. A ata mostra, por versão, o estado de cada destinatário e o horário do recibo. [Confirmação de ciência da T16](../comunicacao/T16-CIENCIA.md).
- Uma revisão conserva as versões anteriores e seus recibos. A seleção de destinatários é refeita para o assunto revisado. O acesso à lista nominal e à ata de gestão permanece com o autor no contexto de publicação. Cada colaborador abre as decisões destinadas ao seu contexto vigente.
- O cancelamento da agenda encerra inscrições e bloqueia a chamada e a publicação de ata para a data. As convocações e inscrições registradas ficam disponíveis como histórico da ocorrência.

A autorização institucional de quem pode gerir listas e atas, o prazo de retenção e a liberação para uso com colaboradores reais seguem em validação. A demonstração registra ciência individual pelo botão **Estou ciente**.

## Verificação

~~~powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Test -Filter 'StaffMeetingTest|AcknowledgementTest'
~~~

Os testes cobrem inscrições habilitadas por data, convocações repetidas, cancelamento, escopo de autorização, vigência no encontro, presenças distintas da ciência e revisões por assunto. No navegador, foram concluídas uma convocação e uma inscrição para a data futura. Na reunião realizada, a equipe marcou uma presença e uma falta. A colaboradora ausente confirmou a decisão pelo sininho. A publicação da revisão abriu duas pendências e preservou o recibo anterior. Os formulários se ajustaram a 320, 390 e 1280 px.
