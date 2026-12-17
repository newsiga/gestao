# Roteiro da virada: Movidesk → helpdesk (01/01/2027)

Passo a passo do dia, com quem faz o quê. Plano geral, testes e contingência em `go-live.md`; detalhes técnicos do endereço em `docs/helpdesk.md` (seção "Virada para suporte.newsiga.com.br").

**Quem:** F = Felipe; C = Claude (pelo SSH do servidor, com o Felipe acompanhando).

**Regra da virada:** cada passo só começa quando o anterior foi conferido. Se algo der errado antes do passo 6, nada muda para o cliente: o Movidesk continua atendendo. Depois do passo 6, a volta é a da seção "Contingência" do `go-live.md`.

## Antes do dia (até 30/12)

| # | Quem | O quê | Conferência |
|---|---|---|---|
| A1 | F | **Comunicado aos clientes em 30/12** (rascunho em `comunicado-virada.md`; lembrete na agenda do Felipe às 9h). Sem imagem de logotipo no corpo, ou com o logotipo hospedado em `https` e testado antes num envio para você. | Chegou bem no Gmail e no Outlook |
| A2 | F | **Cloudflare:** baixar o TTL do registro `suporte` para 5 minutos (a troca do dia 01 propaga mais rápido, e a volta também). | `nslookup suporte.newsiga.com.br` |
| A3 | F | **cPanel:** criar o subdomínio `suporte.newsiga.com.br` com a raiz `repos/gestao/helpdesk`. Não muda nada para o cliente enquanto o DNS apontar para o Movidesk. | Subdomínio listado no cPanel |
| A4 | F | **Movidesk:** a abertura de chamado por e-mail já está desligada (Felipe, 17/12/2026); os clientes só abrem pelo portal. | Feito |
| A5 | C | Conferir o backup da noite e o monitoramento ("Tudo certo"). | `~/logs/backup.log`, `~/logs/monitor.log` |
| A6 | F + C | Últimos testes na homologação; nada de deploy novo depois de 30/12. | — |

## No dia (01/01, de manhã cedo)

| # | Quem | O quê | Conferência |
|---|---|---|---|
| 1 | C | **Backup na hora** (`php ops/backup-diario.php`). | Arquivos do dia em `~/backups-newsiga/` |
| 2 | C | **Zerar os chamados de validação e os de teste do piloto** na produção: `php helpdesk/migrar-movidesk.php --apagar-migrados --com-testes` (os de teste têm número que colidiria com o do Movidesk). Usuários, assinaturas e cadastros ficam. Apagar também o parâmetro `email_teste_liberados`. | 0 chamados |
| 3 | C | **Simulação** da migração (sem `--gravar`) e leitura do resumo: chamados, clientes novos, avisos. | Números parecidos com o ensaio de 16/12 |
| 4 | C | **Importação definitiva:** `--gravar` (uns 15 minutos) e depois `--ultimos-chamados`. | Contagem igual ao Movidesk: chamados, ações, apontamentos, anexos, minutos |
| 5 | F | **Amostra:** abrir 5 chamados no helpdesk e comparar com o Movidesk. | Aprovado pelo Felipe |
| 6 | F | **Cloudflare:** `suporte` passa de `cname.movidesk.com` para `A` → `108.167.188.154` (só DNS) e ganha `MX` `suporte` → `inbound.postmarkapp.com` (prioridade 10). | `suporte.newsiga.com.br` abre o login do helpdesk |
| 7 | F | **cPanel:** *Distribuição de e-mail* de `suporte.newsiga.com.br` como **Servidor de mensagens remoto**; conferir se o AutoSSL emitiu o certificado. | Cadeado no navegador |
| 8 | F | **Postmark:** *Inbound* com o domínio `suporte.newsiga.com.br`; webhook em `https://suporte.newsiga.com.br/webhook-email.php?chave=...`. | — |
| 9 | C | **Config:** `BASE_URL` = `https://suporte.newsiga.com.br`, `EMAIL_DOMINIO_RESPOSTA` = `suporte.newsiga.com.br`, `EMAIL_MODO` = `'producao'`. | Login abre; monitor "Tudo certo" |
| 10 | C | **Rodar a importação de novo** (`--gravar`): pega chamado aberto no Movidesk entre o passo 4 e o 6. Chamado já migrado é pulado. Resposta nova num chamado já migrado não vem: conferir no Movidesk à mão. | Lista de chamados novos, se houver |
| 11 | F | **Teste ponta a ponta** com um cliente de teste: abrir chamado pelo portal, responder pelo e-mail (Gmail e Outlook), apontar horas, resolver. | Os 4 funcionam |
| 12 | F | **Movidesk:** desligar a abertura de chamados pelos clientes (e o e-mail do A4). A licença continua até agosto/2027 para consulta. | Cliente não consegue abrir lá |
| 13 | F | **UptimeRobot:** monitor do helpdesk para `https://suporte.newsiga.com.br/login.php`. | Verde |
| 14 | F | **Acessos (HD-06):** em Cadastros › Usuários clientes, marcar "Só quem abriu chamado nos últimos 6 meses" e clicar em **Enviar acesso**, pessoa a pessoa. Começar pelos solicitantes dos chamados migrados. | Coluna "Acesso" mostra "enviado" |

## Nos primeiros dias

- Olhar **E-mails › Para revisão** duas vezes por dia: é onde cai o e-mail de quem ainda não tem cadastro.
- Quem pedir acesso e não tiver: cadastrar e clicar em Enviar acesso.
- Apontamentos de janeiro: conferir na tela Horas antes do fechamento de 01/02 (HD-02 ou ECO-03).
