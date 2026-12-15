# Histórico do Helpdesk (11 a 13/12/2026)

Registro cronológico de como o helpdesk foi concebido e construído: proposta, decisões, testes e ajustes, com os commits. Veio da nota do cofre do Felipe *Helpdesk próprio (substituir Movidesk)* em 15/12/2026, quando a documentação foi unificada no repositório. O texto foi mantido como estava; algumas regras daqui foram mudadas depois, e **o que vale hoje está em `docs/helpdesk.md`** (especificação) e em `decisoes.md`.

Decisões a partir de 15/12/2026 ficam em `decisoes.md`, e não aqui.

## Por que é viável

- **Custo atual:** cerca de R$ 800,00 por mês (valor aproximado, informado pelo Felipe), ou uns R$ 9.600,00 por ano.
- **Uso real do Movidesk:** o cliente abre chamado só pelo portal do Movidesk; os chamados têm ações públicas e internas; os consultores apontam horas; o Movidesk calcula o consumo dos contratos de horas e manda e-mail a cada interação.
- **Não usamos:** SLA, base de conhecimento, pesquisa de satisfação, abertura por e-mail ou WhatsApp.
- **Mas o cliente responde pelo e-mail:** ele abre só pelo portal, porém responde às interações direto do e-mail de notificação. Isso é requisito do MVP (ver "Respostas por e-mail").
- **O que já existe:** login de cliente, perfis, abertura de chamado e exibição das ações públicas (Área do Cliente); regras de consumo, inclusive a taxa diferenciada por tipo de hora; contratos, fechamento mensal com ASAAS e fechamento dos consultores (CRM).

## O que ganhamos

- Cadastro único: cliente, contrato e consultor deixam de ser ligados pelo nome (hoje, renomear no Movidesk quebra o vínculo; ver Integração Movidesk).
- Contratos do nosso jeito: mensalidade fixa com limite de horas de desenvolvimento e as regras por cliente que hoje ficam fixas no `portal-data.php`.
- Sem o limite de requisições da API (pausa de 6 s) e sem o cache.
- Histórico de chamados consultável direto no banco, para diagnóstico e para a Base Técnica.

## Escopo do MVP

**Cliente (portal):**
- Abrir chamado com serviço, categoria, assunto, mensagem, anexos e pessoas em cópia (como no manual de onboarding).
- Painel com contadores: pendentes (novos, em atendimento, parados) e abertos hoje.
- Listas: pendentes, encerrados, resolvidos aguardando minha aprovação e todos.
- Responder pelo portal e concordar ou não com a resolução.
- Ver consumo de horas do contrato (já existe).

**Consultor (novo perfil interno):**
- Fila de chamados com filtros por cliente, status, responsável e área.
- Assumir, transferir, mudar status e responder (ação pública ou interna).
- Apontar horas na ação: data, início e fim (ou duração) e tipo de hora.

**Administrador:**
- Marcar chamado como "não cobrar do cliente" (acordo comercial): as horas continuam pagando o consultor, como hoje.
- Cadastros de categorias, tipos de hora e áreas de atendimento.

## Fluxo de status e e-mails

Regras atuais do Movidesk, descritas pelo Felipe em 11/12/2026 e no manual de abertura de chamados enviado aos clientes no onboarding. O sistema novo deve reproduzi-las.

| Evento | Status depois | E-mail para o cliente |
|---|---|---|
| Cliente abre o chamado no portal | Novo | Confirmação de que o chamado foi registrado |
| Newsiga classifica e atribui a um consultor | Em atendimento | Nome do consultor que vai atender |
| Consultor registra ação pública | Aguardando retorno do cliente | Texto da ação, com anexos e imagens no corpo do e-mail |
| Cliente responde (e-mail ou portal) | Em atendimento | (a resposta fica gravada no chamado) |
| 5 dias corridos em "Aguardando retorno" sem resposta | Resolvido (automático), com histórico "Encerrado por falta de interação" | Nenhum |
| Consultor marca Resolvido | Resolvido | Aviso com os botões **Concordo** / **Não concordo** |
| Cliente clica em "Não concordo" | Em atendimento | Volta para o consultor |
| 5 dias em Resolvido | Fechado (automático) | Nenhum |
| Cliente responde a chamado Resolvido | Em atendimento (reabre) | (a resposta fica gravada) |
| Cliente responde a chamado Fechado | Não muda | A resposta **não** é gravada |

