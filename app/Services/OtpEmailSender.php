<?php

declare(strict_types=1);

namespace App\Services;

use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;

class OtpEmailSender
{
    public function send(string $recipient, string $otp): void
    {
        if (!class_exists(PHPMailer::class)) {
            throw new MailDeliveryException(
                'PHPMailer is not installed. Run composer install --no-dev from the application root.'
            );
        }

        $configuration = config('app.mail', []);
        $host = trim((string) ($configuration['host'] ?? ''));
        $port = (int) ($configuration['port'] ?? 0);
        $username = trim((string) ($configuration['username'] ?? ''));
        $password = (string) ($configuration['password'] ?? '');
        $encryption = strtolower(trim((string) ($configuration['encryption'] ?? '')));
        $fromAddress = trim((string) ($configuration['from_address'] ?? ''));
        $fromName = trim((string) ($configuration['from_name'] ?? 'Jusbee'));

        if (
            $host === ''
            || $port < 1
            || $port > 65535
            || filter_var($fromAddress, FILTER_VALIDATE_EMAIL) === false
            || (($username === '') !== ($password === ''))
            || !in_array($encryption, ['tls', 'ssl'], true)
        ) {
            throw new MailDeliveryException('SMTP email settings are missing or invalid.');
        }

        $mailer = new PHPMailer(true);
        try {
            $mailer->isSMTP();
            $mailer->Host = $host;
            $mailer->Port = $port;
            $mailer->SMTPAuth = $username !== '';
            $mailer->Username = $username;
            $mailer->Password = $password;
            $mailer->SMTPSecure = $encryption === 'ssl'
                ? PHPMailer::ENCRYPTION_SMTPS
                : PHPMailer::ENCRYPTION_STARTTLS;
            $mailer->Timeout = 10;
            $mailer->CharSet = PHPMailer::CHARSET_UTF8;
            $mailer->setFrom($fromAddress, $fromName);
            $mailer->addAddress($recipient);
            $mailer->Subject = 'Your Jusbee verification code';
            $mailer->Body = "Your Jusbee verification code is {$otp}.\n\n"
                . 'It expires in ' . \App\Models\AppUserOtp::TTL_MINUTES . " minutes. "
                . 'If you did not request this code, you can ignore this email.';
            $mailer->send();
        } catch (PHPMailerException $exception) {
            throw new MailDeliveryException('Unable to deliver the OTP email.', 0, $exception);
        }
    }
}
