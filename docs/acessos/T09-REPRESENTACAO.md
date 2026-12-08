# T09 — Representação familiar

**Em validação local com dados fictícios.** A família solicita um vínculo para cada dependente. A secretaria designada confere o pedido no núcleo do convite e define os poderes e a vigência. O e-mail confirmado habilita o pedido. A decisão da secretaria habilita o vínculo familiar.

## Avaliar o fluxo

Prepare a base local com as migrações e inicie o servidor a partir da raiz do repositório.

```powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Prepare
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Serve
```

Abra [Entrar no IBUC](http://127.0.0.1:8001/conta/entrar). Use a opção `-HttpPort 8002` no comando `Serve` se a porta padrão estiver ocupada. Em uma base já preparada, rode `Prepare` para aplicar a migração e a designação da secretaria fictícia. A entrada usa as contas simuladas e a caixa local da [T08](T08-ENTRADA-RESTRITA.md).

1. Entre com a conta fictícia da família após confirmar o e-mail. Em **Meu pedido**, abra **Solicitar vínculo** e envie o código `LIA` no Núcleo Jardim. Use `MATEUS` para enviar outro pedido com a mesma conta.
2. Entre com a conta fictícia da equipe, confirme o segundo fator e escolha **Secretaria · Regional Aurora · Núcleo Jardim**. Em **Representação**, abra o pedido. Confira o dependente esperado, use `DEMO-CONFERENCIA` como referência e conceda os poderes desejados. Informe a data inicial e, se aplicável, a data de término.
3. Volte à família. Em **Meu pedido**, use **Escolher dependente** e confira os poderes daquele vínculo em **Meu dependente**. Acompanhar é o poder que libera a exibição do nome do dependente nesse contexto. Troque de contexto para verificar os poderes concedidos ao outro dependente.
4. Na secretaria, abra **Registrar contestação** em um pedido conferido. Selecione um poder concedido, como **Decidir sobre uso de imagem**, e use `DEMO-REVISAO`. Confira o estado **Em revisão**. Em **Concluir revisão**, escolha restabelecer ou encerrar aquele poder. Em um pedido pendente, a contestação suspende a decisão até a conclusão da revisão.
5. Em **Adicionar contato**, registre um nome fictício como contato de emergência ou como pessoa autorizada a buscar. Para a retirada, confirme que a indicação veio de um responsável com poder vigente para autorizar outra pessoa, e defina o fim da autorização. Use uma referência como `DEMO-INDICACAO`.

| Pedido da família | Conferência da secretaria |
| --- | --- |
| ![Pedido de vínculo no celular](solicitar-vinculo-t09-mobile.jpg) | ![Conferência de poderes no celular](conferir-vinculo-t09-mobile.jpg) |

## Poderes e vigência

| Poder | Efeito do vínculo |
| --- | --- |
| Acompanhar o dependente | Permite consultar o dependente dentro do contexto familiar selecionado. |
| Confirmar ciência | Habilita o representante a confirmar ciência para aquele dependente na T16. |
| Solicitar matrícula e fazer inscrições | Habilita solicitação na T10 e inscrição em evento na T20, conforme as regras dessas entregas. |
| Decidir sobre uso de imagem | Habilita a decisão sobre consentimentos específicos na T34. |
| Autorizar outra pessoa a buscar | Permite registrar uma indicação conferida pela secretaria, com vigência própria dentro do período da representação. |
| Buscar o dependente | Registra o poder de retirar aquele dependente. A pessoa indicada para buscar tem apenas esse poder e pode ser registrada sem conta. |

O contato de emergência tem finalidade de apoio e zero poderes de representação. Se o poder de autorizar retirada for suspenso, revogado ou perder a vigência, a autorização de retirada dele decorrente fica indisponível. Cada contexto é resolvido no servidor para um único dependente. A verificação pelo banco e pela aplicação também rejeita associar um contato à autorização de outro dependente.

O início e o fim valem à meia-noite no fuso da regional. O dia inicial integra o período e a data final marca seu primeiro dia sem efeito. Encerrar o vínculo retira imediatamente o acesso, inclusive em sessão aberta, e mantém o registro da conferência. Para substituir um vínculo conferido, encerre o anterior e decida um novo pedido. A família acompanha os próprios pedidos e a situação do vínculo. As referências e o histórico da contestação ficam na análise da secretaria designada.

## Verificação e pendências

Execute `pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Test -Filter RepresentationTest` para repetir os 11 casos da T09. Eles cobrem e-mail verificado, MFA, designação e isolamento por núcleo, poderes de irmãos, revisão de guarda, contatos de apoio, perda de vigência e restrições do PostgreSQL. A jornada de solicitação, conferência e revisão também foi executada no navegador. Os formulários foram conferidos em 320 e 390 px, com campos de 16 px e ações principais de 48 px.

A avaliação usa códigos de atendimento fictícios associados ao núcleo do convite. A designação operacional da secretaria, a conferência documental, a guarda de evidências e o procedimento presencial de retirada dependem das decisões D03 e D06 e do aceite da direção. A demonstração registra referências `DEMO-` e fica restrita aos ambientes locais de desenvolvimento e teste. [Regras propostas na T03](../governanca/responsabilidade-e-autorizacoes.md).

O poder de solicitar matrícula habilita o fluxo familiar da T10, com análise separada pela secretaria da turma e do módulo. [Roteiro de matrícula](../organizacao/T10-MATRICULAS.md).
