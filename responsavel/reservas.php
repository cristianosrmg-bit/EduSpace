<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/seguranca.php';
require_once dirname(__DIR__) . '/includes/layout.php';
require_once dirname(__DIR__) . '/includes/mailer.php';

if (!estaAutenticado()) {
    header('Location: ../login.php');
    exit;
}

exigirPerfil(['responsavel', 'administrador']);

$utilizador = obterUtilizadorAtual();
if ($utilizador === null) {
    header('Location: ../login.php');
    exit;
}

$ehAdmin = ($utilizador['perfil'] === 'administrador');

/**
 * Formata uma data/hora SQL para leitura institucional (dd/mm/aaaa HH:mm).
 */
function formatarDataHoraResp(string $dataHoraSql): string
{
    $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $dataHoraSql);
    return $dt !== false ? $dt->format('d/m/Y H:i') : $dataHoraSql;
}

/**
 * Devolve etiqueta e classe CSS do estado da reserva.
 *
 * @return array{0: string, 1: string}
 */
function etiquetaEstadoResp(string $estado): array
{
    return match ($estado) {
        'pendente'  => ['Pendente', 'tag-pendente'],
        'aprovado'  => ['Aprovado', 'tag-aprovado'],
        'recusado'  => ['Recusado', 'tag-recusado'],
        'cancelado' => ['Cancelado', 'tag-cancelado'],
        default     => [ucfirst($estado), ''],
    };
}

$estadosFiltro = ['pendente', 'aprovado', 'recusado', 'cancelado', 'todas'];
$estadoFiltro = strtolower(trim((string) ($_GET['estado'] ?? ($_POST['estado_filtro'] ?? 'pendente'))));
if (!in_array($estadoFiltro, $estadosFiltro, true)) {
    $estadoFiltro = 'pendente';
}

$erros = [];
$sucesso = '';
$avisoEmail = '';
$reservas = [];
$contagens = [
    'pendente'  => 0,
    'aprovado'  => 0,
    'recusado'  => 0,
    'cancelado' => 0,
    'todas'     => 0,
];

