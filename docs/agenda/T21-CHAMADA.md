# T21 · Chamada por ocorrência e turma

A chamada registra presença, falta e falta justificada dos alunos com matrícula vigente no início do encontro. Cada turma tem sua lista, e cada pessoa tem uma única marcação por ocorrência.

## Avaliar a demonstração

Na raiz do repositório, prepare a base fictícia e inicie o ambiente local.

~~~powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Prepare -HttpPort 8004
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Serve -HttpPort 8004
~~~

1. Em **Contas de demonstração**, selecione Gabi Exemplo e o contexto de auxiliar de **Sementes · chamada fictícia**. Abra **Agenda** e localize **Encontro realizado · demonstração T21**.
2. Na data, abra **Chamadas por turma → Gerar chamada**. A lista reúne as matrículas fictícias de Bia e Davi. Abra **Lançar presença**, marque Bia como presente e Davi com falta, e salve o rascunho.
3. No contexto de professora da mesma turma, Ana pode **Fechar chamada** depois do término, quando todos os alunos tiverem uma marcação.
4. Use **Corrigir presença** na ficha de Davi para registrar falta justificada e um motivo fictício. Em **Histórico de correções**, confira o estado anterior, o novo estado, a autora, a data e o motivo.

O preparo mantém o encontro e a chamada já gravados. Para repetir a jornada, Renata pode publicar outro encontro regional para **Famílias e colaboradores**, com início e fim já passados e dentro da vigência das matrículas fictícias.

## Regras da chamada

- A autorização exige atribuição atual na turma e acesso à ocorrência da agenda. A coordenação consulta a lista da turma atribuída. Docentes e substitutos vigentes geram, lançam, fecham e corrigem. O auxiliar pode gerar e salvar o rascunho.
- A lista é gerada a partir da matrícula cujo início é anterior ou igual ao início da ocorrência e cujo término é posterior. A lista guarda a referência dessa matrícula, preservando a composição da turma para a data. Mudanças posteriores na matrícula passam a valer nas próximas ocorrências.
- O lançamento abre no início de uma ocorrência ativa. O fechamento exige o término do encontro e uma marcação para todos os alunos da lista. **Não lançado** indica pendência de registro. O cancelamento impede a geração e a alteração da chamada.
- Turmas com um aluno em comum usam a mesma marcação para ele na ocorrência. Após o primeiro fechamento dessa marcação, mudanças passam pelo formulário de correção de uma lista fechada. O histórico da tela se limita às correções registradas naquela turma. A apuração usa um único registro finalizado por pessoa e ocorrência.
- O PostgreSQL protege a associação da lista à matrícula e a unicidade por pessoa e ocorrência. O bloqueio do evento coordena gravações com a agenda. A versão da marcação protege contra formulários desatualizados. A correção exige motivo e guarda autora, data e mudança de estado. O motivo é armazenado de forma cifrada e a auditoria registra metadados da operação.

## Decisões e entregas relacionadas

A T21 registra a chamada de alunos em ocorrências publicadas para **Famílias e colaboradores**. O vínculo à lição realizada permite abrir tarefas de contato na T22. A apuração e os alertas automáticos aguardam a D05. [Acompanhamento de faltas](T22-ACOMPANHAMENTO-DE-FALTAS.md).

A lista da equipe usa convocações e inscrições da ocorrência. [Presença da equipe e atas](T23-PRESENCA-E-ATAS.md).

A demonstração usa dados fictícios. O uso com participantes reais e o aceite da direção seguem em avaliação.

## Verificação

~~~powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Test -Filter AttendanceTest
~~~

No navegador, Gabi gerou a lista, marcou uma presença e uma falta e salvou o rascunho. Ana fechou a chamada e registrou a correção da falta para falta justificada. O histórico mostrou a autora e o motivo. Os formulários se ajustaram a 320 e 390 px, com campos de 16 px e ações de 48 px.
