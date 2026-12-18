# Helpdesk Newsiga (helpdesk.newsiga.com.br)

Sistema de chamados que substitui o Movidesk. Especificação de 11/12/2026, a partir do escopo e do mockup aprovados pelo Felipe. **Fases 1, 2 e 3 implementadas e no ar em homologação** (13/12/2026), com o e-mail em modo teste (tudo vai só para o Felipe). **Go-live em 01/01/2027.** Como os demais documentos de `docs/`, este é ponto de partida: o código real prevalece (ver `README.md`).

Este arquivo é a **especificação**: o que o sistema faz e as regras de funcionamento. O projeto (backlog, decisões, go-live, migração, roadmap do ecossistema) está em `docs/ecossistema/`, a partir do `README.md` de lá. Desde 15/12/2026 o repositório é a fonte única: a nota do cofre é só um resumo.

Mockup das telas: https://claude.ai/artifact/V74R5B8g821jaVtj6ve5Jt

## O que o sistema faz (13/12/2026)

**Cliente (portal):**
- Painel com pendentes, abertos hoje e resolvidos aguardando aprovação; abas Pendentes, Aguardando minha aprovação, Encerrados e Todos.
- Abrir chamado com serviço, categoria, assunto, mensagem, prints colados (Ctrl+V), anexos de até 20 MB e cópias. Até 10 anexos por envio, escolhidos de uma vez ou aos poucos: cada clique em Anexar soma à lista, com × para retirar (18/12/2026; vale também para as respostas e as ações da equipe).
- Responder pelo portal ou pelo e-mail; Concordo / Não concordo pelo portal ou pelos botões do e-mail, sem login.
- Incluir ou retirar e-mails em cópia pelo ticket.
- Status com dono: "Aguardando seu retorno", "Aguardando » Chamado TOTVS".
- Perfil de gestão ("Vê todos os chamados da empresa"): coluna Solicitante e "Aguardando retorno de Fulano".
- Mural de avisos da Newsiga, com faixa de aviso novo.
- Página **Como usar o portal** (aberta, sem login), no lugar do POP em PDF do Movidesk.

**Equipe:**
- Painel centrado na idade dos chamados: cards clicáveis, chamados pendentes (alerta a partir de 15 dias), abertos por serviço e ranking da equipe por resolvidos no mês, com medalhas para os três primeiros.
- Lista de tickets com filtros, ordenação, abas de tickets abertos (como no Movidesk) e filtro "Cliente respondeu".
- **Aviso de resposta do cliente:** som, aviso flutuante, número no menu e no título da aba, selo "Cliente respondeu" até o responsável abrir o ticket.
- **Aviso de chamado novo** para toda a equipe: som próprio, aviso flutuante, selo no menu e pop-up do Windows, enquanto o chamado estiver Novo e sem responsável; e-mail só para os administradores.
- Ticket: classificação obrigatória (serviço, categoria, urgência, responsável), validada no Enviar; o consultor decide o status; ações públicas e internas; toda ação tem apontamento; ticket travado em Resolvido, Fechado e Cancelado.
- **Horas:** cada consultor vê as próprias horas do mês; o admin vê todos, com planilha CSV.
- **Acessos dos clientes:** senhas criptografadas, cada visualização registrada; menu Acessos e link no card Solicitante do ticket.
- Visualizar e-mail no histórico do ticket.

**Administrador:**
- Cadastros: usuários clientes, equipe, empresas, departamentos (agrupados por cliente), serviços, categorias, tipos de hora, avisos e parâmetros.
- E-mails: para revisão, recebidos e enviados. Só o admin vê o card "E-mails para revisão".
- ~~"Cobrar do cliente" (informação comercial) só para o admin.~~ Retirado em 15/12/2026 (HD-35): todo atendimento é cobrado.

**No ar em homologação (15/12/2026):** banco `hgnew010_helpdesk`, migrações 002 a 005 rodadas, crons `cron-status.php` (de hora em hora) e `cron-email.php` (a cada 15 minutos, reserva). Banco zerado em 13/12/2026: os 19 chamados de teste foram apagados (backup exportado pelo Felipe antes); ficaram cadastros, acessos e avisos. PHP 8.3 no computador do Felipe, igual ao servidor: a sintaxe é conferida antes de cada commit.

## O que o Movidesk faz hoje e o sistema precisa fazer

- O cliente abre chamado **só pelo portal**: serviço, categoria, assunto, mensagem, anexos e pessoas em cópia.
- A equipe classifica, atribui ao consultor, registra ações públicas ou internas e aponta horas.
- O sistema manda e-mail a cada interação, e **o cliente responde pelo próprio e-mail**: a resposta entra no chamado.
- Ao resolver, o cliente recebe Concordo / Não concordo.
- As horas apontadas alimentam a fatura (CRM, fechamento mensal) e o pagamento dos consultores (fechamento de consultores).
- Não usamos SLA, base de conhecimento, pesquisa de satisfação, chat nem abertura por e-mail ou WhatsApp.

## Arquitetura

| Item | Decisão |
|---|---|
| Pasta | `helpdesk/`, no mesmo modelo de `obras/` e `crm/` (PHP puro, PDO, endpoints JSON `listar-*`, `salvar-*`...) |
| Endereço | `helpdesk.newsiga.com.br` na homologação e nos pilotos, raiz em `~/repos/gestao/helpdesk`. **Em 01/01/2027** o sistema passa a ser `suporte.newsiga.com.br`, que hoje aponta para o Movidesk (Felipe, 13/12/2026, data definida em 15/12/2026; ver "Virada para suporte.newsiga.com.br") |
| Banco | Próprio (`hgnew010_helpdesk`), schema em `docs/helpdesk-schema.sql` |
| Ambientes | Homologação e produção separadas, cada uma com banco e endereço próprios (decisão de 15/12/2026, backlog HD-16). O banco atual vira o de produção |
| Contratos | Ficam no CRM. O helpdesk lê do banco do CRM com um usuário MySQL **só de leitura** (`clientes`, `contratos`, `fornecedores`) |
| Configuração | `config-helpdesk.php` um nível acima de `helpdesk/`, fora do Git (entrar no `.gitignore` antes de criar). Modelo em `docs/helpdesk-config.example.php` |
| E-mail | Postmark, plano Pro de 10.000 e-mails (US$ 16,50/mês): envio pela API HTTP e recebimento por webhook. Conta aprovada e domínio `newsiga.com.br` autenticado (DKIM e Return-Path no Cloudflare) em 13/12/2026. Sem DMARC ainda (ECO-12) |
| Anexos | `~/helpdesk-anexos`, fora do Git e da pasta pública; só abrem com login e permissão no chamado (mesmo padrão de `obras/baixar-anexo.php`) |
| Rotinas | Cron da Hostgator: `cron-email.php` (a cada 15 minutos: reserva da fila de envio) e `cron-status.php` (a cada hora: prazos automáticos) |

**Por que não evoluir a Área do Cliente:** o código dela é compacto (uma linha por arquivo), o banco não tem as tabelas de chamado e as regras de valor dela estão desatualizadas. O helpdesk novo absorve o que ela faz (login de cliente, acompanhamento), e a Área do Cliente é desligada junto com o Movidesk. Os usuários de cliente dela são importados.

**Portal único (15/12/2026):** o portal do helpdesk é o único portal do cliente. A função que justificou a Área do Cliente, o acompanhamento do consumo de horas, passa para ele (HD-15), só para os clientes com contrato de hora aberta: **Fiabesa e Pernambuco Química**. Quem não tem hora aberta não acompanha consumo. A Área do Cliente é desligada depois disso (HD-11). Isso ajusta o mockup de 11/12/2026 ("portal sem consumo de horas"), que já previa: "se um dia vier a ver, será em outra tela e com critérios".

