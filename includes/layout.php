<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/seguranca.php';

/**
 * Renderiza o cabeçalho HTML5 comum e a barra de navegação dinâmica.
 */
function renderHeader(string $titulo = 'EduSpace - Reserva de Salas e Equipamentos'): void
{
    $autenticado = estaAutenticado();
    $utilizador = $autenticado ? obterUtilizadorAtual() : null;
    ?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($titulo) ?></title>
    <style>
        :root {
            --bg: #f4f7fb;
            --surface: #ffffff;
            --surface-muted: #f8fafc;
            --border: #e2e8f0;
            --text: #0f172a;
            --muted: #475569;
            --primary: #1d4ed8;
            --primary-hover: #1e40af;
            --primary-soft: #eff6ff;
            --success-bg: #dcfce7;
            --success-text: #14532d;
            --success-border: #bbf7d0;
            --error-bg: #fee2e2;
            --error-text: #7f1d1d;
            --error-border: #fecaca;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.55;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        a {
            color: var(--primary);
            text-decoration: none;
        }
        a:hover { text-decoration: underline; }
        .container {
            width: 100%;
            max-width: 1120px;
            margin: 0 auto;
            padding: 0 20px;
        }
        .site-header {
            background: var(--surface);
            border-bottom: 1px solid var(--border);
        }
        .header-inner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            min-height: 68px;
            flex-wrap: wrap;
            padding: 8px 0;
        }
        .brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            font-weight: 700;
            font-size: 1.15rem;
            color: var(--text);
            text-decoration: none;
        }
        .brand:hover { text-decoration: none; }
        .brand-mark {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            border-radius: 9px;
            background: var(--primary);
            color: #fff;
            font-size: 0.9rem;
            font-weight: 800;
        }
        .main-nav {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .nav-link {
            color: var(--muted);
            font-weight: 500;
            font-size: 0.94rem;
            padding: 7px 12px;
            border-radius: 8px;
        }
        .nav-link:hover {
            background: var(--surface-muted);
            color: var(--text);
            text-decoration: none;
        }
        .auth-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        .user-pill {
            font-size: 0.88rem;
            color: var(--muted);
            background: var(--surface-muted);
            border: 1px solid var(--border);
            padding: 6px 12px;
            border-radius: 999px;
        }
        .user-pill strong { color: var(--text); }
        .user-pill small {
            color: var(--primary);
            font-weight: 600;
            margin-left: 4px;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 8px 16px;
            border-radius: 8px;
            font-size: 0.92rem;
            font-weight: 600;
            text-decoration: none;
            border: 1px solid transparent;
            cursor: pointer;
            font-family: inherit;
        }
        .btn:hover { text-decoration: none; }
        .btn-outline {
            background: var(--surface);
            border-color: var(--border);
            color: var(--text);
        }
        .btn-outline:hover { background: var(--surface-muted); }
        .btn-primary {
            background: var(--primary);
            color: #fff;
        }
        .btn-primary:hover {
            background: var(--primary-hover);
            color: #fff;
        }
        .main-content {
            flex: 1;
            padding: 28px 0 44px;
        }
        h1 {
            margin: 0 0 6px;
            font-size: 1.75rem;
        }
        .subtitle {
            margin: 0 0 20px;
            color: var(--muted);
        }
        .status-box {
            padding: 14px 18px;
            border-radius: 10px;
            border: 1px solid transparent;
            margin-bottom: 24px;
            font-size: 0.95rem;
        }
        .status-ok {
            background: var(--success-bg);
            color: var(--success-text);
            border-color: var(--success-border);
        }
        .status-err {
            background: var(--error-bg);
            color: var(--error-text);
            border-color: var(--error-border);
        }
        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
            gap: 18px;
        }
        .card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.05);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 12px;
        }
        .card h2 {
            margin: 8px 0 6px;
            font-size: 1.08rem;
        }
        .card p {
            margin: 0;
            color: var(--muted);
            font-size: 0.92rem;
        }
        .card-meta {
            padding-top: 10px;
            border-top: 1px solid var(--border);
            font-size: 0.85rem;
            color: var(--muted);
        }
        .badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 0.76rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }
        .badge-sala {
            background: #dbeafe;
            color: #1e40af;
        }
        .badge-equipamento {
            background: #ede9fe;
            color: #5b21b6;
        }
        .site-footer {
            background: var(--surface);
            border-top: 1px solid var(--border);
            padding: 16px 0;
            color: var(--muted);
            font-size: 0.88rem;
            text-align: center;
        }
        @media (max-width: 640px) {
            .header-inner {
                flex-direction: column;
                align-items: flex-start;
            }
            .auth-actions {
                width: 100%;
                justify-content: flex-start;
            }
        }
    </style>
</head>
<body>
<header class="site-header">
    <div class="container header-inner">
        <a href="index.php" class="brand">
            <span class="brand-mark">ES</span>
            <span>EduSpace</span>
        </a>

        <nav class="main-nav" aria-label="Navegação principal">
            <a href="index.php" class="nav-link">Início</a>
        </nav>

        <div class="auth-actions">
            <?php if ($utilizador !== null): ?>
                <span class="user-pill">
                    <strong><?= e($utilizador['nome']) ?></strong>
                    <small>(<?= e($utilizador['perfil']) ?>)</small>
                </span>
                <a href="logout.php" class="btn btn-outline">Sair</a>
            <?php else: ?>
                <a href="login.php" class="btn btn-outline">Entrar</a>
                <a href="registo.php" class="btn btn-primary">Registar</a>
            <?php endif; ?>
        </div>
    </div>
</header>

<main class="container main-content">
<?php
}

/**
 * Renderiza o rodapé HTML5 comum da aplicação.
 */
function renderFooter(): void
{
    ?>
</main>

<footer class="site-footer">
    <div class="container">
        EduSpace &bull; Programação para a Web em PHP
    </div>
</footer>
</body>
</html>
<?php
}
