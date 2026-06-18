<?php

declare(strict_types=1);

function zq_db_config(): array
{
    $config = [];
    $localConfigPath = __DIR__ . '/../conf/database.php';

    if (file_exists($localConfigPath)) {
        $loaded = require $localConfigPath;
        if (is_array($loaded)) {
            $config = $loaded;
        }
    }

    return array_merge([
        'host' => getenv('ZQ_DB_HOST') ?: '',
        'port' => getenv('ZQ_DB_PORT') ?: '3306',
        'database' => getenv('ZQ_DB_DATABASE') ?: '',
        'username' => getenv('ZQ_DB_USERNAME') ?: '',
        'password' => getenv('ZQ_DB_PASSWORD') ?: '',
        'charset' => getenv('ZQ_DB_CHARSET') ?: 'utf8mb4',
        'enabled' => getenv('ZQ_DB_ENABLED') ?: '1',
    ], $config);
}

function zq_db_is_configured(): bool
{
    $config = zq_db_config();

    return !in_array(strtolower((string)$config['enabled']), ['0', 'false', 'no', 'off'], true)
        && trim((string)$config['host']) !== ''
        && trim((string)$config['database']) !== ''
        && trim((string)$config['username']) !== '';
}

function zq_db_pdo(): ?PDO
{
    static $pdo = null;
    static $failed = false;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if ($failed || !zq_db_is_configured() || !class_exists('PDO')) {
        return null;
    }

    $config = zq_db_config();
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        (string)$config['host'],
        (string)$config['port'],
        (string)$config['database'],
        (string)$config['charset']
    );

    try {
        $pdo = new PDO($dsn, (string)$config['username'], (string)$config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (Throwable $e) {
        $failed = true;
        return null;
    }

    return $pdo;
}

function zq_db_available(): bool
{
    return zq_db_pdo() instanceof PDO;
}

function zq_normalize_db_datetime(?string $value = null): string
{
    $timestamp = $value !== null && trim($value) !== '' ? strtotime($value) : false;

    if ($timestamp === false) {
        $timestamp = time();
    }

    return date('Y-m-d H:i:s', $timestamp);
}

function zq_save_lead_to_db(
    string $from,
    string $profileName,
    string $waId,
    string $tipoLead,
    array $data,
    array $questions
): ?int {
    $pdo = zq_db_pdo();

    if (!$pdo) {
        return null;
    }

    $createdAt = zq_normalize_db_datetime(isset($data['timestamp']) ? (string)$data['timestamp'] : null);
    $rawPayload = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            'INSERT INTO zq_leads (created_at, twilio_from, profile_name, wa_id, interest, raw_payload)
             VALUES (:created_at, :twilio_from, :profile_name, :wa_id, :interest, :raw_payload)'
        );
        $stmt->execute([
            ':created_at' => $createdAt,
            ':twilio_from' => $from,
            ':profile_name' => $profileName,
            ':wa_id' => $waId,
            ':interest' => $tipoLead,
            ':raw_payload' => $rawPayload === false ? null : $rawPayload,
        ]);

        $leadId = (int)$pdo->lastInsertId();
        $answerStmt = $pdo->prepare(
            'INSERT INTO zq_lead_answers (lead_id, field_key, label, answer, sort_order)
             VALUES (:lead_id, :field_key, :label, :answer, :sort_order)'
        );

        foreach (array_values($questions) as $index => $question) {
            $fieldKey = trim((string)($question['field_key'] ?? ''));

            if ($fieldKey === '') {
                continue;
            }

            $label = trim((string)($question['label'] ?? ''));
            if ($label === '') {
                $label = $fieldKey;
            }

            $answerStmt->execute([
                ':lead_id' => $leadId,
                ':field_key' => $fieldKey,
                ':label' => $label,
                ':answer' => array_key_exists($fieldKey, $data) ? trim((string)$data[$fieldKey]) : '',
                ':sort_order' => $index + 1,
            ]);
        }

        $pdo->commit();
        return $leadId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        return null;
    }
}