## Perfis

- **Cliente:** vê e abre os próprios chamados (ou os da empresa, com `ve_chamados_empresa`). Não vê horas, ações internas nem valores.
- **Consultor:** painel, lista de tickets, atendimento, apontamento de horas.
- **Admin:** tudo do consultor, mais cadastros, parâmetros, revisão de e-mails, "cobrar do cliente" e usuários.

## Regras de status

| Evento | Status depois | E-mail ao cliente |
|---|---|---|
| Cliente abre o chamado | `novo` | Chamado registrado |
| Equipe atribui a um consultor | **Não muda** (continua `novo`) | Consultor responsável |
| Consultor registra ação pública | **Não muda**, salvo se ele escolher outro status ao enviar | Texto da ação, com imagens no corpo e anexos |
| Consultor escolhe o status (ao enviar a ação ou no campo Status) | `novo`, `em_atendimento`, `aguardando` (justificativa `retorno_cliente`), `resolvido` ou `cancelado` | Nenhum (Resolvido: ver abaixo) |
| Ação interna | Não muda (pode ir para `em_atendimento`) | Nenhum |
| Cliente responde (portal ou e-mail) | `em_atendimento` | Nenhum |
| `prazo_aguardando_dias` (5) sem resposta | `resolvido`, histórico "Encerrado por falta de interação" | Nenhum |
| Consultor marca Resolvido | `resolvido` | Concordo / Não concordo |
| Não concordo | `em_atendimento` | Nenhum (volta ao consultor) |
| Concordo | Continua `resolvido` | Nenhum |
| Cliente responde a chamado `resolvido` | `em_atendimento` (reabre) | Nenhum |
| `prazo_fechamento_dias` (5) em `resolvido` | `fechado` | Nenhum |
| Resposta a chamado `fechado` | Não muda; resposta **não** gravada | Aviso para abrir novo chamado (parâmetro `avisar_resposta_fechado`) |

**Quem muda o status é o consultor** (decisão do Felipe, 11/12/2026): atribuir não coloca o chamado em atendimento, e responder não significa esperar o cliente ("estou analisando" não é Aguardando). As únicas mudanças automáticas são as do cliente (resposta, Não concordo) e as dos prazos.

Toda mudança de status, responsável ou classificação grava uma linha em `chamado_historico`: é o que o botão **Detalhes** mostra.

## E-mail

Implementado na fase 3 (12/12/2026). Detalhes de funcionamento na seção "E-mail (fase 3)", mais abaixo.

**Envio:** as telas gravam em `fila_email`, e o e-mail sai pela API do Postmark logo depois que a tela responde (`email-envio.php`, no fim da requisição), para o cliente receber na hora, como no Movidesk. O `cron-email.php` é a reserva: envia os atrasados de propósito (consultor responsável), repete as falhas (até 5 tentativas) e pega o que a tela não conseguiu enviar. Cada linha é reservada antes do envio (`enviar_apos` + 10 min numa única UPDATE), para tela e cron nunca enviarem o mesmo e-mail duas vezes (Felipe, 13/12/2026). Destinatários: solicitante + cópias. `Reply-To: chamado-<id>-<token_resposta>@<domínio de resposta>` e `[#<id>]` no assunto. E-mail de teste nunca vai para cliente real (ver `README.md`, seção 4).

**Recebimento** (`webhook-email.php`, protegido por usuário e senha do webhook no Postmark):

1. Grava o e-mail inteiro em `emails_recebidos`.
2. Ignora resposta automática (cabeçalho `Auto-Submitted`, `X-Autoreply`, remetente do próprio sistema).
3. Acha o chamado pelo endereço (id + token); na falta dele, pelo `[#id]` do assunto.
4. Remetente precisa ser o solicitante, uma cópia ou um usuário da mesma empresa com acesso ao chamado. Fora disso: `em_revisao`.
5. Chamado `fechado`: não grava e, se o parâmetro estiver ligado, enfileira o aviso.
6. Senão: grava ação pública com `origem = 'email'`, usando o `StrippedTextReply` do Postmark (texto sem o histórico citado; o sistema ainda corta o cabeçalho "Em … escreveu:", "On … wrote:" ou "De:/Enviado:" do Outlook, que o Postmark às vezes deixa), salva os anexos e aplica a regra de status.

## Telas (do mockup)

| Perfil | Tela |
|---|---|
| Cliente | Painel (pendentes, abertos hoje, resolvidos aguardando aprovação; abas Pendentes, Aguardando minha aprovação, Encerrados, Todos) |
| Cliente | Novo chamado |
| Cliente | Chamado: ações públicas, responder, Concordo / Não concordo, botão Detalhes |
| Equipe | Painel: Meus tickets, Minha equipe, Todos (pendentes, novos, em atendimento, aguardando, abertos hoje); mural de avisos; e-mails para revisão |
| Equipe | Tickets: filtros e colunas número, assunto, aberto em, última ação, cliente, solicitante, serviço, responsável, urgência, status, justificativa |
| Equipe | Atendimento: ação pública/interna, apontamento de horas, classificação, responsável, histórico |
| Admin | Revisão de e-mails, parâmetros, cadastros (serviços, categorias, tipos de hora, empresas, departamentos, usuários) |
| Público | Login, esqueci a senha, Concordo / Não concordo (link com token, sem login) |

## Integração com o CRM

Hoje o CRM busca horas no Movidesk (`crm/movidesk-client.php`) para o fechamento mensal e o de consultores. **Decisão do Felipe (11/12/2026): o CRM continua lendo o Movidesk até o helpdesk ser homologado e entrar em produção.** Só então:

- O CRM passa a ler `apontamentos` do helpdesk (usuário só de leitura no banco do helpdesk), com a mesma regra atual: horas por consultor e por empresa.
- Vínculos por **id**, não mais por nome: `empresas.crm_cliente_id`, `usuarios.crm_fornecedor_id`, `chamados.crm_contrato_id`.
- O cálculo de valor (franquia, excedente, taxa por tipo de hora), que hoje o Movidesk faz, passa a ser do CRM. A lógica de taxa diferenciada já existe em cópia no CRM e na Área do Cliente.
- **Prazo:** antes do fechamento de janeiro, que roda em 01/02/2027 (backlog HD-02 e ECO-03). O fechamento de dezembro, em 01/01/2027, ainda lê o Movidesk.
- **Papel do helpdesk no faturamento** (Felipe, 15/12/2026): o helpdesk é a fonte das horas que geram a fatura dos clientes e o pagamento dos consultores, como o Movidesk é hoje. O cálculo e a cobrança continuam no CRM, onde as regras já estão implementadas.

## Migração do Movidesk

Plano completo em `docs/ecossistema/migracao-movidesk.md` (15/12/2026). Resumo: script único, rodado por fases e idempotente (campos `movidesk_id`); chamados abertos antes do go-live (HD-03) e histórico depois (HD-14); os chamados mantêm o número do Movidesk e os novos continuam a sequência.

## Fases

1. **Base:** banco, login (cliente/equipe), cadastros, abrir chamado, lista e atendimento com ações e anexos. Feito.
2. **Horas e status:** apontamentos, histórico, regras e cron de prazos. Feito.
3. **E-mail:** Postmark (envio e recebimento), revisão de e-mails, Concordo / Não concordo. Feito.
4. **Piloto** na Becker, com o fechamento conferido à mão (data em aberto).
5. **Migração** do histórico, CRM lendo os apontamentos, aviso aos clientes, novo manual de onboarding.
6. **Desligar** Movidesk e Área do Cliente.

Desde 15/12/2026 o andamento é acompanhado pelo backlog (`docs/ecossistema/backlog.md`), com o go-live em 01/01/2027 (`docs/ecossistema/go-live.md`).

