<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/seguranca.php';

/**
 * Devolve o caminho base do projeto, funcionando na raiz e em subpastas.
 */
function eduspaceBasePrefix(): string
{
    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/'));
    $dir = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');

    if ($dir !== '' && in_array(basename($dir), ['admin', 'responsavel'], true)) {
        $dir = rtrim(str_replace('\\', '/', dirname($dir)), '/');
    }

    return $dir === '' || $dir === '.' ? '' : $dir;
}

/**
 * Renderiza o cabeçalho HTML5 institucional e a barra de navegação.
 */
function renderHeader(string $titulo = 'EduSpace - Reserva de Salas e Equipamentos'): void
{
    $autenticado = estaAutenticado();
    $utilizador = $autenticado ? obterUtilizadorAtual() : null;
    $base = eduspaceBasePrefix();
    $link = static function (string $caminho) use ($base): string {
        return $base . '/' . ltrim($caminho, '/');
    };
    ?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($titulo) ?></title>
    <style>
        :root {
            --bg: #f4f5f6;
            --surface: #ffffff;
            --surface-alt: #eef1f3;
            --border: #d8dce0;
            --text: #1e2429;
            --muted: #55606b;
            --accent: #1f3a52;
            --accent-hover: #162b3d;
            --ok-bg: #eef6f0;
            --ok-text: #1f5432;
            --ok-border: #c5decb;
            --err-bg: #fbf0f0;
            --err-text: #7d2525;
            --err-border: #e5c3c3;
            --warn-bg: #fbf6ea;
            --warn-text: #6e4e12;
            --warn-border: #e6d7ad;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
            font-size: 15px;
            line-height: 1.5;
            background-color: var(--bg);
            color: var(--text);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        a {
            color: var(--accent);
            text-decoration: none;
        }

        a:hover {
            text-decoration: underline;
        }

        .container {
            width: 100%;
            max-width: 1040px;
            margin: 0 auto;
            padding: 0 18px;
        }

        .site-header {
            background-color: var(--surface);
            border-top: 3px solid var(--accent);
            border-bottom: 1px solid var(--border);
        }

        .header-inner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 12px 0;
            flex-wrap: wrap;
        }

        .header-left {
            display: flex;
            align-items: baseline;
            gap: 24px;
            flex-wrap: wrap;
        }

        .brand {
            display: inline-flex;
            flex-direction: column;
            color: var(--accent);
            text-decoration: none;
        }

        .brand:hover {
            text-decoration: none;
        }

        .brand-name {
            font-size: 1.2rem;
            font-weight: 700;
            letter-spacing: -0.01em;
            line-height: 1.2;
        }

        .brand-sub {
            font-size: 0.76rem;
            color: var(--muted);
            font-weight: 400;
        }

        .main-nav {
            display: flex;
            align-items: center;
            gap: 14px;
            flex-wrap: wrap;
        }

        .nav-link {
            color: var(--text);
            font-size: 0.92rem;
            font-weight: 500;
            padding: 3px 0;
            border-bottom: 2px solid transparent;
        }

        .nav-link:hover {
            color: var(--accent);
            border-bottom-color: var(--accent);
            text-decoration: none;
        }

        .auth-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            font-size: 0.9rem;
        }

        .user-info {
            color: var(--muted);
            padding-right: 4px;
        }

        .user-info strong {
            color: var(--text);
            font-weight: 600;
        }

        .btn {
            display: inline-block;
            padding: 6px 13px;
            border-radius: 4px;
            font-size: 0.88rem;
            font-weight: 500;
            line-height: 1.35;
            border: 1px solid var(--border);
            background: var(--surface);
            color: var(--text);
            cursor: pointer;
            text-decoration: none;
            font-family: inherit;
        }

        .btn:hover {
            background: var(--surface-alt);
            text-decoration: none;
        }

        .btn-primary {
            background: var(--accent);
            border-color: var(--accent);
            color: #ffffff;
        }

        .btn-primary:hover {
            background: var(--accent-hover);
            border-color: var(--accent-hover);
            color: #ffffff;
        }

        .main-content {
            flex: 1;
            padding: 24px 0 36px;
        }

        .page-title {
            margin: 0 0 4px;
            font-size: 1.45rem;
            font-weight: 600;
            color: var(--text);
        }

        .page-subtitle {
            margin: 0 0 18px;
            color: var(--muted);
            font-size: 0.94rem;
        }

        .notice {
            padding: 10px 14px;
            border-radius: 4px;
            border: 1px solid var(--border);
            margin-bottom: 18px;
            font-size: 0.9rem;
        }

        .notice-ok {
            background: var(--ok-bg);
            color: var(--ok-text);
            border-color: var(--ok-border);
        }

        .notice-err {
            background: var(--err-bg);
            color: var(--err-text);
            border-color: var(--err-border);
        }

        .panel {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 4px;
        }

        .panel-head {
            padding: 11px 14px;
            background: var(--surface-alt);
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }

        .panel-head h2 {
            margin: 0;
            font-size: 1rem;
            font-weight: 600;
            color: var(--text);
        }

        .panel-count {
            font-size: 0.84rem;
            color: var(--muted);
        }

        .table-wrap {
            width: 100%;
            overflow-x: auto;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.91rem;
        }

        .data-table th,
        .data-table td {
            text-align: left;
            padding: 10px 14px;
            border-bottom: 1px solid var(--border);
            vertical-align: top;
        }

        .data-table th {
            background: #f8f9fa;
            font-weight: 600;
            color: var(--muted);
            font-size: 0.82rem;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }

        .data-table tbody tr:last-child td {
            border-bottom: none;
        }

        .data-table tbody tr:hover {
            background: #fafbfc;
        }

        .tag {
            display: inline-block;
            padding: 2px 7px;
            border-radius: 4px;
            font-size: 0.78rem;
            font-weight: 600;
            border: 1px solid var(--border);
            background: var(--surface-alt);
            color: var(--text);
        }

        .tag-sala {
            border-color: #c5d1dc;
            background: #eef3f7;
            color: var(--accent);
        }

        .tag-equipamento {
            border-color: #d6d3ce;
            background: #f5f4f1;
            color: #4a453c;
        }

        .site-footer {
            background: var(--surface);
            border-top: 1px solid var(--border);
            padding: 14px 0;
            color: var(--muted);
            font-size: 0.84rem;
        }

        .footer-inner {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }

        @media (max-width: 640px) {
            .header-inner {
                align-items: flex-start;
            }
            .data-table th:nth-child(3),
            .data-table td:nth-child(3) {
                min-width: 200px;
            }
        }
    </style>
