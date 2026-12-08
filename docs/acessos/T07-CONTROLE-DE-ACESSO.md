# T07 — Atribuições, contexto e autorização

**Data:** 07/12/2026. **Estado:** implementação local para validação, com contas e pessoas fictícias. A matriz T01/D01 continua sendo uma proposta; não houve aceite institucional, liberação de contas reais ou implantação no Hetzner.

## 1. Experimentar

Instale as dependências e compile a interface conforme o [README](../../README.md). Com os binários PostgreSQL e PowerShell 7 da [T06](../organizacao/T06-ESTRUTURA.md), execute da raiz:

```powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Prepare
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Serve
```

Abra [Avaliar os acessos](http://127.0.0.1:8001/acessos/demonstracao). Escolha uma conta e depois seu contexto. Os endereços de organização agora exigem essa seleção autorizada. O auxiliar usa sessão em arquivo e mantém as credenciais e bases fora do projeto/OneDrive.

| Conta fictícia | Cenário disponível |
|---|---|
| Ana | Professora de Aurora/Jardim/Sementes; em contexto separado, responsável por Lucas, de outro núcleo |
| Bruno | Responsável por Lucas ou Lia; cada dependente abre seu próprio contexto |
| Dora | Direção local do Jardim; consulta e revogação da equipe administrável desse núcleo |
| Eva | Secretaria do Jardim, com consulta básica limitada ao núcleo |
| Gabi | Auxiliar de Jardim/Sementes; capacidade de rascunho, sem fechamento de chamada |
| Caio | Substituição encerrada em 25/11/2026, às 00h de São Paulo; nenhum contexto vigente em 07/12/2026 |
| Renata | Direção da Regional Aurora |
| Fábio / Helena | Administração global de estrutura e nomeações delegáveis; sem consulta nominal de alunos |

A escolha de conta é um adaptador de demonstração, disponível somente em `local`/`testing`, por loopback, com opção explícita e PostgreSQL dedicado. Não é o login definitivo. As senhas são aleatórias, não divulgadas e não utilizadas nessa tela. Não há autocadastro, convite ou recuperação implementados nesta entrega.

`Prepare` é repetível e não reativa contas desativadas, atribuições revogadas ou poderes familiares retirados. A T06 mantém seu seeder sem usuários; o novo `AccessDemoSeeder` acrescenta as contas fictícias e vínculos de avaliação. Não use esses seeders em produção.

## 2. Contrato de autorização

Foi adotado RBAC com escopo e vínculo vigente. O papel permite uma ação; a atribuição limita os recursos; o contexto selecionado identifica em qual vínculo a conta está atuando. Cada operação consulta novamente a conta e o vínculo no banco.

| Papel | Escopo máximo implementado | Limite principal |
|---|---|---|
| Administração global | Global, para estrutura | Não concede `students.view` nem ignora Policies |
| Direção regional | Sua regional | Não abre outra regional ou nomeia administração global |
| Direção local | Seu núcleo | Não cria turma usando oferta de outro núcleo |
| Coordenação / professor / auxiliar | Turma explicitamente atribuída | Uma segunda turma exige outro vínculo/contexto |
| Secretaria | Seu núcleo | Dados sensíveis e poderes especiais não são herdados do papel |
| Responsável | Dependente do vínculo selecionado | Não lista colegas nem soma privilégios profissionais |

O catálogo é fechado e nega papéis/ações desconhecidos. As capacidades de atividades e chamada antecipam a distinção proposta entre professor e auxiliar; não habilitam os módulos futuros. Saúde, documentos, retirada, imagem, inscrição e ciência não recebem poderes genéricos nesta etapa.

`AccessContext` contém somente ID da conta, tipo e ID do vínculo. A sessão não guarda lista de permissões. Alterar IDs no cliente, usar um vínculo de outra conta ou manter um componente aberto não comprova autoridade. Trocar contexto regenera a sessão e substitui a referência anterior, sem unir permissões e sem escolher automaticamente outro vínculo quando o atual vence.

`AccessControl` resolve a conta ativa e a atribuição aprovada ou representação verificada, não revogada e vigente. O início é inclusivo e o término exclusivo. A conexão PostgreSQL usa UTC; os modelos preservam o deslocamento na gravação de datas. A interface apresenta horários em `America/Sao_Paulo` no demonstrador.

`StructurePolicy` e `PersonPolicy` protegem os recursos. As consultas de listagem, totais, pesquisa, seletores e URL direta usam os mesmos filtros de escopo. `CreateStructureRecord` recebe ator e contexto e autoriza novamente dentro da transação, inclusive os IDs relacionados. Um teste que chama a ação diretamente não consegue reutilizar uma atribuição revogada. Não há atalho `Gate::before` para administradores globais.

## 3. Banco e delegação

`access_assignments` registra beneficiário, papel, escopo, vigência, substituição, solicitante, aprovador, referência da decisão e revogador/horário. As chaves compostas impedem combinar turma, núcleo e regional incompatíveis. Restrições impedem professor com escopo de núcleo, período inválido, substituição sem fim e atribuição ativa aprovada pelo próprio beneficiário.

`AssignmentManager` oferece as operações de solicitar, aprovar e revogar, todas com contexto atual e transação:

1. Global nomeia administração global/direção regional; direção regional nomeia direção local/equipe da sua regional; direção local nomeia equipe do seu núcleo. Não há autonomeação. Gestores regionais/locais usam contas já vinculadas e vigentes em seu alcance; a entrada de novos colaboradores ficará na T12.
2. Solicitação nasce pendente. A chave UUID evita duplicação e não pode ser reutilizada com conteúdo diferente. A referência de decisão é obrigatória para aprovar. Para global/regional, o solicitante também não pode aprovar o próprio pedido.
3. Substituição exige término. Expiração e revogação encerram o acesso na próxima operação, preservando histórico.
4. Mudanças de atribuição são serializadas com bloqueio transacional PostgreSQL. A revogação manual do último administrador global exige outro titular ativo e vigente. Isso não substitui a futura rotina institucional de recuperação ou o acompanhamento de expirações.

A tela **Atribuições** permite consultar e revogar somente os vínculos administráveis, com confirmação explícita e rótulos de vigente, programada, vencida ou revogada. Formulários de convite/nomeação/aprovação com pessoas reais ficam para T08/T12, depois das decisões aplicáveis. Os métodos de domínio já permitem testar as regras sem abrir essa entrada antecipadamente.

`people` contém apenas referência fictícia e nome. `classroom_person_links` possui restrição de vínculo demonstrativo; não representa matrícula T10. `guardian_links` separa representação da conta e permite somente o poder básico de acompanhar. A verificação documental e os demais poderes por finalidade serão tratados na T09; ficha completa, na T11.

## 4. Livewire e navegador

Livewire 4 foi integrado à lista de alunos. A pesquisa e `openPerson` revalidam contexto, turma e pessoa no servidor. `classroomId` e `contextKey` são propriedades bloqueadas; essa proteção complementa a autorização e não a substitui. O componente também verifica o ambiente local no seu ciclo de inicialização.

Os middlewares de demonstração e contexto são persistidos nas atualizações Livewire. Os testes HTTP extraem o snapshot assinado de uma página real e enviam as atualizações pelo endpoint do pacote, com os middlewares habilitados. A troca de conta/contexto, revogação e expiração recusam esse snapshot antigo.

Páginas protegidas e respostas Livewire têm cache privado e `no-store`. A navegação limpa o conteúdo ao sair da página e recarrega retornos do histórico que usem o cache de navegação do navegador. Isso foi conferido no navegador local; os ensaios Android e de outros navegadores continuam pendentes.

As páginas de contas, contextos, turma, dependente e atribuições têm rotas próprias e reutilizam `x-ui.*`, ícones, tokens e cabeçalhos suaves. O menu identifica a seção ativa; a navegação profissional mantém a regional autorizada.

![Lista da turma no computador](turma-desktop.jpg)

![Escolha de contexto no celular](contextos-mobile.jpg)

## 5. Verificação e limites

Execute a suíte com o PostgreSQL dedicado:

```powershell
# Na raiz
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Test

# Em sistema/
npm test
php vendor/bin/pint --test
php artisan view:cache
npm run build
composer audit
composer check-platform-reqs
```

A suíte verifica consultas e totais por turma/regional, links diretos, dependentes e irmãos, contexto forjado, acesso global sem fichas nominais, IDs relacionados na gravação, revogação com sessão aberta, substituição no instante de término, conta desativada, ações e snapshot Livewire, delegação, aprovação, último administrador e restrições PostgreSQL. Também repete o seeder sem restaurar poderes retirados. Os testes existentes da T06 continuam na mesma suíte isolada.

**Resultado:** 70 testes PHP, com 695 asserções, passaram no PostgreSQL 17.12 isolado; são 28 casos novos de acesso e os 42 casos anteriores. Os 10 testes JavaScript, Vite, Blade, Pint e requisitos de plataforma também passaram. A auditoria Composer não apontou vulnerabilidades conhecidas.

Na inspeção local foram conferidos pesquisa Livewire sem resultado fora da turma, contextos de Ana, menu familiar sem acesso profissional, saída/retorno do navegador, substituição vencida e atribuições de Dora. Em 320 e 390 px, as telas inspecionadas não apresentaram rolagem horizontal; os campos da lista mantiveram 16 px e 48 px de altura. Os textos observados usaram 12/14/16 px, além de títulos maiores.

Laravel foi atualizado de 13.42.0 para 13.45.0 e as dependências Symfony afetadas foram atualizadas nas versões compatíveis, após avisos da auditoria. Livewire está em 4.4.12. A auditoria posterior não apontou vulnerabilidades conhecidas. O ambiente continua em PHP 8.3.30; PHP 8.4 permanece alvo da implantação.

Permanecem pendentes: aceite de D01/F0, login e convites T08, representação T09, matrícula T10, perfis completos T11, entrada de colaboradores T12, auditoria/recuperação T13 e acervo T14. Filas, arquivos, exportações e módulos posteriores ainda precisam aplicar esse contrato nas suas próprias entregas. Leitor de tela, texto ampliado, conexão limitada, concorrência em processos separados, Android físico e avaliação com participantes não foram homologados nesta etapa.

Referências de implementação: [Policies do Laravel](https://laravel.com/php/docs/13.x/authorization) e [segurança do Livewire](https://livewire.laravel.com/docs/4.x/security). A [matriz T01](../governanca/matriz-de-acesso.md) continua sendo a proposta institucional de referência.

**Próxima entrega: T08**, com convite de uso único, verificação de contato, recuperação e MFA para privilégios. Manter o demonstrador restrito e usar dados fictícios enquanto as decisões aplicáveis estiverem pendentes.