## Em aberto

Itens de 11 e 12/12/2026, resolvidos em 15/12/2026:

- Quem pode ver os chamados da empresa toda: se o dado não vier da importação do Movidesk, o Felipe marca à mão (poucos clientes).
- Lista definitiva de serviços, categorias e tipos de hora: cadastrada à mão pelo Felipe, sem importar. Tipos de hora com os nomes do Movidesk (ver "Tipos de hora").
- Conta no Postmark e DNS: feitos pelo Felipe e validados (13 e 15/12/2026).
- Aviso por e-mail ao responsável quando o cliente responde: **sim, antes do go-live** (HD-13).
- Grade de horário por tipo de hora: **antes do go-live** (HD-05). Faixas definidas pelo Felipe em 15/12/2026; código pronto (seção "Grade de horários").

O que continua em aberto está no backlog, com status "Aguardando Felipe".

## Estrutura (fase 1)

| Arquivo | Função |
|---|---|
| `db.php`, `auth.php`, `api.php`, `comum.php` | Conexão, login (tabela `usuarios`), base dos endpoints JSON com CSRF, regras de status e permissão |
| `layout.php`, `helpdesk.css`, `helpdesk.js` | Menu, estilo e helpers de tela |
| `login.php`, `logout.php`, `index.php` | Acesso; `index.php` manda cada perfil para o seu painel |
| `cliente-painel.php`, `cliente-novo.php`, `cliente-chamado.php` | Portal do cliente (a equipe usa `cliente-novo.php` para abrir em nome de um cliente) |
| `equipe-painel.php`, `equipe-tickets.php`, `equipe-chamado.php` | Painel, lista e atendimento da equipe |
| `admin-cadastros.php` | Usuários, empresas, departamentos, serviços, categorias, tipos de hora e parâmetros |
| `listar-*`, `salvar-*`, `atualizar-chamado.php`, `chamado-dados.php`, `painel-dados.php`, `responder-resolucao.php` | Endpoints JSON |
| `anexos.php`, `baixar-anexo.php` | Upload e download protegido dos anexos |
| `apontamentos.php`, `salvar-apontamento.php`, `excluir-apontamento.php` | Apontamento de horas (fase 2) |
| `cron-status.php` | Prazos automáticos de status (fase 2), só pela linha de comando |

O texto das ações é gravado como HTML gerado pelo sistema (texto escapado, quebras em `<br>`). Na migração, o HTML vindo do Movidesk precisa ser higienizado antes de gravar.

## Classificação obrigatória

A equipe só registra ação, apontamento ou muda o status de um chamado com **serviço, categoria, urgência e responsável** preenchidos (decisão do Felipe, 12/12/2026). A exceção é Cancelar, para descartar chamado aberto por engano. A regra vale no servidor (`exigir_classificado()` em `comum.php`). A resposta do cliente não depende disso.

O **Enviar** da ação grava a classificação da lateral junto (`classificacao.php`) e valida os cinco campos, como valida o horário. Para a triagem (só atribuir, sem escrever), **cada campo da lateral é salvo assim que muda**, sem botão, com um "✓ Salvo" no campo (Felipe, 12/12/2026). Na fase 3, o e-mail "consultor responsável" deve sair da fila com alguns minutos de espera, para que uma troca rápida de responsável não dispare e-mails em sequência.

**Sem equipe (12/12/2026):** o cadastro de Equipes saiu do sistema. Na Newsiga cada consultor atende várias áreas, e a equipe só repetia o serviço. O responsável é escolhido direto entre os consultores ativos. As tabelas `equipes` e `usuario_equipes` e a coluna `chamados.equipe_id` continuam no banco, sem uso, para voltar sem migração se um dia houver times separados. **Departamento** (setor do usuário na empresa cliente) é opcional e só serve para relatórios por setor. **Serviço** é o módulo/área do Protheus.

**Ajustes de teste (12/12/2026):** no portal, os cards do cliente são clicáveis (Pendentes, Abertos hoje e Aguardando aprovação). "Abertos hoje" lista todos os status, inclusive cancelados. Nos cadastros, os usuários ficam em duas abas: Usuários clientes e Equipe Newsiga. Departamento serve para o cliente saber quais setores abrem chamados. Na tela do ticket, se já houver texto na resposta e o consultor escolher um status no topo, o status vai para "Status depois" e é aplicado no Enviar, sem o aviso de mudar sem escrever.

**Painel e abas (12/12/2026, Felipe):** cards na ordem Em aberto, Sem responsável, Aguardando cliente, Abertos hoje, Abertos há 15+ dias, Resolvem sozinhos amanhã. O quadro "Chamados pendentes" tem altura fixa com rolagem e lista do mais novo para o mais antigo, com destaque a partir de 15 dias (amarelo de 15 a 29, vermelho com 30+). Abas de tickets abertos na faixa abaixo do topo, guardadas no navegador (até 12); o texto da resposta em andamento fica salvo por ticket (`hd_rascunho_<id>`) e sobrevive à troca de aba.

**Idade e prints (12/12/2026, Felipe):** o alerta "aberto há N dias" (15+) e as contagens de idade do painel valem só para Novo e Em atendimento; aguardando cliente não alerta. Carga por consultor ordenada pela quantidade de pendentes. Prints colados (Ctrl+V) nos campos de mensagem viram anexo `print-AAAAMMDD-hhmmss-N.png` e a marca `[nome]` no texto; a tela troca a marca pela imagem (`corpoComPrints()` em `helpdesk.js`). Na fase 3, o e-mail precisa fazer a mesma troca. Limite de anexo: 20 MB (parâmetro `anexo_max_mb`); `helpdesk/.user.ini` sobe o limite do PHP para 21 MB por arquivo.

**Chamado TOTVS, Urgente, mural e acessos (12/12/2026, Felipe; migração 003):**
- Status **Aguardando » Chamado TOTVS**: status `aguardando` com justificativa `chamado_totvs` (na tela, chave `aguardando_totvs`). Não resolve sozinho pelo prazo, a resposta do cliente não muda o status, não conta como "aguardando cliente" no painel e não tem alerta de idade. Pode ser escolhido também em ação interna.
- Urgência **Urgente** (enum de `chamados.urgencia`).
- **Mural de avisos aos clientes**: Cadastros › Avisos aos clientes (admin). Título, texto, link, um arquivo e destino (todos ou uma empresa). Aparece no painel do cliente. Arquivo servido por `baixar-aviso.php`.
- **Acessos dos clientes** (`equipe-acessos.php`, menu Acessos, link na lateral do ticket e quadro no painel): por empresa, só equipe. Senha e observações criptografadas com AES-256-GCM (`cripto.php`) usando `ACESSOS_CHAVE` do config. A senha só sai por `acessos-senha.php`, que registra cada exibição ou cópia em `acessos_log` (com IP). Inclusão, alteração (só os nomes dos campos, nunca valores) e exclusão também vão para o log. Excluir e ver o registro: só admin.
- **Instalar:** rodar `docs/helpdesk-migracao-003.sql`; gerar a chave com `php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'` e acrescentar `define('ACESSOS_CHAVE', '...');` ao `config-helpdesk.php`; guardar cópia da chave fora do servidor. Sem a chave, a tela de Acessos avisa e não grava senhas.

