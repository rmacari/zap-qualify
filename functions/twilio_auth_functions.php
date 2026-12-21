<?php
/*
Arquivo: functions/twilio_auth_functions.php
Função: Autenticação, sessão, CSRF, usuários, permissões, admin principal protegido e compatibilidade com index.php.
*/

if (!function_exists('twilioAuthStartSession')) {
    function twilioAuthStartSession()
    {
        $isActive = function_exists('session_status')
            ? (session_status() === PHP_SESSION_ACTIVE)
            : (session_id() !== '');

        if (!$isActive) {
            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (($_SERVER['SERVER_PORT'] ?? '') == '443');
            if (PHP_VERSION_ID >= 70300) {
                session_set_cookie_params([
                    'lifetime' => 0,
                    'path' => '/',
                    'secure' => $isHttps,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
            session_start();
        }
    }
}

twilioAuthStartSession();

if (!function_exists('hash_equals')) {
    function hash_equals($knownString, $userString)
    {
        $knownString = (string)$knownString;
        $userString = (string)$userString;

        if (strlen($knownString) !== strlen($userString)) {
            return false;
        }

        $result = 0;
        $length = strlen($knownString);

        for ($i = 0; $i < $length; $i++) {
            $result |= ord($knownString[$i]) ^ ord($userString[$i]);
        }

        return $result === 0;
    }
}

if (!function_exists('password_hash')) {
    function password_hash($password, $algo, $options = array())
    {
        $password = (string)$password;
        $saltChars = './ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
        $salt = '';

        for ($i = 0; $i < 22; $i++) {
            $salt .= $saltChars[mt_rand(0, strlen($saltChars) - 1)];
        }

        return crypt($password, '$2y$10$' . $salt . '$');
    }
}

if (!function_exists('password_verify')) {
    function password_verify($password, $hash)
    {
        return hash_equals((string)$hash, crypt((string)$password, (string)$hash));
    }
}

if (!function_exists('password_needs_rehash')) {
    function password_needs_rehash($hash, $algo, $options = array())
    {
        return false;
    }
}

function twilioAuthNow()
{
    return date('Y-m-d H:i:s');
}

function twilioAuthEnsureDirectory($path)
{
    if (!is_dir($path)) {
        @mkdir($path, 0755, true);
    }
}

function twilioAuthValidateRole($role)
{
    $role = strtolower(trim((string)$role));
    return $role === 'admin' ? 'admin' : 'usuario';
}

function twilioAuthFormatRoleLabel($role)
{
    return twilioAuthValidateRole($role) === 'admin' ? 'Administrador' : 'Usuário';
}

function twilioAuthDefaultPermissions()
{
    return array(
        'send_messages' => array('label' => 'Enviar mensagens', 'default_admin' => true, 'default_user' => true),
        'view_history' => array('label' => 'Ver histórico operacional', 'default_admin' => true, 'default_user' => true),
        'delete_history' => array('label' => 'Apagar histórico operacional', 'default_admin' => true, 'default_user' => false),
        'view_leads' => array('label' => 'Ver leads', 'default_admin' => true, 'default_user' => true),
        'delete_leads' => array('label' => 'Apagar leads', 'default_admin' => true, 'default_user' => false),
        'download_csv' => array('label' => 'Baixar CSVs', 'default_admin' => true, 'default_user' => false),
        'view_config' => array('label' => 'Ver configurações', 'default_admin' => true, 'default_user' => false),
        'edit_config' => array('label' => 'Editar configurações', 'default_admin' => true, 'default_user' => false),
        'manage_users' => array('label' => 'Gerenciar usuários', 'default_admin' => true, 'default_user' => false),
        'manage_backups' => array('label' => 'Gerenciar backups', 'default_admin' => true, 'default_user' => false),
        'view_technical' => array('label' => 'Ver informações técnicas', 'default_admin' => true, 'default_user' => false)
    );
}

function twilioAuthPermissionLabels()
{
    $items = twilioAuthDefaultPermissions();
    $labels = array();

    foreach ($items as $key => $data) {
        $labels[$key] = $data['label'];
    }

    return $labels;
}

function twilioAuthDefaultPermissionsForRole($role)
{
    $role = twilioAuthValidateRole($role);
    $items = twilioAuthDefaultPermissions();
    $permissions = array();

    foreach ($items as $key => $data) {
        if ($role === 'admin' && !empty($data['default_admin'])) {
            $permissions[] = $key;
        }

        if ($role === 'usuario' && !empty($data['default_user'])) {
            $permissions[] = $key;
        }
    }

    return array_values(array_unique($permissions));
}

function twilioAuthNormalizePermissions($permissions, $role)
{
    if (!is_array($permissions)) {
        return twilioAuthDefaultPermissionsForRole($role);
    }

    $allowed = array_keys(twilioAuthDefaultPermissions());
    $normalized = array();

    foreach ($permissions as $permission) {
        $permission = trim((string)$permission);

        if ($permission !== '' && in_array($permission, $allowed, true)) {
            $normalized[] = $permission;
        }
    }

    return array_values(array_unique($normalized));
}

function twilioAuthLoadUsers($usersPath)
{
    if (!file_exists($usersPath)) {
        return array('version' => 2, 'users' => array());
    }

    $raw = file_get_contents($usersPath);
    $data = json_decode((string)$raw, true);

    if (!is_array($data)) {
        return array('version' => 2, 'users' => array());
    }

    if (!isset($data['version'])) {
        $data['version'] = 2;
    }

    if (!isset($data['users']) || !is_array($data['users'])) {
        $data['users'] = array();
    }

    return $data;
}

function twilioAuthSaveUsers($usersPath, $data)
{
    twilioAuthEnsureDirectory(dirname($usersPath));

    if (!isset($data['version'])) {
        $data['version'] = 2;
    }

    if (!isset($data['users']) || !is_array($data['users'])) {
        $data['users'] = array();
    }

    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if ($json === false) {
        return false;
    }

    return file_put_contents($usersPath, $json, LOCK_EX) !== false;
}

function twilioAuthCreateInitialAdminPassword($usersPath)
{
    try {
        $password = bin2hex(random_bytes(8));
    } catch (Exception $e) {
        $password = substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789'), 0, 16);
    }

    $passwordPath = rtrim(dirname($usersPath), '\\/') . DIRECTORY_SEPARATOR . 'initial_admin_password.txt';
    $message = "Usuario inicial: admin\nSenha inicial: " . $password . "\nAltere essa senha no primeiro acesso.\n";
    file_put_contents($passwordPath, $message, LOCK_EX);

    return $password;
}

function twilioAuthEnsureUsersFile($usersPath)
{
    twilioAuthEnsureDirectory(dirname($usersPath));

    if (!file_exists($usersPath) || filesize($usersPath) === 0) {
        $payload = array(
            'version' => 2,
            'users' => array(
                array(
                    'username' => 'admin',
                    'password_hash' => password_hash(twilioAuthCreateInitialAdminPassword($usersPath), PASSWORD_DEFAULT),
                    'role' => 'admin',
                    'permissions' => twilioAuthDefaultPermissionsForRole('admin'),
                    'active' => true,
                    'created_at' => twilioAuthNow(),
                    'updated_at' => twilioAuthNow()
                )
            )
        );

        twilioAuthSaveUsers($usersPath, $payload);
        return;
    }

    $data = twilioAuthLoadUsers($usersPath);
    $changed = false;

    foreach ($data['users'] as $index => $user) {
        $role = isset($user['role']) ? twilioAuthValidateRole($user['role']) : 'usuario';

        if (!isset($data['users'][$index]['role']) || $data['users'][$index]['role'] !== $role) {
            $data['users'][$index]['role'] = $role;
            $changed = true;
        }

        if (!isset($data['users'][$index]['permissions']) || !is_array($data['users'][$index]['permissions'])) {
            $data['users'][$index]['permissions'] = twilioAuthDefaultPermissionsForRole($role);
            $changed = true;
        }

        if (!array_key_exists('active', $data['users'][$index])) {
            $data['users'][$index]['active'] = true;
            $changed = true;
        }

        if (!isset($data['users'][$index]['created_at'])) {
            $data['users'][$index]['created_at'] = twilioAuthNow();
            $changed = true;
        }

        if (!isset($data['users'][$index]['updated_at'])) {
            $data['users'][$index]['updated_at'] = twilioAuthNow();
            $changed = true;
        }
    }

    if ($changed) {
        twilioAuthSaveUsers($usersPath, $data);
    }
}

function twilioAuthFindUserIndex($usersData, $username)
{
    $username = trim((string)$username);

    if ($username === '' || !isset($usersData['users']) || !is_array($usersData['users'])) {
        return -1;
    }

    foreach ($usersData['users'] as $index => $user) {
        if (isset($user['username']) && (string)$user['username'] === $username) {
            return $index;
        }
    }

    return -1;
}

function twilioAuthFindUser($usersData, $username)
{
    $index = twilioAuthFindUserIndex($usersData, $username);
    return $index >= 0 ? $usersData['users'][$index] : null;
}

function twilioAuthGetFirstAdminUsernameFromUsersData($usersData)
{
    if (!isset($usersData['users']) || !is_array($usersData['users'])) {
        return '';
    }

    foreach ($usersData['users'] as $user) {
        $role = isset($user['role']) ? twilioAuthValidateRole($user['role']) : 'usuario';

        if ($role === 'admin') {
            return isset($user['username']) ? (string)$user['username'] : '';
        }
    }

    return '';
}

function twilioAuthGetFirstAdminUsername($usersPath)
{
    return twilioAuthGetFirstAdminUsernameFromUsersData(twilioAuthLoadUsers($usersPath));
}

function twilioAuthCurrentUsername()
{
    return isset($_SESSION['twilio_auth_user']) ? (string)$_SESSION['twilio_auth_user'] : '';
}

function twilioAuthCurrentUser()
{
    return isset($_SESSION['twilio_auth_user_data']) && is_array($_SESSION['twilio_auth_user_data'])
        ? $_SESSION['twilio_auth_user_data']
        : null;
}

function twilioAuthSetCurrentUser($user)
{
    if (!is_array($user)) {
        return;
    }

    if (isset($user['password_hash'])) {
        unset($user['password_hash']);
    }

    $role = isset($user['role']) ? twilioAuthValidateRole($user['role']) : 'usuario';
    $user['role'] = $role;
    $user['permissions'] = isset($user['permissions']) && is_array($user['permissions'])
        ? twilioAuthNormalizePermissions($user['permissions'], $role)
        : twilioAuthDefaultPermissionsForRole($role);

    $_SESSION['twilio_auth_user'] = isset($user['username']) ? (string)$user['username'] : '';
    $_SESSION['twilio_auth_user_data'] = $user;
}

function twilioAuthRefreshCurrentUser($usersPath)
{
    $username = twilioAuthCurrentUsername();

    if ($username === '') {
        return false;
    }

    $usersData = twilioAuthLoadUsers($usersPath);
    $user = twilioAuthFindUser($usersData, $username);

    if (!is_array($user) || empty($user['active'])) {
        twilioAuthLogout();
        return false;
    }

    $firstAdminUsername = twilioAuthGetFirstAdminUsernameFromUsersData($usersData);
    $user['is_first_admin'] = isset($user['username']) && $user['username'] === $firstAdminUsername;

    twilioAuthSetCurrentUser($user);
    return true;
}

function twilioAuthIsLoggedIn()
{
    return twilioAuthCurrentUsername() !== '';
}

function twilioAuthIsAdmin()
{
    $user = twilioAuthCurrentUser();
    return is_array($user) && isset($user['role']) && twilioAuthValidateRole($user['role']) === 'admin';
}

function twilioAuthCan($permission)
{
    $permission = trim((string)$permission);
    $user = twilioAuthCurrentUser();

    if ($permission === '' || !is_array($user)) {
        return false;
    }

    if (!empty($user['is_first_admin'])) {
        return true;
    }

    return isset($user['permissions'])
        && is_array($user['permissions'])
        && in_array($permission, $user['permissions'], true);
}

function twilioAuthLogin($usersPath, $username, $password)
{
    twilioAuthEnsureUsersFile($usersPath);

    $username = trim((string)$username);
    $password = (string)$password;

    if ($username === '' || $password === '') {
        return array('ok' => false, 'message' => 'Informe usuário e senha.');
    }

    $usersData = twilioAuthLoadUsers($usersPath);
    $index = twilioAuthFindUserIndex($usersData, $username);

    if ($index < 0) {
        return array('ok' => false, 'message' => 'Usuário ou senha inválidos.');
    }

    $user = $usersData['users'][$index];

    if (isset($user['active']) && !$user['active']) {
        return array('ok' => false, 'message' => 'Usuário inativo.');
    }

    $hash = isset($user['password_hash']) ? (string)$user['password_hash'] : '';

    if ($hash === '' || !password_verify($password, $hash)) {
        return array('ok' => false, 'message' => 'Usuário ou senha inválidos.');
    }

    $firstAdminUsername = twilioAuthGetFirstAdminUsernameFromUsersData($usersData);
    $user['is_first_admin'] = isset($user['username']) && $user['username'] === $firstAdminUsername;

    twilioAuthSetCurrentUser($user);
    twilioAuthEnsureCsrfToken();

    return array('ok' => true, 'message' => 'Login realizado com sucesso.');
}

function twilioAuthAuthenticate($usersPath, $username, $password)
{
    return twilioAuthLogin($usersPath, $username, $password);
}

function twilioAuthLogout()
{
    unset($_SESSION['twilio_auth_user']);
    unset($_SESSION['twilio_auth_user_data']);
    unset($_SESSION['twilio_auth_csrf']);
}

function twilioAuthRequireLogin($loginUrl)
{
    if (!twilioAuthIsLoggedIn()) {
        header('Location: ' . $loginUrl);
        exit;
    }
}

function twilioAuthEnsureCsrfToken()
{
    if (!isset($_SESSION['twilio_auth_csrf']) || $_SESSION['twilio_auth_csrf'] === '') {
        if (function_exists('random_bytes')) {
            $_SESSION['twilio_auth_csrf'] = bin2hex(random_bytes(32));
        } else {
            $_SESSION['twilio_auth_csrf'] = bin2hex(random_bytes(16));
        }
    }

    return $_SESSION['twilio_auth_csrf'];
}

function twilioAuthCsrfInput()
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(twilioAuthEnsureCsrfToken(), ENT_QUOTES, 'UTF-8') . '">';
}

function twilioAuthValidatePostCsrf()
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return true;
    }

    $sessionToken = isset($_SESSION['twilio_auth_csrf']) ? (string)$_SESSION['twilio_auth_csrf'] : '';
    $postToken = isset($_POST['csrf_token']) ? (string)$_POST['csrf_token'] : '';

    return $sessionToken !== '' && $postToken !== '' && hash_equals($sessionToken, $postToken);
}

