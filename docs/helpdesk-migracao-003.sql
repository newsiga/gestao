-- Helpdesk, migração 003 (12/12/2026):
-- 1. Urgência "Urgente".
-- 2. Mural de avisos aos clientes: aviso para todos ou para uma empresa, com link e arquivo.
-- 3. Acessos dos clientes (IP, banco, Protheus...) com senha e observações criptografadas,
--    e o registro de quem viu, incluiu, alterou ou excluiu.
-- O status "Aguardando » Chamado TOTVS" não precisa de mudança no banco (usa a justificativa).
-- Só acrescenta: não apaga nem altera dados existentes.
-- Rodar uma vez no phpMyAdmin, banco hgnew010_helpdesk, aba SQL.

ALTER TABLE chamados
    MODIFY urgencia ENUM('baixa','media','alta','urgente') NULL;

ALTER TABLE avisos
    ADD empresa_id INT NULL AFTER texto,
    ADD link VARCHAR(500) NULL AFTER empresa_id,
    ADD arquivo VARCHAR(80) NULL AFTER link,
    ADD arquivo_nome VARCHAR(200) NULL AFTER arquivo,
    ADD arquivo_mime VARCHAR(100) NULL AFTER arquivo_nome,
    ADD CONSTRAINT fk_avisos_empresa FOREIGN KEY (empresa_id) REFERENCES empresas(id);

CREATE TABLE acessos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    empresa_id INT NOT NULL,
    titulo VARCHAR(150) NOT NULL,
    tipo ENUM('servidor','banco','protheus','vpn','acesso_remoto','outro') NOT NULL DEFAULT 'outro',
    endereco VARCHAR(255) NULL,
    usuario VARCHAR(150) NULL,
    senha_cripto TEXT NULL,
    observacoes_cripto TEXT NULL,
    criado_por INT NOT NULL,
    atualizado_por INT NULL,
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NULL,
    KEY ix_acessos_empresa (empresa_id),
    FOREIGN KEY (empresa_id) REFERENCES empresas(id),
    FOREIGN KEY (criado_por) REFERENCES usuarios(id),
    FOREIGN KEY (atualizado_por) REFERENCES usuarios(id)
);

-- Sem chave estrangeira em acesso_id: o registro fica mesmo depois que o acesso é excluído.
CREATE TABLE acessos_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    acesso_id INT NULL,
    empresa_id INT NOT NULL,
    usuario_id INT NOT NULL,
    acao ENUM('ver_senha','copiar_senha','incluir','alterar','excluir') NOT NULL,
    descricao VARCHAR(255) NULL,
    ip VARCHAR(45) NULL,
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY ix_acessos_log_empresa (empresa_id, criado_em),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);