**Telas no modelo de referência (12/12/2026, Felipe):** ticket com cabeçalho (Ticket #, serviço, categoria, empresa; título; status, urgência, abertura e alerta de idade), conversa à esquerda e lateral à direita; o Status saiu da barra do topo e virou o primeiro campo da lateral (mesmo comportamento, inclusive Reabrir). Lista de tickets enxuta: Ticket (com cliente, solicitante, serviço e categoria na 2ª linha), Status, Urgência, Responsável, Aberto (alerta a partir de 15 dias em Novo/Em atendimento) e Atualizado ("há X"). Painel: "Ranking da equipe" (coluna da direita, abaixo de Abertos por serviço) ordenado por resolvidos no mês, com pendentes, novo, em atendimento e atrasados (15+); Acessos dos clientes e E-mails para revisão lado a lado embaixo. Portal do cliente: avisos viram notificação (faixa "Novo aviso" + botão Avisos com contador; lidos guardados no navegador).

**Ticket travado:** a equipe só age (ação, apontamento, exclusão de apontamento, classificação, status) em chamado Novo, Em atendimento ou Aguardando (`exigir_editavel()` em `comum.php`). Em Resolvido, Fechado e Cancelado a tela fica cinza. A resposta do cliente ou o Não concordo em Resolvido reabrem o chamado como antes. **Reabrir pela equipe:** consultor e admin reabrem um chamado **Resolvido** pelo status do topo (volta para Em atendimento, histórico "Reaberto pela equipe"). **Fechado e Cancelado ninguém reabre** (regra do Movidesk).

**Informação comercial** (cobrar do cliente, contrato) só aparece e só é enviada ao administrador. Mudança de classificação **não vai para o histórico** (Felipe, 12/12/2026); o histórico guarda status, apontamentos, cobrança do cliente e, na fase 3, os disparos de e-mail.

## Painel da equipe e tema (12/12/2026)

O painel é centrado na **idade dos chamados**, para nenhum ticket ser esquecido com um consultor (pedido do Felipe). A urgência fica em segundo plano: a classificação dela nem sempre é confiável.

- Contadores clicáveis: em aberto, abertos há 30+ dias, sem responsável, aguardando cliente, abertos hoje e resolvem sozinhos amanhã.
- Chamados mais antigos (abas Meus e Todos): pendentes do mais antigo para o mais novo, com dias aberto e dias parado.
- Abertos por serviço, com barras.
- Carga por consultor: pendentes, quantos com 30+ dias e o mais antigo de cada um.
- Faixas de idade: até 7 dias normal, 8 a 29 atenção, 30 ou mais crítico (`IDADE_ATENCAO` e `IDADE_CRITICO` em `helpdesk.js`; 30 dias também em `painel-dados.php`).
- Saiu o card "Tickets da minha equipe" e o atalho "Minha equipe" da lista: na Newsiga cada consultor atende várias áreas.
- Lista de tickets: ordem por última ação, mais antigos ou parados há mais tempo; filtro `idade=N`; colunas "Aberto há" e "Parado há".

Tema: cores do site (`site/institucional/assets/site.css`): verde-tinta `#0C2A23` no topo, verde floresta `#123D32` nos botões, verde médio `#3F8C63` nas barras, verde-limão `#B9F545` só sobre fundo escuro, fundo `#F3F4EF`. Os chips de status mantêm cores próprias.

**Voltar à versão anterior** (painel e cores antigos): `git checkout helpdesk-antes-painel-novo -- helpdesk/equipe-painel.php helpdesk/painel-dados.php helpdesk/helpdesk.css helpdesk/equipe-tickets.php helpdesk/listar-chamados.php helpdesk/helpdesk.js helpdesk/layout.php helpdesk/login.php`, commit e deploy.

## Apontamento de horas (fase 2)

Base da fatura (CRM) e do pagamento dos consultores, por isso as regras são rígidas:

- Cada apontamento tem data, início, fim e tipo de hora. O tipo é automático pela grade (HD-05). A duração é calculada (fim − início). Passou da meia-noite: dois apontamentos.
- A data não pode ser futura.
- O consultor não pode ter dois apontamentos que se sobrepõem, em nenhum chamado. O sistema recusa e diz em qual chamado está o outro.
- **Toda ação da equipe tem apontamento** (Felipe, 12/12/2026): os campos de hora fazem parte da resposta e são obrigatórios. O início vem preenchido com a hora em que o consultor abriu o ticket (ou a do último envio); o fim fica em branco para ele preencher ao terminar.
- **Não existe apontamento sem ação:** o cliente pode pedir o extrato do ticket, e cada hora precisa da ação que a justifica. Para mais de um período na mesma ação, use o relógio da ação.
- O apontamento é sempre de quem está logado.
- O consultor exclui só os próprios apontamentos; o admin exclui qualquer um. Não há edição: exclui e lança de novo.
- Inclusão e exclusão vão para o histórico do chamado (campo `apontamento`), visível só para a equipe.
- O nome do tipo de hora precisa ser igual ao do Movidesk (`workTypeName`), porque o CRM usa esse nome na franquia e na taxa por tipo de hora.
- Chamado cancelado não recebe apontamento.

Migração do banco: `docs/helpdesk-migracao-002.sql` (acrescenta `apontamento` ao campo do histórico).

## Tipos de hora

Cadastrados à mão pelo Felipe, com o nome **exatamente igual** ao do Movidesk, porque o CRM e a migração ligam pelo nome. Levantamento na API do Movidesk em 15/12/2026 (contratos ativos e apontamentos de junho a dezembro/2026):

| Tipo de hora | Apontamentos (jun a dez/2026) | Contratos com taxa própria |
|---|---|---|
| Horário Comercial | 1.034 | Fiabesa (R$ 150,00) e PE Química (R$ 150,00; excedente R$ 180,00) |
| Hora Normal | 42 | PE Química (R$ 150,00; excedente R$ 180,00) |
| Sábados | 24 | Fiabesa (R$ 150,00) |
| Domingos e Feriados | 16 | Fiabesa (R$ 150,00) |
| Hora Extra | 0 | Fiabesa (R$ 150,00) |

A atividade é sempre "Suporte". Só Fiabesa e PE Química têm taxa por tipo de hora (são os contratos de hora aberta). **O tipo automático pela data e horário entra antes do go-live** (HD-05); até lá, o consultor escolhe à mão.

### Grade de horários (HD-05, Felipe, 15/12/2026)

Copiada do cadastro do Movidesk (telas enviadas pelo Felipe em 15/12/2026):

| Tipo de hora | Quando vale |
|---|---|
| Horário Comercial | Segunda a sexta, 07:00 às 23:59 |
| Sábados | Sábado, 08:00 às 18:00 |
| Domingos e Feriados | Domingo, 08:00 às 22:00 (no Movidesk, também feriados, 08:00 às 22:00) |
| Hora Normal | **Todo horário que nenhum outro tipo cobre**: segunda a sexta de 00:00 às 06:59, sábado fora de 08:00 às 18:00, domingo fora de 08:00 às 22:00. É o tipo padrão do Movidesk, que não pode ser excluído |
| Hora Extra | Sem grade nas telas e sem uso de junho a dezembro/2026. Só aparece no contrato da Fiabesa. **Não é cadastrada no helpdesk** (Felipe, 15/12/2026) |

Regras:

- **O tipo é sempre automático.** O consultor não escolhe nem altera.
- **Apontamento que cruza o limite de uma faixa é dividido** em dois apontamentos, cada um com o seu tipo, porque cada parte é cobrada pelo valor do seu tipo (ex.: sábado das 17:00 às 19:00 vira 17:00 às 18:00 em Sábados e 18:00 às 19:00 em Hora Normal). É a mesma regra que já existe para a meia-noite. No Movidesk, nenhum apontamento de junho a dezembro/2026 cruza limite.
- **Feriados ficam de fora** por ora: não há cadastro de feriados, e o feriado em dia útil cai na grade do dia da semana. O Movidesk tratava feriado nacional como Domingos e Feriados (ex.: 12/10/2026, segunda, 22:00 às 22:17 caiu em Hora Normal porque passou das 22:00 da grade de feriado).
- Conferência nos dados do Movidesk (junho a dezembro/2026): os apontamentos em Hora Normal são de madrugada, noite de sábado ou de domingo, como a grade diz. Só um, de 2025 (chamado 7426, quinta das 08:00 às 12:00), foge da grade.

**Como funciona no sistema (HD-05, 15/12/2026):**

- A grade fica no cadastro de cada tipo de hora (*Cadastros › Tipos de hora*): dias da semana, início e fim. O fim não entra: 08:00 às 18:00 vale até 17:59. Hora Normal é marcada como **padrão** (cobre o horário fora das grades) e não tem grade. Só um tipo é padrão, e duas grades ativas não podem se sobrepor no mesmo dia. Colunas criadas pela `docs/helpdesk-migracao-007.sql`.
- O formulário de apontamento não tem mais o campo "Tipo de hora". Ao lado da duração aparece a prévia (ex.: "= 2h00 · 1h00 Sábados + 1h00 Hora Normal").
- Ao gravar, `dividir_por_tipo_hora()` (`apontamentos.php`) divide o intervalo pela grade e grava um apontamento por parte, cada um no histórico. A prévia da tela segue a mesma regra, mas quem decide é o servidor.
- Os apontamentos migrados do Movidesk mantêm o tipo que tinham lá.

**Hora Normal e Horário Comercial não são a mesma coisa** no Movidesk, embora tenham o mesmo valor no contrato da PE Química: Hora Normal é a sobra fora das outras grades. **Decisão do Felipe (15/12/2026):** por ora ficam os quatro tipos com os nomes do Movidesk, para a migração e os contratos da Fiabesa e da PE Química ligarem pelo nome. Hora Normal e Horário Comercial serão unificados depois (HD-34), porque não faz sentido ter os dois.

**Para o HD-02:** horas de um tipo sem taxa no contrato (ex.: Sábados na PE Química, cujo contrato só tem Hora Normal e Horário Comercial) não entram no cálculo da taxa diferenciada da Área do Cliente (`portal_differentiated_values()` pula o tipo sem regra). O CRM precisa de uma regra explícita para esse caso.

## Prazos automáticos (fase 2)

`cron-status.php` roda de hora em hora pelo cron da Hostgator e aplica as duas regras de prazo da tabela de status, com os dias de `prazo_aguardando_dias` e `prazo_fechamento_dias` (dias corridos; 0 desliga a regra). Cada chamado é relido com trava antes de mudar, para não atropelar uma resposta do cliente que chegou no meio. O autor no histórico é "Sistema". Com `--simular`, só lista o que faria.

Feito depois, na fase 3: e-mails, webhook de entrada, links de Concordo / Não concordo, recuperação de senha e cadastro de avisos do mural.

## Ambiente de homologação (HD-16, 15/12/2026)

Dois ambientes no mesmo servidor, com o mesmo código do Git:

| | Produção | Homologação |
|---|---|---|
| Endereço | `helpdesk.newsiga.com.br` (em 01/01/2027, `suporte.newsiga.com.br`) | `helpdesk-hml.newsiga.com.br` |
| Código | `~/repos/gestao` | `~/repos/gestao-hml` (outro clone do mesmo repositório) |
| Banco | `hgnew010_helpdesk` | `hgnew010_helpdesk_hml` (usuário `hgnew010_hdhml`) |
| Anexos | `~/helpdesk-anexos` | `~/helpdesk-anexos-hml` (`ANEXOS_DIR` no config; sem ele, a homologação gravaria na pasta da produção) |
| E-mail | conforme `EMAIL_MODO` | sempre `'teste'` e sem `EMAIL_DOMINIO_RESPOSTA`, para resposta a e-mail da homologação não cair no webhook da produção |
| Crons | `cron-status.php` e `cron-email.php` | nenhum (rodar à mão quando precisar testar) |

- O `config-helpdesk.php` da homologação foi gerado a partir do de produção, com banco, endereço, anexos e senha do webhook próprios. Mesma `ACESSOS_CHAVE`, porque o banco é cópia da produção.
- Em 15/12/2026 o banco e os anexos da homologação receberam uma cópia da produção (11 chamados, 150 usuários, 77 arquivos). Os logins são os mesmos da produção. Para recopiar, o destino precisa estar vazio (apagar as tabelas no phpMyAdmin antes).
- **Rotina de publicação:** commit e push; `git pull` em `~/repos/gestao-hml`; testar na homologação; só então `git pull` em `~/repos/gestao`. Migração de banco: rodar primeiro em `hgnew010_helpdesk_hml`, depois em `hgnew010_helpdesk`.

## Instalação da homologação (uma vez)

1. **Banco** (cPanel da Hostgator):
   1. *Bancos de dados MySQL* › *Criar novo banco de dados*: `helpdesk` (o cPanel cria `hgnew010_helpdesk`).
   2. Mesma tela, *Usuários MySQL* › *Adicionar novo usuário*: `helpdesk`, com senha gerada pelo gerador do cPanel. Guardar a senha.
   3. *Adicionar usuário ao banco de dados*: usuário `hgnew010_helpdesk`, banco `hgnew010_helpdesk`, marcar **Todos os privilégios**.
   4. *phpMyAdmin* › banco `hgnew010_helpdesk` › aba *SQL* › colar `docs/helpdesk-schema.sql` › *Executar*.
2. **Configuração:** no servidor, criar `~/repos/gestao/config-helpdesk.php` a partir de `docs/helpdesk-config.example.php`, com a senha do passo 1.2. As seções do CRM e do Postmark ficam com os valores de exemplo até as fases que usam.
3. **Primeiro administrador:** gerar o hash no servidor com `php -r "echo password_hash('SENHA', PASSWORD_DEFAULT), PHP_EOL;"` e rodar no phpMyAdmin:

   ```sql
   INSERT INTO usuarios (tipo, nome, email, senha_hash) VALUES ('admin', 'Felipe Valença', '<e-mail>', '<hash>');
   ```

   Os demais usuários são criados pela tela Cadastros.
4. **Subdomínio:** no cPanel, criar `helpdesk.newsiga.com.br` com raiz em `~/repos/gestao/helpdesk`. No Cloudflare, registro `A` `helpdesk` → `108.167.188.154`, só DNS, sem proxy (mesmo modelo de `obras`). O AutoSSL emite o certificado.
5. **Deploy:** o código fica no `main`. Depois de cada push, rodar o `git pull` de sempre (ver `docs/deploy.md`).
6. **Fase 2 (uma vez):**
   1. *phpMyAdmin* › banco `hgnew010_helpdesk` › aba *SQL* › colar `docs/helpdesk-migracao-002.sql` › *Executar*.
   2. *Cadastros › Tipos de hora*: cadastrar os tipos com o mesmo nome do Movidesk.
   3. cPanel › *Cron Jobs*, a cada hora (minuto 0): `/usr/local/bin/php /home2/hgnew010/repos/gestao/helpdesk/cron-status.php >> /home2/hgnew010/helpdesk-cron.log 2>&1`. Antes, rodar uma vez no Terminal com `--simular` para ver o que ele faria.
7. **Fase 3, banco e telas (uma vez):**
   1. *phpMyAdmin* › aba *SQL* › colar `docs/helpdesk-migracao-004.sql` › *Executar*.
   2. No `config-helpdesk.php` do servidor, acrescentar `EMAIL_MODO` (`'desligado'`), `EMAIL_TESTE_PARA`, `EMAIL_REMETENTE` e `EMAIL_DOMINIO_RESPOSTA`, como no modelo. Sem `EMAIL_DOMINIO_RESPOSTA` os e-mails saem sem o endereço de resposta do chamado, e a resposta do cliente só é achada pelo `[#id]` do assunto (o "Visualizar e-mail" avisa). Sem `EMAIL_REMETENTE` vale `Newsiga Atendimento <atendimento@newsiga.com.br>`, o mesmo endereço que o Movidesk usa. O Postmark envia por ele sem a caixa existir (basta o domínio autenticado), e as respostas vão para o endereço do chamado. Ainda assim, criar `atendimento@` como redirecionamento para a equipe, porque algum cliente pode escrever direto para ele. Com o envio desligado, todo e-mail é montado e fica em *E-mails › Enviados* para conferência, sem sair.
   3. cPanel › *Cron Jobs*, a cada 15 minutos (`*/15`, o menor intervalo da Hostgator; os e-mails normais não dependem dele): `/usr/local/bin/php /home2/hgnew010/repos/gestao/helpdesk/cron-email.php >> /home2/hgnew010/helpdesk-email.log 2>&1`.
   4. *phpMyAdmin* › aba *SQL* › colar `docs/helpdesk-migracao-005.sql` › *Executar* (aviso de resposta do cliente). Rodar **antes** do `git pull` que traz o aviso: as listas da equipe leem a coluna nova.
   5. *phpMyAdmin* › aba *SQL* › colar `docs/helpdesk-migracao-006.sql` › *Executar* (e-mail ao responsável, HD-13). Rodar **antes** do `git pull`: sem o tipo novo na fila, o aviso não é gravado (a resposta do cliente é gravada normalmente, e a falha vai para o log).
8. **Fase 3, Postmark (quando for testar o envio de verdade):**
   1. Criar a conta e um *Server* "Helpdesk". O recebimento (*Inbound*) exige o plano Pro.
   2. *Sender Signatures › Domains*: adicionar `newsiga.com.br` e criar no Cloudflare os registros que o Postmark mostrar (TXT do DKIM e CNAME do Return-Path), só DNS. Não mexem no e-mail atual da Newsiga.
   3. *Servers › Helpdesk › Settings › Inbound*: domínio de entrada `helpdesk.newsiga.com.br` e, no Cloudflare, registro `MX` `helpdesk` → `inbound.postmarkapp.com` (prioridade 10). Webhook: `https://helpdesk.newsiga.com.br/webhook-email.php?chave=<WEBHOOK_SENHA>`. Marcar *Include raw email content*: não precisa.
   4. cPanel › *Distribuição de e-mail* (*Email Routing*), domínio `helpdesk.newsiga.com.br`: **Servidor de mensagens remoto**. Sem isso, a Hostgator, onde o subdomínio foi criado, se acha dona dos endereços `@helpdesk` e recusa com "550 No Such User Here" os e-mails enviados pelo servidor dela (contas `@newsiga.com.br`) em vez de seguir o MX até o Postmark. Clientes de fora não são afetados (13/12/2026). Na virada, o mesmo vale para `suporte.newsiga.com.br`.
   5. No `config-helpdesk.php`: `POSTMARK_SERVER_TOKEN`, `WEBHOOK_SENHA` (gerada) e `EMAIL_MODO = 'teste'`. Só passar para `'producao'` quando for liberar para clientes.
   6. Enquanto o Postmark não aprovar a conta, ele só entrega para endereços do próprio domínio (`@newsiga.com.br`). Por isso o `EMAIL_TESTE_PARA` deve ser um e-mail `@newsiga.com.br`.
   7. **Feito em 13/12/2026** (itens 1 a 5). Validado em 15/12/2026: MX e Return-Path corretos no DNS, token e senha do webhook no config, `EMAIL_MODO = 'teste'`, 11 e-mails enviados pelo Postmark sem erro.
9. **Limite de upload:** conferir se `upload_max_filesize` e `post_max_size` do PHP comportam o `anexo_max_mb` (20 MB). Se não, ajustar em *Selecionar versão do PHP* › *Opções* no cPanel. **Conferido em 15/12/2026:** o PHP do servidor aceita 64 MB, e o `helpdesk/.user.ini` define 21 MB por arquivo e 220 MB por envio.

## E-mail (fase 3)

**Quando sai e-mail** (sempre para o solicitante, com as pessoas em cópia em Cc; Reply-To com o endereço exclusivo do chamado e `[#id]` no assunto):

| Evento | E-mail | Observação |
|---|---|---|
| Chamado aberto (portal ou equipe em nome do cliente) | Chamado registrado | Com a mensagem e os anexos |
| Responsável definido ou trocado | Consultor responsável | Sai depois de `email_atribuicao_minutos` (5). Troca dentro do prazo cancela o anterior: só o último sai |
| Ação **pública** da equipe | Interação | Prints colados vão no corpo; demais anexos anexados até 9 MB, o resto como aviso para baixar no portal. Em Aguardando » Retorno do cliente, destaca que aguarda retorno |
| Equipe marca Resolvido (com ou sem texto) | Resolução | Botões Concordo / Não concordo, sem login. No lugar do e-mail de interação |
| Resposta por e-mail a chamado Fechado/Cancelado | Aviso de chamado encerrado | Só com `avisar_resposta_fechado` = 1; a resposta não é gravada |
| Admin clica "Enviar link de acesso" | Primeiro acesso | Link de criar senha, 72 h |
| "Esqueci a senha" no login | Redefinição de senha | Link de 1 h, até 3 pedidos por hora; resposta igual exista ou não o e-mail |
| Cliente responde (portal ou e-mail) ou clica em Não concordo | **Aviso ao responsável** (para a equipe, não para o cliente) | Ver "Aviso de resposta do cliente". HD-13, 15/12/2026 |

Não sai e-mail **para o cliente**: ação interna, resolução automática por falta de retorno (decisão do Felipe), fechamento automático, cancelamento, resposta do cliente.

**Modo de envio** (`EMAIL_MODO` no config): `desligado` (padrão; o e-mail é montado, fica como "suspenso" em *E-mails › Enviados* e vai ao histórico como "não enviado"), `teste` (tudo vai para `EMAIL_TESTE_PARA`, com o destinatário real no assunto) e `producao`. Sem token do Postmark, vale `desligado`. Com o envio desligado, o cron marca os pendentes como suspensos, para não disparar e-mail velho quando ligar.

**E-mails liberados no modo teste** (piloto de teste, 17/12/2026; `separar_liberados_teste()` em `email-envio.php`): no modo `teste`, o e-mail sai de verdade para quem está no parâmetro `email_teste_liberados` (endereços separados por vírgula, ponto e vírgula, espaço ou quebra de linha) e para a equipe ativa. **Desde 18/12/2026, quem não está na lista só fica de fora** (Felipe): o e-mail sai para os liberados, e o histórico do chamado mostra "não enviado a …, fora dos liberados". Antes, um único endereço em cópia fora da lista desviava o e-mail inteiro para `EMAIL_TESTE_PARA`, e o solicitante liberado ficava sem receber (caso do Armando no #9949, com o tibecker@ em cópia). Sem nenhum destinatário liberado, o e-mail continua indo só para `EMAIL_TESTE_PARA`, com o destinatário real no assunto.

**Histórico:** cada envio, falha definitiva ou e-mail não enviado entra no histórico do chamado (`campo = 'email'`), visível só para a equipe. A linha tem o link **Visualizar e-mail** (De, Data, Para, Assunto, Situação e a prévia), como no Movidesk; `valor_anterior = 'fila:<id>'` liga a linha ao e-mail. Para consultor, o código dos links Concordo / Não concordo fica escondido na prévia.

**Concordo / Não concordo** (`resolucao.php`): o link abre uma página de confirmação; a gravação é só no clique (POST), porque leitores de e-mail e antivírus abrem links sozinhos. Token de uso único (só o hash no banco), válido enquanto o chamado estiver Resolvido. Não concordo volta para Em atendimento e aceita um comentário opcional, gravado como ação pública.

**Recebimento** (`webhook-email.php` + `email-entrada.php`): autenticação por `?chave=<WEBHOOK_SENHA>` (ou autenticação básica). Mesmo `MessageID` não grava duas vezes. Imagens pequenas em linha (< 15 KB, normalmente logotipo de assinatura) são ignoradas, e também as imagens que só aparecem no histórico citado do HTML (o Gmail do celular reenvia os prints das mensagens anteriores; `entrada_imagens_citadas()`); as demais imagens coladas no corpo do e-mail aparecem no meio do texto, como os prints do portal: são gravadas como `imagem-<ação>-N.<ext>`, e a marca que o leitor de e-mail deixa no texto (`[image: nome]` no Gmail, `[cid:...]` no Outlook) vira `[imagem-...]`, que a tela troca pela imagem; marca de imagem descartada sai do texto (`entrada_marcas_imagem()` em `email-entrada.php`, 13/12/2026); anexo de tipo não aceito é citado na ação. Resposta de consultor por e-mail vai para revisão: ação da equipe tem apontamento e é feita no sistema.

**Tela E-mails** (admin): *Para revisão* (gravar no chamado escolhido ou descartar), *Recebidos* e *Enviados* (prévia de cada e-mail, reenviar com erro, cancelar pendente). O painel mostra a contagem para revisão.

**Senhas:** `senha_tokens.tipo` = `senha` (1 h) ou `acesso` (72 h). Um link novo invalida os anteriores. O cadastro de usuário aceita senha em branco: o admin envia o link de acesso.

**Antes da produção:** apagar os chamados de teste da homologação, porque a migração traz os chamados do Movidesk com o número original e o `AUTO_INCREMENT` precisa partir do maior número migrado + 1.

## Virada para suporte.newsiga.com.br

**Em 01/01/2027, junto com o go-live** (decisão do Felipe de 15/12/2026; antes era junto com o desligamento do Movidesk): se `suporte` continuar no Movidesk, os clientes continuam abrindo chamado lá. Roteiro da virada e contingência em `docs/ecossistema/go-live.md`. Nenhum endereço está fixo no código: tudo vem do config.

1. **Cloudflare:** o registro `suporte` deixa de apontar para o Movidesk e passa a `A` → `108.167.188.154`, só DNS. Acrescentar `MX` `suporte` → `inbound.postmarkapp.com` (prioridade 10).
2. **cPanel:** criar o subdomínio `suporte.newsiga.com.br` com a mesma raiz (`~/repos/gestao/helpdesk`); o AutoSSL emite o certificado.
3. **`config-helpdesk.php`:** `BASE_URL` = `https://suporte.newsiga.com.br` e `EMAIL_DOMINIO_RESPOSTA` = `suporte.newsiga.com.br`.
4. **Postmark:** *Inbound* com o domínio `suporte.newsiga.com.br` (e, no cPanel, *Distribuição de e-mail* de `suporte.newsiga.com.br` como **Servidor de mensagens remoto**, como no item 8.4 da instalação) e o webhook em `https://suporte.newsiga.com.br/webhook-email.php?chave=...`.
5. **Cron antigo:** ~~`wget -q -O- https://suporte.newsiga.com.br/cron/index` a cada 15 minutos~~. Era o agendador do Perfex CRM de teste de 2023, sem relação com o Movidesk nem com o CRM. Removido em 15/12/2026, com cópia guardada (`docs/ecossistema/legado-servidor.md`). Nada a fazer na virada.
6. **`helpdesk.newsiga.com.br` continua no ar**, para os links dos e-mails já enviados. O recebimento acha o chamado pelo endereço sem olhar o domínio, então as respostas aos e-mails antigos (`chamado-N-...@helpdesk.newsiga.com.br`) também entram, desde que ainda cheguem ao Postmark. Conferir se o *Inbound* aceita os dois domínios; se não aceitar, a perda fica restrita aos chamados dos pilotos.

## Aviso de resposta do cliente (13/12/2026)

Pedido do Felipe, como no Movidesk: o consultor precisa perceber na hora que o cliente respondeu.

- **Quando marca:** resposta do cliente pelo portal (`salvar-acao.php`), por e-mail (`email-entrada.php`, inclusive a gravada na revisão, menos a de consultor) e "Não concordo" pelo portal ou pelo link do e-mail. Grava `chamados.cliente_respondeu_em` (migração 005, `marcar_cliente_respondeu()` em `comum.php`).
- **Quando some:** quando o responsável abre o ticket; se o ticket não tem responsável, quando qualquer um da equipe abre (`chamado-dados.php`). Outro consultor abrindo não apaga o aviso do responsável.
- **Onde aparece:** selo "💬 Cliente respondeu" e linha destacada na lista de tickets e nos pendentes do painel; filtro *Status › Cliente respondeu*; número no menu *Tickets* e no título da aba do navegador.
- **Som:** as telas da equipe consultam `novidades.php` a cada minuto (tickets do usuário e sem responsável). Resposta nova toca um "ding-dong" gerado pelo navegador (sem arquivo de som) e mostra um aviso flutuante com link para o ticket. Cada resposta toca uma vez só, mesmo com várias abas abertas (registro no `localStorage`). O navegador só libera som depois do primeiro clique ou tecla na página: antes disso, o som fica pendente e toca no primeiro clique. Aba em segundo plano continua tocando.
- **E-mail ao responsável** (HD-13, decisão do Felipe de 15/12/2026; `notificar_resposta_cliente()` em `email.php`): a cada resposta do cliente (portal ou e-mail) e a cada Não concordo (portal ou link do e-mail), sai um e-mail para o responsável do chamado com o texto da resposta e o botão "Abrir o ticket" (tela da equipe). Prints e imagens não vão no aviso: ficam no chamado, e o aviso diz quantos anexos chegaram.
  - **Sem responsável**, ou com o responsável inativo: vai para os administradores ativos, com o destaque "sem responsável".
  - **Sem o endereço de resposta do chamado** e com o assunto `Chamado #N · Cliente respondeu: …` (sem `[#N]`): a equipe responde pelo sistema, com apontamento, e um aviso encaminhado ao endereço de entrada não vira resposta no chamado.
  - Entra no histórico do chamado como os outros e-mails ("Aviso ao responsável: cliente respondeu"), visível só para a equipe.
  - Parâmetro `email_resposta_cliente` (1 liga, 0 desliga), em Cadastros › Parâmetros. Migração 006.
  - Uma falha ao montar o aviso vai só para o log: nunca impede a resposta do cliente de ser gravada.

## Onboarding e "Como usar" (13/12/2026)

- **E-mail de primeiro acesso de consultor e administrador**: boas-vindas da equipe (dados de acesso, criar senha, painel e aviso sonoro, apontamento obrigatório, status decidido pelo consultor, responder sempre pelo sistema, tela Horas e prazos automáticos), em vez do onboarding dos clientes (Felipe, 13/12/2026).
- **E-mail de primeiro acesso do cliente = onboarding** (`email_link_senha()`, tipo `acesso`), no lugar do e-mail manual que o Felipe mandava no Movidesk com o POP em PDF: dados de acesso (endereço e login), botão "Criar minha senha" (72 h; senha nunca vai por e-mail), como abrir um chamado, como funcionam os status (prazos lidos de Cadastros › Parâmetros), por que usar o portal e o link para o passo a passo.
- **`como-usar.php`**: página aberta (sem login, para o link do e-mail funcionar antes da senha) com acesso, abertura, acompanhamento, tabela de status e "por que usar". Substitui o POP em PDF, que tinha telas do Movidesk. Link no menu do cliente (*Como usar*) e na tela de entrada.
- **Chamado só se abre pelo portal.** E-mail novo para endereços da Newsiga não abre chamado: o recebimento só aceita respostas ao endereço do chamado (`chamado-N-…@`). Decisão do Felipe (13/12/2026), pelo problema do Movidesk com e-mails para `atendimento@` com muita gente em cópia, que abriam e reabriam tickets de assuntos já resolvidos.

## Horas (13/12/2026)

Tela **Horas** no menu da equipe (`equipe-horas.php` + `horas-dados.php`): horas apontadas no mês, com totais (mês, chamados, apontamentos), agrupadas por cliente e por tipo de hora, e a lista de apontamentos com link para o chamado. **Baixar planilha (CSV)** sai com separador `;`, horas decimais com vírgula e acentos certos no Excel.

- **Consultor** vê só as próprias horas.
- **Administrador** escolhe o consultor ou vê todos (com o agrupamento por consultor), inclusive consultores inativos.

Motivo: no piloto (Becker, TI), Fernando Lins e Rodrigo Feitosa, pagos por hora, vão apontar no helpdesk novo, e o fechamento de consultores do CRM (`docs/fechamento-consultores-crm.md`) ainda calcula só pelo Movidesk. Até o CRM ler os apontamentos do helpdesk, o Felipe confere as horas aqui e as soma como adicional no fechamento.

## Cópias alteradas pelo ticket (13/12/2026)

Cliente e equipe incluem ou retiram e-mails em cópia pelo próprio ticket (card lateral **Em cópia**, `salvar-copias.php`), para o caso de um ticket extenso que passa a envolver outros colaboradores. A lista enviada substitui a atual (até 10 e-mails, mesma validação da abertura: `ler_copias()` em `comum.php`).

- Cliente: enquanto o chamado aceita resposta (não Fechado nem Cancelado). Equipe: enquanto o chamado é editável.
- Quem está em cópia recebe os e-mails do chamado e pode responder por e-mail (a resposta entra no chamado).
- Cada troca vira uma ação interna do sistema ("Cópias alteradas por Fulano. Incluídos: … Retirados: …"), que só a equipe vê.

## Aviso de chamado novo (18/12/2026, HD-36)

Pedido do Felipe no piloto de teste: ele só soube do primeiro chamado do Cleiton porque o Cleiton avisou. Como toda a equipe pode classificar, os avisos nas telas (som, aviso flutuante, selo e pop-up do Windows) vão para todos os consultores e administradores. O **e-mail vai só para os administradores** (Felipe, 18/12/2026): e-mail a cada chamado para todos os consultores viraria ruído, e eles passariam a ignorar os e-mails.

- **Quais chamados:** status Novo e sem responsável. Ficam de fora os migrados do Movidesk e, para cada pessoa, os que ela mesma abriu em nome de um cliente (`novidades.php`).
- **Nas telas da equipe** (mesma consulta de minuto em minuto do aviso de resposta do cliente): som próprio, de três notas subindo (o "ding-dong" continua sendo da resposta do cliente), aviso flutuante "🆕 Chamado novo sem responsável" com link para o ticket, selo laranja no menu *Tickets* (o clique abre a lista *Sem responsável* quando não há resposta de cliente pendente) e o número somado no título da aba. O painel e a lista se atualizam sozinhos. Cada chamado toca uma vez por navegador (`hd_novos_avisados` no `localStorage`); o selo some quando alguém assume o chamado. Vale a mesma regra do navegador: o som só toca depois do primeiro clique na página.
- **Pop-up do Windows** (notificação do navegador), para o chamado novo e para a resposta do cliente: aparece quando o helpdesk está aberto mas fora de foco (navegador minimizado ou atrás de outro programa, como o Protheus). O clique abre o ticket (ou a lista, se forem vários). A permissão é pedida no primeiro clique numa tela da equipe; quem recusou libera no cadeado da barra de endereço › Notificações. O Windows precisa permitir as notificações do navegador (Configurações › Sistema › Notificações) e o "Não incomodar" precisa estar desligado. Com o pop-up, o aviso conta como dado mesmo que o som da página ainda não tenha sido liberado, porque o pop-up tem som próprio.
- **Por e-mail** (`notificar_chamado_novo_admin()` em `email.php`), para quem não está com o helpdesk aberto: um e-mail aos administradores ativos, menos quem abriu o chamado, com solicitante, empresa, serviço e categoria, o texto da abertura (prints ficam no chamado) e o botão "Abrir o ticket". Sem o endereço de resposta do chamado e sem `[#N]` no assunto (`Chamado #N · Novo chamado: … (Empresa)`), como o aviso de resposta do cliente. Entra no histórico do chamado, visível só para a equipe.
  - Parâmetro `email_chamado_novo` (1 liga, 0 desliga), em Cadastros › Parâmetros. Migração 010 (a 011 só corrige o texto do parâmetro, para quem rodou a 010 na primeira versão, que mandava para toda a equipe).
  - Uma falha ao montar o aviso vai só para o log: nunca impede a abertura do chamado.
  - No modo teste com e-mails liberados, o aviso sai de verdade, porque o destinatário é da equipe.

## Editor com o print no meio do texto (18/12/2026, HD-37)

Pedido do Felipe depois da dúvida do Armando no piloto: quem monta um chamado com detalhes e prints precisa ver onde cada print está no texto. Antes, a caixa de mensagem mostrava só a marca `[print-…]` e a miniatura embaixo.

- Cada campo de mensagem com prints (novo chamado, resposta do cliente, ação da equipe) ganha um editor (`montarEditor()` em `helpdesk.js`) que mostra o print colado no ponto do texto. Clicar no print o seleciona; Delete retira.
- **O servidor não mudou.** O campo de texto original continua no formulário, escondido, e é o que vai no envio: o editor grava nele o texto com a marca `[print-…png]` no lugar de cada imagem, como antes. O que a tela grava no campo (rascunho salvo por ticket, limpeza depois do envio, redesenho da tela do ticket) aparece no editor.
- Só texto puro entra: colar texto com formatação (Word, e-mail, página) entra como texto, e Ctrl+B, Ctrl+I e Ctrl+U não fazem nada. Arrastar uma imagem para a caixa funciona como colar.
- Rascunho guardado com print e reaberto depois de recarregar a página mostra a marca como texto, porque a imagem colada só fica na memória da página (comportamento de antes).
- Teste: página de teste no Edge em modo headless, com o `helpdesk.js` real (colar imagem e texto, retirar o print, rascunho, limpeza, campo obrigatório).

## "Ticket", etiquetas em cópia e cópia automática da empresa (18/12/2026, sugestões do Armando)

- **Ticket:** todo texto que o usuário vê diz "ticket" no lugar de "chamado". Nomes internos (tabelas, arquivos, endereço de resposta `chamado-N-…@`) não mudam. "Chamado TOTVS" continua.
- **Em cópia com etiquetas:** o campo (data-emails, em `helpdesk.js`) transforma cada e-mail em etiqueta com ×. Enter, vírgula, ponto e vírgula, espaço, Tab ou sair do campo confirmam; colar uma lista, inclusive "Nome <email>", separa os endereços. Inválido fica em vermelho, com aviso, e o servidor também recusa. O campo original continua guardando a lista separada por vírgula, então o servidor não mudou. Na abertura pela equipe, a etiqueta de quem é cadastrado mostra "Nome <e-mail>".
- **Sempre em cópia na empresa:** coluna `empresas.emails_copia` (migração 012), em Cadastros › Empresas. Na abertura de qualquer ticket da empresa (portal ou equipe), esses e-mails entram nas cópias do ticket, fora do limite de 10 digitados, menos o próprio solicitante. Sem a migração, a abertura segue normal, sem a cópia automática.
