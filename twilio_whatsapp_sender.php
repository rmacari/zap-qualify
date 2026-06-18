<?php
/*
Arquivo: twilio_whatsapp_sender.php
Função: Painel principal Zap Qualify.
*/

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

date_default_timezone_set('America/Sao_Paulo');

require_once __DIR__ . '/functions/twilio_sender_functions.php';
require_once __DIR__ . '/functions/twilio_auth_functions.php';
require_once __DIR__ . '/functions/db.php';

twilioAuthRequireLogin('index.php');

$configPath = __DIR__ . '/conf/twilio_whatsapp_sender.conf';
$usersPath = __DIR__ . '/conf/users.json';
$templateStatusCachePath = __DIR__ . '/conf/twilio_template_status_cache.json';
$chatbotQuestionsPath = __DIR__ . '/conf/chatbot_questions.json';
$chatbotQuestionTemplatesPath = __DIR__ . '/conf/chatbot_question_templates.json';
$chatbotFlowsPath = __DIR__ . '/conf/chatbot_flows.json';
$scheduledMessagesPath = __DIR__ . '/conf/scheduled_messages.json';

$backupDirPath = __DIR__ . '/backup';
$systemBackupDirPath = __DIR__ . '/system_backups';
$uploadsDirPath = __DIR__ . '/uploads';
$partialsDirPath = __DIR__ . '/partials';

$headerPartialPath = $partialsDirPath . '/twilio_sender_header.php';
$footerPartialPath = $partialsDirPath . '/twilio_sender_footer.php';

$historyCsvPath = __DIR__ . '/twilio_whatsapp_history.csv';
$leadsCsvPath = __DIR__ . '/twilio_leads.csv';

$debugPostPath = __DIR__ . '/logs/twilio_debug_post.txt';
$debugRuntimePath = __DIR__ . '/logs/twilio_debug_runtime.txt';

ensureDirectoryExists(__DIR__ . '/conf');
ensureDirectoryExists(__DIR__ . '/logs');
ensureDirectoryExists($backupDirPath);
ensureDirectoryExists($systemBackupDirPath);
ensureDirectoryExists($uploadsDirPath);
ensureDirectoryExists($partialsDirPath);

ensureFileExists($historyCsvPath);
ensureFileExists($leadsCsvPath);
ensureFileExists($templateStatusCachePath);
ensureFileExists($scheduledMessagesPath);

twilioAuthEnsureUsersFile($usersPath);
twilioAuthRefreshCurrentUser($usersPath);

$currentUser = twilioAuthCurrentUser();
$currentUsername = twilioAuthCurrentUsername();
$firstAdminUsername = twilioAuthGetFirstAdminUsername($usersPath);

$canSendMessages = twilioAuthCan('send_messages');
$canViewHistory = twilioAuthCan('view_history');
$canDeleteHistory = twilioAuthCan('delete_history');
$canViewLeads = twilioAuthCan('view_leads');
$canDeleteLeads = twilioAuthCan('delete_leads');
$canDownloadCsv = twilioAuthCan('download_csv');
$canViewConfig = twilioAuthCan('view_config');
$canEditConfig = twilioAuthCan('edit_config');
$canManageUsers = twilioAuthCan('manage_users');
$canManageBackups = twilioAuthCan('manage_backups');
$canViewTechnical = twilioAuthCan('view_technical');

$messages = array();
$results = array();

$config = loadConfigFile($configPath);
$chatbotQuestions = loadChatbotQuestions($chatbotQuestionsPath);
$chatbotQuestionTemplates = loadChatbotQuestionTemplates($chatbotQuestionTemplatesPath);
$chatbotFlows = loadChatbotFlows($chatbotFlowsPath, $chatbotQuestions);
$configPage = isset($_GET['config_page']) ? normalizeChatbotKey((string)$_GET['config_page'], 'config') : '';
$currentPage = isset($_GET['page']) ? normalizeChatbotKey((string)$_GET['page'], 'send') : '';
$allowedPages = array('send', 'leads', 'history', 'config', 'backups');

if (!in_array($currentPage, $allowedPages, true)) {
    if ($canSendMessages) {
        $currentPage = 'send';
    } elseif ($canViewLeads) {
        $currentPage = 'leads';
    } elseif ($canViewHistory) {
        $currentPage = 'history';
    } elseif ($canViewConfig) {
        $currentPage = 'config';
    } elseif ($canManageBackups) {
        $currentPage = 'backups';
    } else {
        $currentPage = 'send';
    }
}

if (!in_array($configPage, array('chatbot', 'notificacoes', 'modelos', 'usuarios'), true)) {
    $configPage = 'chatbot';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    writeDebugLog($debugPostPath, 'POST', print_r($_POST, true));
}

/*
|--------------------------------------------------------------------------
| Ações: histórico
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_action']) && $_POST['delete_action'] === 'delete_history_row') {
    if (!$canDeleteHistory) {
        $messages[] = array('type' => 'error', 'text' => 'Você não tem permissão para apagar histórico.');
    } elseif (!twilioAuthValidatePostCsrf()) {
        $messages[] = array('type' => 'error', 'text' => 'Sessão inválida.');
    } elseif (isset($_POST['row_number']) && strpos((string)$_POST['row_number'], 'db:') === 0) {
        $historyId = (int)substr((string)$_POST['row_number'], 3);
        $deleted = zq_delete_history_from_db($historyId);

        $messages[] = array(
            'type' => $deleted ? 'success' : 'error',
            'text' => $deleted ? 'Histórico apagado com sucesso.' : 'Não foi possível apagar este item do histórico no banco.'
        );
    } else {
        $result = deleteCsvRowByLineNumber(
            $historyCsvPath,
            isset($_POST['row_number']) ? $_POST['row_number'] : 0,
            $backupDirPath,
            'twilio_whatsapp_history'
        );

        $messages[] = array(
            'type' => $result['ok'] ? 'success' : 'error',
            'text' => $result['message']
        );
    }
}

/*
|--------------------------------------------------------------------------
| Ações: leads
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_action']) && $_POST['delete_action'] === 'delete_lead_row') {
    if (!$canDeleteLeads) {
        $messages[] = array('type' => 'error', 'text' => 'Você não tem permissão para apagar leads.');
    } elseif (!twilioAuthValidatePostCsrf()) {
        $messages[] = array('type' => 'error', 'text' => 'Sessão inválida.');
    } elseif (isset($_POST['row_number']) && strpos((string)$_POST['row_number'], 'db:') === 0) {
        $leadId = (int)substr((string)$_POST['row_number'], 3);
        $deleted = zq_delete_lead_from_db($leadId);

        $messages[] = array(
            'type' => $deleted ? 'success' : 'error',
            'text' => $deleted ? 'Lead apagado com sucesso.' : 'Não foi possível apagar este lead no banco.'
        );
    } else {
        $result = deleteCsvRowByLineNumber(
            $leadsCsvPath,
            isset($_POST['row_number']) ? $_POST['row_number'] : 0,
            $backupDirPath,
            'twilio_leads'
        );

        $messages[] = array(
            'type' => $result['ok'] ? 'success' : 'error',
            'text' => $result['message']
        );
    }
}

/*
|--------------------------------------------------------------------------
| Ações: usuários
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['user_action']) && $_POST['user_action'] === 'create_user') {
    if (!$canManageUsers) {
        $messages[] = array('type' => 'error', 'text' => 'Você não tem permissão para criar usuários.');
    } elseif (!twilioAuthValidatePostCsrf()) {
        $messages[] = array('type' => 'error', 'text' => 'Sessão inválida.');
    } else {
        $result = twilioAuthCreateUser(
            $usersPath,
            isset($_POST['new_username']) ? $_POST['new_username'] : '',
            isset($_POST['new_password']) ? $_POST['new_password'] : '',
            isset($_POST['new_role']) ? $_POST['new_role'] : 'usuario',
            isset($_POST['new_permissions']) && is_array($_POST['new_permissions']) ? $_POST['new_permissions'] : array()
        );

        $messages[] = array(
            'type' => $result['ok'] ? 'success' : 'error',
            'text' => $result['message']
        );

        twilioAuthRefreshCurrentUser($usersPath);
        $currentUser = twilioAuthCurrentUser();
        $currentUsername = twilioAuthCurrentUsername();
        $firstAdminUsername = twilioAuthGetFirstAdminUsername($usersPath);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['user_action']) && $_POST['user_action'] === 'update_user') {
    if (!twilioAuthValidatePostCsrf()) {
        $messages[] = array('type' => 'error', 'text' => 'Sessão inválida.');
    } else {
        $result = twilioAuthUpdateUser(
            $usersPath,
            isset($_POST['edit_username']) ? $_POST['edit_username'] : '',
            isset($_POST['edit_new_username']) ? $_POST['edit_new_username'] : '',
            isset($_POST['edit_role']) ? $_POST['edit_role'] : 'usuario',
            isset($_POST['edit_active']) && $_POST['edit_active'] === '1',
            isset($_POST['edit_password']) ? $_POST['edit_password'] : '',
            isset($_POST['edit_permissions']) && is_array($_POST['edit_permissions']) ? $_POST['edit_permissions'] : array()
        );

        $messages[] = array(
            'type' => $result['ok'] ? 'success' : 'error',
            'text' => $result['message']
        );

        twilioAuthRefreshCurrentUser($usersPath);
        $currentUser = twilioAuthCurrentUser();
        $currentUsername = twilioAuthCurrentUsername();
        $firstAdminUsername = twilioAuthGetFirstAdminUsername($usersPath);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['user_action']) && $_POST['user_action'] === 'delete_user') {
    if (!$canManageUsers) {
        $messages[] = array('type' => 'error', 'text' => 'Você não tem permissão para remover usuários.');
    } elseif (!twilioAuthValidatePostCsrf()) {
        $messages[] = array('type' => 'error', 'text' => 'Sessão inválida.');
    } else {
        $result = twilioAuthDeleteUser(
            $usersPath,
            isset($_POST['delete_username']) ? $_POST['delete_username'] : ''
        );

        $messages[] = array(
            'type' => $result['ok'] ? 'success' : 'error',
            'text' => $result['message']
        );

        twilioAuthRefreshCurrentUser($usersPath);
        $currentUser = twilioAuthCurrentUser();
        $currentUsername = twilioAuthCurrentUsername();
        $firstAdminUsername = twilioAuthGetFirstAdminUsername($usersPath);
    }
}

/*
|--------------------------------------------------------------------------
| Ações: configurações
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['config_action']) && $_POST['config_action'] === 'save_config') {
    if (!$canEditConfig) {
        $messages[] = array('type' => 'error', 'text' => 'Você não tem permissão para editar configurações.');
    } elseif (!twilioAuthValidatePostCsrf()) {
        $messages[] = array('type' => 'error', 'text' => 'Sessão inválida.');
    } else {
        $submittedConfig = isset($_POST['config']) && is_array($_POST['config']) ? $_POST['config'] : array();
        $configScope = isset($_POST['config_scope']) ? trim((string)$_POST['config_scope']) : '';

        if ($configScope === 'notifications') {
            foreach (array(
                'LEAD_NOTIFICATION_EMAIL_ENABLED',
                'LEAD_NOTIFICATION_WHATSAPP_ENABLED',
                'LEAD_NOTIFICATION_SMS_ENABLED',
                'BROWSER_LEAD_ALERT_ENABLED',
                'BROWSER_LEAD_NOTIFICATION_ENABLED',
                'BROWSER_LEAD_SOUND_ENABLED'
            ) as $checkboxKey) {
                if (!isset($submittedConfig[$checkboxKey])) {
                    $submittedConfig[$checkboxKey] = '0';
                }
            }
        }

        $logoResult = handleLogoUpload(
            isset($_FILES['site_header_logo_file']) ? $_FILES['site_header_logo_file'] : array('error' => UPLOAD_ERR_NO_FILE),
            $uploadsDirPath
        );

        if (!$logoResult['ok']) {
            $messages[] = array('type' => 'error', 'text' => $logoResult['message']);
        } else {
            if (!empty($logoResult['uploaded'])) {
                $submittedConfig['SITE_HEADER_LOGO_PATH'] = $logoResult['path'];
                $messages[] = array('type' => 'success', 'text' => $logoResult['message']);
            }

            $result = saveConfigFileWithBackup(
                $configPath,
                $config,
                $submittedConfig,
                isset($_POST['remove_template']) && is_array($_POST['remove_template']) ? $_POST['remove_template'] : array(),
                isset($_POST['new_template_name']) ? $_POST['new_template_name'] : '',
                isset($_POST['new_template_sid']) ? $_POST['new_template_sid'] : '',
                $templateStatusCachePath,
                $backupDirPath
            );

            $messages[] = array(
                'type' => $result['ok'] ? 'success' : 'error',
                'text' => $result['message']
            );

            $config = loadConfigFile($configPath);

            if ($configScope === 'chatbot') {
                $flowsToSave = array();

                if (isset($_POST['chatbot_flows']) && is_array($_POST['chatbot_flows'])) {
                    $flowsToSave = buildChatbotFlowsFromPost(
                        $_POST['chatbot_flows'],
                        isset($_POST['new_chatbot_flow']) && is_array($_POST['new_chatbot_flow']) ? $_POST['new_chatbot_flow'] : array()
                    );
                }

                if (!empty($flowsToSave)) {
                    $flowsResult = saveChatbotFlows($chatbotFlowsPath, $flowsToSave);

                    $messages[] = array(
                        'type' => $flowsResult['ok'] ? 'success' : 'error',
                        'text' => $flowsResult['message']
                    );

                    if (!empty($flowsResult['ok'])) {
                        $chatbotFlows = loadChatbotFlows($chatbotFlowsPath, $chatbotQuestions);
                        $csvResetResult = resetLeadsCsvWithDynamicHeader($leadsCsvPath, collectChatbotFlowQuestions($chatbotFlows), $backupDirPath);

                        $messages[] = array(
                            'type' => $csvResetResult['ok'] ? 'info' : 'error',
                            'text' => $csvResetResult['message']
                        );
                    }
                }
            }
        }
    }
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['config_action']) && $_POST['config_action'] === 'sync_twilio_templates') {
    if (!$canEditConfig) {
        $messages[] = array('type' => 'error', 'text' => 'Você não tem permissão para sincronizar modelos.');
    } elseif (!twilioAuthValidatePostCsrf()) {
        $messages[] = array('type' => 'error', 'text' => 'Sessão inválida.');
    } else {
        $result = syncTwilioTemplatesToConfig(
            $configPath,
            $config,
            isset($config['TWILIO_ACCOUNT_SID']) ? $config['TWILIO_ACCOUNT_SID'] : '',
            isset($config['TWILIO_AUTH_TOKEN']) ? $config['TWILIO_AUTH_TOKEN'] : '',
            $templateStatusCachePath,
            $backupDirPath
        );

        $messages[] = array(
            'type' => $result['ok'] ? 'success' : 'error',
            'text' => $result['message']
        );

        $config = loadConfigFile($configPath);
    }
}

/*
|--------------------------------------------------------------------------
| Ações: backups de configuração
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['config_action']) && $_POST['config_action'] === 'restore_backup') {
    if (!$canManageBackups) {
        $messages[] = array('type' => 'error', 'text' => 'Você não tem permissão para restaurar backups.');
    } elseif (!twilioAuthValidatePostCsrf()) {
        $messages[] = array('type' => 'error', 'text' => 'Sessão inválida.');
    } else {
        $result = restoreConfigBackup(
            $configPath,
            isset($_POST['backup_file']) ? $_POST['backup_file'] : '',
            $templateStatusCachePath,
            $backupDirPath
        );

        $messages[] = array(
            'type' => $result['ok'] ? 'success' : 'error',
            'text' => $result['message']
        );

        $config = loadConfigFile($configPath);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['config_action']) && $_POST['config_action'] === 'delete_backup') {
    if (!$canManageBackups) {
        $messages[] = array('type' => 'error', 'text' => 'Você não tem permissão para apagar backups.');
    } elseif (!twilioAuthValidatePostCsrf()) {
        $messages[] = array('type' => 'error', 'text' => 'Sessão inválida.');
    } else {
        $result = deleteConfigBackup(
            isset($_POST['backup_file']) ? $_POST['backup_file'] : '',
            $backupDirPath
        );

        $messages[] = array(
            'type' => $result['ok'] ? 'success' : 'error',
            'text' => $result['message']
        );
    }
}

/*
|--------------------------------------------------------------------------
| Ações: backups completos do sistema
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['system_backup_action']) && $_POST['system_backup_action'] === 'create_system_backup') {
    if (!$canManageBackups) {
        $messages[] = array('type' => 'error', 'text' => 'Você não tem permissão para criar backups completos.');
    } elseif (!twilioAuthValidatePostCsrf()) {
        $messages[] = array('type' => 'error', 'text' => 'Sessão inválida.');
    } else {
        $result = createSystemBackupZip(__DIR__, $systemBackupDirPath);

        $messages[] = array(
            'type' => $result['ok'] ? 'success' : 'error',
            'text' => $result['message']
        );
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['system_backup_action']) && $_POST['system_backup_action'] === 'delete_system_backup') {
    if (!$canManageBackups) {
        $messages[] = array('type' => 'error', 'text' => 'Você não tem permissão para apagar backups completos.');
    } elseif (!twilioAuthValidatePostCsrf()) {
        $messages[] = array('type' => 'error', 'text' => 'Sessão inválida.');
    } else {
        $result = deleteSystemBackup(
            isset($_POST['system_backup_name']) ? $_POST['system_backup_name'] : '',
            $systemBackupDirPath
        );

        $messages[] = array(
            'type' => $result['ok'] ? 'success' : 'error',
            'text' => $result['message']
        );
    }
}


/*
|--------------------------------------------------------------------------
| Ações: agendamentos de mensagens
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['scheduled_action'])) {
    if (!$canEditConfig) {
        $messages[] = array('type' => 'error', 'text' => 'Você não tem permissão para gerenciar agendamentos.');
    } elseif (!twilioAuthValidatePostCsrf()) {
        $messages[] = array('type' => 'error', 'text' => 'Sessão inválida.');
    } else {
        $templatesForSchedule = loadTemplatesFromConfig($config);
        $scheduledAction = trim((string)$_POST['scheduled_action']);

        if ($scheduledAction === 'create') {
            $result = createScheduledMessage(
                $scheduledMessagesPath,
                array(
                    'template_key' => isset($_POST['scheduled_template_key']) ? $_POST['scheduled_template_key'] : '',
                    'scheduled_date' => isset($_POST['scheduled_date']) ? $_POST['scheduled_date'] : '',
                    'scheduled_time' => isset($_POST['scheduled_time']) ? $_POST['scheduled_time'] : '',
                    'numbers_text' => isset($_POST['scheduled_numbers_text']) ? $_POST['scheduled_numbers_text'] : '',
                    'note' => isset($_POST['scheduled_note']) ? $_POST['scheduled_note'] : '',
                    'status' => isset($_POST['scheduled_status']) ? $_POST['scheduled_status'] : 'active',
                    'repeat_enabled' => isset($_POST['scheduled_repeat_enabled']) ? '1' : '0',
                    'repeat_frequency' => isset($_POST['scheduled_repeat_frequency']) ? $_POST['scheduled_repeat_frequency'] : 'daily',
                    'repeat_interval' => isset($_POST['scheduled_repeat_interval']) ? $_POST['scheduled_repeat_interval'] : '1',
                    'repeat_until_type' => isset($_POST['scheduled_repeat_until_type']) ? $_POST['scheduled_repeat_until_type'] : 'never',
                    'repeat_until_date' => isset($_POST['scheduled_repeat_until_date']) ? $_POST['scheduled_repeat_until_date'] : '',
                    'repeat_max_runs' => isset($_POST['scheduled_repeat_max_runs']) ? $_POST['scheduled_repeat_max_runs'] : ''
                ),
                $templatesForSchedule,
                $currentUsername
            );
        } elseif ($scheduledAction === 'update') {
            $result = updateScheduledMessage(
                $scheduledMessagesPath,
                isset($_POST['scheduled_id']) ? $_POST['scheduled_id'] : '',
                array(
                    'template_key' => isset($_POST['scheduled_template_key']) ? $_POST['scheduled_template_key'] : '',
                    'scheduled_date' => isset($_POST['scheduled_date']) ? $_POST['scheduled_date'] : '',
                    'scheduled_time' => isset($_POST['scheduled_time']) ? $_POST['scheduled_time'] : '',
                    'numbers_text' => isset($_POST['scheduled_numbers_text']) ? $_POST['scheduled_numbers_text'] : '',
                    'note' => isset($_POST['scheduled_note']) ? $_POST['scheduled_note'] : '',
                    'status' => isset($_POST['scheduled_status']) ? $_POST['scheduled_status'] : 'active',
                    'repeat_enabled' => isset($_POST['scheduled_repeat_enabled']) ? '1' : '0',
                    'repeat_frequency' => isset($_POST['scheduled_repeat_frequency']) ? $_POST['scheduled_repeat_frequency'] : 'daily',
                    'repeat_interval' => isset($_POST['scheduled_repeat_interval']) ? $_POST['scheduled_repeat_interval'] : '1',
                    'repeat_until_type' => isset($_POST['scheduled_repeat_until_type']) ? $_POST['scheduled_repeat_until_type'] : 'never',
                    'repeat_until_date' => isset($_POST['scheduled_repeat_until_date']) ? $_POST['scheduled_repeat_until_date'] : '',
                    'repeat_max_runs' => isset($_POST['scheduled_repeat_max_runs']) ? $_POST['scheduled_repeat_max_runs'] : ''
                ),
                $templatesForSchedule
            );
        } elseif ($scheduledAction === 'cancel') {
            $result = cancelScheduledMessage($scheduledMessagesPath, isset($_POST['scheduled_id']) ? $_POST['scheduled_id'] : '');
        } else {
            $result = array('ok' => false, 'message' => 'Ação de agendamento inválida.');
        }

        $messages[] = array(
            'type' => !empty($result['ok']) ? 'success' : 'error',
            'text' => isset($result['message']) ? $result['message'] : 'Operação de agendamento concluída.'
        );
    }
}

/*
|--------------------------------------------------------------------------
| Downloads
|--------------------------------------------------------------------------
*/

