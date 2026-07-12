<?php
/**
 * One-time migration from legacy plugin identifiers.
 *
 * @package NoteSync
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renames legacy post types, meta keys, and redirects old editor URLs.
 */
class NoteSync_Migration {

	private const OPTION_KEY = 'notesync_legacy_migrated';

	private const LEGACY_AETHER_POST_TYPE  = 'aether_ticket';
	private const LEGACY_AETHER_TICKET_ARG = 'aether_ticket';

	private const LEGACY_GRANOSYNC_POST_TYPE = 'granosync_ticket';

	private const LEGACY_META_WEBHOOK_CAPTURE = '_notesync_webhook_capture';
	private const LEGACY_META_WEBHOOK_RAW_BODY  = '_notesync_webhook_raw_body';

	/**
	 * Registers migration hooks.
	 */
	public function register_hooks(): void {
		add_action( 'init', array( $this, 'maybe_migrate' ), 0 );
		add_action( 'admin_init', array( $this, 'maybe_redirect_legacy_ticket_url' ) );
	}

	/**
	 * Migrates stored tickets from legacy AetherSync and GranoSync naming.
	 */
	public function maybe_migrate(): void {
		if ( get_option( self::OPTION_KEY ) ) {
			return;
		}

		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		foreach ( array( self::LEGACY_AETHER_POST_TYPE, self::LEGACY_GRANOSYNC_POST_TYPE ) as $legacy_post_type ) {
			$wpdb->update(
				$wpdb->posts,
				array( 'post_type' => NoteSync_Post_Type::POST_TYPE ),
				array( 'post_type' => $legacy_post_type ),
				array( '%s' ),
				array( '%s' )
			);
		}

		$meta_map = array(
			'_aether_raw_markdown'        => NoteSync_Post_Type::META_RAW_MARKDOWN,
			'_aether_target_id'           => NoteSync_Post_Type::META_TARGET_ID,
			'_aether_tasks_json'          => NoteSync_Post_Type::META_TASKS_JSON,
			'_aether_status'              => NoteSync_Post_Type::META_STATUS,
			'_aether_source_title'        => NoteSync_Post_Type::META_SOURCE_TITLE,
			'_aether_is_sample'           => '_notesync_is_sample',
			'_granosync_raw_markdown'     => NoteSync_Post_Type::META_RAW_MARKDOWN,
			'_granosync_target_id'        => NoteSync_Post_Type::META_TARGET_ID,
			'_granosync_tasks_json'       => NoteSync_Post_Type::META_TASKS_JSON,
			'_granosync_task_completion'  => NoteSync_Post_Type::META_TASK_COMPLETION,
			'_granosync_status'           => NoteSync_Post_Type::META_STATUS,
			'_granosync_source_title'     => NoteSync_Post_Type::META_SOURCE_TITLE,
			'_granosync_error_message'    => NoteSync_Post_Type::META_ERROR_MESSAGE,
			'_granosync_archived'         => NoteSync_Post_Type::META_ARCHIVED,
			'_granosync_webhook_capture'  => self::LEGACY_META_WEBHOOK_CAPTURE,
			'_granosync_webhook_raw_body' => self::LEGACY_META_WEBHOOK_RAW_BODY,
			'_granosync_ai_capture'       => NoteSync_AI_Capture::META_CAPTURE,
		);

		foreach ( $meta_map as $legacy_key => $new_key ) {
			$wpdb->update(
				$wpdb->postmeta,
				array( 'meta_key' => $new_key ),
				array( 'meta_key' => $legacy_key ),
				array( '%s' ),
				array( '%s' )
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key

		update_option( self::OPTION_KEY, NOTESYNC_VERSION );
	}

	/**
	 * Redirects legacy editor ticket query args to the current ticket arg.
	 */
	public function maybe_redirect_legacy_ticket_url(): void {
		if ( ! is_admin() ) {
			return;
		}

		$legacy_args = array( self::LEGACY_AETHER_TICKET_ARG, self::LEGACY_GRANOSYNC_POST_TYPE );

		foreach ( $legacy_args as $legacy_arg ) {
			if ( ! isset( $_GET[ $legacy_arg ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				continue;
			}

			if ( isset( $_GET[ NoteSync_Post_Type::TICKET_QUERY_ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				return;
			}

			$ticket_id = absint( wp_unslash( (string) $_GET[ $legacy_arg ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

			if ( $ticket_id <= 0 ) {
				return;
			}

			$redirect_url = add_query_arg( NoteSync_Post_Type::TICKET_QUERY_ARG, $ticket_id );
			$redirect_url = remove_query_arg( $legacy_arg, $redirect_url );

			wp_safe_redirect( $redirect_url );
			exit;
		}
	}
}
