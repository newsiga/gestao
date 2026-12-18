# Decisões do projeto

Registro das decisões do Felipe que valem hoje, por assunto, com a data. Quando uma decisão substitui outra, a antiga fica riscada com a referência da nova: nada é apagado. As regras de funcionamento do helpdesk que saíram dessas decisões estão em `docs/helpdesk.md`; o histórico de 11 a 13/12/2026, com os commits, está em `historico-helpdesk.md`.

**Regra do projeto (13/12/2026):** uma ideia nova não invalida uma decisão anterior. Se houver divergência, ela é apresentada ao Felipe e só muda com a aprovação dele, registrada aqui.

## Escopo e prazos

| Data | Decisão |
|---|---|
| 11/12/2026 | Construir um helpdesk próprio para substituir o Movidesk (custo de cerca de R$ 800,00 por mês). |
| 13/12/2026 | **Go-live em 01/01/2027**: a partir dessa data a Newsiga usa o sistema novo. |
| 13/12/2026 | Projeto estratégico **Ecossistema Newsiga**: até 13/06/2027, os principais sistemas da Newsiga integrados e funcionando (ver `README.md`). |
| 15/12/2026 | O Movidesk é essencial para a operação: o helpdesk precisa garantir que a operação não pare. |
| 15/12/2026 | A licença do Movidesk deve ficar ativa até agosto/2027 (estimativa do Felipe). |

## Papel de cada sistema

| Data | Decisão |
|---|---|
| 11/12/2026 | ~~O helpdesk absorve a Área do Cliente, que é desligada junto com o Movidesk.~~ Confirmado e ampliado em 15/12/2026 (linha abaixo). |
| 15/12/2026 | **Portal único: o portal do helpdesk.** A Área do Cliente foi feita para o que o Movidesk não fazia (acompanhar o consumo de horas). Essa função passa para o portal do helpdesk, e a Área do Cliente é desligada depois disso. |
| 11/12/2026 | Contratos ficam no CRM, e o helpdesk lê de lá. |
| 15/12/2026 | **Ecossistema integrado:** o cliente cadastrado no CRM é o mesmo que aparece no ASAAS e no helpdesk. O que puder ser centralizado em gestão, inclusive os indicadores, será centralizado. |
| 15/12/2026 | **Faturamento dos clientes e pagamento dos fornecedores (consultores) ficam no CRM.** O helpdesk passa a ser a fonte das horas que geram a fatura e o pagamento, como o Movidesk é hoje; o cálculo e a cobrança continuam no CRM, onde as regras já estão implementadas. (Confirmado pelo Felipe; substitui a frase anterior do mesmo dia, "o helpdesk passa a ser responsável pelo faturamento".) |
| 15/12/2026 | Estrutura da documentação aprovada: `docs/ecossistema/` para o projeto e `docs/helpdesk.md` para a especificação, com o repositório como fonte única. |

## Contratos e horas

| Data | Decisão |
|---|---|
| 15/12/2026 | Só **Fiabesa** e **Pernambuco Química** têm contrato de hora aberta. Mari Louças e Dragão passaram para valor fixo (o CRM já prevê). Quem não tem hora aberta não acompanha consumo. |
| 12/12/2026 | ~~Grade de horário por tipo de hora adiada; o consultor escolhe o tipo à mão.~~ Substituída em 15/12/2026. |
| 15/12/2026 | **Tipo de hora automático antes do go-live** (backlog HD-05). |
| 15/12/2026 | Grade do tipo de hora igual à do Movidesk (`docs/helpdesk.md`, "Grade de horários"). **O consultor não altera o tipo.** Apontamento que cruza o limite de uma faixa é **dividido**, e cada parte é cobrada pelo valor do seu tipo. **Feriados ficam de fora** (não há cadastro). |
| 15/12/2026 | **Por ora, Hora Normal e Horário Comercial ficam separados**, como no Movidesk. Mas não faz sentido ter os dois: falam da mesma coisa e **serão unificados** depois (HD-34), quando a migração e as regras de contrato no CRM não dependerem mais dos nomes do Movidesk. |
| 15/12/2026 | **Hora Extra não é cadastrada** no helpdesk (sem grade e sem uso de junho a dezembro/2026). |
| 15/12/2026 | Tipos de hora cadastrados à mão no helpdesk, com os nomes exatos do Movidesk (lista em `docs/helpdesk.md`, "Tipos de hora"). Serviços e categorias também à mão, sem importar do Movidesk. |
| 12/12/2026 | Toda ação da equipe tem apontamento; não existe apontamento sem ação. |
| 11/12/2026 | ~~"Cobrar do cliente = não" tira as horas da fatura, mas o consultor recebe igual.~~ Substituída em 15/12/2026. |