if (isset($_GET['download_history']) && $_GET['download_history'] === '1') {
    if (!$canDownloadCsv || !$canViewHistory) {
        http_response_code(403);
        echo 'Acesso negado.';
        exit;
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="twilio_whatsapp_history.csv"');

    if (zq_output_history_csv_from_db()) {
        exit;
    }

    readfile($historyCsvPath);
    exit;
}

if (isset($_GET['download_leads']) && $_GET['download_leads'] === '1') {
    if (!$canDownloadCsv || !$canViewLeads) {
        http_response_code(403);
        echo 'Acesso negado.';
        exit;
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="twilio_leads.csv"');

    if (zq_output_leads_csv_from_db()) {
        exit;
    }

    readfile($leadsCsvPath);
    exit;
}

if (isset($_GET['download_system_backup']) && trim((string)$_GET['download_system_backup']) !== '') {
    if (!$canManageBackups) {
        http_response_code(403);
        echo 'Acesso negado.';
        exit;
    }

    $systemBackupName = basename((string)$_GET['download_system_backup']);
    $systemBackupFilePath = getSystemBackupFilePath($systemBackupDirPath, $systemBackupName);

    if ($systemBackupFilePath === '') {
        http_response_code(404);
        echo 'Backup não encontrado.';
        exit;
    }

    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . basename($systemBackupFilePath) . '"');
    header('Content-Length: ' . filesize($systemBackupFilePath));
    header('Pragma: public');
    header('Cache-Control: must-revalidate');

    readfile($systemBackupFilePath);
    exit;
}

/*
|--------------------------------------------------------------------------
| Configuração principal
|--------------------------------------------------------------------------
*/

$siteHeaderBrand = isset($config['SITE_HEADER_BRAND']) && trim($config['SITE_HEADER_BRAND']) !== ''
    ? trim($config['SITE_HEADER_BRAND'])
    : 'Zap Qualify';

$siteHeaderLogoPath = isset($config['SITE_HEADER_LOGO_PATH'])
    ? trim($config['SITE_HEADER_LOGO_PATH'])
    : '';

$sitePanelTitle = isset($config['SITE_PANEL_TITLE']) && trim($config['SITE_PANEL_TITLE']) !== ''
    ? trim($config['SITE_PANEL_TITLE'])
    : 'Zap Qualify';

if ($sitePanelTitle === 'Macari LeadHub') {
    $sitePanelTitle = 'Zap Qualify';
}

$sitePanelDescription = isset($config['SITE_PANEL_DESCRIPTION']) && trim($config['SITE_PANEL_DESCRIPTION']) !== ''
    ? trim($config['SITE_PANEL_DESCRIPTION'])
    : 'Controle seus envios pelo WhatsApp, acompanhe leads e mantenha sua operação comercial em movimento.';

$templates = loadTemplatesFromConfig($config);

$accountSid = isset($config['TWILIO_ACCOUNT_SID']) ? trim($config['TWILIO_ACCOUNT_SID']) : '';
$authToken = isset($config['TWILIO_AUTH_TOKEN']) ? trim($config['TWILIO_AUTH_TOKEN']) : '';
$fromWhatsapp = isset($config['TWILIO_FROM_WHATSAPP']) ? trim($config['TWILIO_FROM_WHATSAPP']) : '';

$configErrors = array();

if ($accountSid === '') {
    $configErrors[] = 'A chave TWILIO_ACCOUNT_SID não foi encontrada.';
}

if ($authToken === '') {
    $configErrors[] = 'A chave TWILIO_AUTH_TOKEN não foi encontrada.';
}

if ($fromWhatsapp === '') {
    $configErrors[] = 'A chave TWILIO_FROM_WHATSAPP não foi encontrada.';
}

if (empty($templates)) {
    $configErrors[] = 'Nenhum modelo TEMPLATE_* foi encontrado.';
}

/*
|--------------------------------------------------------------------------
| Modelo, prévia e envio
|--------------------------------------------------------------------------
*/

$previewOnly = isset($_POST['preview_template']) && $_POST['preview_template'] === '1';

$templateInput = '';

if (isset($_POST['template_key']) && trim($_POST['template_key']) !== '') {
    $templateInput = trim($_POST['template_key']);
} elseif (isset($_GET['template_key']) && trim($_GET['template_key']) !== '') {
    $templateInput = trim($_GET['template_key']);
}

$numbersTextInput = isset($_POST['send_numbers_text']) ? (string)$_POST['send_numbers_text'] : '';
if ($numbersTextInput === '' && isset($_POST['numbers']) && is_array($_POST['numbers'])) {
    $numbersTextInput = implode("\n", array_filter(array_map('trim', $_POST['numbers'])));
}

$forceTemplateStatusRefresh = isset($_GET['refresh_template_status']) && $_GET['refresh_template_status'] === '1';

$templateStatuses = array();

if (!empty($templates) && $accountSid !== '' && $authToken !== '') {
    $templateStatusResult = getTemplateStatusesWithCache(
        $templates,
        $accountSid,
        $authToken,
        $templateStatusCachePath,
        1800,
        $forceTemplateStatusRefresh
    );

    $templateStatuses = $templateStatusResult['statuses'];
}

$templatePreview = null;

if ($templateInput !== '' && isset($templates[$templateInput]) && $accountSid !== '' && $authToken !== '') {
    $templatePreview = fetchTemplatePreview(
        $templates[$templateInput]['sid'],
        $accountSid,
        $authToken
    );
}

if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && !$previewOnly
    && isset($_POST['send_action'])
    && $_POST['send_action'] === 'send_messages') {

    if (!$canSendMessages) {
        $messages[] = array('type' => 'error', 'text' => 'Você não tem permissão para enviar mensagens.');
    } elseif (!twilioAuthValidatePostCsrf()) {
        $messages[] = array('type' => 'error', 'text' => 'Sessão inválida.');
    } else {
        $sendDeliveryMode = isset($_POST['send_delivery_mode']) ? trim((string)$_POST['send_delivery_mode']) : 'send_now';

        if (!in_array($sendDeliveryMode, array('send_now', 'send_now_repeat', 'schedule_once', 'schedule_repeat'), true)) {
            $sendDeliveryMode = 'send_now';
        }

        if (!empty($configErrors)) {
            $messages[] = array('type' => 'error', 'text' => 'Corrija as configurações antes de enviar.');
        }

        $allNumbers = array_values(array_unique(extractNumbersFromText($numbersTextInput)));

        if (empty($allNumbers)) {
            $messages[] = array('type' => 'error', 'text' => 'Informe pelo menos um número.');
        }

        if (count($allNumbers) > 50) {
            $messages[] = array('type' => 'error', 'text' => 'Máximo de 50 números por envio.');
        }

        if (!isset($templates[$templateInput])) {
            $messages[] = array('type' => 'error', 'text' => 'Modelo inválido.');
        }

        if (isset($templates[$templateInput]) && isset($templateStatuses[$templateInput]) && empty($templateStatuses[$templateInput]['ok'])) {
            $messages[] = array('type' => 'error', 'text' => 'Este modelo está com erro na Twilio.');
        }

        if (in_array($sendDeliveryMode, array('send_now', 'send_now_repeat'), true) && !function_exists('curl_init')) {
            $messages[] = array('type' => 'error', 'text' => 'A extensão cURL do PHP não está habilitada.');
        }

        if (!hasErrorMessages($messages)) {
            if (in_array($sendDeliveryMode, array('schedule_once', 'schedule_repeat'), true)) {
                $scheduleResult = createScheduledMessage(
                    $scheduledMessagesPath,
                    array(
                        'template_key' => $templateInput,
                        'scheduled_date' => isset($_POST['send_schedule_date']) ? $_POST['send_schedule_date'] : '',
                        'scheduled_time' => isset($_POST['send_schedule_time']) ? $_POST['send_schedule_time'] : '',
                        'numbers_text' => implode("\n", $allNumbers),
                        'note' => isset($_POST['send_schedule_note']) ? $_POST['send_schedule_note'] : '',
                        'status' => 'active',
                        'repeat_enabled' => $sendDeliveryMode === 'schedule_repeat' ? '1' : '0',
                        'repeat_frequency' => isset($_POST['send_repeat_frequency']) ? $_POST['send_repeat_frequency'] : 'daily',
                        'repeat_interval' => isset($_POST['send_repeat_interval']) ? $_POST['send_repeat_interval'] : '1',
                        'repeat_until_type' => isset($_POST['send_repeat_until_type']) ? $_POST['send_repeat_until_type'] : 'never',
                        'repeat_until_date' => isset($_POST['send_repeat_until_date']) ? $_POST['send_repeat_until_date'] : '',
                        'repeat_max_runs' => isset($_POST['send_repeat_max_runs']) ? $_POST['send_repeat_max_runs'] : '',
                        'first_send_mode' => 'scheduled'
                    ),
                    $templates,
                    $currentUsername
                );

                $messages[] = array(
                    'type' => !empty($scheduleResult['ok']) ? 'success' : 'error',
                    'text' => isset($scheduleResult['message']) ? $scheduleResult['message'] : 'Não foi possível criar o agendamento.'
                );
            } else {
                foreach ($allNumbers as $rawNumber) {
                $toWhatsapp = normalizeWhatsappNumber($rawNumber);

                $postFields = array(
                    'From' => normalizeWhatsappNumber($fromWhatsapp),
                    'To' => $toWhatsapp,
                    'ContentSid' => $templates[$templateInput]['sid'],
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

                writeDebugLog($debugRuntimePath, 'RESPOSTA_TWILIO', (string)$rawResponse);

                if ($curlError) {
                    $detail = 'Erro cURL: ' . $curlError;
                    $status = 'erro';
                } else {
                    $data = json_decode((string)$rawResponse, true);

                    if ($httpCode >= 200 && $httpCode < 300 && isset($data['sid'])) {
                        $detail = 'Enviado para a fila com SID ' . $data['sid'];
                        $status = 'ok';
                    } else {
                        $detail = isset($data['message']) ? $data['message'] : 'Falha HTTP ' . $httpCode;
                        $status = 'erro';
                    }
                }

                $results[] = array(
                    'number' => $rawNumber,
                    'status' => $status,
                    'detail' => $detail
                );

                appendHistoryCsv($historyCsvPath, array(
                    date('c'),
                    $templateInput,
                    $templates[$templateInput]['sid'],
                    $rawNumber,
                    $status,
                    $detail
                ));
            }

                $successCount = countSuccessResults($results);
                $errorCount = count($results) - $successCount;

                $messages[] = array(
                    'type' => $errorCount === 0 ? 'success' : 'info',
                    'text' => 'Processamento concluído: ' . $successCount . ' sucesso(s) e ' . $errorCount . ' erro(s).'
                );

                if ($sendDeliveryMode === 'send_now_repeat') {
                    $nowDateTime = date('Y-m-d H:i:s');
                    $nextRunAt = calculateNextScheduledRun(
                        $nowDateTime,
                        isset($_POST['send_repeat_frequency']) ? $_POST['send_repeat_frequency'] : 'daily',
                        isset($_POST['send_repeat_interval']) ? $_POST['send_repeat_interval'] : '1'
                    );

                    $scheduleResult = createScheduledMessage(
                        $scheduledMessagesPath,
                        array(
                            'template_key' => $templateInput,
                            'scheduled_date' => date('Y-m-d', strtotime($nextRunAt)),
                            'scheduled_time' => date('H:i', strtotime($nextRunAt)),
                            'numbers_text' => implode("\n", $allNumbers),
                            'note' => isset($_POST['send_schedule_note']) ? $_POST['send_schedule_note'] : 'Recorrência criada a partir de envio imediato',
                            'status' => 'active',
                            'repeat_enabled' => '1',
                            'repeat_frequency' => isset($_POST['send_repeat_frequency']) ? $_POST['send_repeat_frequency'] : 'daily',
                            'repeat_interval' => isset($_POST['send_repeat_interval']) ? $_POST['send_repeat_interval'] : '1',
                            'repeat_until_type' => isset($_POST['send_repeat_until_type']) ? $_POST['send_repeat_until_type'] : 'never',
                            'repeat_until_date' => isset($_POST['send_repeat_until_date']) ? $_POST['send_repeat_until_date'] : '',
                            'repeat_max_runs' => isset($_POST['send_repeat_max_runs']) ? $_POST['send_repeat_max_runs'] : '',
                            'repeat_run_count' => 1,
                            'last_run_at' => $nowDateTime,
                            'first_send_mode' => 'immediate'
                        ),
                        $templates,
                        $currentUsername
                    );

                    $messages[] = array(
                        'type' => !empty($scheduleResult['ok']) ? 'success' : 'error',
                        'text' => !empty($scheduleResult['ok']) ? 'Recorrência criada para os próximos envios.' : (isset($scheduleResult['message']) ? $scheduleResult['message'] : 'Não foi possível criar a recorrência.')
                    );
                }
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| Dados para renderização
|--------------------------------------------------------------------------
*/

$historyRows = $canViewHistory && zq_db_available() ? zq_fetch_history_rows_from_db(100) : array();
$leadRows = $canViewLeads && zq_db_available() ? zq_fetch_lead_rows_from_db(100) : array();

if ($canViewHistory && !zq_db_available()) {
    $historyRows = readHistoryCsv($historyCsvPath, 100);
}

if ($canViewLeads && !zq_db_available()) {
    $leadRows = readLeadsCsv($leadsCsvPath, 100);
}

$browserLeadAlertEnabled = isset($config['BROWSER_LEAD_ALERT_ENABLED']) ? trim((string)$config['BROWSER_LEAD_ALERT_ENABLED']) : '1';
$browserLeadNotificationEnabled = isset($config['BROWSER_LEAD_NOTIFICATION_ENABLED']) ? trim((string)$config['BROWSER_LEAD_NOTIFICATION_ENABLED']) : '1';
$browserLeadSoundEnabled = isset($config['BROWSER_LEAD_SOUND_ENABLED']) ? trim((string)$config['BROWSER_LEAD_SOUND_ENABLED']) : '0';
$browserLeadCheckIntervalMinutes = isset($config['BROWSER_LEAD_CHECK_INTERVAL_MINUTES']) ? (int)$config['BROWSER_LEAD_CHECK_INTERVAL_MINUTES'] : 1;
if (!in_array($browserLeadCheckIntervalMinutes, array(1, 2, 5, 10, 15, 30), true)) {
    $browserLeadCheckIntervalMinutes = 1;
}
$initialLeadCount = count($leadRows);

$configGroups = getConfigGroups($config);
$templateConfigKeys = getTemplateConfigKeys($config);
$configBackups = listConfigBackups($backupDirPath);
$systemBackups = listSystemBackups($systemBackupDirPath);
$usersData = twilioAuthLoadUsers($usersPath);
$chatbotQuestions = loadChatbotQuestions($chatbotQuestionsPath);
$chatbotQuestionTemplates = loadChatbotQuestionTemplates($chatbotQuestionTemplatesPath);
$chatbotFlows = loadChatbotFlows($chatbotFlowsPath, $chatbotQuestions);
$chatbotLeadQuestions = collectChatbotFlowQuestions($chatbotFlows);
$scheduledMessages = loadScheduledMessages($scheduledMessagesPath);

$panelBlockOrder = normalizePanelBlockOrder(isset($config['SITE_BLOCK_ORDER']) ? $config['SITE_BLOCK_ORDER'] : '');

$allowedBlocks = array();

if ($canViewHistory) {
    $allowedBlocks[] = 'history';
}

if ($canViewLeads) {
    $allowedBlocks[] = 'leads';
}

if ($canViewTechnical) {
    $allowedBlocks[] = 'technical';
}

if ($canViewConfig) {
    $allowedBlocks[] = 'config';
}

$panelBlockOrder = array_values(array_filter($panelBlockOrder, function ($block) use ($allowedBlocks) {
    return in_array($block, $allowedBlocks, true);
}));

$refreshUrl = '?refresh_template_status=1';

if ($templateInput !== '') {
    $refreshUrl .= '&template_key=' . urlencode($templateInput);
}

/*
|--------------------------------------------------------------------------
| Renderizadores auxiliares
|--------------------------------------------------------------------------
*/

function renderPermissionsCheckboxes($fieldName, $selectedPermissions, $disabled = false)
{
    $definitions = twilioAuthDefaultPermissions();

    echo '<div class="permissions-grid">';

    foreach ($definitions as $key => $data) {
        $checked = is_array($selectedPermissions) && in_array($key, $selectedPermissions, true);

        echo '<label class="permission-option">';
        echo '<input type="checkbox" name="' . h($fieldName) . '[]" value="' . h($key) . '" ' . ($checked ? 'checked' : '') . ' ' . ($disabled ? 'disabled' : '') . '>';
        echo '<span>' . h($data['label']) . '</span>';
        echo '</label>';
    }

    echo '</div>';
}

function renderConfigFieldBlock($configKey, $config)
{
    $value = isset($config[$configKey]) ? (string)$config[$configKey] : '';
    $info = getConfigFieldInfo($configKey);

    echo '<div class="config-field">';
    echo '<label for="config_' . h($configKey) . '">' . h($info['label']) . '</label>';
    echo '<span class="config-description">' . h($info['description']) . '</span>';
    echo '<span class="config-official-key">' . h($configKey) . '</span>';

    if ($configKey === 'BROWSER_LEAD_CHECK_INTERVAL_MINUTES') {
        $selectedInterval = in_array((int)$value, array(1, 2, 5, 10, 15, 30), true) ? (int)$value : 1;
        echo '<select name="config[' . h($configKey) . ']">';
        foreach (array(1, 2, 5, 10, 15, 30) as $minutesOption) {
            echo '<option value="' . h((string)$minutesOption) . '" ' . ($selectedInterval === $minutesOption ? 'selected' : '') . '>' . h($minutesOption === 1 ? '1 minuto' : $minutesOption . ' minutos') . '</option>';
        }
        echo '</select>';
    } elseif (isCheckboxConfigKey($configKey)) {
        if ($value === '') {
            $value = getDefaultCheckboxConfigValue($configKey);
        }

        echo '<input type="hidden" name="config[' . h($configKey) . ']" value="0">';
        echo '<label class="check-option">';
        echo '<input type="checkbox" name="config[' . h($configKey) . ']" value="1" ' . ($value === '1' ? 'checked' : '') . '>';
        echo '<span>Ativar</span>';
        echo '</label>';
    } elseif ($configKey === 'SITE_HEADER_LOGO_PATH') {
        if ($value !== '') {
            echo '<div class="logo-current-preview">';
            echo '<img src="' . h($value) . '" alt="Logo atual">';
            echo '<span>' . h($value) . '</span>';
            echo '</div>';
        }

        echo '<input type="hidden" name="config[' . h($configKey) . ']" value="' . h($value) . '">';
        echo '<input type="file" name="site_header_logo_file" accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp">';
    } elseif ($configKey === 'LEAD_FINAL_MESSAGE_TEXT') {
        if ($value === '') {
            $value = 'Em breve, um consultor da Macari Travel entrará em contato para dar continuidade ao seu atendimento.';
        }
        echo '<textarea name="config[' . h($configKey) . ']" rows="3" autocomplete="off">' . h($value) . '</textarea>';
    } else {
        $type = isSensitiveConfigKey($configKey) ? 'password' : 'text';
        echo '<input type="' . h($type) . '" name="config[' . h($configKey) . ']" value="' . h($value) . '" autocomplete="off">';
    }

    echo '</div>';
}

function renderConfigSubblock($id, $title, $description, $buttonText, $callback)
{
    $openConfigSubblocks = isset($GLOBALS['openConfigSubblocks']) && is_array($GLOBALS['openConfigSubblocks'])
        ? $GLOBALS['openConfigSubblocks']
        : array();
    $isOpen = in_array($id, $openConfigSubblocks, true);

    echo '<div class="config-subblock">';
    echo '<div class="config-subblock-head">';
    echo '<div>';
    echo '<h3>' . h($title) . '</h3>';
    echo '<p>' . h($description) . '</p>';
    echo '</div>';
    echo '<button type="button" class="btn btn-secondary btn-small" data-config-subblock-toggle="' . h($id) . '" data-closed-text="' . h($buttonText) . '" data-opened-text="Ocultar">' . h($isOpen ? 'Ocultar' : $buttonText) . '</button>';
    echo '</div>';
    echo '<div id="' . h($id) . '" class="config-subblock-content' . ($isOpen ? '' : ' hidden-row') . '">';
    $callback();
    echo '</div>';
    echo '</div>';
}

function renderConfigSaveButton($label)
{
    echo '<div class="config-save-strip">';
    echo '<span>Alterou alguma informação deste bloco?</span>';
    echo '<button type="submit" class="btn btn-primary">' . h($label) . '</button>';
    echo '</div>';
}

function renderConfigFormSubblock($id, $title, $description, $buttonText, $scope, $callback, $submitLabel)
{
    renderConfigSubblock(
        $id,
        $title,
        $description,
        $buttonText,
        function () use ($scope, $callback, $submitLabel) {
            echo '<form method="post" enctype="multipart/form-data" class="config-inline-form">';
            echo twilioAuthCsrfInput();
            echo '<input type="hidden" name="config_action" value="save_config">';
            echo '<input type="hidden" name="config_scope" value="' . h($scope) . '">';
            $callback();
            renderConfigSaveButton($submitLabel);
            echo '</form>';
        }
    );
}

function formatFileSizeBr($bytes)
{
    $bytes = (float)$bytes;

    if ($bytes >= 1073741824) {
        return number_format($bytes / 1073741824, 2, ',', '.') . ' GB';
    }

    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2, ',', '.') . ' MB';
    }

    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 2, ',', '.') . ' KB';
    }

    return number_format($bytes, 0, ',', '.') . ' bytes';
}

function renderBackupsPanels($configBackups, $systemBackups)
{
    $GLOBALS['openConfigSubblocks'] = array('backups-panel-content', 'system-backups-panel-content');

    renderConfigSubblock(
        'backups-panel-content',
        'Backups de configurações',
        'Restaure ou apague backups antigos do arquivo de configuração.',
        'Ver backups de configuração',
        function () use ($configBackups) {
            if (empty($configBackups)) {
                echo '<p class="muted">Nenhum backup encontrado.</p>';
                return;
            }

            echo '<div class="backup-list">';
            foreach ($configBackups as $index => $backupFile) {
                $isLatest = $index === 0;
                echo '<div class="backup-item">';
                echo '<div><div class="backup-name">' . h(basename($backupFile)) . '</div><div class="backup-date">' . h(date('d/m/Y H:i:s', filemtime($backupFile))) . '</div></div>';
                echo '<div class="backup-actions">';
                echo '<form method="post">' . twilioAuthCsrfInput() . '<input type="hidden" name="config_action" value="restore_backup"><input type="hidden" name="backup_file" value="' . h($backupFile) . '"><button type="submit" class="btn btn-danger btn-small">Restaurar</button></form>';
                if ($isLatest) {
                    echo '<span class="badge-protected">Protegido</span>';
                } else {
                    echo '<form method="post" data-confirm-message="Tem certeza que deseja apagar este backup?">' . twilioAuthCsrfInput() . '<input type="hidden" name="config_action" value="delete_backup"><input type="hidden" name="backup_file" value="' . h($backupFile) . '"><button type="submit" class="btn btn-secondary btn-small">Apagar</button></form>';
                }
                echo '</div></div>';
            }
            echo '</div>';
        }
    );

    renderConfigSubblock(
        'system-backups-panel-content',
        'Backups do sistema',
        'Crie, baixe ou apague backups completos dos arquivos do sistema.',
        'Ver backups do sistema',
        function () use ($systemBackups) {
            echo '<div class="system-backup-create-box">';
            echo '<form method="post">';
            echo twilioAuthCsrfInput();
            echo '<input type="hidden" name="system_backup_action" value="create_system_backup">';
            echo '<div class="system-backup-create-inner">';
            echo '<div>';
            echo '<h3>Criar backup completo</h3>';
            echo '<p class="muted">O arquivo ZIP inclui os principais arquivos do sistema e exclui pastas de logs e backups.</p>';
            echo '</div>';
            echo '<button type="submit" class="btn btn-primary">Criar backup completo</button>';
            echo '</div>';
            echo '</form>';
            echo '</div>';

            if (empty($systemBackups)) {
                echo '<p class="muted">Nenhum backup completo encontrado.</p>';
                return;
            }

            echo '<div class="backup-list system-backup-list">';
            foreach ($systemBackups as $index => $backupFile) {
                $isLatest = $index === 0;
                $backupName = basename($backupFile);
                echo '<div class="backup-item">';
                echo '<div>';
                echo '<div class="backup-name">' . h($backupName) . '</div>';
                echo '<div class="backup-date">' . h(date('d/m/Y H:i:s', filemtime($backupFile))) . ' • ' . h(formatFileSizeBr(filesize($backupFile))) . '</div>';
                echo '</div>';
                echo '<div class="backup-actions">';
                echo '<a class="btn btn-secondary btn-small" href="?download_system_backup=' . urlencode($backupName) . '">Baixar</a>';

                if ($isLatest) {
                    echo '<span class="badge-protected">Protegido</span>';
                } else {
                    echo '<form method="post" data-confirm-message="Tem certeza que deseja apagar este backup completo?">';
                    echo twilioAuthCsrfInput();
                    echo '<input type="hidden" name="system_backup_action" value="delete_system_backup">';
                    echo '<input type="hidden" name="system_backup_name" value="' . h($backupName) . '">';
                    echo '<button type="submit" class="btn btn-danger btn-small">Apagar</button>';
                    echo '</form>';
                }

                echo '</div>';
                echo '</div>';
            }
            echo '</div>';
        }
    );
}

function renderRepeatFields($prefix, $item = array())
{
    $item = is_array($item) ? normalizeScheduledMessage($item) : normalizeScheduledMessage(array());
    $repeatEnabled = !empty($item['repeat_enabled']);
    $frequency = isset($item['repeat_frequency']) ? $item['repeat_frequency'] : 'daily';
    $interval = isset($item['repeat_interval']) ? (int)$item['repeat_interval'] : 1;
    $untilType = isset($item['repeat_until_type']) ? $item['repeat_until_type'] : 'never';
    $untilDate = '';

    if (!empty($item['repeat_until_date'])) {
        $time = strtotime((string)$item['repeat_until_date']);
        $untilDate = $time !== false ? date('Y-m-d', $time) : '';
    }

    $maxRuns = isset($item['repeat_max_runs']) ? (int)$item['repeat_max_runs'] : 0;

    echo '<div class="config-group repeat-settings scheduled-wide">';
    echo '<h3>Repetição</h3>';
    echo '<label class="check-option"><input type="checkbox" name="' . h($prefix) . '_repeat_enabled" value="1" ' . ($repeatEnabled ? 'checked' : '') . '> Ativar repetição</label>';
    echo '<div class="scheduled-form-grid repeat-grid">';
    echo '<div><label>Frequência</label><select name="' . h($prefix) . '_repeat_frequency">';
    echo '<option value="daily" ' . ($frequency === 'daily' ? 'selected' : '') . '>Diariamente</option>';
    echo '<option value="weekly" ' . ($frequency === 'weekly' ? 'selected' : '') . '>Semanalmente</option>';
    echo '<option value="monthly" ' . ($frequency === 'monthly' ? 'selected' : '') . '>Mensalmente</option>';
    echo '</select></div>';
    echo '<div><label>Repetir a cada</label><input type="number" min="1" max="365" name="' . h($prefix) . '_repeat_interval" value="' . h($interval) . '"></div>';
    echo '<div><label>Encerrar repetição</label><select name="' . h($prefix) . '_repeat_until_type">';
    echo '<option value="never" ' . ($untilType === 'never' ? 'selected' : '') . '>Nunca</option>';
    echo '<option value="after_count" ' . ($untilType === 'after_count' ? 'selected' : '') . '>Após X envios</option>';
    echo '<option value="until_date" ' . ($untilType === 'until_date' ? 'selected' : '') . '>Em uma data</option>';
    echo '</select></div>';
    echo '<div><label>Máximo de envios</label><input type="number" min="1" max="1000" name="' . h($prefix) . '_repeat_max_runs" value="' . h($maxRuns > 0 ? $maxRuns : '') . '" placeholder="Ex.: 6"></div>';
    echo '<div><label>Data final</label><input type="date" name="' . h($prefix) . '_repeat_until_date" value="' . h($untilDate) . '"></div>';
    echo '</div>';
    echo '<p class="muted">Se usar “Após X envios”, o número inclui o primeiro envio. Em “Enviar agora com repetição”, o envio imediato já conta como 1.</p>';
    echo '</div>';
}

function renderScheduledMessagesPanel($scheduledMessages, $templates)
{
    $activeSchedules = array();

    foreach ((array)$scheduledMessages as $item) {
        if (!isset($item['status']) || $item['status'] !== 'cancelled') {
            $activeSchedules[] = normalizeScheduledMessage($item);
        }
    }

    echo '<div class="scheduled-panel">';
    echo '<div class="scheduled-info-box msg msg-info">Os envios agendados usam modelos aprovados da Twilio. Para a execução automática funcionar, configure o cron do servidor para chamar <code>run_scheduled_messages.php</code> a cada minuto.</div>';

    echo '<details class="permissions-details-clean scheduled-create-details" open>';
    echo '<summary>Novo agendamento</summary>';
    echo '<form method="post" class="scheduled-form">';
    echo twilioAuthCsrfInput();
    echo '<input type="hidden" name="scheduled_action" value="create">';
    echo '<div class="scheduled-form-grid">';

    echo '<div class="config-group"><label>Modelo de mensagem</label><select name="scheduled_template_key" required><option value="">Selecione um modelo</option>';
    foreach ($templates as $key => $template) {
        echo '<option value="' . h($key) . '">' . h($template['label']) . '</option>';
    }
    echo '</select></div>';

    echo '<div class="config-group"><label>Data do primeiro envio</label><input type="date" name="scheduled_date" required></div>';
    echo '<div class="config-group"><label>Hora do primeiro envio</label><input type="time" name="scheduled_time" required></div>';
    echo '<div class="config-group"><label>Status</label><select name="scheduled_status"><option value="active">Ativo</option><option value="paused">Pausado</option></select></div>';
    echo '<div class="config-group scheduled-wide"><label>Destinatários</label><span class="config-description">Informe um número por linha. Exemplo: +5548999999999</span><textarea name="scheduled_numbers_text" rows="5" required></textarea></div>';
    echo '<div class="config-group scheduled-wide"><label>Observação interna</label><input type="text" name="scheduled_note" placeholder="Exemplo: Campanha Maio"></div>';
    renderRepeatFields('scheduled');
    echo '</div>';
    echo '<div class="actions"><button type="submit" class="btn btn-primary">Criar agendamento</button></div>';
    echo '</form>';
    echo '</details>';

    echo '<h3>Mensagens agendadas</h3>';

    if (empty($activeSchedules)) {
        echo '<p class="muted">Nenhum agendamento cadastrado.</p>';
        echo '</div>';
        return;
    }

    echo '<div class="scheduled-list">';

    foreach ($activeSchedules as $item) {
        $scheduleId = isset($item['id']) ? (string)$item['id'] : '';
        $templateKey = isset($item['template_key']) ? (string)$item['template_key'] : '';
        $templateLabel = isset($templates[$templateKey]['label']) ? $templates[$templateKey]['label'] : displayTemplateNameFromKey($templateKey);
        $numbers = isset($item['numbers']) && is_array($item['numbers']) ? $item['numbers'] : array();
        $status = isset($item['status']) ? (string)$item['status'] : 'active';
        $scheduledAt = isset($item['scheduled_at']) ? (string)$item['scheduled_at'] : '';
        $nextRunAt = !empty($item['next_run_at']) ? (string)$item['next_run_at'] : $scheduledAt;
        $time = strtotime($scheduledAt);
        $nextTime = strtotime($nextRunAt);
        $dateValue = $nextTime !== false ? date('Y-m-d', $nextTime) : ($time !== false ? date('Y-m-d', $time) : '');
        $timeValue = $nextTime !== false ? date('H:i', $nextTime) : ($time !== false ? date('H:i', $time) : '');
        $numbersText = implode("\n", $numbers);
        $detailId = 'scheduled-details-' . preg_replace('/[^a-zA-Z0-9_-]+/', '-', $scheduleId);
        $canEditSchedule = in_array($status, array('active', 'paused', 'failed', 'processing'), true);

        echo '<div class="scheduled-item">';
        echo '<div class="scheduled-summary">';
        echo '<div>';
        echo '<strong>' . h($templateLabel) . '</strong>';
        echo '<div class="muted">Primeiro envio: ' . h($time !== false ? date('d/m/Y H:i', $time) : $scheduledAt) . ' • Próximo envio: ' . h($nextTime !== false ? date('d/m/Y H:i', $nextTime) : $nextRunAt) . ' • ' . h(count($numbers)) . ' destinatário(s)</div>';
        echo '<div class="muted">' . h(formatScheduledRepeatLabel($item)) . ' • Envios realizados: ' . h((int)$item['repeat_run_count']) . '</div>';
        if (!empty($item['note'])) {
            echo '<div class="muted">' . h($item['note']) . '</div>';
        }
        if (!empty($item['last_error'])) {
            echo '<div class="msg msg-error">' . h($item['last_error']) . '</div>';
        }
        echo '</div>';
        echo '<div class="scheduled-actions">';
        echo '<span class="scheduled-status scheduled-status-' . h($status) . '">' . h(formatScheduledStatusLabel($status)) . '</span>';
        echo '<button type="button" class="btn btn-secondary btn-small" data-config-subblock-toggle="' . h($detailId) . '" data-closed-text="Editar" data-opened-text="Ocultar">Editar</button>';
        echo '</div>';
        echo '</div>';

        echo '<div id="' . h($detailId) . '" class="scheduled-details hidden-row">';

        if ($canEditSchedule) {
            echo '<form method="post" class="scheduled-form">';
            echo twilioAuthCsrfInput();
            echo '<input type="hidden" name="scheduled_action" value="update">';
            echo '<input type="hidden" name="scheduled_id" value="' . h($scheduleId) . '">';
            echo '<div class="scheduled-form-grid">';

            echo '<div class="config-group"><label>Modelo de mensagem</label><select name="scheduled_template_key" required><option value="">Selecione um modelo</option>';
            foreach ($templates as $key => $template) {
                echo '<option value="' . h($key) . '" ' . ($templateKey === $key ? 'selected' : '') . '>' . h($template['label']) . '</option>';
            }
            echo '</select></div>';

            echo '<div class="config-group"><label>Próxima data de envio</label><input type="date" name="scheduled_date" value="' . h($dateValue) . '" required></div>';
            echo '<div class="config-group"><label>Próxima hora de envio</label><input type="time" name="scheduled_time" value="' . h($timeValue) . '" required></div>';
            echo '<div class="config-group"><label>Status</label><select name="scheduled_status"><option value="active" ' . ($status === 'active' ? 'selected' : '') . '>Ativo</option><option value="paused" ' . ($status === 'paused' ? 'selected' : '') . '>Pausado</option></select></div>';
            echo '<div class="config-group scheduled-wide"><label>Destinatários</label><textarea name="scheduled_numbers_text" rows="5" required>' . h($numbersText) . '</textarea></div>';
            echo '<div class="config-group scheduled-wide"><label>Observação interna</label><input type="text" name="scheduled_note" value="' . h(isset($item['note']) ? $item['note'] : '') . '"></div>';
            renderRepeatFields('scheduled', $item);
            echo '</div>';
            echo '<div class="scheduled-edit-actions">';
            echo '<button type="submit" class="btn btn-primary btn-small">Salvar alterações</button>';
            echo '</form>';
            echo '<form method="post" data-confirm-message="Tem certeza que deseja apagar este agendamento?">' . twilioAuthCsrfInput() . '<input type="hidden" name="scheduled_action" value="cancel"><input type="hidden" name="scheduled_id" value="' . h($scheduleId) . '"><button type="submit" class="btn btn-danger btn-small">Apagar</button></form>';
            echo '</div>';
        } else {
            echo '<p class="muted">Este agendamento já foi finalizado e não pode ser editado.</p>';
        }

        echo '</div>';
        echo '</div>';
    }

    echo '</div>';
    echo '</div>';
}


function buildChatbotQuestionsFromPost($postQuestions, $newQuestion = array(), $newQuestions = array())
{
    $questions = array();

    foreach ((array)$postQuestions as $question) {
        if (!is_array($question)) {
            continue;
        }

        if (isset($question['delete']) && (string)$question['delete'] === '1') {
            continue;
        }

        $questions[] = array(
            'id' => isset($question['id']) ? (string)$question['id'] : '',
            'field_key' => isset($question['field_key']) ? (string)$question['field_key'] : '',
            'label' => isset($question['label']) ? trim((string)$question['label']) : '',
            'question' => isset($question['question']) ? trim((string)$question['question']) : '',
            'validation' => isset($question['validation']) ? (string)$question['validation'] : 'texto',
            'required' => isset($question['required']) && (string)$question['required'] === '1',
            'active' => isset($question['active']) && (string)$question['active'] === '1',
            'order' => isset($question['order']) ? (int)$question['order'] : 0,
            'is_core' => isset($question['is_core']) && (string)$question['is_core'] === '1'
        );
    }

    $newLabel = isset($newQuestion['label']) ? trim((string)$newQuestion['label']) : '';
    $newQuestionText = isset($newQuestion['question']) ? trim((string)$newQuestion['question']) : '';
    $newFieldKey = isset($newQuestion['field_key']) ? trim((string)$newQuestion['field_key']) : '';

    if ($newLabel !== '' || $newQuestionText !== '' || $newFieldKey !== '') {
        $questions[] = array(
            'id' => isset($newQuestion['id']) ? (string)$newQuestion['id'] : $newFieldKey,
            'field_key' => $newFieldKey,
            'label' => $newLabel,
            'question' => $newQuestionText,
            'validation' => isset($newQuestion['validation']) ? (string)$newQuestion['validation'] : 'texto',
            'required' => isset($newQuestion['required']) && (string)$newQuestion['required'] === '1',
            'active' => isset($newQuestion['active']) && (string)$newQuestion['active'] === '1',
            'order' => isset($newQuestion['order']) ? (int)$newQuestion['order'] : 999,
            'is_core' => false
        );
    }

    foreach ((array)$newQuestions as $bulkQuestion) {
        if (!is_array($bulkQuestion)) {
            continue;
        }

        $bulkLabel = isset($bulkQuestion['label']) ? trim((string)$bulkQuestion['label']) : '';
        $bulkQuestionText = isset($bulkQuestion['question']) ? trim((string)$bulkQuestion['question']) : '';
        $bulkFieldKey = isset($bulkQuestion['field_key']) ? trim((string)$bulkQuestion['field_key']) : '';

        if ($bulkLabel === '' && $bulkQuestionText === '' && $bulkFieldKey === '') {
            continue;
        }

        $questions[] = array(
            'id' => isset($bulkQuestion['id']) ? (string)$bulkQuestion['id'] : $bulkFieldKey,
            'field_key' => $bulkFieldKey,
            'label' => $bulkLabel,
            'question' => $bulkQuestionText,
            'validation' => isset($bulkQuestion['validation']) ? (string)$bulkQuestion['validation'] : 'texto',
            'required' => isset($bulkQuestion['required']) && (string)$bulkQuestion['required'] === '1',
            'active' => isset($bulkQuestion['active']) && (string)$bulkQuestion['active'] === '1',
            'order' => isset($bulkQuestion['order']) ? (int)$bulkQuestion['order'] : 999,
            'is_core' => false
        );
    }

    return $questions;
}

function buildChatbotFlowsFromPost($postFlows, $newFlow = array())
{
    $flows = array();

    foreach ((array)$postFlows as $flow) {
        if (!is_array($flow)) {
            continue;
        }

        if (isset($flow['delete']) && (string)$flow['delete'] === '1') {
            continue;
        }

        $flows[] = array(
            'id' => isset($flow['id']) ? (string)$flow['id'] : '',
            'label' => isset($flow['label']) ? trim((string)$flow['label']) : '',
            'aliases' => isset($flow['aliases']) ? chatbotAliasesToText($flow['aliases']) : '',
            'action' => isset($flow['action']) ? (string)$flow['action'] : 'qualify',
            'active' => isset($flow['active']) && (string)$flow['active'] === '1',
            'order' => isset($flow['order']) ? (int)$flow['order'] : 0,
            'intro' => isset($flow['intro']) ? trim((string)$flow['intro']) : '',
            'response' => isset($flow['response']) ? trim((string)$flow['response']) : '',
            'url' => isset($flow['url']) ? trim((string)$flow['url']) : '',
            'final_message' => isset($flow['final_message']) ? trim((string)$flow['final_message']) : '',
            'show_attendant_link' => isset($flow['show_attendant_link']) && (string)$flow['show_attendant_link'] === '1',
            'questions' => buildChatbotQuestionsFromPost(
                isset($flow['questions']) && is_array($flow['questions']) ? $flow['questions'] : array(),
                isset($flow['new_question']) && is_array($flow['new_question']) ? $flow['new_question'] : array(),
                isset($flow['new_questions']) && is_array($flow['new_questions']) ? $flow['new_questions'] : array()
            )
        );
    }

    $newLabel = isset($newFlow['label']) ? trim((string)$newFlow['label']) : '';
    $newAliases = isset($newFlow['aliases']) ? trim((string)$newFlow['aliases']) : '';

    if ($newLabel !== '' || $newAliases !== '') {
        $flows[] = array(
            'id' => isset($newFlow['id']) ? (string)$newFlow['id'] : $newLabel,
            'label' => $newLabel,
            'aliases' => $newAliases,
            'action' => isset($newFlow['action']) ? (string)$newFlow['action'] : 'qualify',
            'active' => isset($newFlow['active']) && (string)$newFlow['active'] === '1',
            'order' => isset($newFlow['order']) ? (int)$newFlow['order'] : 999,
            'intro' => isset($newFlow['intro']) ? trim((string)$newFlow['intro']) : '',
            'response' => isset($newFlow['response']) ? trim((string)$newFlow['response']) : '',
            'url' => isset($newFlow['url']) ? trim((string)$newFlow['url']) : '',
            'final_message' => isset($newFlow['final_message']) ? trim((string)$newFlow['final_message']) : '',
            'show_attendant_link' => isset($newFlow['show_attendant_link']) && (string)$newFlow['show_attendant_link'] === '1',
            'questions' => getDefaultChatbotQuestions()
        );
    }

    return $flows;
}

function renderValidationSelect($name, $selected)
{
    $options = getChatbotValidationOptions();
    echo '<select name="' . h($name) . '">';
    foreach ($options as $value => $label) {
        echo '<option value="' . h($value) . '" ' . ((string)$selected === (string)$value ? 'selected' : '') . '>' . h($label) . '</option>';
    }
    echo '</select>';
}

function renderNewChatbotQuestionFields($prefix, $totalQuestions, $index = 0, $isTemplate = false)
{
    $defaultOrder = ($totalQuestions + 1 + (is_numeric($index) ? (int)$index : 0)) * 10;

    echo '<div class="chatbot-add-question-item">';
    echo '<div class="chatbot-add-question-item-head">';
    echo '<strong>Nova pergunta</strong>';
    echo '<button type="button" class="btn btn-secondary btn-small" data-remove-chatbot-question>Remover</button>';
    echo '</div>';
    echo '<div class="config-grid">';
    echo '<div class="config-group"><label>ID interno</label><input type="text" name="' . h($prefix) . '[id]" placeholder="melhor_horario"></div>';
    echo '<div class="config-group"><label>Variável / campo</label><input type="text" name="' . h($prefix) . '[field_key]" placeholder="melhor_horario"></div>';
    echo '<div class="config-group"><label>Nome de exibição</label><input type="text" name="' . h($prefix) . '[label]" placeholder="Melhor horário"></div>';
    echo '<div class="config-group"><label>Posição da pergunta</label><select name="' . h($prefix) . '[order]">';
    for ($position = 1; $position <= $totalQuestions + 10; $position++) {
        $value = $position * 10;
        echo '<option value="' . h($value) . '" ' . ($value === $defaultOrder ? 'selected' : '') . '>' . h($position . 'ª pergunta') . '</option>';
    }
    echo '</select></div>';
    echo '<div class="config-group"><label>Validação</label>';
    renderValidationSelect($prefix . '[validation]', 'texto');
    echo '</div>';
    echo '<div class="config-group"><label>Texto da pergunta</label><textarea name="' . h($prefix) . '[question]" rows="3" placeholder="Qual é o melhor horário para contato?"></textarea></div>';
    echo '</div>';
    echo '<input type="hidden" name="' . h($prefix) . '[active]" value="0">';
    echo '<label class="check-option"><input type="checkbox" name="' . h($prefix) . '[active]" value="1" checked><span>Ativa</span></label>';
    echo '<input type="hidden" name="' . h($prefix) . '[required]" value="0">';
    echo '<label class="check-option"><input type="checkbox" name="' . h($prefix) . '[required]" value="1"><span>Obrigatória</span></label>';
    echo '</div>';
}

function renderChatbotQuestionFields($questions, $baseName)
{
    $questions = array_values((array)$questions);
    $totalQuestions = count($questions);

    echo '<div class="chatbot-questions-list">';

    if ($totalQuestions === 0) {
        echo '<div class="msg msg-info">Esta opção ainda não possui perguntas. Use o bloco abaixo para adicionar a primeira pergunta de qualificação.</div>';
    }

    foreach ($questions as $index => $question) {
        $id = isset($question['id']) ? (string)$question['id'] : (isset($question['key']) ? (string)$question['key'] : '');
        $fieldKey = isset($question['field_key']) ? (string)$question['field_key'] : (isset($question['data_key']) ? (string)$question['data_key'] : $id);
        $label = isset($question['label']) ? (string)$question['label'] : $fieldKey;
        $order = isset($question['order']) ? (int)$question['order'] : (($index + 1) * 10);
        $active = array_key_exists('active', $question) ? !empty($question['active']) : !empty($question['enabled']);
        $required = array_key_exists('required', $question) ? !empty($question['required']) : true;
        $isCore = !empty($question['is_core']);
        $questionText = isset($question['question']) ? (string)$question['question'] : '';
        $validation = isset($question['validation']) ? (string)$question['validation'] : 'texto';
        $prefix = $baseName . '[questions][' . $index . ']';
        $selectedPosition = (int)round($order / 10);

        if ($selectedPosition < 1 || $selectedPosition > max(1, $totalQuestions)) {
            $selectedPosition = $index + 1;
        }

        echo '<details class="permissions-details-clean chatbot-question-details">';
        echo '<summary>' . h(($index + 1) . '. ' . ($label !== '' ? $label : 'Pergunta sem nome'));
        echo $active ? ' <span class="badge-ok">Ativa</span>' : ' <span class="badge-inactive">Inativa</span>';
        echo $isCore ? ' <span class="badge-protected">Principal</span>' : ' <span class="badge-current-user">Personalizada</span>';
        echo '</summary>';

        echo '<div class="permissions-box permissions-box-clean chatbot-question-body">';
        echo '<input type="hidden" name="' . h($prefix) . '[is_core]" value="' . ($isCore ? '1' : '0') . '">';
        echo '<div class="config-grid">';
        echo '<div class="config-group"><label>ID interno</label><input type="text" name="' . h($prefix) . '[id]" value="' . h($id) . '"></div>';
        echo '<div class="config-group"><label>Variável / campo</label><input type="text" name="' . h($prefix) . '[field_key]" value="' . h($fieldKey) . '"></div>';
        echo '<div class="config-group"><label>Nome de exibição</label><input type="text" name="' . h($prefix) . '[label]" value="' . h($label) . '"></div>';
        echo '<div class="config-group"><label>Posição da pergunta</label><select name="' . h($prefix) . '[order]">';
        for ($position = 1; $position <= max(1, $totalQuestions); $position++) {
            $value = $position * 10;
            echo '<option value="' . h($value) . '" ' . ($position === $selectedPosition ? 'selected' : '') . '>' . h($position . 'ª pergunta') . '</option>';
        }
        echo '</select></div>';
        echo '<div class="config-group"><label>Validação</label>';
        renderValidationSelect($prefix . '[validation]', $validation);
        echo '</div>';
        echo '<div class="config-group"><label>Status</label>';
        echo '<input type="hidden" name="' . h($prefix) . '[active]" value="0">';
        echo '<label class="check-option"><input type="checkbox" name="' . h($prefix) . '[active]" value="1" ' . ($active ? 'checked' : '') . '><span>Ativa</span></label>';
        echo '<input type="hidden" name="' . h($prefix) . '[required]" value="0">';
        echo '<label class="check-option"><input type="checkbox" name="' . h($prefix) . '[required]" value="1" ' . ($required ? 'checked' : '') . '><span>Obrigatória</span></label>';
        echo '</div>';
        echo '<div class="config-group"><label>Texto da pergunta</label><textarea name="' . h($prefix) . '[question]" rows="3">' . h($questionText) . '</textarea></div>';
        echo '</div>';
        echo '<div class="config-save-strip"><span>Excluir esta pergunta remove o campo dos próximos leads deste fluxo.</span><label class="remove-template-box"><input type="checkbox" name="' . h($prefix) . '[delete]" value="1"> Excluir esta pergunta</label></div>';
        echo '</div>';
        echo '</details>';
    }

    echo '</div>';

    $newPrefixBase = $baseName . '[new_questions]';
    echo '<div class="chatbot-add-question-box" data-chatbot-add-question-box>';
    echo '<h5>Adicionar nova pergunta</h5>';
    echo '<p>Clique em Adicionar nova pergunta quantas vezes precisar. Depois clique em Salvar chatbot para gravar tudo de uma vez.</p>';
    echo '<div data-chatbot-new-questions>';
    renderNewChatbotQuestionFields($newPrefixBase . '[0]', $totalQuestions, 0);
    echo '</div>';
    echo '<template data-chatbot-question-template>';
    renderNewChatbotQuestionFields($newPrefixBase . '[__INDEX__]', $totalQuestions, '__INDEX__', true);
    echo '</template>';
    echo '<button type="button" class="btn btn-secondary btn-small" data-add-chatbot-question>Adicionar nova pergunta</button>';
    echo '</div>';
}

function renderChatbotFlowsEditor($chatbotFlows)
{
    $flows = array_values((array)$chatbotFlows);
    $totalFlows = count($flows);

    echo '<div class="new-template-box chatbot-flows-box">';
    echo '<h3>Menu e fluxos do chatbot</h3>';
    echo '<p class="muted">Configure as opções exibidas ao lead e as perguntas específicas de cada opção.</p>';

    foreach ($flows as $index => $flow) {
        $id = isset($flow['id']) ? (string)$flow['id'] : '';
        $label = isset($flow['label']) ? (string)$flow['label'] : $id;
        $aliases = chatbotAliasesToText(isset($flow['aliases']) ? $flow['aliases'] : array());
        $action = isset($flow['action']) ? (string)$flow['action'] : 'qualify';
        $active = array_key_exists('active', $flow) ? !empty($flow['active']) : true;
        $order = isset($flow['order']) ? (int)$flow['order'] : (($index + 1) * 10);
        $selectedPosition = (int)round($order / 10);
        $prefix = 'chatbot_flows[' . $index . ']';
        $flowQuestions = isset($flow['questions']) && is_array($flow['questions']) ? $flow['questions'] : array();
        $activeQuestionCount = 0;

        foreach ($flowQuestions as $flowQuestion) {
            if (!is_array($flowQuestion) || !array_key_exists('active', $flowQuestion) || !empty($flowQuestion['active'])) {
                $activeQuestionCount++;
            }
        }

        if ($selectedPosition < 1 || $selectedPosition > max(1, $totalFlows)) {
            $selectedPosition = $index + 1;
        }

        echo '<details class="permissions-details-clean chatbot-flow-details">';
        echo '<summary>' . h(($index + 1) . '. ' . ($label !== '' ? $label : 'Opção sem nome'));
        echo $active ? ' <span class="badge-ok">Ativa</span>' : ' <span class="badge-inactive">Inativa</span>';
        echo ' <span class="badge-current-user">' . h($action === 'qualify' ? 'Qualificação' : ($action === 'link' ? 'Link' : ($action === 'attendant' ? 'Atendente' : 'Mensagem'))) . '</span>';
        if ($action === 'qualify') {
            echo ' <span class="badge-protected">' . h($activeQuestionCount . ' perguntas') . '</span>';
        }
        echo '</summary>';
        echo '<div class="permissions-box permissions-box-clean chatbot-question-body">';
        echo '<div class="chatbot-flow-section-title">Configuração da opção do menu</div>';
        echo '<div class="config-grid">';
        echo '<div class="config-group"><label>ID interno</label><input type="text" name="' . h($prefix) . '[id]" value="' . h($id) . '"></div>';
        echo '<div class="config-group"><label>Nome no menu</label><input type="text" name="' . h($prefix) . '[label]" value="' . h($label) . '"></div>';
        echo '<div class="config-group"><label>Palavras aceitas</label><span class="config-description">Separe por vírgula. Inclua o número da opção.</span><input type="text" name="' . h($prefix) . '[aliases]" value="' . h($aliases) . '"></div>';
        echo '<div class="config-group"><label>Posição no menu</label><select name="' . h($prefix) . '[order]">';
        for ($position = 1; $position <= max(1, $totalFlows); $position++) {
            $value = $position * 10;
            echo '<option value="' . h($value) . '" ' . ($position === $selectedPosition ? 'selected' : '') . '>' . h($position . 'ª opção') . '</option>';
        }
        echo '</select></div>';
        echo '<div class="config-group"><label>Ação</label><select name="' . h($prefix) . '[action]">';
        foreach (array('qualify' => 'Fazer perguntas', 'link' => 'Enviar link', 'message' => 'Enviar mensagem', 'attendant' => 'Falar com atendente') as $value => $text) {
            echo '<option value="' . h($value) . '" ' . ($action === $value ? 'selected' : '') . '>' . h($text) . '</option>';
        }
        echo '</select></div>';
        echo '<div class="config-group"><label>Status</label>';
        echo '<input type="hidden" name="' . h($prefix) . '[active]" value="0">';
        echo '<label class="check-option"><input type="checkbox" name="' . h($prefix) . '[active]" value="1" ' . ($active ? 'checked' : '') . '><span>Ativa</span></label>';
        echo '<input type="hidden" name="' . h($prefix) . '[show_attendant_link]" value="0">';
        echo '<label class="check-option"><input type="checkbox" name="' . h($prefix) . '[show_attendant_link]" value="1" ' . (!empty($flow['show_attendant_link']) ? 'checked' : '') . '><span>Link de atendente no final</span></label>';
        echo '</div>';
        echo '<div class="config-group"><label>Mensagem antes das perguntas</label><textarea name="' . h($prefix) . '[intro]" rows="3">' . h(isset($flow['intro']) ? $flow['intro'] : '') . '</textarea></div>';
        echo '<div class="config-group"><label>Resposta fixa ou texto do link</label><textarea name="' . h($prefix) . '[response]" rows="3">' . h(isset($flow['response']) ? $flow['response'] : '') . '</textarea></div>';
        echo '<div class="config-group"><label>URL</label><input type="text" name="' . h($prefix) . '[url]" value="' . h(isset($flow['url']) ? $flow['url'] : '') . '"></div>';
        echo '<div class="config-group"><label>Mensagem final específica</label><span class="config-description">Opcional. Use {resumo} para posicionar o resumo das perguntas desta opção. Também aceita {tipo}, {nome}, {email}, {destino}, {viajantes}, {origem}, {investimento}.</span><textarea name="' . h($prefix) . '[final_message]" rows="4">' . h(isset($flow['final_message']) ? $flow['final_message'] : '') . '</textarea></div>';
        echo '</div>';
        echo '<div class="config-save-strip"><span>Excluir esta opção remove o item do menu.</span><label class="remove-template-box"><input type="checkbox" name="' . h($prefix) . '[delete]" value="1"> Excluir esta opção</label></div>';
        echo '<div class="chatbot-flow-questions-panel">';
        echo '<div class="chatbot-flow-questions-head">';
        echo '<div>';
        echo '<h4>Perguntas de qualificação desta opção</h4>';
        echo '<p>Estas perguntas serão usadas somente quando o lead escolher esta opção e a ação estiver como Fazer perguntas.</p>';
        echo '</div>';
        echo '<span class="badge-protected">' . h($activeQuestionCount . ' ativas') . '</span>';
        echo '</div>';
        if ($action !== 'qualify') {
            echo '<div class="msg msg-info">Para usar estas perguntas, altere a ação desta opção para Fazer perguntas.</div>';
        }
        renderChatbotQuestionFields($flowQuestions, $prefix);
        echo '</div>';
        echo '</div>';
        echo '</details>';
    }

    echo '<details class="permissions-details-clean create-user-details-clean chatbot-flow-details">';
    echo '<summary>Adicionar nova opção ao menu</summary>';
    echo '<div class="permissions-box permissions-box-clean chatbot-question-body"><div class="config-grid">';
    echo '<div class="config-group"><label>ID interno</label><input type="text" name="new_chatbot_flow[id]" placeholder="vistos"></div>';
    echo '<div class="config-group"><label>Nome no menu</label><input type="text" name="new_chatbot_flow[label]" placeholder="Vistos"></div>';
    echo '<div class="config-group"><label>Palavras aceitas</label><input type="text" name="new_chatbot_flow[aliases]" placeholder="10, vistos, visto"></div>';
    echo '<div class="config-group"><label>Posição no menu</label><select name="new_chatbot_flow[order]">';
    for ($position = 1; $position <= $totalFlows + 1; $position++) {
        $value = $position * 10;
        echo '<option value="' . h($value) . '" ' . ($position === $totalFlows + 1 ? 'selected' : '') . '>' . h($position . 'ª opção') . '</option>';
    }
    echo '</select></div>';
    echo '<div class="config-group"><label>Ação</label><select name="new_chatbot_flow[action]"><option value="qualify">Fazer perguntas</option><option value="link">Enviar link</option><option value="message">Enviar mensagem</option><option value="attendant">Falar com atendente</option></select></div>';
    echo '<div class="config-group"><label>Status</label><input type="hidden" name="new_chatbot_flow[active]" value="0"><label class="check-option"><input type="checkbox" name="new_chatbot_flow[active]" value="1" checked><span>Ativa</span></label><input type="hidden" name="new_chatbot_flow[show_attendant_link]" value="0"><label class="check-option"><input type="checkbox" name="new_chatbot_flow[show_attendant_link]" value="1" checked><span>Link de atendente no final</span></label></div>';
    echo '<div class="config-group"><label>Mensagem antes das perguntas</label><textarea name="new_chatbot_flow[intro]" rows="3"></textarea></div>';
    echo '<div class="config-group"><label>Resposta fixa ou texto do link</label><textarea name="new_chatbot_flow[response]" rows="3"></textarea></div>';
    echo '<div class="config-group"><label>URL</label><input type="text" name="new_chatbot_flow[url]" placeholder="https://"></div>';
    echo '<div class="config-group"><label>Mensagem final específica</label><span class="config-description">Opcional. Use {resumo} para posicionar o resumo das perguntas desta opção.</span><textarea name="new_chatbot_flow[final_message]" rows="4"></textarea></div>';
    echo '</div></div></details>';
    echo '</div>';
}

function renderChatbotQuestionsEditor($chatbotQuestions, $chatbotQuestionTemplates = array())
{
    $questions = array_values((array)$chatbotQuestions);
    $totalQuestions = count($questions);

    echo '<div class="new-template-box chatbot-questions-box">';
    echo '<h3>Perguntas de qualificação</h3>';
    echo '<p class="muted">Configure as perguntas do chatbot. Ao salvar alterações estruturais, o CSV de leads atual será salvo em backup e um novo CSV será criado com as colunas das perguntas ativas.</p>';

    if (!empty($chatbotQuestionTemplates)) {
        echo '<div class="config-group chatbot-template-apply-box">';
        echo '<label>Modelo de perguntas por setor</label>';
        echo '<div class="msg msg-info">Ao aplicar um novo modelo, as perguntas atuais do chatbot serão substituídas pelas perguntas padrão do setor escolhido. Ao salvar, o CSV atual de leads será salvo em backup e um novo CSV será criado com as colunas do novo modelo. Confirme essa ação somente se quiser continuar.</div>';
        echo '<div class="config-grid">';
        echo '<div class="config-field">';
        echo '<select name="chatbot_template_apply">';
        echo '<option value="">Selecione um modelo</option>';
        foreach ($chatbotQuestionTemplates as $templateKey => $template) {
            $label = isset($template['label']) ? (string)$template['label'] : (string)$templateKey;
            echo '<option value="' . h($templateKey) . '">' . h($label) . '</option>';
        }
        echo '</select>';
        echo '</div>';
        echo '<div class="config-field">';
        echo '<button type="submit" class="btn btn-secondary" name="apply_chatbot_template" value="1" onclick="var selectedTemplate=this.form.querySelector(\'[name=\\\"chatbot_template_apply\\\"]\'); if(!selectedTemplate || selectedTemplate.value===\'\'){alert(\'Selecione um modelo de perguntas antes de continuar.\'); return false;} return confirm(\'Atenção: ao aplicar este modelo, as perguntas atuais do chatbot serão substituídas pelo modelo selecionado. Ao salvar, o CSV atual de leads será salvo em backup e um novo CSV será criado com as novas colunas. Deseja continuar?\');">Aplicar modelo selecionado</button>';
        echo '</div>';
        echo '</div>';
        echo '</div>';
    }

    echo '<div class="chatbot-questions-list">';

    foreach ($questions as $index => $question) {
        $id = isset($question['id']) ? (string)$question['id'] : (isset($question['key']) ? (string)$question['key'] : '');
        $fieldKey = isset($question['field_key']) ? (string)$question['field_key'] : (isset($question['data_key']) ? (string)$question['data_key'] : $id);
        $label = isset($question['label']) ? (string)$question['label'] : $fieldKey;
        $order = isset($question['order']) ? (int)$question['order'] : (($index + 1) * 10);
        $active = array_key_exists('active', $question) ? !empty($question['active']) : !empty($question['enabled']);
        $required = array_key_exists('required', $question) ? !empty($question['required']) : true;
        $isCore = !empty($question['is_core']);
        $questionText = isset($question['question']) ? (string)$question['question'] : '';
        $validation = isset($question['validation']) ? (string)$question['validation'] : 'texto';
        $prefix = 'chatbot_questions[' . $index . ']';
        $selectedPosition = (int)round($order / 10);

        if ($selectedPosition < 1) {
            $selectedPosition = $index + 1;
        }

        if ($selectedPosition > max(1, $totalQuestions)) {
            $selectedPosition = $index + 1;
        }

        echo '<details class="permissions-details-clean chatbot-question-details">';
        echo '<summary>';
        echo h(($index + 1) . '. ' . ($label !== '' ? $label : 'Pergunta sem nome'));
        echo $active ? ' <span class="badge-ok">Ativa</span>' : ' <span class="badge-inactive">Inativa</span>';
        echo $isCore ? ' <span class="badge-protected">Principal</span>' : ' <span class="badge-current-user">Personalizada</span>';
        echo '</summary>';

        echo '<div class="permissions-box permissions-box-clean chatbot-question-body">';
        echo '<input type="hidden" name="' . h($prefix) . '[is_core]" value="' . ($isCore ? '1' : '0') . '">';

        echo '<div class="config-grid">';
        echo '<div class="config-group"><label>ID interno</label><span class="config-description">Identificador único da pergunta. Use letras, números e underline.</span><input type="text" name="' . h($prefix) . '[id]" value="' . h($id) . '"></div>';
        echo '<div class="config-group"><label>Variável / campo</label><span class="config-description">Nome da coluna no CSV e da variável usada nas notificações.</span><input type="text" name="' . h($prefix) . '[field_key]" value="' . h($fieldKey) . '"></div>';
        echo '<div class="config-group"><label>Nome de exibição</label><span class="config-description">Nome mostrado no painel, resumo e notificações.</span><input type="text" name="' . h($prefix) . '[label]" value="' . h($label) . '"></div>';

        echo '<div class="config-group"><label>Posição da pergunta</label><span class="config-description">Escolha em qual posição esta pergunta aparecerá no atendimento.</span><select name="' . h($prefix) . '[order]">';
        for ($position = 1; $position <= max(1, $totalQuestions); $position++) {
            $value = $position * 10;
            echo '<option value="' . h($value) . '" ' . ($position === $selectedPosition ? 'selected' : '') . '>' . h($position . 'ª pergunta') . '</option>';
        }
        echo '</select></div>';

        echo '<div class="config-group"><label>Validação</label><span class="config-description">Define como a resposta será validada.</span>';
        renderValidationSelect($prefix . '[validation]', $validation);
        echo '</div>';

        echo '<div class="config-group"><label>Status</label>';
        echo '<input type="hidden" name="' . h($prefix) . '[active]" value="0">';
        echo '<label class="check-option"><input type="checkbox" name="' . h($prefix) . '[active]" value="1" ' . ($active ? 'checked' : '') . '><span>Ativa</span></label>';
        echo '<input type="hidden" name="' . h($prefix) . '[required]" value="0">';
        echo '<label class="check-option"><input type="checkbox" name="' . h($prefix) . '[required]" value="1" ' . ($required ? 'checked' : '') . '><span>Obrigatória</span></label>';
        echo '</div>';

        echo '<div class="config-group"><label>Texto da pergunta</label><span class="config-description">Mensagem enviada ao lead pelo WhatsApp.</span><textarea name="' . h($prefix) . '[question]" rows="3">' . h($questionText) . '</textarea></div>';
        echo '</div>';

        echo '<div class="config-save-strip">';
        echo '<span>Excluir esta pergunta remove a coluna correspondente do próximo CSV de leads.</span>';
        echo '<label class="remove-template-box"><input type="checkbox" name="' . h($prefix) . '[delete]" value="1"> Excluir esta pergunta</label>';
        echo '</div>';

        echo '</div>';
        echo '</details>';
    }

    echo '</div>';

    echo '<details class="permissions-details-clean create-user-details-clean chatbot-question-details">';
    echo '<summary>Adicionar nova pergunta</summary>';
    echo '<div class="permissions-box permissions-box-clean chatbot-question-body">';
    echo '<div class="config-grid">';
    echo '<div class="config-group"><label>ID interno</label><span class="config-description">Exemplo: melhor_horario</span><input type="text" name="new_chatbot_question[id]" placeholder="melhor_horario"></div>';
    echo '<div class="config-group"><label>Variável / campo</label><span class="config-description">Será usada como coluna no CSV.</span><input type="text" name="new_chatbot_question[field_key]" placeholder="melhor_horario"></div>';
    echo '<div class="config-group"><label>Nome de exibição</label><span class="config-description">Exemplo: Melhor horário</span><input type="text" name="new_chatbot_question[label]" placeholder="Melhor horário"></div>';

    echo '<div class="config-group"><label>Posição da pergunta</label><span class="config-description">Escolha onde a nova pergunta entrará.</span><select name="new_chatbot_question[order]">';
    for ($position = 1; $position <= $totalQuestions + 1; $position++) {
        $value = $position * 10;
        echo '<option value="' . h($value) . '" ' . ($position === $totalQuestions + 1 ? 'selected' : '') . '>' . h($position . 'ª pergunta') . '</option>';
    }
    echo '</select></div>';

    echo '<div class="config-group"><label>Validação</label>';
    renderValidationSelect('new_chatbot_question[validation]', 'texto');
    echo '</div>';
    echo '<div class="config-group"><label>Texto da pergunta</label><textarea name="new_chatbot_question[question]" rows="3" placeholder="Qual é o melhor horário para contato?"></textarea></div>';
    echo '</div>';

    echo '<input type="hidden" name="new_chatbot_question[active]" value="0">';
    echo '<label class="check-option"><input type="checkbox" name="new_chatbot_question[active]" value="1" checked><span>Ativa</span></label>';
    echo '<input type="hidden" name="new_chatbot_question[required]" value="0">';
    echo '<label class="check-option"><input type="checkbox" name="new_chatbot_question[required]" value="1"><span>Obrigatória</span></label>';
    echo '</div>';
    echo '</details>';

    echo '</div>';
}


function formatDynamicLeadColumnLabel($column, $chatbotQuestions)
{
    $standard = array(
        'timestamp' => 'Data',
        'from' => 'WhatsApp',
        'profile_name' => 'Perfil',
        'wa_id' => 'WA ID',
        'interest' => 'Tipo de solicitação'
    );

    if (isset($standard[$column])) {
        return $standard[$column];
    }

    foreach ((array)$chatbotQuestions as $question) {
        if (isset($question['field_key']) && (string)$question['field_key'] === (string)$column) {
            return isset($question['label']) && trim((string)$question['label']) !== '' ? (string)$question['label'] : (string)$column;
        }
    }

    return ucwords(str_replace('_', ' ', (string)$column));
}

function formatCustomAnswersForPanel($value)
{
    $value = trim((string)$value);

    if ($value === '') {
        return '';
    }

    $data = json_decode($value, true);

    if (!is_array($data)) {
        return $value;
    }

    $lines = array();

    foreach ($data as $fieldKey => $item) {
        if (is_array($item)) {
            $label = isset($item['label']) ? (string)$item['label'] : (string)$fieldKey;
            $answer = isset($item['answer']) ? (string)$item['answer'] : '';
        } else {
            $label = (string)$fieldKey;
            $answer = (string)$item;
        }

        $lines[] = $label . ': ' . ($answer !== '' ? $answer : '-');
    }

    return implode("
", $lines);
}

?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title><?php echo h($siteHeaderBrand . ' - ' . $sitePanelTitle); ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="css/twilio_sender_styles.css?v=20260615_1548">
</head>
<body>
<div class="wrap">

<?php require $headerPartialPath; ?>

<div
    id="lead-alert-config"
    data-alert-enabled="<?php echo h($browserLeadAlertEnabled === '1' && $canViewLeads ? '1' : '0'); ?>"
    data-notification-enabled="<?php echo h($browserLeadNotificationEnabled === '1' ? '1' : '0'); ?>"
    data-sound-enabled="<?php echo h($browserLeadSoundEnabled === '1' ? '1' : '0'); ?>"
    data-check-interval-minutes="<?php echo h((string)$browserLeadCheckIntervalMinutes); ?>"
    data-initial-lead-count="<?php echo h((string)$initialLeadCount); ?>"
    data-endpoint="check_new_leads.php"
></div>

<div class="app-shell">
    <aside class="side-nav" aria-label="Navegação principal">
        <div class="side-nav-title">Navegação</div>
        <nav class="side-nav-links">
            <?php if ($canSendMessages): ?>
                <a class="<?php echo $currentPage === 'send' ? 'active' : ''; ?>" href="?page=send">Enviar mensagens</a>
            <?php endif; ?>
            <?php if ($canViewLeads): ?>
                <a class="<?php echo $currentPage === 'leads' ? 'active' : ''; ?>" href="?page=leads">Leads</a>
            <?php endif; ?>
            <?php if ($canViewHistory): ?>
                <a class="<?php echo $currentPage === 'history' ? 'active' : ''; ?>" href="?page=history">Histórico</a>
            <?php endif; ?>
            <?php if ($canViewConfig): ?>
                <a class="<?php echo $currentPage === 'config' ? 'active' : ''; ?>" href="?page=config&config_page=chatbot">Configurações</a>
            <?php endif; ?>
            <?php if ($canManageBackups): ?>
                <a class="<?php echo $currentPage === 'backups' ? 'active' : ''; ?>" href="?page=backups">Backups</a>
            <?php endif; ?>
        </nav>
    </aside>

    <main class="app-main">

<?php if (!empty($messages)): ?>
    <div class="card compact">
        <h2>Mensagens do sistema</h2>
        <?php foreach ($messages as $message): ?>
            <div class="msg msg-<?php echo h($message['type']); ?>"><?php echo h($message['text']); ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if (!empty($configErrors)): ?>
    <div class="card compact">
        <h2>Problemas na configuração</h2>
        <?php foreach ($configErrors as $error): ?>
            <div class="msg msg-error"><?php echo h($error); ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($currentPage === 'send' && $canSendMessages): ?>
<div class="grid grid-2" id="send-panel">
    <div class="card">
        <h2>Enviar mensagens</h2>

        <form method="post" enctype="multipart/form-data">
            <?php echo twilioAuthCsrfInput(); ?>
            <input type="hidden" name="send_action" value="send_messages">
            <input type="hidden" name="preview_template" id="preview_template" value="0">

            <div class="form-section">
                <label for="template_key">Modelo</label>
                <select name="template_key" id="template_key" required onchange="document.getElementById('preview_template').value='1'; this.form.submit();">
                    <option value="">Selecione um modelo</option>
                    <?php foreach ($templates as $key => $template): ?>
                        <?php $statusLabel = isset($templateStatuses[$key]) && !empty($templateStatuses[$key]['ok']) ? 'Aprovado' : 'Erro'; ?>
                        <option value="<?php echo h($key); ?>" <?php echo $templateInput === $key ? 'selected' : ''; ?>>
                            <?php echo h($template['label'] . ' — ' . $statusLabel); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-section">
                <label for="send_numbers_text">Destinatários</label>
                <span class="help-text">Informe um número por linha. Exemplo: +5548999999999</span>
                <textarea name="send_numbers_text" id="send_numbers_text" rows="8" required placeholder="+5548999999999
+5548888888888"><?php echo h($numbersTextInput); ?></textarea>
            </div>

            <div class="form-section scheduled-send-options">
                <label for="send_delivery_mode">Tipo de envio</label>
                <select name="send_delivery_mode" id="send_delivery_mode">
                    <option value="send_now">Enviar agora</option>
                    <option value="send_now_repeat">Enviar agora com repetição</option>
                    <option value="schedule_once">Agendar envio</option>
                    <option value="schedule_repeat">Agendar envio com repetição</option>
                </select>
                <span class="help-text">Para envio agendado, preencha data e hora. Para repetição, configure a frequência abaixo.</span>
            </div>

            <div id="send-schedule-options" class="send-schedule-panel hidden-row">
                <div class="send-schedule-card">
                    <div class="send-schedule-card-head">
                        <h3>Opções de agendamento</h3>
                        <p>Configure quando esta mensagem deve ser enviada.</p>
                    </div>
                    <div class="send-schedule-grid">
                        <div class="config-field">
                            <label>Data do primeiro envio</label>
                            <input type="date" name="send_schedule_date">
                        </div>
                        <div class="config-field">
                            <label>Hora do primeiro envio</label>
                            <input type="time" name="send_schedule_time">
                        </div>
                        <div class="config-field send-schedule-wide">
                            <label>Observação interna</label>
                            <input type="text" name="send_schedule_note" placeholder="Exemplo: campanha recorrente">
                        </div>
                    </div>
                </div>
                <div class="send-repeat-panel repeat-settings hidden-row">
                    <div class="send-schedule-card-head">
                        <h3>Repetição</h3>
                        <p>Defina a frequência e quando a repetição deve terminar.</p>
                    </div>
                    <div class="send-repeat-grid">
                        <div class="config-field">
                            <label>Frequência</label>
                            <select name="send_repeat_frequency">
                                <option value="daily">Diariamente</option>
                                <option value="weekly">Semanalmente</option>
                                <option value="monthly">Mensalmente</option>
                            </select>
                        </div>
                        <div class="config-field">
                            <label>Repetir a cada</label>
                            <input type="number" name="send_repeat_interval" min="1" max="365" value="1">
                        </div>
                        <div class="config-field">
                            <label>Encerrar repetição</label>
                            <select name="send_repeat_until_type">
                                <option value="never">Nunca</option>
                                <option value="after_count">Após X envios</option>
                                <option value="until_date">Em uma data</option>
                            </select>
                        </div>
                        <div class="config-field">
                            <label>Máximo de envios</label>
                            <input type="number" name="send_repeat_max_runs" min="1" max="1000" placeholder="Ex.: 6">
                        </div>
                        <div class="config-field send-schedule-wide">
                            <label>Data final</label>
                            <input type="date" name="send_repeat_until_date">
                        </div>
                    </div>
                    <p class="muted">Em “Enviar agora com repetição”, o envio imediato já conta como o primeiro envio.</p>
                </div>
            </div>

            <div class="actions">
                <button type="submit" class="btn btn-primary" onclick="document.getElementById('preview_template').value='0';">Enviar modelo</button>
                <a class="btn btn-secondary" href="<?php echo h($refreshUrl); ?>">Atualizar status dos modelos</a>
            </div>
        </form>
    </div>

    <div class="card">
        <h2>Prévia do modelo</h2>

        <?php if ($templateInput === ''): ?>
            <p class="muted">Selecione um modelo para consultar a prévia.</p>
        <?php elseif ($templatePreview === null): ?>
            <p class="muted">Não foi possível consultar o modelo.</p>
        <?php elseif (!empty($templatePreview['ok'])): ?>
            <div class="preview-meta">
                <p><strong>Código SID:</strong> <?php echo h($templatePreview['sid']); ?></p>
                <p><strong>Nome:</strong> <?php echo h($templatePreview['friendly_name']); ?></p>
                <p><strong>Idioma:</strong> <?php echo h($templatePreview['language']); ?></p>
                <p><strong>Tipos:</strong> <?php echo h(implode(', ', $templatePreview['types'])); ?></p>
            </div>

            <?php $previewBody = !empty($templatePreview['whatsapp_body']) ? $templatePreview['whatsapp_body'] : $templatePreview['text']; ?>

            <?php if ($previewBody !== ''): ?>
                <h3>Corpo da mensagem</h3>
                <div class="phone-preview">
                    <div class="whatsapp-bubble"><?php echo h($previewBody); ?></div>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="msg msg-error"><?php echo h($templatePreview['message']); ?></div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php if ($currentPage === 'send' && !empty($results)): ?>
<div class="card">
    <h2>Resultado do envio</h2>
    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th>Número</th>
                <th>Situação</th>
                <th>Detalhe</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($results as $result): ?>
                <tr>
                    <td><?php echo h($result['number']); ?></td>
                    <td><?php echo $result['status'] === 'ok' ? '<span class="badge-ok">Enviado</span>' : '<span class="badge-erro">Erro</span>'; ?></td>
                    <td><?php echo h($result['detail']); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php foreach ($panelBlockOrder as $panelBlockKey): ?>

    <?php if ($currentPage === 'history' && $panelBlockKey === 'history' && $canViewHistory): ?>
        <div class="card" id="history-card">
            <div class="section-head">
                <div>
                    <h2>Histórico operacional</h2>
                    <p>Últimos envios realizados pelo painel.</p>
                </div>
                <div class="section-actions">
                    <button type="button" class="btn btn-secondary btn-small" id="toggle-history-content">Ocultar</button>
                    <?php if ($canDownloadCsv): ?>
                        <a class="btn btn-secondary btn-small" href="?download_history=1">Baixar histórico CSV</a>
                    <?php endif; ?>
                </div>
            </div>

            <div id="history-content">
                <?php if (empty($historyRows)): ?>
                    <p class="muted">Ainda não há registros.</p>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data-table paginated-table" data-page-size="10" data-table-id="history">
                            <thead>
                            <tr>
                                <th>Data</th>
                                <th>Modelo</th>
                                <th>Número</th>
                                <th>Situação</th>
                                <th>Detalhe</th>
                                <?php if ($canDeleteHistory): ?><th>Apagar</th><?php endif; ?>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($historyRows as $row): ?>
                                <tr>
                                    <td><?php echo h(formatShortDateBr($row['timestamp'])); ?></td>
                                    <td><?php echo h(displayTemplateNameFromKey($row['template_key'])); ?></td>
                                    <td><?php echo h(displayWhatsappNumber($row['number'])); ?></td>
                                    <td><?php echo $row['status'] === 'ok' ? '<span class="badge-ok">Enviado</span>' : '<span class="badge-erro">Erro</span>'; ?></td>
                                    <td><?php echo h($row['detail']); ?></td>
                                    <?php if ($canDeleteHistory): ?>
                                        <td>
                                            <form method="post" class="delete-row-form" data-confirm-message="Tem certeza que deseja apagar esta linha?">
                                                <?php echo twilioAuthCsrfInput(); ?>
                                                <input type="hidden" name="delete_action" value="delete_history_row">
                                                <input type="hidden" name="row_number" value="<?php echo h(isset($row['_csv_line_number']) ? $row['_csv_line_number'] : 0); ?>">
                                                <button type="submit" class="btn btn-danger btn-small">Apagar</button>
                                            </form>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="pagination" data-pagination-for="history"></div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($currentPage === 'leads' && $panelBlockKey === 'leads' && $canViewLeads): ?>
        <div class="card" id="leads-card">
            <div class="section-head">
                <div>
                    <h2>Leads capturados</h2>
                    <p>Lista comercial resumida dos leads gerados.</p>
                </div>
                <div class="section-actions">
                    <button type="button" class="btn btn-secondary btn-small" id="toggle-leads-content">Ocultar</button>
                    <?php if ($canDownloadCsv): ?>
                        <a class="btn btn-secondary btn-small" href="?download_leads=1">Baixar leads CSV</a>
                    <?php endif; ?>
                </div>
            </div>

            <div id="leads-content">
                <?php if (empty($leadRows)): ?>
                    <p class="muted">Ainda não há leads capturados.</p>
                <?php else: ?>
                    <?php
                    $leadColumns = array();
                    foreach ($leadRows as $leadRowForColumns) {
                        foreach ($leadRowForColumns as $leadColumnKey => $leadColumnValue) {
                            if (strpos((string)$leadColumnKey, '_') === 0) {
                                continue;
                            }
                            if (!in_array($leadColumnKey, $leadColumns, true)) {
                                $leadColumns[] = $leadColumnKey;
                            }
                        }
                    }
                    ?>

                    <div class="table-wrap">
                        <table class="data-table paginated-table" data-page-size="10" data-table-id="leads">
                            <thead>
                            <tr>
                                <?php foreach ($leadColumns as $leadColumn): ?>
                                    <th><?php echo h(formatDynamicLeadColumnLabel($leadColumn, $chatbotLeadQuestions)); ?></th>
                                <?php endforeach; ?>
                                <th>Ação</th>
                                <?php if ($canDeleteLeads): ?><th>Apagar</th><?php endif; ?>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($leadRows as $row): ?>
                                <tr>
                                    <?php foreach ($leadColumns as $leadColumn): ?>
                                        <td><?php echo h(isset($row[$leadColumn]) && $row[$leadColumn] !== '' ? $row[$leadColumn] : '-'); ?></td>
                                    <?php endforeach; ?>
                                    <td>
                                        <?php $link = whatsappLeadLink(isset($row['from']) ? $row['from'] : ''); ?>
                                        <?php if ($link !== ''): ?>
                                            <a class="btn btn-primary btn-small" target="_blank" rel="noopener" href="<?php echo h($link); ?>">WhatsApp</a>
                                        <?php endif; ?>
                                    </td>
                                    <?php if ($canDeleteLeads): ?>
                                        <td>
                                            <form method="post" class="delete-row-form" data-confirm-message="Tem certeza que deseja apagar este lead?">
                                                <?php echo twilioAuthCsrfInput(); ?>
                                                <input type="hidden" name="delete_action" value="delete_lead_row">
                                                <input type="hidden" name="row_number" value="<?php echo h(isset($row['_csv_line_number']) ? $row['_csv_line_number'] : 0); ?>">
                                                <button type="submit" class="btn btn-danger btn-small">Apagar</button>
                                            </form>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="pagination" data-pagination-for="leads"></div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if (false && $panelBlockKey === 'technical' && $canViewTechnical): ?>
        <div class="card compact technical-card" id="technical-card">
            <div class="section-head">
                <div>
                    <h2>Informações técnicas</h2>
                    <p>Arquivos usados pelo painel.</p>
                </div>
                <div class="section-actions">
                    <a class="btn btn-primary btn-small" href="migrate_database.php">Migrar banco</a>
                    <button type="button" class="btn btn-secondary btn-small" id="toggle-technical-files">Ver arquivos técnicos</button>
                </div>
            </div>

            <div id="technical-files-content" class="hidden-row">
                <ul class="files-list">
                    <li><code>index.php</code><span class="file-description">Tela de login.</span></li>
                    <li><code>twilio_whatsapp_sender.php</code><span class="file-description">Painel principal.</span></li>
                    <li><code>migrate_database.php</code><span class="file-description">Migração de CSVs para MariaDB/MySQL.</span></li>
                    <li><code>functions/twilio_auth_functions.php</code><span class="file-description">Autenticação e permissões.</span></li>
                    <li><code>functions/twilio_sender_functions.php</code><span class="file-description">Funções auxiliares.</span></li>
                    <li><code>partials/twilio_sender_header.php</code><span class="file-description">Cabeçalho.</span></li>
                    <li><code>partials/twilio_sender_footer.php</code><span class="file-description">Rodapé.</span></li>
                </ul>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($currentPage === 'config' && $panelBlockKey === 'config' && $canViewConfig): ?>
        <div class="card compact config-card" id="config-card">
            <div class="section-head">
                <div>
                    <h2>Configurações</h2>
                    <p>Escolha uma área para configurar.</p>
                </div>
            </div>

            <div class="settings-tabs">
                <a class="<?php echo $configPage === 'chatbot' ? 'active' : ''; ?>" href="?page=config&config_page=chatbot">Chatbot</a>
                <a class="<?php echo $configPage === 'notificacoes' ? 'active' : ''; ?>" href="?page=config&config_page=notificacoes">Notificações</a>
                <a class="<?php echo $configPage === 'modelos' ? 'active' : ''; ?>" href="?page=config&config_page=modelos">Modelos</a>
                <?php if ($canManageUsers): ?>
                    <a class="<?php echo $configPage === 'usuarios' ? 'active' : ''; ?>" href="?page=config&config_page=usuarios">Usuários</a>
                <?php endif; ?>
            </div>

            <div id="config-panel-content">
                <div class="config-subblocks">

                    <?php if ($canEditConfig): ?>
                        <?php
                        $configScopeMap = array(
                            'Identidade visual' => 'identity',
                            'Twilio' => 'twilio',
                            'Notificações' => 'notifications',
                            'E-mail SMTP' => 'smtp',
                            'Chatbot' => 'chatbot'
                        );

                        $configSubmitMap = array(
                            'Identidade visual' => 'Salvar identidade visual',
                            'Twilio' => 'Salvar Twilio',
                            'Notificações' => 'Salvar notificações',
                            'E-mail SMTP' => 'Salvar e-mail SMTP',
                            'Chatbot' => 'Salvar chatbot'
                        );

                        $selectedConfigGroup = '';
                        if ($configPage === 'chatbot') {
                            $selectedConfigGroup = 'Chatbot';
                            $GLOBALS['openConfigSubblocks'] = array('config-subblock-chatbot');
                        } elseif ($configPage === 'notificacoes') {
                            $selectedConfigGroup = 'Notificações';
                            $GLOBALS['openConfigSubblocks'] = array('config-subblock-notificacoes');
                        } else {
                            $GLOBALS['openConfigSubblocks'] = array();
                        }

                        foreach ($configGroups as $groupName => $groupKeys) {
                            if ($selectedConfigGroup === '' || $groupName !== $selectedConfigGroup) {
                                continue;
                            }

                            $scope = isset($configScopeMap[$groupName]) ? $configScopeMap[$groupName] : strtolower(normalizeTextBasic($groupName));
                            $submitLabel = isset($configSubmitMap[$groupName]) ? $configSubmitMap[$groupName] : 'Salvar informações';

                            renderConfigFormSubblock(
                                'config-subblock-' . preg_replace('/[^a-z0-9]+/', '-', strtolower(normalizeTextBasic($groupName))),
                                $groupName,
                                'Configurações relacionadas a ' . strtolower($groupName) . '.',
                                'Ver ' . $groupName,
                                $scope,
                                function () use ($groupName, $groupKeys, $config, $chatbotFlows) {
                                    echo '<div class="config-grid">';
                                    foreach ($groupKeys as $configKey) {
                                        echo '<div class="config-group">';
                                        renderConfigFieldBlock($configKey, $config);
                                        echo '</div>';
                                    }
                                    echo '</div>';

                                    if ($groupName === 'Chatbot') {
                                        renderChatbotFlowsEditor($chatbotFlows);
                                    }
                                },
                                $submitLabel
                            );
                        }

                        if ($configPage === 'modelos') {
                            $GLOBALS['openConfigSubblocks'] = array('models-panel-content');
                            renderConfigFormSubblock(
                            'models-panel-content',
                            'Modelos WhatsApp',
                            'Gerencie os modelos usados no painel.',
                            'Ver modelos WhatsApp',
                            'models',
                            function () use ($templateConfigKeys, $config) {
                                echo '<div class="config-grid">';
                                foreach ($templateConfigKeys as $configKey) {
                                    echo '<div class="config-group">';
                                    renderConfigFieldBlock($configKey, $config);
                                    echo '<label class="remove-template-box"><input type="checkbox" name="remove_template[' . h($configKey) . ']" value="1"> Remover este modelo</label>';
                                    echo '</div>';
                                }
                                echo '</div>';

                                echo '<div class="new-template-box">';
                                echo '<h3>Sincronizar modelos da Twilio</h3>';
                                echo '<p class="muted">Busca os modelos criados na Twilio e adiciona automaticamente ao sistema apenas os modelos novos. O cache de status será limpo após a sincronização.</p>';
                                echo '<button type="submit" class="btn btn-secondary" name="config_action" value="sync_twilio_templates" formnovalidate onclick="return confirm(\'Deseja sincronizar os modelos da Twilio agora?\');">Sincronizar modelos da Twilio</button>';
                                echo '</div>';

                                echo '<div class="new-template-box">';
                                echo '<h3>Novo modelo</h3>';
                                echo '<div class="config-grid">';
                                echo '<div class="config-group"><label>Nome do modelo</label><input type="text" name="new_template_name" placeholder="Exemplo: Podemos Te Ligar"></div>';
                                echo '<div class="config-group"><label>SID do modelo</label><input type="text" name="new_template_sid" placeholder="HXxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx"></div>';
                                echo '</div>';
                                echo '</div>';
                            },
                                'Salvar modelos WhatsApp'
                            );
                        }

                        if (false) {
                            renderConfigSubblock(
                            'automations-panel-content',
                            'Automações',
                            'Gerencie rotinas automáticas do sistema.',
                            'Ver automações',
                            function () use ($scheduledMessages, $templates) {
                                renderConfigSubblock(
                                    'scheduled-messages-panel-content',
                                    'Agendamentos',
                                    'Crie, edite ou apague envios agendados de modelos WhatsApp.',
                                    'Ver agendamentos',
                                    function () use ($scheduledMessages, $templates) {
                                        renderScheduledMessagesPanel($scheduledMessages, $templates);
                                    }
                                );
                            }
                            );
                        }
                        ?>
                    <?php endif; ?>

                    <?php if ($configPage === 'usuarios' && $canManageUsers): ?>
                        <?php
                        $GLOBALS['openConfigSubblocks'] = array('users-panel-content');
                        renderConfigSubblock(
                            'users-panel-content',
                            'Usuários e permissões',
                            'Visualize, edite, remova usuários e defina permissões.',
                            'Ver usuários',
                            function () use ($usersData, $firstAdminUsername, $currentUsername) {
                                ?>
                                <div class="users-management users-management-clean">
                                    <div class="users-list-box-clean">
                                        <div class="users-area-title">
                                            <div>
                                                <h3>Usuários cadastrados</h3>
                                                <p>Gerencie usuários existentes antes de criar novos acessos.</p>
                                            </div>
                                        </div>

                                        <?php if (empty($usersData['users'])): ?>
                                            <p class="muted">Nenhum usuário cadastrado.</p>
                                        <?php else: ?>
                                            <div class="users-card-list">
                                                <?php foreach ($usersData['users'] as $user): ?>
                                                    <?php
                                                    $username = isset($user['username']) ? $user['username'] : '';
                                                    $role = isset($user['role']) ? twilioAuthValidateRole($user['role']) : 'usuario';
                                                    $active = isset($user['active']) && $user['active'];
                                                    $permissions = isset($user['permissions']) && is_array($user['permissions']) ? $user['permissions'] : twilioAuthDefaultPermissionsForRole($role);

                                                    $isFirstAdmin = $firstAdminUsername !== '' && $username === $firstAdminUsername;
                                                    $isCurrentUser = $username === $currentUsername;
                                                    $canEditThis = !$isFirstAdmin || $currentUsername === $firstAdminUsername;

                                                    $userCardId = 'user-edit-' . preg_replace('/[^a-zA-Z0-9_-]+/', '-', $username);
                                                    ?>

                                                    <div class="user-card-clean">
                                                        <div class="user-card-summary">
                                                            <div class="user-main-info">
                                                                <div class="user-avatar-clean">
                                                                    <?php echo h(strtoupper(substr($username, 0, 1))); ?>
                                                                </div>

                                                                <div>
                                                                    <div class="user-name-row">
                                                                        <strong><?php echo h($username); ?></strong>

                                                                        <?php if ($isFirstAdmin): ?>
                                                                            <span class="badge-protected">Admin principal</span>
                                                                        <?php endif; ?>

                                                                        <?php if ($isCurrentUser): ?>
                                                                            <span class="badge-current-user">Usuário atual</span>
                                                                        <?php endif; ?>
                                                                    </div>

                                                                    <div class="user-meta-row">
                                                                        <span><?php echo h(twilioAuthFormatRoleLabel($role)); ?></span>
                                                                        <span>•</span>
                                                                        <?php if ($active): ?>
                                                                            <span class="status-text-active">Ativo</span>
                                                                        <?php else: ?>
                                                                            <span class="status-text-inactive">Inativo</span>
                                                                        <?php endif; ?>
                                                                    </div>
                                                                </div>
                                                            </div>

                                                            <div class="user-card-actions">
                                                                <button
                                                                    type="button"
                                                                    class="btn btn-secondary btn-small user-toggle-btn"
                                                                    data-user-toggle="<?php echo h($userCardId); ?>"
                                                                    data-closed-text="<?php echo $canEditThis ? 'Ver / editar' : 'Ver detalhes'; ?>"
                                                                    data-opened-text="Ocultar"
                                                                >
                                                                    <?php echo $canEditThis ? 'Ver / editar' : 'Ver detalhes'; ?>
                                                                </button>

                                                                <?php if ($isFirstAdmin): ?>
                                                                    <span class="badge-protected">Protegido</span>
                                                                <?php elseif ($isCurrentUser): ?>
                                                                    <span class="muted user-action-note">Usuário atual</span>
                                                                <?php else: ?>
                                                                    <form method="post" class="user-remove-form" data-confirm-message="Tem certeza que deseja remover este usuário?">
                                                                        <?php echo twilioAuthCsrfInput(); ?>
                                                                        <input type="hidden" name="user_action" value="delete_user">
                                                                        <input type="hidden" name="delete_username" value="<?php echo h($username); ?>">
                                                                        <button type="submit" class="btn btn-danger btn-small">Remover</button>
                                                                    </form>
                                                                <?php endif; ?>
                                                            </div>
                                                        </div>

                                                        <div id="<?php echo h($userCardId); ?>" class="user-card-details hidden-row">
                                                            <?php if (!$canEditThis): ?>
                                                                <div class="user-protected-panel">
                                                                    <p>Este usuário é o administrador principal e não pode ser editado por outros administradores.</p>
                                                                </div>
                                                            <?php else: ?>
                                                                <form method="post" class="user-edit-form-clean">
                                                                    <?php echo twilioAuthCsrfInput(); ?>
                                                                    <input type="hidden" name="user_action" value="update_user">
                                                                    <input type="hidden" name="edit_username" value="<?php echo h($username); ?>">

                                                                    <div class="user-edit-grid-clean">
                                                                        <div class="user-edit-field">
                                                                            <label>Novo usuário</label>
                                                                            <input type="text" name="edit_new_username" value="<?php echo h($username); ?>" required>
                                                                        </div>

                                                                        <div class="user-edit-field">
                                                                            <label>Perfil</label>
                                                                            <select name="edit_role" <?php echo $isFirstAdmin ? 'disabled' : ''; ?>>
                                                                                <option value="usuario" <?php echo $role === 'usuario' ? 'selected' : ''; ?>>Usuário</option>
                                                                                <option value="admin" <?php echo $role === 'admin' ? 'selected' : ''; ?>>Administrador</option>
                                                                            </select>

                                                                            <?php if ($isFirstAdmin): ?>
                                                                                <input type="hidden" name="edit_role" value="admin">
                                                                            <?php endif; ?>
                                                                        </div>

                                                                        <div class="user-edit-field">
                                                                            <label>Status</label>
                                                                            <select name="edit_active" <?php echo $isFirstAdmin ? 'disabled' : ''; ?>>
                                                                                <option value="1" <?php echo $active ? 'selected' : ''; ?>>Ativo</option>
                                                                                <option value="0" <?php echo !$active ? 'selected' : ''; ?>>Inativo</option>
                                                                            </select>

                                                                            <?php if ($isFirstAdmin): ?>
                                                                                <input type="hidden" name="edit_active" value="1">
                                                                            <?php endif; ?>
                                                                        </div>

                                                                        <div class="user-edit-field">
                                                                            <label>Nova senha</label>
                                                                            <input type="password" name="edit_password" placeholder="Deixe vazio para manter">
                                                                        </div>
                                                                    </div>

                                                                    <details class="permissions-details-clean">
                                                                        <summary>Permissões do usuário</summary>

                                                                        <div class="permissions-box permissions-box-clean">
                                                                            <?php renderPermissionsCheckboxes('edit_permissions', $isFirstAdmin ? array_keys(twilioAuthDefaultPermissions()) : $permissions, $isFirstAdmin); ?>

                                                                            <?php if ($isFirstAdmin): ?>
                                                                                <?php foreach (array_keys(twilioAuthDefaultPermissions()) as $permissionKey): ?>
                                                                                    <input type="hidden" name="edit_permissions[]" value="<?php echo h($permissionKey); ?>">
                                                                                <?php endforeach; ?>

                                                                                <p class="muted protected-permissions-note">
                                                                                    As permissões do administrador principal são protegidas.
                                                                                </p>
                                                                            <?php endif; ?>
                                                                        </div>
                                                                    </details>

                                                                    <div class="user-save-row">
                                                                        <button type="submit" class="btn btn-primary btn-small">Salvar usuário</button>
                                                                    </div>
                                                                </form>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>

                                    <details class="create-user-details-clean">
                                        <summary>Criar novo usuário</summary>

                                        <div class="create-user-panel-clean">
                                            <form method="post">
                                                <?php echo twilioAuthCsrfInput(); ?>
                                                <input type="hidden" name="user_action" value="create_user">

                                                <div class="user-create-grid-clean">
                                                    <div class="user-edit-field">
                                                        <label>Usuário</label>
                                                        <input type="text" name="new_username" required>
                                                    </div>

                                                    <div class="user-edit-field">
                                                        <label>Senha</label>
                                                        <input type="password" name="new_password" required>
                                                    </div>

                                                    <div class="user-edit-field">
                                                        <label>Perfil</label>
                                                        <select name="new_role">
                                                            <option value="usuario">Usuário</option>
                                                            <option value="admin">Administrador</option>
                                                        </select>
                                                    </div>
                                                </div>

                                                <details class="permissions-details-clean" open>
                                                    <summary>Permissões iniciais</summary>

                                                    <div class="permissions-box permissions-box-clean">
                                                        <?php renderPermissionsCheckboxes('new_permissions', twilioAuthDefaultPermissionsForRole('usuario')); ?>
                                                    </div>
                                                </details>

                                                <div class="user-save-row">
                                                    <button type="submit" class="btn btn-primary">Criar usuário</button>
                                                </div>
                                            </form>
                                        </div>
                                    </details>
                                </div>
                                <?php
                            }
                        );
                        ?>
                    <?php endif; ?>

                </div>
            </div>
        </div>
    <?php endif; ?>

<?php endforeach; ?>

<?php if ($currentPage === 'backups' && $canManageBackups): ?>
    <div class="card compact config-card" id="backups-card">
        <div class="section-head">
            <div>
                <h2>Backups</h2>
                <p>Gerencie backups de configuração e backups completos do sistema.</p>
            </div>
        </div>

        <div class="config-subblocks">
            <?php renderBackupsPanels($configBackups, $systemBackups); ?>
        </div>
    </div>
<?php endif; ?>

    </main>
</div>

<?php require $footerPartialPath; ?>

</div>

<script src="js/twilio_sender_scripts.js?v=20260615_1548"></script>
</body>
</html>
