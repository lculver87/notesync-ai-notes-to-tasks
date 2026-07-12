<?php
/**
 * Custom post type for NoteSync tickets.
 *
 * @package NoteSync
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers and manages the notesync_ticket CPT.
 */
class NoteSync_Post_Type {

	public const POST_TYPE = 'notesync_ticket';

	public const TICKET_QUERY_ARG = 'notesync_ticket';

	public const ORIGIN_COLUMN_QUERY_ARG = 'notesync_origin_column';

	public const META_SOURCE_LINK   = '_notesync_source_link';
	public const META_RAW_MARKDOWN   = '_notesync_raw_markdown';
	public const META_TARGET_ID      = '_notesync_target_id';
	public const META_TASKS_JSON     = '_notesync_tasks_json';
	public const META_TASK_COMPLETION = '_notesync_task_completion';
	public const META_STATUS         = '_notesync_status';
	public const META_SOURCE_TITLE   = '_notesync_source_title';
	public const META_SOURCE_FOLDER  = '_notesync_source_folder';
	public const META_ERROR_MESSAGE  = '_notesync_error_message';
	public const META_ARCHIVED       = '_notesync_archived';
	public const META_DESCRIPTION    = '_notesync_description';

	public const INBOX_INCOMPLETE = 'incomplete';
	public const INBOX_COMPLETE   = 'complete';
	public const INBOX_ARCHIVED   = 'archived';

	public const STATUS_PENDING    = 'pending';
	public const STATUS_PROCESSING = 'processing';
	public const STATUS_READY      = 'ready';
	public const STATUS_COMPLETED  = 'completed';
	public const STATUS_ERROR      = 'error';