- Os e-mails vão para o solicitante e para as pessoas em cópia.
- Os links Concordo / Não concordo funcionam sem login, com um código de uso único por chamado.
- Melhoria sugerida: quando a resposta chega num chamado Fechado, mandar um aviso automático ("este chamado foi encerrado, abra um novo pelo portal") em vez de descartar em silêncio.

## Respostas por e-mail

É a parte mais delicada do projeto. Como deve funcionar:

1. **Identificar o chamado.** Cada notificação sai com um endereço de resposta exclusivo do chamado, com um código que não dá para adivinhar (ex.: `chamado-1234-x7k9q@suporte.newsiga.com.br`), e o número no assunto (`[#1234]`) como reserva.
2. **Receber.** O Postmark recebe a resposta e a repassa ao sistema por webhook (inbound). É mais confiável que ler uma caixa por IMAP num cron.
3. **Validar o remetente.** Só entra a resposta do solicitante, de quem está em cópia ou de usuário da mesma empresa. Remetente desconhecido vai para uma fila de revisão, não para o chamado.
4. **Limpar o texto.** O Postmark já entrega a resposta sem o histórico citado (campo `StrippedTextReply`). O e-mail original completo fica guardado para consulta.
5. **Anexos e imagens** da resposta entram como anexos da ação.
6. **Evitar loop.** Ignorar respostas automáticas (cabeçalho `Auto-Submitted`, "fora do escritório") e e-mails do próprio sistema.
7. **Status:** segue a tabela do fluxo acima (Resolvido reabre; Fechado não grava).

Os consultores também podem responder por e-mail, mas no MVP isso é opcional: o apontamento de horas exige a tela.

## Modelo de dados (rascunho)

| Tabela | Campos principais |
|---|---|
| `chamados` | `id`, `empresa_id`, `departamento_id`, `solicitante_id`, `contrato_id`, `assunto`, `servico_id`, `categoria_id`, `area_id`, `urgencia`, `status`, `responsavel_id`, `cobrar_cliente`, `token_resposta`, `criado_em`, `atualizado_em`, `aguardando_desde`, `resolvido_em`, `fechado_em`, `movidesk_id` (chamados migrados) |
| `chamado_copias` | `chamado_id`, `email` (pessoas em cópia) |
| `chamado_historico` | `id`, `chamado_id`, `status_anterior`, `status_novo`, `autor` (usuário ou `sistema`), `motivo`, `criado_em` |
| `aprovacoes_resolucao` | `id`, `chamado_id`, `token`, `resposta` (`concordo`/`nao_concordo`), `respondido_em` |
| `chamado_acoes` | `id`, `chamado_id`, `autor_id`, `publica`, `texto_html`, `origem` (`portal`/`email`), `email_original`, `criado_em` |
| `emails_recebidos` | `id`, `remetente`, `destinatario`, `assunto`, `conteudo_bruto`, `chamado_id`, `status` (`processado`/`em_revisao`/`descartado`), `recebido_em` |
| `anexos` | `id`, `acao_id`, `nome`, `caminho`, `mime`, `tamanho` |
| `apontamentos` | `id`, `chamado_id`, `acao_id`, `consultor_id`, `data`, `inicio`, `fim`, `minutos`, `tipo_hora_id` |
| `tipos_hora` | `id`, `nome` (ligado à franquia e às taxas do contrato) |
| `departamentos` | `id`, `empresa_id`, `nome` (Noronha e Pernambuco Química) |
| `fila_email` | `id`, `chamado_id`, `destinatario`, `assunto`, `corpo`, `status`, `tentativas`, `enviado_em` |

