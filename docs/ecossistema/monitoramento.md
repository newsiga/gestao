# Monitoramento (HD-12)

## O que é conferido

O cron roda `ops/monitor.php` a cada 15 minutos (aos 7, 22, 37 e 52 de cada hora) e confere:

| Item | Problema quando |
|---|---|
| Backup da noite (HD-10) | `~/backups-newsiga/ultimo-backup.json` com erro ou com mais de 26 h |
| Cron de prazos do helpdesk (`cron-status.php`) | Sem rodar há mais de 2 h |
| Cron da fila de e-mail (`cron-email.php`) | Sem rodar há mais de 35 min |
| Fechamento mensal do CRM | Dia 1º, a partir das 7h, sem execução no log do dia |
| Fila de e-mail | E-mail com erro nas últimas 24 h, ou parado há mais de 40 min |
| Bancos | O do helpdesk ou o do CRM não conecta |
| Páginas | Login do helpdesk, CRM ou site com resposta inesperada (erro de PHP, de banco ou fora do ar) |

Os crons do helpdesk gravam uma marca em `~/monitor-newsiga/<cron>.ok` a cada execução; é por ela que o monitor sabe que rodaram.

## Avisos

- E-mail para os administradores ativos do helpdesk, pelo Postmark. Se o Postmark falhar, sai pelo e-mail do próprio servidor.
- Só avisa quando um problema **aparece** ou **se resolve**. Enquanto continuar, um lembrete por dia.
- Estado em `~/monitor-newsiga/estado.json`; log em `~/logs/monitor.log`.
- Para testar sem mandar e-mail: `php ~/repos/gestao/ops/monitor.php --simular`.

## Alerta testado

Em 16/12/2026: a marca do cron de e-mail foi envelhecida de propósito. O monitor mandou o aviso do problema às 19:43; o cron de e-mail rodou às 19:45 e, na rodada das 19:52, chegou o "Tudo resolvido".

## O que ele não pega

Se o servidor inteiro cair, o cron também para e ninguém avisa. Para isso, um monitor externo e gratuito (UptimeRobot), configurado pelo Felipe, abre de 5 em 5 minutos estes três endereços e manda e-mail se não responderem:

- `https://helpdesk.newsiga.com.br/login.php` (na virada de 01/01, trocar por `https://suporte.newsiga.com.br/login.php`)
- `https://crm.newsiga.com.br/`
- `https://newsiga.com.br/`
