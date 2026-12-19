# Backlog do Ecossistema Newsiga

Lista única de tudo o que falta fazer. Substitui o backlog da nota do cofre *Helpdesk próprio (substituir Movidesk)* e as seções "Fases" e "Em aberto" de `docs/helpdesk.md` (15/12/2026). A página de acompanhamento do projeto é gerada a partir deste arquivo.

## Como ler

- **ID:** número fixo de cada item, para citar em conversa, commit e na página ("fazer o HD-13"). Nunca é reaproveitado nem renumerado. `HD-` é do helpdesk; `ECO-` é dos outros sistemas ou do ecossistema como um todo. HD-01 a HD-12 são os itens "Até a produção" do cofre, com a numeração original; a lista "Depois da produção" do cofre começa no HD-20, na mesma ordem.
- **Marco:** até quando o item precisa estar pronto.
  - **Go-live:** até 31/12/2026. Sem ele, a operação não vira em 01/01/2027.
  - **1º fechamento:** até 31/01/2027. Sem ele, a fatura dos clientes ou o pagamento dos consultores de janeiro saem errados (o fechamento roda em 01/02).
  - **Roadmap:** fevereiro a 13/06/2027, na ordem do `README.md`.
  - **Ideia:** aprovada, sem data.
- **Status:** A fazer, Em andamento, Aguardando Felipe, Feito.
- **Esforço:** P (pequeno), M (médio), G (grande).
- Item novo só entra com a aprovação do Felipe, registrada em `decisoes.md`. Item concluído fica na lista, como Feito.

## Go-live (até 31/12/2026)

