# T15 — Mural, notificações e publicação de avisos

O mural lista os avisos que chegaram ao contexto ativo. A busca por título e o filtro de importância respeitam os mesmos vínculos usados no detalhe e no sininho. Os níveis **Informativo**, **Importante** e **Crítico** aparecem com nome e cor. Mural, formulário, prévia, lista de publicações e detalhes têm endereços próprios.

## Público e permissões

| Contexto emissor na demonstração | Escopos que pode selecionar |
|---|---|
| Direção regional | Regional da atribuição, seus núcleos e suas turmas |
| Direção local | Núcleo da atribuição e suas turmas |
| Coordenação ou professor | Turma atribuída |

O emissor escolhe famílias, colaboradores ou ambos. Para a família, a matrícula vigente e o poder de acompanhar determinam as turmas do dependente em contexto. A equipe recebe no escopo da atribuição vigente. A direção global depende de designação editorial em D01. As permissões acima são da avaliação com perfis fictícios.

A prévia mostra o texto, a importância, os escopos e o total de destinatários. O servidor calcula o público por conta, agregando os vínculos elegíveis. Uma conta abrangida pela turma e pela regional recebe uma entrega por versão. A prévia e o resumo de publicação usam totais e escopos.

O servidor reavalia a seleção antes de publicar. Se mudar a composição do público, exige nova conferência mesmo quando o total continua igual. A versão publicada preserva autor, data, texto, importância, escopos e contextos elegíveis. Nas consultas, exige que o contexto faça parte desse registro e que o vínculo permaneça vigente.

## Entrega interna e abertura

Aviso, versão, público, registros de entrega, tarefa de processamento e auditoria são gravados na mesma transação. O processamento revalida os vínculos do público registrado. Uma revogação pode suspender a entrega, e quem passa a ser elegível depois da publicação fica fora daquela versão. O resumo do autor mostra entregas, bloqueios e falhas de processamento.

A demonstração tenta entregar assim que a publicação termina. Se a tentativa falhar, a tarefa registrada permite repetir o processamento, respeitando a versão e a chave única da entrega. Para processar pendências da base fictícia em outro terminal:

```powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action DeliverAnnouncements
```

O sininho usa a caixa interna do aplicativo e atualiza a contagem na página ativa a cada 30 segundos. Abrir o detalhe registra a primeira abertura daquela entrega. A T16 acrescenta a ação de confirmar ciência, o acompanhamento e os lembretes. Push no Android entra na T28. [Confirmação de ciência](T16-CIENCIA.md).

## Avaliação local em 09/12/2026

1. Inicie o ambiente dedicado com `-Action Prepare` e `-Action Serve -HttpPort 8003`. Em [Contas de demonstração](http://127.0.0.1:8003/acessos/demonstracao), entre como **Renata Exemplo** e escolha **Direção regional · Regional Aurora**.
2. No **Mural de avisos**, abra **Novo aviso**. Escreva uma mensagem fictícia, selecione a Aurora e a turma **Sementes · Núcleo Jardim · Oferta de demonstração**, então abra a prévia e publique.
3. Entre como **Bruno Exemplo**, selecione o contexto de responsável por Lia e abra o sininho. O aviso publicado aparece uma única vez. O contador é atualizado ao abrir o detalhe.

No navegador, a regional sozinha e a regional com a turma somaram os mesmos **oito destinatários**. O resumo mostrou oito entregas. O responsável recebeu um único aviso crítico e passou de um para zero avisos novos ao abrir a versão 1.

O formulário e a prévia foram verificados em 320 e 390 px. A inspeção também usou o computador em 1280 px. Os campos de texto ficaram em 16 px e os botões principais em 14 px, com 48 px de altura. Os cabeçalhos mantiveram o gradiente suave e as telas inspecionadas couberam na largura do visor. A navegação móvel marcou o mural como seção ativa.

A suíte passou com 151 testes PHP e 2.283 asserções no PostgreSQL, 10 testes JavaScript, build do Vite, compilação Blade e Pint. Os casos novos cobriram isolamento por conta e contexto, uso da matrícula aprovada, troca de público com o mesmo total, revogação, falha e retentativa. A liberação institucional com dados reais segue pendente. [Roteiro de implementação](../../IMPLEMENTACAO.md).
