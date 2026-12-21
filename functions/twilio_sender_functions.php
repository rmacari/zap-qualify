<?php
/*
Arquivo: functions/twilio_sender_functions.php
Função: Funções auxiliares do Zap Qualify.
*/

if (!function_exists('h')) {
    function h($value)
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

require_once __DIR__ . '/db.php';

function ensureDirectoryExists($path)
{
    if (!is_dir($path)) {
        @mkdir($path, 0755, true);
    }
}

function ensureFileExists($path)
{
    ensureDirectoryExists(dirname($path));

    if (!file_exists($path)) {
        @file_put_contents($path, '');
    }
}

function writeDebugLog($path, $title, $content)
{
    ensureDirectoryExists(dirname($path));
    @file_put_contents($path, "\n[" . date('Y-m-d H:i:s') . "] " . $title . "\n" . (string)$content . "\n", FILE_APPEND);
}

function loadConfigFile($configPath)
{
    if (!file_exists($configPath) || !is_readable($configPath)) {
        return array();
    }

    $lines = file($configPath, FILE_IGNORE_NEW_LINES);
    $config = array();

    if (!is_array($lines)) {
        return array();
    }

    foreach ($lines as $line) {
        $line = trim((string)$line);

        if ($line === '' || substr($line, 0, 1) === '#') {
            continue;
        }

        $position = strpos($line, '=');

        if ($position === false) {
            continue;
        }

        $key = trim(substr($line, 0, $position));
        $value = trim(substr($line, $position + 1));
        $value = trim($value, "\"'");

        if ($key !== '') {
            $config[$key] = $value;
        }
    }

    return $config;
}

function normalizeTextBasic($text)
{
    $map = array(
        'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'ä' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'õ' => 'o', 'ô' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c',
        'Á' => 'A', 'À' => 'A', 'Ã' => 'A', 'Â' => 'A', 'Ä' => 'A',
        'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E',
        'Í' => 'I', 'Ì' => 'I', 'Î' => 'I', 'Ï' => 'I',
        'Ó' => 'O', 'Ò' => 'O', 'Õ' => 'O', 'Ô' => 'O', 'Ö' => 'O',
        'Ú' => 'U', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U',
        'Ç' => 'C'
    );

    return strtr((string)$text, $map);
}

function normalizePanelBlockOrder($orderValue)
{
    $default = array('history', 'leads', 'technical', 'config');

    if (!is_string($orderValue) || trim($orderValue) === '') {
        return $default;
    }

    $parts = explode(',', $orderValue);
    $order = array();

    foreach ($parts as $part) {
        $part = strtolower(trim($part));

        if (in_array($part, $default, true) && !in_array($part, $order, true)) {
            $order[] = $part;
        }
    }

    foreach ($default as $item) {
        if (!in_array($item, $order, true)) {
            $order[] = $item;
        }
    }

    return $order;
}

function getTemplateConfigKeys($config)
{
    $keys = array();

    foreach ((array)$config as $key => $value) {
        if (strpos((string)$key, 'TEMPLATE_') === 0) {
            $keys[] = $key;
        }
    }

    sort($keys);
    return $keys;
}

function displayTemplateNameFromKey($key)
{
    $key = (string)$key;

    if (strpos($key, 'TEMPLATE_') === 0) {
        $key = substr($key, 9);
    }

    return ucwords(strtolower(str_replace('_', ' ', $key)));
}

function loadTemplatesFromConfig($config)
{
    $templates = array();

    foreach ((array)$config as $key => $value) {
        if (strpos((string)$key, 'TEMPLATE_') !== 0) {
            continue;
        }

        $sid = trim((string)$value);

        if ($sid === '') {
            continue;
        }

        $templates[$key] = array(
            'key' => $key,
            'label' => displayTemplateNameFromKey($key),
            'sid' => $sid
        );
    }

    ksort($templates);
    return $templates;
}

function getConfigGroups($config)
{
    return array(
        'Identidade visual' => array(
            'SITE_HEADER_BRAND',
            'SITE_HEADER_LOGO_PATH',
            'SITE_PANEL_TITLE',
            'SITE_PANEL_DESCRIPTION',
            'SITE_BLOCK_ORDER'
        ),
        'Twilio' => array(
            'TWILIO_ACCOUNT_SID',
            'TWILIO_AUTH_TOKEN',
            'TWILIO_FROM_WHATSAPP',
            'TWILIO_FROM_SMS'
        ),
        'Notificações' => array(
            'LEAD_NOTIFICATION_EMAIL_TO',
            'LEAD_NOTIFICATION_EMAIL_ENABLED',
            'LEAD_NOTIFICATION_WHATSAPP_TO',
            'LEAD_NOTIFICATION_WHATSAPP_ENABLED',
            'LEAD_NOTIFICATION_SMS_TO',
            'LEAD_NOTIFICATION_SMS_ENABLED',
            'BROWSER_LEAD_ALERT_ENABLED',
            'BROWSER_LEAD_NOTIFICATION_ENABLED',
            'BROWSER_LEAD_SOUND_ENABLED',
            'BROWSER_LEAD_CHECK_INTERVAL_MINUTES'
        ),
        'Chatbot' => array(
            'LEAD_FINAL_ATTENDANT_LINK_ENABLED',
            'LEAD_FINAL_MESSAGE_TEXT'
        ),
        'E-mail SMTP' => array(
            'SMTP_HOST',
            'SMTP_PORT',
            'SMTP_USERNAME',
            'SMTP_PASSWORD',
            'SMTP_FROM_EMAIL',
            'SMTP_FROM_NAME'
        )
    );
}

function getKnownConfigKeys($config)
{
    $keys = array();

    foreach (getConfigGroups($config) as $groupKeys) {
        foreach ($groupKeys as $key) {
            $keys[] = $key;
        }
    }

    foreach (getTemplateConfigKeys($config) as $key) {
        $keys[] = $key;
    }

    return array_values(array_unique($keys));
}

function getConfigFieldInfo($configKey)
{
    $map = array(
        'TWILIO_ACCOUNT_SID' => array('SID da conta Twilio', 'Identificador da conta Twilio.'),
        'TWILIO_AUTH_TOKEN' => array('Token da Twilio', 'Token de autenticação da conta Twilio.'),
        'TWILIO_FROM_WHATSAPP' => array('WhatsApp de envio', 'Número WhatsApp aprovado na Twilio.'),
        'TWILIO_FROM_SMS' => array('SMS de envio', 'Número usado para envios por SMS.'),
        'SITE_HEADER_BRAND' => array('Nome da empresa', 'Nome exibido no topo e no login.'),
        'SITE_HEADER_LOGO_PATH' => array('Logo', 'Logo exibido no topo e no login.'),
        'SITE_PANEL_TITLE' => array('Nome do sistema', 'Título principal do painel.'),
        'SITE_PANEL_DESCRIPTION' => array('Descrição do sistema', 'Texto abaixo do título.'),
        'SITE_BLOCK_ORDER' => array('Ordem dos blocos', 'Use: history,leads,technical,config.'),
        'LEAD_NOTIFICATION_EMAIL_TO' => array('E-mail para receber leads', 'E-mail de destino das notificações.'),
        'LEAD_NOTIFICATION_EMAIL_ENABLED' => array('Notificação por e-mail', 'Ativar ou desativar.'),
        'LEAD_NOTIFICATION_WHATSAPP_TO' => array('WhatsApp para receber leads', 'WhatsApp de destino das notificações.'),
        'LEAD_NOTIFICATION_WHATSAPP_ENABLED' => array('Notificação por WhatsApp', 'Ativar ou desativar.'),
        'LEAD_NOTIFICATION_SMS_TO' => array('SMS para receber leads', 'Número de destino das notificações por SMS.'),
        'LEAD_NOTIFICATION_SMS_ENABLED' => array('Notificação por SMS', 'Ativar ou desativar.'),
        'BROWSER_LEAD_ALERT_ENABLED' => array('Alerta visual de novos leads', 'Ativa o sininho de novos leads no cabeçalho do painel.'),
        'BROWSER_LEAD_NOTIFICATION_ENABLED' => array('Notificação do navegador', 'Mostra uma notificação do navegador quando um novo lead for captado e o painel estiver aberto.'),
        'BROWSER_LEAD_SOUND_ENABLED' => array('Som para novo lead', 'Toca um aviso sonoro curto quando um novo lead for captado.'),
        'BROWSER_LEAD_CHECK_INTERVAL_MINUTES' => array('Intervalo de verificação de leads', 'Define de quanto em quanto tempo o painel verifica novos leads.'),
        'LEAD_FINAL_ATTENDANT_LINK_ENABLED' => array('Exibir link para falar com atendente', 'Mostra ou oculta o link de atendimento no final da qualificação do chatbot.'),
        'LEAD_FINAL_MESSAGE_TEXT' => array('Mensagem final após a qualificação', 'Frase exibida depois do resumo do atendimento.'),
        'SMTP_HOST' => array('Servidor SMTP', 'Servidor para envio de e-mails.'),
        'SMTP_PORT' => array('Porta SMTP', 'Porta do servidor SMTP.'),
        'SMTP_USERNAME' => array('Usuário SMTP', 'Usuário SMTP.'),
        'SMTP_PASSWORD' => array('Senha SMTP', 'Senha SMTP.'),
        'SMTP_FROM_EMAIL' => array('E-mail remetente', 'E-mail remetente.'),
        'SMTP_FROM_NAME' => array('Nome do remetente', 'Nome exibido como remetente.')
    );

    if (strpos((string)$configKey, 'TEMPLATE_') === 0) {
        return array(
            'label' => displayTemplateNameFromKey($configKey),
            'description' => 'Código SID do modelo na Twilio.'
        );
    }

    if (isset($map[$configKey])) {
        return array(
            'label' => $map[$configKey][0],
            'description' => $map[$configKey][1]
        );
    }

    return array(
        'label' => $configKey,
        'description' => 'Configuração personalizada.'
    );
}

function isSensitiveConfigKey($configKey)
{
    $key = strtoupper((string)$configKey);

    return strpos($key, 'TOKEN') !== false
        || strpos($key, 'PASSWORD') !== false
        || strpos($key, 'SECRET') !== false;
}

function isCheckboxConfigKey($configKey)
{
    return in_array($configKey, array(
        'LEAD_NOTIFICATION_EMAIL_ENABLED',
        'LEAD_NOTIFICATION_WHATSAPP_ENABLED',
        'LEAD_NOTIFICATION_SMS_ENABLED',
        'BROWSER_LEAD_ALERT_ENABLED',
        'BROWSER_LEAD_NOTIFICATION_ENABLED',
        'BROWSER_LEAD_SOUND_ENABLED',
        'LEAD_FINAL_ATTENDANT_LINK_ENABLED'
    ), true);
}

function getDefaultCheckboxConfigValue($configKey)
{
    if (in_array($configKey, array('LEAD_NOTIFICATION_EMAIL_ENABLED', 'BROWSER_LEAD_ALERT_ENABLED', 'BROWSER_LEAD_NOTIFICATION_ENABLED', 'LEAD_FINAL_ATTENDANT_LINK_ENABLED'), true)) {
        return '1';
    }

    return '0';
}

function saveConfigFileWithBackup(
    $configPath,
    $currentConfig,
    $submittedConfig,
    $removeTemplates,
    $newTemplateName,
    $newTemplateSid,
    $templateStatusCachePath,
    $backupDirPath
) {
    ensureDirectoryExists(dirname($configPath));
    ensureDirectoryExists($backupDirPath);

    if (file_exists($configPath)) {
        @copy(
            $configPath,
            rtrim($backupDirPath, '/\\') . DIRECTORY_SEPARATOR . 'twilio_whatsapp_sender_' . date('Ymd_His') . '.conf.bak'
        );
    }

    $config = is_array($currentConfig) ? $currentConfig : array();

    foreach ((array)$submittedConfig as $key => $value) {
        $key = trim((string)$key);

        if ($key !== '') {
            $config[$key] = trim((string)$value);
        }
    }

    foreach ((array)$removeTemplates as $key => $value) {
        if ((string)$value === '1' && isset($config[$key])) {
            unset($config[$key]);
        }
    }

    $newTemplateName = trim((string)$newTemplateName);
    $newTemplateSid = trim((string)$newTemplateSid);

    if ($newTemplateName !== '' || $newTemplateSid !== '') {
        if ($newTemplateName === '' || $newTemplateSid === '') {
            return array('ok' => false, 'message' => 'Informe nome e SID do novo modelo.');
        }

        $templateKey = 'TEMPLATE_' . strtoupper(trim(preg_replace('/[^a-zA-Z0-9]+/', '_', normalizeTextBasic($newTemplateName)), '_'));
        $config[$templateKey] = $newTemplateSid;
    }

    $keys = array_keys($config);
    sort($keys);

    $lines = array();

    foreach ($keys as $key) {
        $lines[] = $key . '=' . $config[$key];
    }

    if (@file_put_contents($configPath, implode(PHP_EOL, $lines) . PHP_EOL, LOCK_EX) === false) {
        return array('ok' => false, 'message' => 'Não foi possível salvar o arquivo de configuração.');
    }

    if (file_exists($templateStatusCachePath)) {
        @unlink($templateStatusCachePath);
    }

    return array('ok' => true, 'message' => 'Configurações salvas com sucesso.');
}

function listConfigBackups($backupDirPath)
{
    ensureDirectoryExists($backupDirPath);

    $patterns = array(
        '*.conf.bak',
        '*.conf',
        '*.bak',
        '*.backup',
        '*.txt'
    );

    $files = array();

    foreach ($patterns as $pattern) {
        $matched = glob(rtrim($backupDirPath, '/\\') . DIRECTORY_SEPARATOR . $pattern);

        if (is_array($matched)) {
            foreach ($matched as $file) {
                if (is_file($file) && is_readable($file)) {
                    $files[] = $file;
                }
            }
        }
    }

    $files = array_values(array_unique($files));

    usort($files, function ($a, $b) {
        $timeA = filemtime($a);
        $timeB = filemtime($b);

        if ($timeA === $timeB) {
            return strcmp(basename($b), basename($a));
        }

        return $timeB - $timeA;
    });

    return $files;
}

function restoreConfigBackup($configPath, $backupFile, $templateStatusCachePath, $backupDirPath)
{
    $realDir = realpath($backupDirPath);
    $realFile = realpath($backupFile);

    if ($realDir === false || $realFile === false || strpos($realFile, $realDir) !== 0) {
        return array('ok' => false, 'message' => 'Backup inválido.');
    }

    if (!is_file($realFile) || !is_readable($realFile)) {
        return array('ok' => false, 'message' => 'Backup não encontrado ou sem permissão de leitura.');
    }

    if (file_exists($configPath)) {
        @copy(
            $configPath,
            rtrim($backupDirPath, '/\\') . DIRECTORY_SEPARATOR . 'before_restore_' . date('Ymd_His') . '.conf.bak'
        );
    }

    if (!@copy($realFile, $configPath)) {
        return array('ok' => false, 'message' => 'Não foi possível restaurar o backup.');
    }

    if (file_exists($templateStatusCachePath)) {
        @unlink($templateStatusCachePath);
    }

    return array('ok' => true, 'message' => 'Backup restaurado com sucesso.');
}

function deleteConfigBackup($backupFile, $backupDirPath)
{
    $backups = listConfigBackups($backupDirPath);
    $realFile = realpath($backupFile);
    $realDir = realpath($backupDirPath);

    if ($realFile === false || $realDir === false || strpos($realFile, $realDir) !== 0 || !is_file($realFile)) {
        return array('ok' => false, 'message' => 'Backup inválido.');
    }

    if (!empty($backups) && realpath($backups[0]) === $realFile) {
        return array('ok' => false, 'message' => 'O backup mais recente fica protegido.');
    }

    if (!@unlink($realFile)) {
        return array('ok' => false, 'message' => 'Não foi possível apagar o backup.');
    }

    return array('ok' => true, 'message' => 'Backup apagado com sucesso.');
}

/*
|--------------------------------------------------------------------------
| Backups completos do sistema
|--------------------------------------------------------------------------
*/

function listSystemBackups($systemBackupDirPath)
{
    ensureDirectoryExists($systemBackupDirPath);

    $files = glob(rtrim($systemBackupDirPath, '/\\') . DIRECTORY_SEPARATOR . '*.zip');

    if (!is_array($files)) {
        return array();
    }

    $validFiles = array();

    foreach ($files as $file) {
        if (is_file($file) && is_readable($file)) {
            $validFiles[] = $file;
        }
    }

    usort($validFiles, function ($a, $b) {
        $timeA = filemtime($a);
        $timeB = filemtime($b);

        if ($timeA === $timeB) {
            return strcmp(basename($b), basename($a));
        }

        return $timeB - $timeA;
    });

    return $validFiles;
}

function createSystemBackupZip($rootPath, $systemBackupDirPath)
{
    ensureDirectoryExists($systemBackupDirPath);

    if (!class_exists('ZipArchive')) {
        return array('ok' => false, 'message' => 'A extensão ZipArchive não está habilitada no servidor.');
    }

    $rootPath = realpath($rootPath);
    $systemBackupDirRealPath = realpath($systemBackupDirPath);

    if ($rootPath === false || $systemBackupDirRealPath === false) {
        return array('ok' => false, 'message' => 'Não foi possível localizar a pasta do sistema.');
    }

    $filename = 'backup_sistema_' . date('Ymd_His') . '.zip';
    $destination = rtrim($systemBackupDirPath, '/\\') . DIRECTORY_SEPARATOR . $filename;

    $zip = new ZipArchive();

    if ($zip->open($destination, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        return array('ok' => false, 'message' => 'Não foi possível criar o arquivo ZIP do backup.');
    }

    $excludedDirectories = array(
        'system_backups',
        'backup',
        'logs',
        '.git',
        '.svn',
        'node_modules',
        'vendor'
    );

    $excludedFiles = array('.DS_Store');

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($rootPath, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );

    foreach ($iterator as $fileInfo) {
        $filePath = $fileInfo->getPathname();
        $realFilePath = realpath($filePath);

        if ($realFilePath === false) {
            continue;
        }

        if (strpos($realFilePath, $systemBackupDirRealPath) === 0) {
            continue;
        }

        $relativePath = ltrim(str_replace($rootPath, '', $realFilePath), DIRECTORY_SEPARATOR);
        $relativePath = str_replace(DIRECTORY_SEPARATOR, '/', $relativePath);

        if ($relativePath === '') {
            continue;
        }

        $pathParts = explode('/', $relativePath);
        $skip = false;

        foreach ($pathParts as $part) {
            if (in_array($part, $excludedDirectories, true)) {
                $skip = true;
                break;
            }
        }

        if ($skip) {
            continue;
        }

        if ($fileInfo->isFile() && in_array($fileInfo->getFilename(), $excludedFiles, true)) {
            continue;
        }

        if ($fileInfo->isDir()) {
            $zip->addEmptyDir($relativePath);
        } elseif ($fileInfo->isFile() && is_readable($realFilePath)) {
            $zip->addFile($realFilePath, $relativePath);
        }
    }

    $zip->close();

    if (!file_exists($destination) || filesize($destination) === 0) {
        return array('ok' => false, 'message' => 'O backup foi criado vazio ou não foi salvo corretamente.');
    }

    return array(
        'ok' => true,
        'message' => 'Backup completo criado com sucesso.',
        'file' => $destination
    );
}

function getSystemBackupFilePath($systemBackupDirPath, $backupName)
{
    $backupName = basename((string)$backupName);

    if ($backupName === '' || substr($backupName, -4) !== '.zip') {
        return '';
    }

    $systemBackupDirRealPath = realpath($systemBackupDirPath);
    $filePath = rtrim($systemBackupDirPath, '/\\') . DIRECTORY_SEPARATOR . $backupName;
    $fileRealPath = realpath($filePath);

    if ($systemBackupDirRealPath === false || $fileRealPath === false) {
        return '';
    }

    if (strpos($fileRealPath, $systemBackupDirRealPath) !== 0 || !is_file($fileRealPath)) {
        return '';
    }

    return $fileRealPath;
}

function deleteSystemBackup($backupName, $systemBackupDirPath)
{
    $backups = listSystemBackups($systemBackupDirPath);
    $filePath = getSystemBackupFilePath($systemBackupDirPath, $backupName);

    if ($filePath === '') {
        return array('ok' => false, 'message' => 'Backup do sistema inválido.');
    }

    if (!empty($backups) && realpath($backups[0]) === realpath($filePath)) {
        return array('ok' => false, 'message' => 'O backup completo mais recente fica protegido.');
    }

    if (count($backups) <= 1) {
        return array('ok' => false, 'message' => 'É necessário manter pelo menos um backup completo do sistema.');
    }

    if (!@unlink($filePath)) {
        return array('ok' => false, 'message' => 'Não foi possível apagar o backup completo.');
    }

    return array('ok' => true, 'message' => 'Backup completo apagado com sucesso.');
}


function makeTemplateConfigKeyFromName($templateName, $templateSid = '')
{
    $templateName = trim((string)$templateName);
    $templateSid = trim((string)$templateSid);

    if ($templateName === '') {
        $templateName = $templateSid !== '' ? 'modelo_' . substr($templateSid, -8) : 'modelo';
    }

    $normalized = normalizeTextBasic($templateName);
    $normalized = strtoupper(trim(preg_replace('/[^a-zA-Z0-9]+/', '_', $normalized), '_'));

    if ($normalized === '') {
        $normalized = $templateSid !== '' ? 'MODELO_' . strtoupper(substr($templateSid, -8)) : 'MODELO';
    }

    return 'TEMPLATE_' . $normalized;
}

function fetchTwilioContentTemplates($accountSid, $authToken)
{
    $accountSid = trim((string)$accountSid);
    $authToken = trim((string)$authToken);

    if ($accountSid === '' || $authToken === '') {
        return array(
            'ok' => false,
            'message' => 'Configure TWILIO_ACCOUNT_SID e TWILIO_AUTH_TOKEN antes de sincronizar modelos.',
            'templates' => array()
        );
    }

    if (!function_exists('curl_init')) {
        return array(
            'ok' => false,
            'message' => 'A extensão cURL do PHP não está habilitada.',
            'templates' => array()
        );
    }

    $templates = array();
    $url = 'https://content.twilio.com/v1/Content?PageSize=1000';
    $pageLimit = 0;

    while ($url !== '' && $pageLimit < 10) {
        $pageLimit++;
        $ch = curl_init();

        curl_setopt_array($ch, array(
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERPWD => $accountSid . ':' . $authToken,
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_TIMEOUT => 30
        ));

        $raw = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);

        curl_close($ch);

        if ($curlError) {
            return array(
                'ok' => false,
                'message' => 'Erro cURL ao consultar modelos da Twilio: ' . $curlError,
                'templates' => $templates
            );
        }

        $data = json_decode((string)$raw, true);

        if ($httpCode < 200 || $httpCode >= 300 || !is_array($data)) {
            return array(
                'ok' => false,
                'message' => is_array($data) && isset($data['message']) ? $data['message'] : 'Falha HTTP ' . $httpCode . ' ao consultar modelos da Twilio.',
                'templates' => $templates
            );
        }

        $items = array();

        if (isset($data['contents']) && is_array($data['contents'])) {
            $items = $data['contents'];
        } elseif (isset($data['content']) && is_array($data['content'])) {
            $items = $data['content'];
        }

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $sid = isset($item['sid']) ? trim((string)$item['sid']) : '';

            if ($sid === '' || strpos($sid, 'HX') !== 0) {
                continue;
            }

            $friendlyName = '';

            if (isset($item['friendly_name'])) {
                $friendlyName = trim((string)$item['friendly_name']);
            } elseif (isset($item['name'])) {
                $friendlyName = trim((string)$item['name']);
            }

            if ($friendlyName === '') {
                $friendlyName = 'Modelo ' . substr($sid, -8);
            }

            $templates[$sid] = array(
                'sid' => $sid,
                'friendly_name' => $friendlyName,
                'language' => isset($item['language']) ? (string)$item['language'] : '',
                'date_updated' => isset($item['date_updated']) ? (string)$item['date_updated'] : ''
            );
        }

        $nextUrl = '';

        if (isset($data['meta']) && is_array($data['meta']) && !empty($data['meta']['next_page_url'])) {
            $nextUrl = (string)$data['meta']['next_page_url'];
        } elseif (!empty($data['next_page_url'])) {
            $nextUrl = (string)$data['next_page_url'];
        }

        $url = $nextUrl;
    }

    return array(
        'ok' => true,
        'message' => 'Consulta de modelos concluída.',
        'templates' => array_values($templates)
    );
}

