<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package NoteSync
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once plugin_dir_path( __FILE__ ) . 'includes/class-data-reset.php';

NoteSync_Data_Reset::wipe_all();
