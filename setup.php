<?php

/**
 * OpenWA Notify - plugin GLPI
 * Notifica via WhatsApp (OpenWA) a abertura de chamados e novos acompanhamentos.
 *
 * License: GPLv3+
 */

define('PLUGIN_OPENWANOTIFY_VERSION', '1.2.0');
define('PLUGIN_OPENWANOTIFY_MIN_GLPI', '10.0.0');
define('PLUGIN_OPENWANOTIFY_MAX_GLPI', '11.0.99');

/**
 * Inicialização do plugin (registro de hooks).
 */
function plugin_init_openwanotify()
{
    global $PLUGIN_HOOKS;

    $PLUGIN_HOOKS['csrf_compliant']['openwanotify'] = true;

    // A chave da API é guardada criptografada (GLPIKey)
    $PLUGIN_HOOKS['secured_configs']['openwanotify'] = ['api_key'];

    if (Plugin::isPluginActive('openwanotify')) {
        $PLUGIN_HOOKS['config_page']['openwanotify'] = 'front/config.form.php';

        $PLUGIN_HOOKS['item_add']['openwanotify'] = [
            'Ticket'       => ['PluginOpenwanotifyNotifier', 'onTicketAdd'],
            'ITILFollowup' => ['PluginOpenwanotifyNotifier', 'onFollowupAdd'],
        ];
    }
}

/**
 * Informações do plugin.
 */
function plugin_version_openwanotify()
{
    return [
        'name'         => 'OpenWA Notify',
        'version'      => PLUGIN_OPENWANOTIFY_VERSION,
        'author'       => 'maikonascimento',
        'license'      => 'GPLv3+',
        'homepage'     => 'https://github.com/maikonascimento/glpi-openwa-notify',
        'requirements' => [
            'glpi' => [
                'min' => PLUGIN_OPENWANOTIFY_MIN_GLPI,
                'max' => PLUGIN_OPENWANOTIFY_MAX_GLPI,
            ],
            'php'  => [
                'exts' => [
                    'curl' => ['required' => true],
                ],
            ],
        ],
    ];
}

function plugin_openwanotify_check_prerequisites()
{
    return true;
}

function plugin_openwanotify_check_config($verbose = false)
{
    return true;
}
