<?php
/*
Arquivo: check_new_leads.php
Função: Retorna resumo dos leads para alerta no navegador.
*/

ini_set('display_errors', 0);
error_reporting(E_ALL);

date_default_timezone_set('America/Sao_Paulo');

require_once __DIR__ . '/functions/twilio_sender_functions.php';
require_once __DIR__ . '/functions/twilio_auth_functions.php';
require_once __DIR__ . '/functions/db.php';

twilioAuthRequireLogin('index.php');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$leadsCsvPath = __DIR__ . '/twilio_leads.csv';

function leadAlertJsonResponse($payload)
{
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function leadAlertPickFirstValue($row, $keys)
{
    foreach ($keys as $key) {
        if (isset($row[$key]) && trim((string)$row[$key]) !== '') {
            return trim((string)$row[$key]);
        }
    }

    return '';
}

function leadAlertPickByPartialKey($row, $needles)
{
    foreach ($row as $key => $value) {
        $normalizedKey = strtolower((string)$key);
        foreach ($needles as $needle) {
            if (strpos($normalizedKey, strtolower($needle)) !== false && trim((string)$value) !== '') {
                return trim((string)$value);
            }
        }
    }

    return '';
}

if (zq_db_available()) {
    $latestRow = zq_latest_lead_from_db();

    if ($latestRow === null) {
        leadAlertJsonResponse(array(
            'ok' => true,
            'total' => 0,
            'latest_lead' => null
        ));
    }

    $name = leadAlertPickFirstValue($latestRow, array(
        'full_name',
        'nome_completo',
        'nome',
        'name'
    ));

    if ($name === '') {
        $name = leadAlertPickByPartialKey($latestRow, array('nome', 'name'));
    }

    leadAlertJsonResponse(array(
        'ok' => true,
        'total' => zq_count_leads_from_db(),
        'latest_lead' => array(
            'name' => $name,
            'email' => leadAlertPickFirstValue($latestRow, array('email', 'e-mail')),
            'timestamp' => leadAlertPickFirstValue($latestRow, array('timestamp', 'data', 'created_at')),
            'phone' => leadAlertPickFirstValue($latestRow, array('from', 'whatsapp', 'telefone', 'phone'))
        )
    ));
}

if (!file_exists($leadsCsvPath) || filesize($leadsCsvPath) === 0) {
    leadAlertJsonResponse(array(
        'ok' => true,
        'total' => 0,
        'latest_lead' => null
    ));
}

$handle = fopen($leadsCsvPath, 'r');

if (!$handle) {
    leadAlertJsonResponse(array(
        'ok' => false,
        'message' => 'Não foi possível ler o arquivo de leads.'
    ));
}

$header = fgetcsv($handle);

if (!is_array($header)) {
    fclose($handle);
    leadAlertJsonResponse(array(
        'ok' => true,
        'total' => 0,
        'latest_lead' => null
    ));
}

$total = 0;
$latestRow = null;

while (($data = fgetcsv($handle)) !== false) {
    $row = array();

    foreach ($header as $index => $key) {
        $row[$key] = isset($data[$index]) ? $data[$index] : '';
    }

    $total++;
    $latestRow = $row;
}

fclose($handle);

if ($latestRow === null) {
    leadAlertJsonResponse(array(
        'ok' => true,
        'total' => 0,
        'latest_lead' => null
    ));
}

$name = leadAlertPickFirstValue($latestRow, array(
    'full_name',
    'nome_completo',
    'nome',
    'name'
));

if ($name === '') {
    $name = leadAlertPickByPartialKey($latestRow, array('nome', 'name'));
}

$email = leadAlertPickFirstValue($latestRow, array('email', 'e-mail'));
$timestamp = leadAlertPickFirstValue($latestRow, array('timestamp', 'data', 'created_at'));
$phone = leadAlertPickFirstValue($latestRow, array('from', 'whatsapp', 'telefone', 'phone'));

leadAlertJsonResponse(array(
    'ok' => true,
    'total' => $total,
    'latest_lead' => array(
        'name' => $name,
        'email' => $email,
        'timestamp' => $timestamp,
        'phone' => $phone
    )
));
