<?php
declare(strict_types=1);

function send_otp_email(string $email, string $name, string $code): bool {
    $autoload = BASE_PATH . '/vendor/autoload.php';
    if (!is_file($autoload)) {
        error_log('PHPMailer is missing. Run: composer install');
        return false;
    }
    require_once $autoload;

    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = env_value('SMTP_HOST', 'smtp.gmail.com');
        $mail->SMTPAuth = true;
        $mail->Username = trim(env_value('SMTP_USER'));
        $mail->Password = preg_replace('/\s+/', '', env_value('SMTP_PASS'));
        $secure = strtolower(env_value('SMTP_SECURE', 'ssl'));
        $mail->SMTPSecure = $secure === 'tls'
            ? PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS
            : PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port = (int)env_value('SMTP_PORT', '465');

        $from = env_value('MAIL_FROM', 'Hangout Hub <' . env_value('SMTP_USER') . '>');
        if (preg_match('/^(.*?)<(.+)>$/', $from, $matches)) {
            $mail->setFrom(trim($matches[2]), trim($matches[1]));
        } else {
            $mail->setFrom(env_value('SMTP_USER'), 'Hangout Hub');
        }

        $mail->addAddress($email, $name);
        $mail->isHTML(true);
        $mail->Subject = 'Your Hangout Hub verification code';
        $mail->Body = '<div style="font-family:Arial,sans-serif;max-width:520px;margin:auto;padding:24px">'
            . '<h2>Welcome to Hangout Hub</h2><p>Your verification code is:</p>'
            . '<div style="font-size:32px;font-weight:bold;letter-spacing:8px;padding:16px;background:#f2f4f7;text-align:center">'
            . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '</div>'
            . '<p>This code expires in 10 minutes. If you did not create an account, ignore this email.</p></div>';
        $mail->AltBody = "Your Hangout Hub verification code is $code. It expires in 10 minutes.";
        $mail->send();
        return true;
    } catch (Throwable $e) {
        error_log('OTP email error: ' . $mail->ErrorInfo . ' | ' . $e->getMessage());
        return false;
    }
}
