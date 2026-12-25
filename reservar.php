<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/seguranca.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/mailer.php';

exigirAutenticacao();

$utilizador = obterUtilizadorAtual();
if ($utilizador === null) {
    header('Location: login.php');
    exit;
}

/**
 * Converte uma data/hora submetida por datetime-local para DateTimeImmutable.
 */
function parseDataHoraReserva(string $valor): ?DateTimeImmutable
{
    $valor = trim($valor);
    if ($valor === '') {
        return null;
    }

    $formatos = ['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d H:i:s'];
    foreach ($formatos as $formato) {
        $dt = DateTimeImmutable::createFromFormat($formato, $valor);
        $errosParse = DateTimeImmutable::getLastErrors();
        $temErros = is_array($errosParse)
            && ($errosParse['warning_count'] > 0 || $errosParse['error_count'] > 0);

        if ($dt !== false && !$temErros) {
            return $dt;
        }
    }

    return null;
}

/**
 * Formata uma data/hora SQL para leitura institucional (dd/mm/aaaa HH:mm).
 */
function formatarDataHoraPt(string $dataHoraSql): string
{
    $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $dataHoraSql);
    if ($dt === false) {
        return $dataHoraSql;
    }

    return $dt->format('d/m/Y H:i');
}

$erros = [];
$sucesso = '';
$avisoEmail = '';
$recursos = [];
$ocupadosPorRecurso = [];

$recursoIdSelecionado = (int) ($_POST['recurso_id'] ?? ($_GET['recurso_id'] ?? 0));
$inicioInput = trim((string) ($_POST['inicio'] ?? ''));
$fimInput = trim((string) ($_POST['fim'] ?? ''));
$motivo = trim((string) ($_POST['motivo'] ?? ''));

