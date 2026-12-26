<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/seguranca.php';
require_once __DIR__ . '/includes/layout.php';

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
            'Ligação à base de dados ativa (%d recurso(s) registado(s)).',
            $totalRecursos
        );
    } catch (PDOException $ex) {
        error_log('EduSpace Query Error: ' . $ex->getMessage());
        $dbLigada = false;
        $dbMensagem = 'Ligação aberta, mas ocorreu um erro ao consultar os recursos (verifique se importou sql/database.sql).';
    }
}

renderHeader('EduSpace - Reserva de Salas e Equipamentos');
?>
    <h1 class="page-title">Salas e Equipamentos</h1>
    <p class="page-subtitle">Consulta e pedido de reserva de salas e equipamentos escolares.</p>

    <div class="notice <?= $dbLigada ? 'notice-ok' : 'notice-err' ?>" role="status">
        <?= e($dbMensagem) ?>
    </div>

    <?php if ($dbLigada): ?>
        <section class="panel" aria-label="Listagem de recursos disponíveis">
            <div class="panel-head">
                <h2>Recursos disponíveis</h2>
                <span class="panel-count"><?= count($recursos) ?> ativo(s)</span>
            </div>

            <?php if (empty($recursos)): ?>
                <div style="padding:14px;color:var(--muted);">
                    Não existem recursos ativos registados neste momento.
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Recurso</th>
                                <th>Tipo</th>
                                <th>Descrição</th>
                                <th>Responsável</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recursos as $rec): ?>
                                <tr>
                                    <td>
                                        <a href="recurso.php?id=<?= (int) $rec['id'] ?>">
                                            <strong><?= e((string) $rec['nome']) ?></strong>
                                        </a>
                                    </td>
                                    <td>
                                        <span class="tag <?= $rec['tipo'] === 'sala' ? 'tag-sala' : 'tag-equipamento' ?>">
                                            <?= e($rec['tipo'] === 'sala' ? 'Sala' : 'Equipamento') ?>
                                        </span>
                                    </td>
                                    <td><?= e($rec['descricao'] ?: '—') ?></td>
                                    <td><?= e($rec['responsavel_nome'] ?? 'Por atribuir') ?></td>
                                    <td style="white-space:nowrap;">
                                        <a href="recurso.php?id=<?= (int) $rec['id'] ?>" class="btn">Ver ficha</a>
                                        <a href="reservar.php?recurso_id=<?= (int) $rec['id'] ?>" class="btn btn-primary">Reservar</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
<?php
renderFooter();
