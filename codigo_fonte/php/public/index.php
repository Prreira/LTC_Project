<?php
require_once __DIR__ . '/../apresentacao.php';

require_once __DIR__ . '/../ligacao.php';
require_once __DIR__ . '/../validacao_administracao.php';

session_start();

$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_SESSION['admin_id'])) {
    $utilizador = campoFormulario('utilizador');
    $palavraPasse = $_POST['palavra_passe'] ?? '';

    $ligacao = ligar_bd();
    $consulta = $ligacao->prepare(
        'SELECT id_conta, utilizador, palavra_passe_hash
         FROM dbo.contas
         WHERE utilizador = ? AND perfil = ?'
    );
    $consulta->execute([$utilizador, 'ADMINISTRADOR']);
    $conta = $consulta->fetch(PDO::FETCH_ASSOC);

    if ($conta && is_string($palavraPasse) && strlen($palavraPasse) <= 72
        && password_verify($palavraPasse, $conta['palavra_passe_hash'])) {
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int) $conta['id_conta'];
        $_SESSION['admin_utilizador'] = $conta['utilizador'];

        header('Location: index.php');
        exit;
    }

    $erro = 'Utilizador ou palavra-passe inválidos.';
}

cabecalhoPagina('Portal de presenças');
?>

<?php if (isset($_SESSION['admin_id'])): ?>
    <p>Sessão iniciada como <?= htmlspecialchars($_SESSION['admin_utilizador']) ?>.</p>
    <form method="post" action="terminar_sessao.php">
        <?php campoCsrf(tokenFormulario('csrf_sessao')); ?>
        <button type="submit">Terminar sessão</button>
    </form>
    <p><a href="presencas.php">Consultar presenças</a></p>
    <p><a href="indicadores.php">Indicadores de presenças</a></p>
    <p><a href="aulas.php">Gerir aulas</a></p>
    <p><a href="horarios.php">Gerir horários</a></p>
    <p><a href="atribuicoes.php">Gerir atribuições</a></p>
    <p><a href="catalogo.php?tipo=turmas">Gerir turmas</a></p>
    <p><a href="catalogo.php?tipo=disciplinas">Gerir disciplinas</a></p>
    <p><a href="catalogo.php?tipo=salas">Gerir salas</a></p>
    <p><a href="docentes.php">Gerir docentes</a></p>
<?php else: ?>
    <?php mensagensPagina($erro); ?>

    <form method="post">
        <p>
            <label>Utilizador
                <input name="utilizador" autocomplete="username" required>
            </label>
        </p>
        <p>
            <label>Palavra-passe
                <input type="password" name="palavra_passe"
                       autocomplete="current-password" required>
            </label>
        </p>
        <button type="submit">Entrar</button>
    </form>
<?php endif; ?>
</body>
</html>
