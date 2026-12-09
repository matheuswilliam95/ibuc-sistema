# T19 · Séries, ocorrências e cancelamento

A agenda mantém um evento de origem e uma ocorrência identificável por data. A demonstração está em validação com dados fictícios.

## Avaliar a série

Com as dependências instaladas, execute os comandos da raiz do projeto.

~~~powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Prepare -HttpPort 8003
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Serve -HttpPort 8003
~~~

1. Na [demonstração local](http://127.0.0.1:8003/acessos/demonstracao), escolha Renata Exemplo e ative a direção da Aurora.
2. Em **Agenda → Novo evento**, escolha uma agenda de origem autorizada, informe o horário e selecione **Toda semana** com três datas. A contagem inclui a primeira data. A mesma tela aceita data única, repetição a cada duas semanas e repetição mensal.
3. Em **Meus eventos**, abra o evento e escolha **Editar data**. Use **Somente esta data**, **Desta data em diante** ou **Toda a série**. Nas alterações em bloco, o deslocamento de dias e os horários preenchidos se aplicam às datas futuras selecionadas. Ocorrências que já começaram e datas canceladas preservam o histórico.
4. Escolha **Cancelar data** na segunda ocorrência e informe um motivo fictício. A primeira e a terceira continuam na agenda. A segunda mantém o horário que tinha, com o estado **Cancelado** e o motivo.
5. Troque para Bruno Exemplo no contexto de responsável por Lia. Abra o sininho, leia o aviso e confirme em **Estou ciente**. O link **Ver data na agenda** abre a ocorrência cancelada.

Para verificar a aprovação em um núcleo que a exige, envie uma edição como autora da turma. A agenda mantém os dados vigentes enquanto a proposta está em análise. A direção local designada abre **Aprovações pastorais → Alterações de data**. O cancelamento de uma data futura publica a mudança de imediato. Uma proposta que inclui uma data cancelada precisa ser recusada antes de uma nova edição.

## Regras verificadas

- O limite da série é de 156 datas. A geração usa o calendário local do evento e armazena os horários em UTC. Nas séries mensais, um mês sem o dia escolhido usa seu último dia. A série retoma o dia original no mês que o contém.
- As agendas inferiores usam as mesmas ocorrências da publicação de origem. A migração gera uma ocorrência para cada evento existente e preserva suas URLs. A orientação local continua associada ao evento e aparece nas datas ativas.
- Alteração, cancelamento e notificação usam a origem autorizada e a atribuição do autor. O cancelamento e o agendamento dos avisos são registrados na mesma transação. O aviso usa o público do evento, a fila de entregas da T15 e a ciência da T16. Uma origem global gera avisos regionais referentes à mesma data. A entrega é deduplicada por conta dentro de cada aviso regional.

## Integrações do roteiro

| Entrega | Integração com a ocorrência |
| --- | --- |
| T20 | Vincular a inscrição à ocorrência e usar `acceptsRegistration()` como condição de abertura. Conferir novamente sob bloqueio na transação que confirma a vaga. |
| T21 | Vincular a chamada à ocorrência e usar `allowsAttendance()` antes de gerar ou lançar presença. Aplicar também as regras de frequência da entrega. |
| T41 | Vincular a reserva à ocorrência e liberar o ambiente na transação do cancelamento. |

As transações que inserirem inscrição, presença ou reserva devem coordenar com o bloqueio do evento de origem. A ocorrência cancelada retorna indisponível nas verificações de inscrição e chamada. O tratamento de inscrições existentes, a geração da chamada e a liberação de reservas entram com os respectivos módulos.

As rotas da agenda são restritas à demonstração local. O uso com participantes reais e o aceite da direção seguem em avaliação.

## Verificação

~~~powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Test -Filter CalendarTest
~~~

No navegador, a série fictícia de três terças teve o horário alterado a partir da segunda ocorrência. O cancelamento preservou a primeira e a terceira. A conta familiar recebeu o aviso, confirmou ciência e abriu a data cancelada. Os formulários se ajustaram a 320 e 390 px, com campos de 16 px e ações principais de 48 px.
