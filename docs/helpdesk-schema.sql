-- Helpdesk Newsiga (helpdesk.newsiga.com.br) — banco próprio, separado do CRM.
-- Substitui o Movidesk. Rodar uma vez no banco novo (phpMyAdmin > SQL). Ver docs/helpdesk.md.
-- Rascunho de 11/12/2026: ainda não aplicado em nenhum ambiente.

-- Empresas atendidas. O contrato NÃO fica aqui: é lido do CRM por crm_cliente_id.
CREATE TABLE empresas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(150) NOT NULL,
    crm_cliente_id INT NULL,
    movidesk_id VARCHAR(64) NULL,
    emails_copia VARCHAR(1000) NULL,           -- em cópia automática em todo ticket novo da empresa (migração 012)
    status ENUM('ativa','inativa') NOT NULL DEFAULT 'ativa',
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_empresas_crm (crm_cliente_id)
);

-- Departamentos (Noronha, Pernambuco Química): agrupam solicitantes de uma empresa.
CREATE TABLE departamentos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    empresa_id INT NOT NULL,
    nome VARCHAR(150) NOT NULL,
    movidesk_id VARCHAR(64) NULL,
    emails_copia VARCHAR(1000) NULL,           -- em cópia automática em todo ticket novo da empresa (migração 012)
    FOREIGN KEY (empresa_id) REFERENCES empresas(id)
);

-- Equipes de atendimento (Fiscal, Gestão Pessoal...). O responsável é "equipe » consultor".
CREATE TABLE equipes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    ativa TINYINT(1) NOT NULL DEFAULT 1
);

-- Usuários: clientes (com empresa) e equipe Newsiga (consultor ou admin, sem empresa).
-- ve_chamados_empresa = 1: o cliente vê todos os chamados da empresa, não só os seus.
CREATE TABLE usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tipo ENUM('cliente','consultor','admin') NOT NULL,
    empresa_id INT NULL,
    departamento_id INT NULL,
    nome VARCHAR(150) NOT NULL,
    email VARCHAR(190) NOT NULL,
    senha_hash VARCHAR(255) NULL,
    ve_chamados_empresa TINYINT(1) NOT NULL DEFAULT 0,
    crm_fornecedor_id INT NULL,
    assinatura TEXT NULL,                 -- equipe: vai no fim das respostas públicas (migração 008)
    status ENUM('ativo','bloqueado') NOT NULL DEFAULT 'ativo',
    ultimo_login_em DATETIME NULL,
    ultimo_chamado_em DATE NULL,          -- cliente: último chamado no Movidesk (6 meses) para escolher a quem mandar o acesso (migração 009)
    movidesk_id VARCHAR(64) NULL,
    emails_copia VARCHAR(1000) NULL,           -- em cópia automática em todo ticket novo da empresa (migração 012)
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_usuarios_email (email),
    FOREIGN KEY (empresa_id) REFERENCES empresas(id),
    FOREIGN KEY (departamento_id) REFERENCES departamentos(id)
);

CREATE TABLE usuario_equipes (
    usuario_id INT NOT NULL,
    equipe_id INT NOT NULL,
    PRIMARY KEY (usuario_id, equipe_id),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
    FOREIGN KEY (equipe_id) REFERENCES equipes(id)
);

-- tipo: 'senha' (esqueci a senha, 1 h) ou 'acesso' (primeiro acesso, 72 h)
CREATE TABLE senha_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NOT NULL,
    tipo ENUM('senha','acesso') NOT NULL DEFAULT 'senha',
    token_hash CHAR(64) NOT NULL,
    expira_em DATETIME NOT NULL,
    usado_em DATETIME NULL,
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

-- Cadastros. equipe_id do serviço = equipe sugerida ao classificar.
CREATE TABLE servicos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    equipe_id INT NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    FOREIGN KEY (equipe_id) REFERENCES equipes(id)
);

CREATE TABLE categorias (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    ativa TINYINT(1) NOT NULL DEFAULT 1
);

-- Tipos de hora: o nome precisa bater com a franquia/taxa por tipo de hora do contrato no CRM.
-- O tipo do apontamento é automático (HD-05): vem da grade (dias 1 = segunda ... 7 = domingo,
-- hora_fim exclusiva); o horário fora de todas as grades fica com o tipo padrão.
CREATE TABLE tipos_hora (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    dias VARCHAR(7) NULL,
    hora_inicio TIME NULL,
    hora_fim TIME NULL,
    padrao TINYINT(1) NOT NULL DEFAULT 0
);

