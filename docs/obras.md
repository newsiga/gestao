# Sistema de Obras (obras.newsiga.com.br)

Controle das casas que o Felipe e o Paulinho constroem em São Bento do Una (programa Minha Casa Minha Vida), vendidas pela ValencaCosta. Não é sistema da Newsiga: só usa a mesma hospedagem e o mesmo repositório. **Banco próprio**, separado do CRM.

## Regras de negócio

- 3 lotes de 10x20, duas casas por lote (5x20, 2 quartos, 64,97 m²). Uma casa só começa depois que a anterior é vendida.
- Sociedade 50/50 entre Felipe e a **ValencaCosta** (empresa do Paulinho, que paga boa parte das despesas). Todo gasto pago registra **quem pagou** (`pago_por`: `felipe` ou `valencacosta`); o painel mostra quanto cada um colocou e quanto um deve ao outro para igualar. O Paulinho continua com login próprio.
- **Gasto do lote** (`casa_id` nulo) é dividido igualmente entre as casas do lote. Ex.: a sapata das duas casas é feita junto, na obra da primeira.
- Terreno: R$ 40 mil por lote, ou seja, **R$ 20 mil por casa**, repassado à família depois da venda (`casas.terreno_repassado_em`).
- **Abate do terreno** (categoria `terreno`): conta da família paga pela sociedade, como IPTU atrasado do lote. Não é custo de obra (fica fora do gasto, do gasto por etapa e dos relatórios); abate do valor a repassar à família, com o mesmo rateio do lote. Fica **fora do acerto 50/50**: quem pagou recebe o valor de volta no repasse do lote à família (o painel mostra quanto). O resultado previsto não muda, porque o terreno já é descontado cheio.
- Paulinho Rocha: R$ 6 mil por casa (acompanhamento da obra e venda).
- Fabrício (correspondente Caixa): 2,5% do valor financiado; a Caixa financia 80% do preço.
- Imposto da ValencaCosta sobre a venda: parâmetro `imposto_venda_pct`, a confirmar com o contador (começa em 0).
- Todos esses valores ficam na tabela `parametros` (tela Parâmetros). Casa e negociação podem ter valor próprio.
- **Cotação:** lista de itens (pode ser colada do WhatsApp, um por linha) e o preço unitário de cada loja, com frete, prazo, forma de pagamento e foto do orçamento. O comparativo mostra o total "tudo numa loja só" e o "melhor preço de cada item" (frete contado uma vez por loja usada). Escolhida a loja de cada item, **fechar** cria um lançamento **a pagar** por loja (itens + frete, categoria Material, lote/casa e etapa da cotação, `lancamentos.cotacao_id`). **Reabrir** apaga esses lançamentos, desde que nenhum tenha sido pago.

## Cálculo do resultado previsto (`obras/calculos.php`)

`venda − terreno − obra − comissões − imposto`, onde:

- obra = o maior entre o gasto e o orçamento enquanto a casa não estiver pronta; depois, o gasto real;
- comissões = o maior entre o lançado (categoria `comissao`) e o previsto (Paulinho Rocha + Fabrício);
- imposto = o maior entre o lançado (categoria `imposto`) e o previsto;
- venda = a negociação mais avançada da casa (fora "desistiu"); sem negociação, o preço padrão.

## Estrutura

| Arquivo | Função |
|---|---|
| `obras-painel.php` | Resumo: gasto, a pagar, resultado por casa, acerto entre sócios, gasto por etapa |
| `obras-lancamentos.php` | Gastos: filtro por casa/lote/categoria/fornecedor/período, lançar, editar, dar baixa |
| `obras-casas.php` | Lotes e casas: situação, datas, orçamento, terreno |
| `obras-cotacoes.php`, `obras-cotacao.php` | Lista de cotações e a cotação: itens, lojas, comparativo, escolha e fechamento. Endpoints `*-cotacao.php`, `cotacao-dados.php`, `listar-cotacoes.php`, `escolher-vencedores.php`; helpers em `cotacao-comum.php`. Fotos dos orçamentos em `cotacao_anexos`, na mesma pasta dos comprovantes |
| `obras-fornecedores.php` | Lojas e prestadores, com total comprado e a pagar |
| `obras-vendas.php` | Negociações: interessado → documentação → crédito aprovado → contrato → registro → recebido |
| `obras-parametros.php` | Valores padrão das previsões |
| `obras-relatorios.php` | Gráficos: orçado × realizado por casa, gasto por categoria (com rateio do lote), gasto acumulado por semana e maiores fornecedores. Cada gráfico tem a tabela com os números. Dados em `relatorios-dados.php` |
| `calculos.php` | Regra de custo e resultado (usada pelo painel e pela tela de casas) |
| `anexos.php`, `*-anexo.php` | Comprovantes dos lançamentos (foto ou PDF, até 10 MB). Arquivos em `~/obras-anexos`, fora do Git e da pasta pública; só abrem com login, por `baixar-anexo.php`. A foto é reduzida no navegador antes de subir |
| `api.php` | Base dos endpoints JSON (login, helpers de POST) |
| `layout.php`, `obras.css`, `obras.js` | Menu, estilo e helpers de tela comuns |

