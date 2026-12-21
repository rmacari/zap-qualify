<?php
/*
Arquivo: run_scheduled_messages.php
Função: Executor de envios agendados e recorrentes do Zap Qualify.
Uso sugerido no cron: * * * * * /opt/plesk/php/8.3/bin/php /caminho/para/zap/run_scheduled_messages.php
*/

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: CLI execution only.');
}

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(E_ALL);

date_default_timezone_set('America/Sao_Paulo');

require_once __DIR__ . '/functions/twilio_sender_functions.php';

$configPath = __DIR__ . '/conf/twilio_whatsapp_sender.conf';
$scheduledMessagesPath = __DIR__ . '/conf/scheduled_messages.json';
$historyCsvPath = __DIR__ . '/twilio_whatsapp_history.csv';
$logPath = __DIR__ . '/logs/scheduled_messages.log';
$lockPath = __DIR__ . '/logs/scheduled_messages.lock';

ensureDirectoryExists(__DIR__ . '/conf');
ensureDirectoryExists(__DIR__ . '/logs');
ensureFileExists($scheduledMessagesPath);
ensureFileExists($historyCsvPath);

$lockHandle = fopen($lockPath, 'c');

if (!$lockHandle) {
    writeScheduledMessagesLog($logPath, 'Não foi possível criar lock de execução.');
    exit(1);
}

if (!flock($lockHandle, LOCK_EX | LOCK_NB)) {
    fclose($lockHandle);
    exit(0);
}

$config = loadConfigFile($configPath);
$templates = loadTemplatesFromConfig($config);
$scheduledMessages = loadScheduledMessages($scheduledMessagesPath);
$dueMessages = getDueScheduledMessages($scheduledMessages);

$accountSid = isset($config['TWILIO_ACCOUNT_SID']) ? trim((string)$config['TWILIO_ACCOUNT_SID']) : '';
$authToken = isset($config['TWILIO_AUTH_TOKEN']) ? trim((string)$config['TWILIO_AUTH_TOKEN']) : '';
$fromWhatsapp = isset($config['TWILIO_FROM_WHATSAPP']) ? trim((string)$config['TWILIO_FROM_WHATSAPP']) : '';

if (empty($dueMessages)) {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
    exit(0);
}

foreach ($dueMessages as $dueMessage) {
    $scheduleId = isset($dueMessage['id']) ? (string)$dueMessage['id'] : '';

    if ($scheduleId === '') {
        continue;
    }

    $scheduledMessages = loadScheduledMessages($scheduledMessagesPath);
    $scheduleIndex = null;

    foreach ($scheduledMessages as $index => $item) {
        if (isset($item['id']) && (string)$item['id'] === $scheduleId) {
            $scheduleIndex = $index;
            break;
        }
    }

    if ($scheduleIndex === null || $scheduledMessages[$scheduleIndex]['status'] !== 'active') {
        continue;
    }

    $scheduledMessages[$scheduleIndex]['status'] = 'processing';
    $scheduledMessages[$scheduleIndex]['updated_at'] = date('Y-m-d H:i:s');
    saveScheduledMessages($scheduledMessagesPath, $scheduledMessages);

    $item = normalizeScheduledMessage($scheduledMessages[$scheduleIndex]);
    $templateKey = isset($item['template_key']) ? (string)$item['template_key'] : '';
    $templateSid = isset($item['template_sid']) ? (string)$item['template_sid'] : '';

    if ($templateSid === '' && isset($templates[$templateKey]['sid'])) {
        $templateSid = $templates[$templateKey]['sid'];
    }

    $numbers = isset($item['numbers']) && is_array($item['numbers']) ? $item['numbers'] : array();
    $results = array();
    $successCount = 0;
    $errorCount = 0;
    $runStartedAt = date('Y-m-d H:i:s');

    if ($accountSid === '' || $authToken === '' || $fromWhatsapp === '' || $templateSid === '') {
        $detail = 'Configuração Twilio ou modelo inválido para o agendamento.';
        $errorCount = count($numbers) > 0 ? count($numbers) : 1;
        $results[] = array('number' => '-', 'status' => 'erro', 'detail' => $detail, 'run_at' => $runStartedAt);
        writeScheduledMessagesLog($logPath, 'Agendamento ' . $scheduleId . ' falhou: ' . $detail);
    } else {
        foreach ($numbers as $number) {
            $sendResult = sendScheduledTwilioTemplateMessage($accountSid, $authToken, $fromWhatsapp, $number, $templateSid);
            $status = !empty($sendResult['ok']) ? 'ok' : 'erro';
            $detail = isset($sendResult['detail']) ? (string)$sendResult['detail'] : '';

            if ($status === 'ok') {
                $successCount++;
            } else {
                $errorCount++;
            }

            $results[] = array(
                'number' => $number,
                'status' => $status,
                'detail' => $detail,
                'run_at' => $runStartedAt
            );

            appendHistoryCsv($historyCsvPath, array(
                date('c'),
                $templateKey,
                $templateSid,
                $number,
                $status,
                'Envio agendado' . (!empty($item['note']) ? ' - ' . $item['note'] : '') . ': ' . $detail
            ));
        }
    }

    $scheduledMessages = loadScheduledMessages($scheduledMessagesPath);

    foreach ($scheduledMessages as $index => $storedItem) {
        if (!isset($storedItem['id']) || (string)$storedItem['id'] !== $scheduleId) {
            continue;
        }

        $storedItem = normalizeScheduledMessage($storedItem);
        $finalStatus = 'sent';

        if ($successCount > 0 && $errorCount > 0) {
            $finalStatus = 'partial';
        } elseif ($successCount === 0 && $errorCount > 0) {
            $finalStatus = 'failed';
        }

        $storedItem['sent_at'] = $runStartedAt;
        $storedItem['last_run_at'] = $runStartedAt;
        $storedItem['updated_at'] = date('Y-m-d H:i:s');
        $storedItem['last_error'] = $errorCount > 0 ? 'Ocorreram ' . $errorCount . ' erro(s) no envio.' : '';

        $previousResults = isset($storedItem['results']) && is_array($storedItem['results']) ? $storedItem['results'] : array();
        $storedItem['results'] = array_slice(array_merge($previousResults, $results), -500);
        $storedItem['repeat_run_count'] = (int)$storedItem['repeat_run_count'] + 1;

        if (!empty($storedItem['repeat_enabled'])) {
            $nextRunAt = calculateNextScheduledRun($storedItem['next_run_at'], $storedItem['repeat_frequency'], $storedItem['repeat_interval']);

            if (shouldCompleteScheduledRepeat($storedItem, $nextRunAt)) {
                $storedItem['status'] = 'completed';
                $storedItem['next_run_at'] = $nextRunAt;
            } else {
                $storedItem['status'] = 'active';
                $storedItem['next_run_at'] = $nextRunAt;
            }
        } else {
            $storedItem['status'] = $finalStatus;
        }

        $scheduledMessages[$index] = $storedItem;
        break;
    }

    saveScheduledMessages($scheduledMessagesPath, $scheduledMessages);
    writeScheduledMessagesLog($logPath, 'Agendamento ' . $scheduleId . ' processado. Sucessos: ' . $successCount . '. Erros: ' . $errorCount . '.');
}

flock($lockHandle, LOCK_UN);
fclose($lockHandle);
exit(0);
