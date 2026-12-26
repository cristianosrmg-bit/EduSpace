<?php
declare(strict_types=1);

date_default_timezone_set('Europe/Lisbon');

require_once __DIR__ . '/config.php';

$pdo = null;
$dbErro = null;

try {
    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=utf8mb4',
        DB_HOST,
        DB_NAME
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
} catch (PDOException $e) {
    error_log('EduSpace DB Connection Error: ' . $e->getMessage());

    $codigoMysql = (int) ($e->errorInfo[1] ?? 0);
    if ($codigoMysql === 1045) {
        $dbErro = 'Não foi possível estabelecer ligação à base de dados: credenciais recusadas pelo servidor MySQL (verifique DB_USER e DB_PASS em config.php).';
    } elseif ($codigoMysql === 1049) {
        $dbErro = 'Não foi possível estabelecer ligação à base de dados: a base de dados definida em config.php não existe neste servidor.';
    } elseif ($codigoMysql === 2002 || $codigoMysql === 2006) {
        $dbErro = 'Não foi possível estabelecer ligação à base de dados: o serviço MySQL/MariaDB não está a responder em DB_HOST.';
    } else {
        $dbErro = 'Não foi possível estabelecer ligação à base de dados.';
    }
}