Login: usuários em `OBRAS_USUARIOS` no `config-obras.php` (Felipe e Paulinho). O usuário logado vai para `lancamentos.lancado_por`.

## Instalação (uma vez)

1. **Banco:** no cPanel da Hostgator, criar o banco MySQL e um usuário com acesso a ele. No phpMyAdmin, rodar `docs/obras-schema.sql`. Ele cria as tabelas, os parâmetros e os 3 lotes com 6 casas.
2. **Configuração:** no servidor, criar `~/repos/gestao/config-obras.php` a partir de `docs/obras-config.example.php`. Os hashes de senha são gerados com `php -r "echo password_hash('SENHA', PASSWORD_DEFAULT), PHP_EOL;"` no próprio servidor.
3. **Subdomínio:** no cPanel, criar `obras.newsiga.com.br` com a raiz do documento em `~/repos/gestao/obras` (mesmo modelo do CRM). O DNS do newsiga.com.br fica no **Cloudflare**: criar lá o registro `A` `obras` → `108.167.188.154` (o mesmo IP do `crm`), só DNS, sem proxy. Com o DNS apontando, o AutoSSL da Hostgator emite o certificado.
4. **Deploy:** `git push` e depois `ssh -p 2222 hgnew010@br396.hostgator.com.br "cd repos/gestao && git pull"`.

## Próximos passos (fase 2)

- Cotação, etapa 2: cadastro de materiais com histórico de preço (último preço pago e em qual loja) e aviso quando o preço vier acima do último.
- Orçado × realizado por etapa (orçamento detalhado por etapa, não só o total).
- Projeção de caixa: quanto falta gastar e quando entra o dinheiro da Caixa.
- Importar a planilha da casa 193 do Tio Marcos como referência de custo.

## Mudanças de banco

O `obras-schema.sql` sempre tem o schema completo. Mudanças aplicadas depois da instalação:

- **2026-12-08:** tabela `anexos` (comprovantes). Comando: o `CREATE TABLE anexos` do `obras-schema.sql`.
- **2026-12-09:** sócio do acerto passa a ser a ValencaCosta no lugar do Paulinho; a opção "Empresa" foi absorvida por ela. Comando (antes do deploy):

  ```sql
  ALTER TABLE lancamentos MODIFY pago_por ENUM('felipe','paulinho','empresa','valencacosta') NULL;
  UPDATE lancamentos SET pago_por = 'valencacosta' WHERE pago_por IN ('paulinho','empresa');
  ALTER TABLE lancamentos MODIFY pago_por ENUM('felipe','valencacosta') NULL;
  ```
- **2026-12-09:** categoria `terreno` (abate do lote) nos lançamentos. Comando (antes do deploy):

  ```sql
  ALTER TABLE lancamentos MODIFY categoria ENUM('material','mao_de_obra','servico','documentacao','comissao','imposto','terreno','outros') NOT NULL;
  ```
- **2026-12-09:** cotações. Comando (antes do deploy): os cinco `CREATE TABLE` de cotação do `obras-schema.sql` (`cotacoes`, `cotacao_lojas`, `cotacao_itens`, `cotacao_precos`, `cotacao_anexos`, nessa ordem) e depois:

  ```sql
  ALTER TABLE lancamentos ADD COLUMN cotacao_id INT NULL,
    ADD CONSTRAINT fk_lanc_cotacao FOREIGN KEY (cotacao_id) REFERENCES cotacoes(id) ON DELETE SET NULL;
  ```
