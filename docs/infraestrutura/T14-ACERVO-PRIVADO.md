# T14 — Acervo privado

O acervo reúne materiais por turma na demonstração local. A lista, o envio, o detalhe e a confirmação de retirada têm telas próprias. A navegação indica o acervo como seção ativa e preserva a regional e os filtros ao voltar.

## Acesso por turma

| Contexto vigente | Acesso nesta etapa |
|---|---|
| Direção regional, direção local ou coordenação | Consultar, enviar e retirar arquivos das turmas no seu escopo, conforme a atribuição |
| Professor | Consultar e enviar na própria turma. Retirar os arquivos que enviou |
| Auxiliar ou secretaria | Consultar na turma ou no núcleo atribuído, conforme o papel |
| Responsável | Consultar as turmas atuais do dependente selecionado, com o poder de acompanhamento vigente |

O servidor usa a mesma seleção de turmas autorizadas para filtrar a busca, localizar um arquivo e validar a turma de destino no envio. Atribuições e vínculos familiares são conferidos novamente ao abrir ou baixar. A autorização familiar acompanha a matrícula vigente e usa os vínculos fictícios da T07 nos cenários de demonstração.

Uma página autorizada emite um link de download válido por cinco minutos para a conta e o contexto ativos. Cada pedido verifica a assinatura, a versão da autenticação, o vínculo vigente e a disponibilidade do arquivo. Outra conta ou outro contexto recebe recusa ao reutilizar o link. O servidor envia os bytes como anexo, com cache desativado e sem publicar a localização física do arquivo.

A retirada registra ator e momento e bloqueia novos pedidos, inclusive por links emitidos antes da retirada. Os bytes ficam na área privada para a guarda temporária a definir em D06/D11.

## Upload, autoria e custódia

- A demonstração aceita PDF, PNG e JPEG de até 10 MB. A validação compara a extensão com o tipo detectado do conteúdo, confere os marcadores do PDF e verifica o cabeçalho e as dimensões das imagens, limitadas a 6.000 px por lado. Os materiais enviados devem ser fictícios.
- O registro vincula o recurso a uma turma, ao núcleo, à regional, ao autor e ao instante do envio. A chave física é gerada pelo servidor. O nome local do arquivo selecionado fica fora do cadastro e o hash SHA-256 identifica o conteúdo em tentativas repetidas.
- Um reenvio da mesma operação mantém um único recurso. Se a gravação do arquivo ou da auditoria falhar, o envio é revertido. A trilha da T13 recebe metadados do envio, consulta de detalhe, download e retirada.
- No Windows, o auxiliar local usa um disco privado sob `%LOCALAPPDATA%\IBUC\structure-development\private-files`, com pastas separadas para demonstração e testes. A permissão do diretório é restrita à conta local que mantém o ambiente. A rota de download fica na aplicação.

## Repetir a avaliação

```powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Prepare -HttpPort 8003
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Serve -HttpPort 8003
```

1. Abra [Contas de demonstração](http://127.0.0.1:8003/acessos/demonstracao), escolha **Ana Exemplo** e ative o contexto de professora de **Sementes · Núcleo Jardim**.
2. No **Acervo privado**, abra **Adicionar arquivo**, selecione a turma e envie um PDF ou uma ilustração fictícia. Confira autoria e download na tela de detalhes.
3. Troque para **Gabi Exemplo**, no contexto de auxiliar da mesma turma. Um link de download emitido antes da troca recebe 403. O detalhe continua disponível para gerar um link da própria conta.
4. Em outro terminal, execute `pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Test -Filter LibraryTest`. Os testes verificam a retirada de um arquivo e a revogação da atribuição de uma professora enquanto o link anterior ainda está no prazo.

## Evidências em 08/12/2026

Um PDF fictício foi enviado e baixado na demonstração local pelo navegador. O detalhe apresentou a autoria de Ana. Após a troca para Gabi, o link emitido no contexto anterior retornou 403. A lista exibiu o material para Gabi conforme sua atribuição, com o envio reservado aos papéis autorizados.

Lista, formulário e detalhe foram conferidos no computador e em larguras de 320 e 390 px. A lista e o formulário mantiveram a largura do visor. Os campos ficaram em 16 px, com altura de 48 a 50 px, e o botão principal do formulário ficou em 14 px e 48 px. O cabeçalho usou o gradiente suave e o menu móvel marcou a seção ativa.

Passaram 137 testes PHP com 2.023 asserções no PostgreSQL e 10 testes JavaScript. Os 12 casos do acervo incluem validação dos três formatos, recusa por troca de conta, expiração, mudança de contexto, revogação, retirada, envio repetido e falha no armazenamento ou na auditoria. Vite, compilação Blade e Pint passaram. Foi conferida a proteção da pasta e do objeto salvo no Windows.

A entrega usa armazenamento local para dados fictícios. A ativação com dados reais, a guarda externa dos arquivos e a autorização de imagem seguem vinculadas à validação institucional e às decisões D06, D09 e D11. Galerias, anexos de avisos e materiais de cursos estão previstos nas etapas correspondentes. [Roteiro](../../IMPLEMENTACAO.md) · [Recuperação e operação](RECUPERACAO-E-OPERACAO.md).
