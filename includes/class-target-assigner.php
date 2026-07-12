<?php
/**
 * Manual ticket target assignment and assignable post search.
 *
 * @package NoteSync
 */

defined( 'ABSPATH' ) || exit;

/**
 * Resolves assignable posts and persists ticket targets.
 */
class NoteSync_Target_Assigner {

	public const BROWSE_PER_TYPE = 30;
	public const SEARCH_LIMIT      = 30;
	public const FUZZY_MIN_SCORE   = 0.55;
	public const FUZZY_MIN_GAP     = 0.08;
	public const FUZZY_QUERY_LIMIT = 25;

	/**
	 * Post types that may be assigned to a ticket.
	 *
	 * @return list<string>
	 */
	public static function get_assignable_post_types(): array {
		$types = array( 'page', 'post' );

		if ( class_exists( 'WooCommerce' ) ) {
			$types[] = 'product';
		}

		/**
		 * @param list<string> $types Post type slugs.
		 */
		$types = array_values( array_unique( apply_filters( 'notesync_assignable_post_types', $types ) ) );

		return array_values(
			array_filter(
				$types,
				static function ( string $post_type ): bool {
					return is_string( $post_type ) && '' !== $post_type && post_type_exists( $post_type );
				}
			)
		);
	}

	/**
	 * Finds the best matching post ID for a label using token overlap and similarity scoring.
	 *
	 * @param list<array{id: int, title: string, post_type?: string}> $seed_candidates Optional shortlist to include.
	 */
	public static function fuzzy_match_post( string $label, array $post_types, array $seed_candidates = array() ): ?int {
		$label = trim( $label );

		if ( '' === $label ) {
			return null;
		}

		$post_types = array_values(
			array_filter(
				$post_types,
				static fn( string $post_type ): bool => post_type_exists( $post_type )
			)
		);

		if ( empty( $post_types ) ) {
			return null;
		}

		$posts = self::gather_posts_for_fuzzy_match( $label, $post_types, $seed_candidates );

		if ( empty( $posts ) ) {
			return null;
		}

		$best_id     = null;
		$best_score  = 0.0;
		$second_score = 0.0;

		foreach ( $posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}

			$score = self::title_match_score( $label, get_the_title( $post ) );

			if ( $score > $best_score ) {
				$second_score = $best_score;
				$best_score   = $score;
				$best_id      = (int) $post->ID;
			} elseif ( $score > $second_score ) {
				$second_score = $score;
			}
		}

		if ( null === $best_id || $best_score < self::FUZZY_MIN_SCORE ) {
			return null;
		}

		if ( $second_score > 0 && ( $best_score - $second_score ) < self::FUZZY_MIN_GAP ) {
			return null;
		}

