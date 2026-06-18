<?php
/*
Arquivo: lead_redirect.php
Função: redirecionar links curtos de leads para o WhatsApp oficial da Macari Travel com mensagem preenchida.
*/

declare(strict_types=1);

const LEAD_LINKS_DIR = __DIR__ . '/lead_links';
const DEFAULT_WHATSAPP_NUMBER = '5548992254870';

function safe_redirect(string $url): void
{
    header('Location: ' . $url, true, 302);
    exit;
}

function error_page(string $message, int $statusCode = 404): void
{
    http_response_code($statusCode);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><title>Link indisponível</title>';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1"></head><body style="font-family:Arial,sans-serif;padding:32px;line-height:1.5">';
    echo '<h1>Link indisponível</h1>';
    echo '<p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>';
    echo '<p><a href="https://wa.me/' . DEFAULT_WHATSAPP_NUMBER . '">Falar com a Macari Travel</a></p>';
    echo '</body></html>';
    exit;
}

$token = isset($_GET['t']) ? trim((string)$_GET['t']) : '';

if ($token === '' || !preg_match('/^[a-f0-9]{32}$/', $token)) {
    error_page('O link informado é inválido.', 400);
}

$filePath = rtrim(LEAD_LINKS_DIR, '/\\') . DIRECTORY_SEPARATOR . $token . '.json';
$realDir = realpath(LEAD_LINKS_DIR);
$realFile = realpath($filePath);

if ($realDir === false || $realFile === false || strpos($realFile, $realDir) !== 0 || !is_file($realFile)) {
    error_page('Este link expirou ou não foi encontrado.', 404);
}

$content = file_get_contents($realFile);
$data = $content !== false ? json_decode($content, true) : null;

if (!is_array($data)) {
    error_page('Não foi possível carregar os dados deste link.', 500);
}

$expiresAt = isset($data['expires_at']) ? strtotime((string)$data['expires_at']) : false;

if ($expiresAt !== false && $expiresAt < time()) {
    error_page('Este link expirou.', 410);
}

$number = preg_replace('/[^0-9]/', '', (string)($data['whatsapp_number'] ?? DEFAULT_WHATSAPP_NUMBER));
$message = (string)($data['message'] ?? 'Olá! Vim pelo atendimento automático da Macari Travel.');

if ($number === '') {
    $number = DEFAULT_WHATSAPP_NUMBER;
}

safe_redirect('https://wa.me/' . $number . '?text=' . rawurlencode($message));
