<?php

require_once __DIR__ . '/../config.php';

/**
 * Envia um email por PHPMailer (SMTP) ou utiliza fallbacks seguros.
 */
function enviarMail(string $para, string $assunto, string $corpoHtml, string $corpoTexto = ''): bool
{
    $smtpHost = defined('SMTP_HOST') ? trim((string) SMTP_HOST) : '';
    $smtpPort = defined('SMTP_PORT') ? (int) SMTP_PORT : 0;
    $smtpUser = defined('SMTP_USER') ? trim((string) SMTP_USER) : '';
    $smtpPass = defined('SMTP_PASS') ? (string) SMTP_PASS : '';

    $smtpConfigurado = $smtpHost !== '' &&
        $smtpPort > 0 &&
        $smtpUser !== '' &&
        $smtpPass !== '';

    try {
        $autoload = dirname(__DIR__) . '/vendor/autoload.php';
        $phpMailerClass = dirname(__DIR__) . '/vendor/phpmailer/phpmailer/src/PHPMailer.php';

        if (is_file($autoload)) {
            require_once $autoload;
        } elseif (is_file($phpMailerClass)) {
            require_once dirname(__DIR__) . '/vendor/phpmailer/phpmailer/src/Exception.php';
            require_once dirname(__DIR__) . '/vendor/phpmailer/phpmailer/src/SMTP.php';
            require_once $phpMailerClass;
        }

        if (class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
            if (!$smtpConfigurado) {
                throw new RuntimeException('Configuracao SMTP incompleta');
            }

            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = $smtpHost;
            $mail->Port = $smtpPort;
            $mail->SMTPAuth = true;
            $mail->Username = $smtpUser;
            $mail->Password = $smtpPass;
            $mail->CharSet = 'UTF-8';

            $mail->SMTPSecure = $smtpPort === 465
                ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
                : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;

            $mail->setFrom($smtpUser, 'EduSpace');
            $mail->addAddress($para);
            $mail->Subject = $assunto;
            $mail->isHTML(true);
            $mail->Body = $corpoHtml;
            $mail->AltBody = $corpoTexto !== ''
                ? $corpoTexto
                : strip_tags($corpoHtml);

            return $mail->send();
        }
    } catch (Throwable $erro) {
        error_log('EduSpace: falha ao preparar ou enviar email por PHPMailer.');
    }

    if ($smtpConfigurado) {
        $textoPlano = $corpoTexto !== '' ? $corpoTexto : strip_tags($corpoHtml);
        $cabecalhos = [
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'From: EduSpace <' . $smtpUser . '>',
            'Content-Transfer-Encoding: 8bit',
        ];

        try {
            $enviado = mail(
                $para,
                $assunto,
                $corpoHtml . "\n\n--\nTexto alternativo:\n" . $textoPlano,
                implode("\r\n", $cabecalhos)
            );
            if (!$enviado) {
                error_log('EduSpace: a funcao nativa mail() nao conseguiu enviar o email.');
            }
            return $enviado;
        } catch (Throwable $erro) {
            error_log('EduSpace: excecao ao enviar email com a funcao nativa mail().');
        }
    }

    $diretorioLogs = dirname(__DIR__) . '/logs';
    $ficheiroLog = $diretorioLogs . '/emails.log';

    try {
        if (!is_dir($diretorioLogs) && !mkdir($diretorioLogs, 0755, true) && !is_dir($diretorioLogs)) {
            throw new RuntimeException('Nao foi possivel criar o diretorio de logs');
        }

        $entrada = sprintf(
            "[%s]\nPara: %s\nAssunto: %s\nTexto:\n%s\nHTML:\n%s\n%s\n",
            date('Y-m-d H:i:s'),
            $para,
            $assunto,
            $corpoTexto !== '' ? $corpoTexto : strip_tags($corpoHtml),
            $corpoHtml,
            str_repeat('-', 72)
        );

        return file_put_contents($ficheiroLog, $entrada, FILE_APPEND | LOCK_EX) !== false;
    } catch (Throwable $erro) {
        error_log('EduSpace: nao foi possivel escrever o email no log local.');
        return false;
    }
}
