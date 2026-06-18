<?php
/*
Arquivo: index.php
Função: Login do Zap Qualify.
*/

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

date_default_timezone_set('America/Sao_Paulo');

require_once __DIR__ . '/functions/twilio_sender_functions.php';
require_once __DIR__ . '/functions/twilio_auth_functions.php';

twilioAuthStartSession();

$configPath = __DIR__ . '/conf/twilio_whatsapp_sender.conf';
$usersPath = __DIR__ . '/conf/users.json';

ensureDirectoryExists(__DIR__ . '/conf');
ensureDirectoryExists(__DIR__ . '/logs');
ensureDirectoryExists(__DIR__ . '/uploads');

twilioAuthEnsureUsersFile($usersPath);

$config = loadConfigFile($configPath);

$siteHeaderBrand = isset($config['SITE_HEADER_BRAND']) && trim((string)$config['SITE_HEADER_BRAND']) !== ''
    ? trim((string)$config['SITE_HEADER_BRAND'])
    : 'Zap Qualify';

$siteHeaderLogoPath = isset($config['SITE_HEADER_LOGO_PATH']) && trim((string)$config['SITE_HEADER_LOGO_PATH']) !== ''
    ? trim((string)$config['SITE_HEADER_LOGO_PATH'])
    : '';

$sitePanelTitle = isset($config['SITE_PANEL_TITLE']) && trim((string)$config['SITE_PANEL_TITLE']) !== ''
    ? trim((string)$config['SITE_PANEL_TITLE'])
    : 'Zap Qualify';

if ($sitePanelTitle === 'Macari LeadHub') {
    $sitePanelTitle = 'Zap Qualify';
}

$messages = array();

if (twilioAuthIsLoggedIn()) {
    header('Location: twilio_whatsapp_sender.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = isset($_POST['username']) ? trim((string)$_POST['username']) : '';
    $password = isset($_POST['password']) ? (string)$_POST['password'] : '';

    $loginResult = twilioAuthAuthenticate($usersPath, $username, $password);

    if (!empty($loginResult['ok'])) {
        header('Location: twilio_whatsapp_sender.php');
        exit;
    }

    $messages[] = array(
        'type' => 'error',
        'text' => isset($loginResult['message']) ? $loginResult['message'] : 'Não foi possível realizar o login.'
    );
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo h($siteHeaderBrand . ' - Login'); ?></title>
    <link rel="stylesheet" href="css/twilio_sender_styles.css?v=20260518_0300">
</head>
<body class="login-body">

<div class="login-wrap">
    <div class="login-card">
        <div class="login-brand">
            <?php if ($siteHeaderLogoPath !== ''): ?>
                <img src="<?php echo h($siteHeaderLogoPath); ?>" alt="<?php echo h($siteHeaderBrand); ?>" class="login-logo">
            <?php endif; ?>

            <div class="login-company"><?php echo h($siteHeaderBrand); ?></div>
            <h1><?php echo h($sitePanelTitle); ?></h1>
            <p>Acesse com seu usuário e senha para continuar.</p>
        </div>

        <?php if (!empty($messages)): ?>
            <div class="login-messages">
                <?php foreach ($messages as $message): ?>
                    <div class="msg msg-<?php echo h($message['type']); ?>">
                        <?php echo h($message['text']); ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="post" class="login-form" autocomplete="off">
            <div class="form-section">
                <label for="username">Usuário</label>
                <input type="text" id="username" name="username" autocomplete="username" required autofocus>
            </div>

            <div class="form-section">
                <label for="password">Senha</label>
                <input type="password" id="password" name="password" autocomplete="current-password" required>
            </div>

            <div class="login-actions">
                <button type="submit" class="btn btn-primary">Entrar</button>
            </div>
        </form>
    </div>
</div>

</body>
</html>
