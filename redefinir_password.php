<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/seguranca.php';
require_once __DIR__ . '/includes/layout.php';

if (estaAutenticado()) {
    header('Location: index.php');
    exit;
}

$token = trim((string) ($_GET['token'] ?? ($_POST['token'] ?? '')));
$erros = [];
$utilizadorValido = null;
$redefinida = false;

if (!($pdo instanceof PDO)) {
    $erros[] = $dbErro ?? 'Não foi possível estabelecer ligação à base de dados.';
} elseif ($token !== '' && preg_match('/^[a-f0-9]{64}$/', $token)) {
    $tokenHash = hash('sha256', $token);

    try {
        $stmtBusca = $pdo->prepare(
            'SELECT id, nome, email
             FROM utilizadores
             WHERE token_verificacao = :token_hash
               AND email_verificado = 1
               AND token_expira_em IS NOT NULL
               AND token_expira_em >= NOW()
             LIMIT 1'
        );
        $stmtBusca->execute([':token_hash' => $tokenHash]);
        $utilizadorValido = $stmtBusca->fetch() ?: null;
    } catch (PDOException $ex) {
        error_log('EduSpace Redefinir Busca Error: ' . $ex->getMessage());
        $erros[] = 'Ocorreu um erro ao validar o pedido de redefinição.';
    }
}

if ($pdo instanceof PDO && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $tokenCsrf = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : null;

    if (!validarCsrf($tokenCsrf)) {
        $erros[] = 'Pedido inválido (falha na validação de segurança CSRF). Atualize a página e tente novamente.';
    } elseif ($utilizadorValido === null) {
        $erros[] = 'A ligação de recuperação é inválida, já foi utilizada ou expirou.';
    } else {
        $novaPassword = (string) ($_POST['nova_password'] ?? '');
        $confirmarPassword = (string) ($_POST['confirmar_password'] ?? '');

        if (strlen($novaPassword) < 8) {
            $erros[] = 'A nova palavra-passe deve ter pelo menos 8 caracteres.';
        }
        if ($novaPassword !== $confirmarPassword) {
            $erros[] = 'A confirmação da palavra-passe não coincide.';
        }

        if (empty($erros)) {
            try {
                $novoHash = password_hash($novaPassword, PASSWORD_DEFAULT);

                $stmtUpd = $pdo->prepare(
                    'UPDATE utilizadores
                     SET password_hash = :password_hash,
                         token_verificacao = NULL,
                         token_expira_em = NULL
                     WHERE id = :id
                       AND token_verificacao = :token_hash
                       AND email_verificado = 1'
                );
                $stmtUpd->execute([
                    ':password_hash' => $novoHash,
                    ':id'            => (int) $utilizadorValido['id'],
                    ':token_hash'    => hash('sha256', $token),
                ]);

                if ($stmtUpd->rowCount() === 1) {
                    $stmtLimpar = $pdo->prepare('DELETE FROM tentativas_login WHERE email = :email');
                    $stmtLimpar->execute([':email' => (string) $utilizadorValido['email']]);
                    $redefinida = true;
                } else {
                    $erros[] = 'Não foi possível concluir a redefinição. Peça uma nova ligação.';
                }
            } catch (PDOException $ex) {
                error_log('EduSpace Redefinir Update Error: ' . $ex->getMessage());
                $erros[] = 'Ocorreu um erro ao atualizar a palavra-passe. Tente novamente.';
            }
        }
    }
}

renderHeader('Redefinir Palavra-passe - EduSpace');
?>
<style>
    .auth-box {
        max-width: 440px;
        margin: 12px auto 0;
    }
    .panel-body {
        padding: 18px 16px;
    }
    .form-group {
        margin-bottom: 14px;
    }
    .form-group label {
        display: block;
        margin-bottom: 5px;
        font-size: 0.89rem;
        font-weight: 600;
        color: var(--text);
    }
    .form-control {
        width: 100%;
        padding: 8px 10px;
        border: 1px solid var(--border);
        border-radius: 4px;
        font-size: 0.93rem;
        font-family: inherit;
        background: var(--surface);
        color: var(--text);
    }
    .form-control:focus {
        outline: none;
        border-color: var(--accent);
    }
    .form-hint {
        display: block;
        margin-top: 4px;
        font-size: 0.81rem;
        color: var(--muted);
    }
</style>

<div class="auth-box">
    <h1 class="page-title">Redefinir Palavra-passe</h1>
    <p class="page-subtitle">Defina uma nova palavra-passe para a sua conta EduSpace.</p>

    <?php if (!empty($erros)): ?>
        <div class="notice notice-err" role="alert">
            <?php foreach ($erros as $erro): ?>
                <div><?= e($erro) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($redefinida): ?>
        <div class="notice notice-ok" role="status">
            Palavra-passe atualizada com sucesso. Já pode iniciar sessão com a nova palavra-passe.
        </div>
        <section class="panel" aria-label="Seguinte">
            <div class="panel-head">
                <h2>Palavra-passe atualizada</h2>
            </div>
            <div class="panel-body">
                <a href="login.php" class="btn btn-primary">Ir para Entrar</a>
            </div>
        </section>
    <?php elseif ($utilizadorValido === null): ?>
        <?php if (empty($erros)): ?>
            <div class="notice notice-err" role="alert">
                Esta ligação de recuperação é inválida, já foi utilizada ou expirou (limite de 30 minutos).
            </div>
        <?php endif; ?>
        <section class="panel" aria-label="Pedir nova ligação">
            <div class="panel-head">
                <h2>Ligação indisponível</h2>
            </div>
            <div class="panel-body" style="display:flex;gap:10px;flex-wrap:wrap;">
                <a href="recuperar_password.php" class="btn btn-primary">Pedir nova ligação</a>
                <a href="login.php" class="btn">Voltar a Entrar</a>
            </div>
        </section>
    <?php else: ?>
        <section class="panel" aria-label="Formulário de nova palavra-passe">
            <div class="panel-head">
                <h2>Nova palavra-passe</h2>
            </div>
            <div class="panel-body">
                <form method="post" action="redefinir_password.php" novalidate>
                    <?= campoCsrf() ?>
                    <input type="hidden" name="token" value="<?= e($token) ?>">

                    <div class="form-group">
                        <label for="nova_password">Nova palavra-passe</label>
                        <input
                            type="password"
                            id="nova_password"
                            name="nova_password"
                            class="form-control"
                            required
                            minlength="8"
                            autocomplete="new-password"
                        >
                        <span class="form-hint">Mínimo de 8 caracteres.</span>
                    </div>

                    <div class="form-group">
                        <label for="confirmar_password">Confirmar palavra-passe</label>
                        <input
                            type="password"
                            id="confirmar_password"
                            name="confirmar_password"
                            class="form-control"
                            required
                            minlength="8"
                            autocomplete="new-password"
                        >
                    </div>

                    <button type="submit" class="btn btn-primary" style="width:100%;">
                        Guardar Palavra-passe
                    </button>
                </form>
            </div>
        </section>
    <?php endif; ?>
</div>
<?php
renderFooter();
