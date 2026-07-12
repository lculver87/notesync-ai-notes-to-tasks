<?php
/**
 * REST endpoints for the NoteSync HUD.
 *
 * @package NoteSync
 */

defined( 'ABSPATH' ) || exit;

/**
 * Serves ticket data and task updates to the editor HUD.
 */
class NoteSync_HUD_REST {

	/**
	 * Registers REST routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			NoteSync_REST_API::NAMESPACE,
			'/hud',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_hud_context' ),
				'permission_callback' => array( $this, 'can_use_hud' ),
				'args'                => array(
					'post_id'   => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'ticket_id' => array(
						'type'              => 'integer',
						'required'          => false,
						'sanitize_callback' => 'absint',
					),
					'origin_column_id' => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);

		register_rest_route(
			NoteSync_REST_API::NAMESPACE,
			'/hud/tickets/(?P<ticket_id>\d+)/next-in-column',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_next_ticket_in_column' ),
				'permission_callback' => array( $this, 'can_use_hud' ),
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
				),
			)
		);

		register_rest_route(
			NoteSync_REST_API::NAMESPACE,
			'/tickets/(?P<ticket_id>\d+)/tasks/(?P<task_index>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_task' ),
					'permission_callback' => array( $this, 'can_use_hud' ),
					'args'                => array(
						'ticket_id'  => array(
							'type'              => 'integer',
							'required'          => true,
							'sanitize_callback' => 'absint',
						),
						'task_index' => array(
							'type'              => 'integer',
							'required'          => true,
							'sanitize_callback' => 'absint',
						),
						'completed'  => array(
							'type'     => 'boolean',
							'required' => false,
						),
						'intent'     => array(
							'type'     => 'string',
							'required' => false,
						),
						'value'      => array(
							'type'     => 'string',
							'required' => false,
						),
						'post_id'    => array(
							'type'              => 'integer',
							'required'          => false,
							'sanitize_callback' => 'absint',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_task' ),
					'permission_callback' => array( $this, 'can_use_hud' ),
					'args'                => array(
						'ticket_id'  => array(
							'type'              => 'integer',
							'required'          => true,
							'sanitize_callback' => 'absint',
						),
						'task_index' => array(
							'type'              => 'integer',
							'required'          => true,
							'sanitize_callback' => 'absint',
						),
						'post_id'    => array(
							'type'              => 'integer',
							'required'          => false,
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		register_rest_route(
			NoteSync_REST_API::NAMESPACE,
			'/tickets/(?P<ticket_id>\d+)/tasks',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'add_task' ),
				'permission_callback' => array( $this, 'can_use_hud' ),
				'args'                => array(
					'ticket_id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'intent'    => array(
						'type'     => 'string',
						'required' => false,
					),
					'post_id'   => array(
						'type'              => 'integer',
						'required'          => false,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * Whether the current user may read or update HUD tasks for a ticket.
	 */
	public function can_update_ticket_tasks( int $ticket_id, int $post_id = 0 ): bool {
		if ( ! current_user_can( 'edit_post', $ticket_id ) ) {
			return false;
		}

		$target_id = (int) get_post_meta( $ticket_id, NoteSync_Post_Type::META_TARGET_ID, true );
		$screen_id = $post_id > 0 ? $post_id : $target_id;

		if ( $target_id > 0 && $post_id > 0 && $target_id !== $post_id ) {
			return false;
		}

		if ( $screen_id > 0 ) {
			return current_user_can( 'edit_post', $screen_id );
		}

		return true;
	}

	/**
	 * Reads the completed flag from the JSON body or request params.
	 */
	private function get_completed_param( WP_REST_Request $request ): ?bool {
		$json = $request->get_json_params();

		if ( is_array( $json ) && array_key_exists( 'completed', $json ) ) {
			return rest_sanitize_boolean( $json['completed'] );
		}

		$body = $request->get_body_params();

		if ( is_array( $body ) && array_key_exists( 'completed', $body ) ) {
			return rest_sanitize_boolean( $body['completed'] );
		}

		if ( $request->get_param( 'completed' ) !== null ) {
			return rest_sanitize_boolean( $request->get_param( 'completed' ) );
		}

		return null;
	}