| ID | Item | Sistema | Status | Esforço | Depende de |
|---|---|---|---|---|---|
| HD-13 | **Aviso por e-mail ao responsável** quando o cliente responde (portal, e-mail ou Não concordo). Sem responsável, vai para os administradores. No ar e testado na homologação em 15/12/2026: resposta pelo portal, resposta por e-mail (remetente em cópia) e Não concordo pelo link do e-mail. | Helpdesk | Feito | P | — |
| HD-36 | **Aviso de chamado novo** (pedido do Felipe em 18/12/2026, no piloto de teste: só soube do chamado do Cleiton porque ele avisou). Para toda a equipe, nas telas: som próprio (três notas, diferente do "ding-dong" da resposta), aviso flutuante, selo laranja no menu Tickets, número no título da aba e pop-up do Windows quando o helpdesk está fora de foco (também para a resposta do cliente), enquanto o chamado estiver Novo e sem responsável. E-mail só para os administradores (parâmetro `email_chamado_novo`), para os consultores não passarem a ignorar os e-mails. Migração 010 rodada pelo Felipe na homologação e na produção em 18/12/2026; publicado em 18/12 e testado na produção (som, pop-up e e-mail ao administrador). | Helpdesk | Feito | P | — |
| HD-37 | **Editor de mensagem com o print no meio do texto** enquanto se escreve, como no Gmail (dúvida do Armando no piloto de teste; antecipado para o go-live pelo Felipe em 18/12/2026). Vale no novo chamado, na resposta do cliente e na ação da equipe. O servidor não mudou: o editor grava no campo de texto original a mesma marca `[print-…]` de antes, e só texto puro entra (colar com formatação vira texto). Testado no Edge em 18/12/2026 (18 verificações: colar imagem e texto, retirar o print, rascunho, limpeza depois do envio, campo obrigatório). | Helpdesk | Feito | M | — |
| HD-05 | **Tipo de hora automático** pela data e horário do apontamento, com a grade do Movidesk (`docs/helpdesk.md`, "Grade de horários"). O consultor não altera o tipo; apontamento que cruza o limite de uma faixa é dividido; Hora Normal é o horário fora das outras grades; feriados ficam de fora. Grade cadastrável na tela de tipos de hora. Necessário para os contratos com valor de hora diferente (Fiabesa e PE Química). Regras definidas em 15/12/2026. Ficam Horário Comercial, Sábados, Domingos e Feriados e Hora Normal; Hora Extra não é cadastrada. Código pronto em 15/12/2026: migração 007 (grade nos tipos de hora), divisão automática ao gravar, prévia na tela do chamado e grade editável em Cadastros › Tipos de hora. No ar e testado pelo Felipe em 15/12/2026. | Helpdesk | Feito | M | — |
| HD-16 | **Ambiente de homologação separado:** segundo banco e segundo endereço, para testar sem mexer na produção. O banco atual (`hgnew010_helpdesk`) vira o de produção. No ar em 15/12/2026: `helpdesk-hml.newsiga.com.br`, clone em `~/repos/gestao-hml`, banco `hgnew010_helpdesk_hml` e anexos próprios, com cópia da produção (`docs/helpdesk.md`, "Ambiente de homologação"). | Helpdesk | Feito | M | Felipe cria o banco e o subdomínio no cPanel |
| HD-04 | **Cadastros completos:** todas as empresas e usuários dos clientes (com perfil de gestão onde couber), departamentos, consultores (com o vínculo do fornecedor no CRM) e a lista definitiva de serviços, categorias e tipos de hora. Tipos de hora com os nomes exatos do Movidesk (lista em `docs/helpdesk.md`); serviços e categorias à mão, sem importar (15/12/2026). Perfil de gestão: o Felipe marca à mão se não vier do Movidesk. Em 16/12: serviços, categorias e tipos de hora conferidos contra os chamados de 12 meses, completos (Boletos e Aquisição de Módulos ficam de fora). Clientes ativos sem organização no Movidesk entram pela empresa do domínio do e-mail (41 pessoas, sem departamento); bv.com.br, cplug, fdsolucoes, severifreitas, gmail e sem e-mail ficam de fora.  Departamentos da Noronha e da PQ preenchidos pelo Felipe em 16/12/2026.| Helpdesk | Em andamento | Feito | Felipe (cadastros); HD-03 traz parte das pessoas |
| HD-03 | **Migração dos chamados abertos do Movidesk** (obrigatório antes do go-live), com ações, anexos e apontamentos, mantendo o número do Movidesk. Script `helpdesk/migrar-movidesk.php` pronto. Ensaio geral na homologação em 16/12/2026, duas vezes (o 2º com as regras novas de imagem e de clientes pelo domínio): 90 chamados, 299 ações, 140 apontamentos, 80 anexos, 75 imagens, sem erros, amostra aprovada pelo Felipe. Falta só a importação definitiva na virada, depois de zerar os chamados de validação da produção. Sem duplicar: se preciso, zerar o helpdesk antes. O histórico dos chamados encerrados passou para o HD-14 (15/12/2026). | Helpdesk | Em andamento | G | HD-04; congelamento do Movidesk na virada (`go-live.md`) |
| HD-07 | **Virada para `suporte.newsiga.com.br` em 01/01/2027** (passo a passo em `docs/helpdesk.md`): DNS, Distribuição de e-mail no cPanel, Inbound do Postmark, `BASE_URL` e `EMAIL_DOMINIO_RESPOSTA`. O cron `wget https://suporte.newsiga.com.br/cron/index` era o agendador de um Perfex CRM de teste de 2023, sem uso desde então; removido em 15/12/2026, com cópia (`legado-servidor.md`). | Helpdesk | A fazer | M | Felipe no Cloudflare, cPanel e Postmark |
| HD-06 | **Acesso dos clientes, um a um:** **Próxima atividade.** Sem envio em massa (decisão do Felipe, 16/12/2026): em Cadastros › Usuários clientes, botão **Enviar acesso** em cada pessoa, o que serve também para revisar quem tem acesso. Filtro "Só quem abriu chamado nos últimos 6 meses" (65 pessoas no Movidesk desde junho/2026; coluna `ultimo_chamado_em`, migração 009, preenchida por `migrar-movidesk.php --ultimos-chamados`). E-mail de primeiro acesso explica a troca do Movidesk, sem imagem de logotipo (o cabeçalho é texto). Roteiro em `virada.md`. | Helpdesk | A fazer | Em andamento | HD-04, HD-07 |
| HD-01 | **Piloto na Becker:** cadastrar Fernando Lins, Rodrigo Feitosa e os usuários do TI (Fernando Serejo já está), mandar o onboarding e passar `EMAIL_MODO` para `'producao'` no dia. As outras áreas da Becker seguem no Movidesk até a virada. O contrato da Becker é de valor fixo. | Helpdesk | Aguardando Felipe | P | Data do piloto |
| HD-09 | **Testar resposta pelo Outlook** (pedir a alguém do piloto). Testar de novo a resposta pelo Gmail: o banco foi zerado em 13/12. Testado na produção: Outlook em 18/12/2026 (#9947) e Gmail com print em 19/12/2026 (#9950). | Helpdesk | Feito | P | HD-01 |
| HD-08 | **Criar `atendimento@newsiga.com.br`** como redirecionamento para a equipe: é o remetente dos e-mails, e algum cliente pode escrever direto para ele. Criado pelo Felipe em 15/12/2026. | E-mail | Feito | P | — |
| HD-10 | **Conferir o backup** do banco `hgnew010_helpdesk` e da pasta `~/helpdesk-anexos`, com um teste de restauração. Backup diário às 3h no ar desde 16/12 (`ops/backup-diario.php`, docs/ecossistema/backup.md). Teste de restauração feito em 16/12: backup da produção restaurado na homologação em segundos, 22 tabelas iguais e 77 arquivos de anexo. | Helpdesk | Feito | P | — |
| HD-12 | **Monitoramento automático:** e-mail ao Felipe se o envio de e-mails falhar (fila com erro), se um cron parar de rodar ou se o site sair do ar. Problema precisa aparecer antes de o cliente reclamar. No ar desde 16/12 (`ops/monitor.php` a cada 15 min, docs/ecossistema/monitoramento.md); alerta testado em 16/12 (problema e resolvido chegaram). Monitor externo (UptimeRobot, plano gratuito, de 5 em 5 min) criado pelo Felipe em 16/12 para helpdesk, CRM, site, portal, cPanel e e-mail. | Helpdesk | Feito | M | — |
| ECO-12 | **DMARC** do `newsiga.com.br` (registro `_dmarc` no Cloudflare). Hoje não existe; ajuda o onboarding em massa a não cair em spam. Criado pelo Felipe em 15/12/2026 pelo DMARC Management do Cloudflare, com `p=none` (só observa) e relatórios no painel do Cloudflare. Endurecer a política depois do desligamento do Movidesk. | E-mail | Feito | P | — |
| HD-35 | **Retirar a opção "Cobrar do cliente"** do chamado: todo atendimento é cobrado; o que muda é o contrato (valor fixo ou hora aberta), que fica no CRM. Retirada em 15/12/2026 da tela do chamado, da tela Horas e da planilha; a coluna ficou no banco, sem uso. | Helpdesk | Feito | P | — |

## 1º fechamento (até 31/01/2027)

| ID | Item | Sistema | Status | Esforço | Depende de |
|---|---|---|---|---|---|
| HD-02 | **CRM lendo os apontamentos do helpdesk** no fechamento de receita e no de consultores, a partir da competência 01/2027 (até 12/2026, Movidesk). Consulta só de leitura `helpdesk/horas-crm.php` (com chave) e `crm/helpdesk-client.php`. Vínculos por id gravados em 17/12/2026 (9 empresas, 5 consultores). Taxas nos contratos do CRM; todas as horas da PE Química contam. Falta: chave nos configs, teste com as horas do piloto e simulação de janeiro (ECO-02). | CRM + Helpdesk | A fazer | Em andamento | HD-05 |
| ECO-03 | **Proteger o fechamento automático de 01/02/2027:** o cron do dia 1 roda `crm/fechar-competencia.php` lendo o Movidesk, que estará sem as horas de janeiro. Antes de 01/02, ou o HD-02 está no ar, ou o cron é desligado e o fechamento sai à mão. | CRM | A fazer | P | HD-02 |
| ECO-02 | **Teste da regressão financeira:** recalcular meses já faturados com os dados migrados do Movidesk e comparar com as faturas e os pagamentos emitidos. A diferença precisa ser zero ou explicada. Vira teste automático do cálculo. | CRM + Helpdesk | A fazer | M | HD-02, HD-14 |
| HD-15 | **Consumo de horas no portal do helpdesk** para Fiabesa e PE Química, no lugar da Área do Cliente (portal único, 15/12/2026). A partir de janeiro, a Área do Cliente mostra consumo zerado porque lê o Movidesk. Incorpora a sugestão "saldo da franquia no portal" (HD-27). | Helpdesk | A fazer | M | HD-02 (regras de contrato) |
| HD-14 | **Histórico completo do Movidesk:** chamados encerrados com ações, anexos e apontamentos, e conferência das horas por empresa e por mês dos últimos 12 meses. Antes, levantar quais relatórios dependem dos chamados encerrados (ex.: relatório da Noronha); se o histórico não vier inteiro, dar uma solução para eles. | Helpdesk | A fazer | G | HD-03 |
| HD-11 | **Desligar a Área do Cliente** depois do HD-15 (decisão de 15/12/2026: portal único). | Área do Cliente | A fazer | P | HD-15 |

## Roadmap (fevereiro a 13/06/2027)

| ID | Item | Sistema | Status | Esforço | Mês |
|---|---|---|---|---|---|
| ECO-01 | **Cadastro único de clientes:** a empresa do helpdesk nasce do cliente do CRM (como o ASAAS já nasce), sem cadastro duplicado. | CRM + Helpdesk | A fazer | M | Fevereiro |
| ECO-07 | **Gestão de projetos** com participação do cliente: escopo, etapas, atividades, Gantt, responsáveis, pendências, entregas, aprovações, horas previstas e realizadas (no mesmo apontamento do helpdesk), rentabilidade. Substitui o ClickUp. Onde fica (helpdesk ou CRM) é decisão a tomar no levantamento. | Novo | A fazer | G | Fevereiro (2ª quinzena) a março |
| ECO-08 | **Gestão de contratos:** vigência, renovação, reajuste, saldos, alertas, histórico e documentos, partindo do que o CRM já tem (5 modelos de contrato). Nenhuma regra comercial nova sem aprovação. | CRM | A fazer | M | Março |
| ECO-09 | **Indicadores centralizados** no CRM: chamados, horas, faturamento, rentabilidade por cliente e por projeto. Aproveita o painel do CRM, o conector MCP e o painel do helpdesk. Inclui os indicadores do admin do HD-26. | CRM | A fazer | M | Março |
| HD-20 | **Acesso remoto** integrado ao helpdesk com RustDesk, no lugar de AnyDesk e TeamViewer (análise em `README.md`). Precisa de um VPS. | Helpdesk | A fazer | G | Março |
| ECO-04 | **Testes automatizados** das regras de status, apontamento, e-mail e cálculo, rodando antes de cada deploy. | Todos | A fazer | M | Fevereiro a março |
| ECO-05 | **MFA** (segundo fator) no login do CRM e dos administradores do helpdesk. | CRM + Helpdesk | A fazer | M | Março |
| ECO-06 | **Backup automatizado com teste de restauração** de todos os sistemas (CRM, helpdesk, anexos), guardado fora da Hostgator. | Todos | A fazer | M | Fevereiro |
| ECO-10 | **Financeiro:** mapear o que o ASAAS faz para a Newsiga (cobrança, Pix, boleto, NFS-e), custos, alternativas e requisitos fiscais, validados com a contabilidade. Inclui a pendência do webhook das faturas mensais (`docs/pendencias-painel-crm.md`). O ASAAS só sai depois da validação técnica, financeira e contábil. | CRM | A fazer | G | Abril a maio |
| ECO-11 | **Login único** entre os sistemas (avaliar). | Todos | A fazer | M | Avaliar em junho |
| ECO-13 | **Consolidação:** revisão de segurança, permissões, LGPD, desempenho e recuperação de desastre. | Todos | A fazer | M | 01 a 13/06 |
| HD-34 | **Unificar Hora Normal e Horário Comercial** num tipo só (decisão de 15/12/2026: falam da mesma coisa). Ajustar a grade, os contratos da Fiabesa e da PE Química no CRM e os apontamentos já gravados, sem mudar o valor de nenhuma fatura já emitida. | Helpdesk + CRM | A fazer | P | Depois do HD-02 e do HD-14 |
| HD-33 | **Desligar o Movidesk:** remover os clientes de API do CRM e da Área do Cliente e cancelar a assinatura. Só depois do HD-14 e do primeiro fechamento sem ele (licença prevista até agosto/2027). | Todos | A fazer | P | Depois de fevereiro |

## Ideias aprovadas (sem data)

Sugestões aprovadas pelo Felipe em 13/12/2026, na ordem de valor que ele deu.

| ID | Item | Sistema |
|---|---|---|
| HD-21 | **Relatório mensal automático para o gestor do cliente:** no dia 1, e-mail com o resumo do mês anterior (chamados abertos e resolvidos, horas por tipo, consumo da franquia), no modelo Resumo e Detalhado do relatório da Noronha. | Helpdesk |
| HD-22 | **Pesquisa de satisfação:** nota de 1 a 5 com um clique no "Concordo", comentário opcional, painel do admin com média por consultor e por cliente. | Helpdesk |
| HD-23 | **Número do chamado TOTVS** (visível ao cliente) em "Aguardando » Chamado TOTVS" e lembrete ao consultor se a TOTVS ficar X dias sem retorno. | Helpdesk |
| HD-24 | **Respostas prontas** para o consultor inserir com um clique. | Helpdesk |
| HD-25 | **Busca no conteúdo dos chamados**, para achar como um erro foi resolvido em outro cliente. | Helpdesk |
| HD-26 | **Indicadores para o admin:** tempo até a primeira resposta e até resolver, reaberturas, volume por cliente e por consultor. Ver ECO-09. | Helpdesk |
| HD-27 | ~~Saldo da franquia no portal para o gestor do cliente.~~ Incorporado ao HD-15 (15/12/2026). | Helpdesk |
| HD-28 | **Perguntas frequentes:** chamado resolvido vira artigo; o portal sugere artigos parecidos ao digitar o assunto. | Helpdesk |
| HD-29 | **Leitura dos avisos no banco**, por usuário (hoje fica no navegador), e a equipe vê quem leu. | Helpdesk |
| HD-30 | **Gamificação do ranking:** bonificação para o primeiro colocado. | Helpdesk |
| HD-31 | **Anexos acima de 20 MB** na nuvem (recomendação: Cloudflare R2). | Helpdesk |
| HD-32 | **Limpeza do corpo dos e-mails** com mais de 12 meses, se o banco crescer. | Helpdesk |

## Feito

| ID | Item | Quando |
|---|---|---|
| — | MVP do helpdesk, fases 1 a 3 (chamados, horas, status, e-mail), em homologação. Detalhes em `historico-helpdesk.md`. | 11 a 13/12/2026 |
| — | Postmark: conta Pro aprovada, domínio autenticado, recebimento por MX e webhook, modo teste. Validado em 15/12/2026: 11 e-mails enviados sem erro. | 13/12/2026 |
| — | Limite de upload de 20 MB conferido no servidor (PHP aceita 64 MB; `.user.ini` do helpdesk define 21 MB). | 15/12/2026 |
| — | Documentação unificada no repositório e backlog único. | 15/12/2026 |
| — | **Ajustes no apontamento:** botão 🕒 grava a hora atual num clique e "Status depois" sem repetir o status atual. | 15/12/2026 |
| — | **Limpeza do servidor:** Perfex de teste (dono do cron antigo de `suporte`, com dois arquivos maliciosos), helpdesk Laravel de teste, cópia antiga da Área do Cliente e pasta antiga do CRM, todos com cópia guardada no Drive. Ver `legado-servidor.md`. | 15/12/2026 |
| — | **Sugestões do Fernando:** limite do anexo avisado na escolha do arquivo, cards "Abertos há 15+ dias" e "Resolvem sozinhos amanhã" batendo com a lista, e "Incluir em cópia uma pessoa da empresa" no novo chamado. | 16/12/2026 |
| — | **Enviar num clique só:** com o Fim em branco, o Enviar grava a hora atual e envia (como no Movidesk). | 16/12/2026 |
| — | **Assinatura do consultor:** colada do e-mail, formatada, com "Incluir assinatura" na resposta pública; vai no portal e no e-mail (migração 008). | 16/12/2026 |
| — | **Lateral parada na rolagem** na tela do chamado (equipe e cliente). | 16/12/2026 |
| — | **Usuários clientes agrupados por empresa** em Cadastros, com busca; resposta por e-mail de quem não tem cadastro mostra o e-mail do remetente (antes, "Sistema"). | 16/12/2026 |
| — | **Firewall da hospedagem:** formulários com SQL, código HTML ou barra vertical eram recusados (erro 406); agora todas as telas mandam os textos codificados. | 16/12/2026 |
| — | **Migração ajustada:** imagens no tamanho do Movidesk, prints pequenos de planilha preservados e 41 clientes sem organização no Movidesk ligados pela empresa do domínio do e-mail. | 16/12/2026 |
| — | **Lista de tickets ordena pelas colunas:** o campo Ordem saiu; cada coluna tem seta, um clique ordena e outro inverte. | 16/12/2026 |
| — | **Assinaturas dos consultores na produção:** as 6 assinaturas cadastradas na homologação foram copiadas para a produção. | 16/12/2026 |
| — | **Vários anexos escolhidos aos poucos** (Armando, piloto de teste): cada clique em Anexar soma arquivos à lista, em vez de trocar a escolha anterior; cada arquivo aparece com o tamanho e um × para retirar. Vale no novo chamado, na resposta do cliente e na ação da equipe. | 18/12/2026 |
| — | **Aviso embaixo dos prints colados** (dúvida do Armando, piloto de teste). Substituído no mesmo dia pelo editor com o print no meio do texto (HD-37). | 18/12/2026 |
| — | **Assinatura sem quebra no ticket:** "newsiga" saía partido em "newsig / a" na tela, porque a assinatura herdava a quebra de palavra do texto da ação; no e-mail estava certa. Vale também para os tickets já respondidos. | 18/12/2026 |
| — | **Modo teste sem desviar o e-mail inteiro:** quem não está em `email_teste_liberados` só fica de fora; o solicitante e as cópias liberadas recebem (Armando não recebeu os e-mails do #9949 porque o tibecker@ em cópia não estava na lista). | 18/12/2026 |
| — | **"Ticket" no lugar de "chamado"** em todos os textos que o usuário vê (e-mails, telas, mensagens, Como usar), como o sistema já chamava na tela do ticket (sugestão do Armando). "Chamado TOTVS" continua, por ser o chamado aberto na TOTVS. | 18/12/2026 |
| — | **Em cópia com etiquetas, como no Movidesk:** cada e-mail vira uma etiqueta com × para retirar, conferida na hora; e-mail inválido fica em vermelho com aviso. Vale no novo ticket e em "Incluir ou retirar" do ticket (sugestão do Armando). | 18/12/2026 |
| — | **Sempre em cópia na empresa:** e-mails cadastrados na empresa (ex.: o TI do cliente) entram em cópia em todo ticket novo dela. Precisa da migração 012 (sugestão do Armando). | 18/12/2026 |
| — | **Resposta por e-mail sem quebra no meio da frase:** o Gmail quebra as linhas longas perto de 78 colunas; o recebimento compara com o HTML do e-mail e junta só essas, sem mexer nas quebras feitas pela pessoa. Vale para as respostas novas. | 19/12/2026 |

Item da lista antiga que mudou de lugar: o **aviso por e-mail ao responsável**, que estava em "Depois da produção", virou o HD-13 (Go-live) em 15/12/2026.
