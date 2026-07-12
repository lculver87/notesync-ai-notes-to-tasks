<?php
/**
 * Kanban board columns for NoteSync tickets.
 *
 * @package NoteSync
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stores column definitions and ticket placement on the board.
 */
class NoteSync_Board {

	public const OPTION_COLUMNS = 'notesync_board_columns';

	public const META_COLUMN_ID = '_notesync_column_id';

	public const META_SORT_ORDER = '_notesync_sort_order';

	public const MIN_COLUMNS = 1;

	public const DEFAULT_COLUMN_COUNT = 4;

	public const MAX_COLUMNS = 8;

	/**
	 * Default four-column layout.
	 *
	 * @return list<array{id: string, title: string, order: int}>
	 */
	public static function default_columns(): array {
		return array(
			array(
				'id'    => 'backlog',
				'title' => __( 'Backlog', 'notesync-ai-notes-to-tasks' ),
				'order' => 0,
			),
			array(
				'id'    => 'in_progress',
				'title' => __( 'In Progress', 'notesync-ai-notes-to-tasks' ),
				'order' => 1,
			),
			array(
				'id'    => 'review',
				'title' => __( 'Review', 'notesync-ai-notes-to-tasks' ),
				'order' => 2,
			),
			array(
				'id'    => 'done',
				'title' => __( 'Done', 'notesync-ai-notes-to-tasks' ),
				'order' => 3,
			),
		);
	}

	/**
	 * @return list<array{id: string, title: string, order: int}>
	 */
	public static function get_columns(): array {
		$stored = get_option( self::OPTION_COLUMNS, false );

		if ( false === $stored || ! is_array( $stored ) || empty( $stored ) ) {
			$columns = self::default_columns();
			update_option( self::OPTION_COLUMNS, $columns, false );

			return $columns;
		}

		$columns = array();

		foreach ( $stored as $index => $column ) {
			if ( ! is_array( $column ) ) {
				continue;
			}

			$id = sanitize_key( (string) ( $column['id'] ?? '' ) );

			if ( '' === $id ) {
				continue;
			}

			$columns[] = array(
				'id'    => $id,
				'title' => sanitize_text_field( (string) ( $column['title'] ?? $id ) ),
				'order' => isset( $column['order'] ) ? (int) $column['order'] : (int) $index,
			);
		}

		usort(
			$columns,
			static function ( array $a, array $b ): int {
				return $a['order'] <=> $b['order'];
			}
		);

		if ( empty( $columns ) ) {
			return self::default_columns();
		}

		return array_slice( $columns, 0, self::MAX_COLUMNS );
	}

	/**
	 * @param list<array{id: string, title: string, order?: int}> $columns Column definitions.
	 * @return list<array{id: string, title: string, order: int}>|WP_Error
	 */
	public static function save_columns( array $columns ) {
		if ( count( $columns ) < self::MIN_COLUMNS ) {
			return new WP_Error(
				'notesync_board_min_columns',
				sprintf(
					/* translators: %d: minimum column count */
					__( 'The board needs at least %d columns.', 'notesync-ai-notes-to-tasks' ),
					self::MIN_COLUMNS
				)
			);
		}

		if ( count( $columns ) > self::MAX_COLUMNS ) {
			return new WP_Error(
				'notesync_board_max_columns',
				sprintf(
					/* translators: %d: maximum column count */
					__( 'The board supports at most %d columns.', 'notesync-ai-notes-to-tasks' ),
					self::MAX_COLUMNS
				)
			);
		}

		$normalized = array();
		$seen       = array();

		foreach ( array_values( $columns ) as $index => $column ) {
			if ( ! is_array( $column ) ) {
				continue;
			}

			$id = sanitize_key( (string) ( $column['id'] ?? '' ) );

			if ( '' === $id || isset( $seen[ $id ] ) ) {
				$id = 'col_' . wp_generate_password( 8, false, false );
			}

			$seen[ $id ] = true;

			$normalized[] = array(
				'id'    => $id,
				'title' => sanitize_text_field( (string) ( $column['title'] ?? $id ) ),
				'order' => (int) $index,
			);
		}

		if ( count( $normalized ) < self::MIN_COLUMNS ) {
			return new WP_Error( 'notesync_board_invalid_columns', __( 'Could not save board columns.', 'notesync-ai-notes-to-tasks' ) );
		}

		$previous     = self::get_columns();
		$previous_ids = array_column( $previous, 'id' );
		$new_ids      = array_column( $normalized, 'id' );
		$removed_ids  = array_values( array_diff( $previous_ids, $new_ids ) );

		update_option( self::OPTION_COLUMNS, $normalized );

		if ( ! empty( $removed_ids ) ) {
			$fallback_id = (string) ( $normalized[0]['id'] ?? self::default_column_id() );

			foreach ( $removed_ids as $removed_id ) {
				self::reassign_tickets_from_column( (string) $removed_id, $fallback_id );
			}
		}

		return $normalized;
	}