function twilioAuthValidateUsername($username)
{
    $username = trim((string)$username);

    if ($username === '') {
        return array('ok' => false, 'message' => 'Informe o nome do usuário.');
    }

    if (strlen($username) < 3) {
        return array('ok' => false, 'message' => 'O usuário precisa ter pelo menos 3 caracteres.');
    }

    if (!preg_match('/^[a-zA-Z0-9._@-]+$/', $username)) {
        return array('ok' => false, 'message' => 'Use apenas letras, números, ponto, traço, underline ou @ no usuário.');
    }

    return array('ok' => true, 'message' => '');
}

function twilioAuthValidatePassword($password, $required)
{
    $password = (string)$password;

    if (!$required && $password === '') {
        return array('ok' => true, 'message' => '');
    }

    if (strlen($password) < 6) {
        return array('ok' => false, 'message' => 'A senha precisa ter pelo menos 6 caracteres.');
    }

    return array('ok' => true, 'message' => '');
}

function twilioAuthCreateUser($usersPath, $username, $password, $role, $permissions = null)
{
    if (!twilioAuthCan('manage_users')) {
        return array('ok' => false, 'message' => 'Você não tem permissão para criar usuários.');
    }

    $username = trim((string)$username);
    $role = twilioAuthValidateRole($role);

    $validUsername = twilioAuthValidateUsername($username);
    if (!$validUsername['ok']) {
        return $validUsername;
    }

    $validPassword = twilioAuthValidatePassword($password, true);
    if (!$validPassword['ok']) {
        return $validPassword;
    }

    $usersData = twilioAuthLoadUsers($usersPath);

    if (twilioAuthFindUserIndex($usersData, $username) >= 0) {
        return array('ok' => false, 'message' => 'Já existe um usuário com este nome.');
    }

    $usersData['users'][] = array(
        'username' => $username,
        'password_hash' => password_hash((string)$password, PASSWORD_DEFAULT),
        'role' => $role,
        'permissions' => twilioAuthNormalizePermissions($permissions, $role),
        'active' => true,
        'created_at' => twilioAuthNow(),
        'updated_at' => twilioAuthNow()
    );

    if (!twilioAuthSaveUsers($usersPath, $usersData)) {
        return array('ok' => false, 'message' => 'Não foi possível salvar o usuário.');
    }

    return array('ok' => true, 'message' => 'Usuário criado com sucesso.');
}

