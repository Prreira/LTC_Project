USE [master];
GO
IF DB_ID(N'LTC_Presencas') IS NOT NULL
BEGIN
    RAISERROR(N'A base LTC_Presencas já existe. Este script destina-se a uma instalação nova.', 10, 1) WITH NOWAIT;
    SET NOEXEC ON;
END;
GO
CREATE DATABASE [LTC_Presencas];
GO
USE [LTC_Presencas];
GO
IF DB_NAME() <> N'LTC_Presencas'
BEGIN
    RAISERROR(N'A instalação exige a base LTC_Presencas.', 10, 1) WITH NOWAIT;
    SET NOEXEC ON;
END;
GO
SET ANSI_NULLS ON;
SET QUOTED_IDENTIFIER ON;
SET XACT_ABORT ON;
GO

-- 1. Dados de base
BEGIN TRANSACTION;

CREATE TABLE dbo.docentes (
    numero_mecanografico CHAR(6) NOT NULL,
    nome NVARCHAR(120) NOT NULL,
    email NVARCHAR(254) NOT NULL,
    ativo BIT NOT NULL,
    CONSTRAINT PK_docentes PRIMARY KEY (numero_mecanografico),
    CONSTRAINT UQ_docentes_email UNIQUE (email)
);

CREATE TABLE dbo.disciplinas (
    codigo_disciplina VARCHAR(20) NOT NULL,
    nome NVARCHAR(120) NOT NULL,
    ano TINYINT NOT NULL,
    semestre TINYINT NOT NULL,
    CONSTRAINT PK_disciplinas PRIMARY KEY (codigo_disciplina),
    CONSTRAINT CK_disciplinas_ano CHECK (ano >= 1 AND ano <= 3),
    CONSTRAINT CK_disciplinas_semestre CHECK (semestre = 2 OR semestre = 1)
);

CREATE TABLE dbo.turmas (
    codigo_turma VARCHAR(20) NOT NULL,
    curso NVARCHAR(120) NOT NULL,
    ano TINYINT NOT NULL,
    CONSTRAINT PK_turmas PRIMARY KEY (codigo_turma),
    CONSTRAINT CK_turmas_ano CHECK (ano >= 1 AND ano <= 3)
);

CREATE TABLE dbo.salas (
    codigo_sala VARCHAR(20) NOT NULL,
    edificio NVARCHAR(120) NOT NULL,
    capacidade INT NOT NULL,
    CONSTRAINT PK_salas PRIMARY KEY (codigo_sala),
    CONSTRAINT CK_salas_capacidade CHECK (capacidade > 0)
);

-- 2. Planeamento das aulas
CREATE TABLE dbo.atribuicoes (
    numero_mecanografico CHAR(6) NOT NULL,
    codigo_disciplina VARCHAR(20) NOT NULL,
    codigo_turma VARCHAR(20) NOT NULL,
    CONSTRAINT PK_atribuicoes PRIMARY KEY (codigo_disciplina, codigo_turma),
    CONSTRAINT UQ_atribuicoes_disciplina_turma_docente UNIQUE (codigo_disciplina, codigo_turma, numero_mecanografico),
    CONSTRAINT FK_atribuicoes_disciplinas FOREIGN KEY (codigo_disciplina)
        REFERENCES dbo.disciplinas (codigo_disciplina),
    CONSTRAINT FK_atribuicoes_docentes FOREIGN KEY (numero_mecanografico)
        REFERENCES dbo.docentes (numero_mecanografico),
    CONSTRAINT FK_atribuicoes_turmas FOREIGN KEY (codigo_turma)
        REFERENCES dbo.turmas (codigo_turma)
);

