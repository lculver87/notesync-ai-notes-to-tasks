<?php
/**
 * Stores raw LLM request/response data per ticket for debugging.
 *
 * @package NoteSync
 */

defined( 'ABSPATH' ) || exit;

/**
 * Persists AI exchange records on NoteSync tickets.
 */
class NoteSync_AI_Capture {

	public const META_CAPTURE = '_notesync_ai_capture';

	/**
	 * @var list<array<string, mixed>>
	 */
	private static array $pending_steps = array();

	/**
	 * @var int
	 */
	private static int $pending_ticket_id = 0;

	/**
	 * @var string
	 */
	private static string $pending_path = '';

	/**
	 * Begins a capture session for a ticket processing run.
	 */
	public static function begin( int $ticket_id ): void {
		self::$pending_ticket_id = max( 0, $ticket_id );
		self::$pending_steps     = array();
		self::$pending_path      = '';
	}

	/**
	 * Records how the ticket was ultimately resolved.
	 */
	public static function set_resolution_path( string $path ): void {
		self::$pending_path = sanitize_key( $path );
	}

	/**
	 * Appends one AI exchange to the pending capture.
	 *
	 * @param string                               $step         Step identifier.
	 * @param string                               $prompt_text  User prompt sent to the model.
	 * @param string|WP_Error                      $raw_response Raw model output or transport error.
	 * @param array<string, mixed>|WP_Error|null   $decoded      Parsed JSON when available.
	 * @param array<string, mixed>                 $context      Extra debug context for this step.
	 */
	public static function record_step(
		string $step,
		string $prompt_text,
		string|WP_Error $raw_response,
		array|WP_Error|null $decoded = null,
		array $context = array()
	): void {
		if ( self::$pending_ticket_id <= 0 ) {
			return;
		}

		$entry = array(
			'step'       => sanitize_key( $step ),
			'at'         => gmdate( 'Y-m-d H:i:s' ) . ' UTC',
			'provider'   => (string) ( notesync()->ai->get_active_provider_id() ?? '' ),
			'prompt'     => $prompt_text,
			'prompt_len' => strlen( $prompt_text ),
		);

		if ( ! empty( $context ) ) {
			$entry['context'] = $context;
		}

		if ( is_wp_error( $raw_response ) ) {
			$entry['error'] = array(
				'code'    => $raw_response->get_error_code(),
				'message' => $raw_response->get_error_message(),
				'data'    => $raw_response->get_error_data(),
			);
		} else {
			$entry['raw_response']     = $raw_response;
			$entry['raw_response_len'] = strlen( $raw_response );
		}

		if ( is_wp_error( $decoded ) ) {
			$entry['decode_error'] = array(
				'code'    => $decoded->get_error_code(),
				'message' => $decoded->get_error_message(),
				'data'    => $decoded->get_error_data(),
			);
		} elseif ( is_array( $decoded ) ) {
			$entry['decoded'] = $decoded;
		}

		self::$pending_steps[] = $entry;
	}

	/**
	 * Records a non-AI resolution path (prose parser, fallback, etc.).
	 *
	 * @param array<string, mixed> $context Extra debug context.
	 */
	public static function record_non_ai( string $path, array $context = array() ): void {
		if ( self::$pending_ticket_id <= 0 ) {
			return;
		}

		self::$pending_path = sanitize_key( $path );

		self::$pending_steps[] = array_merge(
			array(
				'step' => sanitize_key( $path ),
				'at'   => gmdate( 'Y-m-d H:i:s' ) . ' UTC',
				'note' => __( 'Tasks were built without calling the LLM.', 'notesync-ai-notes-to-tasks' ),
			),
			$context
		);
	}

	/**
	 * Persists the pending capture on the ticket.
	 */
	public static function commit(): void {
		if ( self::$pending_ticket_id <= 0 ) {
			return;
		}

		$payload = array(
			'updated_at'      => gmdate( 'Y-m-d H:i:s' ) . ' UTC',
			'resolution_path' => self::$pending_path,
			'steps'           => self::$pending_steps,
		);

		$flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

		if ( defined( 'JSON_INVALID_UTF8_SUBSTITUTE' ) ) {
			$flags |= JSON_INVALID_UTF8_SUBSTITUTE;
		}

		$encoded = wp_json_encode( $payload, $flags );

		if ( is_string( $encoded ) && '' !== $encoded ) {
			update_post_meta( self::$pending_ticket_id, self::META_CAPTURE, $encoded );
		}

		self::begin( 0 );
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public static function get_for_ticket( int $ticket_id ): ?array {
		$stored = get_post_meta( $ticket_id, self::META_CAPTURE, true );

		if ( ! is_string( $stored ) || '' === $stored ) {
			return null;
		}

		$decoded = json_decode( $stored, true );

		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * @param array<string, mixed> $capture Stored capture data.
	 */
	public static function format_for_display( array $capture ): string {
		$flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

		if ( defined( 'JSON_INVALID_UTF8_SUBSTITUTE' ) ) {
			$flags |= JSON_INVALID_UTF8_SUBSTITUTE;
		}

		$json = wp_json_encode( $capture, $flags );

		return is_string( $json ) ? $json : '{}';
	}
}
