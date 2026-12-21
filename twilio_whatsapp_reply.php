<?php

declare(strict_types=1);

header('Content-Type: text/xml; charset=UTF-8');

require_once __DIR__ . '/functions/db.php';
require_once __DIR__ . '/functions/twilio_sender_functions.php';

const SESSION_FILE = __DIR__ . '/twilio_sessions.json';
const LEADS_CSV_PATH = __DIR__ . '/twilio_leads.csv';
const SMTP_CONFIG_PATH = __DIR__ . '/conf/twilio_whatsapp_sender.conf';
const EMAIL_DEBUG_LOG_PATH = __DIR__ . '/logs/lead_email_notification.log';
const WHATSAPP_DEBUG_LOG_PATH = __DIR__ . '/logs/lead_whatsapp_sms_notification.log';
const PUBLIC_ZAP_BASE_URL = '';
const MACARI_WHATSAPP_NUMBER = '';
const WHATSAPP_EMPRESA_LINK = '';

function get_public_zap_base_url(): string
{
    $cfg = loadTwilioConfig(SMTP_CONFIG_PATH);
    $url = trim((string)($cfg['PUBLIC_ZAP_BASE_URL'] ?? ''));
    if ($url !== '') {
        return rtrim($url, '/');
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = (string)($_SERVER['HTTP_HOST'] ?? '');
    $dir = rtrim(dirname((string)($_SERVER['SCRIPT_NAME'] ?? '')), '/');
    return $host !== '' ? "{$scheme}://{$host}{$dir}" : '';
}

function get_company_whatsapp_number(): string
{
    $cfg = loadTwilioConfig(SMTP_CONFIG_PATH);
    return preg_replace('/\D+/', '', (string)($cfg['COMPANY_WHATSAPP_NUMBER'] ?? '')) ?? '';
}

function validate_twilio_webhook_signature(): bool
{
    if (PHP_SAPI === 'cli') {
        return true;
    }
    $cfg = loadTwilioConfig(SMTP_CONFIG_PATH);
    $authToken = trim((string)($cfg['TWILIO_AUTH_TOKEN'] ?? ''));
    if ($authToken === '') {
        return true;
    }
    $signature = trim((string)($_SERVER['HTTP_X_TWILIO_SIGNATURE'] ?? ''));
    if ($signature === '') {
        return false;
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = (string)($_SERVER['HTTP_HOST'] ?? '');
    $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
    $url = "{$scheme}://{$host}{$uri}";
    $params = $_POST;
    ksort($params);
    $data = $url;
    foreach ($params as $k => $v) {
        $data .= $k . $v;
    }
    $expected = base64_encode(hash_hmac('sha1', $data, $authToken, true));
    return hash_equals($expected, $signature);
}

if (!validate_twilio_webhook_signature()) {
    http_response_code(403);
    echo '<?xml version="1.0" encoding="UTF-8"?><Response></Response>';
    exit;
}
const LEAD_LINKS_DIR = __DIR__ . '/lead_links';
const CHATBOT_QUESTIONS_PATH = __DIR__ . '/conf/chatbot_questions.json';
const CHATBOT_FLOWS_PATH = __DIR__ . '/conf/chatbot_flows.json';
const LEADS_BACKUP_DIR = __DIR__ . '/backup';

function h(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function normalize_text(string $text): string
{
    $text = trim(mb_strtolower($text, 'UTF-8'));

    $map = [
        'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a',
        'é' => 'e', 'ê' => 'e',
        'í' => 'i',
        'ó' => 'o', 'ô' => 'o', 'õ' => 'o',
        'ú' => 'u',
        'ç' => 'c'
    ];

    return strtr($text, $map);
}

function first_name_from_profile(string $profileName): string
{
    $profileName = trim($profileName);

    if ($profileName === '') {
        return '';
    }

    $parts = preg_split('/\s+/', $profileName);
    return trim((string)($parts[0] ?? ''));
}

function xml_response(string $message): void
{
    echo '<?xml version="1.0" encoding="UTF-8"?>';
    echo '<Response><Message>' . h($message) . '</Message></Response>';
    exit;
}

function xml_response_then_continue(string $message): void
{
    ignore_user_abort(true);

    $payload = '<?xml version="1.0" encoding="UTF-8"?><Response><Message>' . h($message) . '</Message></Response>';

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    if (!headers_sent()) {
        header('Content-Type: text/xml; charset=UTF-8');
        header('Content-Length: ' . strlen($payload));
        header('Connection: close');
    }

    echo $payload;

    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
        return;
    }

    flush();
}

function resposta_qualificacao(string $etapa): string
{
    $frases = [
        'email' => [
            "Perfeito!\nAgora me informe seu e-mail.",
            "Ótimo, vamos avançar.\nAgora me envie seu melhor e-mail.",
            "Certo, obrigado pela informação.\nAgora preciso do seu e-mail.",
            "Excelente.\nPara continuar, me informe seu e-mail.",
            "Tudo certo até aqui.\nAgora me envie o e-mail para contato."
        ],
        'destino' => [
            "Ótimo!\nQual é o destino desejado?",
            "Perfeito, vamos seguir.\nPara qual destino você deseja viajar?",
            "Certo.\nAgora me diga qual é o destino da viagem.",
            "Excelente.\nQual destino você tem em mente?",
            "Tudo certo.\nAgora preciso saber qual é o destino desejado."
        ],
        'viajantes' => [
            "Perfeito!\nQuantos viajantes irão na viagem?",
            "Excelente escolha.\nQuantas pessoas irão viajar?",
            "Certo.\nAgora me informe quantos viajantes participarão.",
            "Ótimo.\nEssa viagem será para quantas pessoas?",
            "Entendido.\nQuantos viajantes devo considerar?"
        ],
        'origem' => [
            "Ótimo!\nQual é a cidade de origem?",
            "Certo.\nAgora me informe a cidade de origem.",
            "Perfeito.\nDe qual cidade vocês pretendem sair?",
            "Tudo certo.\nQual será a cidade de partida?",
            "Entendido.\nAgora preciso saber a cidade de origem da viagem."
        ],
        'investimento' => [
            "Perfeito!\nQual é o valor aproximado de investimento que você pretende para essa viagem?",
            "Certo.\nQual é o investimento aproximado previsto para essa viagem?",
            "Ótimo.\nPara direcionarmos melhor sua solicitação, qual investimento aproximado você pretende considerar?",
            "Entendido.\nAgora me informe o valor aproximado de investimento para essa viagem.",
            "Tudo certo.\nQual faixa de investimento você imagina para essa experiência?"
        ],
        'finalizacao' => [
            "Perfeito! ✅",
            "Tudo certo! ✅",
            "Excelente, recebi as informações. ✅",
            "Solicitação registrada com sucesso. ✅",
            "Dados recebidos corretamente. ✅"
        ]
    ];

    if (!isset($frases[$etapa])) {
        return '';
    }

    return $frases[$etapa][array_rand($frases[$etapa])];
}

function resposta_erro_qualificacao(string $etapa): string
{
    $frases = [
        'nome' => 'Para continuar, preciso do seu nome completo. Por favor, envie nome e sobrenome.',
        'email' => 'O e-mail informado não parece válido. Pode enviar novamente no formato nome@dominio.com?',
        'destino' => 'Para seguir, preciso que você informe o destino desejado. Exemplo: Portugal, Itália, Japão, Europa ou outro destino específico.',
        'viajantes' => 'Para seguir, preciso saber quantas pessoas irão viajar. Exemplo: 1, 2, 4 pessoas ou casal.',
        'origem' => 'Para continuar, preciso saber sua cidade de origem ou aeroporto de saída. Exemplo: Florianópolis, São Paulo, GRU ou FLN.',
        'investimento' => 'Para direcionarmos corretamente sua solicitação, preciso de um valor aproximado de investimento. Exemplo: R$ 15.000, 15 mil, 15k ou entre 15 mil e 25 mil.'
    ];

    return $frases[$etapa] ?? 'Não consegui entender essa informação. Pode enviar novamente?';
}


function chatbot_validation_options(): array
{
    return [
        'texto' => 'Texto livre',
        'nome' => 'Nome completo',
        'email' => 'E-mail',
        'destino' => 'Destino / interesse',
        'viajantes' => 'Quantidade de pessoas',
        'origem' => 'Cidade / origem',
        'investimento' => 'Investimento / orçamento',
        'numero' => 'Número',
        'telefone' => 'Telefone'
    ];
}

function chatbot_core_field_map(): array
{
    return [
        'nome_completo' => ['summary' => 'Nome', 'legacy_key' => 'nome_completo'],
        'email' => ['summary' => 'E-mail', 'legacy_key' => 'email'],
        'destino' => ['summary' => 'Destino', 'legacy_key' => 'destino'],
        'quantos_viajantes' => ['summary' => 'Viajantes', 'legacy_key' => 'quantos_viajantes'],
        'cidade_origem' => ['summary' => 'Origem', 'legacy_key' => 'cidade_origem'],
        'investimento_aproximado' => ['summary' => 'Investimento aproximado', 'legacy_key' => 'investimento_aproximado']
    ];
}

function chatbot_normalize_key(string $value, string $fallbackPrefix = 'campo'): string
{
    $value = normalize_text($value);
    $value = preg_replace('/[^a-z0-9]+/', '_', $value);
    $value = trim((string)$value, '_');

    if ($value === '') {
        $value = $fallbackPrefix . '_' . date('His') . '_' . mt_rand(100, 999);
    }

    return $value;
}

function get_default_chatbot_questions(): array
{
    return [
        ['id' => 'nome', 'field_key' => 'nome_completo', 'label' => 'Nome completo', 'question' => 'Para começar, me informe seu nome completo.', 'validation' => 'nome', 'required' => true, 'active' => true, 'order' => 10, 'is_core' => true],
        ['id' => 'email', 'field_key' => 'email', 'label' => 'E-mail', 'question' => 'Agora me informe seu melhor e-mail.', 'validation' => 'email', 'required' => true, 'active' => true, 'order' => 20, 'is_core' => true],
        ['id' => 'destino', 'field_key' => 'destino', 'label' => 'Destino desejado', 'question' => 'Qual é o destino desejado?', 'validation' => 'destino', 'required' => true, 'active' => true, 'order' => 30, 'is_core' => true],
        ['id' => 'viajantes', 'field_key' => 'quantos_viajantes', 'label' => 'Quantidade de viajantes', 'question' => 'Quantas pessoas irão?', 'validation' => 'viajantes', 'required' => true, 'active' => true, 'order' => 40, 'is_core' => true],
        ['id' => 'origem', 'field_key' => 'cidade_origem', 'label' => 'Cidade de origem', 'question' => 'Qual é a cidade de origem?', 'validation' => 'origem', 'required' => true, 'active' => true, 'order' => 50, 'is_core' => true],
        ['id' => 'investimento', 'field_key' => 'investimento_aproximado', 'label' => 'Investimento previsto', 'question' => 'Qual é o valor aproximado de investimento que você pretende?', 'validation' => 'investimento', 'required' => true, 'active' => true, 'order' => 60, 'is_core' => true]
    ];
}

function normalize_chatbot_questions($questions): array
{
    $validationOptions = chatbot_validation_options();
    $coreMap = chatbot_core_field_map();
    $normalized = [];
    $usedIds = [];
    $usedFields = [];

    if (!is_array($questions)) {
        $questions = get_default_chatbot_questions();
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

        $id = chatbot_normalize_key($id, 'pergunta');
        $fieldKey = chatbot_normalize_key($fieldKey, $id);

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

        $normalized[] = [
            'id' => $id,
            'field_key' => $fieldKey,
            'label' => $label,
            'question' => $questionText,
            'validation' => $validation,
            'required' => $required,
            'active' => $active,
            'order' => $order > 0 ? $order : (($index + 1) * 10),
            'is_core' => $isCore
        ];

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

    return !empty($normalized) ? $normalized : get_default_chatbot_questions();
}

function load_chatbot_questions(): array
{
    if (!file_exists(CHATBOT_QUESTIONS_PATH)) {
        $questions = get_default_chatbot_questions();
        ensure_directory_exists(dirname(CHATBOT_QUESTIONS_PATH));
        @file_put_contents(
            CHATBOT_QUESTIONS_PATH,
            json_encode($questions, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n",
            LOCK_EX
        );
        return $questions;
    }

    $json = file_get_contents(CHATBOT_QUESTIONS_PATH);
    $data = json_decode((string)$json, true);

    return normalize_chatbot_questions($data);
}

function load_chatbot_flows(): array
{
    return loadChatbotFlows(CHATBOT_FLOWS_PATH, load_chatbot_questions());
}

function get_active_chatbot_flows(): array
{
    $flows = [];

    foreach (load_chatbot_flows() as $flow) {
        if (!empty($flow['active'])) {
            $flows[] = $flow;
        }
    }

    return $flows;
}

function find_chatbot_flow_by_id(string $flowId): ?array
{
    foreach (load_chatbot_flows() as $flow) {
        if ((string)($flow['id'] ?? '') === $flowId) {
            return $flow;
        }
    }

    return null;
}

function get_flow_questions(?string $flowId): array
{
    if ($flowId !== null && $flowId !== '') {
        $flow = find_chatbot_flow_by_id($flowId);
        if ($flow !== null && ($flow['action'] ?? '') === 'qualify') {
            $questions = normalize_chatbot_questions($flow['questions'] ?? []);
            $active = [];
            foreach ($questions as $question) {
                if (!empty($question['active'])) {
                    $active[] = $question;
                }
            }
            return !empty($active) ? $active : get_default_chatbot_questions();
        }
    }

    return [];
}

function get_active_chatbot_questions(?string $flowId = null): array
{
    $flowQuestions = get_flow_questions($flowId);
    if (!empty($flowQuestions)) {
        return $flowQuestions;
    }

    $questions = load_chatbot_questions();
    $active = [];

    foreach ($questions as $question) {
        if (!empty($question['active'])) {
            $active[] = $question;
        }
    }

    return !empty($active) ? $active : get_default_chatbot_questions();
}

function chatbot_question_state(array $question): string
{
    $id = isset($question['id']) ? (string)$question['id'] : (isset($question['key']) ? (string)$question['key'] : 'pergunta');
    return 'qualificando_' . chatbot_normalize_key($id, 'pergunta');
}

function find_chatbot_question_by_state(string $state): ?array
{
    foreach (get_active_chatbot_questions(null) as $question) {
        if (chatbot_question_state($question) === $state || (($question['state'] ?? '') === $state)) {
            return $question;
        }
    }

    return null;
}

function find_chatbot_question_by_state_for_flow(string $state, ?string $flowId): ?array
{
    foreach (get_active_chatbot_questions($flowId) as $question) {
        if (chatbot_question_state($question) === $state || (($question['state'] ?? '') === $state)) {
            return $question;
        }
    }

    return null;
}

function get_first_chatbot_question(?string $flowId = null): array
{
    $questions = get_active_chatbot_questions($flowId);
    return $questions[0];
}

function get_next_chatbot_question(string $currentState, ?string $flowId = null): ?array
{
    $questions = get_active_chatbot_questions($flowId);

    foreach ($questions as $index => $question) {
        if (chatbot_question_state($question) === $currentState || (($question['state'] ?? '') === $currentState)) {
            return $questions[$index + 1] ?? null;
        }
    }

    return null;
}

function chatbot_question_prompt(array $question): string
{
    return trim((string)($question['question'] ?? ''));
}

function validate_chatbot_answer(array $question, string $answer): bool
{
    $answer = trim($answer);
    $required = array_key_exists('required', $question) ? !empty($question['required']) : true;

    if (!$required && $answer === '') {
        return true;
    }

    $validation = (string)($question['validation'] ?? 'texto');

    if ($validation === 'nome') { return is_valid_nome_completo($answer); }
    if ($validation === 'email') { return is_valid_email_input($answer); }
    if ($validation === 'destino') { return is_valid_destino($answer); }
    if ($validation === 'viajantes') { return is_valid_viajantes($answer); }
    if ($validation === 'origem') { return is_valid_origem($answer); }
    if ($validation === 'investimento') { return is_valid_investimento($answer); }
    if ($validation === 'numero') { return preg_match('/\d+/', $answer) === 1; }
    if ($validation === 'telefone') { return preg_match('/\d{8,}/', preg_replace('/\D+/', '', $answer)) === 1; }

    return $answer !== '' || !$required;
}

function resposta_proxima_pergunta(array $question): string
{
    $prompt = chatbot_question_prompt($question);
    return $prompt !== '' ? $prompt : 'Pode me enviar a próxima informação?';
}

function start_qualification_session(string $from, array $flow, string $introMessage): void
{
    $flowId = (string)($flow['id'] ?? '');
    $tipoLead = (string)($flow['label'] ?? 'Lead');
    $firstQuestion = get_first_chatbot_question($flowId);

    set_user_session($from, [
        'state' => chatbot_question_state($firstQuestion),
        'data' => [
            'tipo_lead' => $tipoLead,
            'flow_id' => $flowId
        ]
    ]);

    xml_response($introMessage . "\n" . resposta_proxima_pergunta($firstQuestion));
}

function build_custom_answers(array $data, ?string $flowId = null): array
{
    $coreMap = chatbot_core_field_map();
    $custom = [];

    foreach (get_active_chatbot_questions($flowId) as $question) {
        $fieldKey = (string)($question['field_key'] ?? '');
        if ($fieldKey === '' || isset($coreMap[$fieldKey])) {
            continue;
        }
        if (array_key_exists($fieldKey, $data)) {
            $label = isset($question['label']) && trim((string)$question['label']) !== '' ? (string)$question['label'] : $fieldKey;
            $custom[$fieldKey] = [
                'label' => $label,
                'answer' => trim((string)$data[$fieldKey])
            ];
        }
    }

    return $custom;
}

function format_custom_answers_text(array $customAnswers): string
{
    if (empty($customAnswers)) {
        return '';
    }

    $lines = [];
    foreach ($customAnswers as $fieldKey => $item) {
        $label = isset($item['label']) ? (string)$item['label'] : (string)$fieldKey;
        $answer = isset($item['answer']) ? (string)$item['answer'] : '';
        $lines[] = $label . ': ' . ($answer !== '' ? $answer : '-');
    }

    return implode("\n", $lines);
}

function build_flow_answers_summary_text(string $tipoLead, array $data, ?string $flowId = null): string
{
    $lines = [
        'Resumo do atendimento:',
        'Tipo de solicitação: ' . ($tipoLead !== '' ? $tipoLead : 'Solicitação')
    ];

    foreach (get_active_chatbot_questions($flowId) as $question) {
        $fieldKey = (string)($question['field_key'] ?? '');

        if ($fieldKey === '' || str_starts_with($fieldKey, '_')) {
            continue;
        }

        $label = isset($question['label']) && trim((string)$question['label']) !== ''
            ? trim((string)$question['label'])
            : $fieldKey;
        $answer = array_key_exists($fieldKey, $data) ? trim((string)$data[$fieldKey]) : '';

        $lines[] = $label . ': ' . ($answer !== '' ? $answer : '-');
    }

    return implode("\n", $lines);
}

function apply_final_message_placeholders(string $message, array $values): string
{
    $replacements = [];

    foreach ($values as $key => $value) {
        $replacements['{' . $key . '}'] = (string)$value;
    }

    return strtr($message, $replacements);
}

function build_chatbot_menu_message(string $saudacaoNome): string
{
    $lines = [
        $saudacaoNome,
        "Sou o assistente virtual da Macari Travel.",
        "",
        "Como posso te ajudar hoje?"
    ];

    $position = 1;
    foreach (get_active_chatbot_flows() as $flow) {
        $lines[] = $position . '. ' . (string)($flow['label'] ?? 'Opção');
        $position++;
    }

    $lines[] = "";
    $lines[] = "Responda com o número ou com o nome da opção.";

    return implode("\n", $lines);
}

function build_chatbot_invalid_menu_message(string $saudacaoNome): string
{
    $lines = [
        $saudacaoNome,
        "Não entendi sua escolha.",
        "",
        "Responda com uma destas opções:"
    ];

    $position = 1;
    foreach (get_active_chatbot_flows() as $flow) {
        $lines[] = $position . '. ' . (string)($flow['label'] ?? 'Opção');
        $position++;
    }

    return implode("\n", $lines);
}

function find_chatbot_flow_by_message(string $bodyNorm): ?array
{
    if (preg_match('/^\d+$/', $bodyNorm) === 1) {
        $requestedPosition = (int)$bodyNorm;
        $position = 1;

        foreach (get_active_chatbot_flows() as $flow) {
            if ($position === $requestedPosition) {
                return $flow;
            }
            $position++;
        }
    }

    foreach (get_active_chatbot_flows() as $flow) {
        $aliases = normalizeChatbotAliases($flow['aliases'] ?? []);
        $aliases[] = (string)($flow['label'] ?? '');

        foreach ($aliases as $alias) {
            if ($alias !== '' && normalize_text((string)$alias) === $bodyNorm) {
                return $flow;
            }
        }
    }

    return null;
}

function flow_response_with_return(string $saudacaoNome, string $message): string
{
    return $saudacaoNome . "\n" . trim($message) . "\n\nSe quiser voltar ao menu principal, envie *menu*.";
}

function contains_evasive_response(string $text): bool
{
    $textNorm = normalize_text($text);

    $evasivas = [
        'nao sei',
        'nao tenho certeza',
        'estou vendo',
        'estou analisando',
        'estou pesquisando',
        'vou ver',
        'vou analisar',
        'ainda nao decidi',
        'nao decidi',
        'qualquer um',
        'qualquer lugar',
        'me manda opcoes',
        'manda opcoes',
        'envia opcoes',
        'envia o que tem',
        'quero ver antes',
        'quero analisar',
        'depende',
        'me passa valores',
        'a definir',
        'sem orcamento',
        'nao tenho orcamento',
        'ok',
        'sim',
        'talvez'
    ];

    foreach ($evasivas as $evasiva) {
        if ($textNorm === $evasiva || str_contains($textNorm, $evasiva)) {
            return true;
        }
    }

    return false;
}

function is_valid_nome_completo(string $text): bool
{
    $text = trim($text);

    if (mb_strlen($text, 'UTF-8') < 5) {
        return false;
    }

    if (filter_var($text, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    if (preg_match('/\d{6,}/', $text)) {
        return false;
    }

    if (!preg_match('/\p{L}/u', $text)) {
        return false;
    }

    $textNorm = normalize_text($text);

    $invalidos = [
        'ok',
        'sim',
        'nao',
        'meu nome',
        'nome completo',
        'cliente',
        'teste'
    ];

    if (in_array($textNorm, $invalidos, true)) {
        return false;
    }

    $words = preg_split('/\s+/', $text);
    $validWords = [];

    foreach ($words as $word) {
        $word = trim($word);

        if ($word === '') {
            continue;
        }

        if (preg_match('/^\p{L}{2,}$/u', $word)) {
            $validWords[] = $word;
        }
    }

    return count($validWords) >= 2;
}

function is_valid_email_input(string $text): bool
{
    $text = trim($text);

    if ($text === '') {
        return false;
    }

    return filter_var($text, FILTER_VALIDATE_EMAIL) !== false;
}

function is_valid_destino(string $text): bool
{
    $text = trim($text);

    if (contains_evasive_response($text)) {
        return false;
    }

    if (mb_strlen($text, 'UTF-8') < 3) {
        return false;
    }

    if (!preg_match('/\p{L}/u', $text)) {
        return false;
    }

    if (preg_match('/^\d+$/', $text)) {
        return false;
    }

    $textNorm = normalize_text($text);

    $invalidos = [
        'ok',
        'sim',
        'teste',
        'viagem',
        'destino',
        'lugares',
        'opcoes',
        'qualquer'
    ];

    if (in_array($textNorm, $invalidos, true)) {
        return false;
    }

    return true;
}

function is_valid_viajantes(string $text): bool
{
    $text = trim($text);
    $textNorm = normalize_text($text);

    if ($text === '' || contains_evasive_response($text)) {
        return false;
    }

    $palavrasAceitas = [
        'casal',
        'eu e minha esposa',
        'eu e meu marido',
        'eu e minha mulher',
        'eu e meu esposo',
        'eu e meu filho',
        'eu e minha filha',
        'eu sozinho',
        'eu sozinha',
        'sozinho',
        'sozinha'
    ];

    foreach ($palavrasAceitas as $palavra) {
        if ($textNorm === $palavra || str_contains($textNorm, $palavra)) {
            return true;
        }
    }

    if (preg_match('/\d+/', $text, $matches)) {
        $quantidade = (int)$matches[0];
        return $quantidade >= 1 && $quantidade <= 99;
    }

    $numerosPorExtenso = [
        'um' => 1,
        'uma' => 1,
        'dois' => 2,
        'duas' => 2,
        'tres' => 3,
        'quatro' => 4,
        'cinco' => 5,
        'seis' => 6,
        'sete' => 7,
        'oito' => 8,
        'nove' => 9,
        'dez' => 10,
        'onze' => 11,
        'doze' => 12,
        'treze' => 13,
        'quatorze' => 14,
        'catorze' => 14,
        'quinze' => 15,
        'dezesseis' => 16,
        'dezassete' => 17,
        'dezessete' => 17,
        'dezoito' => 18,
        'dezenove' => 19,
        'vinte' => 20
    ];

    foreach ($numerosPorExtenso as $palavra => $quantidade) {
        if (preg_match('/\b' . preg_quote($palavra, '/') . '\b/u', $textNorm)) {
            return $quantidade >= 1 && $quantidade <= 99;
        }
    }

    return false;
}

function is_valid_origem(string $text): bool
{
    $text = trim($text);
    $textNorm = normalize_text($text);

    if ($text === '' || contains_evasive_response($text)) {
        return false;
    }

    if (preg_match('/^[A-Za-z]{3}$/', $text)) {
        return true;
    }

    if (mb_strlen($text, 'UTF-8') < 2) {
        return false;
    }

    if (!preg_match('/\p{L}/u', $text)) {
        return false;
    }

    if (preg_match('/^\d+$/', $text)) {
        return false;
    }

    $invalidos = [
        'ok',
        'sim',
        'teste',
        'cidade',
        'origem',
        'aeroporto',
        'qualquer'
    ];

    if (in_array($textNorm, $invalidos, true)) {
        return false;
    }

    return true;
}

function is_valid_investimento(string $text): bool
{
    $text = trim($text);
    $textNorm = normalize_text($text);

    if ($text === '' || contains_evasive_response($text)) {
        return false;
    }

    $evasivasInvestimento = [
        'nao sei',
        'vou ver',
        'estou analisando',
        'estou vendo',
        'envia o que tem',
        'manda opcoes',
        'quero ver antes',
        'depende',
        'me passa valores',
        'qualquer valor',
        'sem orcamento',
        'a definir',
        'nao tenho valor',
        'nao tenho ideia',
        'ainda nao sei'
    ];

    foreach ($evasivasInvestimento as $evasiva) {
        if ($textNorm === $evasiva || str_contains($textNorm, $evasiva)) {
            return false;
        }
    }

    $temValorNumerico = preg_match('/(?:r\$\s*)?\d{1,3}(?:[\.\s]?\d{3})*(?:,\d{2})?|\d+\s*(?:k|mil)/iu', $text) === 1;
    $temFaixaValor = preg_match('/(?:entre|de|ate|até|acima de|mais de)\s*(?:r\$\s*)?\d+/iu', $text) === 1;

    if (!$temValorNumerico && !$temFaixaValor) {
        return false;
    }

    if (preg_match('/^\d+$/', $text)) {
        return (int)$text >= 1000;
    }

    return true;
}

function load_sessions(): array
{
    if (!file_exists(SESSION_FILE)) {
        return [];
    }

    $fp = fopen(SESSION_FILE, 'r');
    if (!$fp) {
        return [];
    }

    flock($fp, LOCK_SH);
    $content = stream_get_contents($fp);
    flock($fp, LOCK_UN);
    fclose($fp);

    if ($content === false || trim($content) === '') {
        return [];
    }

    $data = json_decode($content, true);
    return is_array($data) ? $data : [];
}

function save_sessions(array $sessions): void
{
    $json = json_encode($sessions, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return;
    }

    file_put_contents(SESSION_FILE, $json, LOCK_EX);
}

function get_user_session(string $from): array
{
    $sessions = load_sessions();

    if (!isset($sessions[$from]) || !is_array($sessions[$from])) {
        return [
            'state' => 'menu',
            'data' => []
        ];
    }

    return $sessions[$from];
}

function set_user_session(string $from, array $session): void
{
    $sessions = load_sessions();
    $sessions[$from] = $session;
    save_sessions($sessions);
}

function reset_user_session(string $from): void
{
    set_user_session($from, [
        'state' => 'menu',
        'data' => []
    ]);
}

function get_twilio_message_sid(): string
{
    foreach (['MessageSid', 'SmsMessageSid', 'SmsSid'] as $key) {
        if (isset($_POST[$key]) && trim((string)$_POST[$key]) !== '') {
            return trim((string)$_POST[$key]);
        }
    }

    return '';
}

function ensure_directory_exists(string $path): void
{
    if (!is_dir($path)) {
        @mkdir($path, 0755, true);
    }
}

function write_email_log(string $message): void
{
    ensure_directory_exists(dirname(EMAIL_DEBUG_LOG_PATH));
    $payload = '===== ' . date('c') . " =====\n" . $message . "\n\n";
    file_put_contents(EMAIL_DEBUG_LOG_PATH, $payload, FILE_APPEND | LOCK_EX);
}

function write_whatsapp_lead_log(string $message): void
{
    ensure_directory_exists(dirname(WHATSAPP_DEBUG_LOG_PATH));
    $payload = '===== ' . date('c') . " =====\n" . $message . "\n\n";
    file_put_contents(WHATSAPP_DEBUG_LOG_PATH, $payload, FILE_APPEND | LOCK_EX);
}

function load_config_file(string $path): array
{
    if (!file_exists($path) || !is_readable($path)) {
        $legacyPath = __DIR__ . '/twilio_whatsapp_sender.conf';

        if ($path !== $legacyPath && file_exists($legacyPath) && is_readable($legacyPath)) {
            write_email_log('Arquivo de configuração principal não encontrado em ' . $path . '. Usando fallback legado: ' . $legacyPath);
            $path = $legacyPath;
        } else {
            write_email_log('Arquivo de configuração não encontrado ou sem leitura: ' . $path);
            return [];
        }
    }

    $config = [];
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return [];
    }

    foreach ($lines as $line) {
        $line = trim($line);

        if ($line === '' || str_starts_with($line, ';') || str_starts_with($line, '#')) {
            continue;
        }

        $parts = explode('=', $line, 2);
        if (count($parts) !== 2) {
            continue;
        }

        $key = trim($parts[0]);
        $value = trim($parts[1]);

        if ($value !== '') {
            $firstChar = substr($value, 0, 1);
            $lastChar = substr($value, -1);

            if (($firstChar === '"' && $lastChar === '"') || ($firstChar === "'" && $lastChar === "'")) {
                $value = substr($value, 1, -1);
            }
        }

        if ($key !== '') {
            $config[$key] = $value;
        }
    }

    return $config;
}

function smtp_read_response($socket): string
{
    $response = '';

    while (($line = fgets($socket, 515)) !== false) {
        $response .= $line;
        if (strlen($line) >= 4 && $line[3] === ' ') {
            break;
        }
    }

    return $response;
}

function smtp_expect($socket, array $codes, string $context): string
{
    $response = smtp_read_response($socket);
    $code = substr($response, 0, 3);

    if (!in_array($code, $codes, true)) {
        throw new RuntimeException($context . ' | Resposta SMTP: ' . trim($response));
    }

    return $response;
}

function smtp_command($socket, string $command, array $expectedCodes, string $context): string
{
    fwrite($socket, $command . "\r\n");
    return smtp_expect($socket, $expectedCodes, $context);
}

function smtp_header_encode(string $text): string
{
    if (preg_match('/[^\x20-\x7E]/', $text)) {
        return '=?UTF-8?B?' . base64_encode($text) . '?=';
    }

    return $text;
}

function smtp_send_mail(array $config, string $to, string $subject, string $bodyText): bool
{
    $host = trim((string)($config['SMTP_HOST'] ?? ''));
    $port = (int)($config['SMTP_PORT'] ?? 587);
    $user = trim((string)($config['SMTP_USERNAME'] ?? ($config['SMTP_USER'] ?? '')));
    $pass = (string)($config['SMTP_PASSWORD'] ?? ($config['SMTP_PASS'] ?? ''));
    $secure = strtolower(trim((string)($config['SMTP_SECURE'] ?? 'tls')));
    $fromEmail = trim((string)($config['SMTP_FROM_EMAIL'] ?? $user));
    $fromName = trim((string)($config['SMTP_FROM_NAME'] ?? 'Macari Travel'));
    $replyTo = trim((string)($config['SMTP_REPLY_TO'] ?? $fromEmail));

    if ($host === '' || $user === '' || $pass === '' || $fromEmail === '' || $to === '') {
        write_email_log('SMTP não configurado. Verifique SMTP_HOST, SMTP_USERNAME, SMTP_PASSWORD, SMTP_FROM_EMAIL e LEAD_NOTIFICATION_EMAIL_TO.');
        return false;
    }

    $remote = ($secure === 'ssl' ? 'ssl://' : '') . $host;
    $errno = 0;
    $errstr = '';

    $contextOptions = [];
    if ($secure === 'ssl') {
        $contextOptions['ssl'] = [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'peer_name' => $host,
            'SNI_enabled' => true,
            'capture_peer_cert' => true,
            'disable_compression' => true,
        ];
    }

    $context = stream_context_create($contextOptions);

    set_error_handler(function ($severity, $message) {
        throw new RuntimeException("PHP warning: {$message}");
    });

    try {
        $socket = stream_socket_client(
            $remote . ':' . $port,
            $errno,
            $errstr,
            20,
            STREAM_CLIENT_CONNECT,
            $context
        );
    } catch (Throwable $e) {
        restore_error_handler();
        write_email_log(
            'Falha ao conectar no SMTP. '
            . 'Host=' . $host
            . ' Porta=' . $port
            . ' Secure=' . $secure
            . ' Errno=' . $errno
            . ' Errstr=' . $errstr
            . ' Excecao=' . $e->getMessage()
        );
        return false;
    }

    restore_error_handler();

    if (!$socket) {
        write_email_log(
            'Falha ao conectar no SMTP. '
            . 'Host=' . $host
            . ' Porta=' . $port
            . ' Secure=' . $secure
            . ' Errno=' . $errno
            . ' Errstr=' . $errstr
        );
        return false;
    }

    stream_set_timeout($socket, 20);

    try {
        smtp_expect($socket, ['220'], 'Conexão inicial');
        smtp_command($socket, 'EHLO ' . ($_SERVER['SERVER_NAME'] ?? 'localhost'), ['250'], 'EHLO');

        if ($secure === 'tls') {
            smtp_command($socket, 'STARTTLS', ['220'], 'STARTTLS');

            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('Falha ao ativar criptografia TLS.');
            }

            smtp_command($socket, 'EHLO ' . ($_SERVER['SERVER_NAME'] ?? 'localhost'), ['250'], 'EHLO após STARTTLS');
        }

        smtp_command($socket, 'AUTH LOGIN', ['334'], 'AUTH LOGIN');
        smtp_command($socket, base64_encode($user), ['334'], 'Usuário SMTP');
        smtp_command($socket, base64_encode($pass), ['235'], 'Senha SMTP');
        smtp_command($socket, 'MAIL FROM:<' . $fromEmail . '>', ['250'], 'MAIL FROM');
        smtp_command($socket, 'RCPT TO:<' . $to . '>', ['250', '251'], 'RCPT TO');
        smtp_command($socket, 'DATA', ['354'], 'DATA');

        $headers = [];
        $headers[] = 'From: ' . smtp_header_encode($fromName) . ' <' . $fromEmail . '>';
        $headers[] = 'To: <' . $to . '>';
        $headers[] = 'Reply-To: <' . $replyTo . '>';
        $headers[] = 'Subject: ' . smtp_header_encode($subject);
        $headers[] = 'MIME-Version: 1.0';
        $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        $headers[] = 'Content-Transfer-Encoding: 8bit';
        $headers[] = 'Date: ' . date(DATE_RFC2822);
        $headers[] = 'X-Mailer: Macari Travel WhatsApp Lead Bot';

        $message = implode("\r\n", $headers) . "\r\n\r\n" . str_replace("\n.", "\n..", $bodyText) . "\r\n.";
        smtp_command($socket, $message, ['250'], 'Envio do conteúdo');
        smtp_command($socket, 'QUIT', ['221'], 'QUIT');
        fclose($socket);

        write_email_log('E-mail de novo lead enviado com sucesso para ' . $to . '.');
        return true;
    } catch (Throwable $e) {
        write_email_log('Erro SMTP: ' . $e->getMessage());
        @fwrite($socket, "QUIT\r\n");
        fclose($socket);
        return false;
    }
}

function normalize_twilio_whatsapp_number(string $number): string
{
    $number = trim($number);

    if ($number === '') {
        return '';
    }

    if (str_starts_with($number, 'whatsapp:')) {
        return $number;
    }

    $number = preg_replace('/[^0-9+]/', '', $number);

    if ($number === '') {
        return '';
    }

    if (substr($number, 0, 1) !== '+') {
        $number = '+' . $number;
    }

    return 'whatsapp:' . $number;
}

function twilio_send_whatsapp_message(array $config, string $toNumber, string $message): bool
{
    $accountSid = trim((string)($config['TWILIO_ACCOUNT_SID'] ?? ''));
    $authToken = trim((string)($config['TWILIO_AUTH_TOKEN'] ?? ''));
    $fromWhatsapp = normalize_twilio_whatsapp_number((string)($config['TWILIO_FROM_WHATSAPP'] ?? ''));
    $toWhatsapp = normalize_twilio_whatsapp_number($toNumber);

    if ($accountSid === '' || $authToken === '' || $fromWhatsapp === '' || $toWhatsapp === '') {
        write_whatsapp_lead_log('Twilio WhatsApp não configurado. Verifique TWILIO_ACCOUNT_SID, TWILIO_AUTH_TOKEN, TWILIO_FROM_WHATSAPP e número de destino.');
        return false;
    }

    if (!function_exists('curl_init')) {
        write_whatsapp_lead_log('Extensão cURL do PHP não está disponível no servidor.');
        return false;
    }

    $postFields = [
        'From' => $fromWhatsapp,
        'To' => $toWhatsapp,
        'Body' => $message
    ];

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($accountSid) . '/Messages.json',
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($postFields),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD => $accountSid . ':' . $authToken,
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
        CURLOPT_TIMEOUT => 30
    ]);

    $rawResponse = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($curlError !== '') {
        write_whatsapp_lead_log('Erro cURL ao enviar WhatsApp de novo lead: ' . $curlError);
        return false;
    }

    $responseData = json_decode((string)$rawResponse, true);

    if ($httpCode >= 200 && $httpCode < 300 && is_array($responseData) && !empty($responseData['sid'])) {
        write_whatsapp_lead_log('WhatsApp de novo lead enviado com sucesso para ' . $toWhatsapp . '. SID: ' . $responseData['sid']);
        return true;
    }

    $detail = is_array($responseData)
        ? json_encode($responseData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        : (string)$rawResponse;

    write_whatsapp_lead_log('Falha ao enviar WhatsApp de novo lead. HTTP ' . $httpCode . '. Resposta: ' . $detail);
    return false;
}

function is_config_enabled(array $config, string $key, string $default = '0'): bool
{
    $value = strtolower(trim((string)($config[$key] ?? $default)));

    return in_array($value, ['1', 'true', 'yes', 'sim', 'on', 'ativo', 'ativado'], true);
}

function should_show_final_attendant_link(): bool
{
    $config = load_config_file(SMTP_CONFIG_PATH);

    return is_config_enabled($config, 'LEAD_FINAL_ATTENDANT_LINK_ENABLED', '1');
}

function get_final_message_text(): string
{
    $config = load_config_file(SMTP_CONFIG_PATH);
    $message = trim((string)($config['LEAD_FINAL_MESSAGE_TEXT'] ?? ''));

    if ($message === '') {
        return 'Em breve, um consultor da Macari Travel entrará em contato para dar continuidade ao seu atendimento.';
    }

    return $message;
}

function notify_new_lead_by_email(
    string $from,
    string $profileName,
    string $waId,
    string $tipoLead,
    string $nomeCompleto,
    string $email,
    string $destino,
    string $viajantes,
    string $origem,
    string $investimento,
    array $customAnswers = []
): void {
    $config = load_config_file(SMTP_CONFIG_PATH);

    if (!is_config_enabled($config, 'LEAD_NOTIFICATION_EMAIL_ENABLED', '1')) {
        write_email_log('Notificação por e-mail desativada em LEAD_NOTIFICATION_EMAIL_ENABLED.');
        return;
    }

    $to = trim((string)($config['LEAD_NOTIFICATION_EMAIL_TO'] ?? ''));

    if ($to === '') {
        write_email_log('LEAD_NOTIFICATION_EMAIL_TO está vazio. E-mail de novo lead não enviado.');
        return;
    }

    $subject = 'Novo lead WhatsApp - ' . $tipoLead;
    $body =
        "Novo lead recebido pelo WhatsApp da Macari Travel\n\n" .
        "Tipo de solicitação: {$tipoLead}\n" .
        "Nome: {$nomeCompleto}\n" .
        "E-mail: {$email}\n" .
        "Destino: {$destino}\n" .
        "Viajantes: {$viajantes}\n" .
        "Origem: {$origem}\n" .
        "Investimento aproximado: {$investimento}\n" .
        ($customAnswers !== [] ? "\nRespostas extras:\n" . format_custom_answers_text($customAnswers) . "\n" : "") .
        "\nDados técnicos\n" .
        "WhatsApp From: {$from}\n" .
        "ProfileName: {$profileName}\n" .
        "WaId: {$waId}\n" .
        "Data/hora: " . date('d/m/Y H:i:s') . "\n";

    $sent = smtp_send_mail($config, $to, $subject, $body);

    if (!$sent) {
        write_email_log('Falha ao enviar e-mail de novo lead para ' . $to . '. Consulte as linhas anteriores deste log.');
    }
}

function notify_new_lead_by_whatsapp(
    string $from,
    string $profileName,
    string $waId,
    string $tipoLead,
    string $nomeCompleto,
    string $email,
    string $destino,
    string $viajantes,
    string $origem,
    string $investimento,
    array $customAnswers = []
): void {
    $config = load_config_file(SMTP_CONFIG_PATH);

    if (!is_config_enabled($config, 'LEAD_NOTIFICATION_WHATSAPP_ENABLED', '0')) {
        write_whatsapp_lead_log('Notificação por WhatsApp desativada em LEAD_NOTIFICATION_WHATSAPP_ENABLED.');
        return;
    }

    $to = trim((string)($config['LEAD_NOTIFICATION_WHATSAPP_TO'] ?? ''));

    if ($to === '') {
        write_whatsapp_lead_log('LEAD_NOTIFICATION_WHATSAPP_TO está vazio. WhatsApp de novo lead não enviado.');
        return;
    }

    $message =
        "🚨 NOVO LEAD VIA WHATSAPP 🚨\n\n" .
        "Tipo: {$tipoLead}\n" .
        "Nome: {$nomeCompleto}\n" .
        "E-mail: {$email}\n" .
        "Destino: {$destino}\n" .
        "Viajantes: {$viajantes}\n" .
        "Origem: {$origem}\n" .
        "Investimento: {$investimento}\n" .
        ($customAnswers !== [] ? "\nRespostas extras:\n" . format_custom_answers_text($customAnswers) . "\n" : "") .
        "\nDados técnicos:\n" .
        "WhatsApp do lead: {$from}\n" .
        "ProfileName: {$profileName}\n" .
        "WaId: {$waId}\n" .
        "Data/hora: " . date('d/m/Y H:i:s');

    twilio_send_whatsapp_message($config, $to, $message);
}

function build_lead_whatsapp_text(
    string $tipoLead,
    string $nomeCompleto,
    string $email,
    string $destino,
    string $viajantes,
    string $origem,
    string $investimento,
    array $customAnswers = []
): string {
    $extraText = format_custom_answers_text($customAnswers);
    $lines = [
        "Olá! Vim pelo atendimento automático da Macari Travel.",
        "",
        "Já finalizei meu cadastro e gostaria de continuar o atendimento.",
        "",
        "Dados informados:",
        "Tipo de solicitação: {$tipoLead}"
    ];

    foreach ([
        'Nome' => $nomeCompleto,
        'E-mail' => $email,
        'Destino' => $destino,
        'Viajantes' => $viajantes,
        'Origem' => $origem,
        'Investimento aproximado' => $investimento
    ] as $label => $answer) {
        if (trim((string)$answer) !== '' && trim((string)$answer) !== '-') {
            $lines[] = $label . ': ' . $answer;
        }
    }

    if ($extraText !== '') {
        $lines[] = $extraText;
    }

    return implode("\n", $lines);
}

function create_lead_contact_short_link(
    string $tipoLead,
    string $nomeCompleto,
    string $email,
    string $destino,
    string $viajantes,
    string $origem,
    string $investimento,
    array $customAnswers = []
): string {
    ensure_directory_exists(LEAD_LINKS_DIR);

    try {
        $token = bin2hex(random_bytes(16));
    } catch (Throwable $e) {
        $token = md5(uniqid('lead_', true));
    }

    $message = build_lead_whatsapp_text(
        $tipoLead,
        $nomeCompleto,
        $email,
        $destino,
        $viajantes,
        $origem,
        $investimento,
        $customAnswers
    );

    $payload = [
        'created_at' => date('c'),
        'expires_at' => date('c', strtotime('+30 days')),
        'whatsapp_number' => get_company_whatsapp_number(),
        'message' => $message,
        'lead' => [
            'tipo' => $tipoLead,
            'nome' => $nomeCompleto,
            'email' => $email,
            'destino' => $destino,
            'viajantes' => $viajantes,
            'origem' => $origem,
            'investimento' => $investimento,
            'custom_answers' => $customAnswers
        ]
    ];

    $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if ($json === false) {
        write_whatsapp_lead_log('Falha ao gerar JSON do link curto do lead.');
        return WHATSAPP_EMPRESA_LINK . '?text=' . rawurlencode($message);
    }

    $path = rtrim(LEAD_LINKS_DIR, '/\\') . DIRECTORY_SEPARATOR . $token . '.json';

    if (@file_put_contents($path, $json, LOCK_EX) === false) {
        write_whatsapp_lead_log('Falha ao salvar link curto do lead em: ' . $path);
        return WHATSAPP_EMPRESA_LINK . '?text=' . rawurlencode($message);
    }

    return rtrim(PUBLIC_ZAP_BASE_URL, '/') . '/lead_redirect.php?t=' . rawurlencode($token);
}



function get_dynamic_lead_base_columns(): array
{
    return ['timestamp', 'from', 'profile_name', 'wa_id', 'interest'];
}

function get_dynamic_lead_csv_header(): array
{
    $header = get_dynamic_lead_base_columns();
    $used = [];

    foreach ($header as $column) {
        $used[$column] = true;
    }

    foreach (get_active_chatbot_flows() as $flow) {
        if (($flow['action'] ?? '') !== 'qualify') {
            continue;
        }

        foreach (get_active_chatbot_questions((string)($flow['id'] ?? '')) as $question) {
            $fieldKey = normalizeChatbotKey((string)($question['field_key'] ?? ''), 'campo');

            if ($fieldKey === '' || isset($used[$fieldKey])) {
                continue;
            }

            $header[] = $fieldKey;
            $used[$fieldKey] = true;
        }
    }

    return $header;
}

function get_csv_header(string $path): array
{
    if (!file_exists($path) || filesize($path) === 0) {
        return [];
    }

    $handle = fopen($path, 'r');

    if (!$handle) {
        return [];
    }

    $header = fgetcsv($handle, 0, ',', '"', '\\');
    fclose($handle);

    return is_array($header) ? $header : [];
}

function ensure_dynamic_leads_csv_header(string $path): void
{
    ensure_directory_exists(dirname($path));
    ensure_directory_exists(LEADS_BACKUP_DIR);

    $expectedHeader = get_dynamic_lead_csv_header();
    $currentHeader = get_csv_header($path);

    if ($currentHeader === $expectedHeader) {
        return;
    }

    if (file_exists($path) && filesize($path) > 0) {
        $backupPath = rtrim(LEADS_BACKUP_DIR, '/\\') . DIRECTORY_SEPARATOR . 'twilio_leads_auto_structure_change_' . date('Ymd_His') . '.csv.bak';
        @copy($path, $backupPath);
        write_whatsapp_lead_log('CSV de leads anterior salvo em backup por alteração estrutural: ' . $backupPath);
    }

    $handle = fopen($path, 'w');

    if (!$handle) {
        write_whatsapp_lead_log('Não foi possível recriar o CSV de leads com cabeçalho dinâmico: ' . $path);
        return;
    }

    fputcsv($handle, $expectedHeader, ',', '"', '\\');
    fclose($handle);
}

function build_dynamic_answers_text(array $data, bool $includeType = false): string
{
    $lines = [];
    $flowId = trim((string)($data['flow_id'] ?? ''));

    if ($includeType) {
        $lines[] = 'Tipo de solicitação: ' . trim((string)($data['tipo_lead'] ?? 'Solicitação'));
    }

    foreach (get_active_chatbot_questions($flowId) as $question) {
        $fieldKey = (string)($question['field_key'] ?? '');

        if ($fieldKey === '') {
            continue;
        }

        $label = isset($question['label']) && trim((string)$question['label']) !== '' ? (string)$question['label'] : $fieldKey;
        $answer = array_key_exists($fieldKey, $data) ? trim((string)$data[$fieldKey]) : '';
        $lines[] = $label . ': ' . ($answer !== '' ? $answer : '-');
    }

    return implode("\n", $lines);
}

function append_lead_csv(
    string $from,
    string $profileName,
    string $waId,
    string $tipoLead,
    array $data
): void {
    $flowId = trim((string)($data['flow_id'] ?? ''));
    $activeQuestions = get_active_chatbot_questions($flowId);
    $completionSid = trim((string)($data['_completion_message_sid'] ?? ''));

    if ($completionSid !== '' && zq_find_lead_by_completion_sid($from, $completionSid) !== null) {
        write_whatsapp_lead_log('Lead duplicado ignorado para MessageSid: ' . $completionSid);
        return;
    }

    $leadId = zq_save_lead_to_db($from, $profileName, $waId, $tipoLead, $data, $activeQuestions);

    if ($leadId !== null) {
        write_whatsapp_lead_log('Lead salvo no banco de dados com sucesso. ID: ' . $leadId);
    }

    $path = LEADS_CSV_PATH;
    ensure_dynamic_leads_csv_header($path);

    $handle = fopen($path, 'a');

    if (!$handle) {
        write_whatsapp_lead_log('Não foi possível abrir o CSV de leads para escrita: ' . $path);
        return;
    }

    $row = [
        date('c'),
        $from,
        $profileName,
        $waId,
        $tipoLead
    ];

    foreach ($activeQuestions as $question) {
        $fieldKey = (string)($question['field_key'] ?? '');
        $row[] = $fieldKey !== '' && array_key_exists($fieldKey, $data) ? trim((string)$data[$fieldKey]) : '';
    }

    fputcsv($handle, $row, ',', '"', '\\');
    fclose($handle);

    write_whatsapp_lead_log('Lead salvo no CSV dinâmico com sucesso: ' . build_dynamic_answers_text($data, true));
}

$from = isset($_POST['From']) ? trim((string)$_POST['From']) : '';
$body = isset($_POST['Body']) ? trim((string)$_POST['Body']) : '';
$profileName = isset($_POST['ProfileName']) ? trim((string)$_POST['ProfileName']) : '';
$waId = isset($_POST['WaId']) ? trim((string)$_POST['WaId']) : '';

$bodyNorm = normalize_text($body);
$firstName = first_name_from_profile($profileName);
$saudacaoNome = $firstName !== '' ? "Olá, {$firstName}! 👋" : "Olá! 👋";

$menuCommands = ['menu', 'inicio', 'início', 'voltar', 'reiniciar', 'comecar', 'começar'];
$saudacoes = ['oi', 'ola', 'olá', 'bom dia', 'boa tarde', 'boa noite'];

$menuMessage = build_chatbot_menu_message($saudacaoNome);

if ($from === '') {
    xml_response('Não consegui identificar o remetente da mensagem.');
}

$session = get_user_session($from);
$state = $session['state'] ?? 'menu';
$data = $session['data'] ?? [];
$messageSid = get_twilio_message_sid();

if ($bodyNorm === '' || in_array($bodyNorm, $saudacoes, true)) {
    reset_user_session($from);
    xml_response($menuMessage);
}

if (in_array($bodyNorm, $menuCommands, true)) {
    reset_user_session($from);
    xml_response($menuMessage);
}

if ($state === 'finalizado') {
    $finalResponse = isset($data['_final_response']) && trim((string)$data['_final_response']) !== ''
        ? (string)$data['_final_response']
        : $menuMessage;

    reset_user_session($from);
    xml_response($finalResponse);
}

$currentFlowId = isset($data['flow_id']) ? trim((string)$data['flow_id']) : null;
$currentQuestion = find_chatbot_question_by_state_for_flow((string)$state, $currentFlowId);

if ($currentQuestion !== null) {
    if (!validate_chatbot_answer($currentQuestion, $body)) {
        xml_response(resposta_erro_qualificacao((string)$currentQuestion['validation']));
    }

    $data['tipo_lead'] = trim((string)($data['tipo_lead'] ?? 'Lead'));
    $data[(string)($currentQuestion['field_key'] ?? $currentQuestion['data_key'] ?? $currentQuestion['id'] ?? 'resposta')] = trim($body);

    $nextQuestion = get_next_chatbot_question((string)$state, $currentFlowId);

    if ($nextQuestion !== null) {
        set_user_session($from, [
            'state' => chatbot_question_state($nextQuestion),
            'data' => $data
        ]);

        xml_response(resposta_proxima_pergunta($nextQuestion));
    }

    $tipoLead = trim((string)($data['tipo_lead'] ?? 'Solicitação'));
    $flowId = trim((string)($data['flow_id'] ?? ''));
    $flow = $flowId !== '' ? find_chatbot_flow_by_id($flowId) : null;
    $nomeCompleto = trim((string)($data['nome_completo'] ?? ''));
    $email = trim((string)($data['email'] ?? ''));
    $destino = trim((string)($data['destino'] ?? ''));
    $viajantes = trim((string)($data['quantos_viajantes'] ?? ''));
    $origem = trim((string)($data['cidade_origem'] ?? ''));
    $investimento = trim((string)($data['investimento_aproximado'] ?? ''));
    $customAnswers = build_custom_answers($data, $flowId);

    if ($nomeCompleto === '') { $nomeCompleto = '-'; }
    if ($email === '') { $email = '-'; }
    if ($destino === '') { $destino = '-'; }
    if ($viajantes === '') { $viajantes = '-'; }
    if ($origem === '') { $origem = '-'; }
    if ($investimento === '') { $investimento = '-'; }

    $mensagemAtendente = '';

    $showAttendantLink = $flow === null || !array_key_exists('show_attendant_link', $flow) || !empty($flow['show_attendant_link']);

    if ($showAttendantLink && should_show_final_attendant_link()) {
        $linkWhatsapp = create_lead_contact_short_link(
            $tipoLead,
            $nomeCompleto,
            $email,
            $destino,
            $viajantes,
            $origem,
            $investimento,
            $customAnswers
        );

        $mensagemAtendente =
            "📲 *Quer falar agora com um atendente?*\n"
            . "Clique no link abaixo para abrir o WhatsApp oficial com seus dados já preenchidos:\n"
            . $linkWhatsapp . "\n\n";
    }

    reset_user_session($from);

    $summaryText = build_flow_answers_summary_text($tipoLead, $data, $flowId);
    $configuredFinalMessage = ($flow !== null && trim((string)($flow['final_message'] ?? '')) !== '')
        ? trim((string)$flow['final_message'])
        : get_final_message_text();
    $configuredFinalMessage = apply_final_message_placeholders($configuredFinalMessage, [
        'resumo' => $summaryText,
        'tipo' => $tipoLead,
        'tipo_solicitacao' => $tipoLead,
        'nome' => $nomeCompleto,
        'email' => $email,
        'destino' => $destino,
        'viajantes' => $viajantes,
        'origem' => $origem,
        'investimento' => $investimento,
        'respostas_adicionais' => format_custom_answers_text($customAnswers)
    ]);

    $finalResponse =
        resposta_qualificacao('finalizacao') . "\n\n"
        . "Recebi suas informações e já registrei sua solicitação.\n\n"
        . (str_contains($configuredFinalMessage, $summaryText) ? '' : $summaryText . "\n\n")
        . $configuredFinalMessage . "\n\n"
        . $mensagemAtendente
        . "Para voltar ao menu principal, envie *menu*.";

    if ($messageSid !== '') {
        $data['_completion_message_sid'] = $messageSid;
    }
    $data['_final_response'] = $finalResponse;

    set_user_session($from, [
        'state' => 'finalizado',
        'data' => $data
    ]);

    append_lead_csv(
        $from,
        $profileName,
        $waId,
        $tipoLead,
        $data
    );

    xml_response_then_continue($finalResponse);

    notify_new_lead_by_email(
        $from,
        $profileName,
        $waId,
        $tipoLead,
        $nomeCompleto,
        $email,
        $destino,
        $viajantes,
        $origem,
        $investimento,
        $customAnswers
    );

    notify_new_lead_by_whatsapp(
        $from,
        $profileName,
        $waId,
        $tipoLead,
        $nomeCompleto,
        $email,
        $destino,
        $viajantes,
        $origem,
        $investimento,
        $customAnswers
    );

    exit;
}

if ($state === 'menu') {
    $flow = find_chatbot_flow_by_message($bodyNorm);

    if ($flow !== null) {
        $action = (string)($flow['action'] ?? 'qualify');

        if ($action === 'qualify') {
            $intro = trim((string)($flow['intro'] ?? ''));
            if ($intro === '') {
                $intro = 'Você escolheu *' . (string)($flow['label'] ?? 'esta opção') . '*.';
            }

            start_qualification_session($from, $flow, $saudacaoNome . "\n" . $intro);
        }

        reset_user_session($from);

        if ($action === 'attendant') {
            xml_response(flow_response_with_return(
                $saudacaoNome,
                "Perfeito!\n\nPara falar com um atendente, acesse diretamente:\n" . WHATSAPP_EMPRESA_LINK
            ));
        }

        $response = trim((string)($flow['response'] ?? ''));
        $url = trim((string)($flow['url'] ?? ''));

        if ($response === '' && $url !== '') {
            $response = "Acesse diretamente:\n" . $url;
        }

        if ($response === '') {
            $response = 'Recebi sua escolha: ' . (string)($flow['label'] ?? 'opção') . '.';
        }

        xml_response(flow_response_with_return($saudacaoNome, $response));
    }

    xml_response(build_chatbot_invalid_menu_message($saudacaoNome));
}

xml_response(
    $saudacaoNome . "\n"
    . "Pode continuar me enviando as informações por aqui.\n"
    . "Se quiser voltar ao menu principal, envie *menu*."
);
