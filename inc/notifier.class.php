<?php

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access this file directly");
}

/**
 * Monta e envia as notificações WhatsApp via OpenWA.
 */
class PluginOpenwanotifyNotifier extends CommonDBTM
{
    public const QUEUE_TABLE = 'glpi_plugin_openwanotify_queues';

    public const STATUS_PENDING   = 0;
    public const STATUS_SENT      = 1;
    public const STATUS_FAILED    = 2;
    public const STATUS_UNCERTAIN = 3; // o OpenWA não sabe se saiu: não reenvia sozinho
    public const STATUS_SENDING   = 4; // linha reservada por um processo que está enviando

    public const MAX_ATTEMPTS = 5;

    /** Depois disso, uma linha "enviando" é considerada abandonada e volta a pendente. */
    public const SENDING_STALE_MINUTES = 10;

    public const RESULT_SENT      = 'sent';
    public const RESULT_RETRY     = 'retry';
    public const RESULT_UNCERTAIN = 'uncertain';
    public const RESULT_FAILED    = 'failed';

    public static function getTable($classname = null)
    {
        return self::QUEUE_TABLE;
    }

    /* =====================================================================
     * Hooks
     * ===================================================================== */

    /**
     * Hook item_add: Ticket
     */
    public static function onTicketAdd(CommonDBTM $ticket)
    {
        try {
            $cfg = PluginOpenwanotifyConfig::getAll();
            if (empty($cfg['enabled'])) {
                self::log('Ticket #' . $ticket->getID() . ': notificações desativadas na configuração');
                return;
            }

            $users = [];
            if (!empty($cfg['ticket_notify_requester'])) {
                $users = array_merge($users, self::getActorUsers($ticket, CommonITILActor::REQUESTER, false));
            }
            if (!empty($cfg['ticket_notify_assigned'])) {
                $users = array_merge($users, self::getActorUsers($ticket, CommonITILActor::ASSIGN, true));
            }

            $recipients = self::usersToRecipients($users, $cfg);
            $recipients = array_merge($recipients, self::parseExtra($cfg['ticket_extra_recipients'], $cfg));

            $vars = self::ticketVars($ticket, $cfg);
            $message = self::render($cfg['template_ticket'], $vars);

            self::enqueueAndMaybeSend('ticket_add', 'Ticket', (int) $ticket->getID(), $recipients, $message, $cfg);
        } catch (\Throwable $e) {
            self::log('onTicketAdd: ' . $e->getMessage());
        }
    }

    /**
     * Hook item_add: ITILFollowup
     */
    public static function onFollowupAdd(CommonDBTM $followup)
    {
        try {
            $cfg = PluginOpenwanotifyConfig::getAll();
            if (empty($cfg['enabled'])) {
                return;
            }
            if (($followup->fields['itemtype'] ?? '') !== 'Ticket') {
                return;
            }

            $ticket = new Ticket();
            if (!$ticket->getFromDB((int) $followup->fields['items_id'])) {
                return;
            }

            $isPrivate   = !empty($followup->fields['is_private']);
            $privateMode = $cfg['followup_private_mode'];
            if ($isPrivate && $privateMode === 'none') {
                return;
            }

            $users = [];
            // Acompanhamento privado não vai para o solicitante (a menos que modo "all")
            if (!empty($cfg['followup_notify_requester']) && (!$isPrivate || $privateMode === 'all')) {
                $users = array_merge($users, self::getActorUsers($ticket, CommonITILActor::REQUESTER, false));
            }
            if (!empty($cfg['followup_notify_assigned'])) {
                $users = array_merge($users, self::getActorUsers($ticket, CommonITILActor::ASSIGN, true));
            }

            $authorId = (int) ($followup->fields['users_id'] ?? 0);
            if (!empty($cfg['followup_skip_author']) && $authorId > 0) {
                $users = array_filter($users, fn($id) => (int) $id !== $authorId);
            }

            $recipients = self::usersToRecipients($users, $cfg);
            if (!$isPrivate || $privateMode !== 'none') {
                $recipients = array_merge($recipients, self::parseExtra($cfg['followup_extra_recipients'], $cfg));
            }

            $vars = self::ticketVars($ticket, $cfg);
            $vars['{author}']  = self::userName($authorId);
            $vars['{content}'] = self::plainText($followup->fields['content'] ?? '', (int) $cfg['max_content_length']);
            $vars['{private}'] = $isPrivate ? 'Privado' : 'Público';

            $message = self::render($cfg['template_followup'], $vars);

            self::enqueueAndMaybeSend('followup_add', 'ITILFollowup', (int) $followup->getID(), $recipients, $message, $cfg);
        } catch (\Throwable $e) {
            self::log('onFollowupAdd: ' . $e->getMessage());
        }
    }