function syncTwilioTemplatesToConfig($configPath, $currentConfig, $accountSid, $authToken, $templateStatusCachePath, $backupDirPath)
{
    $fetchResult = fetchTwilioContentTemplates($accountSid, $authToken);

    if (empty($fetchResult['ok'])) {
        return $fetchResult;
    }

    $config = is_array($currentConfig) ? $currentConfig : array();
    $existingSids = array();

    foreach ($config as $key => $value) {
        if (strpos((string)$key, 'TEMPLATE_') === 0) {
            $sid = trim((string)$value);
            if ($sid !== '') {
                $existingSids[$sid] = true;
            }
        }
    }

    $added = 0;
    $seenKeys = array_fill_keys(array_keys($config), true);

    foreach ((array)$fetchResult['templates'] as $template) {
        $sid = isset($template['sid']) ? trim((string)$template['sid']) : '';
        $name = isset($template['friendly_name']) ? trim((string)$template['friendly_name']) : '';

        if ($sid === '' || isset($existingSids[$sid])) {
            continue;
        }

        $baseKey = makeTemplateConfigKeyFromName($name, $sid);
        $key = $baseKey;
        $suffix = 2;

        while (isset($seenKeys[$key])) {
            $key = $baseKey . '_' . $suffix;
            $suffix++;
        }

        $config[$key] = $sid;
        $seenKeys[$key] = true;
        $existingSids[$sid] = true;
        $added++;
    }

    if ($added === 0) {
        return array(
            'ok' => true,
            'message' => 'Nenhum modelo novo encontrado na Twilio.',
            'templates' => isset($fetchResult['templates']) ? $fetchResult['templates'] : array(),
            'added' => 0
        );
    }

    ensureDirectoryExists(dirname($configPath));
    ensureDirectoryExists($backupDirPath);

    if (file_exists($configPath)) {
        @copy(
            $configPath,
            rtrim($backupDirPath, '/\\') . DIRECTORY_SEPARATOR . 'twilio_whatsapp_sender_before_template_sync_' . date('Ymd_His') . '.conf.bak'
        );
    }

    $keys = array_keys($config);
    sort($keys);

    $lines = array();

    foreach ($keys as $key) {
        $lines[] = $key . '=' . $config[$key];
    }

    if (@file_put_contents($configPath, implode(PHP_EOL, $lines) . PHP_EOL, LOCK_EX) === false) {
        return array(
            'ok' => false,
            'message' => 'Não foi possível salvar os modelos sincronizados no arquivo de configuração.',
            'templates' => isset($fetchResult['templates']) ? $fetchResult['templates'] : array(),
            'added' => 0
        );
    }

    if (file_exists($templateStatusCachePath)) {
        @unlink($templateStatusCachePath);
    }

    return array(
        'ok' => true,
        'message' => $added . ' modelo(s) novo(s) sincronizado(s) da Twilio.',
        'templates' => isset($fetchResult['templates']) ? $fetchResult['templates'] : array(),
        'added' => $added
    );
}

