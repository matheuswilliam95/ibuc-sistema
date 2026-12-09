# T22 · Acompanhamento de faltas

Após fechar a chamada de uma aula realizada, o professor pode vinculá-la à lição do módulo. Cada falta sem justificativa abre uma tarefa privada de acolhimento na turma. A equipe registra o resultado do contato, uma data de retorno quando aplicável e uma observação opcional.

## Avaliar no ambiente local

~~~powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Prepare -HttpPort 8004
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Serve -HttpPort 8004
~~~

1. Em [Contas de demonstração](http://127.0.0.1:8004/acessos/demonstracao), escolha **Ana Exemplo** e o contexto de professora de **Sementes · chamada fictícia**.
2. Abra **Aula realizada · demonstração T22** na **Agenda**. Em **Chamadas por turma**, gere a lista, marque falta para Bia, falta justificada para Davi e feche a chamada. Use **Vincular lição realizada** e informe a lição 1. Se a chamada já estiver vinculada, abra as tarefas.
3. Em **Acompanhamento de faltas**, abra a tarefa de Bia. Selecione **Registrar tentativa** e lance um retorno fictício. Confira a data e o histórico. Se corrigir a presença de Bia para falta justificada, a tarefa passa para o histórico com o registro do retorno.
4. Use **Dora Exemplo** no contexto de **Coordenação** da mesma turma. Abra **Acompanhamento de faltas → Simular alertas**. No cenário com duas faltas sem justificativa e duas justificadas, inclua as justificadas nos dois contadores. Confira o alerta na terceira falta contável e a indicação de revisão na sexta lição.

O preparo preserva o encontro e os registros existentes. Para repetir a jornada com outra aula, publique uma ocorrência obrigatória para **Famílias e colaboradores**, dentro da vigência das matrículas fictícias e com início e fim já passados. Escolha uma lição ainda livre na turma e vincule a chamada apenas se a lição foi executada no cenário.

## Regras verificáveis

- O professor registra a lição explicitamente em uma chamada completa, fechada e com ocorrência realizada. A numeração segue a edição do módulo da turma. Cada número tem uma chamada vinculada por turma. A agenda facultativa, os cancelamentos, rascunhos e chamadas sem vínculo pedagógico ficam fora do acompanhamento.
- A seleção de alunos preserva a matrícula da data da aula registrada pela T21. O acompanhamento exige atribuição atual de professor ou coordenador na turma e matrícula vigente do aluno nesse mesmo grupo. Com o fim da matrícula, o acesso à tarefa termina e o histórico fica preservado.
- A tarefa é única por pessoa e ocorrência. Uma correção para presente ou justificada retira a pendência e preserva as tentativas. Se a mesma marcação voltar a ser falta sem justificativa, a tarefa volta à situação compatível com o histórico de contato. Uma correção que lança a primeira falta sem justificativa de uma lição abre a tarefa.
- O formulário registra autor, atribuição, instante e resultado. A observação fica cifrada no banco e é exibida no histórico aos leitores autorizados. A lista exibe apenas a situação e a data do retorno. Os contatos da ficha familiar continuam sujeitos à matriz de acesso.

## Decisão D05

A simulação **Proposta D05 · v1** usa um aluno fictício com matrícula durante todo o módulo. É possível comparar a soma no módulo com a soma por blocos de seis lições, escolhendo separadamente se as faltas justificadas contam para o alerta e para a revisão.

O aviso simulado aparece uma vez por período quando a contagem chega a três faltas. A indicação de revisão aparece com quatro ou mais faltas em cada marco de seis lições realizadas e na lição final. Uma lacuna de chamada mantém a apuração do período pendente. A revisão simulada orienta análise da coordenação.

Alertas automáticos, regras de equivalência em transferência e reconhecimento de reposição aguardam a D05. Os registros fictícios ficam na base de demonstração para avaliar as correções e o histórico. A direção e a área de privacidade precisam validar a retenção das tentativas e observações antes do uso com participantes reais.

## Verificação

~~~powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Test -Filter Absence
~~~

Os testes exercitam a chamada aberta, ocorrências facultativas e canceladas, lição duplicada, correções, tentativa repetida, isolamento de acesso, cifragem e os limites da simulação. No navegador, a professora vinculou a lição e registrou um retorno. A tarefa saiu das pendências após uma correção, com o retorno disponível no histórico. A coordenação comparou os contadores e conferiu os marcos. Os formulários foram verificados em 320, 390 e 1280 px, com campos de 16 px e ações principais de 48 px.
