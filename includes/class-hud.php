<?php
/**
 * HUD loader and ticket helpers.
 *
 * @package NoteSync
 */

defined( 'ABSPATH' ) || exit;

/**
 * Injects the NoteSync assistant HUD into editor screens.
 */
class NoteSync_HUD {

	/**
	 * Registers editor hooks.
	 */
	public function register_hooks(): void {
		add_action( 'elementor/editor/after_enqueue_scripts', array( $this, 'enqueue_elementor' ) );
		add_action( 'elementor/editor/after_enqueue_styles', array( $this, 'enqueue_styles' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin' ) );
		add_filter( 'redirect_post_location', array( $this, 'maybe_redirect_after_advance' ), 10, 2 );
	}

	/**
	 * Redirects classic/product saves to the next ticket when requested by the HUD.
	 *
	 * @param string $location Default redirect URL.
	 */
	public function maybe_redirect_after_advance( string $location, int $post_id ): string {
		if ( empty( $_POST['notesync_advance_to'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Post save nonce verified by core.
			return $location;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return $location;
		}

		$advance = esc_url_raw( wp_unslash( (string) $_POST['notesync_advance_to'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read-only redirect target.

		if ( $advance && wp_validate_redirect( $advance, false ) ) {
			return $advance;
		}

		return $location;
	}

	/**
	 * Enqueues HUD assets inside the Elementor editor.
	 */
	public function enqueue_elementor(): void {
		$post_id = (int) get_the_ID();

		if ( $post_id <= 0 || ! $this->has_ticket_for_screen( $post_id ) ) {
			return;
		}

		$this->enqueue_assets( $post_id, 'elementor' );
	}

	/**
	 * Enqueues HUD assets on classic post/product edit screens.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue_admin( string $hook_suffix ): void {
		if ( 'post.php' !== $hook_suffix ) {
			return;
		}

		$post_id = isset( $_GET['post'] ) ? absint( wp_unslash( (string) $_GET['post'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( $post_id <= 0 || ! $this->has_ticket_for_screen( $post_id ) ) {
			return;
		}

		if ( isset( $_GET['action'] ) && 'elementor' === $_GET['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$this->enqueue_assets( $post_id, 'admin' );
	}

	/**
	 * Enqueues HUD stylesheet for Elementor.
	 */
	public function enqueue_styles(): void {
		$post_id = (int) get_the_ID();

		if ( $post_id <= 0 || ! $this->has_ticket_for_screen( $post_id ) ) {
			return;
		}

		wp_enqueue_style(
			'notesync-hud',
			NOTESYNC_PLUGIN_URL . 'assets/css/hud.css',
			array(),
			NOTESYNC_VERSION
		);
	}

	/**
	 * @param int    $post_id Current edited post ID.
	 * @param string $context `elementor` or `admin`.
	 */
	private function enqueue_assets( int $post_id, string $context ): void {
		wp_enqueue_style(
			'notesync-hud',
			NOTESYNC_PLUGIN_URL . 'assets/css/hud.css',
			array(),
			NOTESYNC_VERSION
		);

		wp_enqueue_script(
			'notesync-task-executor',
			NOTESYNC_PLUGIN_URL . 'assets/js/task-executor.js',
			array(),
			NOTESYNC_VERSION,
			true
		);

		wp_enqueue_script(
			'notesync-hud',
			NOTESYNC_PLUGIN_URL . 'assets/js/hud.js',
			array( 'wp-api-fetch', 'notesync-task-executor' ),
			NOTESYNC_VERSION,
			true
		);

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'notesync-hud', 'notesync-ai-notes-to-tasks', NOTESYNC_PLUGIN_DIR . 'languages' );
		}

		$ticket_id = self::get_requested_ticket_id();

		$post_type    = get_post_type( $post_id ) ?: 'post';
		$is_product   = NoteSync_WooCommerce_Integration::is_product( $post_id );
		$woo_field_map = $is_product ? NoteSync_WooCommerce_Integration::get_field_map_for_js() : array();

		wp_localize_script(
			'notesync-hud',
			'notesyncHud',
			array(
				'apiUrl'       => rest_url( NoteSync_REST_API::NAMESPACE ),
				'nonce'        => wp_create_nonce( 'wp_rest' ),
				'postId'       => $post_id,
				'ticketId'     => $ticket_id,
				'context'      => $context,
				'editorType'   => $post_type,
				'wooActive'    => NoteSync_WooCommerce_Integration::is_active(),
				'isProduct'    => $is_product,
				'fieldMap'     => $woo_field_map,
				'logoUrl'      => NoteSync_Branding::logo_url(),
				'boardUrl'       => admin_url( 'admin.php?page=notesync-inbox' ),
				'originColumnId' => self::get_requested_origin_column_id(),
				'strings'      => array(
					'title'           => __( 'NoteSync', 'notesync-ai-notes-to-tasks' ),
					'loading'         => __( 'Loading tasks…', 'notesync-ai-notes-to-tasks' ),
					'empty'           => __( 'No tasks found for this ticket.', 'notesync-ai-notes-to-tasks' ),
					'error'           => __( 'Unable to load NoteSync tasks.', 'notesync-ai-notes-to-tasks' ),
					'progress'        => __( 'Progress', 'notesync-ai-notes-to-tasks' ),
					'collapse'        => __( 'Collapse', 'notesync-ai-notes-to-tasks' ),
					'expand'          => __( 'Expand', 'notesync-ai-notes-to-tasks' ),
					'showTasks'       => __( 'Show tasks', 'notesync-ai-notes-to-tasks' ),
					'hideTasks'       => __( 'Hide tasks', 'notesync-ai-notes-to-tasks' ),
					'tasksLabel'      => __( 'Tasks', 'notesync-ai-notes-to-tasks' ),
					'headerHint'      => $is_product
						? __( 'Use Auto Apply on supported fields, then save the product when you are ready.', 'notesync-ai-notes-to-tasks' )
						: __( 'Open from the editor toolbar when you need your task checklist.', 'notesync-ai-notes-to-tasks' ),
					'proposedValue'   => __( 'Proposed value', 'notesync-ai-notes-to-tasks' ),
					'actionLabel'     => __( 'Action', 'notesync-ai-notes-to-tasks' ),
					'selectorLabel'   => __( 'Selector', 'notesync-ai-notes-to-tasks' ),
					'autoApply'       => __( 'Auto Apply', 'notesync-ai-notes-to-tasks' ),
					'applying'        => __( 'Applying…', 'notesync-ai-notes-to-tasks' ),
					'manualTaskHint'  => __( 'This task needs a manual change. Use the details below as your guide.', 'notesync-ai-notes-to-tasks' ),
					'executionSoon'   => __( 'Task execution lands in the next milestone. Review the proposed change here, then apply it manually for now.', 'notesync-ai-notes-to-tasks' ),
					'completed'       => __( 'Completed', 'notesync-ai-notes-to-tasks' ),
					'pending'         => __( 'Pending', 'notesync-ai-notes-to-tasks' ),
					'taskSaveError'   => __( 'Could not save task. Please try again.', 'notesync-ai-notes-to-tasks' ),
					'saveAndNext'     => __( 'Save and next ticket', 'notesync-ai-notes-to-tasks' ),
					'savingAndNext'   => __( 'Saving…', 'notesync-ai-notes-to-tasks' ),
					'moveToColumn'    => __( 'Move ticket to column', 'notesync-ai-notes-to-tasks' ),
					'keepColumn'      => __( 'Keep in current column', 'notesync-ai-notes-to-tasks' ),
					'nextTicketLabel' => __( 'Next ticket', 'notesync-ai-notes-to-tasks' ),
					'noNextTicket'    => __( 'No other tickets with assigned pages in this column. Your changes were saved.', 'notesync-ai-notes-to-tasks' ),
					'saveAndNextError' => __( 'Could not save and open the next ticket.', 'notesync-ai-notes-to-tasks' ),
				),
			)
		);
	}

	/**
	 * Whether the current screen should mount the HUD.
	 */
	public function has_ticket_for_screen( int $post_id ): bool {
		return null !== self::find_ticket( $post_id, self::get_requested_ticket_id() );
	}

	/**
	 * Reads the ticket ID from the query string when present.
	 */
	public static function get_requested_ticket_id(): int {
		$ticket_arg = NoteSync_Post_Type::TICKET_QUERY_ARG;

		if ( ! isset( $_GET[ $ticket_arg ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only editor deep-link.
			return 0;
		}

		return absint( wp_unslash( (string) $_GET[ $ticket_arg ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only editor deep-link.
	}

	/**
	 * Origin board column for save-and-next (pinned when opening a ticket from the board).
	 */
	public static function get_requested_origin_column_id(): string {
		$column_arg = NoteSync_Post_Type::ORIGIN_COLUMN_QUERY_ARG;

		if ( ! isset( $_GET[ $column_arg ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only editor deep-link.
			return '';
		}

		$column_id = sanitize_key( wp_unslash( (string) $_GET[ $column_arg ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only editor deep-link.

		if ( '' === $column_id || ! NoteSync_Board::column_exists( $column_id ) ) {
			return '';
		}

		return $column_id;
	}

	/**
	 * Preserves the source board column on editor deep links.
	 */
	public static function append_origin_column_to_url( string $url, string $origin_column_id ): string {
		$origin_column_id = sanitize_key( $origin_column_id );

		if ( '' === $url || '' === $origin_column_id || ! NoteSync_Board::column_exists( $origin_column_id ) ) {
			return $url;
		}

		return add_query_arg( NoteSync_Post_Type::ORIGIN_COLUMN_QUERY_ARG, $origin_column_id, $url );
	}

	/**
	 * Finds the best ticket for a post editor session.
	 */
	public static function find_ticket( int $post_id, int $ticket_id = 0 ): ?WP_Post {
		if ( $ticket_id > 0 ) {
			$ticket = get_post( $ticket_id );

			if (
				$ticket instanceof WP_Post
				&& NoteSync_Post_Type::POST_TYPE === $ticket->post_type
				&& current_user_can( 'edit_post', $ticket_id )
			) {
				$target_id = (int) get_post_meta( $ticket_id, NoteSync_Post_Type::META_TARGET_ID, true );

				if ( 0 === $target_id || $target_id === $post_id ) {
					return $ticket;
				}
			}
		}

		$tickets = get_posts(
			array(
				'post_type'      => NoteSync_Post_Type::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Single-ticket lookup for editor HUD.
					'relation' => 'AND',
					array(
						'key'   => NoteSync_Post_Type::META_TARGET_ID,
						'value' => $post_id,
					),
					array(
						'key'     => NoteSync_Post_Type::META_STATUS,
						'value'   => array( NoteSync_Post_Type::STATUS_READY, NoteSync_Post_Type::STATUS_COMPLETED ),
						'compare' => 'IN',
					),
				),
			)
		);

		$ticket = $tickets[0] ?? null;

		if ( $ticket instanceof WP_Post && current_user_can( 'edit_post', $ticket->ID ) ) {
			return $ticket;
		}

		return null;
	}

	/**
	 * Normalizes a ticket for the HUD API and localized boot data.
	 *
	 * @param WP_Post                       $ticket       Ticket post.
	 * @param bool                          $repair_tasks Whether to rebuild tasks from note text when meta is empty.
	 * @param list<array<string, mixed>>|null $tasks      Optional preloaded task list (e.g. after a save).
	 * @return array<string, mixed>
	 */
	public static function format_ticket( WP_Post $ticket, bool $repair_tasks = true, ?array $tasks = null ): array {
		if ( null === $tasks ) {
			$tasks = notesync()->post_type->get_tasks( (int) $ticket->ID, $repair_tasks );
		}

		$tasks = array_map(
			static function ( array $task ): array {
				$task['completed'] = ! empty( $task['completed'] );

				return $task;
			},
			$tasks
		);

		$target_id = (int) get_post_meta( $ticket->ID, NoteSync_Post_Type::META_TARGET_ID, true );

		if ( $target_id > 0 && NoteSync_WooCommerce_Integration::is_product( $target_id ) ) {
			$tasks = NoteSync_WooCommerce_Integration::enrich_tasks( $tasks, $target_id );
		}

		$completed = 0;

		foreach ( $tasks as $task ) {
			if ( ! empty( $task['completed'] ) ) {
				++$completed;
			}
		}

		return array(
			'id'           => (int) $ticket->ID,
			'title'        => get_the_title( $ticket ),
			'source_link' => (string) get_post_meta( $ticket->ID, NoteSync_Post_Type::META_SOURCE_LINK, true ),
			'status'       => (string) get_post_meta( $ticket->ID, NoteSync_Post_Type::META_STATUS, true ),
			'target_id'    => (int) get_post_meta( $ticket->ID, NoteSync_Post_Type::META_TARGET_ID, true ),
			'tasks'        => $tasks,
			'completed'    => $completed,
			'total'        => count( $tasks ),
		);
	}

	/**
	 * HUD payload including board column context for save-and-next navigation.
	 *
	 * @return array<string, mixed>
	 */
	public static function format_hud_context( WP_Post $ticket, ?array $tasks = null, ?string $origin_column_id = null ): array {
		$base      = self::format_ticket( $ticket, false, $tasks );
		$detail    = self::format_ticket_detail( $ticket, $tasks );
		$column_id = NoteSync_Board::get_ticket_column_id( (int) $ticket->ID );
		$origin    = NoteSync_Board::resolve_origin_column_id( (int) $ticket->ID, $origin_column_id ?: $column_id );

		return array_merge(
			$detail,
			array(
				'tasks'            => $base['tasks'],
				'column_id'        => $column_id,
				'origin_column_id' => $origin,
				'columns'          => NoteSync_Board::get_columns(),
				'next_ticket'      => NoteSync_Board::resolve_hud_advance( (int) $ticket->ID, $origin )['next'],
			)
		);
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public static function format_navigable_ticket( WP_Post $ticket ): ?array {
		$target_id = (int) get_post_meta( $ticket->ID, NoteSync_Post_Type::META_TARGET_ID, true );

		if ( $target_id <= 0 ) {
			return null;
		}

		$action_url = NoteSync_Board::resolve_ticket_action_url( (int) $ticket->ID, $target_id );

		if ( ! $action_url ) {
			return null;
		}

		return array(
			'id'           => (int) $ticket->ID,
			'title'        => get_the_title( $ticket ),
			'target_id'    => $target_id,
			'target_title' => get_the_title( $target_id ),
			'action_url'   => $action_url,
		);
	}

	/**
	 * Full ticket payload for the board detail modal.
	 *
	 * @param WP_Post                       $ticket Ticket post.
	 * @param list<array<string, mixed>>|null $tasks  Optional preloaded task list.
	 * @return array<string, mixed>
	 */
	public static function format_ticket_detail( WP_Post $ticket, ?array $tasks = null ): array {
		$payload     = self::format_ticket( $ticket, false, $tasks );
		$target_id   = (int) ( $payload['target_id'] ?? 0 );
		$is_archived = notesync()->post_type->is_archived( (int) $ticket->ID );
		$can_edit    = ! $is_archived && current_user_can( 'edit_post', $ticket->ID );
		$task_rows   = isset( $payload['tasks'] ) && is_array( $payload['tasks'] ) ? $payload['tasks'] : array();
		$checklist   = array();

		foreach ( $task_rows as $index => $task ) {
			if ( ! is_array( $task ) ) {
				continue;
			}

			$intent = trim( (string) ( $task['intent'] ?? '' ) );

			if ( '' === $intent ) {
				continue;
			}

			$checklist[] = array(
				'index'     => (int) $index,
				'intent'    => $intent,
				'value'     => trim( (string) ( $task['value'] ?? '' ) ),
				'completed' => ! empty( $task['completed'] ),
			);
		}

		$task_count = count( $checklist );
		$completed  = (int) ( $payload['completed'] ?? 0 );
		$progress   = $task_count > 0 ? (int) round( ( $completed / $task_count ) * 100 ) : 0;
		$column_id  = NoteSync_Board::get_ticket_column_id( (int) $ticket->ID );
		$action_url = $target_id > 0 ? self::get_action_url( (int) $ticket->ID, $target_id ) : null;

		if ( $action_url && '' !== $column_id ) {
			$action_url = self::append_origin_column_to_url( $action_url, $column_id );
		}

		return array_merge(
			$payload,
			array(
				'description'       => notesync()->post_type->get_description( (int) $ticket->ID ),
				'target_title'      => $target_id > 0 ? (string) get_the_title( $target_id ) : '',
				'action_url'          => $action_url,
				'action_label'        => $target_id > 0 ? self::get_action_label( $target_id ) : '',
				'column_id'           => $column_id,
				'error_message'       => (string) get_post_meta( $ticket->ID, NoteSync_Post_Type::META_ERROR_MESSAGE, true ),
				'is_archived'         => $is_archived,
				'can_assign_target'   => $can_edit,
				'can_toggle_tasks'    => $can_edit,
				'can_edit_tasks'      => $can_edit,
				'progress_percent'    => $progress,
				'tasks'               => $checklist,
			)
		);
	}

	/**
	 * Builds an admin editor URL that works outside wp-admin (e.g. REST requests).
	 */
	public static function build_target_editor_url( int $ticket_id, int $target_id ): ?string {
		if ( $target_id <= 0 || ! current_user_can( 'edit_post', $target_id ) ) {
			return null;
		}

		if ( NoteSync_WooCommerce_Integration::is_product( $target_id ) ) {
			$edit_link = get_edit_post_link( $target_id, 'raw' );

			if ( $edit_link ) {
				return add_query_arg( NoteSync_Post_Type::TICKET_QUERY_ARG, $ticket_id, $edit_link );
			}

			return add_query_arg(
				array(
					'post'                               => $target_id,
					'action'                             => 'edit',
					NoteSync_Post_Type::TICKET_QUERY_ARG => $ticket_id,
				),
				admin_url( 'post.php' )
			);
		}

		$is_elementor = class_exists( '\Elementor\Plugin' )
			&& 'builder' === get_post_meta( $target_id, '_elementor_edit_mode', true );

		if ( $is_elementor ) {
			return add_query_arg(
				array(
					'post'                               => $target_id,
					'action'                             => 'elementor',
					NoteSync_Post_Type::TICKET_QUERY_ARG => $ticket_id,
				),
				admin_url( 'post.php' )
			);
		}

		return add_query_arg(
			array(
				'post'                               => $target_id,
				'action'                             => 'edit',
				NoteSync_Post_Type::TICKET_QUERY_ARG => $ticket_id,
			),
			admin_url( 'post.php' )
		);
	}

	/**
	 * Builds the editor URL used from the inbox Action button.
	 */
	public static function get_action_url( int $ticket_id, int $target_id ): ?string {
		return self::build_target_editor_url( $ticket_id, $target_id );
	}

	/**
	 * Primary inbox action label for the ticket target.
	 */
	public static function get_action_label( int $target_id ): string {
		if ( $target_id <= 0 ) {
			return __( 'Open editor', 'notesync-ai-notes-to-tasks' );
		}

		if ( NoteSync_WooCommerce_Integration::is_product( $target_id ) ) {
			return __( 'Open product', 'notesync-ai-notes-to-tasks' );
		}

		$is_elementor = class_exists( '\Elementor\Plugin' )
			&& 'builder' === get_post_meta( $target_id, '_elementor_edit_mode', true );

		if ( $is_elementor ) {
			return __( 'Open in Elementor', 'notesync-ai-notes-to-tasks' );
		}

		$post_type = get_post_type( $target_id );

		if ( 'page' === $post_type ) {
			return __( 'Open Page', 'notesync-ai-notes-to-tasks' );
		}

		if ( 'post' === $post_type ) {
			return __( 'Open Post', 'notesync-ai-notes-to-tasks' );
		}

		return __( 'Open editor', 'notesync-ai-notes-to-tasks' );
	}
}