function handleLogoUpload($file, $uploadsDirPath)
{
    if (!is_array($file) || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return array('ok' => true, 'uploaded' => false, 'path' => '', 'message' => '');
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return array('ok' => false, 'uploaded' => false, 'path' => '', 'message' => 'Erro no envio do logo.');
    }

    if ((int)$file['size'] > 2 * 1024 * 1024) {
        return array('ok' => false, 'uploaded' => false, 'path' => '', 'message' => 'O logo precisa ter no máximo 2 MB.');
    }

    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

    if (!in_array($extension, array('png', 'jpg', 'jpeg', 'webp'), true) || @getimagesize($file['tmp_name']) === false) {
        return array('ok' => false, 'uploaded' => false, 'path' => '', 'message' => 'Formato de logo inválido.');
    }

    ensureDirectoryExists($uploadsDirPath);

    $filename = 'logo_' . date('Ymd_His') . '_' . mt_rand(1000, 9999) . '.' . $extension;
    $destination = rtrim($uploadsDirPath, '/\\') . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        return array('ok' => false, 'uploaded' => false, 'path' => '', 'message' => 'Não foi possível salvar o logo.');
    }

    return array(
        'ok' => true,
        'uploaded' => true,
        'path' => 'uploads/' . $filename,
        'message' => 'Logo enviado com sucesso.'
    );
}

function normalizeWhatsappNumber($number)
{
    $number = trim((string)$number);

    if (strpos($number, 'whatsapp:') === 0) {
        return $number;
    }

    $number = preg_replace('/[^0-9+]/', '', $number);

    if ($number !== '' && substr($number, 0, 1) !== '+') {
        $number = '+' . $number;
    }

    return 'whatsapp:' . $number;
}

function displayWhatsappNumber($number)
{
    return str_replace('whatsapp:', '', trim((string)$number));
}

function extractNumbersFromText($text)
{
    $lines = preg_split('/\r\n|\r|\n/', (string)$text);
    $numbers = array();

    foreach ($lines as $line) {
        $line = trim((string)$line);

        if ($line !== '') {
            $numbers[] = $line;
        }
    }

    return array_values(array_unique($numbers));
}

function appendHistoryCsv($path, $row)
{
    zq_save_message_history_to_db((array)$row);

    ensureDirectoryExists(dirname($path));

    $isNew = !file_exists($path) || filesize($path) === 0;
    $handle = fopen($path, 'a');

    if (!$handle) {
        return false;
    }

    if ($isNew) {
        fputcsv($handle, array('timestamp', 'template_key', 'template_sid', 'number', 'status', 'detail'));
    }

    fputcsv($handle, $row);
    fclose($handle);

    return true;
}

function readCsvAssoc($path, $defaultHeader, $limit)
{
    if (!file_exists($path) || filesize($path) === 0) {
        return array();
    }

    $handle = fopen($path, 'r');

    if (!$handle) {
        return array();
    }

    $header = fgetcsv($handle);

    if (!is_array($header)) {
        $header = $defaultHeader;
        rewind($handle);
    }

    $rows = array();
    $csvLineNumber = 1;

    while (($data = fgetcsv($handle)) !== false) {
        $csvLineNumber++;

        $row = array();

        foreach ($header as $index => $key) {
            $row[$key] = isset($data[$index]) ? $data[$index] : '';
        }

        foreach ((array)$defaultHeader as $defaultKey) {
            if (!array_key_exists($defaultKey, $row)) {
                $row[$defaultKey] = '';
            }
        }

        $row['_row_hash'] = md5(json_encode($row));
        $row['_csv_line_number'] = $csvLineNumber;
        $rows[] = $row;
    }

    fclose($handle);

    $rows = array_reverse($rows);

    if ((int)$limit > 0) {
        $rows = array_slice($rows, 0, (int)$limit);
    }

    return $rows;
}

function readHistoryCsv($path, $limit)
{
    return readCsvAssoc($path, array('timestamp', 'template_key', 'template_sid', 'number', 'status', 'detail'), $limit);
}

function readLeadsCsv($path, $limit)
{
    return readCsvAssoc($path, array(), $limit);
}

function getDynamicLeadBaseColumns()
{
    return array('timestamp', 'from', 'profile_name', 'wa_id', 'interest');
}

function getDynamicLeadCsvHeader($questions)
{
    $header = getDynamicLeadBaseColumns();
    $used = array();

    foreach ($header as $column) {
        $used[$column] = true;
    }

    foreach ((array)$questions as $question) {
        if (empty($question['active'])) {
            continue;
        }

        $fieldKey = isset($question['field_key']) ? normalizeChatbotKey((string)$question['field_key'], 'campo') : '';

        if ($fieldKey === '' || isset($used[$fieldKey])) {
            continue;
        }

        $header[] = $fieldKey;
        $used[$fieldKey] = true;
    }

    return $header;
}

function getCsvHeader($path)
{
    if (!file_exists($path) || filesize($path) === 0) {
        return array();
    }

    $handle = fopen($path, 'r');

    if (!$handle) {
        return array();
    }

    $header = fgetcsv($handle);
    fclose($handle);

    return is_array($header) ? $header : array();
}

function resetLeadsCsvWithDynamicHeader($leadsCsvPath, $questions, $backupDirPath)
{
    ensureDirectoryExists(dirname($leadsCsvPath));
    ensureDirectoryExists($backupDirPath);

    $newHeader = getDynamicLeadCsvHeader($questions);
    $currentHeader = getCsvHeader($leadsCsvPath);

    if ($currentHeader === $newHeader) {
        return array('ok' => true, 'message' => 'Estrutura do CSV de leads já estava atualizada.');
    }

    if (file_exists($leadsCsvPath) && filesize($leadsCsvPath) > 0) {
        $backupPath = rtrim($backupDirPath, '/\\') . DIRECTORY_SEPARATOR . 'twilio_leads_before_structure_change_' . date('Ymd_His') . '.csv.bak';
        @copy($leadsCsvPath, $backupPath);
    }

    $handle = fopen($leadsCsvPath, 'w');

    if (!$handle) {
        return array('ok' => false, 'message' => 'Não foi possível recriar o CSV de leads com a nova estrutura.');
    }

    fputcsv($handle, $newHeader);
    fclose($handle);

    return array('ok' => true, 'message' => 'CSV de leads recriado com a nova estrutura. O CSV anterior foi salvo em backup.');
}

