# T17 — Tópicos de turma, conversas privadas e moderação

O menu **Tópicos de turma** mostra as publicações nas turmas do contexto ativo. A listagem pode ser filtrada por turma e título. O formulário **Novo tópico** publica uma orientação para uma turma. A seleção inclui o núcleo e a oferta para distinguir turmas com o mesmo nome.

## Acesso na demonstração

| Contexto | O que pode fazer |
|---|---|
| Responsável com vínculo autorizado e turma vigente do filho | Abrir o tópico, escrever à equipe, ler sua conversa privada e denunciar conteúdo ao qual tem acesso |
| Professor | Publicar na turma atribuída, acompanhar e responder às conversas da turma e denunciar conteúdo |
| Auxiliar | Consultar tópicos e denunciar uma publicação na turma atribuída |
| Coordenação, direção local e direção regional | Publicar, acompanhar conversas e moderar no escopo da atribuição vigente |

O envio privado acontece entre a conta do responsável e a equipe autorizada da turma. A família inicia a conversa a partir do tópico. Cada conversa está vinculada à conta e ao filho em contexto, inclusive quando dois irmãos estão na mesma turma ou quando dois responsáveis representam o mesmo filho. A equipe pode responder em uma conversa já iniciada. Se o vínculo familiar, profissional ou de turma encerrar, as ações passam a respeitar o novo estado. A equipe vigente do grupo de origem pode consultar o histórico da conversa.

As telas mostram nomes e o contexto necessário para identificar o atendimento. Os telefones permanecem nos cadastros restritos. A validação dos campos de comunicação rejeita formatos reconhecíveis de telefone. As mensagens privadas e os detalhes das denúncias são armazenados cifrados. A auditoria guarda autor, ação, escopo, instante e referência ao registro.

## Denúncias e moderação

Em **Denunciar tópico** ou **Denunciar mensagem**, escolha um motivo e, se desejar, descreva o caso. Cada conta pode registrar uma denúncia por conteúdo. A fila **Moderação** permite escolher a turma e consultar denúncias pendentes ou analisadas.

No detalhe, a moderação pode manter ou ocultar o conteúdo denunciado. Ocultar uma mensagem retira seu texto da conversa e preserva o restante do histórico. A mensagem pode ser restaurada pela moderação. Ocultar um tópico tira a publicação e as conversas associadas das telas de comunicação. O tópico fica disponível em **Tópicos ocultos** para revisão e restauração. Encerrar ou reabrir respostas é uma ação própria, registrada com a autoria da moderação.

Os papéis aplicados são da demonstração. A designação dos moderadores e dos leitores de conversas, a retenção e o procedimento institucional de denúncia seguem em avaliação nas decisões D01 e D06. As decisões sobre contas de menores permanecem na D12. [Fontes e decisões do projeto](../governanca/fontes-e-decisoes.md).

## Avaliar com dados fictícios

Na raiz do repositório, prepare o PostgreSQL dedicado e inicie o servidor:

~~~powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Prepare -HttpPort 8003
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Serve -HttpPort 8003
~~~

1. Em **Contas de demonstração**, entre como **Renata Exemplo** e ative a direção regional da Aurora. Vá a **Tópicos de turma → Novo tópico** e publique uma orientação fictícia em **Caminhos · Núcleo Ponte · Oferta de demonstração**. [Demonstração local](http://127.0.0.1:8003/acessos/demonstracao).
2. Entre como **Bruno Exemplo**, no contexto de responsável por Lucas. Abra o tópico e use **Responder em privado**. A resposta fica disponível em **Minha conversa**.
3. Entre como **Ana Exemplo**, no contexto de responsável pelo mesmo Lucas. O tópico é visível, e o endereço da conversa de Bruno é recusado. A conta de Ana pode iniciar sua própria conversa.
4. Volte à direção regional. Abra a publicação, selecione **Ver respostas privadas** e escreva uma resposta na conversa de Bruno.
5. Como Bruno, denuncie a resposta fictícia. Volte à direção regional, abra **Moderação** e oculte a mensagem denunciada. Confira a indicação **Mensagem ocultada pela moderação** na conversa.

## Verificação de 09/12/2026

O fluxo foi percorrido no navegador com contas fictícias. O formulário de publicação foi conferido em 390 px e os de resposta e denúncia em 320 px. Os campos inspecionados mantiveram 16 px, os seletores e as ações principais mediram 48 px de altura e os cabeçalhos dos formulários preservaram o gradiente suave. As telas inspecionadas couberam na largura do visor. A análise da denúncia e o resultado da moderação foram conferidos no computador.

A suíte completa passou com 168 testes PHP e 2.744 asserções no PostgreSQL. Os nove casos da T17 incluem turma alheia, irmãos em contextos separados, outra conta responsável pelo mesmo filho, vínculo encerrado, duplo envio, proteção de telefones e revisão de denúncia com conteúdo cifrado. A compilação Blade, o Vite, o Pint e 10 testes JavaScript passaram. As rotas da T17 seguem restritas à demonstração. [Registro de execução](../../IMPLEMENTACAO.md#registro-de-execução).