**Status:** Novo, Em atendimento, Aguardando retorno do cliente, Resolvido, Fechado, Cancelado. Mapeiam no `baseStatus` do Movidesk (`New`, `InAttendance`, `Stopped`, `Resolved`, `Closed`, `Canceled`), o que facilita a migração.

**Rotinas automáticas (cron):** passar a Resolvido o chamado parado em "Aguardando retorno" além do prazo; passar a Fechado o Resolvido além do prazo; processar a fila de e-mail.

**Parâmetros** (configuráveis pelo administrador, como no Movidesk): `prazo_aguardando_dias` = 5 e `prazo_fechamento_dias` = 5, em dias corridos.

**Anexos:** no Movidesk ficam num storage da Amazon (S3), por isso os links das imagens expiram. No sistema novo, ficam numa pasta do servidor fora da área pública, servidos só para quem tem acesso ao chamado, com limite de tamanho e no backup.

## Decisões (Felipe, 11/12/2026)

1. **Contratos ficam no CRM**, e o helpdesk lê de lá. Falta definir se é banco único ou integração; a cópia `contracts` da Área do Cliente deixa de ser a referência.
2. **Serviço de e-mail dedicado**, à escolha do Claude: **Postmark**, plano Pro (o Basic não recebe e-mail). Faz envio e recebimento por webhook, entrega bem e já separa a resposta do histórico citado. Cerca de US$ 16,50 por mês para 10 mil e-mails (enviados + recebidos), segundo pesquisa de 11/12/2026: conferir em postmarkapp.com/pricing antes de contratar. Domínio autenticado (SPF, DKIM, DMARC) num subdomínio próprio, ex. `suporte.newsiga.com.br`.
3. **Migrar todo o histórico** de chamados, com ações e anexos. Só flexibilizar se a complexidade justificar. A API do Movidesk permite exportar, e o download de anexos antigos por `storage/download` já foi validado (chamado 9900).
4. **Resposta em chamado Fechado** não é gravada nem muda o status (mesma regra do Movidesk).

