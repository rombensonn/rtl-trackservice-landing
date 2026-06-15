<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

$allowedServices = [
    'Полное сервисное обслуживание',
    'Базовое сервисное обслуживание',
    'Грузовой сервис',
    'Выездной сервис',
    'Выездная диагностика автомобиля',
    'Ремонт двигателя',
    'Сварочные работы',
    'Ремонт прицепов',
];

function jsonResponse(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function field(string $name): string
{
    return trim((string)($_POST[$name] ?? ''));
}

function textLength(string $value): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($value, 'UTF-8');
    }

    return strlen($value);
}

function cleanHeaderValue(string $value): string
{
    return trim(str_replace(["\r", "\n"], '', $value));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(405, [
        'success' => false,
        'message' => 'Метод запроса не поддерживается.',
    ]);
}

$name = field('name');
$phone = field('phone');
$service = field('service');
$phoneDigits = preg_replace('/\D+/', '', $phone) ?? '';
$errors = [];

if (textLength($name) < 2 || textLength($name) > 80) {
    $errors['name'] = 'Укажите имя от 2 до 80 символов.';
}

if ($phoneDigits === '' || strlen($phoneDigits) < 10 || strlen($phoneDigits) > 15) {
    $errors['phone'] = 'Укажите телефон в формате от 10 до 15 цифр.';
}

if (!in_array($service, $allowedServices, true)) {
    $errors['service'] = 'Выберите услугу из списка.';
}

if ($errors !== []) {
    jsonResponse(422, [
        'success' => false,
        'message' => 'Проверьте поля формы.',
        'errors' => $errors,
    ]);
}

$recipientEmail = getenv('RTL_LEAD_EMAIL') ?: '';

if (!filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
    jsonResponse(500, [
        'success' => false,
        'message' => 'Email для заявок не настроен на сервере.',
    ]);
}

$safeName = cleanHeaderValue($name);
$safeService = cleanHeaderValue($service);
$safePhone = cleanHeaderValue($phone);
$submittedAt = date('d.m.Y H:i:s');
$subject = 'Новая заявка с сайта РТЛ ТракСервис';
$message = implode("\n", [
    'Новая заявка с лендинга РТЛ ТракСервис',
    '',
    'Имя: ' . $safeName,
    'Телефон: ' . $safePhone,
    'Услуга: ' . $safeService,
    'Дата отправки: ' . $submittedAt,
]);

$autoload = __DIR__ . '/vendor/autoload.php';
if (is_file($autoload)) {
    require_once $autoload;
}

$sent = false;
$smtpHost = getenv('SMTP_HOST') ?: '';

if ($smtpHost !== '' && class_exists('\PHPMailer\PHPMailer\PHPMailer')) {
    try {
        $mailer = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mailer->CharSet = 'UTF-8';
        $mailer->isSMTP();
        $mailer->Host = $smtpHost;
        $mailer->Port = (int)(getenv('SMTP_PORT') ?: 587);
        $mailer->SMTPAuth = (getenv('SMTP_USERNAME') ?: '') !== '';
        $mailer->Username = getenv('SMTP_USERNAME') ?: '';
        $mailer->Password = getenv('SMTP_PASSWORD') ?: '';

        $smtpSecure = getenv('SMTP_SECURE') ?: 'tls';
        if ($smtpSecure !== '') {
            $mailer->SMTPSecure = $smtpSecure;
        }

        $fromEmail = getenv('SMTP_FROM') ?: $recipientEmail;
        $fromName = getenv('SMTP_FROM_NAME') ?: 'РТЛ ТракСервис';
        $mailer->setFrom($fromEmail, $fromName);
        $mailer->addAddress($recipientEmail);
        $mailer->Subject = $subject;
        $mailer->Body = $message;
        $sent = $mailer->send();
    } catch (\Throwable $exception) {
        $sent = false;
    }
} else {
    $host = preg_replace('/[^a-zA-Z0-9.-]/', '', (string)($_SERVER['HTTP_HOST'] ?? ''));
    $fromEmail = $host !== '' && strpos($host, '.') !== false ? 'no-reply@' . $host : $recipientEmail;
    $fromName = function_exists('mb_encode_mimeheader')
        ? mb_encode_mimeheader('РТЛ ТракСервис', 'UTF-8')
        : 'RTL TrakServis';
    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'From: ' . $fromName . ' <' . $fromEmail . '>',
        'Reply-To: ' . $recipientEmail,
    ];

    if (function_exists('mb_encode_mimeheader')) {
        $subject = mb_encode_mimeheader($subject, 'UTF-8');
    }

    $sent = mail($recipientEmail, $subject, $message, implode("\r\n", $headers));
}

if (!$sent) {
    jsonResponse(500, [
        'success' => false,
        'message' => 'Не удалось отправить заявку. Позвоните по телефону из шапки.',
    ]);
}

jsonResponse(200, [
    'success' => true,
    'message' => 'Заявка отправлена.',
]);
