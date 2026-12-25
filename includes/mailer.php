<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';
require_once __DIR__ . '/PHPMailer/Exception.php';
require_once __DIR__ . '/PHPMailer/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/SMTP.php';

use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Só considera o SMTP configurado quando SMTP_HOST, SMTP_USER e SMTP_PASS
 * estão todos definidos e não vazios.
 */
function smtpConfigurado(): bool
{
    return defined('SMTP_HOST') && trim((string) SMTP_HOST) !== ''
        && defined('SMTP_USER') && trim((string) SMTP_USER) !== ''
        && defined('SMTP_PASS') && trim((string) SMTP_PASS) !== '';
}

/**
 * Grava o email localmente em logs/emails.log na raiz do projeto.
 */
function registarEmailLocal(string $destinatario, string $assunto, string $corpoHtml, string $corpoTexto): bool
{
    $diretorioLogs = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'logs';
    $ficheiroLog = $diretorioLogs . DIRECTORY_SEPARATOR . 'emails.log';

    try {
        if (!is_dir($diretorioLogs) && !mkdir($diretorioLogs, 0755, true) && !is_dir($diretorioLogs)) {
            throw new RuntimeException('Nao foi possivel criar o diretorio logs/');
        }

        $entrada = sprintf(
            "[%s]\nPara: %s\nAssunto: %s\nTexto:\n%s\nHTML:\n%s\n%s\n",
            date('Y-m-d H:i:s'),
            $destinatario,
            $assunto,
            $corpoTexto,
            $corpoHtml,
            str_repeat('-', 72)
        );

        return file_put_contents($ficheiroLog, $entrada, FILE_APPEND | LOCK_EX) !== false;
    } catch (Throwable $erro) {
        error_log('EduSpace Mailer Log Error: nao foi possivel gravar em logs/emails.log.');
        return false;
    }
}

/**
 * Envia um email HTML (com alternativa em texto) via PHPMailer SMTP,
 * ou grava em logs/emails.log quando o ambiente local não tem SMTP configurado.
 */
function enviarMail(string $destinatario, string $assunto, string $corpoHtml, string $corpoTexto = ''): bool
{
    $textoAlternativo = trim($corpoTexto) !== ''
        ? $corpoTexto
        : trim(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</div>'], "\n", $corpoHtml)));

    if (!smtpConfigurado()) {
        return registarEmailLocal($destinatario, $assunto, $corpoHtml, $textoAlternativo);
    }

    $mail = new PHPMailer(true);

    try {
        $porta = defined('SMTP_PORT') && (int) SMTP_PORT > 0 ? (int) SMTP_PORT : 465;
        $smtpUser = trim((string) SMTP_USER);

        $mail->CharSet = 'UTF-8';
        $mail->Encoding = 'base64';
        $mail->isSMTP();
        $mail->Host = trim((string) SMTP_HOST);
        $mail->Port = $porta;
        $mail->SMTPAuth = true;
        $mail->Username = $smtpUser;
        $mail->Password = (string) SMTP_PASS;
        $mail->Timeout = 15;
        $mail->SMTPSecure = ($porta === 587)
            ? PHPMailer::ENCRYPTION_STARTTLS
            : PHPMailer::ENCRYPTION_SMTPS;

        $mail->setFrom($smtpUser, 'EduSpace');
        $mail->addAddress($destinatario);
        $mail->isHTML(true);
        $mail->Subject = $assunto;
        $mail->Body = $corpoHtml;
        $mail->AltBody = $textoAlternativo;

        return $mail->send();
    } catch (MailException $erro) {
        error_log('EduSpace Mailer SMTP Error: ' . ($mail->ErrorInfo !== '' ? $mail->ErrorInfo : $erro->getMessage()));
        return false;
    } catch (Throwable $erro) {
        error_log('EduSpace Mailer Error: falha inesperada ao enviar email.');
        return false;
    }
}