if (!($pdo instanceof PDO)) {
    $erros[] = $dbErro ?? 'Não foi possível estabelecer ligação à base de dados.';
} else {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $tokenCsrf = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : null;
        $reservaId = filter_input(INPUT_POST, 'reserva_id', FILTER_VALIDATE_INT);
        $decisao = trim((string) ($_POST['decisao'] ?? ''));

        if (!validarCsrf($tokenCsrf)) {
            $erros[] = 'Pedido inválido (falha na validação de segurança CSRF). Atualize a página e tente novamente.';
        } elseif ($reservaId === false || $reservaId === null || $reservaId <= 0) {
            $erros[] = 'Identificador de reserva inválido.';
        } elseif (!in_array($decisao, ['aprovado', 'recusado'], true)) {
            $erros[] = 'Decisão inválida.';
        } else {
            $reservaIdInt = (int) $reservaId;
            $dadosEmail = null;

            try {
                $pdo->beginTransaction();

                // Bloqueia a reserva e o respetivo recurso com verificação de permissão
                $sqlLock = 'SELECT r.id, r.recurso_id, r.inicio, r.fim, r.motivo, r.estado,
                                   rec.nome AS recurso_nome, rec.responsavel_id,
                                   u.nome AS requerente_nome, u.email AS requerente_email
                            FROM reservas r
                            INNER JOIN recursos rec ON rec.id = r.recurso_id
                            INNER JOIN utilizadores u ON u.id = r.utilizador_id
                            WHERE r.id = :id';
                $paramsLock = [':id' => $reservaIdInt];

                if (!$ehAdmin) {
                    $sqlLock .= ' AND rec.responsavel_id = :responsavel_id';
                    $paramsLock[':responsavel_id'] = (int) $utilizador['id'];
                }

                $sqlLock .= ' FOR UPDATE';

                $stmtLock = $pdo->prepare($sqlLock);
                $stmtLock->execute($paramsLock);
                $reserva = $stmtLock->fetch();

                if (!$reserva) {
                    $pdo->rollBack();
                    $erros[] = 'Reserva não encontrada ou sem permissão para decidir sobre este recurso.';
                } elseif ((string) $reserva['estado'] !== 'pendente') {
                    $pdo->rollBack();
                    $erros[] = 'Esta reserva já não se encontra no estado pendente.';
                } else {
                    $conflitoAprovado = false;
                    if ($decisao === 'aprovado') {
                        $stmtConflito = $pdo->prepare(
                            "SELECT id
                             FROM reservas
                             WHERE recurso_id = :recurso_id
                               AND id <> :id
                               AND estado = 'aprovado'
                               AND inicio < :fim
                               AND fim > :inicio
                             LIMIT 1"
                        );
                        $stmtConflito->execute([
                            ':recurso_id' => (int) $reserva['recurso_id'],
                            ':id'         => $reservaIdInt,
                            ':fim'        => (string) $reserva['fim'],
                            ':inicio'     => (string) $reserva['inicio'],
                        ]);
                        $conflitoAprovado = (bool) $stmtConflito->fetch();
                    }

                    if ($conflitoAprovado) {
                        $pdo->rollBack();
                        $erros[] = 'Não é possível aprovar: já existe outra reserva aprovada que se sobrepõe a este horário.';
                    } else {
                        $sqlUpdate = "UPDATE reservas r
                                      INNER JOIN recursos rec ON rec.id = r.recurso_id
                                      SET r.estado = :novo_estado
                                      WHERE r.id = :id
                                        AND r.estado = 'pendente'";
                        $paramsUpdate = [
                            ':novo_estado' => $decisao,
                            ':id'          => $reservaIdInt,
                        ];

                        if (!$ehAdmin) {
                            $sqlUpdate .= ' AND rec.responsavel_id = :responsavel_id';
                            $paramsUpdate[':responsavel_id'] = (int) $utilizador['id'];
                        }

                        $stmtUpdate = $pdo->prepare($sqlUpdate);
                        $stmtUpdate->execute($paramsUpdate);

                        if ($stmtUpdate->rowCount() !== 1) {
                            $pdo->rollBack();
                            $erros[] = 'Não foi possível atualizar o estado da reserva.';
                        } else {
                            $pdo->commit();
                            $dadosEmail = $reserva;
                            $estadoLabel = $decisao === 'aprovado' ? 'aprovada' : 'recusada';
                            $sucesso = sprintf(
                                'Reserva #%d (%s) marcada como %s com sucesso.',
                                $reservaIdInt,
                                (string) $reserva['recurso_nome'],
                                $estadoLabel
                            );
                        }
                    }
                }
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('EduSpace Responsavel Decisao Error: ' . $ex->getMessage());
                $erros[] = 'Ocorreu um erro ao processar a decisão. Tente novamente.';
            }

            // Envio de email apenas após commit
            if ($dadosEmail !== null) {
                $reqEmail = trim((string) ($dadosEmail['requerente_email'] ?? ''));
                if ($reqEmail !== '' && filter_var($reqEmail, FILTER_VALIDATE_EMAIL)) {
                    $estadoTitulo = $decisao === 'aprovado' ? 'Aprovada' : 'Recusada';
                    $reqNome = (string) ($dadosEmail['requerente_nome'] ?? 'Utilizador');
                    $recNome = (string) ($dadosEmail['recurso_nome'] ?? 'Recurso');
                    $inicioFmt = formatarDataHoraResp((string) $dadosEmail['inicio']);
                    $fimFmt = formatarDataHoraResp((string) $dadosEmail['fim']);

                    $assunto = 'EduSpace — Reserva ' . $estadoTitulo . ': ' . $recNome;
                    $corpoHtml = '<div style="font-family:Arial,sans-serif;color:#1e2429;line-height:1.5;">'
                        . '<h2 style="color:#1f3a52;margin-bottom:12px;">EduSpace — Decisão sobre Pedido de Reserva</h2>'
                        . '<p>Caro(a) ' . e($reqNome) . ',</p>'
                        . '<p>O seu pedido de reserva foi <strong>' . e(strtolower($estadoTitulo)) . '</strong>:</p>'
                        . '<ul style="padding-left:18px;">'
                        . '<li><strong>Recurso:</strong> ' . e($recNome) . '</li>'
                        . '<li><strong>Início:</strong> ' . e($inicioFmt) . '</li>'
                        . '<li><strong>Fim:</strong> ' . e($fimFmt) . '</li>'
                        . '<li><strong>Decisão:</strong> ' . e($estadoTitulo) . '</li>'
                        . '</ul>'
                        . '<p style="color:#55606b;font-size:13px;">Consulte o histórico em Minhas Reservas no portal EduSpace.</p>'
                        . '</div>';

                    $corpoTexto = "EduSpace - Decisão sobre Pedido de Reserva\n\n"
                        . "Caro(a) {$reqNome},\n\n"
                        . "Recurso: {$recNome}\n"
                        . "Início: {$inicioFmt}\n"
                        . "Fim: {$fimFmt}\n"
                        . "Decisão: {$estadoTitulo}\n";

                    if (!enviarMail($reqEmail, $assunto, $corpoHtml, $corpoTexto)) {
                        error_log('EduSpace Responsavel Mail Error: falha ao notificar requerente da reserva #' . $reservaIdInt);
                        $avisoEmail = 'Nota: a decisão foi gravada, mas não foi possível enviar o email de notificação ao requerente.';
                    }
                }
            }
        }
    }

    try {
        // Contagem por estado para os separadores de filtro
        $sqlCounts = 'SELECT r.estado, COUNT(*) AS total
                      FROM reservas r
                      INNER JOIN recursos rec ON rec.id = r.recurso_id';
        $paramsCounts = [];
        if (!$ehAdmin) {
            $sqlCounts .= ' WHERE rec.responsavel_id = :responsavel_id';
            $paramsCounts[':responsavel_id'] = (int) $utilizador['id'];
        }
        $sqlCounts .= ' GROUP BY r.estado';

        $stmtCounts = $pdo->prepare($sqlCounts);
        $stmtCounts->execute($paramsCounts);
        foreach ($stmtCounts->fetchAll() as $rowCount) {
            $est = (string) $rowCount['estado'];
            $tot = (int) $rowCount['total'];
            if (array_key_exists($est, $contagens)) {
                $contagens[$est] = $tot;
            }
            $contagens['todas'] += $tot;
        }

        // Listagem filtrada
        $sqlLista = 'SELECT r.id, r.recurso_id, r.inicio, r.fim, r.motivo, r.estado, r.criado_em,
                            rec.nome AS recurso_nome, rec.tipo AS recurso_tipo,
                            u.nome AS requerente_nome, u.email AS requerente_email
                     FROM reservas r
                     INNER JOIN recursos rec ON rec.id = r.recurso_id
                     INNER JOIN utilizadores u ON u.id = r.utilizador_id';
        $condicoes = [];
        $paramsLista = [];

        if (!$ehAdmin) {
            $condicoes[] = 'rec.responsavel_id = :responsavel_id';
            $paramsLista[':responsavel_id'] = (int) $utilizador['id'];
        }
        if ($estadoFiltro !== 'todas') {
            $condicoes[] = 'r.estado = :estado';
            $paramsLista[':estado'] = $estadoFiltro;
        }
        if (!empty($condicoes)) {
            $sqlLista .= ' WHERE ' . implode(' AND ', $condicoes);
        }

        $sqlLista .= " ORDER BY CASE WHEN r.estado = 'pendente' THEN 0 ELSE 1 END ASC, r.inicio ASC";

        $stmtLista = $pdo->prepare($sqlLista);
        $stmtLista->execute($paramsLista);
        $reservas = $stmtLista->fetchAll();
    } catch (PDOException $ex) {
        error_log('EduSpace Responsavel Lista Error: ' . $ex->getMessage());
        $erros[] = 'Não foi possível carregar os pedidos de reserva.';
    }
}

