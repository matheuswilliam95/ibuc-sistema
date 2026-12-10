# T24 · Pedidos e entregas de materiais

O catálogo da demonstração reúne materiais por núcleo, com variante, unidades em estoque e local de retirada. Cada solicitação corresponde a uma variante e à quantidade escolhida. A família usa o contexto do dependente para pedir e acompanhar o andamento. Colaboradores com acesso ao catálogo do seu núcleo podem solicitar para si no contexto profissional.

## Avaliar com dados fictícios

~~~powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Prepare -HttpPort 8004
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Serve -HttpPort 8004
~~~

1. Em [Contas de demonstração](http://127.0.0.1:8004/acessos/demonstracao), escolha **Bruno Exemplo** e **Responsável por Lia Exemplo**. Abra **Pedidos de materiais → Ver catálogo** e solicite duas unidades de **Apostila de demonstração**.
2. No contexto de **Eva Exemplo**, secretaria do Núcleo Jardim, abra **Atender pedidos**. Abra o pedido de Lia e use, em sequência, **Confirmar pedido**, **Iniciar separação** e **Liberar retirada**.
3. Em **Registrar entrega**, informe uma unidade e um nome fictício de recebedor. Use **Conferir entrega** para revisar o material, o recebedor e o saldo previsto. Ao confirmar, o pedido fica em **Entrega parcial** e resta uma unidade.
4. Registre a segunda retirada em uma nova conferência. O pedido fica **Entregue** e apresenta as duas baixas no histórico. No contexto de Lia, o responsável acompanha a situação e as quantidades.
5. Para conferir o cancelamento, faça outro pedido de duas unidades, entregue uma e escolha **Cancelar saldo pendente** no atendimento. O saldo não entregue volta à disponibilidade do núcleo.

O preparo preserva as contagens e os pedidos já registrados. Em **Atender pedidos → Catálogo do núcleo**, a secretaria pode cadastrar uma variante fictícia ou ajustar o estoque de uma já cadastrada. A tela informa as unidades reservadas que a contagem precisa cobrir.

## Saldo, recibos e acesso

- O pedido registra material, variante, núcleo, local de retirada, quantidade e beneficiário. A confirmação reserva o saldo disponível. A separação e a liberação de retirada são registradas em seguida.
- Cada baixa reduz as unidades físicas e reservadas pela quantidade entregue. O cancelamento devolve apenas o saldo ainda reservado à disponibilidade. Uma família pode cancelar seu próprio pedido enquanto ele estiver solicitado. A secretaria pode cancelar o saldo pendente durante o atendimento.
- A conferência de entrega está vinculada ao pedido, ao atendente, ao contexto e à versão do saldo. Reenviar a mesma confirmação recupera a baixa registrada. Quando outro envio altera o pedido, uma conferência antiga exige nova revisão.
- A secretaria da demonstração atua no próprio núcleo. A representação deve estar vigente e permitir acompanhamento para ver o pedido daquele dependente. A solicitação exige também o poder de matrícula e inscrição nesta avaliação. O servidor confere o vínculo do solicitante antes de confirmar, preparar e entregar.
- A entrega guarda quantidade, horário, recebedor e atendente. O nome do recebedor e o motivo do cancelamento ficam cifrados e são exibidos no atendimento autorizado. O histórico da família mostra a situação, as quantidades e as datas do próprio pedido.

As operações desta etapa são de catálogo, pedido, estoque e retirada. A D10 segue em avaliação para catálogo real, contagem física, operadores, recebimento, cancelamento e devolução. O fluxo está disponível com dados fictícios na demonstração local.

## Verificação

~~~powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Test -Filter 'MaterialOrderTest|MaterialDeliveryConcurrencyTest'
~~~

O teste de concorrência sincronizou dois processos na mesma confirmação e verificou uma única baixa de uma unidade. Os demais casos cobrem escopo, estoque, versões antigas, revogação e cancelamento após entrega parcial. No navegador, um pedido de duas apostilas ficou disponível para retirada e passou de **Entrega parcial**, com uma unidade pendente, para **Entregue**, com saldo zero. Os formulários foram conferidos em 320, 390 e 1280 px.
