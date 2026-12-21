<?php
/*
Arquivo: migrate_database.php
Função: Página administrativa para instalar tabelas e migrar CSVs para MariaDB/MySQL.
*/

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(E_ALL);

date_default_timezone_set('America/Sao_Paulo');

require_once __DIR__ . '/functions/twilio_sender_functions.php';
require_once __DIR__ . '/functions/twilio_auth_functions.php';
require_once __DIR__ . '/functions/db.php';

twilioAuthRequireLogin('index.php');

if (!twilioAuthCan('manage_backups') && !twilioAuthCan('view_technical')) {
    http_response_code(403);
    echo 'Acesso negado.';
    exit;
}

$configPath = __DIR__ . '/conf/twilio_whatsapp_sender.conf';
$schemaPath = __DIR__ . '/database/schema.sql';
$leadsCsvPath = __DIR__ . '/twilio_leads.csv';
$historyCsvPath = __DIR__ . '/twilio_whatsapp_history.csv';
$config = loadConfigFile($configPath);

$siteHeaderBrand = isset($config['SITE_HEADER_BRAND']) && trim((string)$config['SITE_HEADER_BRAND']) !== ''
    ? trim((string)$config['SITE_HEADER_BRAND'])
    : 'Zap Qualify';
$sitePanelTitle = 'Migração para banco de dados';

function migrationCsvRowCount(string $path): int
{
    if (!file_exists($path) || filesize($path) === 0) {
        return 0;
    }

    $handle = fopen($path, 'r');

    if (!$handle) {
        return 0;
    }

    $header = fgetcsv($handle);
    $count = 0;

    while (($row = fgetcsv($handle)) !== false) {
        $count++;
    }

    fclose($handle);
    return is_array($header) ? $count : 0;
}

function migrationInstallSchema(string $schemaPath): array
{
    $pdo = zq_db_pdo();

    if (!$pdo) {
        return array('ok' => false, 'message' => 'Banco não configurado ou conexão indisponível.');
    }

    if (!file_exists($schemaPath)) {
        return array('ok' => false, 'message' => 'Arquivo database/schema.sql não encontrado.');
    }

    $sql = file_get_contents($schemaPath);

    if ($sql === false || trim($sql) === '') {
        return array('ok' => false, 'message' => 'Arquivo de schema vazio ou ilegível.');
    }

    try {
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
            if ($statement !== '') {
                $pdo->exec($statement);
            }
        }
    } catch (Throwable $e) {
        return array('ok' => false, 'message' => 'Falha ao criar tabelas: ' . $e->getMessage());
    }

    return array('ok' => true, 'message' => 'Tabelas criadas/verificadas com sucesso.');
}

function migrationImportLeads(string $csvPath): array
{
    if (!zq_db_available()) {
        return array('ok' => false, 'message' => 'Banco não configurado ou conexão indisponível.');
    }

    if (!file_exists($csvPath) || filesize($csvPath) === 0) {
        return array('ok' => true, 'message' => 'CSV de leads vazio ou não encontrado.', 'imported' => 0, 'skipped' => 0, 'failed' => 0);
    }

    $handle = fopen($csvPath, 'r');

    if (!$handle) {
        return array('ok' => false, 'message' => 'Não foi possível abrir o CSV de leads.');
    }

    $header = fgetcsv($handle);

    if (!is_array($header) || empty($header)) {
        fclose($handle);
        return array('ok' => false, 'message' => 'CSV de leads sem cabeçalho válido.');
    }

    $baseColumns = array('timestamp', 'from', 'profile_name', 'wa_id', 'interest');
    $questions = array();

    foreach ($header as $index => $column) {
        $column = trim((string)$column);

        if ($column === '' || in_array($column, $baseColumns, true)) {
            continue;
        }

        $questions[] = array(
            'field_key' => $column,
            'label' => $column,
            'sort_order' => $index + 1,
        );
    }

    $imported = 0;
    $skipped = 0;
    $failed = 0;

    while (($data = fgetcsv($handle)) !== false) {
        $row = array();

        foreach ($header as $index => $key) {
            $row[(string)$key] = isset($data[$index]) ? (string)$data[$index] : '';
        }

        $row['timestamp'] = isset($row['timestamp']) && trim((string)$row['timestamp']) !== '' ? (string)$row['timestamp'] : date('c');
        $createdAt = zq_normalize_db_datetime((string)$row['timestamp']);
        $rawPayload = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $from = isset($row['from']) ? (string)$row['from'] : '';
        $waId = isset($row['wa_id']) ? (string)$row['wa_id'] : '';
        $interest = isset($row['interest']) ? (string)$row['interest'] : '';

        if (zq_import_lead_exists($createdAt, $from, $waId, $interest, $rawPayload === false ? null : $rawPayload)) {
            $skipped++;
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
            $imported++;
        } else {
            $failed++;
        }
    }

    fclose($handle);

    return array(
        'ok' => true,
        'message' => 'Importação de leads concluída.',
        'imported' => $imported,
        'skipped' => $skipped,
        'failed' => $failed,
    );
}

