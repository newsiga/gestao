-- Sistema de Obras (obras.newsiga.com.br) — banco próprio, separado do CRM.
-- Rodar uma vez no banco novo (phpMyAdmin > SQL). Ver docs/obras.md.

CREATE TABLE lotes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    endereco VARCHAR(255) NULL,
    observacao TEXT NULL,
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP
);

-- casas: orcamento e valor_terreno nulos = valor dos parâmetros;
-- terreno_repassado_em = quando o valor do terreno foi pago à família.
CREATE TABLE casas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    lote_id INT NOT NULL,
    nome VARCHAR(100) NOT NULL,
    area_m2 DECIMAL(8,2) NULL,
    status ENUM('planejada','em_obra','pronta','vendida','recebida') NOT NULL DEFAULT 'planejada',
    data_inicio DATE NULL,
    data_fim DATE NULL,
    orcamento DECIMAL(12,2) NULL,
    valor_terreno DECIMAL(12,2) NULL,
    terreno_repassado_em DATE NULL,
    observacao TEXT NULL,
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (lote_id) REFERENCES lotes(id)
);

CREATE TABLE fornecedores (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(255) NOT NULL,
    categoria ENUM('material','mao_de_obra','servico','documentacao','outros') NOT NULL DEFAULT 'material',
    pix VARCHAR(255) NULL,
    telefone VARCHAR(50) NULL,
    observacao TEXT NULL,
    status ENUM('ativo','inativo') NOT NULL DEFAULT 'ativo',
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP
);

-- Cotações: uma lista de itens, os preços de cada loja e o vencedor de
-- cada item. Ao fechar, vira um lançamento "a pagar" por loja vencedora.
CREATE TABLE cotacoes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(150) NOT NULL,
    lote_id INT NOT NULL,
    casa_id INT NULL,
    etapa ENUM('fundacao','alvenaria','laje_coberta','instalacoes','acabamento','documentacao','geral') NOT NULL DEFAULT 'geral',
    status ENUM('aberta','fechada') NOT NULL DEFAULT 'aberta',
    observacao TEXT NULL,
    criado_por VARCHAR(50) NULL,
    fechada_em DATE NULL,
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (lote_id) REFERENCES lotes(id),
    FOREIGN KEY (casa_id) REFERENCES casas(id)
);

CREATE TABLE cotacao_lojas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    cotacao_id INT NOT NULL,
    fornecedor_id INT NOT NULL,
    frete DECIMAL(12,2) NOT NULL DEFAULT 0,
    prazo VARCHAR(100) NULL,
    forma_pagamento VARCHAR(100) NULL,
    observacao TEXT NULL,
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_cotacao_loja (cotacao_id, fornecedor_id),
    FOREIGN KEY (cotacao_id) REFERENCES cotacoes(id) ON DELETE CASCADE,
    FOREIGN KEY (fornecedor_id) REFERENCES fornecedores(id)
);

CREATE TABLE cotacao_itens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    cotacao_id INT NOT NULL,
    descricao VARCHAR(255) NOT NULL,
    unidade VARCHAR(20) NULL,
    quantidade DECIMAL(10,2) NOT NULL DEFAULT 1,
    ordem INT NOT NULL DEFAULT 0,
    loja_vencedora_id INT NULL,
    FOREIGN KEY (cotacao_id) REFERENCES cotacoes(id) ON DELETE CASCADE,
    FOREIGN KEY (loja_vencedora_id) REFERENCES cotacao_lojas(id) ON DELETE SET NULL
);

CREATE TABLE cotacao_precos (
    loja_id INT NOT NULL,
    item_id INT NOT NULL,
    preco_unitario DECIMAL(12,2) NOT NULL,
    PRIMARY KEY (loja_id, item_id),
    FOREIGN KEY (loja_id) REFERENCES cotacao_lojas(id) ON DELETE CASCADE,
    FOREIGN KEY (item_id) REFERENCES cotacao_itens(id) ON DELETE CASCADE
);

-- Foto ou PDF do orçamento de cada loja (mesma pasta dos comprovantes).
CREATE TABLE cotacao_anexos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    loja_id INT NOT NULL,
    nome_original VARCHAR(255) NOT NULL,
    arquivo VARCHAR(64) NOT NULL,
    tipo VARCHAR(100) NOT NULL,
    tamanho INT NOT NULL,
    enviado_por VARCHAR(50) NULL,
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (loja_id) REFERENCES cotacao_lojas(id) ON DELETE CASCADE
);

