-- CPA IES — estrutura do banco (MySQL 5.7+ / MariaDB 10.3+)
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS cursos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(80) NOT NULL UNIQUE,
  periodos VARCHAR(40) NOT NULL DEFAULT ''   -- períodos ofertados, ex.: 2,4,6,8,10 (vazio = deduz das disciplinas)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS alunos (
  matricula VARCHAR(30) PRIMARY KEY,         -- como na planilha: 26.2.V.A.000
  chave VARCHAR(30) NOT NULL UNIQUE,         -- só letras/números, para o login
  nome VARCHAR(160) NOT NULL,
  curso_id INT NOT NULL,
  periodo TINYINT NOT NULL,
  turma VARCHAR(30) NOT NULL,
  FOREIGN KEY (curso_id) REFERENCES cursos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS docentes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(160) NOT NULL,
  email VARCHAR(160) NULL UNIQUE,            -- NULL = só é avaliado, não acessa AIG docente
  cpf CHAR(11) NULL,
  acesso TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS colaboradores (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(160) NOT NULL,
  cpf CHAR(11) NOT NULL,
  INDEX (cpf)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- componente curricular x docente x curso/período (base da ADD)
CREATE TABLE IF NOT EXISTS ofertas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  curso_id INT NOT NULL,
  periodo TINYINT NOT NULL,
  componente VARCHAR(200) NOT NULL,
  docente_id INT NOT NULL,
  UNIQUE KEY uq_oferta (curso_id, periodo, componente, docente_id),
  FOREIGN KEY (curso_id) REFERENCES cursos(id),
  FOREIGN KEY (docente_id) REFERENCES docentes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- QUEM respondeu (controle de duplicidade e acompanhamento). Não guarda respostas.
CREATE TABLE IF NOT EXISTS participacoes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  questionario VARCHAR(20) NOT NULL,         -- ADD | AIG_DISC | AIG_DOC | AIG_TA
  sujeito VARCHAR(40) NOT NULL,              -- código HMAC (LGPD): não guarda matrícula, e-mail nem CPF
  oferta_id INT NOT NULL DEFAULT 0,          -- só ADD
  curso_id INT NULL,
  periodo TINYINT NULL,
  situacao VARCHAR(12) NOT NULL DEFAULT 'respondida', -- respondida | nao_cursa
  criado_em DATETIME NOT NULL,
  UNIQUE KEY uq_part (questionario, sujeito, oferta_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- O QUE foi respondido. Sem vínculo com a pessoa: id aleatório, sem data/hora (não dá para cruzar com participacoes).
CREATE TABLE IF NOT EXISTS respostas (
  id CHAR(32) PRIMARY KEY,
  questionario VARCHAR(20) NOT NULL,
  curso_id INT NULL,
  periodo TINYINT NULL,
  oferta_id INT NULL,
  docente_id INT NULL,
  extra VARCHAR(255) NULL,                   -- cursos de atuação (docente) / setor (técnico)
  INDEX (questionario), INDEX (docente_id), INDEX (curso_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS respostas_itens (
  resposta_id CHAR(32) NOT NULL,
  questao VARCHAR(10) NOT NULL,
  valor TINYINT NULL,                        -- 1..5 (Likert) ou 0..10 (NPS); NULL = NSA ou texto
  nsa TINYINT(1) NOT NULL DEFAULT 0,
  texto TEXT NULL,
  PRIMARY KEY (resposta_id, questao),
  INDEX (questao),
  FOREIGN KEY (resposta_id) REFERENCES respostas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admins (
  id INT AUTO_INCREMENT PRIMARY KEY,
  usuario VARCHAR(60) NOT NULL UNIQUE,
  nome VARCHAR(120) NOT NULL,
  senha_hash VARCHAR(255) NOT NULL,
  nivel VARCHAR(10) NOT NULL DEFAULT 'admin',      -- admin (tudo) | padrao (só as áreas em permissoes)
  permissoes VARCHAR(255) NOT NULL DEFAULT '',     -- áreas separadas por vírgula
  criado_em DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS config (
  chave VARCHAR(40) PRIMARY KEY,
  valor VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tentativas_login (
  ip VARCHAR(45) NOT NULL,
  criado_em DATETIME NOT NULL,
  INDEX (ip, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Resultados que a comissão escolheu divulgar. 'dados' é um retrato (snapshot) dos números no momento da publicação.
CREATE TABLE IF NOT EXISTS publicacoes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tipo VARCHAR(20) NOT NULL,
  params VARCHAR(255) NOT NULL DEFAULT '{}',
  titulo VARCHAR(200) NOT NULL,
  texto TEXT NULL,
  dados MEDIUMTEXT NULL,
  publicado TINYINT(1) NOT NULL DEFAULT 0,
  ordem INT NOT NULL DEFAULT 0,
  atualizado_em DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Um registro por professor x curso x período (o aluno avalia cada professor uma vez, mesmo que ele dê mais de um componente)
CREATE OR REPLACE VIEW turma_docentes AS
  SELECT curso_id, periodo, docente_id, MIN(id) AS oferta_id,
         GROUP_CONCAT(componente ORDER BY componente SEPARATOR ' · ') AS componentes
  FROM ofertas GROUP BY curso_id, periodo, docente_id;