    /* =====================================================================
     * Destinatários
     * ===================================================================== */

    /**
     * IDs de usuários de um tipo de ator (inclui membros dos grupos, se pedido).
     */
    private static function getActorUsers(CommonITILObject $item, int $type, bool $includeGroups): array
    {
        $ids = [];
        foreach ($item->getUsers($type) as $row) {
            if (!empty($row['users_id'])) {
                $ids[] = (int) $row['users_id'];
            }
        }
        if ($includeGroups) {
            foreach ($item->getGroups($type) as $row) {
                if (!empty($row['groups_id'])) {
                    foreach (Group_User::getGroupUsers((int) $row['groups_id']) as $u) {
                        $ids[] = (int) $u['id'];
                    }
                }
            }
        }
        return array_values(array_unique($ids));
    }

    private static function usersToRecipients(array $userIds, array $cfg): array
    {
        $out  = [];
        $user = new User();
        foreach (array_unique($userIds) as $id) {
            if (!$user->getFromDB((int) $id) || empty($user->fields['is_active'])) {
                continue;
            }
            foreach (['mobile', 'phone', 'phone2'] as $field) {
                $chatId = self::toChatId((string) ($user->fields[$field] ?? ''), $cfg);
                if ($chatId !== null) {
                    $out[] = $chatId;
                    break;
                }
            }
        }
        return $out;
    }

    private static function parseExtra(string $list, array $cfg): array
    {
        $out = [];
        foreach (preg_split('/[\s,;]+/', $list) as $item) {
            $chatId = self::toChatId($item, $cfg);
            if ($chatId !== null) {
                $out[] = $chatId;
            }
        }
        return $out;
    }

