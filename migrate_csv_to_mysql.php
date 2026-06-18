<?php

declare(strict_types=1);

require_once __DIR__ . '/functions/db.php';

$csvPath = __DIR__ . '/twilio_leads.csv';
$historyPath = __DIR__ . '/twilio_whatsapp_history.csv';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "Execute esta migração pelo terminal.\n";
    exit(1);
}

if (!zq_db_available()) {
    echo "Banco não configurado ou indisponível. Configure conf/database.php antes de migrar.\n";
    exit(1);
}

if (!file_exists($csvPath) || filesize($csvPath) === 0) {
    echo "CSV de leads vazio ou não encontrado.\n";
    exit(0);
}

$handle = fopen($csvPath, 'r');

if (!$handle) {
    echo "Não foi possível abrir twilio_leads.csv.\n";
    exit(1);
}

$header = fgetcsv($handle);

if (!is_array($header) || empty($header)) {
    fclose($handle);
    echo "CSV sem cabeçalho válido.\n";
    exit(1);
}

$baseColumns = ['timestamp', 'from', 'profile_name', 'wa_id', 'interest'];
$questions = [];

foreach ($header as $index => $column) {
    $column = trim((string)$column);

    if ($column === '' || in_array($column, $baseColumns, true)) {
        continue;
    }

    $questions[] = [
        'field_key' => $column,
        'label' => $column,
        'sort_order' => $index + 1,
    ];
}

$importedLeads = 0;
$skippedLeads = 0;

while (($data = fgetcsv($handle)) !== false) {
    $row = [];

    foreach ($header as $index => $key) {
        $row[(string)$key] = isset($data[$index]) ? (string)$data[$index] : '';
    }

    $row['timestamp'] = isset($row['timestamp']) ? (string)$row['timestamp'] : date('c');
    $createdAt = zq_normalize_db_datetime((string)$row['timestamp']);
    $rawPayload = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $from = isset($row['from']) ? (string)$row['from'] : '';
    $waId = isset($row['wa_id']) ? (string)$row['wa_id'] : '';
    $interest = isset($row['interest']) ? (string)$row['interest'] : '';

    if (zq_import_lead_exists($createdAt, $from, $waId, $interest, $rawPayload === false ? null : $rawPayload)) {
        $skippedLeads++;
        continue;
    }

    $leadId = zq_save_lead_to_db(
        $from,
        isset($row['profile_name']) ? (string)$row['profile_name'] : '',
        $waId,
        $interest,
        $row,
        $questions
    );

    if ($leadId !== null) {
        $importedLeads++;
    } else {
        $skippedLeads++;
    }
}

fclose($handle);

$importedHistory = 0;
$skippedHistory = 0;

if (file_exists($historyPath) && filesize($historyPath) > 0) {
    $historyHandle = fopen($historyPath, 'r');

    if ($historyHandle) {
        $historyHeader = fgetcsv($historyHandle);

        if (!is_array($historyHeader)) {
            $historyHeader = ['timestamp', 'template_key', 'template_sid', 'number', 'status', 'detail'];
            rewind($historyHandle);
        }

        while (($data = fgetcsv($historyHandle)) !== false) {
            $row = [];

            foreach ($historyHeader as $index => $key) {
                $row[(string)$key] = isset($data[$index]) ? (string)$data[$index] : '';
            }

            $createdAt = zq_normalize_db_datetime(isset($row['timestamp']) ? (string)$row['timestamp'] : date('c'));
            $templateKey = isset($row['template_key']) ? (string)$row['template_key'] : '';
            $templateSid = isset($row['template_sid']) ? (string)$row['template_sid'] : '';
            $recipient = isset($row['number']) ? (string)$row['number'] : '';
            $status = isset($row['status']) ? (string)$row['status'] : '';
            $detail = isset($row['detail']) ? (string)$row['detail'] : '';

            if (zq_import_history_exists($createdAt, $templateKey, $templateSid, $recipient, $status, $detail)) {
                $skippedHistory++;
                continue;
            }

            $historyId = zq_save_message_history_to_db([
                $createdAt,
                $templateKey,
                $templateSid,
                $recipient,
                $status,
                $detail,
            ]);

            if ($historyId !== null) {
                $importedHistory++;
            } else {
                $skippedHistory++;
            }
        }

        fclose($historyHandle);
    }
}

echo "Migração finalizada.\n";
echo "Leads importados: {$importedLeads}. Falhas em leads: {$skippedLeads}.\n";
echo "Históricos importados: {$importedHistory}. Falhas em históricos: {$skippedHistory}.\n";