function deleteCsvRowByLineNumber($path, $lineNumber, $backupDirPath, $backupPrefix)
{
    $lineNumber = (int)$lineNumber;

    if ($lineNumber <= 1) {
        return array('ok' => false, 'message' => 'Linha inválida.');
    }

    if (!file_exists($path)) {
        return array('ok' => false, 'message' => 'Arquivo não encontrado.');
    }

    ensureDirectoryExists($backupDirPath);
    @copy($path, rtrim($backupDirPath, '/\\') . DIRECTORY_SEPARATOR . $backupPrefix . '_' . date('Ymd_His') . '.csv.bak');

    $input = fopen($path, 'r');

    if (!$input) {
        return array('ok' => false, 'message' => 'Não foi possível ler o CSV.');
    }

    $temporaryPath = $path . '.tmp_' . date('Ymd_His') . '_' . mt_rand(1000, 9999);
    $output = fopen($temporaryPath, 'w');

    if (!$output) {
        fclose($input);
        return array('ok' => false, 'message' => 'Não foi possível criar arquivo temporário.');
    }

    $currentLine = 0;
    $deleted = false;

    while (($data = fgetcsv($input)) !== false) {
        $currentLine++;

        if ($currentLine === $lineNumber) {
            $deleted = true;
            continue;
        }

        fputcsv($output, $data);
    }

    fclose($input);
    fclose($output);

    if (!$deleted) {
        @unlink($temporaryPath);
        return array('ok' => false, 'message' => 'Linha não encontrada.');
    }

    if (!@rename($temporaryPath, $path)) {
        @unlink($temporaryPath);
        return array('ok' => false, 'message' => 'Não foi possível atualizar o CSV.');
    }

    return array('ok' => true, 'message' => 'Registro apagado com sucesso.');
}

function deleteCsvRowByHash($path, $rowHash, $backupDirPath, $backupPrefix)
{
    if (!file_exists($path)) {
        return array('ok' => false, 'message' => 'Arquivo não encontrado.');
    }

    ensureDirectoryExists($backupDirPath);
    @copy($path, rtrim($backupDirPath, '/\\') . DIRECTORY_SEPARATOR . $backupPrefix . '_' . date('Ymd_His') . '.csv.bak');

    $handle = fopen($path, 'r');

    if (!$handle) {
        return array('ok' => false, 'message' => 'Não foi possível ler o CSV.');
    }

    $header = fgetcsv($handle);

    if (!is_array($header)) {
        fclose($handle);
        return array('ok' => false, 'message' => 'CSV inválido.');
    }

    $rows = array();
    $deleted = false;

    while (($data = fgetcsv($handle)) !== false) {
        $row = array();

        foreach ($header as $index => $key) {
            $row[$key] = isset($data[$index]) ? $data[$index] : '';
        }

        if (md5(json_encode($row)) === $rowHash && !$deleted) {
            $deleted = true;
            continue;
        }

        $rows[] = $data;
    }

    fclose($handle);

    if (!$deleted) {
        return array('ok' => false, 'message' => 'Registro não encontrado.');
    }

    $write = fopen($path, 'w');

    if (!$write) {
        return array('ok' => false, 'message' => 'Não foi possível atualizar o CSV.');
    }

    fputcsv($write, $header);

    foreach ($rows as $row) {
        fputcsv($write, $row);
    }

    fclose($write);

    return array('ok' => true, 'message' => 'Registro apagado com sucesso.');
}

function countSuccessResults($results)
{
    $count = 0;

    foreach ((array)$results as $result) {
        if (isset($result['status']) && $result['status'] === 'ok') {
            $count++;
        }
    }

    return $count;
}

function hasErrorMessages($messages)
{
    foreach ((array)$messages as $message) {
        if (isset($message['type']) && $message['type'] === 'error') {
            return true;
        }
    }

    return false;
}

function formatDateBr($timestamp)
{
    $time = strtotime((string)$timestamp);

    return $time === false ? (string)$timestamp : date('d/m/Y H:i:s', $time);
}

function formatShortDateBr($timestamp)
{
    $time = strtotime((string)$timestamp);

    return $time === false ? (string)$timestamp : date('d/m/Y H:i', $time);
}

function timestampForSort($timestamp)
{
    $time = strtotime((string)$timestamp);

    return $time === false ? 0 : $time;
}

function moneyForSort($value)
{
    $value = preg_replace('/[^0-9,.-]/', '', (string)$value);

    if (strpos($value, ',') !== false && strpos($value, '.') !== false) {
        $value = str_replace('.', '', $value);
        $value = str_replace(',', '.', $value);
    } elseif (strpos($value, ',') !== false) {
        $value = str_replace(',', '.', $value);
    }

    return (float)$value;
}

function displayStatusLabel($status)
{
    $status = strtolower(trim((string)$status));

    if ($status === 'ok') {
        return 'Enviado';
    }

    if ($status === 'erro' || $status === 'error') {
        return 'Erro';
    }

    return $status !== '' ? ucfirst($status) : '-';
}

function whatsappLeadLink($number)
{
    $digits = preg_replace('/[^0-9]/', '', str_replace('whatsapp:', '', (string)$number));

    return $digits !== '' ? 'https://wa.me/' . $digits : '';
}

function fetchTemplatePreview($contentSid, $accountSid, $authToken)
{
    if (!function_exists('curl_init')) {
        return array('ok' => false, 'message' => 'Extensão cURL não habilitada.');
    }

    $url = 'https://content.twilio.com/v1/Content/' . rawurlencode($contentSid);
    $ch = curl_init();

    curl_setopt_array($ch, array(
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD => $accountSid . ':' . $authToken,
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
        CURLOPT_TIMEOUT => 30
    ));

    $raw = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);

    curl_close($ch);

    if ($error) {
        return array('ok' => false, 'message' => 'Erro cURL: ' . $error);
    }

    $data = json_decode((string)$raw, true);

    if ($http < 200 || $http >= 300 || !is_array($data)) {
        return array(
            'ok' => false,
            'message' => is_array($data) && isset($data['message']) ? $data['message'] : 'Falha HTTP ' . $http
        );
    }

    $types = array();
    $body = '';
    $text = '';

    if (isset($data['types']) && is_array($data['types'])) {
        foreach ($data['types'] as $typeName => $typeData) {
            $types[] = $typeName;

            if (is_array($typeData)) {
                if ($body === '' && isset($typeData['body'])) {
                    $body = (string)$typeData['body'];
                }

                if ($text === '' && isset($typeData['text'])) {
                    $text = (string)$typeData['text'];
                }
            }
        }
    }

    return array(
        'ok' => true,
        'sid' => isset($data['sid']) ? $data['sid'] : $contentSid,
        'friendly_name' => isset($data['friendly_name']) ? $data['friendly_name'] : '-',
        'language' => isset($data['language']) ? $data['language'] : '-',
        'types' => $types,
        'whatsapp_body' => $body,
        'text' => $text,
        'variables' => isset($data['variables']) && is_array($data['variables']) ? $data['variables'] : array()
    );
}

