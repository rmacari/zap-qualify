<?php
/*
Arquivo: logout.php
Função: Encerrar a sessão autenticada do painel Macari Zap e redirecionar para a tela de login.
*/

require_once __DIR__ . '/functions/twilio_auth_functions.php';

twilioAuthLogout();

header('Location: index.php?logout=1');
exit;