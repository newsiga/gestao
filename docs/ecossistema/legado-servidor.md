# Sistemas antigos no servidor (legado)

Inventário do que ainda está na conta da Hostgator (`hgnew010`) e não é usado por nenhum sistema atual. Antes de apagar qualquer item, ele é descrito aqui, com o que fazia, onde estava e como recuperar. Nada é apagado sem a aprovação do Felipe.

## Perfex CRM antigo (`suporte.newsiga.com.br`)

Levantado em 15/12/2026, no HD-07.

**O que é.** Uma instalação do [Perfex CRM](https://www.perfexcrm.com/), sistema comercial em PHP (CodeIgniter) com helpdesk, clientes, propostas, faturas e projetos. Foi a primeira tentativa de portal de suporte da Newsiga, antes do Movidesk, no endereço `https://suporte.newsiga.com.br/`.

**Uso real** (lido no banco em 15/12/2026):

| | Quantidade | Período |
|---|---|---|
| Chamados | 10 | 01/11/2023 a 24/11/2023 |
| Clientes | 10 | 01 e 02/11/2023 |
| Equipe | 4 | 30/10/2023 a 06/11/2023 |
| Leads | 1 | 16/11/2023 |
| Faturas, projetos | 0 | — |

Ou seja: foi usado só em novembro de 2023. O último acesso registrado foi em 23/04/2026, às 15:31, com três tentativas de login com `felipe.valenca@newsiga.com.br` e depois um login como cliente (usuário 19, IP 170.79.120.236).

**Onde está:**

| Item | Local |
|---|---|
| Arquivos | `~/suporte.newsiga.com.br` (195 MB, 10.753 arquivos; anexos em `uploads/`) |
| Banco | `hgnew010_perfex`, usuário `hgnew010_perfex` (credenciais em `application/config/app-config.php`) |
| Cron | `*/15 * * * * wget -q -O- https://suporte.newsiga.com.br/cron/index` |
| Módulos | backup, exports, goals, menu_setup, surveys, theme_style |
| E-mail | recebimento de e-mail por *piping* (`pipe.php`) configurado, sem IMAP de departamento |

**O cron.** É o agendador do Perfex. A instalação do Perfex exige esse cron, e por isso ele foi criado. A cada 15 minutos ele chama `/cron/index`, que no Perfex manda lembretes, importa e-mails para chamados, fecha chamados parados e faz backups. **Não tem relação com o Movidesk nem com o CRM atual.** A última execução registrada (`last_cron_run`) foi em 23/04/2026, às 18:30. Depois disso, o `suporte.` passou a apontar para o Movidesk, e o wget bate no Movidesk e recebe 404. Desde então, não faz nada.

**Achado de segurança.** Na raiz da instalação há dois arquivos maliciosos (*webshells*), que não fazem parte do Perfex:

- `readme.php` (02/12/2025): grava no servidor qualquer arquivo enviado por POST.
- `info.php` (02/12/2025): shell criptografado; chamado em 18/04/2026, mas não rodou (erro de sintaxe no PHP 8).

Foram plantados provavelmente por uma falha da versão antiga do Perfex. Hoje o endereço não abre: o DNS aponta para o Movidesk, e a Hostgator responde 404 para o domínio. A busca pelas mesmas assinaturas no resto da conta (CRM, helpdesk, site, anexos), em 15/12/2026, não achou mais nada.

**Removido em 15/12/2026** (aprovação do Felipe, que confirmou ser a instalação de teste de 2023): cron apagado e pasta tirada do servidor. Antes, cópia completa.

**Cópia guardada** (feita em `~/legado/perfex-2026-12-15/`; em 15/12/2026 o Felipe baixou a pasta para o computador e o Drive e a apagou do servidor):

| Arquivo | Conteúdo |
|---|---|
| `arquivos-suporte.newsiga.com.br.tar.gz` (47 MB) | Todos os 10.753 arquivos. Os dois webshells foram renomeados dentro da cópia para `MALICIOSO-info.php.txt` e `MALICIOSO-readme.php.txt`, para não rodarem se a cópia for restaurada |
| `banco-hgnew010_perfex.sql.gz` (3,2 MB) | Exportação completa do banco |
| `crontab-antes.txt` | Crontab da conta antes da remoção |

**Como recuperar:** criar de novo o banco e o usuário no cPanel, importar o `.sql.gz` no phpMyAdmin, extrair o `.tar.gz` no home (`tar -xzf ... -C ~`), apagar os dois arquivos `MALICIOSO-*` e recriar o subdomínio. Não recolocar o cron.

Banco `hgnew010_perfex` apagado pelo Felipe no cPanel em 15/12/2026.

## Outros itens da conta (levantamento de 15/12/2026)

Só leitura; nada foi apagado. "No ar" = responde na web.

| Item | O que é | Tamanho / última mudança | No ar? | Proposta |
|---|---|---|---|---|
| `~/help.newsiga.com.br` | Terceira tentativa de helpdesk: Laravel "NewSiga Helpdesk", banco `hgnew010_help` | 202 MB | **Sim**, com `APP_DEBUG=true`: um erro mostra a configuração na tela, inclusive a senha do banco. Só robôs acessam | **Removido em 15/12/2026** |
| `public_html/area-do-cliente-backup-antigo` | Cópia antiga da Área do Cliente, com o `config.php` dela | 204 KB, 04/09/2026 | Era (`newsiga.com.br/area-do-cliente-backup-antigo/`) | **Removido em 15/12/2026** |
| `~/crm.newsiga.com.br` | Pasta antiga do CRM (a raiz atual é `~/repos/gestao/crm`), com scripts de teste do ASAAS | 36 MB, 03/09/2026 | Não | **Removido em 15/12/2026** |
| `~/Backup` | Site WordPress antigo: `public_html.zip`, banco `hgnew010_wp34.sql` e a Área do Cliente | 814 MB, 24/08/2026 | Não | Baixar para o Drive e apagar |
| `~/softaculous_backups` | Três backups do WordPress feitos pelo Softaculous | 38 MB, 20/08/2026 | Não | Baixar para o Drive e apagar |
| `~/gestao.newsiga.com.br` | "Agente Newsiga — Gestão de Projetos", com `proxy.php` e `teste.php` | 196 KB, 07/10/2026 | **Sim** | **Manter:** projeto futuro (Felipe, 15/12/2026) |
| `~/portal.newsiga.com.br` | "Portal do Cliente" (pastas `mari` e `tron`), com dois `.zip` de backup dentro da pasta pública | 688 KB, 22/08/2026 | **Sim** (os `.zip` podem ser baixados por quem souber o nome) | **Manter:** projeto futuro (Felipe, 15/12/2026) |
| `~/vendedores.newsiga.com.br` | Pasta com `mari` e `config` | 172 KB, 07/06/2026 | Responde 403 | **Manter:** projeto futuro (Felipe, 15/12/2026) |

**Limpeza de 15/12/2026** (aprovação do Felipe): `help.newsiga.com.br`, `area-do-cliente-backup-antigo` e a pasta antiga `crm.newsiga.com.br` foram tirados do servidor. Antes, cópia completa em `~/legado/limpeza-2026-12-15/`: um `.tar.gz` por pasta (todos os arquivos conferidos) e o banco `hgnew010_help` exportado (`banco-hgnew010_help.sql.gz`). Depois da limpeza, o CRM, a Área do Cliente, o helpdesk e o site continuaram respondendo normalmente.

Para recuperar: extrair o `.tar.gz` na pasta de origem (`tar -xzf ... -C ~`, ou `-C ~/public_html` para a Área do Cliente antiga) e importar o banco no phpMyAdmin. O `help` tinha `APP_DEBUG=true` no `.env`: desligar antes de pôr no ar de novo.

Subdomínio `help.newsiga.com.br`, banco e usuário `hgnew010_help` apagados pelo Felipe no cPanel em 15/12/2026. **Falta:** baixar `~/legado/limpeza-2026-12-15` para o Drive e apagar a pasta do servidor.
