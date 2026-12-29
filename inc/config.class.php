<?php

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access this file directly");
}

/**
 * Configuração do plugin (guardada em glpi_configs, contexto plugin:openwanotify)
 */
class PluginOpenwanotifyConfig extends CommonDBTM
{
    public const CONTEXT = 'plugin:openwanotify';

    public static $rightname = 'config';

    public static function getTypeName($nb = 0)
    {
        return 'OpenWA Notify';
    }

    public static function getDefaults(): array
    {
        return [
            'enabled'                  => '0',

            // Conexão com o OpenWA
            'base_url'                 => 'http://localhost:2785',
            'session_id'               => 'default',
            'endpoint_path'            => '/api/sessions/{session}/messages/send-text',
            'api_key_header'           => 'X-API-Key',
            'api_key'                  => '',
            'payload_format'           => 'openwa', // openwa (chatId/text) | wa_automate (args) | flat
            'timeout'                  => '10',
            'verify_ssl'               => '1',

            // Números
            'default_country_code'     => '55',

            // Abertura de chamado
            'ticket_notify_requester'  => '1',
            'ticket_notify_assigned'   => '1',
            'ticket_extra_recipients'  => '',

            // Acompanhamento
            'followup_notify_requester' => '1',
            'followup_notify_assigned'  => '1',
            'followup_extra_recipients' => '',
            'followup_skip_author'      => '1',
            'followup_private_mode'     => 'staff', // staff | none | all

            // Comportamento
            'send_immediately'         => '1',
            'max_content_length'       => '500',

            // Modelos de mensagem
            'template_ticket'          => "🆕 *Novo chamado #{id}*\n"
                . "*Título:* {title}\n"
                . "*Solicitante:* {requester}\n"
                . "*Entidade:* {entity}\n"
                . "*Prioridade:* {priority}\n\n"
                . "{content}\n\n"
                . "🔗 {url}",
            'template_followup'        => "💬 *Novo acompanhamento no chamado #{id}*\n"
                . "*Título:* {title}\n"
                . "*Por:* {author}\n\n"
                . "{content}\n\n"
                . "🔗 {url}",
        ];
    }

    /**
     * Desfaz a sanitização automática do GLPI 10 (no GLPI 11 não faz nada).
     */
    public static function clean($value)
    {
        if (!is_string($value)) {
            return $value;
        }
        if (class_exists('\\Glpi\\Toolbox\\Sanitizer')) {
            $value = \Glpi\Toolbox\Sanitizer::unsanitize($value);
        }
        return $value;
    }

    /**
     * Retorna a configuração completa, já com padrões e sem sanitização.
     */
    public static function getAll(): array
    {
        $values = Config::getConfigurationValues(self::CONTEXT);

        // getConfigurationValues() não descriptografa os campos "secured_configs"
        if (!empty($values['api_key'])) {
            $values['api_key'] = self::decryptKey((string) $values['api_key']);
        }

        $values = array_merge(self::getDefaults(), $values);
        foreach ($values as $k => $v) {
            $values[$k] = self::clean($v);
        }
        return $values;
    }

    private static function decryptKey(string $stored): string
    {
        try {
            $plain = (new GLPIKey())->decrypt($stored);
            if (is_string($plain) && $plain !== '') {
                return $plain;
            }
        } catch (\Throwable $e) {
            // valor antigo salvo sem criptografia
        }
        return $stored;
    }

    public static function get(string $key, $default = null)
    {
        $all = self::getAll();
        return $all[$key] ?? $default;
    }
}