CREATE TABLE dbo.horarios (
    codigo_horario VARCHAR(20) NOT NULL,
    numero_mecanografico CHAR(6) NOT NULL,
    codigo_disciplina VARCHAR(20) NOT NULL,
    codigo_turma VARCHAR(20) NOT NULL,
    codigo_sala VARCHAR(20) NOT NULL,
    dia_semana TINYINT NOT NULL,
    hora_inicio TIME(0) NOT NULL,
    hora_fim TIME(0) NOT NULL,
    data_inicio DATE NOT NULL,
    data_fim DATE NOT NULL,
    CONSTRAINT PK_horarios PRIMARY KEY (codigo_horario),
    CONSTRAINT FK_horarios_atribuicoes FOREIGN KEY (codigo_disciplina, codigo_turma, numero_mecanografico)
        REFERENCES dbo.atribuicoes (codigo_disciplina, codigo_turma, numero_mecanografico),
    CONSTRAINT FK_horarios_salas FOREIGN KEY (codigo_sala)
        REFERENCES dbo.salas (codigo_sala),
    CONSTRAINT CK_horarios_datas CHECK (data_inicio <= data_fim),
    CONSTRAINT CK_horarios_dia_semana CHECK (dia_semana >= 1 AND dia_semana <= 7),
    CONSTRAINT CK_horarios_horas CHECK (hora_inicio < hora_fim)
);

CREATE TABLE dbo.aulas (
    codigo_aula VARCHAR(20) NOT NULL,
    codigo_horario VARCHAR(20) NOT NULL,
    data_aula DATE NOT NULL,
    estado VARCHAR(10) NOT NULL,
    CONSTRAINT PK_aulas PRIMARY KEY (codigo_aula),
    CONSTRAINT UQ_aulas_horario_data UNIQUE (codigo_horario, data_aula),
    CONSTRAINT FK_aulas_horarios FOREIGN KEY (codigo_horario)
        REFERENCES dbo.horarios (codigo_horario),
    CONSTRAINT CK_aulas_estado CHECK (estado = 'CANCELADA' OR estado = 'REALIZADA' OR estado = 'PREVISTA')
);

-- 3. Contas e ativações
CREATE TABLE dbo.contas (
    id_conta INT IDENTITY(1,1) NOT NULL,
    utilizador NVARCHAR(64) NOT NULL,
    perfil VARCHAR(15) NOT NULL,
    numero_mecanografico CHAR(6) NULL,
    palavra_passe_hash VARCHAR(255) NULL,

    CONSTRAINT PK_contas PRIMARY KEY (id_conta),
    CONSTRAINT UQ_contas_utilizador UNIQUE (utilizador),
    CONSTRAINT FK_contas_docentes FOREIGN KEY (numero_mecanografico)
        REFERENCES dbo.docentes (numero_mecanografico),
    CONSTRAINT CK_contas_perfil CHECK (
        (perfil = 'ADMINISTRADOR' AND numero_mecanografico IS NULL
            AND palavra_passe_hash IS NOT NULL)
        OR
        (perfil = 'DOCENTE' AND numero_mecanografico IS NOT NULL
            AND utilizador = numero_mecanografico)
    )
);

CREATE UNIQUE INDEX UX_contas_docente
    ON dbo.contas (numero_mecanografico)
    WHERE numero_mecanografico IS NOT NULL;
GO

CREATE TABLE dbo.ativacoes_conta (
    id_ativacao INT IDENTITY(1,1) NOT NULL,
    id_conta INT NOT NULL,
    codigo_hash CHAR(64) NOT NULL,
    criada_utc DATETIME2(0) NOT NULL,
    expira_utc DATETIME2(0) NOT NULL,
    utilizada_utc DATETIME2(0) NULL,
    invalidada_utc DATETIME2(0) NULL,

    CONSTRAINT PK_ativacoes_conta PRIMARY KEY (id_ativacao),
    CONSTRAINT UQ_ativacoes_codigo_hash UNIQUE (codigo_hash),
    CONSTRAINT FK_ativacoes_conta FOREIGN KEY (id_conta)
        REFERENCES dbo.contas (id_conta),
    CONSTRAINT CK_ativacoes_validade CHECK (expira_utc > criada_utc)
);
GO

