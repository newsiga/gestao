# Ecossistema Newsiga

Projeto estratégico definido pelo Felipe em 13/12/2026. Primeiro, substituir o Movidesk pelo helpdesk próprio **em 01/01/2027**. Depois, **até 13/06/2027**, ter os principais sistemas da Newsiga integrados: atendimento, CRM, contratos, projetos, portal do cliente, acesso remoto, indicadores e financeiro.

Não é recomeçar: é evoluir e integrar o que já existe. Regras de negócio, decisões e backlog anteriores são preservados. Uma ideia nova não invalida uma decisão: divergência vai para o Felipe, e só muda com a aprovação dele.

## Documentos

| Arquivo | Para quê |
|---|---|
| `README.md` (este) | Visão, sistemas, quem é dono de cada dado, roadmap |
| `backlog.md` | **Tudo o que falta fazer**, com ID, marco e status. Fonte da página de acompanhamento |
| `decisoes.md` | Decisões do Felipe que valem hoje, com a data |
| `go-live.md` | Plano do go-live de 01/01/2027: ordem, testes, virada e contingência |
| `migracao-movidesk.md` | Plano da migração dos chamados do Movidesk |
| `historico-helpdesk.md` | Como o helpdesk foi construído (11 a 13/12/2026), com os commits |
| `../helpdesk.md` | **Especificação do helpdesk:** o que ele faz e as regras de funcionamento |

A nota do cofre *Helpdesk próprio (substituir Movidesk)* é só um resumo com o link para cá. Decisão nova, item novo e mudança de regra são registrados aqui no repositório, no mesmo commit do código quando houver.

## Por que

- O Movidesk custa cerca de R$ 800,00 por mês (uns R$ 9.600,00 por ano), mas o principal é autonomia: ele sustenta a apuração das horas, o faturamento e o pagamento dos consultores, e qualquer mudança depende dele.
- Cadastro único: cliente, contrato e consultor deixam de ser ligados pelo nome (hoje, renomear no Movidesk quebra o vínculo).
- Contratos do nosso jeito, sem as regras por cliente fixas no código da Área do Cliente.
- Sem o limite de requisições da API e sem cache. Histórico consultável direto no banco.
- Comercializar o ecossistema para outras consultorias é uma possibilidade futura: evitar decisões que fechem essa porta, mas não construir nada só para isso.

## Sistemas

| Sistema | Endereço | Pasta | Papel |
|---|---|---|---|
| **Helpdesk** | `helpdesk.newsiga.com.br` (homologação); `suporte.newsiga.com.br` a partir de 01/01/2027 | `helpdesk/` | Operação: chamados, apontamento de horas, e-mails, acessos dos clientes. **Portal único do cliente** (15/12/2026) |
| **CRM** | `crm.newsiga.com.br` | `crm/` | Gestão: clientes, contratos, fornecedores, fechamento mensal, cobrança no ASAAS, despesas, fechamento dos consultores, painel, conector MCP. Só o Felipe usa |
| **Área do Cliente** | `newsiga.com.br/area-do-cliente` | `site/area-do-cliente/` | Consumo de horas dos contratos (lê o Movidesk). **Será desligada** quando o consumo estiver no portal do helpdesk (HD-15, HD-11) |
| Site institucional | `newsiga.com.br` | `site/institucional/` | Estático |
| Movidesk | `suporte.newsiga.com.br` (até 01/01/2027) | — | Sai de cena em 01/01/2027; licença ativa até agosto/2027 para consulta e contingência |
| ASAAS | — | `crm/asaas-client.php` | Cobrança (boleto, Pix) a partir do CRM |

Obras (`obras/`) usa o mesmo repositório e hospedagem, mas não é sistema da Newsiga.

Todos em PHP puro com MySQL, na Hostgator, deploy por `git pull` no servidor (`docs/deploy.md`). Cada sistema tem banco próprio.

## Quem é dono de cada dado

Cada informação tem um sistema dono; os outros leem dele ou guardam só o vínculo. Aprovado pelo Felipe em 15/12/2026:

