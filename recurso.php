<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/seguranca.php';
require_once __DIR__ . '/includes/layout.php';

function formatarDataHoraFichar(string $dataHoraSql): string
{
    $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $dataHoraSql);
    return $dt !== false ? $dt->format('d/m/Y H:i') : $dataHoraSql;
}

function formatarHoraPt(string $dataHoraSql): string
{
    $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $dataHoraSql);
    return $dt !== false ? $dt->format('H:i') : $dataHoraSql;
}

$recursoId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$recursoId = $recursoId !== false && $recursoId !== null && $recursoId > 0 ? (int) $recursoId : 0;
$recurso = null;
$mensagemErro = '';

$semanaInput = trim((string) ($_GET['semana'] ?? ''));
$semanaDate = DateTimeImmutable::createFromFormat('!Y-m-d', $semanaInput);
$semanaErros = $semanaInput !== ''
    ? DateTimeImmutable::getLastErrors()
    : false;
$semanaValida = $semanaDate !== false
    && $semanaInput !== ''
    && (!is_array($semanaErros) || ($semanaErros['warning_count'] === 0 && $semanaErros['error_count'] === 0))
    && $semanaDate->format('Y-m-d') === $semanaInput;

if (!$semanaValida) {
    $hoje = new DateTimeImmutable('today');
    $diaSemana = (int) $hoje->format('N');
    $inicioSemana = $hoje->modify('-' . ($diaSemana - 1) . ' days');
} else {
    $diaSemana = (int) $semanaDate->format('N');
    $inicioSemana = $semanaDate->modify('-' . ($diaSemana - 1) . ' days');
}

$fimSemana = $inicioSemana->modify('+7 days');
$diasSemana = [];
for ($i = 0; $i < 7; $i++) {
    $dia = $inicioSemana->modify("+{$i} days");
    $diasSemana[$dia->format('Y-m-d')] = [
        'data' => $dia,
        'reservas' => [],
    ];
}

if ($recursoId <= 0) {
    $mensagemErro = 'O identificador do recurso é inválido.';
} elseif (!($pdo instanceof PDO)) {
    $mensagemErro = $dbErro ?? 'Não foi possível estabelecer ligação à base de dados.';
} else {
    try {
        $stmtRecurso = $pdo->prepare(
            'SELECT r.id, r.nome, r.tipo, r.descricao, r.ativo, u.nome AS responsavel_nome
             FROM recursos r
             LEFT JOIN utilizadores u ON u.id = r.responsavel_id
             WHERE r.id = :id
             LIMIT 1'
        );
        $stmtRecurso->execute([':id' => $recursoId]);
        $recurso = $stmtRecurso->fetch();

        if (!$recurso) {
            http_response_code(404);
            $mensagemErro = 'Recurso não encontrado.';
        } elseif ((int) $recurso['ativo'] !== 1) {
            http_response_code(404);
            $mensagemErro = 'Este recurso não se encontra disponível.';
        } else {
            $stmtOcupacao = $pdo->prepare(
                "SELECT inicio, fim, estado
                 FROM reservas
                 WHERE recurso_id = :recurso_id
                   AND estado IN ('pendente', 'aprovado')
                   AND inicio < :fim_semana
                   AND fim > :inicio_semana
                 ORDER BY inicio ASC"
            );
            $stmtOcupacao->execute([
                ':recurso_id' => $recursoId,
                ':inicio_semana' => $inicioSemana->format('Y-m-d 00:00:00'),
                ':fim_semana' => $fimSemana->format('Y-m-d 00:00:00'),
            ]);

            foreach ($stmtOcupacao->fetchAll() as $reserva) {
                $inicioReserva = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $reserva['inicio']);
                $fimReserva = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $reserva['fim']);
                if ($inicioReserva === false || $fimReserva === false) {
                    continue;
                }

                for ($i = 0; $i < 7; $i++) {
                    $dia = $inicioSemana->modify("+{$i} days")->setTime(0, 0, 0);
                    $fimDia = $dia->modify('+1 day');
                    if ($inicioReserva < $fimDia && $fimReserva > $dia) {
                        $chaveDia = $dia->format('Y-m-d');
                        $diasSemana[$chaveDia]['reservas'][] = $reserva;
                    }
                }
            }
        }
    } catch (PDOException $ex) {
        error_log('EduSpace Recurso Error: ' . $ex->getMessage());
        $mensagemErro = 'Não foi possível carregar este recurso neste momento.';
    }
}