-- 4. Presenças e histórico administrativo
CREATE TABLE dbo.presencas (
    id_presenca INT IDENTITY(1,1) NOT NULL,
    numero_mecanografico CHAR(6) NOT NULL,
    codigo_aula VARCHAR(20) NOT NULL,
    instante_presenca_utc DATETIME2(0) NOT NULL,
    instante_registo_utc DATETIME2(0) NOT NULL
        CONSTRAINT DF_presencas_instante_registo DEFAULT SYSUTCDATETIME(),
    estado VARCHAR(10) NOT NULL,
    origem VARCHAR(15) NOT NULL,
    motivo NVARCHAR(255) NULL,
    id_administrador INT NULL,

    CONSTRAINT PK_presencas PRIMARY KEY (id_presenca),
    CONSTRAINT UQ_presencas_docente_aula UNIQUE (numero_mecanografico, codigo_aula),
    CONSTRAINT FK_presencas_docentes FOREIGN KEY (numero_mecanografico)
        REFERENCES dbo.docentes (numero_mecanografico),
    CONSTRAINT FK_presencas_aulas FOREIGN KEY (codigo_aula)
        REFERENCES dbo.aulas (codigo_aula),
    CONSTRAINT FK_presencas_administrador FOREIGN KEY (id_administrador)
        REFERENCES dbo.contas (id_conta),
    CONSTRAINT CK_presencas_estado CHECK (estado IN ('REGISTADA', 'ANULADA')),
    CONSTRAINT CK_presencas_origem CHECK (
        (origem = 'JAVA' AND id_administrador IS NULL)
        OR
        (origem = 'ADMINISTRACAO' AND id_administrador IS NOT NULL)
    )
);
GO

CREATE TABLE dbo.historico_presencas (
    id_historico INT IDENTITY(1,1) NOT NULL,
    id_presenca INT NOT NULL,
    estado_anterior VARCHAR(10) NULL,
    estado_novo VARCHAR(10) NOT NULL,
    motivo NVARCHAR(255) NOT NULL,
    id_administrador INT NOT NULL,
    instante_alteracao_utc DATETIME2(0) NOT NULL
        CONSTRAINT DF_historico_presencas_instante DEFAULT SYSUTCDATETIME(),

    CONSTRAINT PK_historico_presencas PRIMARY KEY (id_historico),
    CONSTRAINT FK_historico_presencas_presenca FOREIGN KEY (id_presenca)
        REFERENCES dbo.presencas (id_presenca),
    CONSTRAINT FK_historico_presencas_admin FOREIGN KEY (id_administrador)
        REFERENCES dbo.contas (id_conta),
    CONSTRAINT CK_historico_presencas_transicao CHECK (
        (estado_anterior IS NULL AND estado_novo = 'REGISTADA')
        OR (estado_anterior IS NOT NULL AND (
            (estado_anterior = 'REGISTADA' AND estado_novo = 'ANULADA')
            OR (estado_anterior = 'ANULADA' AND estado_novo = 'REGISTADA')
        ))
    )
);
CREATE INDEX IX_historico_presencas_presenca ON dbo.historico_presencas (id_presenca);

CREATE TABLE dbo.historico_aulas (
    id_historico INT IDENTITY(1,1) NOT NULL,
    codigo_aula VARCHAR(20) NOT NULL,
    estado_anterior VARCHAR(10) NOT NULL,
    estado_novo VARCHAR(10) NOT NULL,
    motivo NVARCHAR(255) NULL,
    id_administrador INT NOT NULL,
    instante_alteracao_utc DATETIME2(0) NOT NULL
        CONSTRAINT DF_historico_aulas_instante DEFAULT SYSUTCDATETIME(),
    data_anterior DATE NULL,
    data_nova DATE NULL,

    CONSTRAINT PK_historico_aulas PRIMARY KEY (id_historico),
    CONSTRAINT FK_historico_aulas_aula FOREIGN KEY (codigo_aula)
        REFERENCES dbo.aulas (codigo_aula),
    CONSTRAINT FK_historico_aulas_admin FOREIGN KEY (id_administrador)
        REFERENCES dbo.contas (id_conta),
    CONSTRAINT CK_historico_aulas_transicao CHECK (
        estado_anterior = 'PREVISTA'
        AND (
            (data_anterior IS NULL AND data_nova IS NULL AND (
                estado_novo = 'REALIZADA'
                OR (estado_novo = 'CANCELADA' AND motivo IS NOT NULL AND LEN(motivo) > 0)
            ))
            OR (estado_novo = 'PREVISTA' AND data_anterior IS NOT NULL
                AND data_nova IS NOT NULL AND data_anterior <> data_nova)
        )
    )
);
CREATE INDEX IX_historico_aulas_codigo ON dbo.historico_aulas (codigo_aula);

COMMIT TRANSACTION;
GO
SET NOEXEC OFF;
GO
