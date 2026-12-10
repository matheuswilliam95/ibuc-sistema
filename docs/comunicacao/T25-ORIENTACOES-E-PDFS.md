# T25 · Orientações e PDFs por grupo

O **Acervo privado** permite publicar PDFs para a regional, um núcleo ou uma turma. O autor escolhe entre famílias, colaboradores ou ambos. A família vê os materiais da turma, do núcleo e da regional conforme o vínculo do dependente em uso. Cada colaborador consulta os grupos do contexto profissional. O autor pode consultar seus próprios envios para famílias no escopo da sua atribuição.

O **Mural de avisos** permite publicar avisos e orientações com até cinco PDFs do acervo. A prévia reúne a mensagem, os anexos e o público. Cada PDF deve abranger todos os grupos e públicos selecionados. Por exemplo, um PDF regional para famílias pode acompanhar uma orientação para as famílias de uma turma dessa regional. Um PDF de turma só acompanha publicações destinadas àquela turma.

## Avaliar com dados fictícios

```powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Prepare -HttpPort 8004
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Serve -HttpPort 8004
```

1. Em **Contas de demonstração**, escolha **Renata Exemplo** e a direção da **Regional Aurora**. Em **Acervo privado → Adicionar arquivo**, envie um PDF fictício de até 10 MB para as famílias da regional. [Contas de demonstração](http://127.0.0.1:8004/acessos/demonstracao)
2. Em **Mural de avisos → Novo aviso**, selecione **Orientação**, escreva a mensagem e marque **Famílias** e **Sementes · Núcleo Jardim · Oferta de demonstração**. Escolha o PDF, confira a prévia e publique.
3. Como **Bruno Exemplo**, entre no contexto de **Lia**. Busque pelo título do PDF no mural, abra a orientação e baixe o anexo. Troque para **Lucas** e repita a busca da orientação. O arquivo regional continua disponível no acervo conforme o vínculo de Lucas.
4. Na direção regional, abra **Minhas publicações** e revise a orientação para retirar o PDF dessa publicação. O anexo da versão anterior perde acesso. Para retirar o próprio PDF de todas as publicações, abra o arquivo no acervo e confirme a retirada.

## Busca, download e revisão

- O acervo busca pelo título do material. No mural, a busca usa o título da publicação, o texto das orientações e os títulos dos anexos autorizados. O filtro de tipo permite encontrar orientações separadamente.
- O download do anexo exige entrega da versão vigente na conta e no contexto atual, acesso ao próprio material e assinatura temporária de cinco minutos. O arquivo é entregue pelo armazenamento privado, com registro de auditoria.
- A publicação confere de novo a disponibilidade dos PDFs ao gravar a versão. Se um arquivo for retirado após a prévia, o formulário reabre com a seleção para revisão. Os textos e os registros de ciência anteriores preservam o histórico da T16.
- A retirada bloqueia links já emitidos e esconde os metadados do arquivo no acervo, na busca e nas publicações. A vinculação fica no histórico interno da versão.

Galerias com imagens identificáveis de menores ficam fora do piloto. A D09 segue em avaliação para os procedimentos de captação, autorização e retirada. A demonstração usa dados fictícios e o aceite da direção está pendente.

## Verificação

```powershell
pwsh -NoProfile -File ./sistema/scripts/local-postgres.ps1 -Action Test -Filter GroupMaterialsTest
```

Os sete casos cobrem herança de escopo, isolamento entre regionais e dependentes, limites do público do PDF, assinatura e vínculo, retirada entre prévia e publicação, retirada após a entrega e revisão com mudança de anexo. No navegador, uma orientação para a turma de Lia foi encontrada pelo nome do PDF e o download foi concluído. O endereço da orientação retornou 404 no contexto de Lucas. Formulários e leitura foram conferidos em 320, 390 e 1280 px.