	/**
	 * Registers the custom post type.
	 */
	public function register(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Note Tickets', 'notesync-ai-notes-to-tasks' ),
					'singular_name' => __( 'Note Ticket', 'notesync-ai-notes-to-tasks' ),
					'menu_name'     => __( 'NoteSync', 'notesync-ai-notes-to-tasks' ),
					'all_items'     => __( 'Inbox', 'notesync-ai-notes-to-tasks' ),
					'add_new_item'  => __( 'Add Ticket', 'notesync-ai-notes-to-tasks' ),
					'edit_item'     => __( 'Edit Ticket', 'notesync-ai-notes-to-tasks' ),
				),
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => false,
				'show_in_rest'        => true,
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
				'supports'            => array( 'title', 'editor' ),
				'has_archive'         => false,
				'delete_with_user'    => false,
			)
		);
	}

	/**
	 * Creates a ticket from raw webhook data.
	 *
	 * @param array<string, mixed> $data Normalized webhook payload.
	 * @return int|WP_Error Post ID on success.
	 */
	public function create_from_webhook( array $data ) {
		unset( $data['parsed_fields'] );

		$title   = isset( $data['title'] ) ? sanitize_text_field( (string) $data['title'] ) : __( 'Untitled Note', 'notesync-ai-notes-to-tasks' );
		$summary = isset( $data['summary'] ) ? sanitize_textarea_field( (string) $data['summary'] ) : '';
		$link    = isset( $data['source_link'] ) ? esc_url_raw( (string) $data['source_link'] ) : '';
		if ( '' === $link && isset( $data['link'] ) ) {
			$link = esc_url_raw( (string) $data['link'] );
		}
		$folder  = isset( $data['folder'] ) ? sanitize_text_field( (string) $data['folder'] ) : '';

		$post_id = wp_insert_post(
			array(
				'post_type'    => self::POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => $summary,
				'post_author'  => self::get_ticket_author_id(),
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		update_post_meta( $post_id, self::META_SOURCE_TITLE, $title );
		update_post_meta( $post_id, self::META_RAW_MARKDOWN, $summary );
		update_post_meta( $post_id, self::META_SOURCE_LINK, $link );
		update_post_meta( $post_id, self::META_SOURCE_FOLDER, $folder );
		update_post_meta( $post_id, self::META_STATUS, self::STATUS_PENDING );
		update_post_meta( $post_id, self::META_TARGET_ID, '' );
		$this->save_tasks( (int) $post_id, array() );

		NoteSync_Board::assign_new_ticket( (int) $post_id );

		return (int) $post_id;
	}

	/**
	 * Creates an additional ticket when one note spans multiple WordPress targets.
	 *
	 * @param array<string, mixed> $base_payload Source webhook payload.
	 * @param string               $title        Ticket title.
	 * @param string               $scope_text   Section-specific note body.
	 * @return int|WP_Error
	 */
	public function create_split_ticket( array $base_payload, string $title, string $scope_text ) {
		$payload = array_merge(
			$base_payload,
			array(
				'title'   => sanitize_text_field( $title ),
				'summary' => sanitize_textarea_field( $scope_text ),
			)
		);

		unset( $payload['parsed_fields'] );

		return $this->create_from_webhook( $payload );
	}

	/**
	 * Saves one or more target-scoped resolutions as inbox tickets.
	 *
	 * @param int                                                                                               $primary_ticket_id First ticket ID from ingest.
	 * @param array<string, mixed>                                                                              $base_payload      Source webhook payload.
	 * @param array{resolutions: list<array{target_label?: string, target_id?: int|null, tasks: array, scope_text?: string}>, path?: string} $split_result      Processor output.
	 * @return list<int>|WP_Error Ticket IDs in order.
	 */
	public function apply_resolutions( int $primary_ticket_id, array $base_payload, array $split_result ) {
		$resolutions = $split_result['resolutions'] ?? array();

		if ( empty( $resolutions ) ) {
			return new WP_Error( 'notesync_no_resolutions', __( 'No task resolutions to save.', 'notesync-ai-notes-to-tasks' ) );
		}

		$source_title = isset( $base_payload['title'] ) ? trim( (string) $base_payload['title'] ) : '';
		$ticket_ids   = array();

		foreach ( $resolutions as $index => $resolution ) {
			if ( ! is_array( $resolution ) || empty( $resolution['tasks'] ) ) {
				continue;
			}

			$target_label = trim( (string) ( $resolution['target_label'] ?? '' ) );
			$scope_text   = trim( (string) ( $resolution['scope_text'] ?? '' ) );
			$title        = self::resolution_ticket_title( $resolution, $source_title );

			if ( 0 === $index ) {
				$ticket_id = $primary_ticket_id;

				wp_update_post(
					array(
						'ID'           => $ticket_id,
						'post_title'   => sanitize_text_field( $title ),
						'post_content' => '' !== $scope_text ? $scope_text : (string) ( $base_payload['summary'] ?? '' ),
					)
				);

				if ( '' !== $scope_text ) {
					update_post_meta( $ticket_id, self::META_RAW_MARKDOWN, sanitize_textarea_field( $scope_text ) );
				}
			} else {
				$created = $this->create_split_ticket( $base_payload, $title, $scope_text );

				if ( is_wp_error( $created ) ) {
					return $created;
				}

				$ticket_id = (int) $created;
			}

			$this->save_resolution( $ticket_id, $resolution );
			if ( $index > 0 ) {
				NoteSync_Board::assign_new_ticket( $ticket_id );
			}
			$ticket_ids[] = $ticket_id;
		}

		return $ticket_ids;
	}

	/**
	 * Encodes a task checklist for post meta storage.
	 *
	 * @param list<array<string, mixed>> $tasks Task checklist.
	 */
	public static function encode_tasks( array $tasks ): string {
		$flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

		if ( defined( 'JSON_INVALID_UTF8_SUBSTITUTE' ) ) {
			$flags |= JSON_INVALID_UTF8_SUBSTITUTE;
		}

		$encoded = wp_json_encode( array_values( $tasks ), $flags );

		return is_string( $encoded ) ? $encoded : '';
	}

	/**
	 * Decodes stored task JSON from post meta.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function decode_tasks( int $ticket_id ): array {
		$raw_values = get_post_meta( $ticket_id, self::META_TASKS_JSON, false );

		if ( ! is_array( $raw_values ) || empty( $raw_values ) ) {
			return array();
		}

		$best = array();

		foreach ( $raw_values as $raw ) {
			if ( ! is_string( $raw ) || '' === $raw ) {
				continue;
			}

			$raw = wp_unslash( $raw );

			if ( str_starts_with( $raw, 'a:' ) ) {
				$maybe = maybe_unserialize( $raw );
				if ( is_array( $maybe ) && count( $maybe ) >= count( $best ) ) {
					$best = array_values( $maybe );
				}
				continue;
			}

			$decoded = json_decode( $raw, true );

			if ( is_array( $decoded ) && count( $decoded ) >= count( $best ) ) {
				$best = array_values( $decoded );
			}
		}

		return $best;
	}

	/**
	 * @return array<int, bool>
	 */
	public static function decode_completion_map( int $ticket_id ): array {
		$raw = get_post_meta( $ticket_id, self::META_TASK_COMPLETION, true );

		if ( ! is_string( $raw ) || '' === $raw ) {
			return array();
		}

		$decoded = json_decode( wp_unslash( $raw ), true );

		if ( ! is_array( $decoded ) ) {
			return array();
		}

		$map = array();

		foreach ( $decoded as $index => $completed ) {
			$map[ (int) $index ] = ! empty( $completed );
		}

		return $map;
	}

	/**
	 * @param array<int, bool> $map Completion state keyed by task index.
	 */
	public static function save_completion_map( int $ticket_id, array $map ): void {
		$normalized = array();

		foreach ( $map as $index => $completed ) {
			$normalized[ (int) $index ] = ! empty( $completed );
		}

		ksort( $normalized );

		delete_post_meta( $ticket_id, self::META_TASK_COMPLETION );
		add_post_meta( $ticket_id, self::META_TASK_COMPLETION, wp_json_encode( $normalized ), true );
	}

	/**
	 * @param array<int, bool>           $map   Completion map.
	 * @param list<array<string, mixed>> $tasks Task checklist.
	 * @return list<array<string, mixed>>
	 */
	public static function apply_completion_map( array $map, array $tasks ): array {
		foreach ( $tasks as $index => $task ) {
			if ( ! is_array( $task ) ) {
				continue;
			}

			if ( array_key_exists( $index, $map ) ) {
				$tasks[ $index ]['completed'] = $map[ $index ];
			} else {
				$tasks[ $index ]['completed'] = ! empty( $task['completed'] );
			}
		}

		return array_values( $tasks );
	}

	/**
	 * @param list<array<string, mixed>> $tasks Task checklist.
	 * @return list<array<string, mixed>>
	 */
	public static function normalize_task_list( array $tasks ): array {
		return array_values(
			array_map(
				static function ( array $task ): array {
					$task['completed'] = ! empty( $task['completed'] );

					return $task;
				},
				$tasks
			)
		);
	}

	/**
	 * User-authored context for a ticket (shown in the board detail modal).
	 */
	public function get_description( int $ticket_id ): string {
		return (string) get_post_meta( $ticket_id, self::META_DESCRIPTION, true );
	}

	public function save_description( int $ticket_id, string $description ): bool {
		$description = sanitize_textarea_field( $description );

		return (bool) update_post_meta( $ticket_id, self::META_DESCRIPTION, $description );
	}

	/**
	 * Persists a task checklist on a ticket (replaces any prior value).
	 *
	 * @param list<array<string, mixed>> $tasks Task checklist.
	 */
	public function save_tasks( int $ticket_id, array $tasks ): bool {
		$tasks   = self::normalize_task_list( $tasks );
		$encoded = self::encode_tasks( $tasks );

		if ( '' === $encoded ) {
			return false;
		}

		delete_post_meta( $ticket_id, self::META_TASKS_JSON );
		add_post_meta( $ticket_id, self::META_TASKS_JSON, $encoded, true );
		wp_cache_delete( $ticket_id, 'post_meta' );

		return true;
	}

	/**
	 * Marks one task complete/incomplete and returns the full updated checklist.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function set_task_completed( int $ticket_id, int $index, bool $completed ): array {
		$map         = self::decode_completion_map( $ticket_id );
		$map[ $index ] = $completed;
		self::save_completion_map( $ticket_id, $map );

		$tasks = self::decode_tasks( $ticket_id );

		if ( empty( $tasks ) ) {
			$tasks = $this->get_tasks( $ticket_id, true );
		} else {
			$tasks = self::apply_completion_map( $map, $tasks );
		}

		if ( ! empty( $tasks ) ) {
			$this->save_tasks( $ticket_id, $tasks );
		}

		return $tasks;
	}

	/**
	 * Appends a manual task to a ticket checklist.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function add_task( int $ticket_id, string $intent ): array {
		$intent = trim( sanitize_text_field( $intent ) );

		if ( '' === $intent ) {
			return $this->get_tasks( $ticket_id, true );
		}

		$tasks   = $this->get_tasks( $ticket_id, true );
		$tasks[] = array(
			'intent'    => $intent,
			'target_id' => (int) get_post_meta( $ticket_id, self::META_TARGET_ID, true ),
			'action'    => 'update',
			'type'      => 'text',
			'value'     => $intent,
			'selector'  => '',
			'field'     => '',
			'completed' => false,
		);

		$this->save_tasks( $ticket_id, $tasks );
		update_post_meta( $ticket_id, self::META_STATUS, self::STATUS_READY );

		return $tasks;
	}

	/**
	 * Updates one or more fields on a checklist task.
	 *
	 * @param array{completed?: bool, intent?: string, value?: string} $changes Field updates.
	 * @return list<array<string, mixed>>|WP_Error
	 */
	public function update_task( int $ticket_id, int $index, array $changes ) {
		$tasks = $this->get_tasks( $ticket_id, true );

		if ( ! isset( $tasks[ $index ] ) || ! is_array( $tasks[ $index ] ) ) {
			return new WP_Error( 'notesync_task_not_found', __( 'Task not found.', 'notesync-ai-notes-to-tasks' ) );
		}

		if ( array_key_exists( 'intent', $changes ) ) {
			$intent = trim( sanitize_text_field( (string) $changes['intent'] ) );

			if ( '' === $intent ) {
				return new WP_Error( 'notesync_missing_intent', __( 'Task description is required.', 'notesync-ai-notes-to-tasks' ) );
			}

			$old_intent = (string) ( $tasks[ $index ]['intent'] ?? '' );
			$old_value  = (string) ( $tasks[ $index ]['value'] ?? '' );

			$tasks[ $index ]['intent'] = $intent;

			if ( ! array_key_exists( 'value', $changes ) && ( '' === $old_value || $old_value === $old_intent ) ) {
				$tasks[ $index ]['value'] = $intent;
			}
		}

		if ( array_key_exists( 'value', $changes ) ) {
			$tasks[ $index ]['value'] = sanitize_textarea_field( (string) $changes['value'] );
		}

		if ( array_key_exists( 'completed', $changes ) ) {
			$map           = self::decode_completion_map( $ticket_id );
			$map[ $index ] = (bool) $changes['completed'];
			self::save_completion_map( $ticket_id, $map );
			$tasks = self::apply_completion_map( $map, $tasks );
		}

		$this->save_tasks( $ticket_id, $tasks );

		return $tasks;
	}

	/**
	 * Removes one task from a ticket checklist by index.
	 *
	 * @return list<array<string, mixed>>|WP_Error
	 */
	public function remove_task( int $ticket_id, int $index ) {
		$tasks = $this->get_tasks( $ticket_id, true );

		if ( ! isset( $tasks[ $index ] ) || ! is_array( $tasks[ $index ] ) ) {
			return new WP_Error( 'notesync_task_not_found', __( 'Task not found.', 'notesync-ai-notes-to-tasks' ) );
		}

		array_splice( $tasks, $index, 1 );
		delete_post_meta( $ticket_id, self::META_TASK_COMPLETION );
		$this->save_tasks( $ticket_id, $tasks );
		$this->sync_task_completion_status( $ticket_id, $tasks );

		return $tasks;
	}

	/**
	 * Resolves the board ticket title from an AI resolution payload.
	 *
	 * @param array<string, mixed> $resolution Resolved target and tasks.
	 */
	public static function resolution_ticket_title( array $resolution, string $source_title = '' ): string {
		$title = isset( $resolution['title'] ) ? trim( (string) $resolution['title'] ) : '';

		if ( '' !== $title ) {
			return $title;
		}

		$target_label = trim( (string) ( $resolution['target_label'] ?? '' ) );
		$title        = '' !== $source_title ? $source_title : __( 'Note', 'notesync-ai-notes-to-tasks' );

		if ( '' !== $target_label ) {
			$title .= ' — ' . $target_label;
		}

		return $title;
	}

	/**
	 * Creates one or more board tickets from AI preview resolutions.
	 *
	 * @param array<string, mixed>                                                                               $base_payload Source note payload.
	 * @param list<array{target_label?: string, target_id?: int|null, tasks: array, scope_text?: string}> $resolutions  Selected resolutions.
	 * @param string|null                                                                                        $column_id    Optional board column.
	 * @return list<int>|WP_Error
	 */
	public function create_tickets_from_resolutions( array $base_payload, array $resolutions, ?string $column_id = null ) {
		if ( empty( $resolutions ) ) {
			return new WP_Error( 'notesync_no_resolutions', __( 'No tickets selected.', 'notesync-ai-notes-to-tasks' ) );
		}

		$source_title = isset( $base_payload['title'] ) ? trim( (string) $base_payload['title'] ) : '';
		$ticket_ids   = array();

		foreach ( $resolutions as $resolution ) {
			if ( ! is_array( $resolution ) || empty( $resolution['tasks'] ) ) {
				continue;
			}

			$target_label = trim( (string) ( $resolution['target_label'] ?? '' ) );
			$scope_text   = trim( (string) ( $resolution['scope_text'] ?? '' ) );
			$title        = self::resolution_ticket_title( $resolution, $source_title );

			$payload = array_merge(
				$base_payload,
				array(
					'title'   => sanitize_text_field( $title ),
					'summary' => '' !== $scope_text ? $scope_text : (string) ( $base_payload['summary'] ?? '' ),
				)
			);

			$ticket_id = $this->create_from_webhook( $payload );

			if ( is_wp_error( $ticket_id ) ) {
				return $ticket_id;
			}

			if ( $column_id && NoteSync_Board::column_exists( $column_id ) ) {
				NoteSync_Board::set_ticket_column( (int) $ticket_id, $column_id, time() );
			}

			$this->save_resolution( (int) $ticket_id, $resolution );
			$ticket_ids[] = (int) $ticket_id;
		}

		if ( empty( $ticket_ids ) ) {
			return new WP_Error( 'notesync_no_resolutions', __( 'No tickets could be created.', 'notesync-ai-notes-to-tasks' ) );
		}

		return $ticket_ids;
	}

	/**
	 * Returns tasks for a ticket, rebuilding from note text when meta is missing.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function get_tasks( int $ticket_id, bool $repair = true ): array {
		$tasks = self::decode_tasks( $ticket_id );
		$map   = self::decode_completion_map( $ticket_id );

		if ( empty( $tasks ) && $repair ) {
			$payload    = NoteSync_Webhook_Payload::payload_for_ticket( $ticket_id, true );
			$resolution = notesync()->processor->resolve_prose_only( $payload );

			if ( null === $resolution || empty( $resolution['tasks'] ) ) {
				return array();
			}

			if ( array_key_exists( 'target_id', $resolution ) ) {
				update_post_meta(
					$ticket_id,
					self::META_TARGET_ID,
					null === $resolution['target_id'] ? '' : (int) $resolution['target_id']
				);
			}

			$tasks = $resolution['tasks'];
			$this->save_tasks( $ticket_id, self::apply_completion_map( $map, $tasks ) );
		}

		return self::apply_completion_map( $map, $tasks );
	}

	/**
	 * Persists AI resolution results on a ticket.
	 *
	 * @param int                  $ticket_id Ticket post ID.
	 * @param array<string, mixed> $resolution Resolved target and tasks.
	 */
	public function save_resolution( int $ticket_id, array $resolution ): void {
		delete_post_meta( $ticket_id, self::META_ERROR_MESSAGE );

		if ( array_key_exists( 'target_id', $resolution ) ) {
			$target_id = $resolution['target_id'];
			update_post_meta(
				$ticket_id,
				self::META_TARGET_ID,
				null === $target_id ? '' : (int) $target_id
			);
		}

		if ( isset( $resolution['tasks'] ) && is_array( $resolution['tasks'] ) ) {
			delete_post_meta( $ticket_id, self::META_TASK_COMPLETION );
			$this->save_tasks( $ticket_id, $resolution['tasks'] );
		}

		update_post_meta( $ticket_id, self::META_STATUS, self::STATUS_READY );
	}

	/**
	 * Marks a ticket as failed during processing.
	 *
	 * @param int    $ticket_id Ticket post ID.
	 * @param string $message   Error message for the editor field.
	 */
	public function mark_error( int $ticket_id, string $message ): void {
		update_post_meta( $ticket_id, self::META_ERROR_MESSAGE, sanitize_textarea_field( $message ) );
		update_post_meta( $ticket_id, self::META_STATUS, self::STATUS_ERROR );
	}

	/**
	 * Updates ticket status based on task completion progress.
	 *
	 * @param int                  $ticket_id Ticket post ID.
	 * @param array<int, mixed>    $tasks     Task checklist.
	 */
	public function sync_task_completion_status( int $ticket_id, array $tasks ): void {
		if ( empty( $tasks ) ) {
			return;
		}

		$all_done = true;

		foreach ( $tasks as $task ) {
			if ( ! is_array( $task ) || empty( $task['completed'] ) ) {
				$all_done = false;
				break;
			}
		}

		$current_status = (string) get_post_meta( $ticket_id, self::META_STATUS, true );

		if ( $all_done ) {
			update_post_meta( $ticket_id, self::META_STATUS, self::STATUS_COMPLETED );
			return;
		}

		if ( self::STATUS_COMPLETED === $current_status ) {
			update_post_meta( $ticket_id, self::META_STATUS, self::STATUS_READY );
		}
	}

	/**
	 * Counts completed tasks in a checklist.
	 *
	 * @param array<int, mixed> $tasks Task checklist.
	 */
	public static function count_completed_tasks( array $tasks ): int {
		$completed = 0;

		foreach ( $tasks as $task ) {
			if ( is_array( $task ) && ! empty( $task['completed'] ) ) {
				++$completed;
			}
		}

		return $completed;
	}

	/**
	 * Whether a ticket has been archived in the inbox.
	 */
	public function is_archived( int $ticket_id ): bool {
		return '1' === (string) get_post_meta( $ticket_id, self::META_ARCHIVED, true );
	}

	/**
	 * Sets or clears the inbox archived flag.
	 */
	public function set_archived( int $ticket_id, bool $archived ): void {
		if ( $archived ) {
			update_post_meta( $ticket_id, self::META_ARCHIVED, '1' );
			return;
		}

		delete_post_meta( $ticket_id, self::META_ARCHIVED );
	}

	/**
	 * Active tickets shown on the Kanban board (excludes archived).
	 *
	 * @return list<WP_Post>
	 */
	public function get_board_tickets( int $limit = 200 ): array {
		$tickets = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		return array_values(
			array_filter(
				$tickets,
				function ( $ticket ): bool {
					if ( ! $ticket instanceof WP_Post ) {
						return false;
					}

					if ( $this->is_archived( (int) $ticket->ID ) ) {
						return false;
					}

					return current_user_can( 'edit_post', $ticket->ID );
				}
			)
		);
	}

	/**
	 * Archived tickets kept for reference (not on the board).
	 *
	 * @return list<WP_Post>
	 */
	public function get_archived_tickets( int $limit = 200 ): array {
		$tickets = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				'orderby'        => 'date',
				'order'          => 'DESC',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Scoped to notesync_ticket CPT with an explicit limit.
				'meta_query'     => array(
					array(
						'key'   => self::META_ARCHIVED,
						'value' => '1',
					),
				),
			)
		);

		return array_values(
			array_filter(
				$tickets,
				static function ( $ticket ): bool {
					return $ticket instanceof WP_Post && current_user_can( 'edit_post', $ticket->ID );
				}
			)
		);
	}

	/**
	 * Returns the inbox bucket used for filtering and card accents.
	 */
	public function get_inbox_bucket( int $ticket_id, bool $is_completed ): string {
		if ( $this->is_archived( $ticket_id ) ) {
			return self::INBOX_ARCHIVED;
		}

		return $is_completed ? self::INBOX_COMPLETE : self::INBOX_INCOMPLETE;
	}

	/**
	 * Whether all tasks on a ticket are complete.
	 *
	 * @param array<int, mixed> $tasks Task checklist.
	 */
	public function ticket_is_completed( int $ticket_id, array $tasks ): bool {
		$status = (string) get_post_meta( $ticket_id, self::META_STATUS, true );

		if ( self::STATUS_COMPLETED === $status ) {
			return true;
		}

		$task_count = count( $tasks );
		$completed  = self::count_completed_tasks( $tasks );

		return $task_count > 0 && $completed >= $task_count;
	}

	/**
	 * Default post author for webhook-created tickets.
	 *
	 * Webhook requests have no logged-in user; assign tickets to a real user so
	 * capability checks (edit_post) work for inbox editors.
	 */
	public static function get_ticket_author_id(): int {
		$author_id = (int) apply_filters( 'notesync_ticket_author_id', 0 );

		if ( $author_id > 0 && get_userdata( $author_id ) instanceof WP_User ) {
			return $author_id;
		}

		$user_id = get_current_user_id();

		if ( $user_id > 0 ) {
			return $user_id;
		}

		$admins = get_users(
			array(
				'role'    => 'administrator',
				'number'  => 1,
				'orderby' => 'ID',
				'order'   => 'ASC',
				'fields'  => 'ID',
			)
		);

		if ( ! empty( $admins ) ) {
			return (int) $admins[0];
		}

		return 1;
	}
}
