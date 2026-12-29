<?php

/**
 * OpenWA Notify - página de configuração
 */

if (!defined('GLPI_ROOT')) {
    include('../../../inc/includes.php');
}

Session::checkRight('config', UPDATE);

global $CFG_GLPI;
$self = (method_exists('Plugin', 'getWebDir') ? Plugin::getWebDir('openwanotify') : $CFG_GLPI['root_doc'] . '/plugins/openwanotify') . '/front/config.form.php';

$checkboxes = [
    'enabled', 'verify_ssl',
    'ticket_notify_requester', 'ticket_notify_assigned',
    'followup_notify_requester', 'followup_notify_assigned', 'followup_skip_author',
    'send_immediately',
];
$texts = [
    'base_url', 'session_id', 'endpoint_path', 'api_key_header', 'payload_format', 'timeout',
    'default_country_code', 'ticket_extra_recipients', 'followup_extra_recipients',
    'followup_private_mode', 'max_content_length', 'template_ticket', 'template_followup',
];

if (isset($_POST['update'])) {
    $values = [];
    foreach ($checkboxes as $k) {
        $values[$k] = !empty($_POST[$k]) ? '1' : '0';
    }
    foreach ($texts as $k) {
        if (isset($_POST[$k])) {
            $values[$k] = $_POST[$k];
        }
    }
    // Só troca a chave se algo foi digitado
    if (isset($_POST['api_key']) && $_POST['api_key'] !== '') {
        $values['api_key'] = trim($_POST['api_key']);
    }
    if (!empty($_POST['clear_api_key'])) {
        $values['api_key'] = '';
    }
    Config::setConfigurationValues(PluginOpenwanotifyConfig::CONTEXT, $values);
    Session::addMessageAfterRedirect('Configuração salva.', false, INFO);
    Html::back();
}

if (isset($_POST['test'])) {
    $cfg    = PluginOpenwanotifyConfig::getAll();
    $number = PluginOpenwanotifyConfig::clean((string) ($_POST['test_number'] ?? ''));
    $chatId = PluginOpenwanotifyNotifier::toChatId($number, $cfg);
    if ($chatId === null) {
        Session::addMessageAfterRedirect('Número de teste inválido.', false, ERROR);
    } else {
        $error = null;
        $ok = PluginOpenwanotifyNotifier::send($chatId, "✅ Teste do plugin OpenWA Notify do GLPI.", $cfg, $error);
        if ($ok) {
            Session::addMessageAfterRedirect("Mensagem de teste enviada para $chatId.", false, INFO);
        } else {
            Session::addMessageAfterRedirect("Falha no envio para $chatId: " . htmlspecialchars((string) $error), false, ERROR);
        }
    }
    Html::back();
}

if (isset($_POST['flush'])) {
    $cfg = PluginOpenwanotifyConfig::getAll();
    [$sent, $fail] = PluginOpenwanotifyNotifier::processQueue($cfg, [], 100);
    Session::addMessageAfterRedirect("Fila processada: $sent enviada(s), $fail falha(s).", false, $fail ? WARNING : INFO);
    Html::back();
}

/* ------------------------------------------------------------------------- */

$cfg = PluginOpenwanotifyConfig::getAll();
$e   = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$chk = fn($k) => !empty($cfg[$k]) ? 'checked' : '';
$sel = fn($k, $v) => ((string) $cfg[$k] === $v) ? 'selected' : '';

Html::header('OpenWA Notify', $_SERVER['PHP_SELF'], 'config', 'plugins');

// Estatística da fila
global $DB;
$stats = [0 => 0, 1 => 0, 2 => 0, 3 => 0, 4 => 0];
foreach ($DB->request([
    'SELECT' => ['status', 'COUNT' => 'id AS total'],
    'FROM'   => PluginOpenwanotifyNotifier::QUEUE_TABLE,
    'GROUPBY' => 'status',
]) as $r) {
    $stats[(int) $r['status']] = (int) $r['total'];
}
$lastErrors = $DB->request([
    'FROM'  => PluginOpenwanotifyNotifier::QUEUE_TABLE,
    'WHERE' => ['NOT' => ['last_error' => null]],
    'ORDER' => 'id DESC',
    'LIMIT' => 5,
]);

