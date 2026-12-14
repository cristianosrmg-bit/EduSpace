<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/**
 * Escapa texto para apresentação segura em HTML.
 */
function e(?string $valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

$dbLigada = false;
$dbMensagem = $dbErro ?? 'Ligação à base de dados indisponível.';
$totalRecursos = 0;
$recursos = [];

if ($pdo instanceof PDO) {
    try {
        $stmtCount = $pdo->query('SELECT COUNT(*) FROM recursos');
        $totalRecursos = (int) $stmtCount->fetchColumn();

        $stmtRecursos = $pdo->prepare(
            'SELECT r.id, r.nome, r.tipo, r.descricao, r.ativo, u.nome AS responsavel_nome
             FROM recursos r
             LEFT JOIN utilizadores u ON u.id = r.responsavel_id
             WHERE r.ativo = :ativo
             ORDER BY r.tipo ASC, r.nome ASC'
        );
        $stmtRecursos->execute([':ativo' => 1]);
        $recursos = $stmtRecursos->fetchAll();

        $dbLigada = true;
        $dbMensagem = sprintf(
            'Ligação PDO à base de dados estabelecida com sucesso (%d recurso(s) registado(s)).',
            $totalRecursos
        );
    } catch (PDOException $ex) {
        error_log('EduSpace Query Error: ' . $ex->getMessage());
        $dbLigada = false;
        $dbMensagem = 'Ligação aberta, mas ocorreu um erro ao consultar os recursos (verifique se importou sql/database.sql).';
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EduSpace - Reserva de Salas e Equipamentos</title>
    <style>
        :root {
            --bg: #f4f7fb;
            --surface: #ffffff;
            --border: #e2e8f0;
            --text: #0f172a;
            --muted: #475569;
            --primary: #1d4ed8;
            --primary-hover: #1e40af;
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
        .container {
            width: 100%;
            max-width: 1120px;
            margin: 0 auto;
            padding: 0 20px;
        }
        header {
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
        .auth-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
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
        }
        .btn-outline {
            background: var(--surface);
            border-color: var(--border);
            color: var(--text);
        }
        .btn-outline:hover { background: #f8fafc; }
        .btn-primary {
            background: var(--primary);
            color: #fff;
        }
        .btn-primary:hover { background: var(--primary-hover); }
        main {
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
        footer {
            background: var(--surface);
            border-top: 1px solid var(--border);
            padding: 16px 0;
            color: var(--muted);
            font-size: 0.88rem;
            text-align: center;
        }
    </style>
</head>
<body>
<header>
    <div class="container header-inner">
        <a href="index.php" class="brand">
            <span class="brand-mark">ES</span>
            <span>EduSpace</span>
        </a>
        <nav class="auth-actions" aria-label="Autenticação">
            <a href="#entrar" class="btn btn-outline" title="Disponível na próxima etapa">Entrar</a>
            <a href="#registar" class="btn btn-primary" title="Disponível na próxima etapa">Registar</a>
        </nav>
    </div>
</header>

<main class="container">
    <h1>Reserva de Salas e Equipamentos</h1>
    <p class="subtitle">Estrutura inicial do projeto EduSpace com ligação PDO e esquema InnoDB.</p>

    <div class="status-box <?= $dbLigada ? 'status-ok' : 'status-err' ?>" role="status">
        <strong>Estado da Base de Dados:</strong> <?= e($dbMensagem) ?>
    </div>

    <?php if ($dbLigada): ?>
        <?php if (empty($recursos)): ?>
            <div class="card">
                <p>Nenhum recurso ativo encontrado na base de dados.</p>
            </div>
        <?php else: ?>
            <section class="grid" aria-label="Recursos disponíveis">
                <?php foreach ($recursos as $rec): ?>
                    <article class="card">
                        <div>
                            <span class="badge <?= $rec['tipo'] === 'sala' ? 'badge-sala' : 'badge-equipamento' ?>">
                                <?= e($rec['tipo']) ?>
                            </span>
                            <h2><?= e($rec['nome']) ?></h2>
                            <p><?= e($rec['descricao'] ?: 'Sem descrição adicional.') ?></p>
                        </div>
                        <div class="card-meta">
                            <strong>Responsável:</strong> <?= e($rec['responsavel_nome'] ?? 'Por atribuir') ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
    <?php endif; ?>
</main>

<footer>
    <div class="container">
        EduSpace &bull; Programação para a Web em PHP
    </div>
</footer>
</body>
</html>