    /**
     * Converte telefone em chatId do WhatsApp (5592999999999@c.us).
     * IDs já prontos (@c.us / @g.us) são mantidos.
     */
    public static function toChatId(string $raw, array $cfg): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        if (preg_match('/^[0-9\-]+@((c|g)\.us|lid)$/', $raw)) {
            return $raw;
        }
        $hasPlus = str_starts_with($raw, '+');
        $digits  = preg_replace('/\D+/', '', $raw);
        $digits  = ltrim($digits, '0');
        if (strlen($digits) < 8) {
            return null;
        }
        $cc = preg_replace('/\D+/', '', (string) $cfg['default_country_code']);
        // Número nacional (ex.: 92999999999) -> adiciona DDI
        // (no Brasil, número nacional tem 10-11 dígitos; com 55 fica 12-13)
        if (!$hasPlus && $cc !== '' && strlen($digits) <= 11) {
            $digits = $cc . $digits;
        }
        return $digits . '@c.us';
    }

    /* =====================================================================
     * Mensagem
     * ===================================================================== */

    private static function ticketVars(Ticket $ticket, array $cfg): array
    {
        global $CFG_GLPI;

        $id = (int) $ticket->getID();

        $requesters = [];
        foreach ($ticket->getUsers(CommonITILActor::REQUESTER) as $row) {
            if (!empty($row['users_id'])) {
                $requesters[] = self::userName((int) $row['users_id']);
            } elseif (!empty($row['alternative_email'])) {
                $requesters[] = $row['alternative_email'];
            }
        }

        return [
            '{id}'        => (string) $id,
            '{title}'     => self::plainText($ticket->fields['name'] ?? '', 0),
            '{content}'   => self::plainText($ticket->fields['content'] ?? '', (int) $cfg['max_content_length']),
            '{requester}' => $requesters ? implode(', ', $requesters) : '-',
            '{author}'    => self::userName((int) ($ticket->fields['users_id_recipient'] ?? 0)),
            '{entity}'    => self::plainText(Dropdown::getDropdownName('glpi_entities', (int) $ticket->fields['entities_id']), 0),
            '{priority}'  => self::plainText(CommonITILObject::getPriorityName((int) ($ticket->fields['priority'] ?? 3)), 0),
            '{status}'    => self::plainText(Ticket::getStatus((int) ($ticket->fields['status'] ?? 1)), 0),
            '{url}'       => rtrim((string) $CFG_GLPI['url_base'], '/') . '/front/ticket.form.php?id=' . $id,
            '{private}'   => '',
        ];
    }

    private static function render(string $template, array $vars): string
    {
        return trim(strtr($template, $vars));
    }

    private static function userName(int $id): string
    {
        if ($id <= 0) {
            return '-';
        }
        $user = new User();
        if ($user->getFromDB($id)) {
            return self::plainText($user->getFriendlyName(), 0);
        }
        return '-';
    }

    /**
     * HTML do GLPI -> texto simples para WhatsApp.
     */
    public static function plainText($html, int $max): string
    {
        $text = PluginOpenwanotifyConfig::clean((string) $html);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('#<br\s*/?>#i', "\n", $text);
        $text = preg_replace('#</(p|div|li|tr|h[1-6])>#i', "\n", $text);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t]+/", ' ', $text);
        $text = preg_replace("/\n\s*\n+/", "\n\n", $text);
        $text = trim($text);
        if ($max > 0 && mb_strlen($text) > $max) {
            $text = rtrim(mb_substr($text, 0, $max)) . '…';
        }
        return $text;
    }

    /* =====================================================================
     * Fila e envio
     * ===================================================================== */

    private static function enqueueAndMaybeSend(string $event, string $itemtype, int $itemsId, array $recipients, string $message, array $cfg): void
    {
        global $DB;

        $recipients = array_values(array_unique(array_filter($recipients)));
        self::log("$event $itemtype #$itemsId: " . count($recipients) . ' destinatário(s) ' . implode(', ', $recipients));
        if (!$recipients || $message === '') {
            return;
        }

        $ids = [];
        foreach ($recipients as $to) {
            $DB->insert(self::QUEUE_TABLE, [
                'event'         => self::dbv($event),
                'itemtype'      => self::dbv($itemtype),
                'items_id'      => $itemsId,
                'recipient'     => self::dbv($to),
                'message'       => self::dbv($message),
                'status'        => self::STATUS_PENDING,
                'attempts'      => 0,
                'date_creation' => date('Y-m-d H:i:s'),
            ]);
            $newId = (int) $DB->insertId();
            if ($newId > 0) {
                $ids[] = $newId;
            } else {
                self::log("$itemtype #$itemsId: falha ao gravar na fila para $to (veja sql-errors.log)");
            }
        }

        if (!empty($cfg['send_immediately'])) {
            self::processQueue($cfg, $ids);
        }
    }

    /**
     * Processa itens pendentes da fila. Retorna [enviados, falhas].
     */
    public static function processQueue(array $cfg, array $onlyIds = [], int $limit = 50): array
    {
        global $DB;

        $where = [
            'status'   => self::STATUS_PENDING,
            'attempts' => ['<', self::MAX_ATTEMPTS],
        ];
        if ($onlyIds) {
            $where['id'] = $onlyIds;
        }

        $rows = $DB->request([
            'FROM'  => self::QUEUE_TABLE,
            'WHERE' => $where,
            'ORDER' => 'id ASC',
            'LIMIT' => $limit,
        ]);

        $sent = 0;
        $fail = 0;
        foreach ($rows as $row) {
            // Reserva a linha: se outro processo (envio imediato, tarefa automática ou o botão
            // "Processar pendentes") já a pegou, pula. Evita enviar a mesma mensagem duas vezes.
            $DB->update(self::QUEUE_TABLE, [
                'status'    => self::STATUS_SENDING,
                'date_send' => date('Y-m-d H:i:s'),
            ], [
                'id'     => $row['id'],
                'status' => self::STATUS_PENDING,
            ]);
            if ($DB->affectedRows() < 1) {
                continue;
            }

            $error    = null;
            $result   = self::deliver($row['recipient'], (string) $row['message'], $cfg, self::idempotencyKey($row), $error);
            $attempts = (int) $row['attempts'] + 1;

            if ($result === self::RESULT_SENT) {
                $sent++;
                $DB->update(self::QUEUE_TABLE, [
                    'status'     => self::STATUS_SENT,
                    'attempts'   => $attempts,
                    'last_error' => null,
                    'date_send'  => date('Y-m-d H:i:s'),
                ], ['id' => $row['id']]);
                continue;
            }

            $fail++;
            if ($result === self::RESULT_UNCERTAIN) {
                $status = self::STATUS_UNCERTAIN;
            } elseif ($result === self::RESULT_FAILED || $attempts >= self::MAX_ATTEMPTS) {
                $status = self::STATUS_FAILED;
            } else {
                $status = self::STATUS_PENDING;
            }
            $DB->update(self::QUEUE_TABLE, [
                'status'     => $status,
                'attempts'   => $attempts,
                'last_error' => self::dbv(mb_substr((string) $error, 0, 2000)),
            ], ['id' => $row['id']]);
            self::log("Envio para {$row['recipient']} ($result): $error");
        }
        return [$sent, $fail];
    }

    /**
     * Chave estável por linha da fila. Com ela, o OpenWA devolve a resposta do primeiro envio
     * em vez de mandar a mensagem de novo quando o plugin tenta outra vez (Idempotency-Key).
     */
    public static function idempotencyKey(array $row): string
    {
        global $CFG_GLPI;
        $site = substr(md5((string) ($CFG_GLPI['url_base'] ?? '')), 0, 8);
        $ts   = strtotime((string) ($row['date_creation'] ?? '')) ?: 0;
        return "glpi-openwanotify-{$site}-{$row['id']}-{$ts}";
    }

    /**
     * Envia uma mensagem de texto (usado pelo botão de teste).
     */
    public static function send(string $to, string $message, array $cfg, ?string &$error = null): bool
    {
        return self::deliver($to, $message, $cfg, null, $error) === self::RESULT_SENT;
    }

    /**
     * Envia uma mensagem pelo OpenWA e classifica o resultado:
     *  - sent:      o OpenWA aceitou (2xx), inclusive a resposta repetida de um envio anterior;
     *  - uncertain: o OpenWA diz que a mensagem pode ter saído (não reenviar sozinho);
     *  - failed:    erro que não se resolve tentando de novo;
     *  - retry:     o resto (fora do ar, tempo esgotado, sessão desconectada...).
     */
    public static function deliver(string $to, string $message, array $cfg, ?string $idempotencyKey, ?string &$error = null): string
    {
        $path = str_replace('{session}', rawurlencode((string) ($cfg['session_id'] ?? 'default')), (string) $cfg['endpoint_path']);
        $url  = rtrim((string) $cfg['base_url'], '/') . '/' . ltrim($path, '/');

        switch ($cfg['payload_format']) {
            case 'wa_automate': // open-wa/wa-automate EASY API
                $payload = ['args' => ['to' => $to, 'content' => $message]];
                break;
            case 'flat':
                $payload = ['to' => $to, 'content' => $message];
                break;
            case 'openwa': // OpenWA Gateway (rmyndharis/OpenWA)
            default:
                $payload = ['chatId' => $to, 'text' => $message];
                break;
        }

        $headers = ['Content-Type: application/json', 'Accept: application/json'];
        if ($cfg['api_key'] !== '' && $cfg['api_key_header'] !== '') {
            $headers[] = $cfg['api_key_header'] . ': ' . $cfg['api_key'];
        }
        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => max(1, (int) $cfg['timeout']),
            CURLOPT_SSL_VERIFYPEER => !empty($cfg['verify_ssl']),
            CURLOPT_SSL_VERIFYHOST => !empty($cfg['verify_ssl']) ? 2 : 0,
        ]);
        $body    = curl_exec($ch);
        $code    = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errno   = curl_errno($ch);
        $err     = curl_error($ch);
        $started = (float) curl_getinfo($ch, CURLINFO_PRETRANSFER_TIME) > 0;
        curl_close($ch);

        if ($body === false) {
            if ($errno === CURLE_OPERATION_TIMEDOUT && $started) {
                // O pedido chegou ao OpenWA, mas a resposta não veio a tempo: a mensagem pode ter saído.
                // A nova tentativa usa a mesma Idempotency-Key, então o OpenWA não envia de novo.
                $error = 'Tempo esgotado esperando o OpenWA (a mensagem pode ter saído; '
                    . 'a nova tentativa não duplica): ' . $err;
            } else {
                $error = 'cURL: ' . $err;
            }
            return self::RESULT_RETRY;
        }

        if ($code >= 200 && $code < 300) {
            $json = json_decode((string) $body, true);
            if (is_array($json) && array_key_exists('success', $json) && $json['success'] === false) {
                $error = 'OpenWA: ' . mb_substr((string) $body, 0, 500);
                return self::RESULT_RETRY;
            }
            return self::RESULT_SENT;
        }

        $error = "HTTP $code: " . mb_substr((string) $body, 0, 500);
        $json  = json_decode((string) $body, true);
        $apiCode = is_array($json) ? (string) ($json['code'] ?? '') : '';
        $text    = strtolower((string) $body);

        if ($apiCode === 'IDEMPOTENCY_OUTCOME_UNKNOWN'
            || str_contains($text, 'may or may not have been sent')
            || str_contains($text, 'may have sent the message')
        ) {
            return self::RESULT_UNCERTAIN;
        }
        if ($apiCode === 'IDEMPOTENCY_KEY_REUSED') {
            return self::RESULT_FAILED;
        }
        // IDEMPOTENCY_KEY_IN_PROGRESS, 429 (cadência), sessão não pronta, 5xx, 4xx de configuração...
        return self::RESULT_RETRY;
    }

    /* =====================================================================
     * Tarefa automática
     * ===================================================================== */

    public static function cronInfo($name)
    {
        if ($name === 'sendqueue') {
            return ['description' => 'Envia a fila de mensagens WhatsApp (OpenWA)'];
        }
        return [];
    }

    public static function cronSendqueue($task)
    {
        global $DB;

        $cfg = PluginOpenwanotifyConfig::getAll();

        // Limpa registros enviados com mais de 30 dias
        $DB->delete(self::QUEUE_TABLE, [
            'status'        => self::STATUS_SENT,
            'date_creation' => ['<', date('Y-m-d H:i:s', strtotime('-30 days'))],
        ]);

        // Linhas presas em "enviando" (processo interrompido) voltam para a fila.
        // É seguro: o reenvio usa a mesma Idempotency-Key.
        $DB->update(self::QUEUE_TABLE, ['status' => self::STATUS_PENDING], [
            'status'    => self::STATUS_SENDING,
            'date_send' => ['<', date('Y-m-d H:i:s', strtotime('-' . self::SENDING_STALE_MINUTES . ' minutes'))],
        ]);

        [$sent, $fail] = self::processQueue($cfg, [], 100);
        if ($task) {
            $task->addVolume($sent);
            if ($fail) {
                $task->log("$fail falha(s) de envio");
            }
        }
        return ($sent + $fail) > 0 ? 1 : 0;
    }

    /* ===================================================================== */

    /**
     * No GLPI 10 o $DB->insert/update NÃO escapa valores (espera dados já sanitizados).
     * No GLPI 11 o escape é automático.
     */
    private static function dbv($value)
    {
        global $DB;
        if (is_string($value) && defined('GLPI_VERSION') && version_compare(GLPI_VERSION, '11.0.0-dev', '<')) {
            return $DB->escape($value);
        }
        return $value;
    }

    private static function log(string $msg): void
    {
        if (class_exists('Toolbox')) {
            Toolbox::logInFile('openwanotify', $msg . "\n");
        }
    }
}
