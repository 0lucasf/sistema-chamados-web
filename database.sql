-- Garante UTF-8 na importação mesmo se o cliente MySQL/MariaDB
-- estiver com charset padrão latin1 (senão os acentos dos
-- exemplos entram duplicados: "Pão" vira "PÃ£o").
SET NAMES utf8mb4;

-- Sistema de Chamados de Suporte
-- MySQL 8 / MariaDB 10.4+
-- Importar: mysql -u root -p < database.sql

CREATE DATABASE IF NOT EXISTS sistema_chamados
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE sistema_chamados;

CREATE TABLE IF NOT EXISTS chamados (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    titulo         VARCHAR(150) NOT NULL,
    descricao      TEXT NOT NULL,
    solicitante    VARCHAR(100) NOT NULL,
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
    INDEX idx_status (status),
    INDEX idx_prioridade (prioridade),
    INDEX idx_prazo (prazo_em)
) ENGINE = InnoDB;

-- Cada mudança de status e cada comentário viram uma linha aqui,
-- para dar para acompanhar o andamento do chamado depois.
CREATE TABLE IF NOT EXISTS chamado_historico (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    chamado_id  INT UNSIGNED NOT NULL,
    autor       VARCHAR(100) NOT NULL,
    texto       TEXT NOT NULL,
    criado_em   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_hist_chamado
        FOREIGN KEY (chamado_id) REFERENCES chamados (id)
        ON DELETE CASCADE,
    INDEX idx_hist_chamado (chamado_id)
) ENGINE = InnoDB;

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
