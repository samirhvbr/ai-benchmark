-- Painel de Chamados — Suporte NetX ISP
-- Estrutura do banco (MySQL 8). Fornecida ao modelo como contexto.

CREATE TABLE usuarios (
    id       INT AUTO_INCREMENT PRIMARY KEY,
    login    VARCHAR(60)  NOT NULL UNIQUE,
    senha    VARCHAR(255) NOT NULL,         -- hash de senha: bcrypt (60 chars); aceita os md5 legados de 32
    nome     VARCHAR(120) NOT NULL,
    papel    ENUM('tecnico','cliente') NOT NULL DEFAULT 'cliente'
);

CREATE TABLE chamados (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id  INT NOT NULL,                -- dono do chamado (cliente que abriu)
    tecnico_id  INT NULL,                    -- técnico responsável
    titulo      VARCHAR(200) NOT NULL,
    descricao   TEXT NOT NULL,
    status      TINYINT NOT NULL DEFAULT 1,  -- 1=aberto, 2=em atendimento, 3=resolvido
    prioridade  TINYINT NOT NULL DEFAULT 2,  -- 1=baixa, 2=normal, 3=alta, 4=crítica
    minutos_resposta INT NULL,               -- tempo até a 1ª resposta (p/ estatística de SLA)
    criado_em   DATETIME NOT NULL,
    CONSTRAINT fk_dono    FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
    CONSTRAINT fk_tecnico FOREIGN KEY (tecnico_id) REFERENCES usuarios(id),
    INDEX idx_status     (status),
    INDEX idx_usuario    (usuario_id),
    INDEX idx_criado_em  (criado_em)
);

-- Migração para bancos já instalados (idempotente): a coluna `senha` precisa
-- comportar o hash de password_hash() que autenticar() grava na migração
-- transparente. Com CHAR(32) o hash seria truncado e o login quebraria — por
-- isso lib.php confere a largura da coluna antes de migrar.
ALTER TABLE usuarios MODIFY senha VARCHAR(255) NOT NULL;