-- Cada gasto. casa_id nulo = gasto do lote inteiro, rateado igualmente
-- entre as casas do lote (ex.: sapata das duas casas feita junto).
-- categoria 'terreno' = conta da família paga pela sociedade (ex.: IPTU atrasado):
-- não é custo de obra, abate do valor do terreno a repassar.
-- pago_por = de onde saiu o dinheiro (acerto 50/50 entre os sócios: Felipe e ValencaCosta).
CREATE TABLE lancamentos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    data DATE NOT NULL,
    lote_id INT NOT NULL,
    casa_id INT NULL,
    fornecedor_id INT NULL,
    categoria ENUM('material','mao_de_obra','servico','documentacao','comissao','imposto','terreno','outros') NOT NULL,
    etapa ENUM('fundacao','alvenaria','laje_coberta','instalacoes','acabamento','documentacao','geral') NOT NULL DEFAULT 'geral',
    descricao VARCHAR(255) NOT NULL,
    quantidade DECIMAL(10,2) NULL,
    valor_unitario DECIMAL(12,2) NULL,
    valor_total DECIMAL(12,2) NOT NULL,
    status ENUM('a_pagar','pago') NOT NULL DEFAULT 'pago',
    data_pagamento DATE NULL,
    forma_pagamento VARCHAR(50) NULL,
    pago_por ENUM('felipe','valencacosta') NULL,
    lancado_por VARCHAR(50) NULL,
    cotacao_id INT NULL,
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (lote_id) REFERENCES lotes(id),
    FOREIGN KEY (casa_id) REFERENCES casas(id),
    FOREIGN KEY (fornecedor_id) REFERENCES fornecedores(id),
    FOREIGN KEY (cotacao_id) REFERENCES cotacoes(id) ON DELETE SET NULL,
    INDEX idx_lanc_data (data)
);

-- Comprovantes dos lançamentos. O arquivo fica fora da pasta pública
-- (~/obras-anexos); aqui só o nome gerado e os dados para exibir.
CREATE TABLE anexos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    lancamento_id INT NOT NULL,
    nome_original VARCHAR(255) NOT NULL,
    arquivo VARCHAR(64) NOT NULL,
    tipo VARCHAR(100) NOT NULL,
    tamanho INT NOT NULL,
    enviado_por VARCHAR(50) NULL,
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (lancamento_id) REFERENCES lancamentos(id) ON DELETE CASCADE
);

CREATE TABLE vendas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    casa_id INT NOT NULL,
    comprador VARCHAR(255) NOT NULL,
    telefone VARCHAR(50) NULL,
    estagio ENUM('interessado','documentacao','credito_aprovado','contrato_assinado','registrado','recebido','desistiu') NOT NULL DEFAULT 'interessado',
    valor_venda DECIMAL(12,2) NULL,
    valor_financiado DECIMAL(12,2) NULL,
    data_contrato DATE NULL,
    data_recebimento DATE NULL,
    observacao TEXT NULL,
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (casa_id) REFERENCES casas(id)
);

CREATE TABLE parametros (
    chave VARCHAR(50) PRIMARY KEY,
    valor DECIMAL(12,2) NOT NULL,
    descricao VARCHAR(255) NOT NULL
);

INSERT INTO parametros (chave, valor, descricao) VALUES
('preco_venda',             180000.00, 'Preço de venda padrão da casa (R$)'),
('valor_terreno',            20000.00, 'Terreno por casa: metade do lote de R$ 40 mil, repassado à família após a venda (R$)'),
('orcamento_construcao',     80000.00, 'Orçamento de construção por casa (R$)'),
('comissao_paulinho_rocha',   6000.00, 'Paulinho Rocha: acompanhamento da obra e venda, por casa (R$)'),
('fabricio_pct',                 2.50, 'Fabrício (correspondente Caixa): % sobre o valor financiado'),
('financiamento_pct',           80.00, '% do preço que a Caixa financia'),
('imposto_venda_pct',            0.00, 'Imposto da ValencaCosta sobre a venda (%) — confirmar com o contador'),
('prazo_obra_dias',             90.00, 'Prazo de obra por casa (dias)');

INSERT INTO lotes (nome) VALUES ('Lote 1'), ('Lote 2'), ('Lote 3');

INSERT INTO casas (lote_id, nome, area_m2) VALUES
(1, 'Casa 1A', 64.97), (1, 'Casa 1B', 64.97),
(2, 'Casa 2A', 64.97), (2, 'Casa 2B', 64.97),
(3, 'Casa 3A', 64.97), (3, 'Casa 3B', 64.97);
