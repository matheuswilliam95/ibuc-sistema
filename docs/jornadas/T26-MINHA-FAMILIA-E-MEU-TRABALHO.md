# T26 · Minha família e Meu trabalho

Ao escolher um contexto, a aplicação abre a página inicial correspondente. Os perfis do aluno e do colaborador têm atalhos próprios. A navegação indica a página ativa no celular e no computador.

## Minha família

O seletor apresenta os dependentes que o responsável pode acompanhar. A escolha ativa o vínculo daquele dependente e atualiza o próximo evento, as ciências pendentes e os pedidos de material em andamento. A agenda considera as publicações vigentes da turma e dos calendários superiores. Vínculos restritos a outros poderes, como solicitação de matrícula, abrem **Meu dependente**.

O próximo evento abre a sua ocorrência na agenda. Cada ciência leva à versão vigente do aviso e usa a confirmação da T16. A lista de pedidos prioriza os que estão disponíveis para retirada ou com entrega parcial. Os atalhos de perfil e pedido abrem seus detalhes em telas próprias.

## Meu trabalho

- Professores e auxiliares veem as chamadas abertas ou a iniciar da turma atribuída. O painel considera ocorrências publicadas, já iniciadas e com lista aberta ou matrículas vigentes na hora de início. A ação abre a geração da lista ou a chamada existente. O fechamento retira a tarefa da página inicial.
- A secretaria vê pedidos liberados para retirada e entregas parciais do seu núcleo. O atalho abre o formulário de entrega da T24. Uma baixa parcial atualiza o saldo exibido no painel.
- As ciências pessoais e os atalhos da função seguem as permissões da atribuição vigente. Agenda, acompanhamento de faltas, acompanhamento de ciências, aprovações pastorais e organização abrem suas próprias telas.

Cada seção de pendências apresenta até três itens. As telas da agenda, das notificações e dos pedidos oferecem a consulta completa. A leitura exige o contexto ativo e os módulos de destino conferem novamente a permissão ao abrir ou executar cada ação.

## Avaliar com dados fictícios

```powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Prepare -HttpPort 8004
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Serve -HttpPort 8004
```

1. Em **Contas de demonstração**, escolha **Bruno Exemplo** e o contexto de **Lia**. Abra um evento ou aviso disponível. Em **Minha família**, selecione **Lucas** e use **Trocar dependente** para ver a agenda, os pedidos e o perfil vinculados a ele. [Abrir a demonstração](http://127.0.0.1:8004/acessos/demonstracao)
2. Escolha **Ana Exemplo** e a atribuição da turma **Sementes · chamada fictícia**. Em **Meu trabalho**, use **Abrir chamada** em um encontro realizado. A demonstração inicial oferece **Encontro realizado · demonstração T21** para gerar a lista com dois alunos fictícios.
3. Use **Bruno** no contexto de **Lia** para pedir duas apostilas. Como **Eva Exemplo**, confirme o pedido, inicie a separação e libere a retirada. Em **Meu trabalho → Pedidos a entregar**, abra **Registrar entrega** e registre uma unidade. O painel mostra **Entrega parcial** e uma unidade pendente.

## Verificação

```powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Test -Filter CommunityHomeTest
```

Os casos da T26 cobrem troca de dependente, isolamento da conta com atribuição profissional e vínculo familiar, poderes do vínculo, abertura e fechamento da chamada e entrega parcial por núcleo. No cenário de encerramento da F2, a primeira terça cancelada gera ciência e a segunda aparece como próximo evento. Repetir a confirmação registra um único recibo por dependente. As simulações da T22 comparam os limiares de faltas com dados fictícios enquanto a D05 está em avaliação.

No navegador, Bruno confirmou a ciência de Lia e trocou para Lucas pelo seletor. Ana abriu e gerou a chamada pelo painel. Eva registrou a entrega de uma unidade e viu o saldo pendente em **Meu trabalho**. As duas páginas foram conferidas em 320, 390 e 1280 px. O aceite institucional e o uso com dados reais seguem em avaliação.