function twilioAuthUpdateUser($usersPath, $oldUsername, $newUsername, $role, $active, $newPassword = '', $permissions = null)
{
    $oldUsername = trim((string)$oldUsername);
    $newUsername = trim((string)$newUsername);
    $role = twilioAuthValidateRole($role);
    $active = $active ? true : false;

    $usersData = twilioAuthLoadUsers($usersPath);
    $index = twilioAuthFindUserIndex($usersData, $oldUsername);

    if ($index < 0) {
        return array('ok' => false, 'message' => 'Usuário não encontrado.');
    }

    $firstAdminUsername = twilioAuthGetFirstAdminUsernameFromUsersData($usersData);
    $currentUsername = twilioAuthCurrentUsername();
    $isFirstAdminTarget = $oldUsername === $firstAdminUsername;

    if ($isFirstAdminTarget && $currentUsername !== $firstAdminUsername) {
        return array('ok' => false, 'message' => 'O primeiro administrador não pode ser alterado por outros usuários.');
    }

    if ($currentUsername !== $oldUsername && !twilioAuthCan('manage_users')) {
        return array('ok' => false, 'message' => 'Você não tem permissão para editar este usuário.');
    }

    $validUsername = twilioAuthValidateUsername($newUsername);
    if (!$validUsername['ok']) {
        return $validUsername;
    }

    $duplicateIndex = twilioAuthFindUserIndex($usersData, $newUsername);
    if ($duplicateIndex >= 0 && $duplicateIndex !== $index) {
        return array('ok' => false, 'message' => 'Já existe outro usuário com este nome.');
    }

    $validPassword = twilioAuthValidatePassword($newPassword, false);
    if (!$validPassword['ok']) {
        return $validPassword;
    }

    if ($isFirstAdminTarget) {
        $role = 'admin';
        $active = true;
        $permissions = array_keys(twilioAuthDefaultPermissions());
    }

    $usersData['users'][$index]['username'] = $newUsername;
    $usersData['users'][$index]['role'] = $role;
    $usersData['users'][$index]['active'] = $active;
    $usersData['users'][$index]['permissions'] = twilioAuthNormalizePermissions($permissions, $role);
    $usersData['users'][$index]['updated_at'] = twilioAuthNow();

    if ((string)$newPassword !== '') {
        $usersData['users'][$index]['password_hash'] = password_hash((string)$newPassword, PASSWORD_DEFAULT);
    }

    if (!twilioAuthSaveUsers($usersPath, $usersData)) {
        return array('ok' => false, 'message' => 'Não foi possível salvar as alterações.');
    }

    if ($currentUsername === $oldUsername) {
        twilioAuthRefreshCurrentUser($usersPath);
    }

    return array('ok' => true, 'message' => 'Usuário atualizado com sucesso.');
}

function twilioAuthDeleteUser($usersPath, $username)
{
    if (!twilioAuthCan('manage_users')) {
        return array('ok' => false, 'message' => 'Você não tem permissão para remover usuários.');
    }

    $username = trim((string)$username);
    $usersData = twilioAuthLoadUsers($usersPath);
    $index = twilioAuthFindUserIndex($usersData, $username);

    if ($index < 0) {
        return array('ok' => false, 'message' => 'Usuário não encontrado.');
    }

    $firstAdminUsername = twilioAuthGetFirstAdminUsernameFromUsersData($usersData);

    if ($username === $firstAdminUsername) {
        return array('ok' => false, 'message' => 'O primeiro administrador não pode ser removido.');
    }

    if ($username === twilioAuthCurrentUsername()) {
        return array('ok' => false, 'message' => 'Você não pode remover o próprio usuário logado.');
    }

    array_splice($usersData['users'], $index, 1);

    if (!twilioAuthSaveUsers($usersPath, $usersData)) {
        return array('ok' => false, 'message' => 'Não foi possível remover o usuário.');
    }

    return array('ok' => true, 'message' => 'Usuário removido com sucesso.');
}