	/**
	 * Reads a string task field from the JSON body or request params.
	 */
	private function get_task_text_param( WP_REST_Request $request, string $field ): ?string {
		$json = $request->get_json_params();

		if ( is_array( $json ) && array_key_exists( $field, $json ) ) {
			return (string) $json[ $field ];
		}

		$body = $request->get_body_params();

		if ( is_array( $body ) && array_key_exists( $field, $body ) ) {
			return (string) $body[ $field ];
		}

		if ( $request->get_param( $field ) !== null ) {
			return (string) $request->get_param( $field );
		}

		return null;
	}

	/**
	 * Reads post_id from the JSON body or request params.
	 */
	private function get_post_id_param( WP_REST_Request $request ): int {
		$json = $request->get_json_params();

		if ( is_array( $json ) && isset( $json['post_id'] ) ) {
			return (int) $json['post_id'];
		}

		return (int) $request->get_param( 'post_id' );
	}

	/**
	 * Resolves the pinned origin column for HUD REST responses.
	 */
	private function resolve_origin_column_id( WP_REST_Request $request, int $ticket_id ): ?string {
		$origin_param = $request->get_param( 'origin_column_id' );

		if ( ! is_string( $origin_param ) || '' === sanitize_key( $origin_param ) ) {
			$json = $request->get_json_params();

			if ( is_array( $json ) && isset( $json['origin_column_id'] ) ) {
				$origin_param = (string) $json['origin_column_id'];
			}
		}

		if ( is_string( $origin_param ) && '' !== sanitize_key( $origin_param ) ) {
			return sanitize_key( $origin_param );
		}

		$requested = NoteSync_HUD::get_requested_origin_column_id();

		return '' !== $requested ? $requested : null;
	}