function zq_find_lead_by_completion_sid(string $from, string $completionSid): ?int
{
    $pdo = zq_db_pdo();

    if (!$pdo || trim($completionSid) === '') {
        return null;
    }

    $needle = '%"_completion_message_sid":"' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $completionSid) . '"%';

    try {
        $stmt = $pdo->prepare(
            'SELECT id FROM zq_leads
             WHERE twilio_from = :twilio_from
               AND deleted_at IS NULL
               AND raw_payload LIKE :completion_sid
             ORDER BY id DESC
             LIMIT 1'
        );
        $stmt->execute([
            ':twilio_from' => $from,
            ':completion_sid' => $needle,
        ]);

        $leadId = $stmt->fetchColumn();
        return $leadId ? (int)$leadId : null;
    } catch (Throwable $e) {
        return null;
    }
}

function zq_fetch_lead_rows_from_db(int $limit = 100): array
{
    $pdo = zq_db_pdo();

    if (!$pdo) {
        return [];
    }

    $limit = max(1, min($limit, 1000));

    try {
        $stmt = $pdo->query(
            'SELECT id, created_at, twilio_from, profile_name, wa_id, interest
             FROM zq_leads
             WHERE deleted_at IS NULL
             ORDER BY created_at DESC, id DESC
             LIMIT ' . $limit
        );
        $leads = $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }

    if (empty($leads)) {
        return [];
    }

    $ids = array_map(static function ($lead): int {
        return (int)$lead['id'];
    }, $leads);

    $answersByLead = [];
    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    try {
        $answerStmt = $pdo->prepare(
            'SELECT lead_id, field_key, answer
             FROM zq_lead_answers
             WHERE lead_id IN (' . $placeholders . ')
             ORDER BY sort_order ASC, id ASC'
        );
        $answerStmt->execute($ids);

        foreach ($answerStmt->fetchAll() as $answer) {
            $answersByLead[(int)$answer['lead_id']][(string)$answer['field_key']] = (string)$answer['answer'];
        }
    } catch (Throwable $e) {
        $answersByLead = [];
    }

    $rows = [];

    foreach ($leads as $lead) {
        $leadId = (int)$lead['id'];
        $row = [
            '_db_id' => $leadId,
            '_csv_line_number' => 'db:' . $leadId,
            'timestamp' => (string)$lead['created_at'],
            'from' => (string)$lead['twilio_from'],
            'profile_name' => (string)$lead['profile_name'],
            'wa_id' => (string)$lead['wa_id'],
            'interest' => (string)$lead['interest'],
        ];

        foreach ($answersByLead[$leadId] ?? [] as $fieldKey => $answer) {
            $row[$fieldKey] = $answer;
        }

        $rows[] = $row;
    }

    return $rows;
}

