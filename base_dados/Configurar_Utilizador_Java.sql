USE [LTC_Presencas];
GO

IF DB_NAME() <> N'LTC_Presencas'
    THROW 50000, N'Executa este script na base LTC_Presencas.', 1;
IF SUSER_ID(N'ltc_java') IS NULL
    THROW 50001, N'Cria primeiro o login SQL ltc_java na instância.', 1;

IF DATABASE_PRINCIPAL_ID(N'ltc_java') IS NULL
    CREATE USER [ltc_java] FOR LOGIN [ltc_java] WITH DEFAULT_SCHEMA = [dbo];

GRANT SELECT ON OBJECT::dbo.docentes TO [ltc_java];
GRANT SELECT ON OBJECT::dbo.contas (numero_mecanografico, perfil, palavra_passe_hash) TO [ltc_java];
GRANT SELECT ON OBJECT::dbo.horarios TO [ltc_java];
GRANT SELECT ON OBJECT::dbo.aulas TO [ltc_java];
GRANT SELECT, INSERT ON OBJECT::dbo.presencas TO [ltc_java];
GO