5. **"Não concordo"** devolve o chamado ao consultor como Em atendimento.
6. **Resolvido → Fechado** após 5 dias, como parâmetro configurável.
7. **Resolvido automático** (sem interação) não manda e-mail: grava no histórico "Encerrado por falta de interação".
8. **Antes de desenvolver, fazer um mockup** das telas para dar clareza ao escopo. Primeira versão em 11/12/2026: [Mockup Helpdesk Newsiga](https://claude.ai/artifact/V74R5B8g821jaVtj6ve5Jt) (7 telas: painel, novo chamado e chamado do cliente; fila e atendimento do consultor; administração; e-mails).

## Ajustes do mockup (Felipe, 11/12/2026)

- **Portal do cliente sem consumo de horas.** O cliente não vê horas no painel; se um dia vier a ver, será em outra tela e com critérios.
- **Sem card de "resolvido por falta de interação"** no painel do cliente. Esse evento aparece no histórico do chamado, aberto por um botão **Detalhes**, que mostra as mudanças de status e de responsável (como no Movidesk).
- **Painel do consultor** no modelo do Movidesk: Meus tickets, Tickets da minha equipe e Tickets de todos os consultores, cada um com pendentes, novos, em atendimento, aguardando e abertos hoje. Sem "Vencimentos" (não usamos SLA).
- **Lista de tickets** com as colunas do Movidesk: número, assunto, aberto em, última ação, cliente, solicitante, serviço, responsável, urgência, status e justificativa (ex.: Aguardando » Retorno do cliente).
- Logo e cores serão trocados depois.
- Consequência no modelo de dados: consultor pertence a uma **equipe** (Fiscal, Gestão Pessoal…), e o responsável é registrado como equipe » consultor.

## Em aberto (11/12/2026)

Os dois itens foram resolvidos depois: o aviso de resposta em chamado Fechado foi feito na fase 3, e a grade de horário por tipo de hora entrou no backlog (ver "Backlog").

## Especificação técnica

Escrita em 11/12/2026 no repositório, depois do mockup aprovado: `gestao: docs/helpdesk.md`, `docs/helpdesk-schema.sql` e `docs/helpdesk-config.example.php`. Ainda não commitada. Propostas que dependem do Felipe:

- Módulo novo `helpdesk/` em `suporte.newsiga.com.br`, com banco próprio, no modelo de Obras. Ele absorve a Área do Cliente, que é desligada junto com o Movidesk.
- O CRM passa a ler os apontamentos do helpdesk no lugar do Movidesk, com vínculos por id em vez de nome.
- Os chamados mantêm o número do Movidesk, e os novos continuam a sequência.

**Decisões de 11/12/2026:** as três propostas acima foram aprovadas.
- O CRM continua lendo o Movidesk até o helpdesk ser homologado e entrar em produção.
- O endereço é `helpdesk.newsiga.com.br`; o DNS de e-mail fica para a virada de chave.
- A conta no Postmark só é criada na fase 3.
- O código fica no branch `helpdesk` do repositório `gestao`.

**Fase 1 escrita em 11/12/2026** (commit `f417b84`): login, cadastros, abertura de chamado, portal do cliente, painel, lista e atendimento da equipe, anexos. Sem PHP na máquina, a revisão foi só de sintaxe; o teste de verdade é na homologação. O passo a passo de instalação está em `docs/helpdesk.md`.

**Homologação no ar em 11/12/2026:** https://helpdesk.newsiga.com.br, com o banco `hgnew010_helpdesk`, o `config-helpdesk.php` no servidor e o admin do Felipe criado. A partir daqui o repositório `gestao` usa só o branch `main`.

**Teste da fase 1 (11/12/2026), retorno do Felipe:**
- Aprovados: a resposta do cliente volta o chamado para Em atendimento, Concordo e Não concordo funcionam, o botão Detalhes, os anexos nas duas pontas, os filtros e as abas.
- Regra corrigida: **quem muda o status é o consultor.** Atribuir não coloca o chamado em Em atendimento (ele continua Novo), e a ação pública não vai sozinha para Aguardando retorno ("estou analisando" não espera o cliente). Isso substitui as linhas "atribui → Em atendimento" e "ação pública → Aguardando" da tabela de fluxo acima.
- Acrescentados: botão Excluir nos cadastros e trava contra clique duplo, que tinha gerado uma empresa repetida.
- Commit `bc83d0b`.

**Ajustes de tela (11/12/2026), pedido do Felipe:**
- No painel, o quadro "abertos hoje" de cada card abre a lista filtrada pelo escopo do card (meus, minha equipe, todos).
- A tela do ticket da equipe foi refeita no modelo do Movidesk, para ficar mais profissional e fácil de ler:
  - Barra no topo com o caminho (cliente › solicitante › número) e o status, que se muda ali mesmo.
  - Classificação na lateral esquerda, com "Atribuir para mim".
  - Linha do tempo com avatar, ações numeradas e as mais recentes primeiro.
  - Filtros "Visualizar": ações públicas, internas e histórico de alterações.
- Commit `4735866`. A tela do cliente continua como estava. Felipe aprovou ("melhorou bastante").

**Fase 2 escrita em 12/12/2026** (commit `19e2659`), aguardando teste:
- **Apontamento de horas:** pode ser lançado junto com a ação, depois pelo relógio de uma ação, ou sem ação, pela lateral. Tem data, início, fim e tipo de hora. A lateral mostra as horas por consultor e o total.
- **Regras de proteção da fatura:**
  - Não aceita horário sobreposto do mesmo consultor, em nenhum chamado.
  - Não aceita data futura.
  - Só quem apontou, ou o admin, pode excluir. Não há edição: exclui e lança de novo.
  - Tudo fica no histórico do chamado.
- **Prazos automáticos (`cron-status.php`, de hora em hora):**
  - Aguardando há 5 dias vira Resolvido, com o registro "Encerrado por falta de interação" e sem e-mail.
  - Resolvido há 5 dias vira Fechado.
- **Para colocar no ar:**
  - Rodar a migração `docs/helpdesk-migracao-002.sql`.
  - Cadastrar os tipos de hora com o mesmo nome do Movidesk, porque o CRM usa esse nome na taxa por tipo de hora.
  - Configurar o Cron Job no cPanel.

**Teste da fase 2 (12/12/2026):** migração rodada, tipo de hora cadastrado e cron simulado sem pendências. O apontamento funcionou, inclusive o bloqueio de horário sobreposto e a exclusão com registro no histórico. Ajustes pedidos pelo Felipe (commit `388c7e7`):
- **Regra nova: classificação obrigatória.** A equipe só registra ação, apontamento ou mudança de status com serviço, categoria, urgência, equipe e responsável preenchidos. A exceção é Cancelar.
- Os erros aparecem dentro do formulário, e não no topo da página.
- O botão "Apontar horas sem ação" ficou visível no quadro Horas.
- A exclusão de apontamento aparece em vermelho no histórico.

**Decisões de 12/12/2026 (Felipe), commit `c8a380f`:**
- Depois de abrir um chamado, o sistema volta para a lista de tickets com o aviso "Chamado #N registrado", em vez de abrir o chamado.
- **Classificação no Enviar:** a classificação feita na lateral é salva junto com a ação e validada nesse momento. O consultor não precisa mais classificar, salvar e só depois responder.
- **Toda ação da equipe tem apontamento.** Os campos de hora fazem parte da resposta e são obrigatórios. O início vem com a hora em que o consultor abriu o ticket, e o fim fica em branco para ele preencher.
- **Não existe apontamento sem ação:** o cliente pode pedir o extrato do ticket, e cada hora precisa da ação que a justifica.
- A abertura de chamado em nome do cliente não pede apontamento.
- **Ticket travado** (commit `4528f05`): só Novo, Em atendimento e Aguardando aceitam ação, apontamento ou edição. Em Resolvido, Fechado e Cancelado a tela fica cinza. A resposta do cliente ou o "Não concordo" continuam reabrindo o chamado.
- Sai o botão Salvar classificação. O Enviar valida e grava a classificação, como faz com o horário.
- **Triagem:** para só atribuir, sem escrever uma ação, cada campo da lateral é salvo assim que muda.
- **Reabrir:** consultor e admin reabrem um chamado Resolvido pelo status do topo. Fechado e Cancelado ninguém reabre (regra do Movidesk).
- A informação comercial ("Cobrar do cliente") só aparece para o administrador.
- **Portal do cliente:**
  - Sai o Detalhes.
  - "Responder" vira "Mensagem", e o botão passa a ser "Enviar mensagem".
  - A ficha do chamado ficou mais legível.
  - O Voltar virou botão.
- **O histórico não registra classificação**, para não poluir.

**Painel novo e tema Newsiga (12/12/2026, commit `b45050b`):**
- **O problema que motivou:** consultores "abandonam" chamados antigos. O painel passou a ser centrado na **idade dos chamados**. A urgência ficou em segundo plano, porque a prioridade do cliente nem sempre é a nossa e a classificação nem sempre é confiável.
- **Contadores clicáveis:** em aberto, abertos há 30 dias ou mais (em vermelho), sem responsável, aguardando cliente, abertos hoje e resolvem sozinhos amanhã.
- **Chamados mais antigos:** abas "Meus" e "Todos", com dias aberto e dias parado.
- **Abertos por serviço:** com barras, ideia tirada de um painel de referência feito em outra IA.
- **Carga por consultor:** ordenada pelo chamado mais antigo de cada um.
- **Faixas de idade:** até 7 dias normal, 8 a 29 dias atenção, 30 dias ou mais crítico.
- **O que saiu:** o card "Tickets da minha equipe", porque cada consultor atende várias áreas.
- **Lista de tickets:** pode ser ordenada por mais antigos ou parados há mais tempo.
- **Tema:** as cores do site newsiga.com.br e a marca "newsiga".
- **Backup:** tag Git `helpdesk-antes-painel-novo`. O comando para voltar está em `docs/helpdesk.md`. Ele guarda status, apontamentos (inclusão e exclusão), cobrança do cliente e, na fase 3, os disparos de e-mail.

**Sem Equipe, departamento opcional (12/12/2026, commits `0c7e004` e `851a75d`):**
- **Equipe saiu do sistema.** Departamento, Equipe e Serviço estavam redundantes, e Equipe só repetia o Serviço: na Newsiga cada consultor atende várias áreas. O responsável é escolhido direto entre os consultores.
- **Classificação obrigatória:** serviço, categoria, urgência e responsável.
- **Serviço** é o módulo/área do Protheus e alimenta as barras do painel.
- **Departamento** (setor do usuário no cliente) ficou opcional, só para relatórios por setor.
- **No banco:** as tabelas e a coluna de equipe continuam guardadas, sem uso, para voltar sem migração se um dia houver times separados.
- **Topo:** "Helpdesk" em verde-limão, sem o "· Equipe".

**Ajustes de teste (12/12/2026, commit `1d36a48`):**
- **Portal do cliente:** os cards Pendentes, Abertos hoje e Aguardando aprovação abrem a lista correspondente. "Abertos hoje" mostra todos os status, inclusive cancelados.
- **Cadastros:** usuários separados em duas abas, "Usuários clientes" e "Equipe Newsiga".
- **Departamento:** sem o rótulo "opcional". Alguns clientes querem saber quais departamentos abrem chamados.
- **Status pelo topo com texto escrito:** o status vai para "Status depois" e é aplicado no Enviar, em vez de perguntar se é para mudar sem escrever ao cliente.

**Painel e abas de tickets (12/12/2026, commit `1d6f6bf`):**
- **Ordem dos cards:** Em aberto, Sem responsável, Aguardando cliente, Abertos hoje, Abertos há 15+ dias, Resolvem sozinhos amanhã.
- **Ordenação:** do mais novo para o mais antigo, porque a ordem inversa atrapalharia a dinâmica do dia. Os chamados com 15 dias ou mais ficam destacados: amarelo de 15 a 29 dias, vermelho a partir de 30.
- **Quadro "Chamados pendentes":** altura fixa, com rolagem.
- **Abas de tickets abertos**, como no Movidesk: cada ticket aberto vira uma aba abaixo do topo, e o texto da resposta em andamento não se perde ao trocar de aba.
- **Alerta "⚠ aberto há N dias"** (commit `cb0bd5a`): aparece a partir de 15 dias, nas linhas do painel e no título do ticket pendente, no modelo do painel de referência. Abaixo de 15 dias, nada aparece.
- **Mural de avisos** ficou abaixo de "Abertos por serviço".

**Idade, carga e prints (12/12/2026, commit `a7d5b15`):**
- **Alerta de idade** só para Novo e Em atendimento. Com o chamado aguardando o cliente, não faz sentido alertar: o alerta serve para o consultor e para mim acharmos chamados parados conosco.
- **Carga por consultor:** ordenada pela quantidade de pendentes.
- **Prints colados (Ctrl+V)** no corpo da mensagem, tanto da equipe quanto do cliente. A imagem aparece no meio do texto, como no e-mail.
- **Limite de anexo:** 20 MB por arquivo.

**Chamado TOTVS, Urgente, mural e acessos (12/12/2026, commit `e105b05`, migração 003):**
- **Status:** Novo, Em atendimento, Aguardando » Retorno do cliente, **Aguardando » Chamado TOTVS**, Resolvido, Cancelado. Fechado continua, mas é automático.
- **Chamado TOTVS:** não resolve sozinho pelo prazo, não muda com a resposta do cliente e não entra no alerta de idade.
- **Urgência:** Baixa, Média, Alta e **Urgente**.
- **Mural de avisos aos clientes:** fica em Cadastros (admin). O aviso pode ir para todos os clientes ou para uma empresa, com link e arquivo, e aparece no painel do cliente.
- **Mural da equipe = Acessos dos clientes**, por empresa:
  - senha e observações criptografadas no banco;
  - cada senha vista ou copiada fica registrada, com usuário, data e IP;
  - excluir e ver o registro de uso: só admin.
- **Anexos acima de 20 MB (nuvem):** ficam para depois da homologação. A opção recomendada é o Cloudflare R2.
- **Telas no modelo de referência (12/12/2026, commit `73539dd`):**
  - **Ticket:** cabeçalho com número, serviço, categoria e empresa; conversa à esquerda e lateral à direita. O Status saiu da barra do topo e virou o primeiro campo da lateral.
  - **Lista de tickets:** enxuta, com 6 colunas e o alerta de idade.
  - **Painel:** "Ranking da equipe" com pendentes, novo, em atendimento, atrasados e resolvidos no mês.
  - **Avisos do cliente:** viraram notificação discreta, com uma faixa e o botão Avisos.
  - **Correção:** o cadastro de acesso recarregava a página sem gravar.
- **Ranking da equipe por resolvidos no mês** (commit `79177d1`). Ele fica abaixo de "Abertos por serviço"; Acessos dos clientes e E-mails para revisão ficam lado a lado embaixo.
- **Futuro:** gamificação para motivar o fechamento de chamados.
- **Correção no `.gitignore`** (commit `2244b0a`): as linhas de `config-helpdesk.php` e `.claude/settings.local.json` estavam grudadas, e nenhum dos dois era ignorado. Nenhum dos dois chegou a ser versionado.

**Fase 3, e-mail (12/12/2026, commit `dfc63cb`, migração 004):** detalhes em `docs/helpdesk.md`, seção "E-mail (fase 3)".
- **E-mails:** chamado registrado, consultor responsável (sai 5 min depois; troca rápida cancela o anterior), interação (prints no corpo), resolução com Concordo / Não concordo sem login, aviso de chamado fechado, primeiro acesso e redefinição de senha.
- **Não sai e-mail:** ação interna, resolução e fechamento automáticos, cancelamento.
- **Resposta por e-mail** vira ação pública com anexos e reabre Aguardando » Retorno do cliente e Resolvido. Remetente sem acesso, chamado não identificado ou consultor respondendo por e-mail vão para a tela **E-mails › Para revisão** (admin).
- **Modo de envio:** desligado (padrão: os e-mails ficam só para conferência), teste (tudo vai para um único e-mail) e produção.
- **Histórico** do chamado registra cada e-mail enviado, não enviado ou com falha.
- **Login:** "Esqueci a senha" e botão "Enviar link de acesso" no cadastro de usuário.
- **Em aberto:** avisar o consultor quando o cliente responde (hoje não existe).
- **Correção** (commit `050cc5b`): a tela E-mails não carregava.
- **Visualizar e-mail no histórico do ticket** (commit `9681eab`), como no Movidesk: De, Data, Para, Assunto, Situação e a prévia. Para consultor, o código dos botões Concordo / Não concordo fica escondido. A tela E-mails continua para revisão, recebidos e os e-mails de senha e acesso (que não têm ticket).
- **Peso no banco** (commit `883c0ad`): e-mail recebido e já tratado deixa de guardar os anexos no banco (os arquivos já ficam na pasta). Estimativa: ~6 e-mails por chamado, ~10 KB cada; com 200 chamados/mês, ~150 MB/ano. Se crescer, limpeza do corpo dos e-mails com mais de 12 meses.
