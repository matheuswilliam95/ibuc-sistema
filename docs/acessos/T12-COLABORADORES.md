# T12 — Convites e atribuições de colaboradores

**Em validação local com dados fictícios.** A direção convida pelo nome e pelo e-mail, define função e lotação e registra a vigência. A equipe abre o contexto profissional com a conta individual e a atribuição vigente.

## Avaliar o fluxo

Na raiz do projeto, prepare a base e inicie o servidor.

```powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Prepare
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Serve
```

Abra [Entrar no IBUC](http://127.0.0.1:8001/conta/entrar). Para usar a porta 8002, passe `-HttpPort 8002` ao comando `Serve`. A preparação adiciona `direcao.t12@example.invalid` com uma atribuição fictícia no Núcleo Jardim. Para o primeiro acesso, use **Esqueci a senha**, abra a mensagem na caixa local, defina uma senha de teste e entre. [Entrada restrita da T08](T08-ENTRADA-RESTRITA.md).

1. No contexto **Direção local · Regional Aurora · Núcleo Jardim**, abra **Convites de colaboradores → Convidar colaborador**. Informe um nome fictício, um e-mail novo terminado em `@example.invalid`, a função **Professor**, o **Núcleo Jardim** e **Sementes · Oferta de demonstração**. Informe o início. Para simular substituição, escolha **Ana Exemplo** como titular e informe o fim.
2. Saia da conta da direção. Na **Caixa de demonstração**, abra o convite no e-mail escolhido e informe o código `JARDIM`. Para uma conta nova, defina a senha de teste e confirme o e-mail pela nova mensagem. Se o destinatário já tem conta com e-mail confirmado, entre com ela e reabra a mensagem antes de aceitar.
3. Volte à direção. O convite aceito passa a **Aguardando aprovação** após a confirmação de e-mail. Abra **Conferir atribuição** e aprove com uma referência fictícia como `DEMO-T12-NOMEACAO`.
4. Entre como colaborador e selecione o contexto da função. A atribuição começa no horário programado após a aprovação. Contas com vínculo familiar e profissional escolhem cada contexto separadamente.
5. Para encerrar a atribuição, volte à direção e abra **Atribuições → Revogar acesso**. A próxima operação protegida com o contexto anterior será recusada, inclusive se a sessão estiver aberta. A data de término produz o mesmo efeito a partir do instante indicado.

![Vigência e substituição no convite de colaborador em celular](convite-colaborador-t12-mobile.jpg)

## Regras verificadas

| Operação | Regra |
| --- | --- |
| Autoridade | Direção local designa papéis delegáveis dentro do núcleo. Direção regional designa papéis delegáveis dentro da regional. Emissão e aprovação exigem conta verificada e atribuição vigente. |
| Convite nominal | Validade de 48 horas, código do núcleo e uso único no canal local da T08. Reemitir o mesmo convite substitui o link da mesma proposta de função, turma e substituição ou do mesmo integrante no quadro do núcleo. Convites de outras funções coexistem. Cancelamento e perda da atribuição emissora impedem o aceite. |
| Aceite | Para conta nova, o nome vem do convite. Para conta existente, o destinatário autenticado aceita com seu endereço verificado. O cadastro familiar e as credenciais são preservados. |
| Aprovação | O aceite gera uma atribuição pendente. A direção autorizada confere destinatário, lotação e período e registra a referência da decisão. |
| Substituição | O titular deve estar vigente na mesma função e lotação. O término é obrigatório e fica dentro da vigência do titular quando houver término definido. A substituição tem atribuição própria, com coexistência no cenário local. |
| Encerramento | O fim é exclusivo. A revogação preserva o histórico e encerra o uso do contexto na próxima operação. A vigência é reavaliada também em atualizações Livewire. |

Para repetir os testes, execute `pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Test -Filter StaffInvitationTest`. Os casos cobrem convite e e-mail, conta nova e existente, escopo, idempotência, cancelamento e perda de acesso em sessão aberta. O formulário foi conferido em 320 e 390 px, com campos de 16 px e ação principal de 48 px.

A caixa entrega somente mensagens fictícias. A autoridade de nomeação, a escolha sobre coexistência em substituições reais e o canal de e-mail do piloto seguem para decisão institucional. A próxima entrega é a **T13**, com auditoria e ensaio de restauração. [Matriz de acesso e proposta D01](../governanca/matriz-de-acesso.md).

O quadro de responsáveis usa este fluxo para enviar convites individuais nos cadastros em casal e para várias funções da mesma pessoa. A aprovação da composição é feita pelo quadro após a conferência de todos os integrantes. [Responsáveis do núcleo](../organizacao/RESPONSAVEIS-DO-NUCLEO.md#avaliar-o-quadro).

## Entrega assistida no quadro do núcleo

Para nomeações autorizadas em homologação, **Nova designação** permite informar o e-mail individual. Em **Ver designação**, o protocolo do convite aparece junto ao integrante. A custódia emite o código no terminal privado e envia ao e-mail conferido, junto do código do núcleo.

~~~text
php artisan ibuc:entregar-codigo staff PROTOCOLO_DO_CONVITE
~~~

O destinatário é encaminhado para **Aceitar convite de colaborador**. Uma conta nova recebe também um código de confirmação de e-mail. Para emitir a confirmação, a custódia informa o mesmo endereço no comando abaixo. O destinatário abre **Confirmar e-mail** e usa o código recebido.

~~~text
php artisan ibuc:entregar-codigo verify
~~~

Com a conta verificada, a direção confere e aprova a designação. Para Diretoria, **Aprovar também as permissões operacionais da função** libera **Direção local** no núcleo no início da vigência. Cada integrante de uma designação em casal recebe seus próprios códigos. [Fluxo da segunda conta e da Direção regional](T07-CONTROLE-DE-ACESSO.md#habilitar-a-segunda-conta-e-nomear-a-direção-regional).