## Migração e virada

| Data | Decisão |
|---|---|
| 11/12/2026 | Migrar todo o histórico de chamados, com ações e anexos, mantendo os números do Movidesk. |
| 15/12/2026 | **Os chamados abertos do Movidesk são migrados antes do go-live.** |
| 15/12/2026 | Existem relatórios que dependem dos chamados fechados e resolvidos. Se o histórico não puder ser migrado inteiro, é preciso uma solução para esses relatórios. |
| 15/12/2026 | A migração não pode duplicar informação. Se for preciso, o helpdesk é zerado antes de importar. |
| 13/12/2026 | ~~Virada para `suporte.newsiga.com.br` junto com o desligamento do Movidesk.~~ Substituída em 15/12/2026. |
| 15/12/2026 | **Virada para `suporte.newsiga.com.br` em 01/01/2027**, junto com o go-live. Senão os clientes continuam abrindo chamado no Movidesk. |
| 15/12/2026 | Onboarding em massa dos clientes (e-mail de primeiro acesso) na virada para a produção. A página "Como usar" está pronta. |
| 15/12/2026 | Quem vê os chamados da empresa toda: se o dado não vier do Movidesk, o Felipe marca à mão (são poucos clientes). |
| 15/12/2026 | Migração dos abertos (HD-03): **ensaios na homologação agora** e a **importação definitiva na virada**, com o Movidesk congelado. Antes da definitiva, os dados dos ensaios são apagados. |
| 15/12/2026 | Chamados abertos **criados há mais de um ano** não são migrados (descartados). |
| 15/12/2026 | Só pessoas **ativas** no Movidesk são migradas. Elas entram sem senha e sem e-mail; o acesso vai no onboarding da virada. |
| 15/12/2026 | "Aguardando » Equipe de desenvolvimento" entra como **Em atendimento**; se for o caso, reclassifica depois. |
| 15/12/2026 | O helpdesk **não tem equipes**: uma equipe só atende todos os serviços. Os serviços do Movidesk (primeiro nível) são cadastrados à mão, menos Boletos, que não é usado. |
| 15/12/2026 | Na Noronha e na Pernambuco Química, as "organizações" do Movidesk que são departamentos (Contabilidade, Financeiro, PCP, Price, Gestão Pessoal) viram **departamentos da empresa** no helpdesk. |
| 15/12/2026 | Ações migradas mantêm a **formatação do Movidesk** (tabelas, listas, negrito, links) e as **imagens coladas** (prints); logotipos de assinatura ficam de fora. |
| 15/12/2026 | A opção **"Cobrar do cliente"** sai do helpdesk: todo atendimento é cobrado; o que muda é o contrato (valor fixo ou hora aberta), no CRM (HD-35). |
| 15/12/2026 | Apontamento migrado em **Hora Extra** (só um, de 1 minuto, no #8589) entra como **Horário Comercial**. Departamentos da Noronha e da PQ cadastrados à mão pelo Felipe. |
| 15/12/2026 | Apontamentos migrados do Movidesk ficam como histórico: já foram faturados e pagos pelo Movidesk. O CRM lê do helpdesk só as horas a partir de 01/01/2027 (HD-02). |
| 16/12/2026 | Cliente ativo **sem organização no Movidesk** entra na empresa do **domínio do e-mail** (industriasbecker, noronhapescados, tron-ce e tronst, fiabesa, grupopq, mariloucassanitarias), sem departamento. Ficam de fora bv.com.br, cplug, fdsolucoes, severifreitas, gmail e quem não tem e-mail. Sem nome no Movidesk ("Unknown"), o nome fica o e-mail. **Aquisição de Módulos** não é cadastrado: não é usado (Felipe). |

## Piloto

| Data | Decisão |
|---|---|
| 13/12/2026 | Piloto com o TI da Becker em dezembro. |
| 15/12/2026 | Piloto confirmado na **Becker**. Data em aberto. |
| 13/12/2026 | Durante o piloto, Fernando Lins e Rodrigo Feitosa apontam no helpdesk, e o Felipe soma essas horas à mão no fechamento (tela Horas). Confirmado em 15/12/2026. |

## Funcionalidades

| Data | Decisão |
|---|---|
| 15/12/2026 | **Aviso por e-mail ao responsável** quando o cliente responde: entra antes do go-live, como próxima atividade (HD-13). |
| 13/12/2026 | Chamado só se abre pelo portal. E-mail novo não abre chamado. |
| 13/12/2026 | Acesso remoto com **RustDesk**, depois da produção. |

## Infraestrutura e qualidade

| Data | Decisão |
|---|---|
| 15/12/2026 | Criar a estrutura com **dois bancos e dois endereços (homologação e produção)**, além de backups, monitoramento, MFA e testes automatizados. |
| 13/12/2026 | Monitoramento automático: e-mail ao Felipe se o envio falhar, um cron parar ou o site sair do ar. |
| 16/12/2026 | Sugestões do Fernando Lins aceitas pelo Felipe: mostrar o limite de cada anexo e avisar já na escolha do arquivo; o card "Abertos há 15+ dias" e a lista usam a mesma regra (só Novo e Em atendimento); o card "Resolvem sozinhos amanhã" abre só os chamados que ele conta; no novo chamado, incluir em cópia uma pessoa cadastrada da empresa. |
| 16/12/2026 | **Sem SLA** no helpdesk: a Newsiga não usa SLA no Movidesk (Felipe). A urgência continua em segundo plano no painel (decisão de 12/12/2026). |
| 16/12/2026 | Serviço **OMS** cadastrado pelo Felipe na produção e na homologação. Chamado sem serviço é aceito na migração: no Movidesk o serviço não é obrigatório. O #9535 (serviço Boletos) é classificado à mão na virada. |
| 15/12/2026 | **Ensaio geral da migração em 16/12/2026**, na homologação (antes previsto para 22 e 23/12). |
| 15/12/2026 | **Data do piloto na Becker** só depois que todo o resto do go-live estiver pronto. |
| 15/12/2026 | Projeto acompanhado por uma **página de acompanhamento**. A documentação fica unificada no repositório (`docs/ecossistema/` e `docs/helpdesk.md`), e a nota do cofre vira um resumo com o link. |
| 17/12/2026 | **Acesso dos clientes um a um**, pelo botão Enviar acesso (sem envio em massa); serve para revisar quem tem acesso. Filtro por quem abriu chamado nos últimos 6 meses. |
| 17/12/2026 | **Piloto é de teste**, não de chamado real: Cleiton (Noronha) e Armando (Becker) abrem chamados de teste na produção, com e-mails liberados no modo teste. Os chamados de teste são apagados na virada. |
| 17/12/2026 | Movidesk **não aceita mais abertura de chamado por e-mail** (configurado pelo Felipe). |
| 17/12/2026 | **HD-02:** o CRM lê as horas do helpdesk a partir da competência 01/2027 (até 12/2026, Movidesk). Vínculos por id: empresas.crm_cliente_id e usuarios.crm_fornecedor_id, gravados em 17/12. Taxas continuam nos contratos do CRM (Fiabesa e PE Química têm taxa igual em todos os tipos de hora); **todas as horas da PE Química contam**, de qualquer tipo (não há atendimento dela em fim de semana). |
| 17/12/2026 | **Diego Lima** (parceiro do TalkERP, atende eventualmente a Fiabesa) fica **sem vínculo no CRM** por enquanto: aparece em "consultores sem fornecedor" e é pago à parte, R$ 150/h, o mesmo valor cobrado da Fiabesa. Bruno Silva e Ellen Silva são freelancers, sem usuário no helpdesk; valor digitado na tela. |
| 18/12/2026 | **HD-36:** chamado novo sem responsável avisa **toda a equipe** (consultores e administradores) nas telas, que podem classificar: som próprio, aviso, selo e pop-up do Windows. O **e-mail vai só para os administradores**, e pode ser desligado pelo parâmetro `email_chamado_novo`: e-mail para todos os consultores a cada chamado faria a equipe ignorar os e-mails. O aviso some quando alguém assume o chamado. |
| 18/12/2026 | **HD-37:** editor de mensagem com o print visível no meio do texto entra como ideia aprovada, para depois do go-live. Até lá, a tela avisa embaixo das miniaturas que o print vai no texto. |
| 18/12/2026 | **HD-37 antecipado para o go-live:** o usuário precisa ver onde o print está no texto enquanto monta o chamado. Feito sem mudar o servidor, que recebe a mesma marca de antes. |
| 18/12/2026 | **Modo teste:** quem não está em `email_teste_liberados` só fica de fora do e-mail; os liberados recebem. Antes, um endereço em cópia fora da lista desviava o e-mail inteiro para o Felipe (caso do Armando, #9949). |
| 18/12/2026 | **"Ticket" no lugar de "chamado"** nos textos para o usuário, a pedido do Armando. Nomes internos (tabelas, arquivos, endereço de resposta `chamado-N-…@`) ficam como estão, para não quebrar respostas de e-mails antigos. "Chamado TOTVS" continua. |
| 18/12/2026 | **Sempre em cópia na empresa** (migração 012): os e-mails entram nas cópias do ticket na abertura, então aparecem em "Em cópia", podem ser retirados por ticket e quem está ali pode responder ao e-mail. Não muda os tickets já abertos. |