	/**
	 * @return bool
	 */
	public function can_use_hud(): bool {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Returns ticket + task payload for the HUD.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_hud_context( WP_REST_Request $request ) {
		$post_id   = (int) $request->get_param( 'post_id' );
		$ticket_id = (int) $request->get_param( 'ticket_id' );

		if ( $post_id <= 0 ) {
			return new WP_Error( 'notesync_invalid_post', __( 'A valid post ID is required.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 400 ) );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'notesync_forbidden', __( 'You cannot edit this post.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 403 ) );
		}

		$ticket = NoteSync_HUD::find_ticket( $post_id, $ticket_id );

		if ( ! $ticket instanceof WP_Post ) {
			return new WP_Error( 'notesync_ticket_not_found', __( 'No NoteSync ticket is linked to this screen.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 404 ) );
		}

		if ( ! current_user_can( 'edit_post', $ticket->ID ) ) {
			return new WP_Error( 'notesync_forbidden', __( 'You cannot view this ticket.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 403 ) );
		}

		return new WP_REST_Response(
			NoteSync_HUD::format_hud_context(
				$ticket,
				null,
				$this->resolve_origin_column_id( $request, (int) $ticket->ID )
			),
			200
		);
	}

	/**
	 * Returns the next navigable ticket in the same board column.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_next_ticket_in_column( WP_REST_Request $request ) {
		$ticket_id = (int) $request->get_param( 'ticket_id' );
		$ticket    = get_post( $ticket_id );

		if ( ! $ticket instanceof WP_Post || NoteSync_Post_Type::POST_TYPE !== $ticket->post_type ) {
			return new WP_Error( 'notesync_ticket_not_found', __( 'Ticket not found.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 404 ) );
		}

		if ( ! current_user_can( 'edit_post', $ticket_id ) ) {
			return new WP_Error( 'notesync_forbidden', __( 'You cannot view this ticket.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 403 ) );
		}

		$column_param = $request->get_param( 'column_id' );
		$origin       = is_string( $column_param ) && '' !== sanitize_key( $column_param )
			? sanitize_key( $column_param )
			: $this->resolve_origin_column_id( $request, $ticket_id );
		$advance      = NoteSync_Board::resolve_hud_advance( $ticket_id, $origin );

		return new WP_REST_Response(
			array(
				'next'                => $advance['next'],
				'all_complete'        => $advance['all_complete'],
				'remaining_in_column' => $advance['remaining_in_column'],
				'origin_column_id'    => $advance['origin_column_id'],
				'board_url'           => admin_url( 'admin.php?page=notesync-inbox' ),
			),
			200
		);
	}

	/**
	 * Updates a single task completion state.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_task( WP_REST_Request $request ) {
		$ticket_id  = (int) $request->get_param( 'ticket_id' );
		$task_index = (int) $request->get_param( 'task_index' );
		$completed  = $this->get_completed_param( $request );
		$intent     = $this->get_task_text_param( $request, 'intent' );
		$value      = $this->get_task_text_param( $request, 'value' );
		$post_id    = $this->get_post_id_param( $request );

		$ticket = get_post( $ticket_id );

		if ( ! $ticket instanceof WP_Post || NoteSync_Post_Type::POST_TYPE !== $ticket->post_type ) {
			return new WP_Error( 'notesync_ticket_not_found', __( 'Ticket not found.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 404 ) );
		}

		if ( ! $this->can_update_ticket_tasks( $ticket_id, $post_id ) ) {
			return new WP_Error( 'notesync_forbidden', __( 'You cannot update tasks for this ticket.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 403 ) );
		}

		$tasks = notesync()->post_type->get_tasks( $ticket_id );

		if ( ! isset( $tasks[ $task_index ] ) || ! is_array( $tasks[ $task_index ] ) ) {
			return new WP_Error( 'notesync_task_not_found', __( 'Task not found.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 404 ) );
		}

		$changes = array();

		if ( null !== $completed ) {
			$changes['completed'] = $completed;
		}

		if ( null !== $intent ) {
			$changes['intent'] = $intent;
		}

		if ( null !== $value ) {
			$changes['value'] = $value;
		}

		if ( empty( $changes ) ) {
			return new WP_Error(
				'notesync_missing_fields',
				__( 'No task fields were provided to update.', 'notesync-ai-notes-to-tasks' ),
				array( 'status' => 400 )
			);
		}

		$tasks = notesync()->post_type->update_task( $ticket_id, $task_index, $changes );

		if ( is_wp_error( $tasks ) ) {
			return $tasks;
		}

		notesync()->post_type->sync_task_completion_status( $ticket_id, $tasks );

		return new WP_REST_Response(
			NoteSync_HUD::format_hud_context(
				$ticket,
				$tasks,
				$this->resolve_origin_column_id( $request, $ticket_id )
			),
			200
		);
	}

	/**
	 * Adds a manual task to a ticket checklist.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function add_task( WP_REST_Request $request ) {
		$ticket_id = (int) $request->get_param( 'ticket_id' );
		$post_id   = $this->get_post_id_param( $request );
		$json      = $request->get_json_params();
		$intent    = is_array( $json ) && isset( $json['intent'] )
			? sanitize_text_field( (string) $json['intent'] )
			: sanitize_text_field( (string) $request->get_param( 'intent' ) );

		$ticket = get_post( $ticket_id );

		if ( ! $ticket instanceof WP_Post || NoteSync_Post_Type::POST_TYPE !== $ticket->post_type ) {
			return new WP_Error( 'notesync_ticket_not_found', __( 'Ticket not found.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 404 ) );
		}

		if ( ! $this->can_update_ticket_tasks( $ticket_id, $post_id ) ) {
			return new WP_Error( 'notesync_forbidden', __( 'You cannot update tasks for this ticket.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 403 ) );
		}

		if ( '' === trim( $intent ) ) {
			return new WP_Error( 'notesync_missing_intent', __( 'Task description is required.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 400 ) );
		}

		$tasks = notesync()->post_type->add_task( $ticket_id, $intent );
		notesync()->post_type->sync_task_completion_status( $ticket_id, $tasks );

		return new WP_REST_Response(
			NoteSync_HUD::format_hud_context(
				$ticket,
				$tasks,
				$this->resolve_origin_column_id( $request, $ticket_id )
			),
			200
		);
	}

	/**
	 * Removes a task from a ticket checklist.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_task( WP_REST_Request $request ) {
		$ticket_id  = (int) $request->get_param( 'ticket_id' );
		$task_index = (int) $request->get_param( 'task_index' );
		$post_id    = $this->get_post_id_param( $request );

		$ticket = get_post( $ticket_id );

		if ( ! $ticket instanceof WP_Post || NoteSync_Post_Type::POST_TYPE !== $ticket->post_type ) {
			return new WP_Error( 'notesync_ticket_not_found', __( 'Ticket not found.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 404 ) );
		}

		if ( ! $this->can_update_ticket_tasks( $ticket_id, $post_id ) ) {
			return new WP_Error( 'notesync_forbidden', __( 'You cannot update tasks for this ticket.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 403 ) );
		}

		$tasks = notesync()->post_type->remove_task( $ticket_id, $task_index );

		if ( is_wp_error( $tasks ) ) {
			return $tasks;
		}

		return new WP_REST_Response(
			NoteSync_HUD::format_hud_context(
				$ticket,
				$tasks,
				$this->resolve_origin_column_id( $request, $ticket_id )
			),
			200
		);
	}
}
