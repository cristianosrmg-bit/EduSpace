<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/seguranca.php';
require_once __DIR__ . '/includes/layout.php';

$mailerPath = __DIR__ . '/includes/mailer.php';
if (is_file($mailerPath)) {
    require_once $mailerPath;
}

if (estaAutenticado()) {
    header('Location: index.php');
    exit;
}

$erros = [];
$aviso = '';
$registoConcluido = false;
$nome = '';
$email = '';

if (!($pdo instanceof PDO)) {
    $erros[] = $dbErro ?? 'Não foi possível estabelecer ligação à base de dados.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tokenCsrf = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : null;
    $nome = trim((string) ($_POST['nome'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $confirmarPassword = (string) ($_POST['confirmar_password'] ?? '');

    if (!validarCsrf($tokenCsrf)) {
        $erros[] = 'Pedido inválido (falha na validação de segurança CSRF). Atualize a página e tente novamente.';
    } else {
        if ($nome === '') {
            $erros[] = 'O nome é obrigatório.';
        } elseif (mb_strlen($nome) < 3 || mb_strlen($nome) > 120) {
            $erros[] = 'O nome deve ter entre 3 e 120 caracteres.';
        }

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
            $erros[] = 'Indique um endereço de email válido.';
        }

        if (strlen($password) < 8) {
            $erros[] = 'A palavra-passe deve ter pelo menos 8 caracteres.';
        }

        if ($password !== $confirmarPassword) {
            $erros[] = 'A confirmação da palavra-passe não coincide.';
        }

        if (empty($erros)) {
            try {
                $stmtExiste = $pdo->prepare(
                    'SELECT id FROM utilizadores WHERE email = :email LIMIT 1'
                );
                $stmtExiste->execute([':email' => $email]);

                if ($stmtExiste->fetch()) {
                    $erros[] = 'Já existe uma conta registada com esse endereço de email.';
                } else {
                    $tokenOriginal = bin2hex(random_bytes(32));
                    $tokenHash = hash('sha256', $tokenOriginal);
                    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

                    $stmtInsert = $pdo->prepare(
                        "INSERT INTO utilizadores
                            (nome, email, password_hash, perfil, email_verificado, token_verificacao, token_expira_em)
                         VALUES
                            (:nome, :email, :password_hash, 'utilizador', 0, :token_verificacao, DATE_ADD(NOW(), INTERVAL 24 HOUR))"
                    );
                    $stmtInsert->execute([
                        ':nome'              => $nome,
                        ':email'             => $email,
                        ':password_hash'     => $passwordHash,
                        ':token_verificacao' => $tokenHash,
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

                    $linkConfirmacao = $esquema . '://' . $host . $pasta . '/confirmar_email.php?token=' . urlencode($tokenOriginal);

                    $assunto = 'EduSpace — Confirmação de endereço de email';
                    $corpoHtml = '<div style="font-family:Arial,sans-serif;color:#1e2429;line-height:1.5;">'
                        . '<h2 style="color:#1f3a52;margin-bottom:12px;">EduSpace — Confirmação de Conta</h2>'
                        . '<p>Caro(a) ' . e($nome) . ',</p>'
                        . '<p>Recebemos o seu pedido de registo no portal EduSpace. Para ativar a sua conta, confirme o seu endereço de email através da ligação abaixo (válida durante 24 horas):</p>'
                        . '<p><a href="' . e($linkConfirmacao) . '" style="display:inline-block;padding:8px 14px;background:#1f3a52;color:#ffffff;text-decoration:none;border-radius:4px;">Confirmar Email</a></p>'
                        . '<p>Se a ligação não abrir diretamente, copie o seguinte endereço para o navegador:<br>' . e($linkConfirmacao) . '</p>'
                        . '<p style="color:#55606b;font-size:13px;">Se não efetuou este registo, ignore esta mensagem.</p>'
                        . '</div>';

                    $corpoTexto = "EduSpace - Confirmação de Conta\n\n"
                        . "Caro(a) {$nome},\n\n"
                        . "Para ativar a sua conta no portal EduSpace, aceda à seguinte ligação (válida durante 24 horas):\n"
                        . "{$linkConfirmacao}\n\n"
                        . "Se não efetuou este registo, ignore esta mensagem.";

                    $emailEnviado = false;
                    if (function_exists('enviarMail')) {
                        try {
                            $emailEnviado = (bool) enviarMail($email, $assunto, $corpoHtml, $corpoTexto);
                        } catch (Throwable $mailEx) {
                            error_log('EduSpace Registo Mail Exception: ' . $mailEx->getMessage());
                            $emailEnviado = false;
                        }
                    } else {
                        error_log('EduSpace Registo Mail Error: funcao enviarMail() nao disponivel (includes/mailer.php em falta).');
                    }

                    if (!$emailEnviado) {
                        error_log('EduSpace Registo Mail Failure: falha ao enviar email de confirmacao para ' . $email);
                        $aviso = 'A sua conta foi criada, mas não foi possível enviar o email de confirmação neste momento. Contacte o administrador ou tente mais tarde.';
                    }

                    $registoConcluido = true;
                }
            } catch (PDOException $ex) {
                error_log('EduSpace Registo DB Error: ' . $ex->getMessage());
                $erros[] = 'Ocorreu um erro ao processar o registo. Tente novamente dentro de momentos.';
            }
        }
    }
}

renderHeader('Registar - EduSpace');
?>
<style>
    .auth-box {
        max-width: 460px;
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
    .notice-warn {
        background: var(--warn-bg);
        color: var(--warn-text);
        border-color: var(--warn-border);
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
    <h1 class="page-title">Criar Conta</h1>
    <p class="page-subtitle">Registe-se para poder submeter pedidos de reserva de salas e equipamentos.</p>

    <?php if (!empty($erros)): ?>
        <div class="notice notice-err" role="alert">
            <?php foreach ($erros as $erro): ?>
                <div><?= e($erro) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($registoConcluido): ?>
        <?php if ($aviso !== ''): ?>
            <div class="notice notice-warn" role="alert"><?= e($aviso) ?></div>
        <?php else: ?>
            <div class="notice notice-ok" role="status">
                Registo efetuado com sucesso. Foi enviada uma ligação de confirmação para
                <strong><?= e($email) ?></strong> (válida durante 24 horas). Confirme o seu email antes de iniciar sessão.
            </div>
        <?php endif; ?>

        <section class="panel" aria-label="Próximo passo">
            <div class="panel-head">
                <h2>Confirmação pendente</h2>
            </div>
            <div class="panel-body">
                <p style="margin:0 0 14px;color:var(--muted);font-size:0.92rem;">
                    Após clicar na ligação enviada para a sua caixa de correio, a conta ficará ativa e poderá entrar no portal.
                </p>
                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <a href="login.php" class="btn btn-primary">Ir para Entrar</a>
                    <a href="index.php" class="btn">Voltar aos Recursos</a>
                </div>
            </div>
        </section>
    <?php else: ?>
        <section class="panel" aria-label="Formulário de registo">
            <div class="panel-head">
                <h2>Dados do utilizador</h2>
            </div>
            <div class="panel-body">
                <form method="post" action="registo.php" novalidate>
                    <?= campoCsrf() ?>

                    <div class="form-group">
                        <label for="nome">Nome completo</label>
                        <input
                            type="text"
                            id="nome"
                            name="nome"
                            class="form-control"
                            required
                            minlength="3"
                            maxlength="120"
                            autocomplete="name"
                            value="<?= e($nome) ?>"
                            <?= !($pdo instanceof PDO) ? 'disabled' : '' ?>
                        >
                    </div>

                    <div class="form-group">
                        <label for="email">Email</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="form-control"
                            required
                            maxlength="255"
                            autocomplete="email"
                            value="<?= e($email) ?>"
                            <?= !($pdo instanceof PDO) ? 'disabled' : '' ?>
                        >
                    </div>

                    <div class="form-group">
                        <label for="password">Palavra-passe</label>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-control"
                            required
                            minlength="8"
                            autocomplete="new-password"
                            <?= !($pdo instanceof PDO) ? 'disabled' : '' ?>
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
                            <?= !($pdo instanceof PDO) ? 'disabled' : '' ?>
                        >
                    </div>

                    <button type="submit" class="btn btn-primary" style="width:100%;" <?= !($pdo instanceof PDO) ? 'disabled' : '' ?>>
                        Criar Conta
                    </button>
                </form>

                <div class="auth-actions-row">
                    <span>Já tem conta? <a href="login.php">Entrar</a></span>
                    <a href="index.php">Voltar aos Recursos</a>
                </div>
            </div>
        </section>
    <?php endif; ?>
</div>
<?php
renderFooter();