renderHeader('Aprovações de Reservas - EduSpace');
?>
<style>
    .filter-tabs {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
        margin-bottom: 16px;
    }
    .filter-tab {
        display: inline-block;
        padding: 5px 11px;
        border-radius: 4px;
        border: 1px solid var(--border);
        background: var(--surface);
        color: var(--text);
        font-size: 0.86rem;
        font-weight: 500;
        text-decoration: none;
    }
    .filter-tab:hover {
        background: var(--surface-alt);
        text-decoration: none;
    }
    .filter-tab.active {
        background: var(--accent);
        border-color: var(--accent);
        color: #ffffff;
    }
    .notice-warn {
        background: var(--warn-bg);
        color: var(--warn-text);
        border-color: var(--warn-border);
    }
    .tag-pendente { background: var(--warn-bg); color: var(--warn-text); border-color: var(--warn-border); }
    .tag-aprovado { background: var(--ok-bg); color: var(--ok-text); border-color: var(--ok-border); }
    .tag-recusado { background: var(--err-bg); color: var(--err-text); border-color: var(--err-border); }
    .tag-cancelado { background: #eef1f3; color: #55606b; border-color: #d8dce0; }
    .decision-actions {
        display: flex;
        gap: 6px;
        flex-wrap: wrap;
    }
    .btn-aprovar {
        border-color: var(--ok-border);
        background: var(--ok-bg);
        color: var(--ok-text);
    }
    .btn-aprovar:hover {
        background: #dfeee3;
    }
    .btn-recusar {
        border-color: var(--err-border);
        background: var(--err-bg);
        color: var(--err-text);
    }
    .btn-recusar:hover {
        background: #f6e1e1;
    }
</style>

<h1 class="page-title">Aprovações de Reservas</h1>
<p class="page-subtitle">
    <?= $ehAdmin
        ? 'Gestão global de pedidos de reserva submetidos na plataforma.'
        : 'Pedidos de reserva referentes aos recursos sob a sua responsabilidade.' ?>
</p>

<?php if (!empty($erros)): ?>
    <div class="notice notice-err" role="alert">
        <?php foreach ($erros as $erro): ?>
            <div><?= e($erro) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($sucesso !== ''): ?>
    <div class="notice notice-ok" role="status"><?= e($sucesso) ?></div>
<?php endif; ?>

<?php if ($avisoEmail !== ''): ?>
    <div class="notice notice-warn" role="status"><?= e($avisoEmail) ?></div>
<?php endif; ?>

<nav class="filter-tabs" aria-label="Filtrar reservas por estado">
    <?php
    $labelsFiltro = [
        'pendente'  => 'Pendentes',
        'aprovado'  => 'Aprovadas',
        'recusado'  => 'Recusadas',
        'cancelado' => 'Canceladas',
        'todas'     => 'Todas',
    ];
    foreach ($labelsFiltro as $chave => $rotulo):
        ?>
        <a href="reservas.php?estado=<?= e($chave) ?>" class="filter-tab <?= $estadoFiltro === $chave ? 'active' : '' ?>">
            <?= e($rotulo) ?> (<?= (int) ($contagens[$chave] ?? 0) ?>)
        </a>
    <?php endforeach; ?>
</nav>

<section class="panel" aria-label="Pedidos de reserva">
    <div class="panel-head">
        <h2><?= e($labelsFiltro[$estadoFiltro] ?? 'Reservas') ?></h2>
        <span class="panel-count"><?= count($reservas) ?> registo(s)</span>
    </div>

    <?php if (!($pdo instanceof PDO)): ?>
        <div style="padding:14px;color:var(--muted);">Base de dados indisponível.</div>
    <?php elseif (empty($reservas)): ?>
        <div style="padding:14px;color:var(--muted);font-size:0.92rem;">
            Não existem reservas neste filtro.
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Recurso</th>
                        <th>Requerente</th>
                        <th>Horário</th>
                        <th>Motivo</th>
                        <th>Estado</th>
                        <th>Decisão</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reservas as $res): ?>
                        <?php [$estadoTxt, $estadoCls] = etiquetaEstadoResp((string) $res['estado']); ?>
                        <tr>
                            <td>
                                <a href="../recurso.php?id=<?= (int) $res['recurso_id'] ?>">
                                    <strong><?= e((string) $res['recurso_nome']) ?></strong>
                                </a>
                                <div style="margin-top:3px;">
                                    <span class="tag <?= (string) $res['recurso_tipo'] === 'sala' ? 'tag-sala' : 'tag-equipamento' ?>">
                                        <?= e((string) $res['recurso_tipo'] === 'sala' ? 'Sala' : 'Equipamento') ?>
                                    </span>
                                </div>
                            </td>
                            <td>
                                <strong><?= e((string) $res['requerente_nome']) ?></strong><br>
                                <small style="color:var(--muted);"><?= e((string) $res['requerente_email']) ?></small>
                            </td>
                            <td>
                                <?= e(formatarDataHoraResp((string) $res['inicio'])) ?><br>
                                <small style="color:var(--muted);">até <?= e(formatarDataHoraResp((string) $res['fim'])) ?></small>
                            </td>
                            <td><?= e((string) ($res['motivo'] !== '' ? $res['motivo'] : '—')) ?></td>
                            <td><span class="tag <?= e($estadoCls) ?>"><?= e($estadoTxt) ?></span></td>
                            <td>
                                <?php if ((string) $res['estado'] === 'pendente'): ?>
                                    <div class="decision-actions">
                                        <form method="post" action="reservas.php?estado=<?= e($estadoFiltro) ?>" style="margin:0;">
                                            <?= campoCsrf() ?>
                                            <input type="hidden" name="estado_filtro" value="<?= e($estadoFiltro) ?>">
                                            <input type="hidden" name="reserva_id" value="<?= (int) $res['id'] ?>">
                                            <input type="hidden" name="decisao" value="aprovado">
                                            <button type="submit" class="btn btn-aprovar">Aprovar</button>
                                        </form>
                                        <form method="post" action="reservas.php?estado=<?= e($estadoFiltro) ?>" style="margin:0;" onsubmit="return confirm('Confirmar recusa desta reserva?');">
                                            <?= campoCsrf() ?>
                                            <input type="hidden" name="estado_filtro" value="<?= e($estadoFiltro) ?>">
                                            <input type="hidden" name="reserva_id" value="<?= (int) $res['id'] ?>">
                                            <input type="hidden" name="decisao" value="recusado">
                                            <button type="submit" class="btn btn-recusar">Recusar</button>
                                        </form>
                                    </div>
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