function getTemplateStatusesWithCache($templates, $accountSid, $authToken, $cachePath, $ttl, $forceRefresh)
{
    if (!$forceRefresh && file_exists($cachePath) && (time() - filemtime($cachePath)) <= (int)$ttl) {
        $cached = json_decode((string)file_get_contents($cachePath), true);

        if (is_array($cached) && isset($cached['statuses'])) {
            return array(
                'statuses' => $cached['statuses'],
                'source' => 'cache',
                'updated_at_br' => isset($cached['updated_at_br']) ? $cached['updated_at_br'] : date('d/m/Y H:i:s', filemtime($cachePath))
            );
        }
    }

    $statuses = array();

    foreach ((array)$templates as $key => $template) {
        $preview = fetchTemplatePreview($template['sid'], $accountSid, $authToken);

        $statuses[$key] = array(
            'ok' => !empty($preview['ok']),
            'detail' => !empty($preview['ok']) ? 'Modelo consultado com sucesso.' : (isset($preview['message']) ? $preview['message'] : 'Erro ao consultar modelo.')
        );
    }

    ensureDirectoryExists(dirname($cachePath));

    $payload = array(
        'statuses' => $statuses,
        'updated_at_br' => date('d/m/Y H:i:s')
    );

    @file_put_contents($cachePath, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

    return array(
        'statuses' => $statuses,
        'source' => 'twilio',
        'updated_at_br' => $payload['updated_at_br']
    );
}

/*
|--------------------------------------------------------------------------
| Perguntas configuráveis do chatbot
|--------------------------------------------------------------------------
*/

function getChatbotValidationOptions()
{
    return array(
        'texto' => 'Texto livre',
        'nome' => 'Nome completo',
        'email' => 'E-mail',
        'destino' => 'Destino / interesse',
        'viajantes' => 'Quantidade de pessoas',
        'origem' => 'Cidade / origem',
        'investimento' => 'Investimento / orçamento',
        'numero' => 'Número',
        'telefone' => 'Telefone'
    );
}

function getChatbotCoreFieldMap()
{
    return array(
        'nome_completo' => array('csv' => 'full_name', 'summary' => 'Nome'),
        'email' => array('csv' => 'email', 'summary' => 'E-mail'),
        'destino' => array('csv' => 'destination', 'summary' => 'Destino'),
        'quantos_viajantes' => array('csv' => 'travelers', 'summary' => 'Viajantes'),
        'cidade_origem' => array('csv' => 'origin_city', 'summary' => 'Origem'),
        'investimento_aproximado' => array('csv' => 'budget', 'summary' => 'Investimento aproximado')
    );
}

function getDefaultChatbotQuestions()
{
    return array(
        array('id' => 'nome', 'field_key' => 'nome_completo', 'label' => 'Nome completo', 'question' => 'Para começar, me informe seu nome completo.', 'validation' => 'nome', 'required' => true, 'active' => true, 'order' => 10, 'is_core' => true),
        array('id' => 'email', 'field_key' => 'email', 'label' => 'E-mail', 'question' => 'Agora me informe seu melhor e-mail.', 'validation' => 'email', 'required' => true, 'active' => true, 'order' => 20, 'is_core' => true),
        array('id' => 'destino', 'field_key' => 'destino', 'label' => 'Destino desejado', 'question' => 'Qual é o destino desejado?', 'validation' => 'destino', 'required' => true, 'active' => true, 'order' => 30, 'is_core' => true),
        array('id' => 'viajantes', 'field_key' => 'quantos_viajantes', 'label' => 'Quantidade de viajantes', 'question' => 'Quantas pessoas irão?', 'validation' => 'viajantes', 'required' => true, 'active' => true, 'order' => 40, 'is_core' => true),
        array('id' => 'origem', 'field_key' => 'cidade_origem', 'label' => 'Cidade de origem', 'question' => 'Qual é a cidade de origem?', 'validation' => 'origem', 'required' => true, 'active' => true, 'order' => 50, 'is_core' => true),
        array('id' => 'investimento', 'field_key' => 'investimento_aproximado', 'label' => 'Investimento previsto', 'question' => 'Qual é o valor aproximado de investimento que você pretende?', 'validation' => 'investimento', 'required' => true, 'active' => true, 'order' => 60, 'is_core' => true)
    );
}

function getDefaultChatbotQuestionTemplates()
{
    return array(
        'agencia_viagens' => array('label' => 'Agência de viagens', 'questions' => getDefaultChatbotQuestions()),
        'imobiliaria' => array('label' => 'Imobiliária', 'questions' => array(
            array('id' => 'nome', 'field_key' => 'nome_completo', 'label' => 'Nome completo', 'question' => 'Para começar, qual é seu nome completo?', 'validation' => 'nome', 'required' => true, 'active' => true, 'order' => 10, 'is_core' => true),
            array('id' => 'email', 'field_key' => 'email', 'label' => 'E-mail', 'question' => 'Qual é seu melhor e-mail?', 'validation' => 'email', 'required' => true, 'active' => true, 'order' => 20, 'is_core' => true),
            array('id' => 'cidade_interesse', 'field_key' => 'cidade_interesse', 'label' => 'Cidade de interesse', 'question' => 'Em qual cidade você procura o imóvel?', 'validation' => 'texto', 'required' => true, 'active' => true, 'order' => 30, 'is_core' => false),
            array('id' => 'tipo_imovel', 'field_key' => 'tipo_imovel', 'label' => 'Tipo de imóvel', 'question' => 'Qual tipo de imóvel você procura?', 'validation' => 'texto', 'required' => true, 'active' => true, 'order' => 40, 'is_core' => false),
            array('id' => 'investimento', 'field_key' => 'investimento_aproximado', 'label' => 'Faixa de investimento', 'question' => 'Qual é a faixa de investimento prevista?', 'validation' => 'investimento', 'required' => true, 'active' => true, 'order' => 50, 'is_core' => true),
            array('id' => 'prazo', 'field_key' => 'prazo_compra_locacao', 'label' => 'Prazo', 'question' => 'Qual é o prazo desejado para compra ou locação?', 'validation' => 'texto', 'required' => false, 'active' => true, 'order' => 60, 'is_core' => false)
        )),
        'clinica' => array('label' => 'Clínica', 'questions' => array(
            array('id' => 'nome', 'field_key' => 'nome_completo', 'label' => 'Nome completo', 'question' => 'Para começar, qual é seu nome completo?', 'validation' => 'nome', 'required' => true, 'active' => true, 'order' => 10, 'is_core' => true),
            array('id' => 'email', 'field_key' => 'email', 'label' => 'E-mail', 'question' => 'Qual é seu melhor e-mail?', 'validation' => 'email', 'required' => true, 'active' => true, 'order' => 20, 'is_core' => true),
            array('id' => 'especialidade', 'field_key' => 'especialidade_desejada', 'label' => 'Especialidade desejada', 'question' => 'Qual especialidade ou atendimento você procura?', 'validation' => 'texto', 'required' => true, 'active' => true, 'order' => 30, 'is_core' => false),
            array('id' => 'convenio', 'field_key' => 'convenio', 'label' => 'Convênio', 'question' => 'Você possui convênio? Se sim, qual?', 'validation' => 'texto', 'required' => false, 'active' => true, 'order' => 40, 'is_core' => false),
            array('id' => 'horario', 'field_key' => 'preferencia_horario', 'label' => 'Preferência de horário', 'question' => 'Qual é sua preferência de horário para atendimento?', 'validation' => 'texto', 'required' => false, 'active' => true, 'order' => 50, 'is_core' => false),
            array('id' => 'urgencia', 'field_key' => 'urgencia_atendimento', 'label' => 'Urgência', 'question' => 'Esse atendimento é urgente?', 'validation' => 'texto', 'required' => false, 'active' => true, 'order' => 60, 'is_core' => false)
        )),
        'consultoria' => array('label' => 'Consultoria', 'questions' => array(
            array('id' => 'nome', 'field_key' => 'nome_completo', 'label' => 'Nome completo', 'question' => 'Para começar, qual é seu nome completo?', 'validation' => 'nome', 'required' => true, 'active' => true, 'order' => 10, 'is_core' => true),
            array('id' => 'email', 'field_key' => 'email', 'label' => 'E-mail corporativo', 'question' => 'Qual é seu melhor e-mail corporativo?', 'validation' => 'email', 'required' => true, 'active' => true, 'order' => 20, 'is_core' => true),
            array('id' => 'empresa', 'field_key' => 'nome_empresa', 'label' => 'Empresa', 'question' => 'Qual é o nome da empresa?', 'validation' => 'texto', 'required' => true, 'active' => true, 'order' => 30, 'is_core' => false),
            array('id' => 'desafio', 'field_key' => 'principal_desafio', 'label' => 'Principal desafio', 'question' => 'Qual é o principal desafio que você quer resolver?', 'validation' => 'texto', 'required' => true, 'active' => true, 'order' => 40, 'is_core' => false),
            array('id' => 'tamanho_empresa', 'field_key' => 'tamanho_empresa', 'label' => 'Tamanho da empresa', 'question' => 'Qual é o tamanho aproximado da empresa?', 'validation' => 'texto', 'required' => false, 'active' => true, 'order' => 50, 'is_core' => false),
            array('id' => 'horario_contato', 'field_key' => 'melhor_horario_contato', 'label' => 'Melhor horário', 'question' => 'Qual é o melhor horário para contato?', 'validation' => 'texto', 'required' => false, 'active' => true, 'order' => 60, 'is_core' => false)
        ))
    );
}

function normalizeChatbotKey($value, $fallbackPrefix = 'campo')
{
    $value = normalizeTextBasic((string)$value);
    $value = strtolower($value);
    $value = preg_replace('/[^a-z0-9]+/', '_', $value);
    $value = trim($value, '_');

    if ($value === '') {
        $value = $fallbackPrefix . '_' . date('His') . '_' . mt_rand(100, 999);
    }

    return $value;
}

function normalizeChatbotQuestions($questions)
{
    $validationOptions = getChatbotValidationOptions();
    $coreMap = getChatbotCoreFieldMap();
    $normalized = array();
    $usedIds = array();
    $usedFields = array();

    if (!is_array($questions)) {
        $questions = getDefaultChatbotQuestions();
    }

    foreach ($questions as $index => $question) {
        if (!is_array($question)) {
            continue;
        }

        $legacyKey = isset($question['key']) ? (string)$question['key'] : '';
        $id = isset($question['id']) ? (string)$question['id'] : $legacyKey;
        $fieldKey = isset($question['field_key']) ? (string)$question['field_key'] : (isset($question['data_key']) ? (string)$question['data_key'] : $id);
        $label = isset($question['label']) ? trim((string)$question['label']) : '';
        $questionText = isset($question['question']) ? trim((string)$question['question']) : '';
        $validation = isset($question['validation']) ? (string)$question['validation'] : 'texto';
        $order = isset($question['order']) ? (int)$question['order'] : (($index + 1) * 10);

        $id = normalizeChatbotKey($id, 'pergunta');
        $fieldKey = normalizeChatbotKey($fieldKey, $id);

        if (isset($usedIds[$id])) {
            $id .= '_' . ($index + 1);
        }

        if (isset($usedFields[$fieldKey])) {
            $fieldKey .= '_' . ($index + 1);
        }

        if ($label === '') {
            $label = ucwords(str_replace('_', ' ', $fieldKey));
        }

        if ($questionText === '') {
            $questionText = 'Informe ' . strtolower($label) . '.';
        }

        if (!isset($validationOptions[$validation])) {
            $validation = 'texto';
        }

        $active = array_key_exists('active', $question)
            ? filter_var($question['active'], FILTER_VALIDATE_BOOLEAN)
            : (array_key_exists('enabled', $question) ? filter_var($question['enabled'], FILTER_VALIDATE_BOOLEAN) : true);

        $required = array_key_exists('required', $question)
            ? filter_var($question['required'], FILTER_VALIDATE_BOOLEAN)
            : true;

        $isCore = array_key_exists('is_core', $question)
            ? filter_var($question['is_core'], FILTER_VALIDATE_BOOLEAN)
            : isset($coreMap[$fieldKey]);

        $normalized[] = array(
            'id' => $id,
            'field_key' => $fieldKey,
            'label' => $label,
            'question' => $questionText,
            'validation' => $validation,
            'required' => $required,
            'active' => $active,
            'order' => $order > 0 ? $order : (($index + 1) * 10),
            'is_core' => $isCore
        );

        $usedIds[$id] = true;
        $usedFields[$fieldKey] = true;
    }

    usort($normalized, function ($a, $b) {
        $orderA = isset($a['order']) ? (int)$a['order'] : 0;
        $orderB = isset($b['order']) ? (int)$b['order'] : 0;
        if ($orderA === $orderB) {
            return strcmp((string)$a['id'], (string)$b['id']);
        }
        return $orderA - $orderB;
    });

    $activeCount = 0;
    foreach ($normalized as $question) {
        if (!empty($question['active'])) {
            $activeCount++;
        }
    }

    if ($activeCount === 0 && !empty($normalized)) {
        $normalized[0]['active'] = true;
    }

    return !empty($normalized) ? $normalized : getDefaultChatbotQuestions();
}

function loadChatbotQuestions($questionsPath)
{
    if (!file_exists($questionsPath)) {
        $questions = getDefaultChatbotQuestions();
        saveChatbotQuestions($questionsPath, $questions);
        return $questions;
    }
    $json = file_get_contents($questionsPath);
    $data = json_decode((string)$json, true);
    return normalizeChatbotQuestions($data);
}

function saveChatbotQuestions($questionsPath, $questions)
{
    ensureDirectoryExists(dirname($questionsPath));
    $normalized = normalizeChatbotQuestions($questions);
    $json = json_encode($normalized, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return array('ok' => false, 'message' => 'Não foi possível gerar o JSON das perguntas do chatbot.');
    }
    if (@file_put_contents($questionsPath, $json . PHP_EOL, LOCK_EX) === false) {
        return array('ok' => false, 'message' => 'Não foi possível salvar as perguntas do chatbot.');
    }
    return array('ok' => true, 'message' => 'Perguntas do chatbot salvas com sucesso.');
}

function getDefaultChatbotFlows()
{
    $defaultQuestions = getDefaultChatbotQuestions();

    return array(
        array(
            'id' => 'grupos_com_guia',
            'label' => 'Grupos Com Guia',
            'aliases' => '1, grupos com guia, grupo com guia, grupos, grupo',
            'action' => 'link',
            'active' => true,
            'order' => 10,
            'intro' => '',
            'response' => "Perfeito!\n\nPara grupos com guia, acesse diretamente:\nhttps://macaritravelgrupos.com.br",
            'url' => 'https://macaritravelgrupos.com.br',
            'final_message' => '',
            'show_attendant_link' => true,
            'questions' => array()
        ),
        array(
            'id' => 'pacotes_personalizados',
            'label' => 'Pacotes Personalizados',
            'aliases' => '2, pacotes personalizados, pacote personalizado, pacotes',
            'action' => 'qualify',
            'active' => true,
            'order' => 20,
            'intro' => "Ótimo!\n\nVocê escolheu *Pacotes Personalizados*.",
            'response' => '',
            'url' => '',
            'final_message' => '',
            'show_attendant_link' => true,
            'questions' => $defaultQuestions
        ),
        array(
            'id' => 'promocoes',
            'label' => 'Promoções',
            'aliases' => '3, promocoes, promoções, promocao, promoção',
            'action' => 'qualify',
            'active' => true,
            'order' => 30,
            'intro' => "Perfeito!\n\nVocê escolheu *Promoções*.",
            'response' => '',
            'url' => '',
            'final_message' => '',
            'show_attendant_link' => true,
            'questions' => $defaultQuestions
        ),
        array(
            'id' => 'hoteis',
            'label' => 'Hotéis',
            'aliases' => '4, hoteis, hotéis, hotel',
            'action' => 'link',
            'active' => true,
            'order' => 40,
            'intro' => '',
            'response' => "Ótimo!\n\nPara hotéis, acesse diretamente:\nhttps://reservas.macaritravel.com",
            'url' => 'https://reservas.macaritravel.com',
            'final_message' => '',
            'show_attendant_link' => true,
            'questions' => array()
        ),
        array(
            'id' => 'seguro_viagem',
            'label' => 'Seguro Viagem',
            'aliases' => '5, seguro viagem, seguro de viagem, seguro',
            'action' => 'link',
            'active' => true,
            'order' => 50,
            'intro' => '',
            'response' => "Claro!\n\nPara seguro viagem, acesse diretamente:\nhttps://reservas.macaritravel.com",
            'url' => 'https://reservas.macaritravel.com',
            'final_message' => '',
            'show_attendant_link' => true,
            'questions' => array()
        ),
        array(
            'id' => 'cruzeiros',
            'label' => 'Cruzeiros',
            'aliases' => '6, cruzeiros, cruzeiro',
            'action' => 'qualify',
            'active' => true,
            'order' => 60,
            'intro' => "Excelente!\n\nVocê escolheu *Cruzeiros*.",
            'response' => '',
            'url' => '',
            'final_message' => '',
            'show_attendant_link' => true,
            'questions' => $defaultQuestions
        ),
        array(
            'id' => 'ingressos',
            'label' => 'Ingressos',
            'aliases' => '7, ingressos, ingresso',
            'action' => 'link',
            'active' => true,
            'order' => 70,
            'intro' => '',
            'response' => "Perfeito!\n\nPara ingressos, acesse diretamente:\nhttps://reservas.macaritravel.com",
            'url' => 'https://reservas.macaritravel.com',
            'final_message' => '',
            'show_attendant_link' => true,
            'questions' => array()
        ),
        array(
            'id' => 'passagens_de_trem',
            'label' => 'Passagens de Trem',
            'aliases' => '8, passagens de trem, passagem de trem, trem, trens',
            'action' => 'qualify',
            'active' => true,
            'order' => 80,
            'intro' => "Ótimo!\n\nVocê escolheu *Passagens de Trem*.",
            'response' => '',
            'url' => '',
            'final_message' => '',
            'show_attendant_link' => true,
            'questions' => $defaultQuestions
        ),
        array(
            'id' => 'falar_com_atendente',
            'label' => 'Falar com atendente',
            'aliases' => '9, falar com atendente, atendente, atendimento, humano, consultor',
            'action' => 'attendant',
            'active' => true,
            'order' => 90,
            'intro' => '',
            'response' => '',
            'url' => '',
            'final_message' => '',
            'show_attendant_link' => true,
            'questions' => array()
        )
    );
}

function normalizeChatbotAliases($aliases)
{
    if (is_array($aliases)) {
        $parts = $aliases;
    } else {
        $parts = explode(',', (string)$aliases);
    }

    $normalized = array();

    foreach ($parts as $part) {
        $alias = trim((string)$part);
        if ($alias === '') {
            continue;
        }
        if (!in_array($alias, $normalized, true)) {
            $normalized[] = $alias;
        }
    }

    return $normalized;
}

function chatbotAliasesToText($aliases)
{
    return implode(', ', normalizeChatbotAliases($aliases));
}

function normalizeChatbotFlows($flows)
{
    if (!is_array($flows)) {
        $flows = getDefaultChatbotFlows();
    }

    $normalized = array();
    $usedIds = array();
    $allowedActions = array('qualify', 'link', 'message', 'attendant');

    foreach (array_values($flows) as $index => $flow) {
        if (!is_array($flow)) {
            continue;
        }

        $label = isset($flow['label']) ? trim((string)$flow['label']) : '';
        $id = isset($flow['id']) ? (string)$flow['id'] : $label;
        $id = normalizeChatbotKey($id, 'opcao');

        if (isset($usedIds[$id])) {
            $id .= '_' . ($index + 1);
        }

        if ($label === '') {
            $label = ucwords(str_replace('_', ' ', $id));
        }

        $action = isset($flow['action']) ? (string)$flow['action'] : 'qualify';
        if (!in_array($action, $allowedActions, true)) {
            $action = 'qualify';
        }

        $questions = isset($flow['questions']) && is_array($flow['questions']) ? $flow['questions'] : array();
        if ($action === 'qualify') {
            $questions = normalizeChatbotQuestions($questions);
        } else {
            $questions = array();
        }

        $aliases = normalizeChatbotAliases(isset($flow['aliases']) ? $flow['aliases'] : array());
        if (empty($aliases)) {
            $aliases = array((string)($index + 1), $label);
        }

        $normalized[] = array(
            'id' => $id,
            'label' => $label,
            'aliases' => $aliases,
            'action' => $action,
            'active' => array_key_exists('active', $flow) ? filter_var($flow['active'], FILTER_VALIDATE_BOOLEAN) : true,
            'order' => isset($flow['order']) && (int)$flow['order'] > 0 ? (int)$flow['order'] : (($index + 1) * 10),
            'intro' => isset($flow['intro']) ? trim((string)$flow['intro']) : '',
            'response' => isset($flow['response']) ? trim((string)$flow['response']) : '',
            'url' => isset($flow['url']) ? trim((string)$flow['url']) : '',
            'final_message' => isset($flow['final_message']) ? trim((string)$flow['final_message']) : '',
            'show_attendant_link' => array_key_exists('show_attendant_link', $flow) ? filter_var($flow['show_attendant_link'], FILTER_VALIDATE_BOOLEAN) : true,
            'questions' => $questions
        );

        $usedIds[$id] = true;
    }

    usort($normalized, function ($a, $b) {
        $orderA = isset($a['order']) ? (int)$a['order'] : 0;
        $orderB = isset($b['order']) ? (int)$b['order'] : 0;
        if ($orderA === $orderB) {
            return strcmp((string)$a['id'], (string)$b['id']);
        }
        return $orderA - $orderB;
    });

    return !empty($normalized) ? $normalized : getDefaultChatbotFlows();
}

function loadChatbotFlows($flowsPath, $legacyQuestions = array())
{
    if (!file_exists($flowsPath)) {
        $flows = getDefaultChatbotFlows();

        if (!empty($legacyQuestions)) {
            foreach ($flows as $index => $flow) {
                if (isset($flow['action']) && $flow['action'] === 'qualify') {
                    $flows[$index]['questions'] = $legacyQuestions;
                }
            }
        }

        saveChatbotFlows($flowsPath, $flows);
        return normalizeChatbotFlows($flows);
    }

    $json = file_get_contents($flowsPath);
    $data = json_decode((string)$json, true);
    return normalizeChatbotFlows($data);
}

function saveChatbotFlows($flowsPath, $flows)
{
    ensureDirectoryExists(dirname($flowsPath));
    $normalized = normalizeChatbotFlows($flows);
    $json = json_encode($normalized, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if ($json === false) {
        return array('ok' => false, 'message' => 'Não foi possível gerar o JSON dos fluxos do chatbot.');
    }

    if (@file_put_contents($flowsPath, $json . PHP_EOL, LOCK_EX) === false) {
        return array('ok' => false, 'message' => 'Não foi possível salvar os fluxos do chatbot.');
    }

    return array('ok' => true, 'message' => 'Fluxos do chatbot salvos com sucesso.');
}

function collectChatbotFlowQuestions($flows)
{
    $questions = array();
    $usedFields = array();

    foreach ((array)$flows as $flow) {
        if (!is_array($flow) || empty($flow['active']) || ($flow['action'] ?? '') !== 'qualify') {
            continue;
        }

        foreach (normalizeChatbotQuestions((array)($flow['questions'] ?? array())) as $question) {
            if (empty($question['active'])) {
                continue;
            }

            $fieldKey = isset($question['field_key']) ? normalizeChatbotKey((string)$question['field_key'], 'campo') : '';
            if ($fieldKey === '' || isset($usedFields[$fieldKey])) {
                continue;
            }

            $questions[] = $question;
            $usedFields[$fieldKey] = true;
        }
    }

    return !empty($questions) ? $questions : getDefaultChatbotQuestions();
}

function loadChatbotQuestionTemplates($templatesPath)
{
    if (!file_exists($templatesPath)) {
        saveChatbotQuestionTemplates($templatesPath, getDefaultChatbotQuestionTemplates());
    }
    $json = file_exists($templatesPath) ? file_get_contents($templatesPath) : '';
    $data = json_decode((string)$json, true);
    if (!is_array($data)) {
        $data = getDefaultChatbotQuestionTemplates();
    }
    foreach ($data as $templateKey => $template) {
        if (!isset($template['questions']) || !is_array($template['questions'])) {
            $data[$templateKey]['questions'] = array();
        }
        $data[$templateKey]['questions'] = normalizeChatbotQuestions($data[$templateKey]['questions']);
        if (!isset($data[$templateKey]['label']) || trim((string)$data[$templateKey]['label']) === '') {
            $data[$templateKey]['label'] = ucwords(str_replace('_', ' ', (string)$templateKey));
        }
    }
    return $data;
}

function saveChatbotQuestionTemplates($templatesPath, $templates)
{
    ensureDirectoryExists(dirname($templatesPath));
    $json = json_encode($templates, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return array('ok' => false, 'message' => 'Não foi possível gerar o JSON dos modelos do chatbot.');
    }
    if (@file_put_contents($templatesPath, $json . PHP_EOL, LOCK_EX) === false) {
        return array('ok' => false, 'message' => 'Não foi possível salvar os modelos do chatbot.');
    }
    return array('ok' => true, 'message' => 'Modelos do chatbot salvos com sucesso.');
}

function chatbotQuestionState($question)
{
    $id = isset($question['id']) ? (string)$question['id'] : (isset($question['key']) ? (string)$question['key'] : 'pergunta');
    return 'qualificando_' . normalizeChatbotKey($id, 'pergunta');
}


function getTwilioAccountBalanceWithCache($accountSid, $authToken, $cachePath, $ttl = 900)
{
    $accountSid = trim((string)$accountSid);
    $authToken = trim((string)$authToken);
    $ttl = (int)$ttl;

    if ($ttl <= 0) {
        $ttl = 900;
    }

    if ($accountSid === '' || $authToken === '') {
        return array(
            'ok' => false,
            'balance' => '',
            'currency' => '',
            'formatted' => 'Saldo Twilio indisponível',
            'message' => 'Credenciais Twilio não configuradas.',
            'source' => 'none'
        );
    }

    ensureDirectoryExists(dirname($cachePath));

    if (file_exists($cachePath) && (time() - filemtime($cachePath)) <= $ttl) {
        $cached = json_decode((string)file_get_contents($cachePath), true);

        if (is_array($cached) && isset($cached['ok']) && !empty($cached['ok'])) {
            return array(
                'ok' => true,
                'balance' => isset($cached['balance']) ? (string)$cached['balance'] : '',
                'currency' => isset($cached['currency']) ? (string)$cached['currency'] : '',
                'formatted' => isset($cached['formatted']) ? (string)$cached['formatted'] : 'Saldo Twilio indisponível',
                'message' => isset($cached['message']) ? (string)$cached['message'] : '',
                'source' => 'cache',
                'updated_at_br' => isset($cached['updated_at_br']) ? (string)$cached['updated_at_br'] : date('d/m/Y H:i:s', filemtime($cachePath))
            );
        }
    }

    if (!function_exists('curl_init')) {
        return array(
            'ok' => false,
            'balance' => '',
            'currency' => '',
            'formatted' => 'Saldo Twilio indisponível',
            'message' => 'Extensão cURL não habilitada.',
            'source' => 'error'
        );
    }

    $url = 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($accountSid) . '/Balance.json';
    $ch = curl_init();

    curl_setopt_array($ch, array(
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD => $accountSid . ':' . $authToken,
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
        CURLOPT_TIMEOUT => 15
    ));

    $raw = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);

    curl_close($ch);

    if ($error) {
        return array(
            'ok' => false,
            'balance' => '',
            'currency' => '',
            'formatted' => 'Saldo Twilio indisponível',
            'message' => 'Erro cURL: ' . $error,
            'source' => 'error'
        );
    }

    $data = json_decode((string)$raw, true);

    if ($http < 200 || $http >= 300 || !is_array($data)) {
        return array(
            'ok' => false,
            'balance' => '',
            'currency' => '',
            'formatted' => 'Saldo Twilio indisponível',
            'message' => is_array($data) && isset($data['message']) ? (string)$data['message'] : 'Falha HTTP ' . $http,
            'source' => 'error'
        );
    }

    $balance = isset($data['balance']) ? (string)$data['balance'] : '';
    $currency = isset($data['currency']) ? strtoupper((string)$data['currency']) : '';

    if ($balance === '') {
        return array(
            'ok' => false,
            'balance' => '',
            'currency' => $currency,
            'formatted' => 'Saldo Twilio indisponível',
            'message' => 'Resposta sem saldo.',
            'source' => 'twilio'
        );
    }

    $numericBalance = is_numeric($balance) ? (float)$balance : null;
    $formattedBalance = $numericBalance === null
        ? trim($currency . ' ' . $balance)
        : trim($currency . ' ' . number_format($numericBalance, 2, ',', '.'));

    $payload = array(
        'ok' => true,
        'balance' => $balance,
        'currency' => $currency,
        'formatted' => $formattedBalance,
        'message' => 'Saldo consultado com sucesso.',
        'updated_at_br' => date('d/m/Y H:i:s')
    );

    @file_put_contents($cachePath, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);

    return array(
        'ok' => true,
        'balance' => $balance,
        'currency' => $currency,
        'formatted' => $formattedBalance,
        'message' => 'Saldo consultado com sucesso.',
        'source' => 'twilio',
        'updated_at_br' => $payload['updated_at_br']
    );
}

/*
|--------------------------------------------------------------------------
| Agendamentos de mensagens
|--------------------------------------------------------------------------
*/

function getDefaultScheduledMessages()
{
    return array();
}

function normalizeScheduleDateValue($value)
{
    $value = trim((string)$value);

    if ($value === '') {
        return '';
    }

    $time = strtotime($value);

    return $time === false ? '' : date('Y-m-d H:i:s', $time);
}

function normalizeRepeatFrequency($value)
{
    $value = strtolower(trim((string)$value));

    return in_array($value, array('daily', 'weekly', 'monthly'), true) ? $value : 'daily';
}

function normalizeRepeatUntilType($value)
{
    $value = strtolower(trim((string)$value));

    return in_array($value, array('never', 'after_count', 'until_date'), true) ? $value : 'never';
}

function normalizeScheduledMessage($item)
{
    $now = date('Y-m-d H:i:s');
    $status = isset($item['status']) ? (string)$item['status'] : 'active';
    $allowedStatuses = array('active', 'paused', 'sent', 'partial', 'failed', 'cancelled', 'processing', 'completed');

    if (!in_array($status, $allowedStatuses, true)) {
        $status = 'active';
    }

    $numbers = array();

    if (isset($item['numbers']) && is_array($item['numbers'])) {
        foreach ($item['numbers'] as $number) {
            $number = trim((string)$number);
            if ($number !== '') {
                $numbers[] = $number;
            }
        }
    }

    $numbers = array_values(array_unique($numbers));

    $repeatEnabled = !empty($item['repeat_enabled']);
    $repeatInterval = isset($item['repeat_interval']) ? (int)$item['repeat_interval'] : 1;

    if ($repeatInterval < 1) {
        $repeatInterval = 1;
    }

    if ($repeatInterval > 365) {
        $repeatInterval = 365;
    }

    $scheduledAt = normalizeScheduleDateValue(isset($item['scheduled_at']) ? $item['scheduled_at'] : $now);

    if ($scheduledAt === '') {
        $scheduledAt = $now;
    }

    $nextRunAt = normalizeScheduleDateValue(isset($item['next_run_at']) ? $item['next_run_at'] : '');

    if ($nextRunAt === '') {
        $nextRunAt = $scheduledAt;
    }

    $repeatUntilDate = normalizeScheduleDateValue(isset($item['repeat_until_date']) ? $item['repeat_until_date'] : '');

    return array(
        'id' => isset($item['id']) && trim((string)$item['id']) !== '' ? trim((string)$item['id']) : 'sch_' . date('Ymd_His') . '_' . mt_rand(1000, 9999),
        'template_key' => isset($item['template_key']) ? trim((string)$item['template_key']) : '',
        'template_sid' => isset($item['template_sid']) ? trim((string)$item['template_sid']) : '',
        'numbers' => $numbers,
        'scheduled_at' => $scheduledAt,
        'next_run_at' => $nextRunAt,
        'status' => $status,
        'note' => isset($item['note']) ? trim((string)$item['note']) : '',
        'created_by' => isset($item['created_by']) ? trim((string)$item['created_by']) : '',
        'created_at' => isset($item['created_at']) ? trim((string)$item['created_at']) : $now,
        'updated_at' => isset($item['updated_at']) ? trim((string)$item['updated_at']) : $now,
        'sent_at' => isset($item['sent_at']) ? $item['sent_at'] : null,
        'results' => isset($item['results']) && is_array($item['results']) ? $item['results'] : array(),
        'last_error' => isset($item['last_error']) ? trim((string)$item['last_error']) : '',
        'first_send_mode' => isset($item['first_send_mode']) ? trim((string)$item['first_send_mode']) : 'scheduled',
        'repeat_enabled' => $repeatEnabled,
        'repeat_frequency' => normalizeRepeatFrequency(isset($item['repeat_frequency']) ? $item['repeat_frequency'] : 'daily'),
        'repeat_interval' => $repeatInterval,
        'repeat_until_type' => normalizeRepeatUntilType(isset($item['repeat_until_type']) ? $item['repeat_until_type'] : 'never'),
        'repeat_until_date' => $repeatUntilDate,
        'repeat_max_runs' => isset($item['repeat_max_runs']) ? max(0, (int)$item['repeat_max_runs']) : 0,
        'repeat_run_count' => isset($item['repeat_run_count']) ? max(0, (int)$item['repeat_run_count']) : 0,
        'last_run_at' => isset($item['last_run_at']) ? $item['last_run_at'] : null
    );
}

function loadScheduledMessages($scheduledPath)
{
    ensureDirectoryExists(dirname($scheduledPath));

    if (!file_exists($scheduledPath) || filesize($scheduledPath) === 0) {
        return getDefaultScheduledMessages();
    }

    $raw = file_get_contents($scheduledPath);
    $items = json_decode((string)$raw, true);

    if (!is_array($items)) {
        return getDefaultScheduledMessages();
    }

    $normalized = array();

    foreach ($items as $item) {
        if (is_array($item)) {
            $normalized[] = normalizeScheduledMessage($item);
        }
    }

    usort($normalized, function ($a, $b) {
        $timeA = strtotime(isset($a['next_run_at']) ? $a['next_run_at'] : (isset($a['scheduled_at']) ? $a['scheduled_at'] : '')) ?: 0;
        $timeB = strtotime(isset($b['next_run_at']) ? $b['next_run_at'] : (isset($b['scheduled_at']) ? $b['scheduled_at'] : '')) ?: 0;

        if ($timeA === $timeB) {
            return strcmp((string)(isset($b['created_at']) ? $b['created_at'] : ''), (string)(isset($a['created_at']) ? $a['created_at'] : ''));
        }

        return $timeA - $timeB;
    });

    return $normalized;
}

function saveScheduledMessages($scheduledPath, $scheduledMessages)
{
    ensureDirectoryExists(dirname($scheduledPath));

    $normalized = array();

    foreach ((array)$scheduledMessages as $item) {
        if (is_array($item)) {
            $normalized[] = normalizeScheduledMessage($item);
        }
    }

    $payload = json_encode($normalized, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if (@file_put_contents($scheduledPath, $payload . PHP_EOL, LOCK_EX) === false) {
        return array('ok' => false, 'message' => 'Não foi possível salvar os agendamentos.');
    }

    return array('ok' => true, 'message' => 'Agendamentos salvos com sucesso.');
}

function normalizeScheduledNumbers($numbersText)
{
    $numbersText = (string)$numbersText;
    $parts = preg_split('/[\r\n,;]+/', $numbersText);
    $numbers = array();

    foreach ((array)$parts as $part) {
        $number = trim((string)$part);

        if ($number === '') {
            continue;
        }

        $number = preg_replace('/[^0-9+]/', '', $number);

        if ($number !== '' && substr($number, 0, 1) !== '+') {
            $number = '+' . $number;
        }

        if ($number !== '' && strlen(preg_replace('/[^0-9]/', '', $number)) >= 10) {
            $numbers[] = $number;
        }
    }

    return array_values(array_unique($numbers));
}

function buildScheduledDateTime($date, $time)
{
    $date = trim((string)$date);
    $time = trim((string)$time);

    if ($date === '' || $time === '') {
        return '';
    }

    $candidate = $date . ' ' . $time . ':00';
    $timestamp = strtotime($candidate);

    if ($timestamp === false) {
        return '';
    }

    return date('Y-m-d H:i:s', $timestamp);
}

function buildScheduledRepeatData($data)
{
    $repeatEnabled = isset($data['repeat_enabled']) && (string)$data['repeat_enabled'] === '1';
    $repeatFrequency = normalizeRepeatFrequency(isset($data['repeat_frequency']) ? $data['repeat_frequency'] : 'daily');
    $repeatInterval = isset($data['repeat_interval']) ? (int)$data['repeat_interval'] : 1;

    if ($repeatInterval < 1) {
        $repeatInterval = 1;
    }

    if ($repeatInterval > 365) {
        $repeatInterval = 365;
    }

    $repeatUntilType = normalizeRepeatUntilType(isset($data['repeat_until_type']) ? $data['repeat_until_type'] : 'never');
    $repeatUntilDate = '';

    if ($repeatUntilType === 'until_date') {
        $repeatUntilDateRaw = isset($data['repeat_until_date']) ? trim((string)$data['repeat_until_date']) : '';

        if ($repeatUntilDateRaw === '') {
            return array('ok' => false, 'message' => 'Informe a data final da repetição.');
        }

        $repeatUntilDate = buildScheduledDateTime($repeatUntilDateRaw, '23:59');

        if ($repeatUntilDate === '') {
            return array('ok' => false, 'message' => 'Data final da repetição inválida.');
        }
    }

    $repeatMaxRuns = 0;

    if ($repeatUntilType === 'after_count') {
        $repeatMaxRuns = isset($data['repeat_max_runs']) ? (int)$data['repeat_max_runs'] : 0;

        if ($repeatMaxRuns < 1) {
            return array('ok' => false, 'message' => 'Informe a quantidade máxima de envios da repetição.');
        }

        if ($repeatMaxRuns > 1000) {
            return array('ok' => false, 'message' => 'A quantidade máxima de envios da repetição deve ser menor ou igual a 1000.');
        }
    }

    return array(
        'ok' => true,
        'repeat_enabled' => $repeatEnabled,
        'repeat_frequency' => $repeatFrequency,
        'repeat_interval' => $repeatInterval,
        'repeat_until_type' => $repeatUntilType,
        'repeat_until_date' => $repeatUntilDate,
        'repeat_max_runs' => $repeatMaxRuns
    );
}

function calculateNextScheduledRun($fromDateTime, $frequency, $interval)
{
    $timestamp = strtotime((string)$fromDateTime);

    if ($timestamp === false) {
        $timestamp = time();
    }

    $interval = max(1, (int)$interval);
    $frequency = normalizeRepeatFrequency($frequency);

    if ($frequency === 'weekly') {
        return date('Y-m-d H:i:s', strtotime('+' . $interval . ' week', $timestamp));
    }

    if ($frequency === 'monthly') {
        return date('Y-m-d H:i:s', strtotime('+' . $interval . ' month', $timestamp));
    }

    return date('Y-m-d H:i:s', strtotime('+' . $interval . ' day', $timestamp));
}

function shouldCompleteScheduledRepeat($item, $nextRunAt = '')
{
    $item = normalizeScheduledMessage($item);

    if (empty($item['repeat_enabled'])) {
        return true;
    }

    if ($item['repeat_until_type'] === 'after_count' && (int)$item['repeat_max_runs'] > 0 && (int)$item['repeat_run_count'] >= (int)$item['repeat_max_runs']) {
        return true;
    }

    if ($item['repeat_until_type'] === 'until_date' && trim((string)$item['repeat_until_date']) !== '') {
        $limitTime = strtotime((string)$item['repeat_until_date']);
        $nextTime = strtotime((string)$nextRunAt);

        if ($limitTime !== false && $nextTime !== false && $nextTime > $limitTime) {
            return true;
        }
    }

    return false;
}

function createScheduledMessage($scheduledPath, $data, $templates, $createdBy)
{
    $templateKey = isset($data['template_key']) ? trim((string)$data['template_key']) : '';

    if ($templateKey === '' || !isset($templates[$templateKey])) {
        return array('ok' => false, 'message' => 'Selecione um modelo válido para o agendamento.');
    }

    $scheduledAt = buildScheduledDateTime(isset($data['scheduled_date']) ? $data['scheduled_date'] : '', isset($data['scheduled_time']) ? $data['scheduled_time'] : '');

    if ($scheduledAt === '') {
        return array('ok' => false, 'message' => 'Informe data e hora válidas para o agendamento.');
    }

    if (strtotime($scheduledAt) === false) {
        return array('ok' => false, 'message' => 'Data e hora do agendamento inválidas.');
    }

    $numbers = normalizeScheduledNumbers(isset($data['numbers_text']) ? $data['numbers_text'] : '');

    if (empty($numbers)) {
        return array('ok' => false, 'message' => 'Informe pelo menos um número válido para o agendamento.');
    }

    $repeatData = buildScheduledRepeatData($data);

    if (empty($repeatData['ok'])) {
        return $repeatData;
    }

    $status = isset($data['status']) && $data['status'] === 'paused' ? 'paused' : 'active';
    $now = date('Y-m-d H:i:s');
    $messages = loadScheduledMessages($scheduledPath);

    $messages[] = normalizeScheduledMessage(array(
        'id' => 'sch_' . date('Ymd_His') . '_' . mt_rand(1000, 9999),
        'template_key' => $templateKey,
        'template_sid' => $templates[$templateKey]['sid'],
        'numbers' => $numbers,
        'scheduled_at' => $scheduledAt,
        'next_run_at' => $scheduledAt,
        'status' => $status,
        'note' => isset($data['note']) ? trim((string)$data['note']) : '',
        'created_by' => (string)$createdBy,
        'created_at' => $now,
        'updated_at' => $now,
        'sent_at' => null,
        'results' => array(),
        'first_send_mode' => isset($data['first_send_mode']) ? trim((string)$data['first_send_mode']) : 'scheduled',
        'repeat_enabled' => !empty($repeatData['repeat_enabled']),
        'repeat_frequency' => $repeatData['repeat_frequency'],
        'repeat_interval' => $repeatData['repeat_interval'],
        'repeat_until_type' => $repeatData['repeat_until_type'],
        'repeat_until_date' => $repeatData['repeat_until_date'],
        'repeat_max_runs' => $repeatData['repeat_max_runs'],
        'repeat_run_count' => isset($data['repeat_run_count']) ? max(0, (int)$data['repeat_run_count']) : 0,
        'last_run_at' => isset($data['last_run_at']) ? $data['last_run_at'] : null
    ));

    $save = saveScheduledMessages($scheduledPath, $messages);

    if (!$save['ok']) {
        return $save;
    }

    return array('ok' => true, 'message' => !empty($repeatData['repeat_enabled']) ? 'Agendamento recorrente criado com sucesso.' : 'Agendamento criado com sucesso.');
}

function updateScheduledMessage($scheduledPath, $scheduleId, $data, $templates)
{
    $scheduleId = trim((string)$scheduleId);
    $messages = loadScheduledMessages($scheduledPath);
    $found = false;

    foreach ($messages as $index => $item) {
        if ((string)$item['id'] !== $scheduleId) {
            continue;
        }

        $found = true;

        if (in_array($item['status'], array('sent', 'partial', 'completed'), true)) {
            return array('ok' => false, 'message' => 'Agendamentos já finalizados não podem ser editados.');
        }

        $templateKey = isset($data['template_key']) ? trim((string)$data['template_key']) : '';

        if ($templateKey === '' || !isset($templates[$templateKey])) {
            return array('ok' => false, 'message' => 'Selecione um modelo válido para o agendamento.');
        }

        $scheduledAt = buildScheduledDateTime(isset($data['scheduled_date']) ? $data['scheduled_date'] : '', isset($data['scheduled_time']) ? $data['scheduled_time'] : '');

        if ($scheduledAt === '') {
            return array('ok' => false, 'message' => 'Informe data e hora válidas para o agendamento.');
        }

        $numbers = normalizeScheduledNumbers(isset($data['numbers_text']) ? $data['numbers_text'] : '');

        if (empty($numbers)) {
            return array('ok' => false, 'message' => 'Informe pelo menos um número válido para o agendamento.');
        }

        $repeatData = buildScheduledRepeatData($data);

        if (empty($repeatData['ok'])) {
            return $repeatData;
        }

        $status = isset($data['status']) && $data['status'] === 'paused' ? 'paused' : 'active';

        $messages[$index]['template_key'] = $templateKey;
        $messages[$index]['template_sid'] = $templates[$templateKey]['sid'];
        $messages[$index]['numbers'] = $numbers;
        $messages[$index]['scheduled_at'] = $scheduledAt;
        $messages[$index]['next_run_at'] = $scheduledAt;
        $messages[$index]['status'] = $status;
        $messages[$index]['note'] = isset($data['note']) ? trim((string)$data['note']) : '';
        $messages[$index]['updated_at'] = date('Y-m-d H:i:s');
        $messages[$index]['last_error'] = '';
        $messages[$index]['repeat_enabled'] = !empty($repeatData['repeat_enabled']);
        $messages[$index]['repeat_frequency'] = $repeatData['repeat_frequency'];
        $messages[$index]['repeat_interval'] = $repeatData['repeat_interval'];
        $messages[$index]['repeat_until_type'] = $repeatData['repeat_until_type'];
        $messages[$index]['repeat_until_date'] = $repeatData['repeat_until_date'];
        $messages[$index]['repeat_max_runs'] = $repeatData['repeat_max_runs'];
        break;
    }

    if (!$found) {
        return array('ok' => false, 'message' => 'Agendamento não encontrado.');
    }

    $save = saveScheduledMessages($scheduledPath, $messages);

    if (!$save['ok']) {
        return $save;
    }

    return array('ok' => true, 'message' => 'Agendamento atualizado com sucesso.');
}

function cancelScheduledMessage($scheduledPath, $scheduleId)
{
    $scheduleId = trim((string)$scheduleId);
    $messages = loadScheduledMessages($scheduledPath);
    $found = false;

    foreach ($messages as $index => $item) {
        if ((string)$item['id'] !== $scheduleId) {
            continue;
        }

        $found = true;

        if (in_array($item['status'], array('sent', 'partial', 'completed'), true)) {
            return array('ok' => false, 'message' => 'Agendamentos já finalizados não podem ser apagados.');
        }

        $messages[$index]['status'] = 'cancelled';
        $messages[$index]['updated_at'] = date('Y-m-d H:i:s');
        break;
    }

    if (!$found) {
        return array('ok' => false, 'message' => 'Agendamento não encontrado.');
    }

    $save = saveScheduledMessages($scheduledPath, $messages);

    if (!$save['ok']) {
        return $save;
    }

    return array('ok' => true, 'message' => 'Agendamento apagado com sucesso.');
}

function getDueScheduledMessages($scheduledMessages, $now = null)
{
    $nowTime = $now === null ? time() : strtotime((string)$now);
    $due = array();

    foreach ((array)$scheduledMessages as $item) {
        if (!is_array($item)) {
            continue;
        }

        if (!isset($item['status']) || $item['status'] !== 'active') {
            continue;
        }

        $nextRun = isset($item['next_run_at']) && trim((string)$item['next_run_at']) !== '' ? $item['next_run_at'] : (isset($item['scheduled_at']) ? $item['scheduled_at'] : '');
        $nextRunTime = strtotime((string)$nextRun);

        if ($nextRunTime !== false && $nextRunTime <= $nowTime) {
            $due[] = normalizeScheduledMessage($item);
        }
    }

    return $due;
}

function formatScheduledStatusLabel($status)
{
    $map = array(
        'active' => 'Ativo',
        'paused' => 'Pausado',
        'processing' => 'Processando',
        'sent' => 'Enviado',
        'partial' => 'Parcial',
        'failed' => 'Falhou',
        'cancelled' => 'Cancelado',
        'completed' => 'Concluído'
    );

    return isset($map[$status]) ? $map[$status] : ucfirst((string)$status);
}

function formatScheduledRepeatLabel($item)
{
    $item = normalizeScheduledMessage($item);

    if (empty($item['repeat_enabled'])) {
        return 'Não repetir';
    }

    $frequencyMap = array(
        'daily' => 'diariamente',
        'weekly' => 'semanalmente',
        'monthly' => 'mensalmente'
    );

    $label = 'Repetir ';

    if ((int)$item['repeat_interval'] > 1) {
        $label .= 'a cada ' . (int)$item['repeat_interval'] . ' ';

        if ($item['repeat_frequency'] === 'weekly') {
            $label .= 'semanas';
        } elseif ($item['repeat_frequency'] === 'monthly') {
            $label .= 'meses';
        } else {
            $label .= 'dias';
        }
    } else {
        $label .= isset($frequencyMap[$item['repeat_frequency']]) ? $frequencyMap[$item['repeat_frequency']] : 'diariamente';
    }

    if ($item['repeat_until_type'] === 'after_count') {
        $label .= ' • encerrar após ' . (int)$item['repeat_max_runs'] . ' envio(s)';
    } elseif ($item['repeat_until_type'] === 'until_date' && trim((string)$item['repeat_until_date']) !== '') {
        $time = strtotime((string)$item['repeat_until_date']);
        $label .= ' • encerrar em ' . ($time !== false ? date('d/m/Y', $time) : $item['repeat_until_date']);
    } else {
        $label .= ' • sem data final';
    }

    return $label;
}

function writeScheduledMessagesLog($logPath, $message)
{
    ensureDirectoryExists(dirname($logPath));
    @file_put_contents($logPath, '[' . date('Y-m-d H:i:s') . '] ' . (string)$message . PHP_EOL, FILE_APPEND | LOCK_EX);
}

function sendScheduledTwilioTemplateMessage($accountSid, $authToken, $fromWhatsapp, $toNumber, $templateSid)
{
    if (!function_exists('curl_init')) {
        return array('ok' => false, 'detail' => 'A extensão cURL do PHP não está habilitada.');
    }

    $postFields = array(
        'From' => normalizeWhatsappNumber($fromWhatsapp),
        'To' => normalizeWhatsappNumber($toNumber),
        'ContentSid' => $templateSid,
        'ContentVariables' => '{}'
    );

    $ch = curl_init();

    curl_setopt_array($ch, array(
        CURLOPT_URL => 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($accountSid) . '/Messages.json',
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($postFields),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD => $accountSid . ':' . $authToken,
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
        CURLOPT_TIMEOUT => 30
    ));

    $rawResponse = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);

    curl_close($ch);

    if ($curlError) {
        return array('ok' => false, 'detail' => 'Erro cURL: ' . $curlError);
    }

    $data = json_decode((string)$rawResponse, true);

    if ($httpCode >= 200 && $httpCode < 300 && is_array($data) && isset($data['sid'])) {
        return array('ok' => true, 'detail' => 'Enviado para a fila com SID ' . $data['sid']);
    }

    return array(
        'ok' => false,
        'detail' => is_array($data) && isset($data['message']) ? (string)$data['message'] : 'Falha HTTP ' . $httpCode
    );
}
