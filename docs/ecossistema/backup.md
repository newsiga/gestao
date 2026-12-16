# Backup do ecossistema (HD-10)

## O que é copiado

Todo dia às 3h, o cron roda `ops/backup-diario.php` e grava em `~/backups-newsiga/AAAA-MM-DD/`:

| Arquivo | Conteúdo |
|---|---|
| `helpdesk.sql.gz` | Banco do helpdesk (produção) |
| `crm.sql.gz` | Banco do CRM: contratos, faturas, fornecedores |
| `helpdesk-anexos.tar.gz` | Pasta `~/helpdesk-anexos` (anexos e prints dos chamados) |

- A pasta fica fora da web e só a conta lê (permissão 700, arquivos 600).
- Cada arquivo é conferido (gzip íntegro e dump completo). O resultado fica em `~/backups-newsiga/ultimo-backup.json`, que o monitoramento (HD-12) vai ler.
- Guarda 14 dias. O backup do dia 1º de cada mês fica 6 meses.
- Log: `~/logs/backup.log`.
- A homologação não entra no backup: ela é recriada a partir da produção.

## O que NÃO está no backup

- **`ACESSOS_CHAVE`**, do `config-helpdesk.php`. As senhas da tela Acessos ficam criptografadas no banco com essa chave. Sem ela, o backup traz o banco, mas não essas senhas. A cópia da chave fica no gerenciador de senhas do Felipe.
- Os arquivos de configuração (`config-helpdesk.php`, `config-crm.php`), que têm senhas e tokens. Eles mudam pouco; uma cópia deles também fica guardada pelo Felipe.
- O código, que está no GitHub.

## Cópia fora da Hostgator

Por enquanto, manual: baixar a pasta `~/backups-newsiga` pelo Gerenciador de Arquivos e guardar no Drive. Automatizar fica para o ECO-06.

## Como restaurar

1. Escolher a pasta do dia em `~/backups-newsiga/`.
2. **Banco:** no phpMyAdmin, abrir o banco de destino, aba Importar, e enviar o `.sql.gz` (o phpMyAdmin aceita compactado). Pela linha de comando: `gunzip -c helpdesk.sql.gz | mysql <banco>`.
3. **Anexos:** `tar -xzf helpdesk-anexos.tar.gz -C ~` recria `~/helpdesk-anexos`. Para restaurar em outra pasta, extrair num lugar temporário e mover.
4. Conferir quantidades (chamados, ações, apontamentos, anexos) e abrir alguns chamados com anexo.

Antes de restaurar por cima da produção, fazer um backup na hora (`php ~/repos/gestao/ops/backup-diario.php`).
