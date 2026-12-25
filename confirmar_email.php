<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/seguranca.php';
require_once __DIR__ . '/includes/layout.php';

$token = trim((string) ($_GET['token'] ?? ''));
$confirmado = false;
$mensagem = 'O link de confirmação é inválido, já foi utilizado ou expirou.';

if (!($pdo instanceof PDO)) {
    $mensagem = $dbErro ?? 'Não foi possível estabelecer ligação à base de dados.';
} elseif ($token !== '' && preg_match('/^[a-f0-9]{64}$/', $token)) {
    $tokenHash = hash('sha256', $token);

    try {
        $stmtBusca = $pdo->prepare(
            'SELECT id, nome
             FROM utilizadores
             WHERE token_verificacao = :token_hash
               AND email_verificado = 0
               AND token_expira_em IS NOT NULL
               AND token_expira_em >= NOW()
             LIMIT 1'
        );
        $stmtBusca->execute([':token_hash' => $tokenHash]);
        $utilizador = $stmtBusca->fetch();

        if ($utilizador) {
            $stmtAtivar = $pdo->prepare(
                'UPDATE utilizadores
                 SET email_verificado = 1,
                     token_verificacao = NULL,
                     token_expira_em = NULL
                 WHERE id = :id
                   AND email_verificado = 0'
            );
            $stmtAtivar->execute([':id' => (int) $utilizador['id']]);

            if ($stmtAtivar->rowCount() > 0) {
                $confirmado = true;
                $mensagem = 'Email confirmado com sucesso, ' . (string) $utilizador['nome'] . '. A sua conta encontra-se ativa e já pode iniciar sessão.';
            }
        }
    } catch (PDOException $ex) {
        error_log('EduSpace Confirmacao Email Error: ' . $ex->getMessage());
        $mensagem = 'Ocorreu um erro ao validar o pedido de confirmação. Tente novamente.';
    }
}

renderHeader('Confirmar Email - EduSpace');
?>
<style>
    .auth-box {
        max-width: 480px;
        margin: 12px auto 0;
    }
    .panel-body {
        padding: 18px 16px;
    }
</style>

<div class="auth-box">
    <h1 class="page-title">Confirmação de Email</h1>
    <p class="page-subtitle">Validação da conta de acesso ao portal EduSpace.</p>

    <div class="notice <?= $confirmado ? 'notice-ok' : 'notice-err' ?>" role="status">
        <?= e($mensagem) ?>
    </div>

    <section class="panel" aria-label="Opções de navegação">
        <div class="panel-head">
            <h2><?= $confirmado ? 'Conta ativada' : 'Ligação indisponível' ?></h2>
        </div>
        <div class="panel-body">
            <div style="display:flex;gap:10px;flex-wrap:wrap;">
                <a href="login.php" class="btn btn-primary">Ir para Entrar</a>
                <?php if (!$confirmado): ?>
                    <a href="registo.php" class="btn">Criar Nova Conta</a>
                <?php endif; ?>
                <a href="index.php" class="btn">Voltar aos Recursos</a>
            </div>
        </div>
    </section>
</div>
<?php
renderFooter();