if (!($pdo instanceof PDO)) {
    $erros[] = $dbErro ?? 'Não foi possível estabelecer ligação à base de dados.';
} else {
    try {
        $stmtRec = $pdo->query(
            'SELECT id, nome, tipo
             FROM recursos
             WHERE ativo = 1
             ORDER BY tipo ASC, nome ASC'
        );
        $recursos = $stmtRec->fetchAll();

        if ($recursoIdSelecionado <= 0 && !empty($recursos)) {
            $recursoIdSelecionado = (int) $recursos[0]['id'];
        }
    } catch (PDOException $ex) {
        error_log('EduSpace Reservar Recursos Error: ' . $ex->getMessage());
        $erros[] = 'Não foi possível carregar os recursos disponíveis.';
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($erros)) {
        $tokenCsrf = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : null;

        if (!validarCsrf($tokenCsrf)) {
            $erros[] = 'Pedido inválido (falha na validação de segurança CSRF). Atualize a página e tente novamente.';
        } else {
            $recursoIdPost = filter_input(INPUT_POST, 'recurso_id', FILTER_VALIDATE_INT);
            if ($recursoIdPost === false || $recursoIdPost === null || $recursoIdPost <= 0) {
                $erros[] = 'Selecione um recurso válido.';
            } else {
                $recursoIdSelecionado = (int) $recursoIdPost;
            }

            $dtInicio = parseDataHoraReserva($inicioInput);
            $dtFim = parseDataHoraReserva($fimInput);

            if ($dtInicio === null || $dtFim === null) {
                $erros[] = 'Indique datas e horas de início e fim válidas.';
            } else {
                $agora = new DateTimeImmutable('now');
                if ($dtInicio < $agora) {
                    $erros[] = 'A data e hora de início não podem estar no passado.';
                }
                if ($dtInicio >= $dtFim) {
                    $erros[] = 'A data e hora de fim devem ser posteriores à data e hora de início.';
                }
            }

            if (mb_strlen($motivo) > 1000) {
                $erros[] = 'O motivo ou observações não podem exceder 1000 caracteres.';
            }

            if (empty($erros) && $dtInicio !== null && $dtFim !== null) {
                $inicioSql = $dtInicio->format('Y-m-d H:i:s');
                $fimSql = $dtFim->format('Y-m-d H:i:s');
                $recursoBloqueado = null;

                try {
                    $pdo->beginTransaction();

                    // Bloqueia o registo do recurso para serializar pedidos simultâneos no InnoDB
                    $stmtLock = $pdo->prepare(
                        'SELECT r.id, r.nome, r.responsavel_id,
                                u.nome AS responsavel_nome, u.email AS responsavel_email
                         FROM recursos r
                         LEFT JOIN utilizadores u ON u.id = r.responsavel_id
                         WHERE r.id = :id AND r.ativo = 1
                         FOR UPDATE'
                    );
                    $stmtLock->execute([':id' => $recursoIdSelecionado]);
                    $recursoBloqueado = $stmtLock->fetch();

                    if (!$recursoBloqueado) {
                        $pdo->rollBack();
                        $erros[] = 'O recurso selecionado não existe ou encontra-se inativo.';
                    } else {
                        // Verifica sobreposição estrita com reservas pendentes ou aprovadas
                        $stmtConflito = $pdo->prepare(
                            "SELECT id
                             FROM reservas
                             WHERE recurso_id = :recurso_id
                               AND estado IN ('pendente', 'aprovado')
                               AND inicio < :fim
                               AND fim > :inicio
                             LIMIT 1"
                        );
                        $stmtConflito->execute([
                            ':recurso_id' => $recursoIdSelecionado,
                            ':fim'        => $fimSql,
                            ':inicio'     => $inicioSql,
                        ]);

                        if ($stmtConflito->fetch()) {
                            $pdo->rollBack();
                            $erros[] = 'O horário escolhido sobrepõe-se a uma reserva pendente ou aprovada existente. Consulte os horários ocupados e escolha outro intervalo.';
                        } else {
                            $stmtInsert = $pdo->prepare(
                                "INSERT INTO reservas (recurso_id, utilizador_id, inicio, fim, motivo, estado)
                                 VALUES (:recurso_id, :utilizador_id, :inicio, :fim, :motivo, 'pendente')"
                            );
                            $stmtInsert->execute([
                                ':recurso_id'    => $recursoIdSelecionado,
                                ':utilizador_id' => (int) $utilizador['id'],
                                ':inicio'        => $inicioSql,
                                ':fim'           => $fimSql,
                                ':motivo'        => $motivo,
                            ]);

                            $novaReservaId = (int) $pdo->lastInsertId();
                            $pdo->commit();

                            $sucesso = sprintf(
                                'Pedido de reserva #%d registado com sucesso para "%s" (%s a %s). O pedido encontra-se no estado pendente a aguardar decisão.',
                                $novaReservaId,
                                (string) $recursoBloqueado['nome'],
                                formatarDataHoraPt($inicioSql),
                                formatarDataHoraPt($fimSql)
                            );

                            // Notificação enviada apenas após commit para não manter bloqueios durante I/O
                            $respEmail = trim((string) ($recursoBloqueado['responsavel_email'] ?? ''));
                            if ($respEmail !== '' && filter_var($respEmail, FILTER_VALIDATE_EMAIL)) {
                                $respNome = trim((string) ($recursoBloqueado['responsavel_nome'] ?? 'Responsável'));
                                $assunto = 'EduSpace — Novo pedido de reserva: ' . (string) $recursoBloqueado['nome'];

                                $motivoHtml = $motivo !== ''
                                    ? '<li><strong>Motivo / Observações:</strong> ' . e($motivo) . '</li>'
                                    : '';
                                $motivoTxt = $motivo !== ''
                                    ? "Motivo / Observações: {$motivo}\n"
                                    : '';

                                $corpoHtml = '<div style="font-family:Arial,sans-serif;color:#1e2429;line-height:1.5;">'
                                    . '<h2 style="color:#1f3a52;margin-bottom:12px;">EduSpace — Novo Pedido de Reserva</h2>'
                                    . '<p>Caro(a) ' . e($respNome) . ',</p>'
                                    . '<p>Foi submetido um novo pedido de reserva para um recurso sob a sua responsabilidade:</p>'
                                    . '<ul style="padding-left:18px;">'
                                    . '<li><strong>Recurso:</strong> ' . e((string) $recursoBloqueado['nome']) . '</li>'
                                    . '<li><strong>Requerente:</strong> ' . e((string) $utilizador['nome']) . ' (' . e((string) $utilizador['email']) . ')</li>'
                                    . '<li><strong>Início:</strong> ' . e(formatarDataHoraPt($inicioSql)) . '</li>'
                                    . '<li><strong>Fim:</strong> ' . e(formatarDataHoraPt($fimSql)) . '</li>'
                                    . $motivoHtml
                                    . '<li><strong>Estado:</strong> Pendente</li>'
                                    . '</ul>'
                                    . '<p style="color:#55606b;font-size:13px;">Aceda ao portal EduSpace para aprovar ou recusar este pedido.</p>'
                                    . '</div>';

                                $corpoTexto = "EduSpace - Novo Pedido de Reserva\n\n"
                                    . "Caro(a) {$respNome},\n\n"
                                    . "Recurso: {$recursoBloqueado['nome']}\n"
                                    . "Requerente: {$utilizador['nome']} ({$utilizador['email']})\n"
                                    . 'Início: ' . formatarDataHoraPt($inicioSql) . "\n"
                                    . 'Fim: ' . formatarDataHoraPt($fimSql) . "\n"
                                    . $motivoTxt
                                    . "Estado: Pendente\n";

                                $enviado = enviarMail($respEmail, $assunto, $corpoHtml, $corpoTexto);
                                if (!$enviado) {
                                    error_log('EduSpace Reservar Mail Error: falha ao notificar responsavel da reserva #' . $novaReservaId);
                                    $avisoEmail = 'Nota: a reserva foi registada, mas não foi possível notificar o responsável por email neste momento.';
                                }
                            }

                            $inicioInput = '';
                            $fimInput = '';
                            $motivo = '';
                        }
                    }
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('EduSpace Reservar Transaction Error: ' . $e->getMessage());
                    $erros[] = 'Ocorreu um erro ao processar o pedido de reserva. Tente novamente.';
                }
            }
        }
    }

    // Carrega os próximos horários ocupados (sem expor dados pessoais ou motivos)
    if (!empty($recursos)) {
        try {
            $stmtOcup = $pdo->query(
                "SELECT recurso_id, inicio, fim, estado
                 FROM reservas
                 WHERE estado IN ('pendente', 'aprovado')
                   AND fim >= NOW()
                 ORDER BY inicio ASC"
            );
            foreach ($stmtOcup->fetchAll() as $linha) {
                $rid = (int) $linha['recurso_id'];
                if (!isset($ocupadosPorRecurso[$rid])) {
                    $ocupadosPorRecurso[$rid] = [];
                }
                if (count($ocupadosPorRecurso[$rid]) < 15) {
                    $ocupadosPorRecurso[$rid][] = [
                        'inicio' => formatarDataHoraPt((string) $linha['inicio']),
                        'fim'    => formatarDataHoraPt((string) $linha['fim']),
                        'estado' => (string) $linha['estado'],
                    ];
                }
            }
        } catch (PDOException $ex) {
            error_log('EduSpace Reservar Ocupados Error: ' . $ex->getMessage());
        }
    }
}