renderHeader($recurso ? (string) $recurso['nome'] . ' - EduSpace' : 'Recurso - EduSpace');
?>
<style>
    .resource-details { padding: 16px; }
    .resource-meta { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 12px; }
    .resource-description { color: var(--muted); margin: 0 0 12px; }
    .week-nav { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 12px; }
    .week-title { margin: 0; }
    .occupation-table td:first-child { width: 150px; font-weight: 600; white-space: nowrap; }
    .slot-row { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 5px 0; }
    .slot-row + .slot-row { border-top: 1px solid var(--border); }
    .tag-pendente { background: var(--warn-bg); color: var(--warn-text); border-color: var(--warn-border); }
    .tag-aprovado { background: var(--ok-bg); color: var(--ok-text); border-color: var(--ok-border); }
    .empty-week { color: var(--muted); font-size: 0.88rem; }
</style>

<?php if ($recurso === null): ?>
    <h1 class="page-title">Recurso</h1>
    <div class="notice notice-err" role="alert"><?= e($mensagemErro) ?></div>
    <a href="index.php" class="btn">Voltar aos recursos</a>
<?php else: ?>
    <h1 class="page-title"><?= e((string) $recurso['nome']) ?></h1>
    <p class="page-subtitle">Ficha do recurso e ocupação semanal.</p>

    <section class="panel" aria-label="Ficha do recurso">
        <div class="resource-details">
            <div class="resource-meta">
                <span class="tag <?= (string) $recurso['tipo'] === 'sala' ? 'tag-sala' : 'tag-equipamento' ?>">
                    <?= e((string) $recurso['tipo'] === 'sala' ? 'Sala' : 'Equipamento') ?>
                </span>
            </div>
            <p class="resource-description"><?= e((string) ($recurso['descricao'] ?: 'Sem descrição disponível.')) ?></p>
            <p style="margin:0 0 14px;"><strong>Responsável:</strong> <?= e((string) ($recurso['responsavel_nome'] ?? 'Por atribuir')) ?></p>
            <a href="reservar.php?recurso_id=<?= (int) $recurso['id'] ?>" class="btn btn-primary">Pedir reserva</a>
        </div>
    </section>

    <section class="panel" aria-label="Ocupação do recurso por semana" style="margin-top:18px;">
        <div class="panel-head">
            <h2 class="week-title">Ocupação semanal</h2>
            <span class="panel-count">
                <?= e($inicioSemana->format('d/m/Y')) ?> &ndash; <?= e($fimSemana->modify('-1 day')->format('d/m/Y')) ?>
            </span>
        </div>
        <div style="padding:14px;">
            <?php
            $semanaAnterior = $inicioSemana->modify('-7 days')->format('Y-m-d');
            $semanaAtual = (new DateTimeImmutable('today'))->modify(
                '-' . (((int) (new DateTimeImmutable('today'))->format('N')) - 1) . ' days'
            )->format('Y-m-d');
            $semanaSeguinte = $inicioSemana->modify('+7 days')->format('Y-m-d');
            ?>
            <div class="week-nav">
                <a class="btn" href="recurso.php?id=<?= (int) $recurso['id'] ?>&semana=<?= e($semanaAnterior) ?>">Semana anterior</a>
                <a class="btn" href="recurso.php?id=<?= (int) $recurso['id'] ?>&semana=<?= e($semanaAtual) ?>">Semana atual</a>
                <a class="btn" href="recurso.php?id=<?= (int) $recurso['id'] ?>&semana=<?= e($semanaSeguinte) ?>">Próxima semana</a>
            </div>

            <div class="table-wrap">
                <table class="data-table occupation-table">
                    <thead>
                        <tr>
                            <th>Dia</th>
                            <th>Horários ocupados</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($diasSemana as $chaveDia => $diaInfo): ?>
                            <?php
                            $nomesDias = [
                                1 => 'Segunda-feira',
                                2 => 'Terça-feira',
                                3 => 'Quarta-feira',
                                4 => 'Quinta-feira',
                                5 => 'Sexta-feira',
                                6 => 'Sábado',
                                7 => 'Domingo',
                            ];
                            $nomeDia = $nomesDias[(int) $diaInfo['data']->format('N')] ?? '';
                            ?>
                            <tr>
                                <td><?= e($nomeDia) ?><br><?= e($diaInfo['data']->format('d/m/Y')) ?></td>
                                <td>
                                    <?php if (empty($diaInfo['reservas'])): ?>
                                        <span class="empty-week">Sem reservas pendentes ou aprovadas.</span>
                                    <?php else: ?>
                                        <?php foreach ($diaInfo['reservas'] as $ocupacao): ?>
                                            <?php $estado = (string) $ocupacao['estado']; ?>
                                            <div class="slot-row">
                                                <span>
                                                    <?= e(formatarHoraPt((string) $ocupacao['inicio'])) ?>
                                                    &ndash;
                                                    <?= e(formatarHoraPt((string) $ocupacao['fim'])) ?>
                                                </span>
                                                <span class="tag <?= $estado === 'aprovado' ? 'tag-aprovado' : 'tag-pendente' ?>">
                                                    <?= e($estado === 'aprovado' ? 'Aprovado' : 'Pendente') ?>
                                                </span>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
<?php endif; ?>
<?php
renderFooter();
