<?php
declare(strict_types=1);

/**
 * Inicia a sessão PHP com parâmetros de cookie seguros.
 */
function iniciarSessaoSegura(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $httpsAtivo = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $httpsAtivo,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

/**
 * Indica se existe um utilizador autenticado na sessão atual.
 */
function estaAutenticado(): bool
{
    iniciarSessaoSegura();

    return isset($_SESSION['utilizador']['id'], $_SESSION['utilizador']['perfil'])
        && is_array($_SESSION['utilizador']);
}

/**
 * Devolve os dados do utilizador autenticado (id, nome, email, perfil) ou null.
 */
function obterUtilizadorAtual(): ?array
{
    if (!estaAutenticado()) {
        return null;
    }

    $u = $_SESSION['utilizador'];

    return [
        'id'     => (int) $u['id'],
        'nome'   => (string) ($u['nome'] ?? ''),
        'email'  => (string) ($u['email'] ?? ''),
        'perfil' => (string) $u['perfil'],
    ];
}

/**
 * Exige que o utilizador esteja autenticado; caso contrário redireciona para login.php.
 */
function exigirAutenticacao(): void
{
    if (!estaAutenticado()) {
        header('Location: login.php');
        exit;
    }
}

/**
 * Verifica se o utilizador autenticado possui um dos perfis permitidos.
 * Caso contrário devolve HTTP 403 com mensagem clara.
 *
 * @param string[] $perfisPermitidos
 */
function exigirPerfil(array $perfisPermitidos): void
{
    exigirAutenticacao();

    $utilizador = obterUtilizadorAtual();
    if ($utilizador === null || !in_array($utilizador['perfil'], $perfisPermitidos, true)) {
        http_response_code(403);
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!DOCTYPE html><html lang="pt"><head><meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
            . '<title>Acesso Negado (403) - EduSpace</title>'
            . '<style>body{font-family:system-ui,sans-serif;background:#f4f7fb;color:#0f172a;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:20px;}'
            . '.box{max-width:460px;background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:28px;box-shadow:0 4px 14px rgba(15,23,42,.06);}'
            . 'h1{margin:0 0 10px;font-size:1.4rem;color:#b91c1c;}p{margin:0 0 18px;color:#475569;}'
            . 'a{display:inline-block;padding:9px 16px;background:#1d4ed8;color:#fff;text-decoration:none;border-radius:8px;font-weight:600;}</style>'
            . '</head><body><div class="box">'
            . '<h1>403 — Acesso Negado</h1>'
            . '<p>Não tem permissões suficientes para aceder a esta página.</p>'
            . '<a href="index.php">Voltar à página inicial</a>'
            . '</div></body></html>';
        exit;
    }
}

iniciarSessaoSegura();
