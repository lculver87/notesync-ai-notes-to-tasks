<?php
/**
 * REST endpoints for the NoteSync inbox.
 *
 * @package NoteSync
 */

defined( 'ABSPATH' ) || exit;

/**
 * Serves target assignment and search for inbox tickets.
 */
class NoteSync_Inbox_REST {

	/**
	 * Registers REST routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			NoteSync_REST_API::NAMESPACE,
			'/tickets/(?P<ticket_id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_ticket' ),
				'permission_callback' => array( $this, 'can_manage_ticket' ),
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
			'/tickets/(?P<ticket_id>\d+)/description',
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'update_description' ),
				'permission_callback' => array( $this, 'can_manage_ticket' ),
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
			'/tickets/(?P<ticket_id>\d+)/targets',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_targets' ),
				'permission_callback' => array( $this, 'can_manage_ticket' ),
				'args'                => array(
					'ticket_id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'search'    => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			NoteSync_REST_API::NAMESPACE,
			'/tickets/(?P<ticket_id>\d+)/target',
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'update_target' ),
				'permission_callback' => array( $this, 'can_manage_ticket' ),
				'args'                => array(
					'ticket_id'  => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'target_id'  => array(
						'type'              => 'integer',
						'required'          => false,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * @return bool|WP_Error
	 */
	public function can_manage_ticket( WP_REST_Request $request ) {
		$ticket_id = (int) $request->get_param( 'ticket_id' );

		if ( $ticket_id <= 0 ) {
			return new WP_Error( 'notesync_invalid_ticket', __( 'Invalid ticket.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 400 ) );
		}

		if ( ! current_user_can( 'edit_post', $ticket_id ) ) {
			return new WP_Error( 'notesync_forbidden', __( 'You cannot edit this ticket.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_ticket( WP_REST_Request $request ) {
		$ticket_id = (int) $request->get_param( 'ticket_id' );
		$ticket    = get_post( $ticket_id );

		if ( ! $ticket instanceof WP_Post || NoteSync_Post_Type::POST_TYPE !== $ticket->post_type ) {
			return new WP_Error( 'notesync_invalid_ticket', __( 'Ticket not found.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 404 ) );
		}

		return rest_ensure_response( NoteSync_HUD::format_ticket_detail( $ticket ) );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_description( WP_REST_Request $request ) {
		$ticket_id = (int) $request->get_param( 'ticket_id' );
		$ticket    = get_post( $ticket_id );

		if ( ! $ticket instanceof WP_Post || NoteSync_Post_Type::POST_TYPE !== $ticket->post_type ) {
			return new WP_Error( 'notesync_invalid_ticket', __( 'Ticket not found.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 404 ) );
		}

		$json        = $request->get_json_params();
		$description = is_array( $json ) && isset( $json['description'] )
			? (string) $json['description']
			: (string) $request->get_param( 'description' );

		notesync()->post_type->save_description( $ticket_id, $description );

		return rest_ensure_response(
			array(
				'description' => notesync()->post_type->get_description( $ticket_id ),
			)
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_targets( WP_REST_Request $request ) {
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
	public function update_target( WP_REST_Request $request ) {
		$ticket_id = (int) $request->get_param( 'ticket_id' );
		$target_id = $this->get_target_id_param( $request );

		if ( null === $target_id ) {
			return new WP_Error( 'notesync_missing_target', __( 'Missing target_id.', 'notesync-ai-notes-to-tasks' ), array( 'status' => 400 ) );
		}

		$result = NoteSync_Target_Assigner::assign_ticket_target( $ticket_id, $target_id );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $result );
	}

	private function get_target_id_param( WP_REST_Request $request ): ?int {
		$json = $request->get_json_params();

		if ( is_array( $json ) && array_key_exists( 'target_id', $json ) ) {
			return absint( $json['target_id'] );
		}

		if ( null !== $request->get_param( 'target_id' ) ) {
			return absint( $request->get_param( 'target_id' ) );
		}

		return null;
	}
}