$ocupadosAtuais = $ocupadosPorRecurso[$recursoIdSelecionado] ?? [];

renderHeader('Pedir Reserva - EduSpace');
?>
<style>
    .reserve-grid {
        display: grid;
        grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr);
        gap: 18px;
        align-items: start;
    }
    .panel-body {
        padding: 18px 16px;
    }
    .form-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 12px;
    }
    .form-group {
        margin-bottom: 14px;
    }
    .form-group label {
        display: block;
        margin-bottom: 5px;
        font-size: 0.89rem;
        font-weight: 600;
        color: var(--text);
    }
    .form-control {
        width: 100%;
        padding: 8px 10px;
        border: 1px solid var(--border);
        border-radius: 4px;
        font-size: 0.93rem;
        font-family: inherit;
        background: var(--surface);
        color: var(--text);
    }
    .form-control:focus {
        outline: none;
        border-color: var(--accent);
    }
    .form-hint {
        display: block;
        margin-top: 4px;
        font-size: 0.81rem;
        color: var(--muted);
    }
    .notice-warn {
        background: var(--warn-bg);
        color: var(--warn-text);
        border-color: var(--warn-border);
    }
    .form-actions {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        flex-wrap: wrap;
        margin-top: 6px;
    }
    .slot-list {
        list-style: none;
        margin: 0;
        padding: 0;
    }
    .slot-list li {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 10px 14px;
        border-bottom: 1px solid var(--border);
        font-size: 0.88rem;
    }
    .slot-list li:last-child {
        border-bottom: none;
    }
    .tag-pendente {
        background: var(--warn-bg);
        color: var(--warn-text);
        border-color: var(--warn-border);
    }
    .tag-aprovado {
        background: var(--ok-bg);
        color: var(--ok-text);
        border-color: var(--ok-border);
    }
    @media (max-width: 820px) {
        .reserve-grid {
            grid-template-columns: 1fr;
        }
    }
    @media (max-width: 560px) {
        .form-row {
            grid-template-columns: 1fr;
        }
    }
</style>

<h1 class="page-title">Pedir Reserva</h1>
<p class="page-subtitle">Submeta um pedido de reserva de sala ou equipamento num horário livre.</p>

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