-- Chamados. O id continua a numeração do Movidesk: os migrados mantêm o número
-- original e o AUTO_INCREMENT parte do maior número migrado + 1.
-- justificativa: complemento do status (ex.: 'retorno_cliente' em 'aguardando').
-- cobrar_cliente: sem uso desde 15/12/2026 (HD-35, todo atendimento é cobrado); a coluna ficou no banco.
-- token_resposta: código do endereço de resposta (chamado-<id>-<token>@...).
CREATE TABLE chamados (
    id INT AUTO_INCREMENT PRIMARY KEY,
    empresa_id INT NOT NULL,
    departamento_id INT NULL,
    solicitante_id INT NOT NULL,
    crm_contrato_id INT NULL,
    assunto VARCHAR(255) NOT NULL,
    servico_id INT NULL,
    categoria_id INT NULL,
    urgencia ENUM('baixa','media','alta','urgente') NULL,
    status ENUM('novo','em_atendimento','aguardando','resolvido','fechado','cancelado') NOT NULL DEFAULT 'novo',
    justificativa VARCHAR(50) NULL,
    equipe_id INT NULL,
    responsavel_id INT NULL,
    cobrar_cliente TINYINT(1) NOT NULL DEFAULT 1,
    token_resposta CHAR(10) NOT NULL,
    aguardando_desde DATETIME NULL,
    resolvido_em DATETIME NULL,
    fechado_em DATETIME NULL,
    ultima_acao_em DATETIME NULL,
    origem ENUM('portal','equipe','movidesk') NOT NULL DEFAULT 'portal',
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_chamados_status (status, responsavel_id),
    KEY ix_chamados_empresa (empresa_id, status),
    FOREIGN KEY (empresa_id) REFERENCES empresas(id),
    FOREIGN KEY (departamento_id) REFERENCES departamentos(id),
    FOREIGN KEY (solicitante_id) REFERENCES usuarios(id),
    FOREIGN KEY (servico_id) REFERENCES servicos(id),
    FOREIGN KEY (categoria_id) REFERENCES categorias(id),
    FOREIGN KEY (equipe_id) REFERENCES equipes(id),
    FOREIGN KEY (responsavel_id) REFERENCES usuarios(id)
);

CREATE TABLE chamado_copias (
    id INT AUTO_INCREMENT PRIMARY KEY,
    chamado_id INT NOT NULL,
    email VARCHAR(190) NOT NULL,
    usuario_id INT NULL,
    FOREIGN KEY (chamado_id) REFERENCES chamados(id),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

-- Ações. autor_id nulo = sistema. publica = 0: ação interna (o cliente não vê nem recebe).
CREATE TABLE chamado_acoes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    chamado_id INT NOT NULL,
    autor_id INT NULL,
    publica TINYINT(1) NOT NULL DEFAULT 1,
    texto_html MEDIUMTEXT NOT NULL,
    origem ENUM('portal','equipe','email','sistema','movidesk') NOT NULL,
    email_recebido_id INT NULL,
    movidesk_id VARCHAR(64) NULL,
    emails_copia VARCHAR(1000) NULL,           -- em cópia automática em todo ticket novo da empresa (migração 012)
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY ix_acoes_chamado (chamado_id, criado_em),
    FULLTEXT KEY ft_acoes_texto (texto_html),
    FOREIGN KEY (chamado_id) REFERENCES chamados(id),
    FOREIGN KEY (autor_id) REFERENCES usuarios(id)
);

-- Anexos. arquivo = caminho relativo em ~/helpdesk-anexos (fora do Git e da pasta pública).
-- inline = 1: imagem colada no texto (vai no corpo do e-mail).
CREATE TABLE anexos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    acao_id INT NOT NULL,
    nome_original VARCHAR(255) NOT NULL,
    arquivo VARCHAR(255) NOT NULL,
    mime VARCHAR(100) NOT NULL,
    tamanho INT NOT NULL,
    inline TINYINT(1) NOT NULL DEFAULT 0,
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (acao_id) REFERENCES chamado_acoes(id)
);

-- Apontamentos de horas: base da fatura (CRM) e do pagamento dos consultores.
-- minutos = fim − início quando os dois existem; senão, informado.
CREATE TABLE apontamentos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    chamado_id INT NOT NULL,
    acao_id INT NULL,
    consultor_id INT NOT NULL,
    data DATE NOT NULL,
    inicio TIME NULL,
    fim TIME NULL,
    minutos INT NOT NULL,
    tipo_hora_id INT NOT NULL,
    movidesk_id VARCHAR(64) NULL,
    emails_copia VARCHAR(1000) NULL,           -- em cópia automática em todo ticket novo da empresa (migração 012)
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY ix_apont_data (data, consultor_id),
    FOREIGN KEY (chamado_id) REFERENCES chamados(id),
    FOREIGN KEY (acao_id) REFERENCES chamado_acoes(id),
    FOREIGN KEY (consultor_id) REFERENCES usuarios(id),
    FOREIGN KEY (tipo_hora_id) REFERENCES tipos_hora(id)
);

-- Histórico (botão "Detalhes"): mudanças de status, responsável e classificação.
-- autor_id nulo = sistema (ex.: motivo 'Encerrado por falta de interação').
CREATE TABLE chamado_historico (
    id INT AUTO_INCREMENT PRIMARY KEY,
    chamado_id INT NOT NULL,
    campo ENUM('status','responsavel','servico','categoria','urgencia','cobrar_cliente','apontamento','email') NOT NULL,
    valor_anterior VARCHAR(150) NULL,
    valor_novo VARCHAR(150) NULL,
    autor_id INT NULL,
    motivo VARCHAR(255) NULL,
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (chamado_id) REFERENCES chamados(id),
    FOREIGN KEY (autor_id) REFERENCES usuarios(id)
);

