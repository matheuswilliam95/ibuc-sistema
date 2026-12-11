# T27 · Instalação pelo navegador e Android

O manifesto aponta a instalação do IBUC para `/app`. A entrada retoma um contexto vigente ou abre o fluxo de conta já existente. O navegador segue disponível para todos os fluxos. A tela **Sem conexão** é pública e tem um botão para tentar abrir o aplicativo novamente.

O service worker guarda somente essa tela. Pedidos de autenticação, formulários, respostas da agenda e downloads continuam usando a rede. Uma recusa de acesso do servidor chega ao navegador com seu status original. Ao restaurar uma página autenticada do histórico, a interface solicita uma leitura atual ao servidor. [Critérios de instalação no Chrome](https://web.dev/articles/install-criteria)

## Demonstração local

```powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Prepare -HttpPort 8004
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Serve -HttpPort 8004
```

Abra o IBUC pelo navegador. Use **Instalar IBUC** quando o navegador oferecer a opção ou use seu menu de instalação. O mesmo acesso funciona em aba comum. [Abrir o IBUC na demonstração](http://127.0.0.1:8004/app)

O projeto em `android/` usa Android Browser Helper com Android mínimo API 24. O modo `-Laboratorio` cria o pacote `org.example.ibuc.t27` para o endereço local `http://127.0.0.1:8004`. Em um emulador de desenvolvimento, encaminhe a porta com `adb -s <serial> reverse tcp:8004 tcp:8004`, instale o APK assinado e abra **IBUC Laboratório**. O navegador do Android abre a demonstração em uma aba personalizada. A apresentação TWA, com a origem verificada pelo navegador, usa o domínio HTTPS homologado. [Guia de TWA do Chrome](https://developer.chrome.com/docs/android/trusted-web-activity/quick-start)

## Compilação e assinatura

Use JDK 17 e o SDK Android com plataforma 36 e Build Tools 36.0.0. O wrapper fixa Gradle 8.13. O script compila em uma pasta temporária de caminho simples, inclusive quando o checkout Windows tem acentos. Ele assina e verifica o APK com o `apksigner` do SDK.

Mantenha o arquivo de chave fora do repositório. A sessão de compilação recebe `IBUC_APK_STORE_PASSWORD` e `IBUC_APK_KEY_PASSWORD` pelo meio de custódia aprovado. Para gerar um APK local, use uma chave exclusiva de laboratório.

```powershell
pwsh -NoProfile -File ./android/scripts/build-apk.ps1 -Laboratorio `
  -Keystore 'C:\caminho-privado\laboratorio.p12' -Alias 'laboratorio' `
  -Destino 'C:\caminho-de-saida\IBUC-T27-laboratorio.apk'
```

Para homologação, defina `IBUC_ANDROID_ORIGIN` com a origem HTTPS autorizada e `IBUC_ANDROID_PACKAGE` com o identificador aprovado. Execute o script de assinatura omitindo `-Laboratorio`, com a chave de distribuição correspondente. Com assinatura pelo Google Play, use o certificado de assinatura do app na associação publicada. [Associação do site no Android](https://developer.android.com/training/app-links/configure-assetlinks)

## Domínio e Digital Asset Links

O registro A `ibuc.vitrineshow.com` aponta para `167.233.57.119` na zona `vitrineshow.com` da HostGator, com TTL de 300 segundos. O Nginx serve o IBUC pelo HTTPS no servidor Hetzner `DSL-LASER-01`. O ambiente `homologation` tem depuração desativada, banco PostgreSQL dedicado e registros fictícios. [Abrir a homologação](https://ibuc.vitrineshow.com/app)

### Implantação no servidor Hetzner

O site usa `/srv/ibuc/current/public` e o pool PHP-FPM `ibuc`. O link `current` aponta para uma revisão em `/srv/ibuc/releases/`. A configuração e os arquivos privados ficam em `/srv/ibuc/shared/`, fora da pasta pública. O banco `ibuc_structure_demo` fica no PostgreSQL local e tem papel próprio. A revisão inicial publicada foi `b93c185`.

O primeiro acesso abre o formulário do IBUC em `/homologacao/entrar`. Ele recebe o usuário e a senha de homologação e encaminha para a entrada com e-mail após a conferência. O cookie do ambiente é criptografado, tem atributos `Secure`, `HttpOnly` e `SameSite=Lax` e expira em oito horas. O Nginx verifica o cookie antes de encaminhar as telas protegidas. Clientes automatizados também podem usar a autenticação HTTP básica. [Configuração do Nginx](../../sistema/deploy/nginx/ibuc-homologacao.conf) · [Verificação de acesso no Nginx](https://nginx.org/en/docs/http/ngx_http_auth_request_module.html)

O Nginx e o pool `ibuc` leem o mesmo arquivo protegido em `/srv/ibuc/access/htpasswd` pelo grupo `ibuc-access`. A variável `IBUC_HOMOLOGATION_HTPASSWD` aponta para esse arquivo e uma troca de senha invalida os cookies anteriores. O Laravel exige `APP_ENV=homologation`, `APP_DEBUG=false`, `IBUC_STRUCTURE_DEMO=true` e `APP_URL` igual a `IBUC_HOMOLOGATION_ORIGIN` em HTTPS. O formulário inicial e seus recursos visuais, os recursos públicos da PWA, `/up` e a validação ACME ficam acessíveis ao navegador. [Abrir o IBUC](https://ibuc.vitrineshow.com/)

O Certbot renova o certificado Let's Encrypt por `webroot` em `/var/www/ibuc-acme`. A renovação desse certificado aciona o hook `50-ibuc-nginx`, que valida e recarrega a configuração. O teste do site principal retornou o mesmo status antes e depois da inclusão do IBUC. [Certbot com servidor web existente](https://certbot.eff.org/instructions?os=ubuntufocal&ws=webproduct)

Para atualizar a homologação, compile `public/build` no mesmo commit que será enviado. Prepare uma nova pasta em `releases/` com o Laravel, os arquivos compilados e as dependências do `composer.lock`. Use a configuração em `shared/`, confira a base antes de executar as migrações e valide a revisão antes de trocar `current`. Após a troca, confira `/up`, a entrada autenticada e as rotas públicas da PWA. [Implantação do Laravel](https://laravel.com/docs/13.x/deployment)

### Associação Android

Defina na instalação Laravel `IBUC_ANDROID_ORIGIN`, `IBUC_ANDROID_PACKAGE` e `IBUC_ANDROID_SHA256`. O último valor aceita as impressões SHA-256 oficiais com dois-pontos, separadas por vírgula. Quando o pedido HTTPS corresponde à origem configurada, o Laravel entrega `/.well-known/assetlinks.json` como JSON público e direto. A origem no APK e a origem servida precisam ser idênticas. [Publicação do arquivo de associação](https://developer.android.com/training/app-links/configure-assetlinks)

Compare a configuração publicada ao certificado que o `apksigner verify --print-certs` encontrou no APK efetivamente distribuído. Use o pacote do mesmo APK e passe a impressão em pares separados por dois-pontos.

```powershell
$taskSignerSha256 = 'IMPRESSAO_DO_CERTIFICADO_COM_DOIS_PONTOS'
node ./android/scripts/verify-association.mjs $env:IBUC_ANDROID_ORIGIN `
  $env:IBUC_ANDROID_PACKAGE $taskSignerSha256
```

## Ensaio de homologação em dois aparelhos

Em cada aparelho do piloto, registre modelo, versão Android, navegador, versão do APK e resultado observado. Faça a instalação, abra a entrada, entre com uma conta fictícia e confirme o contexto. Abra um link interno, use o botão Voltar, baixe um PDF fictício autorizado e saia da conta. Abra novamente o aplicativo e confira que a entrada pede autenticação. Interrompa e recupere a conexão e confira a tela pública sem conexão. Registre a associação validada pelo Android e a abertura em TWA no domínio de homologação.

A associação institucional e o ensaio em dois aparelhos físicos dependem da assinatura aprovada na D07 e do acesso aos aparelhos do piloto. A homologação web e os ensaios de desenvolvimento usam dados fictícios.

## Evidências do laboratório

- No navegador, foi conferida a retomada do contexto, a navegação para um aviso, o download de um PDF fictício, o botão Voltar e a saída. O aviso ficou inacessível após a saída. Com a rede do servidor de ensaio interrompida, a navegação abriu somente **Sem conexão** e voltou à página online ao restabelecer a rede. A tela foi conferida em 320, 390 e 1280 px.
- O APK de laboratório foi assinado e verificado nos esquemas v2 e v3. A instalação e a abertura da atividade foram verificadas em um emulador de celular e um de tablet, ambos com API 36. A revisão automática da ferramenta bloqueou o comando ADB para abrir um link profundo, por restrição de política.
- O endpoint Laravel foi conferido por HTTPS local com um certificado TLS de teste. A associação correspondeu ao pacote e ao certificado extraídos do APK e recusou uma impressão divergente. A verificação institucional em TWA depende do domínio e da assinatura oficiais.
