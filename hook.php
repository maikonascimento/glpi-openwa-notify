<?php

/**
 * OpenWA Notify - instalação / desinstalação
 */

function plugin_openwanotify_db_query($sql)
{
    global $DB;
    if (method_exists($DB, 'doQuery')) {
        return $DB->doQuery($sql);
    }
    return $DB->query($sql);
}

function plugin_openwanotify_install()
{
    global $DB;

    $table = PluginOpenwanotifyNotifier::QUEUE_TABLE;

    if (!$DB->tableExists($table)) {
        $charset   = DBConnection::getDefaultCharset();
        $collation = DBConnection::getDefaultCollation();
        $sign      = DBConnection::getDefaultPrimaryKeySignOption();

        $sql = "CREATE TABLE `$table` (
            `id` int {$sign} NOT NULL AUTO_INCREMENT,
            `event` varchar(32) NOT NULL DEFAULT '',
            `itemtype` varchar(100) NOT NULL DEFAULT '',
            `items_id` int {$sign} NOT NULL DEFAULT '0',
            `recipient` varchar(255) NOT NULL DEFAULT '',
            `message` text,
            `status` tinyint NOT NULL DEFAULT '0',
            `attempts` int NOT NULL DEFAULT '0',
            `last_error` text,
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_send` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `status` (`status`),
            KEY `date_creation` (`date_creation`),
            KEY `item` (`itemtype`, `items_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC;";

        plugin_openwanotify_db_query($sql);
    }

    // Grava apenas os valores padrão que ainda não existem (preserva config em upgrade)
    $current  = Config::getConfigurationValues('plugin:openwanotify');
    $defaults = PluginOpenwanotifyConfig::getDefaults();
    $missing  = array_diff_key($defaults, $current);
    if (count($missing)) {
        Config::setConfigurationValues('plugin:openwanotify', $missing);
    }

    // 1.3.0: 10 s era pouco para o WhatsApp Web responder e causava reenvios
    if (($current['timeout'] ?? null) === '10') {
        Config::setConfigurationValues('plugin:openwanotify', ['timeout' => '30']);
    }

    CronTask::register(
        'PluginOpenwanotifyNotifier',
        'sendqueue',
        MINUTE_TIMESTAMP,
        [
            'comment' => 'Envia a fila de mensagens WhatsApp (OpenWA)',
            'state'   => CronTask::STATE_WAITING,
        ]
    );

    return true;
}

function plugin_openwanotify_uninstall()
{
    global $DB;

    $table = PluginOpenwanotifyNotifier::QUEUE_TABLE;
    if ($DB->tableExists($table)) {
        plugin_openwanotify_db_query("DROP TABLE `$table`");
    }

    $config = new Config();
    $config->deleteByCriteria(['context' => 'plugin:openwanotify']);

    CronTask::unregister('openwanotify');

    return true;
}