<div class="reserve-grid">
    <section class="panel" aria-label="Formulário de pedido de reserva">
        <div class="panel-head">
            <h2>Dados da reserva</h2>
        </div>
        <div class="panel-body">
            <?php if ($pdo instanceof PDO && empty($recursos)): ?>
                <p style="margin:0;color:var(--muted);">Não existem recursos ativos disponíveis para reserva neste momento.</p>
            <?php else: ?>
                <form method="post" action="reservar.php" novalidate>
                    <?= campoCsrf() ?>

                    <div class="form-group">
                        <label for="recurso_id">Sala ou equipamento</label>
                        <select
                            id="recurso_id"
                            name="recurso_id"
                            class="form-control"
                            required
                            <?= !($pdo instanceof PDO) ? 'disabled' : '' ?>
                        >
                            <?php foreach ($recursos as $rec): ?>
                                <option value="<?= (int) $rec['id'] ?>" <?= $recursoIdSelecionado === (int) $rec['id'] ? 'selected' : '' ?>>
                                    [<?= e($rec['tipo'] === 'sala' ? 'Sala' : 'Equipamento') ?>] <?= e((string) $rec['nome']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="inicio">Data e hora de início</label>
                            <input
                                type="datetime-local"
                                id="inicio"
                                name="inicio"
                                class="form-control"
                                required
                                value="<?= e($inicioInput) ?>"
                                <?= !($pdo instanceof PDO) ? 'disabled' : '' ?>
                            >
                        </div>

                        <div class="form-group">
                            <label for="fim">Data e hora de fim</label>
                            <input
                                type="datetime-local"
                                id="fim"
                                name="fim"
                                class="form-control"
                                required
                                value="<?= e($fimInput) ?>"
                                <?= !($pdo instanceof PDO) ? 'disabled' : '' ?>
                            >
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="motivo">Motivo / observações (opcional)</label>
                        <textarea
                            id="motivo"
                            name="motivo"
                            class="form-control"
                            rows="3"
                            maxlength="1000"
                            placeholder="Ex.: aula prática, apresentação de trabalho, reunião de projeto..."
                            <?= !($pdo instanceof PDO) ? 'disabled' : '' ?>
                        ><?= e($motivo) ?></textarea>
                        <span class="form-hint">Máximo de 1000 caracteres.</span>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary" <?= !($pdo instanceof PDO) ? 'disabled' : '' ?>>
                            Submeter Pedido
                        </button>
                        <a href="index.php" class="btn">Voltar aos Recursos</a>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </section>

    <section class="panel" aria-label="Próximos horários ocupados">
        <div class="panel-head">
            <h2>Próximos horários ocupados</h2>
            <span class="panel-count" id="ocupadosCount"><?= count($ocupadosAtuais) ?> registo(s)</span>
        </div>
        <div id="ocupadosContainer">
            <?php if (empty($ocupadosAtuais)): ?>
                <div style="padding:14px;color:var(--muted);font-size:0.9rem;">
                    Sem reservas pendentes ou aprovadas para este recurso.
                </div>
            <?php else: ?>
                <ul class="slot-list">
                    <?php foreach ($ocupadosAtuais as $slot): ?>
                        <li>
                            <span><?= e($slot['inicio']) ?> &ndash; <?= e($slot['fim']) ?></span>
                            <span class="tag <?= $slot['estado'] === 'aprovado' ? 'tag-aprovado' : 'tag-pendente' ?>">
                                <?= e($slot['estado'] === 'aprovado' ? 'Aprovado' : 'Pendente') ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </section>
</div>

<script>
(function () {
    const selectRecurso = document.getElementById('recurso_id');
    const container = document.getElementById('ocupadosContainer');
    const countEl = document.getElementById('ocupadosCount');
    if (!selectRecurso || !container || !countEl) {
        return;
    }

    const ocupadosPorRecurso = <?= json_encode($ocupadosPorRecurso, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

    selectRecurso.addEventListener('change', function () {
        const lista = ocupadosPorRecurso[this.value] || [];
        countEl.textContent = lista.length + ' registo(s)';
        container.textContent = '';

        if (lista.length === 0) {
            const vazio = document.createElement('div');
            vazio.style.padding = '14px';
            vazio.style.color = 'var(--muted)';
            vazio.style.fontSize = '0.9rem';
            vazio.textContent = 'Sem reservas pendentes ou aprovadas para este recurso.';
            container.appendChild(vazio);
            return;
        }

        const ul = document.createElement('ul');
        ul.className = 'slot-list';

        lista.forEach(function (item) {
            const li = document.createElement('li');
            const spanHorario = document.createElement('span');
            spanHorario.textContent = item.inicio + ' \u2013 ' + item.fim;

            const spanEstado = document.createElement('span');
            const aprovado = item.estado === 'aprovado';
            spanEstado.className = 'tag ' + (aprovado ? 'tag-aprovado' : 'tag-pendente');
            spanEstado.textContent = aprovado ? 'Aprovado' : 'Pendente';

            li.appendChild(spanHorario);
            li.appendChild(spanEstado);
            ul.appendChild(li);
        });

        container.appendChild(ul);
    });
})();
</script>
<?php
renderFooter();
