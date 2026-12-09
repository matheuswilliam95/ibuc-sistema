# T11 — Perfis de alunos e colaboradores

**Em validação com dados fictícios.** O menu tem entradas próprias para **Alunos** e **Colaboradores**. Cada área tem lista com busca, ficha e formulário de edição conforme o contexto.

## Avaliar no ambiente local

```powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Prepare
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Serve
```

Abra [Contas de demonstração](http://127.0.0.1:8001/acessos/demonstracao). Para usar a porta 8002, passe `-HttpPort 8002` ao comando `Serve` e abra a mesma rota nessa porta. O comando `Prepare` aplica a migração e inclui os perfis de exemplo mesmo em bases já preparadas para a T10.

1. Selecione **Eva** no contexto de secretaria do Núcleo Jardim. Abra **Alunos → Lia Exemplo**. Confira a turma, a idade calculada e os contatos fictícios de Bruno e Célia. **Editar dados cadastrais** abre o formulário próprio para nascimento, cidade, UF e telefones dos responsáveis vigentes.
2. No mesmo contexto, abra **Colaboradores → Ana Exemplo**. Confira função, regional, núcleo, turma e vigência da atribuição. **Editar contato** abre o formulário de nome de preferência e telefone operacional.
3. Entre como **Ana** no contexto de professora. A ficha de Lia mostra nome e turma. Em **Colaboradores**, Ana pode atualizar o contato da própria atribuição.
4. Entre como **Bruno** e escolha o contexto de Lia. Use **Ver perfil do aluno** para consultar o cadastro do dependente e o contato associado ao vínculo de Bruno. Ao escolher o contexto de Lucas, a ficha passa a usar esse vínculo.

| Edição do aluno | Edição do colaborador |
| --- | --- |
| ![Edição do perfil do aluno no celular](perfil-aluno-t11-mobile.jpg) | ![Edição do perfil do colaborador no celular](perfil-colaborador-t11-mobile.jpg) |

## Dados e permissões

| Finalidade | Acesso |
| --- | --- |
| Consultar o aluno na turma | Nome e turmas vigentes dentro da atribuição. A lista usa os períodos da T10 quando disponíveis e os vínculos demonstrativos da T07 antes da matrícula. |
| Conferir o cadastro do aluno | A secretaria do núcleo pode consultar e corrigir nascimento, cidade e UF. A idade é calculada no fuso da regional. O responsável com poder vigente de acompanhar consulta o cadastro no contexto do dependente. |
| Contatar um responsável | A secretaria consulta e preenche telefone para cada vínculo de representação vigente no núcleo. O responsável consulta o próprio contato. Um único vínculo é suficiente para exibir e editar seu telefone. |
| Consultar a equipe | A lista e a ficha usam atribuições vigentes. Cada ficha está ligada à atribuição selecionada, com o escopo de regional, núcleo ou turma correspondente. Professores e auxiliares consultam a própria atribuição. |
| Atualizar contato de colaborador | O titular no contexto da atribuição e a secretaria do núcleo podem alterar nome de preferência e telefone operacional. Função e lotação vêm das atribuições da T07. |

O banco cifra nascimento, localidade e contatos. As consultas usam somente os dados necessários para a finalidade da tela. Os perfis preservam quem fez a última atualização e o horário. Prazos de retenção, endereço detalhado e eventuais campos de saúde, restrição alimentar, religião e documentos dependem da D06. A versão atual mantém a coleta desses campos desativada e a chamada contém apenas os dados operacionais. [Dicionário de dados da T03](../governanca/dados-e-privacidade.md).

Para repetir a verificação funcional, use `pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Test -Filter ProfileTest`. Os casos cobrem isolamento por contexto, contatos de responsáveis, correção cadastral, cifragem, vigência e a lista de alunos da turma. Os formulários foram conferidos no navegador em 320 e 390 px, com campos de 16 px e ações de pelo menos 48 px.

A atribuição aprovada por convite integra o perfil operacional do colaborador durante sua vigência. [Convites da T12](../acessos/T12-COLABORADORES.md).
