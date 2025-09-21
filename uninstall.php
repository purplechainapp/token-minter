<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * Deletes plugin options. Optionally drops custom tables if
 * TM_DROP_DB_ON_UNINSTALL is defined true in wp-config.php.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

global $wpdb;

// 1) Remove main plugin options
delete_option( 'token_minter_options' );

// 2) Optionally drop custom table(s) if admin opted in
if ( defined( 'TM_DROP_DB_ON_UNINSTALL' ) && TM_DROP_DB_ON_UNINSTALL ) {
    $table = $wpdb->prefix . 'token_minter_tokens';
    $wpdb->query( "DROP TABLE IF EXISTS {$table}" );
}
