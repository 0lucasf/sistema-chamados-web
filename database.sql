-- Garante UTF-8 na importação mesmo se o cliente MySQL/MariaDB
-- estiver com charset padrão latin1 (senão os acentos dos
-- exemplos entram duplicados: "Pão" vira "PÃ£o").
SET NAMES utf8mb4;

-- Sistema de Chamados de Suporte
-- MySQL 8 / MariaDB 10.4+
-- Importar: mysql -u root -p < database.sql
--
-- Banco já existente, de antes do login com papéis? Este arquivo não
-- migra estrutura antiga (CREATE TABLE IF NOT EXISTS não altera tabela
-- que já existe). Faça backup e rode uma vez, ajustando os usuários:
--   CREATE TABLE usuarios ( ... igual à definição abaixo ... );
--   ALTER TABLE chamados
--       ADD COLUMN solicitante_id INT UNSIGNED NULL AFTER solicitante,
--       ADD CONSTRAINT fk_chamado_solicitante
--           FOREIGN KEY (solicitante_id) REFERENCES usuarios (id)
--           ON DELETE SET NULL;
--   ALTER TABLE chamado_historico
--       ADD COLUMN usuario_id INT UNSIGNED NULL AFTER autor,
--       ADD CONSTRAINT fk_hist_usuario
--           FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
--           ON DELETE SET NULL;
-- Chamados antigos ficam com solicitante_id NULL: técnico e admin
-- enxergam, solicitante só enxerga os próprios.

CREATE DATABASE IF NOT EXISTS sistema_chamados
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE sistema_chamados;

