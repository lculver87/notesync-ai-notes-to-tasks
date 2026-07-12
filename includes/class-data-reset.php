<?php
/**
 * Removes all NoteSync plugin data from the database.
 *
 * @package NoteSync
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wipes tickets, post meta, and plugin options.
 */
class NoteSync_Data_Reset {

	/**
	 * Deletes every NoteSync ticket and option.
	 */
	public static function wipe_all(): void {
		require_once NOTESYNC_PLUGIN_DIR . 'includes/class-post-type.php';
		require_once NOTESYNC_PLUGIN_DIR . 'includes/class-board.php';
		require_once NOTESYNC_PLUGIN_DIR . 'includes/class-board-theme.php';

		$post_types = array(
			NoteSync_Post_Type::POST_TYPE,
			'aether_ticket',
			'granosync_ticket',
		);

		foreach ( $post_types as $post_type ) {
			$ticket_ids = get_posts(
				array(
					'post_type'      => $post_type,
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
				)
			);

			foreach ( $ticket_ids as $ticket_id ) {
				wp_delete_post( (int) $ticket_id, true );
			}
		}

		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$option_names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				'notesync\_%'
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		foreach ( $option_names as $option_name ) {
			delete_option( (string) $option_name );
		}
	}

	/**
	 * Seeds the default board columns after a wipe or first install.
	 */
	public static function seed_default_columns(): void {
		require_once NOTESYNC_PLUGIN_DIR . 'includes/class-board.php';

		update_option( NoteSync_Board::OPTION_COLUMNS, NoteSync_Board::default_columns(), false );
	}
}
