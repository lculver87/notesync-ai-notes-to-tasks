<?php
/**
 * Plugin Name:       NoteSync
 * Plugin URI:        https://wordpress.org/plugins/notesync-ai-notes-to-tasks/
 * Description:       Turn meeting notes into WordPress work tickets. Track tasks on a kanban board and work through changes in the editor HUD.
 * Version:           0.1.0
 * Requires at least: 7.0
 * Requires PHP:      8.1
 * Author:            Liam Culver
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       notesync-ai-notes-to-tasks
 *
 * @package NoteSync
 */

defined( 'ABSPATH' ) || exit;

define( 'NOTESYNC_VERSION', '0.1.0' );
define( 'NOTESYNC_PLUGIN_FILE', __FILE__ );
define( 'NOTESYNC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'NOTESYNC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'NOTESYNC_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

require_once NOTESYNC_PLUGIN_DIR . 'includes/class-notesync.php';

/**
 * Returns the main plugin instance.
 *
 * @return NoteSync_Plugin
 */
function notesync(): NoteSync_Plugin {
	return NoteSync_Plugin::instance();
}

/**
 * Registers post types and flushes rewrite rules on activation.
 */
function notesync_activate(): void {
	require_once NOTESYNC_PLUGIN_DIR . 'includes/class-post-type.php';
	require_once NOTESYNC_PLUGIN_DIR . 'includes/class-board.php';

	$post_type = new NoteSync_Post_Type();
	$post_type->register();

	if ( false === get_option( NoteSync_Board::OPTION_COLUMNS, false ) ) {
		update_option( NoteSync_Board::OPTION_COLUMNS, NoteSync_Board::default_columns(), false );
	}

	flush_rewrite_rules();
}
register_activation_hook( NOTESYNC_PLUGIN_FILE, 'notesync_activate' );

/**
 * Flushes rewrite rules on deactivation.
 */
function notesync_deactivate(): void {
	flush_rewrite_rules();
}
register_deactivation_hook( NOTESYNC_PLUGIN_FILE, 'notesync_deactivate' );

notesync();
