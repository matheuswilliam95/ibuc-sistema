# T16 — Confirmação de ciência

Ao publicar um aviso, ative **Solicitar confirmação de ciência** para criar uma obrigação por filho ou colaborador e por versão. A prévia mostra o total de destinatários e quantas confirmações são esperadas. A mesma conta pode receber um único aviso e ter mais de uma confirmação a fazer em contextos diferentes.

## Entrega, abertura e confirmação

- **Entrega.** A fila interna da T15 registra a disponibilização da versão à conta. A publicação grava as obrigações e os vínculos elegíveis na mesma transação.
- **Abertura.** O detalhe registra a primeira abertura da entrega. A contagem de novos avisos do sininho acompanha esse registro.
- **Ciência.** O botão **Estou ciente** registra a conta, o contexto usado, a obrigação, a versão e o horário. Na família, a confirmação exige poderes vigentes de acompanhar e confirmar ciência para aquele filho. A equipe confirma sua própria obrigação no contexto profissional.

A primeira confirmação habilitada atende à obrigação. Se outro representante habilitado também confirmar pelo mesmo filho, sua autoria fica registrada na mesma obrigação. Repetir o envio da mesma confirmação preserva o registro e o horário originais. Ações posteriores revalidam o vínculo e o contexto.

## Revisão e acompanhamento

Em **Meus avisos publicados**, o emissor abre **Revisar aviso**, edita a versão vigente e confere novamente o público. Uma alteração no texto, título, nível ou público exige nova publicação. A revisão também pode acrescentar a exigência de ciência, que passa a valer para as versões seguintes. A versão anterior fica no histórico com as entregas, os recibos e os retornos correspondentes. A nova versão tem seus próprios registros. Mural e sininho exibem a versão vigente.

O **Acompanhamento de ciências** tem filtros de regional, núcleo, turma e situação. Na demonstração, direção regional, direção local, coordenação e professores consultam seus escopos autorizados com os vínculos vigentes. O detalhe apresenta a situação, as confirmações atribuídas a autores no escopo e o último lembrete disponível. Em uma publicação antiga, **Acompanhar ciências** abre o histórico daquela versão para consulta.

**Enviar lembrete** destaca o aviso em **Notificações** para os destinatários aptos a confirmar naquele escopo. O lembrete continua visível após a abertura enquanto houver ciência pendente para aquele filho ou colaborador. Ele é interno ao aplicativo. A equipe pode conferir no detalhe quando nenhum destinatário daquele escopo está apto a confirmar.

**Retorno por telefone** tem uma tela própria. A equipe seleciona a pessoa entre os destinatários elegíveis e registra sem contato, mensagem deixada, orientação transmitida ou ciência assistida declarada. O histórico guarda a pessoa, o operador, o resultado, a versão e a data. A pendência continua aberta até a confirmação no aplicativo. O aceite da regra de confirmação e da modalidade assistida segue em D04. [Proposta de ciência e atendimento assistido](../governanca/responsabilidade-e-autorizacoes.md#4-ciência-e-atendimento-assistido--proposta-para-d04).

## Avaliar com dados fictícios

Na raiz do projeto, use o ambiente PostgreSQL dedicado:

```powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Prepare -HttpPort 8003
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Serve -HttpPort 8003
```

1. Escolha **Renata Exemplo** e **Direção regional · Regional Aurora** em [Contas de demonstração](http://127.0.0.1:8003/acessos/demonstracao). Em **Mural de avisos → Novo aviso**, ative a ciência, selecione **Famílias** e **Regional Aurora**, confira a prévia e publique uma mensagem fictícia.
2. Em **Acompanhar ciências**, abra a pendência de Lia. Envie um lembrete e registre um retorno fictício por telefone. Confira o registro no histórico de retornos.
3. Entre como **Bruno Exemplo**, escolha **Responsável por Lia Exemplo** e abra o aviso pelo sininho. Confira a pendência e o lembrete, depois toque em **Estou ciente**. Troque para **Responsável por Lucas Exemplo** e confira que a ciência dele segue pendente.
4. Volte à conta de Renata, revise a mensagem e publique a versão 2. Confira duas novas pendências e, no histórico da versão 1, a confirmação anterior e o registro telefônico.

## Verificação de 09/12/2026

A jornada no navegador usou o formulário de aviso em 390 px e os filtros, a ciência e o telefone em 320 px. Os campos inspecionados ficaram em 16 px e 48 px de altura. As ações principais tiveram 48 px de altura e os formulários conservaram o cabeçalho com gradiente suave. No computador, a versão 2 abriu duas novas pendências e a versão 1 preservou a confirmação já registrada.

Passaram 159 testes PHP com 2.498 asserções no PostgreSQL e 10 testes JavaScript. Os oito casos novos cobrem irmãos, representantes distintos, poderes vigentes, ciência de colaborador, revisão com histórico, escopo do lembrete, retorno por telefone e avisos sem ciência. Vite, Blade e Pint passaram.

A avaliação é local. As rotas de avisos, ciência e acompanhamento ficam disponíveis somente na demonstração. Os poderes usados no roteiro pertencem aos vínculos fictícios preparados pelo auxiliar local. [Registro da execução](../../IMPLEMENTACAO.md#registro-de-execução).

Na T23, cada assunto da ata usa as entregas, versões e recibos desta etapa. Quem publicou a ocorrência acompanha as confirmações na própria ata. [Presença da equipe e atas](../agenda/T23-PRESENCA-E-ATAS.md).
