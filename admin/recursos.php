<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/seguranca.php';
require_once dirname(__DIR__) . '/includes/layout.php';

if (!estaAutenticado()) {
    header('Location: ../login.php');
    exit;
}

exigirPerfil(['administrador']);

$erros = [];
$sucesso = '';
$recursos = [];
$responsaveis = [];
$recursoEdicao = null;

$nomeForm = '';
$tipoForm = 'sala';
$descricaoForm = '';
$responsavelIdForm = 0;
$ativoForm = 1;
$editarId = filter_input(INPUT_GET, 'editar', FILTER_VALIDATE_INT);
$editarId = ($editarId !== false && $editarId !== null && $editarId > 0) ? (int) $editarId : 0;

if (!($pdo instanceof PDO)) {
    $erros[] = $dbErro ?? 'Não foi possível estabelecer ligação à base de dados.';
} else {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $tokenCsrf = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : null;
        $acao = trim((string) ($_POST['acao'] ?? ''));

        if (!validarCsrf($tokenCsrf)) {
            $erros[] = 'Pedido inválido (falha na validação de segurança CSRF). Atualize a página e tente novamente.';
        } elseif ($acao === 'alternar_ativo') {
            $recursoId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            if ($recursoId === false || $recursoId === null || $recursoId <= 0) {
                $erros[] = 'Identificador de recurso inválido.';
            } else {
                try {
                    $stmtToggle = $pdo->prepare(
                        'UPDATE recursos
                         SET ativo = IF(ativo = 1, 0, 1)
                         WHERE id = :id'
                    );
                    $stmtToggle->execute([':id' => (int) $recursoId]);
                    if ($stmtToggle->rowCount() === 1) {
                        $sucesso = 'Estado de disponibilidade do recurso atualizado.';
                    } else {
                        $erros[] = 'Recurso não encontrado.';
                    }
                } catch (PDOException $ex) {
                    error_log('EduSpace Admin Recursos Toggle Error: ' . $ex->getMessage());
                    $erros[] = 'Erro ao atualizar o estado do recurso.';
                }
            }
        } elseif ($acao === 'guardar') {
            $idPost = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            $idRecurso = ($idPost !== false && $idPost !== null && $idPost > 0) ? (int) $idPost : 0;

            $nomeForm = trim((string) ($_POST['nome'] ?? ''));
            $tipoForm = trim((string) ($_POST['tipo'] ?? ''));
            $descricaoForm = trim((string) ($_POST['descricao'] ?? ''));
            $respRaw = filter_input(INPUT_POST, 'responsavel_id', FILTER_VALIDATE_INT);
            $responsavelIdForm = ($respRaw !== false && $respRaw !== null && $respRaw > 0) ? (int) $respRaw : 0;
            $ativoForm = isset($_POST['ativo']) ? 1 : 0;

            if ($nomeForm === '' || mb_strlen($nomeForm) < 2 || mb_strlen($nomeForm) > 150) {
                $erros[] = 'O nome do recurso deve ter entre 2 e 150 caracteres.';
            }
            if (!in_array($tipoForm, ['sala', 'equipamento'], true)) {
                $erros[] = 'Selecione um tipo de recurso válido (sala ou equipamento).';
            }

            if (empty($erros) && $responsavelIdForm > 0) {
                try {
                    $stmtValResp = $pdo->prepare(
                        "SELECT id
                         FROM utilizadores
                         WHERE id = :id
                           AND perfil IN ('responsavel', 'administrador')
                         LIMIT 1"
                    );
                    $stmtValResp->execute([':id' => $responsavelIdForm]);
                    if (!$stmtValResp->fetch()) {
                        $erros[] = 'O responsável selecionado não possui perfil válido (responsavel ou administrador).';
                    }
                } catch (PDOException $ex) {
                    error_log('EduSpace Admin Validar Responsavel Error: ' . $ex->getMessage());
                    $erros[] = 'Não foi possível validar o responsável selecionado.';
                }
            }

            if (empty($erros)) {
                $respParam = $responsavelIdForm > 0 ? $responsavelIdForm : null;
                $descParam = $descricaoForm !== '' ? $descricaoForm : null;

                try {
                    if ($idRecurso > 0) {
                        $stmtUpd = $pdo->prepare(
                            'UPDATE recursos
                             SET nome = :nome,
                                 tipo = :tipo,
                                 descricao = :descricao,
                                 responsavel_id = :responsavel_id,
                                 ativo = :ativo
                             WHERE id = :id'
                        );
                        $stmtUpd->execute([
                            ':nome'           => $nomeForm,
                            ':tipo'           => $tipoForm,
                            ':descricao'      => $descParam,
                            ':responsavel_id' => $respParam,
                            ':ativo'          => $ativoForm,
                            ':id'             => $idRecurso,
                        ]);
                        $sucesso = 'Recurso atualizado com sucesso.';
                        $editarId = 0;
                    } else {
                        $stmtIns = $pdo->prepare(
                            'INSERT INTO recursos (nome, tipo, descricao, responsavel_id, ativo)
                             VALUES (:nome, :tipo, :descricao, :responsavel_id, :ativo)'
                        );
                        $stmtIns->execute([
                            ':nome'           => $nomeForm,
                            ':tipo'           => $tipoForm,
                            ':descricao'      => $descParam,
                            ':responsavel_id' => $respParam,
                            ':ativo'          => $ativoForm,
                        ]);
                        $sucesso = 'Novo recurso criado com sucesso.';
                    }

                    $nomeForm = '';
                    $tipoForm = 'sala';
                    $descricaoForm = '';
                    $responsavelIdForm = 0;
                    $ativoForm = 1;
                } catch (PDOException $ex) {
                    error_log('EduSpace Admin Guardar Recurso Error: ' . $ex->getMessage());
                    $erros[] = 'Ocorreu um erro ao guardar o recurso.';
                    $editarId = $idRecurso;
                }
            } else {
                $editarId = $idRecurso;
            }
        } else {
            $erros[] = 'Ação inválida.';
        }
    }

    try {
        $responsaveis = $pdo->query(
            "SELECT id, nome, email, perfil
             FROM utilizadores
             WHERE perfil IN ('responsavel', 'administrador')
             ORDER BY perfil DESC, nome ASC"
        )->fetchAll();

        if ($editarId > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
            $stmtEdit = $pdo->prepare(
                'SELECT id, nome, tipo, descricao, responsavel_id, ativo
                 FROM recursos
                 WHERE id = :id
                 LIMIT 1'
            );
            $stmtEdit->execute([':id' => $editarId]);
            $recursoEdicao = $stmtEdit->fetch() ?: null;

            if ($recursoEdicao) {
                $nomeForm = (string) $recursoEdicao['nome'];
                $tipoForm = (string) $recursoEdicao['tipo'];
                $descricaoForm = (string) ($recursoEdicao['descricao'] ?? '');
                $responsavelIdForm = (int) ($recursoEdicao['responsavel_id'] ?? 0);
                $ativoForm = (int) $recursoEdicao['ativo'];
            } else {
                $editarId = 0;
                $erros[] = 'O recurso pedido para edição não foi encontrado.';
            }
        }

        $recursos = $pdo->query(
            'SELECT r.id, r.nome, r.tipo, r.descricao, r.responsavel_id, r.ativo,
                    u.nome AS responsavel_nome
             FROM recursos r
             LEFT JOIN utilizadores u ON u.id = r.responsavel_id
             ORDER BY r.ativo DESC, r.tipo ASC, r.nome ASC'
        )->fetchAll();
    } catch (PDOException $ex) {
        error_log('EduSpace Admin Recursos Lista Error: ' . $ex->getMessage());
        $erros[] = 'Não foi possível carregar os recursos e responsáveis.';
    }
}

