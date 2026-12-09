# T20 · Inscrições em eventos por ocorrência

A família inscreve o dependente do contexto ativo em uma data do evento. A organização define vagas e período de inscrição em cada ocorrência da agenda, inclusive quando a data pertence a uma série.

## Avaliar a demonstração

Execute os comandos da raiz do repositório para preparar o PostgreSQL local com dados fictícios e abrir o sistema.

~~~powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Prepare -HttpPort 8004
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Serve -HttpPort 8004
~~~

1. Em **Contas de demonstração**, escolha Renata Exemplo e ative a direção da Aurora. Em **Agenda → Novo evento**, publique um encontro regional para famílias e colaboradores, com duas datas futuras.
2. Em **Meus eventos**, abra a publicação e escolha **Configurar inscrições** na primeira data. Defina uma vaga, abertura no passado e encerramento até o início do encontro. Configure a segunda data separadamente.
3. Troque para Bruno Exemplo no contexto de responsável por Lia. Abra a primeira data na agenda, escolha **Fazer inscrição** e confirme. **Minhas inscrições** mostra a confirmação. Repita o fluxo no contexto de Lucas para entrar na lista de espera da mesma data.
4. Como Renata, abra **Ver inscrições** na ocorrência. Ao aumentar a lotação, a vaga disponível passa à primeira inscrição em espera. Cancele a primeira data pela tela de cancelamento da agenda. As inscrições daquela data são encerradas e a segunda ocorrência continua disponível.

O cenário usa as contas e vínculos fictícios do projeto. A autorização para inscrição de Bruno no preparo local se limita aos seus dois dependentes fictícios.

## Regras de inscrição

- A família precisa de vínculo vigente com poderes para acompanhar e inscrever o dependente. O formulário carrega o nome e a turma do cadastro. Quando há mais de uma turma elegível, o responsável escolhe entre elas. Ao trocar de dependente, abra o formulário novamente para confirmar a inscrição no contexto escolhido.
- O organizador configura de 1 a 10.000 vagas por ocorrência. O período inclui a hora de abertura e termina no horário de encerramento ou no início do encontro, o que chegar primeiro. Mover o encontro para uma data anterior antecipa o limite efetivo e exige que a família confira novamente a programação antes de se inscrever.
- Cada dependente tem uma inscrição por ocorrência. O PostgreSQL serializa as solicitações no mesmo bloqueio que protege a edição e o cancelamento da agenda. As solicitações são confirmadas enquanto houver vagas. Com a lotação preenchida, as inscrições entram na fila por ordem de registro.
- O aumento da capacidade promove as primeiras inscrições em espera. A capacidade mínima, após haver confirmações, é o total confirmado. O cancelamento da ocorrência encerra confirmações e fila na mesma transação e preserva o histórico da inscrição.
- O histórico familiar segue o dependente e o vínculo atual. A lista nominal exige permissão de leitura de alunos e limita registros à turma ou ao território autorizado, com vínculo atual. A administração global acompanha os totais das próprias publicações globais.

## Delegação e decisões

A delegação técnica associa a conta do próprio dependente, um vínculo responsável e uma ocorrência. A validação exige conta verificada, prazo vigente, ausência de revogação e poderes atuais do responsável. Ela concede somente a inscrição naquela data. A opção está desativada na configuração do aplicativo enquanto a direção e a privacidade deliberam a D12. A edição de delegações e a habilitação de contas de adolescentes dependem dessa decisão.

O cadastro básico registra identidade, vínculo, turma, situação e horários da inscrição. Formulários e termos versionados entram na T33. A [chamada da T21](T21-CHAMADA.md) é uma etapa própria por ocorrência e turma, baseada nas matrículas vigentes na data.

As rotas operam na demonstração local, com dados fictícios. O aceite da direção e o uso com participantes reais seguem em avaliação.

## Verificar no PostgreSQL

~~~powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Test -Filter EventRegistrationTest
~~~

O teste de concorrência usa um esquema isolado e duas conexões que disputam o mesmo bloqueio de evento. Ele verifica uma confirmação e uma inscrição em espera para a última vaga, tanto nos resultados das transações quanto nos registros persistidos.

No navegador, configurei vagas separadas para duas datas fictícias. A primeira participante ficou confirmada e o segundo participante entrou na fila da mesma data. Após o cancelamento, a direção viu as duas inscrições encerradas, e a segunda data continuou com configuração própria. O formulário de lotação se ajustou à largura de 320 px e o de inscrição a 390 px, com controles de 48 px ou mais.