		return $best_id;
	}

	/**
	 * Scores how closely a note label matches a WordPress post title.
	 */
	public static function title_match_score( string $label, string $title ): float {
		$label_norm = self::normalize_match_text( $label );
		$title_norm = self::normalize_match_text( $title );

		if ( '' === $label_norm || '' === $title_norm ) {
			return 0.0;
		}

		if ( $label_norm === $title_norm ) {
			return 1.0;
		}

		$label_tokens = self::significant_tokens( $label_norm );

		if ( empty( $label_tokens ) ) {
			return 0.0;
		}

		$matched_tokens = 0;

		foreach ( $label_tokens as $token ) {
			if ( str_contains( $title_norm, $token ) ) {
				++$matched_tokens;
			}
		}

		$token_score = $matched_tokens / count( $label_tokens );
		$percent     = 0.0;
		similar_text( $label_norm, $title_norm, $percent );
		$similar_score = $percent / 100;
		$score         = max( $token_score, $similar_score );

		if ( str_contains( $title_norm, $label_norm ) || str_contains( $label_norm, $title_norm ) ) {
			$score = min( 1.0, $score + 0.15 );
		}

		return $score;
	}

	/**
	 * @param list<array{id: int, title: string, post_type?: string}> $seed_candidates Optional shortlist to include.
	 * @return list<WP_Post>
	 */
	private static function gather_posts_for_fuzzy_match( string $label, array $post_types, array $seed_candidates = array() ): array {
		$posts = array();
		$seen  = array();

		foreach ( $seed_candidates as $candidate ) {
			if ( ! is_array( $candidate ) || empty( $candidate['id'] ) ) {
				continue;
			}

			$post_id = (int) $candidate['id'];

			if ( isset( $seen[ $post_id ] ) ) {
				continue;
			}

			$post = get_post( $post_id );

			if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, $post_types, true ) ) {
				continue;
			}

			$seen[ $post_id ] = true;
			$posts[]          = $post;
		}

		$search_terms = array_values(
			array_unique(
				array_filter(
					array(
						$label,
						implode( ' ', self::significant_tokens( self::normalize_match_text( $label ) ) ),
					),
					static fn( string $term ): bool => '' !== trim( $term )
				)
			)
		);

		foreach ( $search_terms as $search_term ) {
			$query = new WP_Query(
				array(
					'post_type'              => $post_types,
					'post_status'            => array( 'publish', 'draft', 'private', 'pending', 'future' ),
					's'                      => $search_term,
					'posts_per_page'         => self::FUZZY_QUERY_LIMIT,
					'orderby'                => 'relevance',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);

			foreach ( $query->posts as $post ) {
				if ( ! $post instanceof WP_Post || isset( $seen[ $post->ID ] ) ) {
					continue;
				}

				$seen[ $post->ID ] = true;
				$posts[]           = $post;
			}
		}

		return $posts;
	}

	private static function normalize_match_text( string $text ): string {
		$text = strtolower( trim( $text ) );
		$text = preg_replace( '/[^\p{L}\p{N}\s]+/u', ' ', $text ) ?? $text;

		return trim( preg_replace( '/\s+/', ' ', $text ) ?? $text );
	}

	/**
	 * @return list<string>
	 */
	private static function significant_tokens( string $text ): array {
		$stop_words = array(
			'the',
			'and',
			'for',
			'with',
			'from',
			'page',
			'post',
			'product',
			'change',
			'update',
			'special',
			'offer',
			'price',
		);

		$tokens = preg_split( '/\s+/', $text ) ?: array();

		return array_values(
			array_filter(
				$tokens,
				static function ( string $token ) use ( $stop_words ): bool {
					return strlen( $token ) >= 3 && ! in_array( $token, $stop_words, true );
				}
			)
		);
	}

	/**
	 * Browses recent posts grouped by post type.
	 *
	 * @return list<array{post_type: string, label: string, items: list<array{id: int, title: string, status: string, edit_url: string}>}>
	 */
	public static function browse_targets(): array {
		$groups = array();

		foreach ( self::get_assignable_post_types() as $post_type ) {
			$group = self::query_group( $post_type, '', self::BROWSE_PER_TYPE );

			if ( ! empty( $group['items'] ) ) {
				$groups[] = $group;
			}
		}

		return $groups;
	}

	/**
	 * Searches assignable posts by keyword, grouped by post type.
	 *
	 * @return list<array{post_type: string, label: string, items: list<array{id: int, title: string, status: string, edit_url: string}>}>
	 */
	public static function search_targets( string $search ): array {
		$search = trim( $search );

		if ( '' === $search ) {
			return self::browse_targets();
		}

		$query = new WP_Query(
			array(
				'post_type'              => self::get_assignable_post_types(),
				'post_status'            => array( 'publish', 'draft', 'private', 'pending', 'future' ),
				's'                      => $search,
				'posts_per_page'         => self::SEARCH_LIMIT,
				'orderby'                => 'relevance',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$grouped = array();

		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}

			$item = self::format_post_item( $post );

			if ( null === $item ) {
				continue;
			}

			$post_type = $post->post_type;

			if ( ! isset( $grouped[ $post_type ] ) ) {
				$grouped[ $post_type ] = self::empty_group( $post_type );
			}

			$grouped[ $post_type ]['items'][] = $item;
		}

		return array_values( $grouped );
	}

	/**
	 * Assigns or clears the target post for a ticket and syncs task target IDs.
	 *
	 * @return array{target_id: int, target_title: string, action_url: string|null, action_label: string}|WP_Error
	 */
	public static function assign_ticket_target( int $ticket_id, int $target_id ) {
		$ticket = get_post( $ticket_id );

		if ( ! $ticket instanceof WP_Post || NoteSync_Post_Type::POST_TYPE !== $ticket->post_type ) {
			return new WP_Error( 'notesync_invalid_ticket', __( 'Ticket not found.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 404 ) );
		}

		if ( ! current_user_can( 'edit_post', $ticket_id ) ) {
			return new WP_Error( 'notesync_forbidden', __( 'You cannot edit this ticket.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 403 ) );
		}

		if ( $target_id > 0 ) {
			$target = get_post( $target_id );

			if ( ! $target instanceof WP_Post || ! in_array( $target->post_type, self::get_assignable_post_types(), true ) ) {
				return new WP_Error( 'notesync_invalid_target', __( 'That post cannot be assigned to a ticket.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 400 ) );
			}

			if ( ! current_user_can( 'edit_post', $target_id ) ) {
				return new WP_Error( 'notesync_forbidden_target', __( 'You cannot assign that post.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 403 ) );
			}
		}

		update_post_meta( $ticket_id, NoteSync_Post_Type::META_TARGET_ID, $target_id > 0 ? $target_id : '' );

		$tasks = notesync()->post_type->get_tasks( $ticket_id );

		foreach ( $tasks as $index => $task ) {
			if ( ! is_array( $task ) ) {
				continue;
			}

			$tasks[ $index ]['target_id'] = $target_id > 0 ? $target_id : null;
		}

		if ( $target_id > 0 ) {
			$tasks = NoteSync_WooCommerce_Integration::enrich_tasks( $tasks, $target_id );
		}

		notesync()->post_type->save_tasks( $ticket_id, $tasks );

		return self::format_ticket_target_response( $ticket_id, $target_id );
	}

	/**
	 * @return array{target_id: int, target_title: string, action_url: string|null, action_label: string}
	 */
	public static function format_ticket_target_response( int $ticket_id, int $target_id ): array {
		$action_url = $target_id > 0 ? NoteSync_HUD::get_action_url( $ticket_id, $target_id ) : null;
		$column_id  = NoteSync_Board::get_ticket_column_id( $ticket_id );

		if ( $action_url && '' !== $column_id ) {
			$action_url = NoteSync_HUD::append_origin_column_to_url( $action_url, $column_id );
		}

		return array(
			'target_id'    => $target_id,
			'target_title' => $target_id > 0 ? (string) get_the_title( $target_id ) : '',
			'action_url'   => $action_url,
			'action_label' => $target_id > 0 ? NoteSync_HUD::get_action_label( $target_id ) : '',
		);
	}

	/**
	 * @return array{post_type: string, label: string, items: list<array{id: int, title: string, status: string, edit_url: string}>}
	 */
	private static function query_group( string $post_type, string $search, int $limit ): array {
		$args = array(
			'post_type'              => $post_type,
			'post_status'            => array( 'publish', 'draft', 'private', 'pending', 'future' ),
			'posts_per_page'         => $limit,
			'orderby'                => 'modified',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);

		if ( '' !== $search ) {
			$args['s']       = $search;
			$args['orderby'] = 'relevance';
		}

		$query = new WP_Query( $args );
		$group = self::empty_group( $post_type );

		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}

			$item = self::format_post_item( $post );

			if ( null !== $item ) {
				$group['items'][] = $item;
			}
		}

		return $group;
	}

	/**
	 * @return array{post_type: string, label: string, items: list<array{id: int, title: string, status: string, edit_url: string}>}
	 */
	private static function empty_group( string $post_type ): array {
		$object = get_post_type_object( $post_type );
		$label  = $object instanceof WP_Post_Type ? $object->labels->name : ucfirst( $post_type );

		return array(
			'post_type' => $post_type,
			'label'     => $label,
			'items'     => array(),
		);
	}

	/**
	 * @return array{id: int, title: string, status: string, edit_url: string}|null
	 */
	private static function format_post_item( WP_Post $post ): ?array {
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return null;
		}

		$title = get_the_title( $post );

		if ( '' === trim( $title ) ) {
			$title = __( '(no title)', 'notesync-ai-notes-to-tasks' );
		}

		return array(
			'id'       => (int) $post->ID,
			'title'    => $title,
			'status'   => $post->post_status,
			'edit_url' => (string) get_edit_post_link( $post->ID, 'raw' ),
		);
	}
}
