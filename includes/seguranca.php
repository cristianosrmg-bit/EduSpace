<?php
declare(strict_types=1);

date_default_timezone_set('Europe/Lisbon');

require_once __DIR__ . '/auth.php';

/**
 * Escapa texto para saída segura em HTML (prevenção de XSS).
 */
function e(?string $valor): string
{
    return htmlspecialchars($valor ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * Gera (ou reutiliza) o token CSRF da sessão atual.
 */
function gerarTokenCsrf(): string
{
    iniciarSessaoSegura();

    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Devolve o campo hidden HTML com o token CSRF devidamente escapado.
 */
function campoCsrf(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(gerarTokenCsrf()) . '">';
}

/**
 * Valida o token CSRF recebido usando comparação em tempo constante.
 */
function validarCsrf(?string $token): bool
{
    iniciarSessaoSegura();

    $tokenSessao = $_SESSION['csrf_token'] ?? '';
    if (!is_string($tokenSessao) || $tokenSessao === '' || !is_string($token) || $token === '') {
        return false;
    }

    return hash_equals($tokenSessao, $token);
}
