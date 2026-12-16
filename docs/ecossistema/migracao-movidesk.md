# Migração do Movidesk

Plano da migração dos dados do Movidesk para o helpdesk (backlog HD-03 e HD-14). Antes estava na seção "Migração do Movidesk" de `docs/helpdesk.md`.

## Decisões

- **Chamados abertos:** migrados **antes do go-live** (HD-03). Os clientes não podem perder o que está em andamento.
- **Histórico:** migrar tudo, com ações e anexos (11/12/2026), mas pode ir depois do go-live (HD-14). Há relatórios que dependem dos chamados encerrados: se o histórico não vier inteiro, eles precisam de outra solução.
- **Números:** os chamados mantêm o número do Movidesk; os novos continuam a sequência (o `AUTO_INCREMENT` parte do maior número migrado + 1).
- **Sem duplicar:** o script é idempotente (usa os campos `movidesk_id`). Se for preciso, o helpdesk é zerado antes de importar (15/12/2026).
- **Cadastros:** tipos de hora, serviços e categorias são cadastrados à mão (15/12/2026), e o script liga o que vem do Movidesk a eles **pelo nome**. Nome diferente para o script e avisa; nunca cria cadastro sozinho.
- **Quem vê os chamados da empresa:** se o dado não vier do Movidesk, o Felipe marca à mão.
- **Ensaios e definitiva (15/12/2026):** ensaios na homologação agora, para acertar o script e os cadastros; a importação que vale é a da virada, com o Movidesk congelado. Os dados dos ensaios são apagados antes dela.
- **Fora da migração:** chamados abertos criados há mais de um ano e pessoas inativas no Movidesk.
- **Sem equipes:** o helpdesk tem uma equipe só. Serviço migrado = primeiro nível do Movidesk ("Fiscal > Suporte ao Cliente" vira Fiscal). Boletos não é cadastrado.
- **Departamentos:** no Movidesk, os departamentos da Noronha (Contabilidade, Financeiro, PCP, Price) e da Pernambuco Química (Gestão Pessoal) são organizações separadas. No helpdesk viram departamentos da empresa.
- **Status:** "Aguardando » Equipe de desenvolvimento" vira Em atendimento.
- **Horas:** os apontamentos migrados são histórico (já faturados pelo Movidesk); o CRM lê do helpdesk só a partir de 01/01/2027.
- **Hora Extra:** não existe no helpdesk. O único apontamento aberto nesse tipo (#8589, Becker, 1 minuto em 14/04/2026) entra como Horário Comercial.
- **Perfil de gestão:** vem do perfil de acesso do Movidesk ("Clientes - Gestores", "Clientes - Administradores", "Gestores Fiabesa") → `ve_chamados_empresa`.

## Como rodar (`helpdesk/migrar-movidesk.php`)

Só pela linha de comando, no servidor, a partir de `~/repos/gestao`. Desde 15/12/2026 há homologação separada (`~/repos/gestao-hml`, banco `hgnew010_helpdesk_hml`): os ensaios rodam lá, a partir de `~/repos/gestao-hml`. Os ensaios de um chamado de 15/12/2026 gravaram no banco de produção, antes da homologação existir.

| Comando | O que faz |
|---|---|
| `php helpdesk/migrar-movidesk.php` | Simulação (padrão): lê o Movidesk e o banco, mostra o relatório, não grava nada. Uns 4 minutos. |
| `php helpdesk/migrar-movidesk.php --gravar --chamado=N` | Ensaio com um chamado (ou vários: `--chamado=N1,N2`). Cria também os clientes ativos (sem senha e sem e-mail). |
| `php helpdesk/migrar-movidesk.php --gravar` | Migra todos os abertos. Chamado já migrado é pulado. Uns 30 minutos (limite da API): rodar com `nohup`. |
| `php helpdesk/migrar-movidesk.php --apagar-migrados` | Apaga os chamados migrados (ações, anexos, apontamentos, histórico). Pessoas e cadastros ficam. |

- Não envia e-mail. Lê o token de `private/newsiga-movidesk.php` (o mesmo da Área do Cliente) ou da variável `MOVIDESK_TOKEN`.
- Por chamado, baixa tudo do Movidesk primeiro e grava depois, numa transação curta com conexão nova (a Hostgator derruba conexão parada).
- O texto das ações mantém a formatação do Movidesk, limpa por lista de tags permitidas (parágrafos, negrito, listas, tabelas, links; sem estilos, classes nem scripts); imagens coladas viram imagem em linha (marca `[imagem-<ação>-N.ext]`); logotipos de assinatura (menos de 15 KB ou exibidos com até 200 px) ficam de fora. O link do S3 guardado no texto expira: a imagem é baixada pelo `Storage/Download` do Movidesk. Anexos de tipo fora da lista do upload (ex.: vídeo) entram e só baixam. Limite de 100 MB por anexo.
- Nos chamados em Aguardando, o prazo de "sem interação" começa na migração: nenhum é resolvido sozinho logo após a virada.
- Depois de um ensaio, o próximo chamado aberto no helpdesk ganha número acima do maior migrado, que o Movidesk ainda pode usar. **Antes da importação definitiva, zerar o helpdesk.**

## Simulação de 15/12/2026

90 chamados (301 ações, 136 apontamentos, 84 anexos); 1 fora por ter mais de um ano (#7426); 140 clientes a criar e 3 já existentes; 49 pessoas ativas sem organização (não migradas). Faltavam os departamentos da Noronha e da PQ: o Felipe cadastrou no mesmo dia.

## Chamados de validação (15/12/2026)

Para os consultores validarem a migração na tela, foram importados 11 chamados abertos de verdade: #9457 (Tron), #9458 (PQ » Gestão Pessoal), #9535 (Mari Louças, 37 anexos), #9866 (Edilimp, serviço Boletos: entra sem serviço), #9868 (Becker), #9801 (Noronha » Contabilidade), #9415 (Dragão, "Equipe de desenvolvimento" → Em atendimento), #9874 (Noronha » Price), #9946 (Fiabesa), #9527 (Noronha) e #9557 (Noronha » Financeiro). Cobrem os 6 consultores e todos os status. Total: 117 ações, 58 apontamentos, 50 anexos, 26 prints.

- São **cópias para validação**: o atendimento de verdade continua no Movidesk até a virada. Tudo é apagado antes da importação definitiva (`--apagar-migrados`).
- O e-mail precisa continuar em **modo teste** enquanto eles existirem: uma ação de consultor neles mandaria e-mail ao cliente.
- Enquanto existirem, chamado novo aberto no helpdesk ganha número acima do maior migrado (que o Movidesk ainda vai usar).

## Tamanho (consulta à API em 15/12/2026)

- **82 chamados abertos:** 48 Novos, 25 Em atendimento e 9 Parados (Aguardando). O mais antigo é de junho/2025.
- **Nova contagem em 15/12/2026 (tarde): 90 abertos** (53 Novos, 26 Em atendimento, 11 Aguardando), o painel do Movidesk mostrava 91. O endpoint `/tickets` deixa de fora chamados sem movimento recente: é preciso juntar com `/tickets/past`. Nos 84 de `/tickets`: 286 ações (5 internas), 131 apontamentos (todos com início e fim), 83 anexos, 34 solicitantes, 13 organizações.
- **API:** o campo `htmlDescription` das ações saiu da listagem e passou para `/tickets/htmldescription?id=N` (uma chamada por chamado). Imagens coladas no texto são links temporários do S3 da Amazon: o script baixa e grava como anexo em linha. As datas da API estão em UTC (o helpdesk grava no horário de Recife).
- **Histórico:** do chamado #19 (junho/2020) ao #9974, com 484 chamados criados nos últimos 12 meses.
- A API tem limite de requisições (cerca de 6 s entre chamadas na prática) e separa os chamados recentes (`/tickets`) dos antigos (`/tickets/past`). O histórico inteiro leva dias de execução em segundo plano: por isso fica fora do caminho crítico do go-live.
- **Recomendação antes de migrar os abertos:** o Felipe revisar os 48 Novos (há chamados de mais de um ano) e encerrar no Movidesk o que já não está em andamento. Menos chamados migrados é menos risco na virada.

## Etapas

Script único, rodado por fases, sempre primeiro na homologação (HD-16) e com `--simular` antes:

1. **Pessoas e empresas:** organizações → `empresas` (ligadas ao cliente do CRM), departamentos, pessoas → `usuarios` (clientes e equipe), com `movidesk_id`. Usuário que já existe (mesmo e-mail) é ligado, não duplicado.
2. **Chamados abertos (HD-03):** chamado, ações públicas e internas, histórico de status, apontamentos, cópias e anexos (`storage/download`, validado no chamado 9900). O HTML das ações vem do Movidesk e precisa ser higienizado antes de gravar. Status pelo `baseStatus`: `New` → Novo, `InAttendance` → Em atendimento, `Stopped` → Aguardando (justificativa conforme o Movidesk), `Resolved` → Resolvido, `Closed` → Fechado, `Canceled` → Cancelado.
3. **Histórico (HD-14):** os encerrados, do mais recente para o mais antigo, em lotes, com retomada de onde parou.
4. **Conferência:** total de horas por empresa e por mês no helpdesk igual ao consumo do Movidesk nos últimos 12 meses. É também a base do teste de regressão financeira (ECO-02).

## Na virada

Os chamados abertos mudam até o último minuto. Por isso a migração deles acontece na janela da virada (`go-live.md`): o Movidesk é congelado para os clientes, a migração roda e é conferida (contagem e amostra), e só então o DNS de `suporte` vai para o helpdesk. Um ensaio completo na homologação, com os dados reais, vem antes.

## Em aberto

- Quais relatórios dependem dos chamados encerrados (ex.: relatório da Noronha, relatório da Área do Cliente) e de quais dados exatamente.
- Se o perfil "vê os chamados da empresa" vem da API do Movidesk.
- Como congelar o Movidesk para os clientes na virada (desativar o portal ou só trocar o DNS).
