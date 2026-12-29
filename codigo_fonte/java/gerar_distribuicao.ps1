param([switch]$Offline)

$ErrorActionPreference = 'Stop'
$raizProjeto = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$pastaAplicacao = Join-Path $raizProjeto 'aplicacao_java'
$pastaRuntime = Join-Path $pastaAplicacao 'runtime'
$javaRuntime = Join-Path $pastaRuntime 'bin\java.exe'
$jar = Join-Path $pastaAplicacao 'PresencasDocentes.jar'

$maven = @('-f', (Join-Path $PSScriptRoot 'pom.xml'), 'package')
if ($Offline) { $maven = @('-o') + $maven }
& mvn @maven
if ($LASTEXITCODE -ne 0) { throw 'Falhou a construção do JAR.' }

if (!(Test-Path -LiteralPath $javaRuntime -PathType Leaf)) {
    if (Test-Path -LiteralPath $pastaRuntime) {
        throw 'A pasta runtime está incompleta. Move-a antes de voltar a gerar a distribuição.'
    }

    $runtimeGerado = Join-Path $PSScriptRoot ('target\runtime_' + [guid]::NewGuid().ToString('N'))
    $modulos = 'java.desktop,java.management,java.naming,java.security.jgss,java.sql,jdk.crypto.ec,jdk.charsets,jdk.localedata'
    $opcoesRuntime = @('--add-modules', $modulos, '--include-locales=en,pt', '--compress=zip-6',
                      '--no-header-files', '--no-man-pages', '--output', $runtimeGerado)
    & jlink @opcoesRuntime
    if ($LASTEXITCODE -ne 0) { throw 'Falhou a criação do runtime Java.' }
    Move-Item -LiteralPath $runtimeGerado -Destination $pastaRuntime
}

Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'target\PresencasDocentes.jar') -Destination $jar
& $javaRuntime -jar $jar --ajuda
if ($LASTEXITCODE -ne 0) { throw 'O JAR não arrancou com o runtime empacotado.' }