function zq_count_leads_from_db(): int
{
    $pdo = zq_db_pdo();

    if (!$pdo) {
        return 0;
    }

    try {
        return (int)$pdo->query('SELECT COUNT(*) FROM zq_leads WHERE deleted_at IS NULL')->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

function zq_count_history_from_db(): int
{
    $pdo = zq_db_pdo();

    if (!$pdo) {
        return 0;
    }

    try {
        return (int)$pdo->query('SELECT COUNT(*) FROM zq_message_history')->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

function zq_latest_lead_from_db(): ?array
{
    $rows = zq_fetch_lead_rows_from_db(1);

    return $rows[0] ?? null;
}

function zq_import_lead_exists(string $createdAt, string $from, string $waId, string $interest, ?string $rawPayload): bool
{
    $pdo = zq_db_pdo();

    if (!$pdo) {
        return false;
    }

    try {
        $stmt = $pdo->prepare(
            'SELECT id FROM zq_leads
             WHERE created_at = :created_at
               AND twilio_from = :twilio_from
               AND wa_id = :wa_id
               AND interest = :interest
               AND (raw_payload <=> :raw_payload)
             LIMIT 1'
        );
        $stmt->execute([
            ':created_at' => $createdAt,
            ':twilio_from' => $from,
            ':wa_id' => $waId,
            ':interest' => $interest,
            ':raw_payload' => $rawPayload,
        ]);

        return (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function zq_delete_lead_from_db(int $leadId): bool
{
    $pdo = zq_db_pdo();

    if (!$pdo || $leadId <= 0) {
        return false;
    }

    try {
        $stmt = $pdo->prepare('UPDATE zq_leads SET deleted_at = NOW() WHERE id = :id AND deleted_at IS NULL');
        $stmt->execute([':id' => $leadId]);
        return $stmt->rowCount() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function zq_import_history_exists(string $createdAt, string $templateKey, string $templateSid, string $recipient, string $status, string $detail): bool
{
    $pdo = zq_db_pdo();

    if (!$pdo) {
        return false;
    }

    try {
        $stmt = $pdo->prepare(
            'SELECT id FROM zq_message_history
             WHERE created_at = :created_at
               AND template_key = :template_key
               AND template_sid = :template_sid
               AND recipient = :recipient
               AND status = :status
               AND (detail <=> :detail)
             LIMIT 1'
        );
        $stmt->execute([
            ':created_at' => $createdAt,
            ':template_key' => $templateKey,
            ':template_sid' => $templateSid,
            ':recipient' => $recipient,
            ':status' => $status,
            ':detail' => $detail,
        ]);

        return (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function zq_save_message_history_to_db(array $row): ?int
{
    $pdo = zq_db_pdo();

    if (!$pdo) {
        return null;
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO zq_message_history (created_at, template_key, template_sid, recipient, status, detail)
             VALUES (:created_at, :template_key, :template_sid, :recipient, :status, :detail)'
        );
        $stmt->execute([
            ':created_at' => zq_normalize_db_datetime(isset($row[0]) ? (string)$row[0] : null),
            ':template_key' => isset($row[1]) ? (string)$row[1] : '',
            ':template_sid' => isset($row[2]) ? (string)$row[2] : '',
            ':recipient' => isset($row[3]) ? (string)$row[3] : '',
            ':status' => isset($row[4]) ? (string)$row[4] : '',
            ':detail' => isset($row[5]) ? (string)$row[5] : '',
        ]);

        return (int)$pdo->lastInsertId();
    } catch (Throwable $e) {
        return null;
    }
}

function zq_fetch_history_rows_from_db(int $limit = 100): array
{
    $pdo = zq_db_pdo();

    if (!$pdo) {
        return [];
    }

    $limit = max(1, min($limit, 1000));

    try {
        $stmt = $pdo->query(
            'SELECT id, created_at, template_key, template_sid, recipient, status, detail
             FROM zq_message_history
             ORDER BY created_at DESC, id DESC
             LIMIT ' . $limit
        );
    } catch (Throwable $e) {
        return [];
    }

    $rows = [];

    foreach ($stmt->fetchAll() as $row) {
        $rows[] = [
            '_db_id' => (int)$row['id'],
            '_csv_line_number' => 'db:' . (int)$row['id'],
            'timestamp' => (string)$row['created_at'],
            'template_key' => (string)$row['template_key'],
            'template_sid' => (string)$row['template_sid'],
            'number' => (string)$row['recipient'],
            'status' => (string)$row['status'],
            'detail' => (string)$row['detail'],
        ];
    }

    return $rows;
}

function zq_delete_history_from_db(int $historyId): bool
{
    $pdo = zq_db_pdo();

    if (!$pdo || $historyId <= 0) {
        return false;
    }

    try {
        $stmt = $pdo->prepare('DELETE FROM zq_message_history WHERE id = :id');
        $stmt->execute([':id' => $historyId]);
        return $stmt->rowCount() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function zq_output_history_csv_from_db(): bool
{
    if (!zq_db_available()) {
        return false;
    }

    $rows = zq_fetch_history_rows_from_db(1000);
    $columns = ['timestamp', 'template_key', 'template_sid', 'number', 'status', 'detail'];
    $out = fopen('php://output', 'w');
    fputcsv($out, $columns);

    foreach ($rows as $row) {
        $line = [];

        foreach ($columns as $column) {
            $line[] = isset($row[$column]) ? (string)$row[$column] : '';
        }

        fputcsv($out, $line);
    }

    fclose($out);
    return true;
}

function zq_output_leads_csv_from_db(): bool
{
    if (!zq_db_available()) {
        return false;
    }

    $rows = zq_fetch_lead_rows_from_db(1000);
    $columns = ['timestamp', 'from', 'profile_name', 'wa_id', 'interest'];

    foreach ($rows as $row) {
        foreach ($row as $key => $value) {
            if (strpos((string)$key, '_') === 0 || in_array($key, $columns, true)) {
                continue;
            }

            $columns[] = $key;
        }
    }

    $out = fopen('php://output', 'w');
    fputcsv($out, $columns);

    foreach ($rows as $row) {
        $line = [];

        foreach ($columns as $column) {
            $line[] = isset($row[$column]) ? (string)$row[$column] : '';
        }

        fputcsv($out, $line);
    }

    fclose($out);
    return true;
}
