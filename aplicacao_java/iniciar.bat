@echo off
setlocal
set "PACOTE=%~dp0"
if not exist "%PACOTE%runtime\bin\java.exe" (
    echo Runtime Java em falta. Verifica a pasta runtime.
    exit /b 1
)
if not exist "%PACOTE%PresencasDocentes.jar" (
    echo PresencasDocentes.jar em falta.
    exit /b 1
)
"%PACOTE%runtime\bin\java.exe" -jar "%PACOTE%PresencasDocentes.jar" %*
exit /b %errorlevel%
