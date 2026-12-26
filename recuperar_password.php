<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/seguranca.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/mailer.php';

if (estaAutenticado()) {
    header('Location: index.php');
    exit;
}

$erro = '';
$submetido = false;
$email = '';

if (!($pdo instanceof PDO)) {
    $erro = $dbErro ?? 'Não foi possível estabelecer ligação à base de dados.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tokenCsrf = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : null;
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));

    if (!validarCsrf($tokenCsrf)) {
        $erro = 'Pedido inválido (falha na validação de segurança CSRF). Atualize a página e tente novamente.';
    } elseif ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erro = 'Indique um endereço de email válido.';
    } else {
        try {
            $stmtUser = $pdo->prepare(
                'SELECT id, nome, email
                 FROM utilizadores
                 WHERE email = :email
                   AND email_verificado = 1
                 LIMIT 1'
            );
            $stmtUser->execute([':email' => $email]);
            $utilizador = $stmtUser->fetch();

            if ($utilizador) {
                $tokenOriginal = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $tokenOriginal);

                $stmtUpd = $pdo->prepare(
                    'UPDATE utilizadores
                     SET token_verificacao = :token_hash,
                         token_expira_em = DATE_ADD(NOW(), INTERVAL 30 MINUTE)
                     WHERE id = :id
                       AND email_verificado = 1'
                );
                $stmtUpd->execute([
                    ':token_hash' => $tokenHash,
                    ':id'         => (int) $utilizador['id'],
                ]);

                $httpsAtivo = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                    || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
                    || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
                $esquema = $httpsAtivo ? 'https' : 'http';
                $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
                $pasta = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? ''))), '/');
                if ($pasta === '.' || $pasta === '') {
                    $pasta = '';
                }

                $linkReset = $esquema . '://' . $host . $pasta . '/redefinir_password.php?token=' . urlencode($tokenOriginal);

                $assunto = 'EduSpace — Recuperação de palavra-passe';
                $nomeUser = (string) $utilizador['nome'];

                $corpoHtml = '<div style="font-family:Arial,sans-serif;color:#1e2429;line-height:1.5;">'
                    . '<h2 style="color:#1f3a52;margin-bottom:12px;">EduSpace — Recuperação de Palavra-passe</h2>'
                    . '<p>Caro(a) ' . e($nomeUser) . ',</p>'
                    . '<p>Recebemos um pedido para redefinir a palavra-passe da sua conta. Esta ligação é de uso único e válida durante <strong>30 minutos</strong>:</p>'
                    . '<p><a href="' . e($linkReset) . '" style="display:inline-block;padding:8px 14px;background:#1f3a52;color:#ffffff;text-decoration:none;border-radius:4px;">Redefinir Palavra-passe</a></p>'
                    . '<p>Se a ligação não abrir diretamente, copie o seguinte endereço para o navegador:<br>' . e($linkReset) . '</p>'
                    . '<p style="color:#55606b;font-size:13px;">Se não pediu esta alteração, ignore esta mensagem.</p>'
                    . '</div>';

                $corpoTexto = "EduSpace - Recuperação de Palavra-passe\n\n"
                    . "Caro(a) {$nomeUser},\n\n"
                    . "Para definir uma nova palavra-passe, aceda à seguinte ligação (válida durante 30 minutos):\n"
                    . "{$linkReset}\n\n"
                    . "Se não pediu esta alteração, ignore esta mensagem.";

                if (!enviarMail((string) $utilizador['email'], $assunto, $corpoHtml, $corpoTexto)) {
                    error_log('EduSpace Recuperar Password Mail Error: falha ao enviar email de recuperacao.');
                }
            }

            $submetido = true;
        } catch (PDOException $ex) {
            error_log('EduSpace Recuperar Password DB Error: ' . $ex->getMessage());
            $erro = 'Ocorreu um erro ao processar o pedido. Tente novamente dentro de momentos.';
        }
    }
}

renderHeader('Recuperar Palavra-passe - EduSpace');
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
    .auth-actions-row {
        margin-top: 16px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        flex-wrap: wrap;
        font-size: 0.88rem;
    }
</style>

<div class="auth-box">
    <h1 class="page-title">Recuperar Palavra-passe</h1>
    <p class="page-subtitle">Indique o seu email para receber uma ligação temporária de redefinição.</p>

    <?php if ($erro !== ''): ?>
        <div class="notice notice-err" role="alert"><?= e($erro) ?></div>
    <?php endif; ?>

    <?php if ($submetido): ?>
        <div class="notice notice-ok" role="status">
            Se o email existir na nossa base de dados, enviámos uma ligação para redefinir a palavra-passe (válida por 30 minutos).
        </div>
        <section class="panel" aria-label="Opções">
            <div class="panel-head">
                <h2>Pedido registado</h2>
            </div>
            <div class="panel-body">
                <a href="login.php" class="btn btn-primary">Voltar a Entrar</a>
            </div>
        </section>
    <?php else: ?>
        <section class="panel" aria-label="Formulário de recuperação">
            <div class="panel-head">
                <h2>Pedido de recuperação</h2>
            </div>
            <div class="panel-body">
                <form method="post" action="recuperar_password.php" novalidate>
                    <?= campoCsrf() ?>

                    <div class="form-group">
                        <label for="email">Email da conta</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="form-control"
                            required
                            autocomplete="email"
                            value="<?= e($email) ?>"
                            <?= !($pdo instanceof PDO) ? 'disabled' : '' ?>
                        >
                    </div>

                    <button type="submit" class="btn btn-primary" style="width:100%;" <?= !($pdo instanceof PDO) ? 'disabled' : '' ?>>
                        Enviar ligação de recuperação
                    </button>
                </form>

                <div class="auth-actions-row">
                    <a href="login.php">Voltar a Entrar</a>
                    <a href="registo.php">Criar conta</a>
                </div>
            </div>
        </section>
    <?php endif; ?>
</div>
<?php
renderFooter();