	/**
	 * Moves every ticket in a removed column onto another column.
	 */
	public static function reassign_tickets_from_column( string $from_column_id, string $to_column_id ): void {
		$from_column_id = sanitize_key( $from_column_id );
		$to_column_id   = sanitize_key( $to_column_id );

		if ( '' === $from_column_id || '' === $to_column_id || $from_column_id === $to_column_id ) {
			return;
		}

		$query = new WP_Query(
			array(
				'post_type'              => NoteSync_Post_Type::POST_TYPE,
				'post_status'            => 'publish',
				'posts_per_page'         => 500,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One-time column reassignment for notesync_ticket CPT only, capped at 500.
				'meta_query'             => array(
					array(
						'key'   => self::META_COLUMN_ID,
						'value' => $from_column_id,
					),
				),
			)
		);

		foreach ( $query->posts as $ticket_id ) {
			self::set_ticket_column( (int) $ticket_id, $to_column_id, time() );
		}
	}

	/**
	 * Whether a column id exists on the current board.
	 */
	public static function column_exists( string $column_id ): bool {
		$column_id = sanitize_key( $column_id );

		foreach ( self::get_columns() as $column ) {
			if ( $column['id'] === $column_id ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns the first column id (default placement for new tickets).
	 */
	public static function default_column_id(): string {
		$columns = self::get_columns();

		return (string) ( $columns[0]['id'] ?? 'backlog' );
	}

	/**
	 * @return string Column id.
	 */
	public static function get_ticket_column_id( int $ticket_id ): string {
		$column_id = sanitize_key( (string) get_post_meta( $ticket_id, self::META_COLUMN_ID, true ) );

		if ( '' !== $column_id && self::column_exists( $column_id ) ) {
			return $column_id;
		}

		$column_id = self::infer_column_from_legacy( $ticket_id );
		self::set_ticket_column( $ticket_id, $column_id, null );

		return $column_id;
	}

	/**
	 * Maps legacy inbox buckets to board columns on first read.
	 */
	private static function infer_column_from_legacy( int $ticket_id ): string {
		$columns = self::get_columns();
		$first   = (string) ( $columns[0]['id'] ?? 'backlog' );
		$last    = (string) ( $columns[ count( $columns ) - 1 ]['id'] ?? 'done' );

		$tasks       = notesync()->post_type->get_tasks( $ticket_id, false );
		$is_complete = notesync()->post_type->ticket_is_completed( $ticket_id, $tasks );

		if ( $is_complete ) {
			return $last;
		}

		$status = (string) get_post_meta( $ticket_id, NoteSync_Post_Type::META_STATUS, true );

		if ( NoteSync_Post_Type::STATUS_READY === $status && ! empty( $tasks ) ) {
			return (string) ( $columns[1]['id'] ?? $first );
		}

		return $first;
	}

	/**
	 * Assigns a ticket to a column with optional sort position.
	 */
	public static function set_ticket_column( int $ticket_id, string $column_id, ?int $sort_order = null ): bool {
		if ( ! self::column_exists( $column_id ) ) {
			return false;
		}

		update_post_meta( $ticket_id, self::META_COLUMN_ID, sanitize_key( $column_id ) );

		if ( null !== $sort_order ) {
			update_post_meta( $ticket_id, self::META_SORT_ORDER, max( 0, $sort_order ) );
		}

		return true;
	}

	/**
	 * @return int
	 */
	public static function get_ticket_sort_order( int $ticket_id ): int {
		return (int) get_post_meta( $ticket_id, self::META_SORT_ORDER, true );
	}

	/**
	 * Places a new ticket on the board.
	 */
	public static function assign_new_ticket( int $ticket_id, ?string $column_id = null ): void {
		self::set_ticket_column(
			$ticket_id,
			$column_id && self::column_exists( $column_id ) ? $column_id : self::default_column_id(),
			time()
		);
	}

	/**
	 * @param list<WP_Post> $tickets Ticket posts.
	 * @return array<string, list<array<string, mixed>>>
	 */
	public static function group_tickets_by_column( array $tickets ): array {
		$grouped = array();

		foreach ( self::get_columns() as $column ) {
			$grouped[ $column['id'] ] = array();
		}

		foreach ( $tickets as $ticket ) {
			if ( ! $ticket instanceof WP_Post ) {
				continue;
			}

			if ( notesync()->post_type->is_archived( (int) $ticket->ID ) ) {
				continue;
			}

			$column_id = self::get_ticket_column_id( (int) $ticket->ID );

			if ( ! isset( $grouped[ $column_id ] ) ) {
				$grouped[ $column_id ] = array();
			}

			$grouped[ $column_id ][] = $ticket;
		}

		foreach ( $grouped as $column_id => $column_tickets ) {
			usort(
				$column_tickets,
				static function ( WP_Post $a, WP_Post $b ): int {
					$order_a = self::get_ticket_sort_order( (int) $a->ID );
					$order_b = self::get_ticket_sort_order( (int) $b->ID );

					if ( $order_a !== $order_b ) {
						return $order_b <=> $order_a;
					}

					return (int) $b->ID <=> (int) $a->ID;
				}
			);

			$grouped[ $column_id ] = $column_tickets;
		}

		return $grouped;
	}

	/**
	 * Origin column for save-and-next (explicit from HUD; never auto-switch columns).
	 */
	public static function resolve_origin_column_id( int $current_ticket_id, ?string $origin_column_id = null ): string {
		$origin = null !== $origin_column_id && '' !== sanitize_key( (string) $origin_column_id )
			? sanitize_key( (string) $origin_column_id )
			: '';

		if ( '' !== $origin && self::column_exists( $origin ) ) {
			return $origin;
		}

		return self::get_ticket_column_id( $current_ticket_id );
	}

	/**
	 * Whether a ticket still has open checklist work (task-based, not status meta).
	 */
	public static function ticket_has_remaining_work( int $ticket_id ): bool {
		$tasks = notesync()->post_type->get_tasks( $ticket_id, false );

		if ( empty( $tasks ) ) {
			return true;
		}

		return NoteSync_Post_Type::count_completed_tasks( $tasks ) < count( $tasks );
	}

	/**
	 * Counts assigned, editable tickets in a column (regardless of task completion).
	 */
	public static function count_assigned_in_column( string $column_id, int $exclude_ticket_id = 0 ): int {
		$navigable = self::get_navigable_tickets_in_column( $column_id );
		$count     = 0;

		foreach ( $navigable as $ticket ) {
			if ( ! $ticket instanceof WP_Post ) {
				continue;
			}

			if ( $exclude_ticket_id > 0 && (int) $ticket->ID === $exclude_ticket_id ) {
				continue;
			}

			++$count;
		}

		return $count;
	}

	/**
	 * @deprecated Use count_assigned_in_column() instead.
	 */
	public static function count_assigned_incomplete_in_column( string $column_id, int $exclude_ticket_id = 0 ): int {
		return self::count_assigned_in_column( $column_id, $exclude_ticket_id );
	}

	/**
	 * Tickets in a column that have an assigned, editable target post (HUD navigation).
	 *
	 * @return list<WP_Post>
	 */
	public static function get_navigable_tickets_in_column( string $column_id ): array {
		$column_id = sanitize_key( $column_id );

		if ( '' === $column_id || ! self::column_exists( $column_id ) ) {
			return array();
		}

		$all_tickets = notesync()->post_type->get_board_tickets( 200 );
		$grouped     = self::group_tickets_by_column( $all_tickets );
		$column      = $grouped[ $column_id ] ?? array();
		$navigable   = array();

		foreach ( $column as $ticket ) {
			if ( ! $ticket instanceof WP_Post ) {
				continue;
			}

			$ticket_id = (int) $ticket->ID;
			$target_id = (int) get_post_meta( $ticket_id, NoteSync_Post_Type::META_TARGET_ID, true );

			if ( $target_id <= 0 || ! current_user_can( 'edit_post', $ticket_id ) || ! current_user_can( 'edit_post', $target_id ) ) {
				continue;
			}

			$navigable[] = $ticket;
		}

		return $navigable;
	}

	/**
	 * Editor URL for HUD navigation.
	 */
	public static function resolve_ticket_action_url( int $ticket_id, int $target_id ): ?string {
		return NoteSync_HUD::build_target_editor_url( $ticket_id, $target_id );
	}

	/**
	 * Next assigned ticket in the origin column (board order).
	 *
	 * @return array<string, mixed>|null
	 */
	public static function get_next_navigable_ticket( int $current_ticket_id, ?string $origin_column_id = null ): ?array {
		$current_ticket_id = max( 0, $current_ticket_id );

		if ( $current_ticket_id <= 0 ) {
			return null;
		}

		$origin_column_id = self::resolve_origin_column_id( $current_ticket_id, $origin_column_id );
		$navigable        = self::get_navigable_tickets_in_column( $origin_column_id );

		if ( empty( $navigable ) ) {
			return null;
		}

		$navigable_ids = array_map(
			static fn( WP_Post $ticket ): int => (int) $ticket->ID,
			$navigable
		);
		$start_index   = array_search( $current_ticket_id, $navigable_ids, true );
		$start_index   = false === $start_index ? -1 : (int) $start_index;
		$count         = count( $navigable );

		for ( $offset = 1; $offset <= $count; $offset++ ) {
			$index     = ( $start_index + $offset ) % $count;
			$ticket    = $navigable[ $index ];
			$ticket_id = (int) $ticket->ID;

			if ( $ticket_id === $current_ticket_id ) {
				continue;
			}

			$formatted = NoteSync_HUD::format_navigable_ticket( $ticket );

			if ( null !== $formatted ) {
				return $formatted;
			}
		}

		return null;
	}

	/**
	 * Save-and-next resolution for the editor HUD.
	 *
	 * @return array{next: array<string, mixed>|null, all_complete: bool, remaining_in_column: int, origin_column_id: string}
	 */
	public static function resolve_hud_advance( int $current_ticket_id, ?string $origin_column_id = null ): array {
		$origin_column_id = self::resolve_origin_column_id( $current_ticket_id, $origin_column_id );
		$others_remaining = self::count_assigned_in_column( $origin_column_id, $current_ticket_id );
		$column_remaining = self::count_assigned_in_column( $origin_column_id );
		$next             = self::get_next_navigable_ticket( $current_ticket_id, $origin_column_id );

		if ( null !== $next && ! empty( $next['action_url'] ) ) {
			$next['action_url'] = NoteSync_HUD::append_origin_column_to_url(
				(string) $next['action_url'],
				$origin_column_id
			);
		}

		if ( null !== $next ) {
			return array(
				'next'                => $next,
				'all_complete'        => false,
				'remaining_in_column' => $column_remaining,
				'origin_column_id'    => $origin_column_id,
			);
		}

		return array(
			'next'                => null,
			'all_complete'        => 0 === $others_remaining,
			'remaining_in_column' => $others_remaining,
			'origin_column_id'    => $origin_column_id,
		);
	}

	/**
	 * Whether every navigable ticket in a column has all tasks completed.
	 *
	 * @deprecated Use resolve_hud_advance() instead.
	 */
	public static function are_navigable_tickets_complete( string $column_id ): bool {
		return 0 === self::count_assigned_in_column( $column_id );
	}

	/**
	 * Persists manual ticket order within a column (top-to-bottom list).
	 *
	 * @param list<int> $ticket_ids Ticket IDs in display order.
	 */
	public static function reorder_column_tickets( string $column_id, array $ticket_ids ): bool {
		$column_id = sanitize_key( $column_id );

		if ( '' === $column_id || ! self::column_exists( $column_id ) ) {
			return false;
		}

		$ticket_ids = array_values(
			array_filter(
				array_map( 'absint', $ticket_ids ),
				static fn( int $ticket_id ): bool => $ticket_id > 0
			)
		);

		if ( empty( $ticket_ids ) ) {
			return false;
		}

		$count = count( $ticket_ids );

		foreach ( $ticket_ids as $index => $ticket_id ) {
			$sort_order = ( $count - $index ) * 1000;

			if ( ! self::set_ticket_column( $ticket_id, $column_id, $sort_order ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Sort order for appending a ticket to the bottom of a column.
	 */
	public static function get_append_sort_order( string $column_id ): int {
		$column_id = sanitize_key( $column_id );

		if ( '' === $column_id || ! self::column_exists( $column_id ) ) {
			return 1000;
		}

		$all_tickets = notesync()->post_type->get_board_tickets( 200 );
		$grouped     = self::group_tickets_by_column( $all_tickets );
		$tickets     = $grouped[ $column_id ] ?? array();

		if ( empty( $tickets ) ) {
			return 1000;
		}

		$min_order = PHP_INT_MAX;

		foreach ( $tickets as $ticket ) {
			if ( ! $ticket instanceof WP_Post ) {
				continue;
			}

			$min_order = min( $min_order, self::get_ticket_sort_order( (int) $ticket->ID ) );
		}

		if ( PHP_INT_MAX === $min_order ) {
			return 1000;
		}

		return max( 0, $min_order - 1000 );
	}
}