function migrationImportHistory(string $csvPath): array
{
    if (!zq_db_available()) {
        return array('ok' => false, 'message' => 'Banco não configurado ou conexão indisponível.');
    }

    if (!file_exists($csvPath) || filesize($csvPath) === 0) {
        return array('ok' => true, 'message' => 'CSV de histórico vazio ou não encontrado.', 'imported' => 0, 'skipped' => 0, 'failed' => 0);
    }

    $handle = fopen($csvPath, 'r');

    if (!$handle) {
        return array('ok' => false, 'message' => 'Não foi possível abrir o CSV de histórico.');
    }

    $header = fgetcsv($handle);

    if (!is_array($header)) {
        $header = array('timestamp', 'template_key', 'template_sid', 'number', 'status', 'detail');
        rewind($handle);
    }

    $imported = 0;
    $skipped = 0;
    $failed = 0;

    while (($data = fgetcsv($handle)) !== false) {
        $row = array();

        foreach ($header as $index => $key) {
            $row[(string)$key] = isset($data[$index]) ? (string)$data[$index] : '';
        }

        $createdAt = zq_normalize_db_datetime(isset($row['timestamp']) ? (string)$row['timestamp'] : date('c'));
        $templateKey = isset($row['template_key']) ? (string)$row['template_key'] : '';
        $templateSid = isset($row['template_sid']) ? (string)$row['template_sid'] : '';
        $recipient = isset($row['number']) ? (string)$row['number'] : '';
        $status = isset($row['status']) ? (string)$row['status'] : '';
        $detail = isset($row['detail']) ? (string)$row['detail'] : '';

        if (zq_import_history_exists($createdAt, $templateKey, $templateSid, $recipient, $status, $detail)) {
            $skipped++;
            continue;
        }

        $historyId = zq_save_message_history_to_db(array($createdAt, $templateKey, $templateSid, $recipient, $status, $detail));

        if ($historyId !== null) {
            $imported++;
        } else {
            $failed++;
        }
    }

    fclose($handle);

    return array(
        'ok' => true,
        'message' => 'Importação de histórico concluída.',
        'imported' => $imported,
        'skipped' => $skipped,
        'failed' => $failed,
    );
}

$messages = array();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!twilioAuthValidatePostCsrf()) {
        $messages[] = array('type' => 'error', 'text' => 'Sessão inválida.');
    } else {
        $action = isset($_POST['migration_action']) ? (string)$_POST['migration_action'] : '';

        if ($action === 'install_schema') {
            $result = migrationInstallSchema($schemaPath);
            $messages[] = array('type' => $result['ok'] ? 'success' : 'error', 'text' => $result['message']);
        } elseif ($action === 'import_leads') {
            $result = migrationImportLeads($leadsCsvPath);
            $messages[] = array('type' => $result['ok'] ? 'success' : 'error', 'text' => $result['message'] . ' Importados: ' . (int)($result['imported'] ?? 0) . '. Ignorados: ' . (int)($result['skipped'] ?? 0) . '. Falhas: ' . (int)($result['failed'] ?? 0) . '.');
        } elseif ($action === 'import_history') {
            $result = migrationImportHistory($historyCsvPath);
            $messages[] = array('type' => $result['ok'] ? 'success' : 'error', 'text' => $result['message'] . ' Importados: ' . (int)($result['imported'] ?? 0) . '. Ignorados: ' . (int)($result['skipped'] ?? 0) . '. Falhas: ' . (int)($result['failed'] ?? 0) . '.');
        } elseif ($action === 'import_all') {
            $schemaResult = migrationInstallSchema($schemaPath);
            $messages[] = array('type' => $schemaResult['ok'] ? 'success' : 'error', 'text' => $schemaResult['message']);

            if ($schemaResult['ok']) {
                $leadResult = migrationImportLeads($leadsCsvPath);
                $historyResult = migrationImportHistory($historyCsvPath);
                $messages[] = array('type' => $leadResult['ok'] ? 'success' : 'error', 'text' => $leadResult['message'] . ' Importados: ' . (int)($leadResult['imported'] ?? 0) . '. Ignorados: ' . (int)($leadResult['skipped'] ?? 0) . '. Falhas: ' . (int)($leadResult['failed'] ?? 0) . '.');
                $messages[] = array('type' => $historyResult['ok'] ? 'success' : 'error', 'text' => $historyResult['message'] . ' Importados: ' . (int)($historyResult['imported'] ?? 0) . '. Ignorados: ' . (int)($historyResult['skipped'] ?? 0) . '. Falhas: ' . (int)($historyResult['failed'] ?? 0) . '.');
            }
        }
    }
}