</head>
<body>
<header class="site-header">
    <div class="container header-inner">
        <div class="header-left">
            <a href="<?= e($link('index.php')) ?>" class="brand">
                <span class="brand-name">EduSpace</span>
                <span class="brand-sub">Reserva de Salas e Equipamentos</span>
            </a>

            <nav class="main-nav" aria-label="Navegação principal">
                <a href="<?= e($link('index.php')) ?>" class="nav-link">Recursos</a>
                <?php if ($utilizador !== null): ?>
                    <a href="<?= e($link('reservar.php')) ?>" class="nav-link">Pedir Reserva</a>
                    <a href="<?= e($link('minhas_reservas.php')) ?>" class="nav-link">Minhas Reservas</a>
                    <?php if (in_array($utilizador['perfil'], ['responsavel', 'administrador'], true)): ?>
                        <a href="<?= e($link('responsavel/reservas.php')) ?>" class="nav-link">Aprovações</a>
                    <?php endif; ?>
                    <?php if ($utilizador['perfil'] === 'administrador'): ?>
                        <a href="<?= e($link('admin/recursos.php')) ?>" class="nav-link">Gerir Recursos</a>
                    <?php endif; ?>
                <?php endif; ?>
            </nav>
        </div>

        <div class="auth-actions">
            <?php if ($utilizador !== null): ?>
                <span class="user-info">
                    <strong><?= e($utilizador['nome']) ?></strong> (<?= e($utilizador['perfil']) ?>)
                </span>
                <a href="<?= e($link('logout.php')) ?>" class="btn">Sair</a>
            <?php else: ?>
                <a href="<?= e($link('login.php')) ?>" class="btn">Entrar</a>
                <a href="<?= e($link('registo.php')) ?>" class="btn btn-primary">Criar Conta</a>
            <?php endif; ?>
        </div>
    </div>
</header>

<main class="container main-content">
<?php
}

/**
 * Renderiza o rodapé HTML5 institucional da aplicação.
 */
function renderFooter(): void
{
    ?>
</main>

<footer class="site-footer">
    <div class="container footer-inner">
        <span>EduSpace — Portal de Reservas</span>
        <span>Salas e Equipamentos Escolares</span>
    </div>
</footer>
</body>
</html>
<?php
}
