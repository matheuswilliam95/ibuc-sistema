# T13 — Auditoria e restauração

A trilha é gravada no PostgreSQL pelos fluxos da aplicação. A recuperação foi preparada para homologação local com dados fictícios, em um cluster temporário separado das bases usadas pela demonstração e pelos testes da aplicação.

## Trilha de operações sensíveis

Cada evento guarda a ação, o resultado e o instante em UTC. Quando identificados, guarda o ID do ator, o contexto de acesso, os IDs do escopo e a referência numérica do recurso autorizado. Um resultado pode indicar execução, acesso recusado, dados inválidos ou conflito.

| Fluxo | Operações registradas |
|---|---|
| Contas e acesso | Entrada, confirmação do e-mail, redefinição de senha, MFA, escolha de contexto e bloqueio de um contexto anterior. Solicitação, aprovação e revogação de atribuições |
| Convites | Emissão e aceite de convite familiar ou nominal de colaborador, além do cancelamento do convite de colaborador |
| Representação | Solicitação, consulta de ficha, decisão, contestação, resolução, registro de contato de apoio e encerramento do vínculo |
| Matrículas | Solicitação, decisão, transferência e início efetivo da oferta |
| Perfis e turmas | Consulta de ficha e atualização de perfil, abertura da lista de alunos da turma e abertura do contexto de um dependente |

Alterações de negócio e seus eventos de sucesso são gravados na mesma transação. Uma repetição que deixa a revogação como estava preserva o evento original. Nas recusas das rotas cobertas, a trilha usa a identidade e o contexto que o servidor pôde validar. A referência do alvo recusado fica vazia. Senhas, códigos, conteúdo de fichas, contatos e referências textuais de decisões ficam fora da trilha.

O banco rejeita alterações e remoções rotineiras de eventos por SQL. O acesso privilegiado à estrutura do PostgreSQL deve ser administrado pela custódia. A trilha fica no banco nesta etapa. A designação expressa de leitores, a finalidade da consulta e o prazo de retenção dependem das decisões D06 e D11. [Matriz de acesso](../governanca/matriz-de-acesso.md) · [Dados e privacidade](../governanca/dados-e-privacidade.md).

## Repetir o ensaio

Com as dependências de `sistema/` instaladas, execute no Windows com PowerShell 7.4 ou posterior, da raiz do projeto.

```powershell
pwsh -NoProfile -File ./sistema/scripts/recovery-rehearsal.ps1
```

O script usa os binários PostgreSQL da instalação local, aceita `-PostgresBin` e usa a porta 55433 por padrão. A origem e o destino ficam em bases isoladas por credenciais próprias, em um cluster descartável. Os arquivos temporários ficam em um diretório privado fora do repositório. A saída contém as contagens, as verificações e os tempos medidos.

1. A origem é migrada e populada com os cenários fictícios. O inventário registra a versão, as extensões, a contagem por tabela e o último evento de auditoria.
2. O `pg_dump` gera a cópia. O manifesto com SHA-256, a cópia e o registro posterior de revogações são cifrados com AES-256-GCM. Depois da cópia, a aplicação revoga uma atribuição de professora e um vínculo de representação familiar na origem.
3. A validação recusa uma cópia alterada. O arquivo íntegro é restaurado em uma base vazia em transação única. As contagens são comparadas antes de qualquer reconciliação.
4. O roteiro exige os dois eventos posteriores à cópia para concluir. Reaplica as revogações pelos serviços da aplicação, preserva ator e data e confere que a repetição não gera um segundo evento. Em seguida verifica os bloqueios, invalida sessões e links anteriores e confere a leitura de um perfil cifrado com a chave correspondente.
5. O script encerra o cluster temporário e elimina os artefatos do ensaio. Os canais externos ficam desativados e a base restaurada não é servida por HTTP.

## Resultado em 08/12/2026

O ponto restaurado foi gerado às 23h08min12s em America/Sao_Paulo. A origem e o destino usaram PostgreSQL 17.12 e Laravel 13.45.0. As **33 tabelas** apresentaram contagens idênticas antes da reconciliação.

| Dados conferidos | Origem | Destino restaurado |
|---|---:|---:|
| Regionais | 2 | 2 |
| Núcleos | 3 | 3 |
| Turmas | 12 | 12 |
| Contas | 12 | 12 |
| Atribuições | 10 | 10 |
| Vínculos de responsáveis | 5 | 5 |
| Eventos de auditoria | 5 | 5 |
| Sessões | 1 | 1 |
| Links de conta, incluindo um de recuperação vigente | 3 | 3 |

O contexto da professora fictícia permitia ver somente a turma autorizada, inclusive na presença de uma turma homônima em outra regional. O contexto familiar recuperou o acesso ao dependente. Com o registro posterior aplicado, ambos os acessos revogados receberam 403 e uma atribuição vigente fora das revogações manteve o acesso. A sessão anterior e o código de recuperação vigente no ponto da cópia foram invalidados. Uma chave incorreta falhou na leitura do perfil cifrado.

O ensaio também rejeitou um arquivo com conteúdo alterado e uma tentativa de concluir a recuperação sem os eventos posteriores. A verificação preservou as datas e os atores dos dois eventos ao reaplicá-los, incluindo uma segunda tentativa de cada operação.

| Etapa medida | Tempo |
|---|---:|
| Cópia, manifesto e cifragem | 0,944 s |
| Validação do arquivo e restauração | 1,540 s |
| Reconciliação e conferências | 2,720 s |
| Ensaio completo, incluindo preparação e limpeza | 38,462 s |

Os tempos são de um ensaio local com dados fictícios. A cópia externa, a custódia das chaves, a restauração conjunta do banco e dos objetos da T14 e a autorização de imagem seguem nas entregas e decisões correspondentes. O Hetzner, as metas de recuperação e o aceite da direção seguem em validação. [Recuperação e operação](RECUPERACAO-E-OPERACAO.md) · [Acervo privado](T14-ACERVO-PRIVADO.md).