$hasKey = $cfg['api_key'] !== '' ? '(chave salva — deixe vazio para manter)' : '(nenhuma chave salva)';

echo "<div class='center' style='max-width:1000px;margin:auto'>";
echo "<form method='post' action='" . $e($self) . "'>";
echo "<table class='tab_cadre_fixe'>";

echo "<tr><th colspan='2'>OpenWA Notify — Conexão</th></tr>";
echo "<tr class='tab_bg_1'><td style='width:35%'>Ativar notificações</td><td><input type='checkbox' name='enabled' value='1' {$chk('enabled')}></td></tr>";
echo "<tr class='tab_bg_1'><td>URL base do OpenWA</td><td><input type='text' class='form-control' name='base_url' value='{$e($cfg['base_url'])}' placeholder='http://192.168.0.10:2785'></td></tr>";
echo "<tr class='tab_bg_1'><td>ID da sessão</td><td><input type='text' class='form-control' name='session_id' value='{$e($cfg['session_id'])}'><small>Nome da sessão no painel do OpenWA (substitui <code>{session}</code> no caminho)</small></td></tr>";
echo "<tr class='tab_bg_1'><td>Caminho do endpoint</td><td><input type='text' class='form-control' name='endpoint_path' value='{$e($cfg['endpoint_path'])}'><small>OpenWA: <code>/api/sessions/{session}/messages/send-text</code></small></td></tr>";
echo "<tr class='tab_bg_1'><td>Formato do JSON</td><td><select class='form-select' name='payload_format'>"
    . "<option value='openwa' {$sel('payload_format','openwa')}>OpenWA Gateway: {\"chatId\",\"text\"}</option>"
    . "<option value='wa_automate' {$sel('payload_format','wa_automate')}>open-wa/wa-automate: {\"args\":{\"to\",\"content\"}}</option>"
    . "<option value='flat' {$sel('payload_format','flat')}>simples: {\"to\",\"content\"}</option>"
    . "</select></td></tr>";
echo "<tr class='tab_bg_1'><td>Nome do header da chave</td><td><input type='text' class='form-control' name='api_key_header' value='{$e($cfg['api_key_header'])}'><small>OpenWA: <code>X-API-Key</code></small></td></tr>";
echo "<tr class='tab_bg_1'><td>Chave da API <small>{$hasKey}</small></td><td><input type='password' class='form-control' name='api_key' value='' autocomplete='new-password'> <label><input type='checkbox' name='clear_api_key' value='1'> apagar chave</label></td></tr>";
echo "<tr class='tab_bg_1'><td>Timeout (segundos)</td><td><input type='number' class='form-control' name='timeout' min='1' max='60' value='{$e($cfg['timeout'])}'></td></tr>";
echo "<tr class='tab_bg_1'><td>Verificar certificado SSL</td><td><input type='checkbox' name='verify_ssl' value='1' {$chk('verify_ssl')}></td></tr>";
echo "<tr class='tab_bg_1'><td>DDI padrão</td><td><input type='text' class='form-control' name='default_country_code' value='{$e($cfg['default_country_code'])}'><small>Adicionado a números com até 11 dígitos. O telefone vem do campo Celular do usuário (ou Telefone / Telefone 2).</small></td></tr>";

echo "<tr><th colspan='2'>Abertura de chamado</th></tr>";
echo "<tr class='tab_bg_1'><td>Notificar solicitante(s)</td><td><input type='checkbox' name='ticket_notify_requester' value='1' {$chk('ticket_notify_requester')}></td></tr>";
echo "<tr class='tab_bg_1'><td>Notificar técnicos/grupos atribuídos</td><td><input type='checkbox' name='ticket_notify_assigned' value='1' {$chk('ticket_notify_assigned')}></td></tr>";
echo "<tr class='tab_bg_1'><td>Destinatários extras<br><small>números ou IDs de grupo (…@g.us), um por linha</small></td><td><textarea class='form-control' name='ticket_extra_recipients' rows='3'>{$e($cfg['ticket_extra_recipients'])}</textarea></td></tr>";
echo "<tr class='tab_bg_1'><td>Modelo da mensagem</td><td><textarea class='form-control' name='template_ticket' rows='8'>{$e($cfg['template_ticket'])}</textarea></td></tr>";

