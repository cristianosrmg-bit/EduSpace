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

const LOGIN_MAX_TENTATIVAS = 5;
const LOGIN_BLOQUEIO_MINUTOS = 15;

$erro = '';
$aviso = '';
$email = '';

if (!($pdo instanceof PDO)) {
    $erro = $dbErro ?? 'Não foi possível estabelecer ligação à base de dados.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : null;
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);

    if (!validarCsrf($token)) {
        $erro = 'Pedido inválido (falha na validação de segurança CSRF). Atualize a página e tente novamente.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $erro = 'Indique um email válido e a sua palavra-passe.';
    } else {
        try {
            $stmtTent = $pdo->prepare(
                'SELECT id, tentativas, bloqueado_ate,
                        TIMESTAMPDIFF(SECOND, NOW(), bloqueado_ate) AS segundos_restantes
                 FROM tentativas_login
                 WHERE email = :email AND ip = :ip
                 ORDER BY id DESC
                 LIMIT 1'
            );
            $stmtTent->execute([
                ':email' => $email,
                ':ip'    => $ip,
            ]);
            $registoTentativa = $stmtTent->fetch();

            $bloqueado = false;
            if (
                $registoTentativa
                && $registoTentativa['bloqueado_ate'] !== null
                && (int) $registoTentativa['segundos_restantes'] > 0
            ) {
                $bloqueado = true;
                $minutosRestantes = max(1, (int) ceil(((int) $registoTentativa['segundos_restantes']) / 60));
                $erro = sprintf(
                    'Demasiadas tentativas de acesso falhadas. Aguarde %d minuto(s) antes de tentar novamente.',
                    $minutosRestantes
                );
            }

            if (!$bloqueado) {
                $stmtUser = $pdo->prepare(
                    'SELECT id, nome, email, password_hash, perfil, email_verificado
                     FROM utilizadores
                     WHERE email = :email
                     LIMIT 1'
                );
                $stmtUser->execute([':email' => $email]);
                $utilizador = $stmtUser->fetch();

                if (!$utilizador || !password_verify($password, (string) $utilizador['password_hash'])) {
                    if ($registoTentativa) {
                        $bloqueioExpirado = $registoTentativa['bloqueado_ate'] !== null
                            && (int) $registoTentativa['segundos_restantes'] <= 0;

                        $novasTentativas = $bloqueioExpirado
                            ? 1
                            : ((int) $registoTentativa['tentativas'] + 1);

                        if ($novasTentativas >= LOGIN_MAX_TENTATIVAS) {
                            $stmtUpd = $pdo->prepare(
                                'UPDATE tentativas_login
                                 SET tentativas = :tentativas,
                                     bloqueado_ate = DATE_ADD(NOW(), INTERVAL :minutos MINUTE)
                                 WHERE id = :id'
                            );
                            $stmtUpd->execute([
                                ':tentativas' => $novasTentativas,
                                ':minutos'    => LOGIN_BLOQUEIO_MINUTOS,
                                ':id'         => (int) $registoTentativa['id'],
                            ]);
                        } else {
                            $stmtUpd = $pdo->prepare(
                                'UPDATE tentativas_login
                                 SET tentativas = :tentativas,
                                     bloqueado_ate = NULL
                                 WHERE id = :id'
                            );
                            $stmtUpd->execute([
                                ':tentativas' => $novasTentativas,
                                ':id'         => (int) $registoTentativa['id'],
                            ]);
                        }
                    } else {
                        $stmtIns = $pdo->prepare(
                            'INSERT INTO tentativas_login (email, ip, tentativas, bloqueado_ate)
                             VALUES (:email, :ip, 1, NULL)'
                        );
                        $stmtIns->execute([
                            ':email' => $email,
                            ':ip'    => $ip,
                        ]);
                    }

                    $erro = 'Email ou palavra-passe inválidos.';
                } elseif ((int) $utilizador['email_verificado'] !== 1) {
                    $aviso = 'A sua conta ainda não está verificada. Confirme o seu endereço de email antes de iniciar sessão.';
                } else {
                    $stmtLimpar = $pdo->prepare(
                        'DELETE FROM tentativas_login WHERE email = :email AND ip = :ip'
                    );
                    $stmtLimpar->execute([
                        ':email' => $email,
                        ':ip'    => $ip,
                    ]);

                    session_regenerate_id(true);
                    $_SESSION['utilizador'] = [
                        'id'     => (int) $utilizador['id'],
                        'nome'   => (string) $utilizador['nome'],
                        'email'  => (string) $utilizador['email'],
                        'perfil' => (string) $utilizador['perfil'],
                    ];
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    header('Location: index.php');
                    exit;
                }
            }
        } catch (PDOException $ex) {
            error_log('EduSpace Login Error: ' . $ex->getMessage());
            $erro = 'Ocorreu um erro ao validar o acesso. Tente novamente dentro de momentos.';
        }
    }
}

renderHeader('Entrar - EduSpace');
?>
<style>
    .auth-box {
        max-width: 420px;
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
    <h1 class="page-title">Iniciar Sessão</h1>
    <p class="page-subtitle">Aceda à sua conta para consultar e pedir reservas.</p>

    <?php if ($erro !== ''): ?>
        <div class="notice notice-err" role="alert"><?= e($erro) ?></div>
    <?php endif; ?>

    <?php if ($aviso !== ''): ?>
        <div class="notice notice-warn" role="status"><?= e($aviso) ?></div>
    <?php endif; ?>

    <section class="panel" aria-label="Formulário de autenticação">
        <div class="panel-head">
            <h2>Credenciais de acesso</h2>
        </div>
        <div class="panel-body">
            <form method="post" action="login.php" novalidate>
                <?= campoCsrf() ?>

                <div class="form-group">
                    <label for="email">Email institucional ou pessoal</label>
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

                <div class="form-group">
                    <label for="password">Palavra-passe</label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        class="form-control"
                        required
                        autocomplete="current-password"
                        <?= !($pdo instanceof PDO) ? 'disabled' : '' ?>
                    >
                </div>

                <button type="submit" class="btn btn-primary" style="width:100%;" <?= !($pdo instanceof PDO) ? 'disabled' : '' ?>>
                    Entrar
                </button>
            </form>

            <div class="auth-actions-row">
                <a href="recuperar_password.php">Esqueci-me da palavra-passe</a>
                <a href="registo.php">Criar conta</a>
            </div>
        </div>
    </section>
</div>
<?php
renderFooter();
