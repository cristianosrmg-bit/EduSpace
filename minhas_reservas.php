<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/seguranca.php';
require_once __DIR__ . '/includes/layout.php';

exigirAutenticacao();

$utilizador = obterUtilizadorAtual();
if ($utilizador === null) {
    header('Location: login.php');
    exit;
}

$mensagemSucesso = '';
$mensagemErro = '';
$reservas = [];

if (!($pdo instanceof PDO)) {
    $mensagemErro = $dbErro ?? 'Não foi possível estabelecer ligação à base de dados.';
} else {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $tokenCsrf = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : null;
        $reservaId = filter_input(INPUT_POST, 'reserva_id', FILTER_VALIDATE_INT);

        if (!validarCsrf($tokenCsrf)) {
            $mensagemErro = 'Pedido inválido (falha na validação de segurança CSRF).';
        } elseif ($reservaId === false || $reservaId === null || $reservaId <= 0) {
            $mensagemErro = 'Não foi selecionada uma reserva válida.';
        } else {
            try {
                $stmtCancelar = $pdo->prepare(
                    "UPDATE reservas
                     SET estado = 'cancelado'
                     WHERE id = :id
                       AND utilizador_id = :utilizador_id
                       AND estado IN ('pendente', 'aprovado')
                       AND inicio > NOW()"
                );
                $stmtCancelar->execute([
                    ':id'            => (int) $reservaId,
                    ':utilizador_id' => (int) $utilizador['id'],
                ]);

                if ($stmtCancelar->rowCount() === 1) {
                    $mensagemSucesso = 'Reserva cancelada com sucesso.';
                } else {
                    $mensagemErro = 'Não foi possível cancelar esta reserva. Confirme que lhe pertence, se encontra pendente ou aprovada e ainda não começou.';
                }
            } catch (PDOException $ex) {
                error_log('EduSpace Cancelamento Reserva Error: ' . $ex->getMessage());
                $mensagemErro = 'Ocorreu um erro ao cancelar a reserva. Tente novamente.';
            }
        }
    }

    try {
        $stmtColuna = $pdo->prepare(
            "SELECT 1
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'reservas'
               AND COLUMN_NAME = 'motivo'
             LIMIT 1"
        );
        $stmtColuna->execute();
        $temMotivo = (bool) $stmtColuna->fetchColumn();

        $motivoSelect = $temMotivo ? 'r.motivo,' : 'NULL AS motivo,';
        $stmtReservas = $pdo->prepare(
            "SELECT r.id, r.recurso_id, r.inicio, r.fim, r.estado,
                    {$motivoSelect}
                    rec.nome AS recurso_nome, rec.tipo AS recurso_tipo
             FROM reservas r
             INNER JOIN recursos rec ON rec.id = r.recurso_id
             WHERE r.utilizador_id = :utilizador_id
             ORDER BY
                CASE WHEN r.inicio >= NOW() THEN 0 ELSE 1 END ASC,
                CASE WHEN r.inicio >= NOW() THEN r.inicio END ASC,
                CASE WHEN r.inicio < NOW() THEN r.inicio END DESC"
        );
        $stmtReservas->execute([':utilizador_id' => (int) $utilizador['id']]);
        $reservas = $stmtReservas->fetchAll();
    } catch (PDOException $ex) {
        error_log('EduSpace Minhas Reservas Error: ' . $ex->getMessage());
        $mensagemErro = 'Não foi possível carregar as suas reservas.';
    }
}

function formatarDataHoraReserva(string $dataHoraSql): string
{
    $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $dataHoraSql);
    return $dt !== false ? $dt->format('d/m/Y H:i') : $dataHoraSql;
}

function etiquetaEstadoReserva(string $estado): array
{
    return match ($estado) {
        'pendente' => ['Pendente', 'tag-pendente'],
        'aprovado' => ['Aprovado', 'tag-aprovado'],
        'recusado' => ['Recusado', 'tag-recusado'],
        'cancelado' => ['Cancelado', 'tag-cancelado'],
        default => [ucfirst($estado), ''],
    };
}

renderHeader('Minhas Reservas - EduSpace');
?>
<style>
    .tag-pendente { background: var(--warn-bg); color: var(--warn-text); border-color: var(--warn-border); }
    .tag-aprovado { background: var(--ok-bg); color: var(--ok-text); border-color: var(--ok-border); }
    .tag-recusado { background: var(--err-bg); color: var(--err-text); border-color: var(--err-border); }
    .tag-cancelado { background: #eef1f3; color: #55606b; border-color: #d8dce0; }
    .actions-cell { white-space: nowrap; }
</style>

<h1 class="page-title">Minhas Reservas</h1>
<p class="page-subtitle">Consulte e, quando elegível, cancele os seus pedidos de reserva.</p>

<?php if ($mensagemSucesso !== ''): ?>
    <div class="notice notice-ok" role="status"><?= e($mensagemSucesso) ?></div>
<?php endif; ?>
<?php if ($mensagemErro !== ''): ?>
    <div class="notice notice-err" role="alert"><?= e($mensagemErro) ?></div>
<?php endif; ?>

<section class="panel" aria-label="Listagem das minhas reservas">
    <div class="panel-head">
        <h2>Reservas</h2>
        <a href="reservar.php" class="btn btn-primary">Pedir reserva</a>
    </div>

    <?php if (!($pdo instanceof PDO)): ?>
        <div style="padding:14px;color:var(--muted);">Não foi possível consultar as reservas.</div>
    <?php elseif (empty($reservas)): ?>
        <div style="padding:14px;color:var(--muted);">Não existem reservas associadas à sua conta.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Recurso</th>
                        <th>Início</th>
                        <th>Fim</th>
                        <th>Motivo / observações</th>
                        <th>Estado</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reservas as $reserva): ?>
                        <?php
                        [$estadoTexto, $estadoClasse] = etiquetaEstadoReserva((string) $reserva['estado']);
                        $inicioDt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $reserva['inicio']);
                        $podeCancelar = in_array((string) $reserva['estado'], ['pendente', 'aprovado'], true)
                            && $inicioDt !== false
                            && $inicioDt > new DateTimeImmutable('now');
                        ?>
                        <tr>
                            <td>
                                <a href="recurso.php?id=<?= (int) $reserva['recurso_id'] ?>">
                                    <strong><?= e((string) $reserva['recurso_nome']) ?></strong>
                                </a>
                                <div style="margin-top:3px;">
                                    <span class="tag <?= (string) $reserva['recurso_tipo'] === 'sala' ? 'tag-sala' : 'tag-equipamento' ?>">
                                        <?= e((string) $reserva['recurso_tipo'] === 'sala' ? 'Sala' : 'Equipamento') ?>
                                    </span>
                                </div>
                            </td>
                            <td><?= e(formatarDataHoraReserva((string) $reserva['inicio'])) ?></td>
                            <td><?= e(formatarDataHoraReserva((string) $reserva['fim'])) ?></td>
                            <td><?= e((string) ($reserva['motivo'] ?? '')) ?></td>
                            <td><span class="tag <?= e($estadoClasse) ?>"><?= e($estadoTexto) ?></span></td>
                            <td class="actions-cell">
                                <?php if ($podeCancelar): ?>
                                    <form method="post" action="minhas_reservas.php" onsubmit="return confirm('Cancelar esta reserva?');">
                                        <?= campoCsrf() ?>
                                        <input type="hidden" name="reserva_id" value="<?= (int) $reserva['id'] ?>">
                                        <button type="submit" class="btn">Cancelar</button>
                                    </form>
                                <?php else: ?>
                                    <span style="color:var(--muted);">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php
renderFooter();
