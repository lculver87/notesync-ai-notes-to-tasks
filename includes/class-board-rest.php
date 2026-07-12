<?php
/**
 * REST endpoints for the NoteSync Kanban board.
 *
 * @package NoteSync
 */

defined( 'ABSPATH' ) || exit;

/**
 * Board column moves and configuration.
 */
class NoteSync_Board_REST {

	/**
	 * Registers REST routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			NoteSync_REST_API::NAMESPACE,
			'/board/theme',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_theme' ),
					'permission_callback' => array( $this, 'can_view_board' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_theme' ),
					'permission_callback' => array( $this, 'can_manage_board' ),
				),
			)
		);

		register_rest_route(
			NoteSync_REST_API::NAMESPACE,
			'/board/columns',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_columns' ),
					'permission_callback' => array( $this, 'can_view_board' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_columns' ),
					'permission_callback' => array( $this, 'can_manage_board' ),
				),
			)
		);

		register_rest_route(
			NoteSync_REST_API::NAMESPACE,
			'/board/columns/(?P<column_id>[a-z0-9_-]+)/reorder',
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'reorder_column_tickets' ),
				'permission_callback' => array( $this, 'can_view_board' ),
				'args'                => array(
					'column_id'  => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
					'ticket_ids' => array(
						'type'     => 'array',
						'required' => true,
						'items'    => array(
							'type' => 'integer',
						),
					),
				),
			)
		);

		register_rest_route(
			NoteSync_REST_API::NAMESPACE,
			'/board/tickets/(?P<ticket_id>\d+)/move',
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'move_ticket' ),
				'permission_callback' => array( $this, 'can_edit_ticket' ),
				'args'                => array(
					'ticket_id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'column_id' => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_key',
					),
					'sort_order' => array(
						'type'              => 'integer',
						'required'          => false,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			NoteSync_REST_API::NAMESPACE,
			'/board/tickets',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_ticket' ),
				'permission_callback' => array( $this, 'can_view_board' ),
			)
		);

		register_rest_route(
			NoteSync_REST_API::NAMESPACE,
			'/board/tickets/(?P<ticket_id>\d+)/organize',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'organize_ticket_tasks' ),
				'permission_callback' => array( $this, 'can_edit_ticket' ),
				'args'                => array(
					'ticket_id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			NoteSync_REST_API::NAMESPACE,
			'/board/extract-tasks',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'extract_task_text' ),
				'permission_callback' => array( $this, 'can_view_board' ),
			)
		);

		register_rest_route(
			NoteSync_REST_API::NAMESPACE,
			'/board/organize-tasks',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'extract_task_text' ),
				'permission_callback' => array( $this, 'can_view_board' ),
			)
		);

		register_rest_route(
			NoteSync_REST_API::NAMESPACE,
			'/board/targets',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_board_targets' ),
				'permission_callback' => array( $this, 'can_view_board' ),
				'args'                => array(
					'search' => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			NoteSync_REST_API::NAMESPACE,
			'/board/auto-tickets/preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'preview_auto_tickets' ),
				'permission_callback' => array( $this, 'can_view_board' ),
			)
		);

		register_rest_route(
			NoteSync_REST_API::NAMESPACE,
			'/board/auto-tickets/confirm',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'confirm_auto_tickets' ),
				'permission_callback' => array( $this, 'can_view_board' ),
			)
		);
	}

	public function can_view_board(): bool {
		return current_user_can( 'edit_posts' );
	}

	public function can_manage_board(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * @return bool|WP_Error
	 */
	public function can_edit_ticket( WP_REST_Request $request ) {
		$ticket_id = (int) $request->get_param( 'ticket_id' );

		if ( $ticket_id <= 0 || ! current_user_can( 'edit_post', $ticket_id ) ) {
			return new WP_Error( 'notesync_forbidden', __( 'You cannot edit this ticket.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 403 ) );
		}

		return true;
	}

	public function get_columns(): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'columns'    => NoteSync_Board::get_columns(),
				'minColumns' => NoteSync_Board::MIN_COLUMNS,
				'maxColumns' => NoteSync_Board::MAX_COLUMNS,
			),
			200
		);
	}

	public function get_theme(): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'theme'    => NoteSync_Board_Theme::get_theme(),
				'presets'  => NoteSync_Board_Theme::presets(),
			),
			200
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_theme( WP_REST_Request $request ) {
		$json = $request->get_json_params();

		if ( ! is_array( $json ) ) {
			return new WP_Error( 'notesync_invalid_theme', __( 'Missing theme payload.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 400 ) );
		}

		if ( isset( $json['preset'] ) && is_string( $json['preset'] ) ) {
			$theme = NoteSync_Board_Theme::preset_theme( $json['preset'] );

			return new WP_REST_Response( array( 'theme' => $theme ), 200 );
		}

		$theme = NoteSync_Board_Theme::save_theme( $json );

		if ( is_wp_error( $theme ) ) {
			return $theme;
		}

		return new WP_REST_Response( array( 'theme' => $theme ), 200 );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_columns( WP_REST_Request $request ) {
		$json = $request->get_json_params();
		$raw  = is_array( $json ) && isset( $json['columns'] ) ? $json['columns'] : null;

		if ( ! is_array( $raw ) ) {
			return new WP_Error( 'notesync_invalid_columns', __( 'Missing columns payload.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 400 ) );
		}

		$result = NoteSync_Board::save_columns( $raw );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( array( 'columns' => $result ), 200 );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function move_ticket( WP_REST_Request $request ) {
		$ticket_id = (int) $request->get_param( 'ticket_id' );
		$column_id = $this->get_column_id_param( $request );
		$sort      = $this->get_int_param( $request, 'sort_order' );

		if ( notesync()->post_type->is_archived( $ticket_id ) ) {
			return new WP_Error( 'notesync_ticket_archived', __( 'Archived tickets cannot be moved on the board.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 400 ) );
		}

		if ( '' === $column_id ) {
			return new WP_Error( 'notesync_missing_column', __( 'Missing column_id.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 400 ) );
		}

		if ( ! NoteSync_Board::set_ticket_column(
			$ticket_id,
			$column_id,
			null !== $sort ? $sort : NoteSync_Board::get_append_sort_order( $column_id )
		) ) {
			return new WP_Error( 'notesync_invalid_column', __( 'Unknown board column.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 400 ) );
		}

		return new WP_REST_Response(
			array(
				'ticket_id' => $ticket_id,
				'column_id' => sanitize_key( $column_id ),
			),
			200
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function reorder_column_tickets( WP_REST_Request $request ) {
		$column_id  = sanitize_key( (string) $request->get_param( 'column_id' ) );
		$ticket_ids = $request->get_param( 'ticket_ids' );

		if ( ! is_array( $ticket_ids ) || empty( $ticket_ids ) ) {
			return new WP_Error( 'notesync_missing_tickets', __( 'Missing ticket order.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 400 ) );
		}

		$normalized_ids = array_values(
			array_filter(
				array_map( 'absint', $ticket_ids ),
				static fn( int $ticket_id ): bool => $ticket_id > 0
			)
		);

		if ( empty( $normalized_ids ) ) {
			return new WP_Error( 'notesync_missing_tickets', __( 'Missing ticket order.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 400 ) );
		}

		foreach ( $normalized_ids as $ticket_id ) {
			if ( notesync()->post_type->is_archived( $ticket_id ) ) {
				return new WP_Error( 'notesync_ticket_archived', __( 'Archived tickets cannot be moved on the board.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 400 ) );
			}

			if ( ! current_user_can( 'edit_post', $ticket_id ) ) {
				return new WP_Error( 'notesync_forbidden', __( 'You cannot reorder this ticket.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 403 ) );
			}
		}

		if ( ! NoteSync_Board::reorder_column_tickets( $column_id, $normalized_ids ) ) {
			return new WP_Error( 'notesync_invalid_column', __( 'Unknown board column.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 400 ) );
		}

		return new WP_REST_Response(
			array(
				'column_id'  => $column_id,
				'ticket_ids' => $normalized_ids,
			),
			200
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_ticket( WP_REST_Request $request ) {
		$json = $request->get_json_params();

		if ( ! is_array( $json ) ) {
			return new WP_Error( 'notesync_invalid_payload', __( 'Missing ticket payload.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 400 ) );
		}

		$title     = isset( $json['title'] ) ? sanitize_text_field( (string) $json['title'] ) : '';
		$column_id = isset( $json['column_id'] ) ? sanitize_key( (string) $json['column_id'] ) : '';
		$target_id = isset( $json['target_id'] ) ? absint( $json['target_id'] ) : 0;
		$tasks_raw = isset( $json['tasks'] ) && is_array( $json['tasks'] ) ? $json['tasks'] : array();

		if ( '' === trim( $title ) ) {
			return new WP_Error( 'notesync_missing_title', __( 'Ticket title is required.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 400 ) );
		}

		if ( '' !== $column_id && ! NoteSync_Board::column_exists( $column_id ) ) {
			return new WP_Error( 'notesync_invalid_column', __( 'Unknown board column.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 400 ) );
		}

		$structured_tasks = $this->sanitize_client_tasks(
			$tasks_raw,
			$target_id > 0 ? $target_id : null
		);

		$task_lines = implode(
			"\n",
			array_map(
				static fn( array $task ): string => (string) ( $task['intent'] ?? '' ),
				$structured_tasks
			)
		);
		$payload    = array(
			'title'        => $title,
			'summary'      => $task_lines,
			'folder'       => '',
			'source_link' => '',
		);

		$ticket_id = notesync()->post_type->create_from_webhook( $payload );

		if ( is_wp_error( $ticket_id ) ) {
			return $ticket_id;
		}

		if ( '' !== $column_id ) {
			NoteSync_Board::set_ticket_column( (int) $ticket_id, $column_id, time() );
		}

		if ( ! empty( $structured_tasks ) ) {
			notesync()->post_type->save_tasks( (int) $ticket_id, $structured_tasks );
		}

		if ( $target_id > 0 ) {
			$assigned = NoteSync_Target_Assigner::assign_ticket_target( (int) $ticket_id, $target_id );

			if ( is_wp_error( $assigned ) ) {
				return $assigned;
			}
		}

		update_post_meta( $ticket_id, NoteSync_Post_Type::META_STATUS, NoteSync_Post_Type::STATUS_READY );

		$ticket = get_post( (int) $ticket_id );

		return new WP_REST_Response(
			array(
				'ticket' => $ticket instanceof WP_Post ? NoteSync_HUD::format_ticket( $ticket ) : null,
			),
			201
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function organize_ticket_tasks( WP_REST_Request $request ) {
		$ticket_id = (int) $request->get_param( 'ticket_id' );
		$json      = $request->get_json_params();

		if ( ! is_array( $json ) ) {
			$json = array();
		}

		$ticket = get_post( $ticket_id );

		if ( ! $ticket instanceof WP_Post || NoteSync_Post_Type::POST_TYPE !== $ticket->post_type ) {
			return new WP_Error( 'notesync_ticket_not_found', __( 'Ticket not found.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 404 ) );
		}

		if ( ! empty( $json['apply'] ) && isset( $json['tasks'] ) && is_array( $json['tasks'] ) ) {
			return $this->apply_extracted_ticket_tasks( $ticket, $json['tasks'] );
		}

		$task_text = isset( $json['task_text'] )
			? sanitize_textarea_field( (string) $json['task_text'] )
			: '';

		if ( '' === trim( $task_text ) ) {
			return new WP_Error( 'notesync_empty_tasks', __( 'Paste notes or tasks to extract.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 400 ) );
		}

		$extracted = notesync()->processor->extract_tasks_for_ticket( $ticket_id, $task_text );

		if ( is_wp_error( $extracted ) ) {
			return $extracted;
		}

		$target_id = (int) get_post_meta( $ticket_id, NoteSync_Post_Type::META_TARGET_ID, true );

		if ( $target_id > 0 ) {
			$extracted = NoteSync_WooCommerce_Integration::enrich_tasks( $extracted, $target_id );
		}

		return new WP_REST_Response(
			array(
				'tasks' => $this->format_preview_tasks( $extracted ),
				'total' => count( $extracted ),
			),
			200
		);
	}

	/**
	 * Extracts tasks from pasted notes for the add-ticket modal (no ticket yet).
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function extract_task_text( WP_REST_Request $request ) {
		$json = $request->get_json_params();
		$task_text = is_array( $json ) && isset( $json['task_text'] )
			? sanitize_textarea_field( (string) $json['task_text'] )
			: '';
		$title     = is_array( $json ) && isset( $json['ticket_title'] )
			? sanitize_text_field( (string) $json['ticket_title'] )
			: '';
		$target_id = is_array( $json ) && isset( $json['target_id'] )
			? absint( $json['target_id'] )
			: 0;

		if ( '' === trim( $task_text ) ) {
			return new WP_Error( 'notesync_empty_tasks', __( 'Paste notes or tasks to extract.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 400 ) );
		}

		$extracted = notesync()->processor->extract_tasks_for_context(
			$task_text,
			$title,
			$target_id > 0 ? $target_id : null
		);

		if ( is_wp_error( $extracted ) ) {
			return $extracted;
		}

		if ( $target_id > 0 ) {
			$extracted = NoteSync_WooCommerce_Integration::enrich_tasks( $extracted, $target_id );
		}

		return new WP_REST_Response(
			array(
				'tasks' => $this->format_preview_tasks( $extracted ),
				'total' => count( $extracted ),
			),
			200
		);
	}

	/**
	 * @deprecated 1.x Use extract_task_text().
	 * @return WP_REST_Response|WP_Error
	 */
	public function organize_task_text( WP_REST_Request $request ) {
		return $this->extract_task_text( $request );
	}

	/**
	 * @return WP_REST_Response
	 */
	public function get_board_targets( WP_REST_Request $request ) {
		$search = trim( (string) $request->get_param( 'search' ) );
		$groups = '' !== $search
			? NoteSync_Target_Assigner::search_targets( $search )
			: NoteSync_Target_Assigner::browse_targets();

		return rest_ensure_response(
			array(
				'groups' => $groups,
			)
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function preview_auto_tickets( WP_REST_Request $request ) {
		$json    = $request->get_json_params();
		$content = is_array( $json ) && isset( $json['content'] )
			? sanitize_textarea_field( (string) $json['content'] )
			: '';

		if ( '' === trim( $content ) ) {
			return new WP_Error( 'notesync_empty_note', __( 'Paste meeting notes to generate tickets.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 400 ) );
		}

		$ai_ready = notesync()->ai->require_ready();

		if ( is_wp_error( $ai_ready ) ) {
			return $ai_ready;
		}

		$payload = array(
			'title'        => '',
			'summary'      => $content,
			'folder'       => '',
			'source_link' => '',
		);

		$result = notesync()->processor->process_into_tickets( 0, $payload );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response(
			array(
				'note_content' => $content,
				'tickets'      => $this->format_preview_tickets( $payload, $result ),
			),
			200
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function confirm_auto_tickets( WP_REST_Request $request ) {
		$json = $request->get_json_params();

		if ( ! is_array( $json ) ) {
			return new WP_Error( 'notesync_invalid_payload', __( 'Missing confirmation payload.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 400 ) );
		}

		$content     = isset( $json['note_content'] ) ? sanitize_textarea_field( (string) $json['note_content'] ) : '';
		$title       = isset( $json['note_title'] ) ? sanitize_text_field( (string) $json['note_title'] ) : '';
		$column_id   = isset( $json['column_id'] ) ? sanitize_key( (string) $json['column_id'] ) : '';
		$resolutions = isset( $json['resolutions'] ) && is_array( $json['resolutions'] ) ? $json['resolutions'] : array();

		if ( empty( $resolutions ) ) {
			return new WP_Error( 'notesync_no_resolutions', __( 'Select at least one ticket to add.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 400 ) );
		}

		$payload = array(
			'title'        => $title,
			'summary'      => $content,
			'folder'       => '',
			'source_link' => '',
		);

		$ticket_ids = notesync()->post_type->create_tickets_from_resolutions(
			$payload,
			$resolutions,
			'' !== $column_id ? $column_id : null
		);

		if ( is_wp_error( $ticket_ids ) ) {
			return $ticket_ids;
		}

		return new WP_REST_Response(
			array(
				'ticket_ids' => $ticket_ids,
				'count'      => count( $ticket_ids ),
			),
			201
		);
	}

	/**
	 * @param array<string, mixed> $base_payload Note payload.
	 * @param array<string, mixed> $split_result Processor output.
	 * @return list<array<string, mixed>>
	 */
	private function format_preview_tickets( array $base_payload, array $split_result ): array {
		$resolutions  = $split_result['resolutions'] ?? array();
		$source_title = isset( $base_payload['title'] ) ? trim( (string) $base_payload['title'] ) : '';
		$tickets      = array();

		foreach ( $resolutions as $index => $resolution ) {
			if ( ! is_array( $resolution ) || empty( $resolution['tasks'] ) ) {
				continue;
			}

			$target_label = trim( (string) ( $resolution['target_label'] ?? '' ) );
			$target_id    = isset( $resolution['target_id'] ) ? (int) $resolution['target_id'] : 0;
			$target_title = $target_id > 0 ? get_the_title( $target_id ) : '';
			$title        = NoteSync_Post_Type::resolution_ticket_title( $resolution, $source_title );

			$preview_tasks = $this->format_preview_tasks( $resolution['tasks'] );

			$tickets[] = array(
				'preview_id'   => (string) $index,
				'title'        => $title,
				'target_label' => $target_label,
				'target_title' => $target_title,
				'target_id'    => $target_id > 0 ? $target_id : null,
				'task_count'   => count( $preview_tasks ),
				'tasks'        => $preview_tasks,
				'resolution'   => $resolution,
			);
		}

		return $tickets;
	}

	/**
	 * @param list<array<string, mixed>> $tasks Raw or normalized tasks.
	 * @return list<array{intent: string, value: string, selector: string, type: string}>
	 */
	private function format_preview_tasks( array $tasks ): array {
		$preview_tasks = array();

		foreach ( $tasks as $task ) {
			if ( ! is_array( $task ) ) {
				continue;
			}

			$formatted = $this->format_preview_task( $task );

			if ( null !== $formatted ) {
				$preview_tasks[] = $formatted;
			}
		}

		return $preview_tasks;
	}

	/**
	 * @param array<string, mixed> $task Task payload.
	 * @return array{intent: string, value: string, selector: string, type: string}|null
	 */
	private function format_preview_task( array $task ): ?array {
		$intent = trim( (string) ( $task['intent'] ?? '' ) );

		if ( '' === $intent ) {
			return null;
		}

		return array(
			'intent'   => $intent,
			'value'    => trim( (string) ( $task['value'] ?? '' ) ),
			'selector' => trim( (string) ( $task['selector'] ?? '' ) ),
			'type'     => sanitize_key( (string) ( $task['type'] ?? 'text' ) ),
		);
	}

	/**
	 * @param list<mixed> $tasks_raw Client task payloads.
	 * @return list<array<string, mixed>>
	 */
	private function sanitize_client_tasks( array $tasks_raw, ?int $target_id = null ): array {
		$tasks = array();

		foreach ( $tasks_raw as $task ) {
			if ( is_string( $task ) ) {
				$intent = trim( $task );

				if ( '' === $intent ) {
					continue;
				}

				$tasks[] = array(
					'intent'    => sanitize_text_field( $intent ),
					'target_id' => $target_id,
					'action'    => 'update',
					'type'      => 'text',
					'value'     => sanitize_textarea_field( $intent ),
					'selector'  => '',
					'field'     => '',
					'completed' => false,
				);
				continue;
			}

			if ( ! is_array( $task ) ) {
				continue;
			}

			$intent = trim( (string) ( $task['intent'] ?? '' ) );

			if ( '' === $intent ) {
				continue;
			}

			$tasks[] = array(
				'intent'    => sanitize_text_field( $intent ),
				'target_id' => $target_id,
				'action'    => sanitize_text_field( (string) ( $task['action'] ?? 'update' ) ),
				'type'      => sanitize_key( (string) ( $task['type'] ?? 'text' ) ),
				'value'     => sanitize_textarea_field( (string) ( $task['value'] ?? '' ) ),
				'selector'  => sanitize_text_field( (string) ( $task['selector'] ?? '' ) ),
				'field'     => sanitize_key( (string) ( $task['field'] ?? '' ) ),
				'completed' => ! empty( $task['completed'] ),
			);
		}

		return $tasks;
	}

	/**
	 * @param WP_Post              $ticket    Ticket post.
	 * @param list<mixed>          $tasks_raw Confirmed task payloads.
	 * @return WP_REST_Response|WP_Error
	 */
	private function apply_extracted_ticket_tasks( WP_Post $ticket, array $tasks_raw ) {
		$ticket_id = (int) $ticket->ID;
		$target_id = (int) get_post_meta( $ticket_id, NoteSync_Post_Type::META_TARGET_ID, true );
		$incoming  = $this->sanitize_client_tasks( $tasks_raw, $target_id > 0 ? $target_id : null );

		if ( empty( $incoming ) ) {
			return new WP_Error( 'notesync_empty_tasks', __( 'Add at least one task to confirm.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 400 ) );
		}

		$existing_tasks = notesync()->post_type->get_tasks( $ticket_id, true );
		$merged         = array_merge( $existing_tasks, $incoming );

		if ( $target_id > 0 ) {
			$merged = NoteSync_WooCommerce_Integration::enrich_tasks( $merged, $target_id );
		}

		notesync()->post_type->save_tasks( $ticket_id, $merged );
		update_post_meta( $ticket_id, NoteSync_Post_Type::META_STATUS, NoteSync_Post_Type::STATUS_READY );
		notesync()->post_type->sync_task_completion_status( $ticket_id, $merged );

		return new WP_REST_Response( NoteSync_HUD::format_hud_context( $ticket, $merged ), 200 );
	}

	private function default_note_title( string $content ): string {
		$line = strtok( $content, "\n" );

		if ( ! is_string( $line ) ) {
			return __( 'Meeting notes', 'notesync-ai-notes-to-tasks' );
		}

		$line = trim( preg_replace( '/^(?:#+\s*|[-*•]\s*)/', '', trim( $line ) ) ?? '' );

		if ( '' === $line ) {
			return __( 'Meeting notes', 'notesync-ai-notes-to-tasks' );
		}

		return sanitize_text_field( wp_trim_words( $line, 12, '' ) );
	}

	private function get_string_param( WP_REST_Request $request, string $key ): string {
		$json = $request->get_json_params();

		if ( is_array( $json ) && isset( $json[ $key ] ) ) {
			return sanitize_text_field( (string) $json[ $key ] );
		}

		return sanitize_text_field( (string) $request->get_param( $key ) );
	}

	private function get_column_id_param( WP_REST_Request $request ): string {
		return sanitize_key( $this->get_string_param( $request, 'column_id' ) );
	}

	private function get_int_param( WP_REST_Request $request, string $key ): ?int {
		$json = $request->get_json_params();

		if ( is_array( $json ) && array_key_exists( $key, $json ) ) {
			return absint( $json[ $key ] );
		}

		if ( null !== $request->get_param( $key ) ) {
			return absint( $request->get_param( $key ) );
		}

		return null;
	}
}