renderHeader('Gerir Recursos - EduSpace');
?>
<style>
    .panel-body {
        padding: 18px 16px;
    }
    .form-grid-3 {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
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
    .tag-ativo {
        background: var(--ok-bg);
        color: var(--ok-text);
        border-color: var(--ok-border);
    }
    .tag-inativo {
        background: #eef1f3;
        color: #55606b;
        border-color: #d8dce0;
    }
    .actions-row {
        display: flex;
        gap: 6px;
        flex-wrap: wrap;
    }
    @media (max-width: 780px) {
        .form-grid-3 {
            grid-template-columns: 1fr;
        }
    }
</style>

<h1 class="page-title">Gestão de Recursos</h1>
<p class="page-subtitle">Administração de salas, equipamentos, estado de ativação e responsáveis atribuídos.</p>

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

<section class="panel" aria-label="Formulário de recurso" style="margin-bottom:18px;">
    <div class="panel-head">
        <h2><?= $editarId > 0 ? 'Editar recurso #' . $editarId : 'Criar novo recurso' ?></h2>
        <?php if ($editarId > 0): ?>
            <a href="recursos.php" class="btn">Cancelar edição</a>
        <?php endif; ?>
    </div>
    <div class="panel-body">
        <form method="post" action="recursos.php<?= $editarId > 0 ? '?editar=' . $editarId : '' ?>" novalidate>
            <?= campoCsrf() ?>
            <input type="hidden" name="acao" value="guardar">
            <input type="hidden" name="id" value="<?= (int) $editarId ?>">

            <div class="form-grid-3">
                <div class="form-group">
                    <label for="nome">Nome do recurso</label>
                    <input
                        type="text"
                        id="nome"
                        name="nome"
                        class="form-control"
                        required
                        minlength="2"
                        maxlength="150"
                        value="<?= e($nomeForm) ?>"
                        <?= !($pdo instanceof PDO) ? 'disabled' : '' ?>
                    >
                </div>

                <div class="form-group">
                    <label for="tipo">Tipo</label>
                    <select id="tipo" name="tipo" class="form-control" required <?= !($pdo instanceof PDO) ? 'disabled' : '' ?>>
                        <option value="sala" <?= $tipoForm === 'sala' ? 'selected' : '' ?>>Sala</option>
                        <option value="equipamento" <?= $tipoForm === 'equipamento' ? 'selected' : '' ?>>Equipamento</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="responsavel_id">Responsável</label>
                    <select id="responsavel_id" name="responsavel_id" class="form-control" <?= !($pdo instanceof PDO) ? 'disabled' : '' ?>>
                        <option value="0">-- Sem responsável atribuído --</option>
                        <?php foreach ($responsaveis as $resp): ?>
                            <option value="<?= (int) $resp['id'] ?>" <?= $responsavelIdForm === (int) $resp['id'] ? 'selected' : '' ?>>
                                <?= e((string) $resp['nome']) ?> (<?= e((string) $resp['perfil']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="descricao">Descrição</label>
                <textarea
                    id="descricao"
                    name="descricao"
                    class="form-control"
                    rows="2"
                    <?= !($pdo instanceof PDO) ? 'disabled' : '' ?>
                ><?= e($descricaoForm) ?></textarea>
            </div>

            <div class="form-group">
                <label style="display:inline-flex;align-items:center;gap:8px;font-weight:500;">
                    <input type="checkbox" name="ativo" value="1" <?= $ativoForm === 1 ? 'checked' : '' ?> <?= !($pdo instanceof PDO) ? 'disabled' : '' ?>>
                    Recurso ativo (disponível para pedidos de reserva)
                </label>
            </div>

            <button type="submit" class="btn btn-primary" <?= !($pdo instanceof PDO) ? 'disabled' : '' ?>>
                <?= $editarId > 0 ? 'Guardar Alterações' : 'Criar Recurso' ?>
            </button>
        </form>
    </div>
</section>

<section class="panel" aria-label="Listagem de recursos">
    <div class="panel-head">
        <h2>Todos os recursos</h2>
        <span class="panel-count"><?= count($recursos) ?> registo(s)</span>
    </div>

    <?php if (!($pdo instanceof PDO)): ?>
        <div style="padding:14px;color:var(--muted);">Base de dados indisponível.</div>
    <?php elseif (empty($recursos)): ?>
        <div style="padding:14px;color:var(--muted);">Não existem recursos registados.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Recurso</th>
                        <th>Tipo</th>
                        <th>Responsável</th>
                        <th>Estado</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recursos as $rec): ?>
                        <tr>
                            <td>
                                <a href="../recurso.php?id=<?= (int) $rec['id'] ?>">
                                    <strong><?= e((string) $rec['nome']) ?></strong>
                                </a>
                                <?php if (!empty($rec['descricao'])): ?>
                                    <div style="color:var(--muted);font-size:0.85rem;margin-top:2px;">
                                        <?= e((string) $rec['descricao']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="tag <?= (string) $rec['tipo'] === 'sala' ? 'tag-sala' : 'tag-equipamento' ?>">
                                    <?= e((string) $rec['tipo'] === 'sala' ? 'Sala' : 'Equipamento') ?>
                                </span>
                            </td>
                            <td><?= e((string) ($rec['responsavel_nome'] ?? 'Por atribuir')) ?></td>
                            <td>
                                <span class="tag <?= (int) $rec['ativo'] === 1 ? 'tag-ativo' : 'tag-inativo' ?>">
                                    <?= (int) $rec['ativo'] === 1 ? 'Ativo' : 'Inativo' ?>
                                </span>
                            </td>
                            <td>
                                <div class="actions-row">
                                    <a href="recursos.php?editar=<?= (int) $rec['id'] ?>" class="btn">Editar</a>
                                    <form method="post" action="recursos.php" style="margin:0;">
                                        <?= campoCsrf() ?>
                                        <input type="hidden" name="acao" value="alternar_ativo">
                                        <input type="hidden" name="id" value="<?= (int) $rec['id'] ?>">
                                        <button type="submit" class="btn">
                                            <?= (int) $rec['ativo'] === 1 ? 'Desativar' : 'Ativar' ?>
                                        </button>
                                    </form>
                                </div>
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