-- Concordo / Não concordo do e-mail de resolução (links sem login, uso único).
CREATE TABLE aprovacoes_resolucao (
    id INT AUTO_INCREMENT PRIMARY KEY,
    chamado_id INT NOT NULL,
    token_hash CHAR(64) NOT NULL,
    resposta ENUM('concordo','nao_concordo') NULL,
    respondido_em DATETIME NULL,
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (chamado_id) REFERENCES chamados(id)
);

-- E-mails recebidos pelo webhook do Postmark. Todo e-mail fica guardado, gravado ou não.
CREATE TABLE emails_recebidos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    message_id VARCHAR(190) NULL,
    remetente VARCHAR(190) NOT NULL,
    destinatario VARCHAR(190) NOT NULL,
    assunto VARCHAR(255) NULL,
    texto_resposta MEDIUMTEXT NULL,
    conteudo_bruto LONGTEXT NOT NULL,
    chamado_id INT NULL,
    acao_id INT NULL,
    status ENUM('processado','em_revisao','descartado','fechado_avisado','recebendo') NOT NULL,
    motivo VARCHAR(100) NULL,
    revisado_por INT NULL,
    recebido_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY ux_emails_message (message_id),
    FOREIGN KEY (chamado_id) REFERENCES chamados(id),
    FOREIGN KEY (revisado_por) REFERENCES usuarios(id)
);

-- Fila de envio (processada pelo cron). Nada é enviado direto da tela.
-- status: suspenso = gerado com o envio desligado (só conferência); cancelado = não sai.
-- enviar_apos: espera (e-mail de atribuição) e intervalo entre tentativas. anexos: ids de anexos (JSON).
CREATE TABLE fila_email (
    id INT AUTO_INCREMENT PRIMARY KEY,
    chamado_id INT NULL,
    acao_id INT NULL,
    tipo ENUM('registrado','atribuido','interacao','resolvido','fechado_aviso','acesso','senha','resposta_cliente','chamado_novo') NOT NULL,
    para VARCHAR(190) NOT NULL,
    cc TEXT NULL,
    assunto VARCHAR(255) NOT NULL,
    corpo_html MEDIUMTEXT NOT NULL,
    reply_to VARCHAR(190) NULL,
    anexos TEXT NULL,
    enviar_apos DATETIME NULL,
    para_original VARCHAR(500) NULL,
    status ENUM('pendente','enviado','erro','suspenso','cancelado') NOT NULL DEFAULT 'pendente',
    tentativas INT NOT NULL DEFAULT 0,
    erro TEXT NULL,
    postmark_id VARCHAR(64) NULL,
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    enviado_em DATETIME NULL,
    KEY ix_fila_status (status, criado_em),
    FOREIGN KEY (chamado_id) REFERENCES chamados(id)
);

-- Mural de avisos aos clientes (portal). empresa_id NULL = todos os clientes.
CREATE TABLE avisos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    titulo VARCHAR(150) NOT NULL,
    texto TEXT NULL,
    empresa_id INT NULL,               -- NULL = todos os clientes
    link VARCHAR(500) NULL,
    arquivo VARCHAR(80) NULL,          -- AAAA-MM/hash.ext na pasta de anexos
    arquivo_nome VARCHAR(200) NULL,
    arquivo_mime VARCHAR(100) NULL,
    autor_id INT NOT NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (autor_id) REFERENCES usuarios(id),
    CONSTRAINT fk_avisos_empresa FOREIGN KEY (empresa_id) REFERENCES empresas(id)
);

-- Acessos dos clientes (migração 003): senha e observações criptografadas (AES-256-GCM, chave ACESSOS_CHAVE no config)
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


CREATE TABLE parametros (
    chave VARCHAR(60) PRIMARY KEY,
    valor VARCHAR(255) NOT NULL,
    descricao VARCHAR(255) NULL
);

INSERT INTO parametros (chave, valor, descricao) VALUES
('prazo_aguardando_dias', '5', 'Dias corridos em Aguardando retorno até virar Resolvido (sem e-mail)'),
('prazo_fechamento_dias', '5', 'Dias corridos em Resolvido até virar Fechado'),
('anexo_max_mb', '20', 'Tamanho máximo de cada anexo'),
('avisar_resposta_fechado', '1', 'Avisar por e-mail quem responde a chamado fechado'),
('email_atribuicao_minutos', '5', 'Minutos de espera antes do e-mail "consultor responsável" (troca rápida não gera dois e-mails)'),
('email_resposta_cliente', '1', 'Avisar o responsável por e-mail quando o cliente responde (sem responsável: administradores)'),
('email_chamado_novo', '1', 'Avisar os administradores por e-mail quando entra chamado novo (os consultores são avisados nas telas)');