$dbConfigured = zq_db_is_configured();
$dbAvailable = zq_db_available();
$leadCsvCount = migrationCsvRowCount($leadsCsvPath);
$historyCsvCount = migrationCsvRowCount($historyCsvPath);
$dbLeadCount = $dbAvailable ? zq_count_leads_from_db() : 0;
$dbHistoryCount = $dbAvailable ? zq_count_history_from_db() : 0;

?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title><?php echo h($siteHeaderBrand . ' - ' . $sitePanelTitle); ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="css/twilio_sender_styles.css?v=20260518_1230">
</head>
<body>
<div class="wrap">
    <div class="card">
        <div class="section-head">
            <div>
                <h2><?php echo h($sitePanelTitle); ?></h2>
                <p>Instale as tabelas e importe os CSVs atuais para MariaDB/MySQL.</p>
            </div>
            <div class="section-actions">
                <a class="btn btn-secondary btn-small" href="twilio_whatsapp_sender.php">Voltar ao painel</a>
            </div>
        </div>
    </div>

    <?php if (!empty($messages)): ?>
        <div class="card compact">
            <h2>Resultado</h2>
            <?php foreach ($messages as $message): ?>
                <div class="msg msg-<?php echo h($message['type']); ?>"><?php echo h($message['text']); ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="grid grid-2">
        <div class="card">
            <h2>Status do banco</h2>
            <table class="data-table">
                <tbody>
                <tr><th>Configuração</th><td><?php echo $dbConfigured ? 'Encontrada' : 'Não configurada'; ?></td></tr>
                <tr><th>Conexão</th><td><?php echo $dbAvailable ? 'Conectado' : 'Indisponível'; ?></td></tr>
                <tr><th>Leads no banco</th><td><?php echo h((string)$dbLeadCount); ?></td></tr>
                <tr><th>Históricos no banco</th><td><?php echo h((string)$dbHistoryCount); ?></td></tr>
                </tbody>
            </table>
        </div>

        <div class="card">
            <h2>Arquivos atuais</h2>
            <table class="data-table">
                <tbody>
                <tr><th>Leads no CSV</th><td><?php echo h((string)$leadCsvCount); ?></td></tr>
                <tr><th>Históricos no CSV</th><td><?php echo h((string)$historyCsvCount); ?></td></tr>
                <tr><th>Schema</th><td><?php echo file_exists($schemaPath) ? 'Disponível' : 'Não encontrado'; ?></td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <h2>Ações de migração</h2>
        <div class="section-actions">
            <form method="post">
                <?php echo twilioAuthCsrfInput(); ?>
                <input type="hidden" name="migration_action" value="install_schema">
                <button type="submit" class="btn btn-secondary">Criar/verificar tabelas</button>
            </form>

            <form method="post">
                <?php echo twilioAuthCsrfInput(); ?>
                <input type="hidden" name="migration_action" value="import_leads">
                <button type="submit" class="btn btn-secondary">Importar leads</button>
            </form>

            <form method="post">
                <?php echo twilioAuthCsrfInput(); ?>
                <input type="hidden" name="migration_action" value="import_history">
                <button type="submit" class="btn btn-secondary">Importar histórico</button>
            </form>

            <form method="post" data-confirm-message="Deseja criar as tabelas e importar leads e histórico agora?">
                <?php echo twilioAuthCsrfInput(); ?>
                <input type="hidden" name="migration_action" value="import_all">
                <button type="submit" class="btn btn-primary">Migrar tudo</button>
            </form>
        </div>
    </div>
</div>
<script src="js/twilio_sender_scripts.js?v=20260518_1230"></script>
</body>
</html>