-- Quem usa o sistema, com papel:
--   solicitante = abre chamado e acompanha/comenta/cancela os próprios
--   tecnico     = atende todos (status e comentários), sem cancelar
--                 nem reabrir chamado encerrado
--   admin       = tudo, incluindo cancelar e reabrir
CREATE TABLE IF NOT EXISTS usuarios (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome       VARCHAR(100) NOT NULL,
    email      VARCHAR(150) NOT NULL UNIQUE,
    senha_hash VARCHAR(255) NOT NULL,
    papel      ENUM('solicitante', 'tecnico', 'admin')
               NOT NULL DEFAULT 'solicitante',
    ativo      TINYINT(1) NOT NULL DEFAULT 1,
    criado_em  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS chamados (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    titulo         VARCHAR(150) NOT NULL,
    descricao      TEXT NOT NULL,
    -- Nome de quem pediu, gravado na abertura (continua legível mesmo
    -- se o usuário for desativado depois). Quem pode ver/mexer é
    -- decidido pelo solicitante_id, não por este texto.
    solicitante    VARCHAR(100) NOT NULL,
    solicitante_id INT UNSIGNED NULL,
    setor          VARCHAR(80)  NOT NULL,
    categoria      ENUM('computador', 'rede', 'impressora', 'sistema', 'outro')
                   NOT NULL DEFAULT 'outro',
    prioridade     ENUM('baixa', 'media', 'alta') NOT NULL DEFAULT 'media',
    status         ENUM('aberto', 'em_andamento', 'aguardando', 'resolvido', 'cancelado')
                   NOT NULL DEFAULT 'aberto',
    prazo_em       DATETIME NOT NULL,
    criado_em      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                   ON UPDATE CURRENT_TIMESTAMP,
    resolvido_em   DATETIME NULL,
    CONSTRAINT fk_chamado_solicitante
        FOREIGN KEY (solicitante_id) REFERENCES usuarios (id)
        ON DELETE SET NULL,
    INDEX idx_status (status),
    INDEX idx_prioridade (prioridade),
    INDEX idx_prazo (prazo_em),
    INDEX idx_solicitante (solicitante_id)
) ENGINE = InnoDB;

-- Cada mudança de status e cada comentário viram uma linha aqui,
-- para dar para acompanhar o andamento do chamado depois.
-- autor é o nome na época; usuario_id liga à conta que fez a ação
-- (NULL só em registro antigo, de antes do login).
CREATE TABLE IF NOT EXISTS chamado_historico (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    chamado_id  INT UNSIGNED NOT NULL,
    autor       VARCHAR(100) NOT NULL,
    usuario_id  INT UNSIGNED NULL,
    texto       TEXT NOT NULL,
    criado_em   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_hist_chamado
        FOREIGN KEY (chamado_id) REFERENCES chamados (id)
        ON DELETE CASCADE,
    CONSTRAINT fk_hist_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
        ON DELETE SET NULL,
    INDEX idx_hist_chamado (chamado_id)
) ENGINE = InnoDB;

-- Usuários de exemplo (fictícios, um de cada papel; troque as senhas
-- em uso real). Reimportar não sobrescreve senha já trocada.
--   admin@exemplo.com        / admin123
--   tecnico@exemplo.com      / tecnico123
--   solicitante@exemplo.com  / solicitante123
INSERT INTO usuarios (nome, email, senha_hash, papel) VALUES
    ('Administradora do suporte', 'admin@exemplo.com',
     '$2y$10$0fX1FVOOYa/sGKO/7xL.8uKa1Chc62Pp/QsMAF.wmTniZX8hPYaFK', 'admin'),
    ('Técnico de suporte', 'tecnico@exemplo.com',
     '$2y$10$5PIEaBUsSdy2Tl3vNGEEoeax0.i6Cn0GeFX78yBzGzPBnFfvVA0UO', 'tecnico'),
    ('Professora solicitante', 'solicitante@exemplo.com',
     '$2y$10$40RKnrGSavFaExzwtCuCW.h1bfMhA28v9TS2FsxK/dYTb23uPIIi.', 'solicitante')
ON DUPLICATE KEY UPDATE nome = VALUES(nome);

-- Exemplos pensando no suporte de uma escola: laboratório sem
-- internet, impressora da secretaria, projetor da sala etc.
-- Os prazos seguem a regra do sistema: alta = 4h, média = 24h, baixa = 72h.
-- Só entram se a tabela estiver vazia: importar de novo não duplica.
INSERT INTO chamados
    (titulo, descricao, solicitante, setor, categoria, prioridade, status, prazo_em, criado_em, resolvido_em)
SELECT * FROM (
    SELECT 'Laboratório de informática sem internet',
     'Os 20 computadores do laboratório ficaram sem acesso à internet depois da queda de energia de ontem. O roteador liga, mas não distribui IP.',
     'Prof. Marcelo', 'Laboratório de Informática', 'rede', 'alta', 'em_andamento',
     DATE_ADD(NOW(), INTERVAL 2 HOUR), DATE_SUB(NOW(), INTERVAL 2 HOUR), NULL
    UNION ALL SELECT 'Impressora da secretaria atolando papel',
     'A impressora multifuncional está atolando papel em quase toda impressão, principalmente com folha A4 comum.',
     'Dona Rita', 'Secretaria', 'impressora', 'media', 'aberto',
     DATE_ADD(NOW(), INTERVAL 20 HOUR), DATE_SUB(NOW(), INTERVAL 4 HOUR), NULL
    UNION ALL SELECT 'Projetor da sala 7 com imagem falhando',
     'A imagem do projetor fica piscando e às vezes some. Já troquei o cabo HDMI e continuou.',
     'Prof. Ana Paula', 'Sala 7', 'outro', 'media', 'aberto',
     DATE_ADD(NOW(), INTERVAL 1 DAY), NOW(), NULL
    UNION ALL SELECT 'Instalar editor de texto nos PCs da biblioteca',
     'Preciso do LibreOffice instalado nos 4 computadores da biblioteca para os alunos fazerem os trabalhos.',
     'Bibliotecária Carla', 'Biblioteca', 'sistema', 'baixa', 'aguardando',
     DATE_ADD(NOW(), INTERVAL 3 DAY), DATE_SUB(NOW(), INTERVAL 1 DAY), NULL
    UNION ALL SELECT 'Computador da coordenação não liga',
     'O PC da coordenação não dá sinal ao apertar o botão. Testei em outra tomada e nada.',
     'Coordenadora Sônia', 'Coordenação', 'computador', 'alta', 'resolvido',
     DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY),
     DATE_SUB(NOW(), INTERVAL 1 DAY)
) AS exemplos
WHERE NOT EXISTS (SELECT 1 FROM chamados);

-- Os chamados de exemplo pertencem à solicitante de exemplo, para ela
-- enxergar a lista ao entrar. Só os títulos de exemplo são ligados;
-- chamado real sem dono (de antes do login) não é atribuído a ninguém.
UPDATE chamados
   SET solicitante_id = (SELECT id FROM usuarios
                          WHERE email = 'solicitante@exemplo.com')
 WHERE solicitante_id IS NULL
   AND titulo IN (
       'Laboratório de informática sem internet',
       'Impressora da secretaria atolando papel',
       'Projetor da sala 7 com imagem falhando',
       'Instalar editor de texto nos PCs da biblioteca',
       'Computador da coordenação não liga'
   );
