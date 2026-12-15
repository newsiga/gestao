# Migração do Movidesk

Plano da migração dos dados do Movidesk para o helpdesk (backlog HD-03 e HD-14). Antes estava na seção "Migração do Movidesk" de `docs/helpdesk.md`.

## Decisões

- **Chamados abertos:** migrados **antes do go-live** (HD-03). Os clientes não podem perder o que está em andamento.
- **Histórico:** migrar tudo, com ações e anexos (11/12/2026), mas pode ir depois do go-live (HD-14). Há relatórios que dependem dos chamados encerrados: se o histórico não vier inteiro, eles precisam de outra solução.
- **Números:** os chamados mantêm o número do Movidesk; os novos continuam a sequência (o `AUTO_INCREMENT` parte do maior número migrado + 1).
- **Sem duplicar:** o script é idempotente (usa os campos `movidesk_id`). Se for preciso, o helpdesk é zerado antes de importar (15/12/2026).
- **Cadastros:** tipos de hora, serviços e categorias são cadastrados à mão (15/12/2026), e o script liga o que vem do Movidesk a eles **pelo nome**. Nome diferente para o script e avisa; nunca cria cadastro sozinho.
- **Quem vê os chamados da empresa:** se o dado não vier do Movidesk, o Felipe marca à mão.

## Tamanho (consulta à API em 15/12/2026)

- **82 chamados abertos:** 48 Novos, 25 Em atendimento e 9 Parados (Aguardando). O mais antigo é de junho/2025.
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