echo "<tr><th colspan='2'>Novo acompanhamento</th></tr>";
echo "<tr class='tab_bg_1'><td>Notificar solicitante(s)</td><td><input type='checkbox' name='followup_notify_requester' value='1' {$chk('followup_notify_requester')}></td></tr>";
echo "<tr class='tab_bg_1'><td>Notificar técnicos/grupos atribuídos</td><td><input type='checkbox' name='followup_notify_assigned' value='1' {$chk('followup_notify_assigned')}></td></tr>";
echo "<tr class='tab_bg_1'><td>Não notificar o autor do acompanhamento</td><td><input type='checkbox' name='followup_skip_author' value='1' {$chk('followup_skip_author')}></td></tr>";
echo "<tr class='tab_bg_1'><td>Acompanhamentos privados</td><td><select class='form-select' name='followup_private_mode'>"
    . "<option value='staff' {$sel('followup_private_mode','staff')}>Só técnicos e extras (não vai ao solicitante)</option>"
    . "<option value='none' {$sel('followup_private_mode','none')}>Não notificar</option>"
    . "<option value='all' {$sel('followup_private_mode','all')}>Notificar todos, inclusive solicitante</option>"
    . "</select></td></tr>";
echo "<tr class='tab_bg_1'><td>Destinatários extras</td><td><textarea class='form-control' name='followup_extra_recipients' rows='3'>{$e($cfg['followup_extra_recipients'])}</textarea></td></tr>";
echo "<tr class='tab_bg_1'><td>Modelo da mensagem</td><td><textarea class='form-control' name='template_followup' rows='8'>{$e($cfg['template_followup'])}</textarea></td></tr>";

echo "<tr><th colspan='2'>Comportamento</th></tr>";
echo "<tr class='tab_bg_1'><td>Enviar na hora<br><small>se desmarcado, só a tarefa automática envia</small></td><td><input type='checkbox' name='send_immediately' value='1' {$chk('send_immediately')}></td></tr>";
echo "<tr class='tab_bg_1'><td>Tamanho máximo do conteúdo</td><td><input type='number' class='form-control' name='max_content_length' min='0' value='{$e($cfg['max_content_length'])}'><small>0 = sem limite</small></td></tr>";
echo "<tr class='tab_bg_2'><td colspan='2'><small>Variáveis: <code>{id} {title} {content} {requester} {author} {entity} {priority} {status} {url} {private}</code></small></td></tr>";

echo "<tr class='tab_bg_2'><td colspan='2' class='center'><button type='submit' name='update' value='1' class='btn btn-primary'>Salvar</button></td></tr>";
echo "</table>";
Html::closeForm();

// Teste e fila
echo "<form method='post' action='" . $e($self) . "'>";
echo "<table class='tab_cadre_fixe'>";
echo "<tr><th colspan='2'>Teste e fila</th></tr>";
echo "<tr class='tab_bg_1'><td style='width:35%'>Número para teste</td><td><input type='text' class='form-control' name='test_number' placeholder='92999999999'> "
    . "<button type='submit' name='test' value='1' class='btn btn-secondary mt-1'>Enviar teste</button></td></tr>";
echo "<tr class='tab_bg_1'><td>Fila<br><small>Incertas: o OpenWA não sabe se a mensagem saiu. Confira no WhatsApp; elas não são reenviadas sozinhas.</small></td><td>Pendentes: <b>{$stats[0]}</b> · Enviando: <b>{$stats[4]}</b> · Enviadas: <b>{$stats[1]}</b> · Incertas: <b>{$stats[3]}</b> · Falharam: <b>{$stats[2]}</b> "
    . "<button type='submit' name='flush' value='1' class='btn btn-secondary ms-2'>Processar pendentes agora</button></td></tr>";
foreach ($lastErrors as $r) {
    echo "<tr class='tab_bg_2'><td><small>#{$r['id']} {$e($r['recipient'])} ({$e($r['date_creation'])})</small></td><td><small>{$e($r['last_error'])}</small></td></tr>";
}
echo "</table>";
Html::closeForm();
echo "</div>";

Html::footer();
