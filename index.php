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
            'Ligação PDO à base de dados estabelecida com sucesso (%d recurso(s) registado(s)).',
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
    <h1>Reserva de Salas e Equipamentos</h1>
    <p class="subtitle">Estrutura modular do projeto EduSpace com sessão segura, proteção CSRF e PDO.</p>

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
                                <?= e((string) $rec['tipo']) ?>
                            </span>
                            <h2><?= e((string) $rec['nome']) ?></h2>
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
<?php
renderFooter();
