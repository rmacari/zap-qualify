<?php
/*
Arquivo: partials/twilio_sender_header.php
Função: Cabeçalho visual do painel.
*/

if (!isset($siteHeaderBrand)) {
    $siteHeaderBrand = 'Zap Qualify';
}

if (!isset($siteHeaderLogoPath)) {
    $siteHeaderLogoPath = '';
}

if (!isset($sitePanelTitle)) {
    $sitePanelTitle = 'Zap Qualify';
}

if ($sitePanelTitle === 'Macari LeadHub') {
    $sitePanelTitle = 'Zap Qualify';
}

if (!isset($sitePanelDescription)) {
    $sitePanelDescription = 'Controle seus envios pelo WhatsApp, acompanhe leads e mantenha sua operação comercial em movimento.';
}

if (!isset($configErrors) || !is_array($configErrors)) {
    $configErrors = array();
}

if (!isset($templates) || !is_array($templates)) {
    $templates = array();
}

if (!isset($currentUser) || !is_array($currentUser)) {
    $currentUser = array();
}

$currentUsername = isset($currentUser['username']) ? $currentUser['username'] : '';
$currentRole = isset($currentUser['role']) ? $currentUser['role'] : 'usuario';

$twilioBalanceText = 'Saldo Twilio indisponível';
$twilioBalanceTitle = 'Saldo Twilio indisponível';

$headerAccountSid = '';
$headerAuthToken = '';

if (isset($accountSid) && trim((string)$accountSid) !== '') {
    $headerAccountSid = trim((string)$accountSid);
} elseif (isset($config) && is_array($config) && isset($config['TWILIO_ACCOUNT_SID'])) {
    $headerAccountSid = trim((string)$config['TWILIO_ACCOUNT_SID']);
}

if (isset($authToken) && trim((string)$authToken) !== '') {
    $headerAuthToken = trim((string)$authToken);
} elseif (isset($config) && is_array($config) && isset($config['TWILIO_AUTH_TOKEN'])) {
    $headerAuthToken = trim((string)$config['TWILIO_AUTH_TOKEN']);
}

$twilioBalanceCachePath = __DIR__ . '/../conf/twilio_balance_cache.json';

if (isset($_GET['refresh_twilio_balance']) && $_GET['refresh_twilio_balance'] === '1') {
    if (file_exists($twilioBalanceCachePath)) {
        @unlink($twilioBalanceCachePath);
    }
}

$twilioBalanceRefreshParams = $_GET;
$twilioBalanceRefreshParams['refresh_twilio_balance'] = '1';
$twilioBalanceRefreshUrl = basename(isset($_SERVER['PHP_SELF']) ? $_SERVER['PHP_SELF'] : 'twilio_whatsapp_sender.php') . '?' . http_build_query($twilioBalanceRefreshParams);

if (function_exists('getTwilioAccountBalanceWithCache') && $headerAccountSid !== '' && $headerAuthToken !== '') {
    $twilioBalance = getTwilioAccountBalanceWithCache(
        $headerAccountSid,
        $headerAuthToken,
        $twilioBalanceCachePath,
        900
    );

    if (is_array($twilioBalance) && !empty($twilioBalance['ok'])) {
        $twilioBalanceText = 'Saldo Twilio: ' . $twilioBalance['formatted'];
        $twilioBalanceTitle = isset($twilioBalance['updated_at_br'])
            ? 'Atualizado em ' . $twilioBalance['updated_at_br']
            : 'Saldo Twilio';
    }
}
?>

<div class="hero">
    <div class="hero-top">
        <div class="brand">
            <?php if ($siteHeaderLogoPath !== ''): ?>
                <div class="brand-logo-wrap">
                    <img src="<?php echo h($siteHeaderLogoPath); ?>" alt="<?php echo h($siteHeaderBrand); ?>" class="brand-logo">
                </div>
            <?php endif; ?>

            <div class="brand-kicker"><?php echo h($siteHeaderBrand); ?></div>
            <h1><?php echo h($sitePanelTitle); ?></h1>
            <p><?php echo h($sitePanelDescription); ?></p>
        </div>

        <div class="hero-status">
            <div class="status-pill">
                <span class="status-dot <?php echo !empty($configErrors) ? 'error' : ''; ?>"></span>
                <?php echo empty($configErrors) ? 'Sistema configurado' : 'Verificar configuração'; ?>
            </div>

            <div class="status-pill" title="<?php echo h($twilioBalanceTitle); ?>">
                <span><?php echo h($twilioBalanceText); ?></span>
                <a
                    href="<?php echo h($twilioBalanceRefreshUrl); ?>"
                    title="Atualizar saldo da Twilio agora"
                    style="margin-left:8px;padding:4px 8px;border-radius:999px;background:rgba(255,255,255,0.18);color:#fff;text-decoration:none;font-size:12px;font-weight:900;"
                >Atualizar</a>
            </div>

            <a
                href="#leads-content"
                id="lead-alert-bell"
                class="status-pill lead-alert-pill"
                title="Novos leads"
                data-lead-alert-bell="1"
            >
                <span class="lead-alert-icon" aria-hidden="true">🔔</span>
                <span id="lead-alert-label">Leads</span>
                <span id="lead-alert-count" class="lead-alert-count hidden-row">0</span>
            </a>

            <div class="status-pill">
                <span><?php echo h($currentUsername); ?> • <?php echo h(twilioAuthFormatRoleLabel($currentRole)); ?></span>
                <a
                    href="logout.php"
                    title="Sair do sistema"
                    style="margin-left:8px;padding:4px 8px;border-radius:999px;background:rgba(255,255,255,0.18);color:#fff;text-decoration:none;font-size:12px;font-weight:900;"
                >Sair</a>
            </div>
        </div>
    </div>
</div>
