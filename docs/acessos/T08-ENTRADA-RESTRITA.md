# T08 — Entrada restrita

**Estado:** em validação local em 07/12/2026. A demonstração usa o PostgreSQL dedicado e endereços fictícios em `example.invalid`. Aprovadores, canais para participantes e regras de representação continuam nas decisões D01, D03, D06 e D11.

## Avaliar os fluxos

Instale as dependências conforme o [README](../../README.md) e prepare a aplicação a partir da raiz do repositório.

```powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Prepare
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Serve
```

Abra [Entrar no IBUC](http://127.0.0.1:8001/conta/entrar). Se a porta 8001 estiver ocupada, use `-HttpPort 8002` no comando `Serve`. O auxiliar habilita a avaliação local, mantém sessões cifradas e limites de tentativas no PostgreSQL e intercepta a entrega.

| Jornada | Como avaliar |
|---|---|
| Conta da família | Abra a **Caixa de demonstração**, consulte `familia.t08@example.invalid` e abra o convite. Informe o código **JARDIM**, um nome fictício e uma senha de teste. Volte à caixa, abra a confirmação de e-mail e confirme. Ao entrar, a conta mostra **Meu pedido** com o núcleo e a situação **Aguardando conferência**. |
| Conta da equipe | Use **Esqueci a senha** com `equipe.t08@example.invalid`. Abra a mensagem na caixa, defina uma senha de teste, entre e escolha o contexto de secretaria do Núcleo Jardim. |
| Administração global | Na preparação da segunda conta global, configure o autenticador com o QR code ou com a chave apresentada. Confirme o código e guarde os códigos de recuperação. [Fluxo da Administração global](T07-CONTROLE-DE-ACESSO.md#habilitar-a-segunda-conta-e-nomear-a-direção-regional) |
| Emissão de convite | No contexto de secretaria, abra **Convites** e depois **Novo convite**. Informe um endereço fictício novo, selecione o Núcleo Jardim e confira a mensagem na caixa do destinatário. A lista mostra o estado e a validade. |
| Recuperação | Solicite uma nova senha, abra a mensagem da mesma conta e redefina. Entre novamente. Na Administração global, confirme o segundo fator pelo autenticador ou por um código de recuperação disponível. |

`Prepare` cria o exemplo da equipe com uma senha aleatória desconhecida e prepara o convite inicial da família. O exercício da equipe começa pela recuperação. A preparação é repetível e conserva as contas, pedidos e credenciais já configurados. Para repetir o cadastro depois de usar o exemplo inicial, emita um convite a outro endereço fictício.

![Formulário de convite no celular](convite-t08-mobile.jpg)

## Cadastro direto de contas durante o piloto

A direção pode cadastrar acessos de teste em **Atribuições → Cadastrar conta do piloto** ou pelo menu **Contas do piloto**. Informe o nome, um e-mail individual, a senha inicial, a função e o local de atuação. O sistema aceita endereços em formato de e-mail sem confirmação nesta etapa. A Administração global pode cadastrar os contextos regionais e locais. A Direção regional e a Direção local atuam de acordo com seus respectivos escopos.

- As atribuições profissionais cadastradas diretamente ficam vigentes desde o cadastro. Na tabela **Contas do piloto**, use **Gerenciar → Adicionar contexto** para acumular funções na mesma conta. **Gerenciar** também permite revogar cada atribuição separadamente. A função **Administração global** do piloto fica disponível à administração global já confirmada e a nomeação institucional de uma conta aprovadora mantém seu fluxo próprio.
- Para **Equipe do núcleo**, escolha a conta cadastrada no quadro de responsáveis e confirme a designação correspondente. A conta **Responsável familiar** abre o pedido de vínculo no núcleo indicado, que segue a conferência de representação da T09.
- A pessoa entra com seu e-mail e senha na tela de login do piloto. O autenticador é obrigatório apenas para a Administração global, inclusive na preparação de uma nova conta global. [Entrar no IBUC](https://ibuc.vitrineshow.com/conta/entrar)
- Em **Minha conta**, o usuário pode trocar a senha e solicitar a confirmação de outro e-mail. O novo endereço passa a ser usado na entrada após a confirmação por código. A custódia usa o canal assistido de confirmação enquanto o envio transacional estiver pendente.

O sistema registra a origem da conta e das atribuições do piloto, mantém o e-mail marcado como provisório até sua confirmação e registra as operações na auditoria. O cadastro direto é condicionado ao ambiente de avaliação e à opção `IBUC_ACCOUNTS_DIRECT_PILOT`. Ao configurar essa opção como `false`, os acessos ainda provisórios passam a exigir confirmação de e-mail. As contas que já concluíram a confirmação continuam utilizando seus contextos vigentes.

## Regras aplicadas

| Operação | Regra |
|---|---|
| Emissão e destino | A direção regional, a direção local e a secretaria podem emitir convites no seu escopo vigente após a autenticação. O convite guarda o e-mail, o núcleo e quem o emitiu. O código do núcleo confere o destino registrado e pode se repetir em regionais diferentes. |
| Convite | Validade de 48 horas e consumo por POST. Reemitir para a mesma combinação de núcleo e e-mail substitui o convite disponível. A operação registra conta e pedido em uma transação. Um e-mail já existente recebe a mesma resposta e conserva sua conta. |
| Confirmação de contato | Código de e-mail de uma hora e uso único. A confirmação habilita a consulta do próprio pedido e a solicitação de vínculo da T09. O cadastro direto do piloto concede acesso provisório quando a opção correspondente está habilitada. |
| Recuperação de senha | Código de 30 minutos e uso único. A tela exibe a mesma resposta para endereços elegíveis e desconhecidos. A nova senha encerra as sessões anteriores e preserva o autenticador e os códigos disponíveis. |
| MFA | A conta com atribuição vigente de Administração global configura ou confirma o autenticador antes da escolha de contexto. O convite global aceito libera a configuração do fator antes da aprovação da atribuição. Os demais papéis entram com e-mail e senha, inclusive quando a conta já havia configurado o autenticador. O autenticador usa TOTP de seis dígitos. O sistema mostra oito códigos de recuperação, cada um com um uso. |
| Pedido pendente | A conta autenticada e com e-mail confirmado pode abrir a situação do próprio pedido. A autorização no servidor bloqueia turmas, listas nominais e administração até que o vínculo aplicável seja conferido. |

As senhas novas exigem pelo menos 8 caracteres e respeitam o limite de 72 bytes do bcrypt usado na avaliação. A validação aceita gerenciadores e frases de senha. O demonstrador usa a guarda de sessão do Laravel, sem sessão lembrada.

## Proteções no servidor

- Os códigos são aleatórios. Convites, verificação e recuperação guardam somente o resumo SHA-256 no registro de autorização. A caixa de teste usa uma cópia cifrada para simular a entrega. Abrir uma mensagem carrega seu código na sessão, sem expô-lo na URL. Mensagens consumidas, substituídas ou vencidas saem da consulta.
- Consumo e troca de código usam bloqueios de linha em transações PostgreSQL. A restrição única do e-mail e a do pedido evitam uma segunda conta ou um segundo pedido por repetição. Código e e-mail precisam corresponder à finalidade registrada.
- A chave TOTP é cifrada e os códigos de recuperação ficam armazenados como resumos. A verificação registra a última janela TOTP usada e remove o resumo do código de recuperação consumido na mesma transação. A configuração e a confirmação do fator pedem uma autenticação por senha feita nos últimos dez minutos.
- A sessão guarda a versão atual da autenticação e a prova do MFA. A redefinição de senha ou a ativação do fator muda a versão. As rotas de contexto da T07, o servidor Livewire e a emissão de convites conferem a sessão antes de autorizar operações. Os perfis rápidos da T07 servem para sua própria simulação.
- Os formulários usam CSRF, limites de tentativas, mensagens neutras e respostas privadas com `no-store`. A recuperação segue as orientações sobre resposta uniforme, expiração, uso único e nova entrada depois da redefinição. [OWASP Password Recovery](https://cheatsheetseries.owasp.org/cheatsheets/Forgot_Password_Cheat_Sheet.html).

O TOTP usa [Google2FA](https://packagist.org/packages/pragmarx/google2fa) e a geração local do QR code usa [BaconQrCode](https://packagist.org/packages/bacon/bacon-qr-code). A caixa e as rotas de avaliação ficam restritas a loopback com a opção local explícita. As rotas `/conta` ficam ausentes no ambiente de produção.

## Verificação

```powershell
# Da raiz do repositório
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Test
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Test -Filter AccountEntryTest

# Dentro de sistema/
npm test
npm run build
php vendor/bin/pint --test
php artisan view:cache
php artisan route:list --env=production --path=conta --json
composer audit
```

Os testes HTTP em PostgreSQL exercitam criação por convite, destino, expiração exata, repetição, e-mail existente, reenvio da confirmação, escopo da secretaria, pedido pendente, limites de tentativas, MFA obrigatório, repetição do TOTP e recuperação de uso único. O teste de redefinição também confirma a recusa de uma atualização Livewire em uma sessão anterior.

O convite e a recuperação foram conferidos no navegador. As telas inspecionadas em 320 e 390 px ficaram sem rolagem horizontal. O formulário de convite mantém ícones, texto de entrada de 16 px, apoio de 12 px e controles de 48 px. A configuração e a confirmação do MFA foram exercitadas pela suíte HTTP. Validação em Android físico, múltiplos processos concorrentes e avaliação com participantes ficam pendentes.

A implantação depende do canal de e-mail transacional e das decisões institucionais aplicáveis. Em caso de perda do autenticador e dos códigos, a recuperação assistida depende do procedimento da direção. A conta verificada da família pode solicitar a conferência da representação no fluxo local da [T09](T09-REPRESENTACAO.md).
