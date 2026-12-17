# Go-live do helpdesk (01/01/2027)

O que precisa acontecer para a Newsiga atender pelo helpdesk a partir de 01/01/2027 sem a operação parar. Os itens estão no `backlog.md`, marco **Go-live**; aqui ficam a ordem, os testes, a virada e a contingência.

## O que precisa continuar funcionando

| Operação | Hoje | A partir de 01/01/2027 |
|---|---|---|
| Cliente abre e acompanha chamado | Portal do Movidesk em `suporte.newsiga.com.br` | Portal do helpdesk no mesmo endereço (HD-07) |
| Cliente responde por e-mail | Movidesk | Postmark → helpdesk |
| Consultor atende e aponta horas | Movidesk | Helpdesk |
| Fatura de dezembro (fechamento em 01/01) | CRM lê o Movidesk | Igual: dezembro foi apontado no Movidesk. Horas do piloto somadas à mão |
| Fatura e pagamento de janeiro (fechamento em 01/02) | — | CRM lê o helpdesk (HD-02), ou fechamento à mão (ECO-03) |
| Consumo de horas da Fiabesa e da PE Química | Área do Cliente lê o Movidesk | Portal do helpdesk (HD-15). **Em janeiro, até o HD-15, a Área do Cliente mostra consumo zerado**: avisar os dois clientes ou mandar o consumo pela tela Horas |

## Viabilidade

O marco Go-live tem 13 itens; os maiores são a migração dos abertos (HD-03), o tipo de hora automático (HD-05), a homologação separada (HD-16), o monitoramento (HD-12) e a virada (HD-07). É viável até 31/12, com o feriado no meio, se:

- as respostas que dependem do Felipe vierem logo (grade do HD-05, data do piloto, criação do banco e do subdomínio de homologação);
- nada fora do marco Go-live entrar antes de 01/01;
- a integração com o CRM (HD-02) ficar para janeiro, como está no backlog. Ela não é necessária em 01/01: o fechamento de dezembro ainda lê o Movidesk.

## Ordem proposta

| Quando | O quê |
|---|---|
| 15 a 17/12 | HD-13 (aviso por e-mail ao responsável): feito em 15/12. HD-16 (homologação separada). Investigar o cron antigo de `suporte` (HD-07). |
| 17 a 22/12 | HD-03 (script de migração) testado na homologação. HD-05 assim que a grade estiver definida. HD-10 e HD-12. Piloto na Becker (HD-01, HD-09) o quanto antes. |
| 16/12 | **Feito.** 89 chamados em uns 15 minutos; horas, apontamentos, anexos e status iguais aos do Movidesk (5.967 minutos dos dois lados). Amostra conferida pelo Felipe: #9522 (logotipo grande) e #9801 (prints de planilha faltando) corrigidos no script; 2º ensaio no mesmo dia, depois do teste de restauração (HD-10): 90 chamados, 299 ações, 140 apontamentos, 80 anexos e 75 imagens, sem erros. **Ensaio geral** da migração na homologação (`helpdesk-hml`, banco `hgnew010_helpdesk_hml`), com os dados reais do Movidesk (antecipado de 22 e 23/12 pelo Felipe em 15/12/2026). |
| 26 a 30/12 | Ajustes. Cadastros finais (HD-04). Aviso aos clientes da mudança de sistema. Felipe revisa os chamados Novos antigos no Movidesk. |
| 31/12 a 01/01 | **Virada** (abaixo). |

## Testes indispensáveis antes da virada

Cada um com o resultado anotado:

1. Chamado aberto pelo portal: e-mail de registro chega ao cliente e às cópias.
2. Resposta pelo e-mail (Gmail e Outlook) entra no chamado certo e reabre o status como na regra.
3. Concordo e Não concordo pelo e-mail, sem login.
4. Aviso por e-mail ao responsável quando o cliente responde (HD-13).
5. Apontamento com o tipo de hora automático em cada faixa (dia útil, noite, sábado, domingo e feriado) (HD-05).
6. Prazos automáticos (`cron-status.php --simular`) sem surpresa.
7. Migração dos abertos no ensaio: mesma quantidade de chamados, ações, anexos e horas que o Movidesk; amostra de 10 chamados conferida pelo Felipe.
8. Restauração do backup na homologação (HD-10).
9. Monitoramento avisa quando o envio de e-mail falha (HD-12).
10. Primeiro acesso de um cliente: link de criar senha (vale 72 h) e "Como usar".

## Virada

**Passo a passo do dia, com quem faz o quê: `virada.md`.**

1. **Antes:** aviso aos clientes (data, mesmo endereço `suporte.newsiga.com.br`, o e-mail de primeiro acesso que vão receber). O link de primeiro acesso vale 72 h: quem não criar a senha a tempo recebe outro pelo botão "Enviar link de acesso".
2. **Congelar o Movidesk** para os clientes.
3. **Migrar os chamados abertos** (HD-03) e conferir a contagem e a amostra.
4. `EMAIL_MODO = 'producao'` e **virada do DNS** de `suporte` (HD-07).
5. **Acesso dos clientes** (HD-06): um a um, pelo botão Enviar acesso, começando por quem abriu chamado nos últimos 6 meses.
6. Teste ponta a ponta em produção: abrir um chamado, responder por e-mail, apontar.
7. **Monitoramento:** no UptimeRobot, trocar o monitor do helpdesk para `https://suporte.newsiga.com.br/login.php`. O `ops/monitor.php` passa a testar o novo endereço sozinho, porque lê o `BASE_URL` do config.

## Contingência

- O **Movidesk fica ativo** (licença até agosto/2027). Se a virada der errado, o DNS de `suporte` volta para o Movidesk (`cname.movidesk.com`) e a operação segue lá. Os chamados abertos no helpdesk nesse meio-tempo são tratados à mão.
- A virada só acontece depois que o backup foi conferido e com um backup feito na hora.
- **Fechamento de janeiro:** se o HD-02 não estiver pronto, o cron de 01/02 é desligado e o fechamento sai à mão, com a planilha da tela Horas (ECO-03).
- `helpdesk.newsiga.com.br` continua no ar depois da virada, para os links dos e-mails do piloto.

## Riscos

- **Resposta por e-mail** que não entra no chamado (ou entra no errado) é o erro mais visível para o cliente. Testar bem no piloto, com clientes de e-mail diferentes.
- **Sistema crítico:** o apontamento é a base da fatura e do pagamento dos consultores. Um erro custa dinheiro. Por isso o piloto, a conferência manual e o teste de regressão (ECO-02).
- **Manutenção** fica conosco: disponibilidade, backup e correções.
- **Adaptação:** clientes e consultores trocam de tela. Aviso com antecedência e números dos chamados mantidos.
- **Prazo:** duas semanas com feriados. Qualquer item novo no marco Go-live tira tempo dos que já estão lá.