| Dado | Dono | Quem usa |
|---|---|---|
| Cliente (empresa, CNPJ, contato comercial) | CRM | ASAAS (cliente de cobrança), helpdesk (empresa, por `crm_cliente_id`) |
| Contrato e regras comerciais (modelo, valores, franquia, taxa por tipo de hora) | CRM | Helpdesk (consumo no portal) |
| Consultor como fornecedor (forma de pagamento, valor da hora) | CRM | Helpdesk (usuário, por `crm_fornecedor_id`) |
| Usuários do portal e da equipe, login | Helpdesk | — |
| Chamados, ações, anexos, e-mails | Helpdesk | — |
| **Apontamentos de horas** | Helpdesk | CRM (fatura dos clientes e pagamento dos consultores) |
| Tipos de hora | Helpdesk (nomes iguais aos do Movidesk) | CRM (taxa por tipo de hora) |
| Faturas, cobranças, despesas | CRM | ASAAS (cobrança), conector MCP |
| Indicadores de gestão | CRM (centralizados, ECO-09) | — |

**Faturamento:** a fatura dos clientes e o pagamento dos consultores ficam no CRM. O helpdesk é a fonte das horas, como o Movidesk é hoje, e o CRM lê os apontamentos dele (HD-02). Confirmado pelo Felipe em 15/12/2026.

## Roadmap

| Período | Foco | Itens |
|---|---|---|
| Dezembro/2026 | **Go-live do helpdesk em 01/01/2027** | Marco Go-live do `backlog.md`; plano em `go-live.md` |
| Janeiro/2027 | Estabilização e **primeiro fechamento sem Movidesk** | HD-02, ECO-03, ECO-02, HD-15, HD-14, HD-11 |
| Fevereiro/2027 | Fechamento de janeiro conferido (01/02 e pagamento dos consultores). Cadastro único, backup e testes. Levantamento de projetos | ECO-01, ECO-06, ECO-04, ECO-07 (início na 2ª quinzena) |
| Março/2027 | Projetos com o cliente, contratos, indicadores, acesso remoto, MFA | ECO-07, ECO-08, ECO-09, HD-20, ECO-05 |
| Abril e maio/2027 | Financeiro: mapear o ASAAS e a NFS-e com a contabilidade; desenvolver só o aprovado | ECO-10 |
| 01 a 13/06/2027 | Consolidação: segurança, permissões, LGPD, recuperação, documentação | ECO-13, ECO-11 |

O início de fevereiro é o momento mais arriscado do semestre: o primeiro fechamento com as horas do helpdesk. Por isso projetos começa na segunda quinzena.

## Qualidade e segurança

O que já existe:
- código no GitHub, `main` como branch único;
- segredos fora do Git (`config-*.php` no servidor);
- senhas dos acessos dos clientes criptografadas, com registro de cada uso;
- perfis e permissões no helpdesk, CSRF nos endpoints;
- conferência de sintaxe com PHP 8.3 local antes do commit.

O que falta, todos no backlog:
- homologação separada da produção (HD-16);
- backup conferido e teste de restauração (HD-10, ECO-06);
- monitoramento (HD-12);
- testes automatizados (ECO-02, ECO-04);
- MFA (ECO-05);
- revisão de LGPD e recuperação de desastre (ECO-13).

As regras com impacto financeiro (horas, fatura, contratos, pagamento dos consultores) têm prioridade nos testes.

## Acesso remoto (análise de 13/12/2026)

Construir um acesso remoto do zero (captura de tela, controle, conexão através de firewall e roteador) é um produto inteiro e não compensa. O caminho é **integrar uma ferramenta pronta** ao helpdesk (HD-20):

- **RustDesk** (código aberto; **escolhido pelo Felipe em 13/12/2026**). Servidor próprio de conexão num VPS pequeno: a hospedagem compartilhada da Hostgator não serve, porque precisa de portas abertas. Dá para gerar o aplicativo do cliente com a marca e o servidor da Newsiga já configurados. No helpdesk: botão "Acesso remoto" no portal para o cliente baixar o aplicativo, campo com o ID dele no ticket e link que abre a conexão direto do ticket (`rustdesk://<id>`). Custo: só o VPS.
- **MeshCentral** (código aberto): painel web com agente instalado no computador do cliente; também precisa de VPS.
- **Comerciais com API** (Splashtop, Zoho Assist, TeamViewer): mais simples de manter, com custo por técnico.

Cuidados: registro de cada sessão (quem, quando, qual cliente, no ticket), acesso só com o cliente presente (sem acesso não assistido no primeiro momento) e LGPD. O cofre de acessos dos clientes, que já existe no helpdesk, é o ponto de partida para o inventário de ambientes.
