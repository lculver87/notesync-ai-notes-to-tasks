<?php
/**
 * Parses inbound note payloads for ticket processing.
 *
 * @package NoteSync
 */

defined( 'ABSPATH' ) || exit;

/**
 * Normalizes note content from stored ticket data.
 */
class NoteSync_Webhook_Payload {

	/**
	 * Rebuilds note payload for a ticket from stored meta and post content.
	 *
	 * @param int  $ticket_id       Ticket post ID.
	 * @param bool $prefer_raw_body Unused legacy flag; kept for call-site compatibility.
	 * @return array{title: string, summary: string, folder: string}
	 */
	public static function payload_for_ticket( int $ticket_id, bool $prefer_raw_body = false ): array {
		unset( $prefer_raw_body );

		$title   = (string) get_post_meta( $ticket_id, NoteSync_Post_Type::META_SOURCE_TITLE, true );
		$summary = (string) get_post_meta( $ticket_id, NoteSync_Post_Type::META_RAW_MARKDOWN, true );
		$folder  = (string) get_post_meta( $ticket_id, NoteSync_Post_Type::META_SOURCE_FOLDER, true );
		$post    = get_post( $ticket_id );

		if ( '' === trim( $title ) && $post instanceof WP_Post ) {
			$title = $post->post_title;
		}

		if ( '' === trim( $summary ) && $post instanceof WP_Post ) {
			$summary = $post->post_content;
		}

		return array(
			'title'   => $title,
			'summary' => NoteSync_Note_Parser::normalize_inbound_text( $summary ),
			'folder'  => $folder,
		);
	}

	/**
	 * Parses a raw HTTP body string into note fields.
	 *
	 * @param string $raw_body Raw request body.
	 * @return array<string, string>
	 */
	public static function parse_raw_body( string $raw_body ): array {
		$decoded = json_decode( $raw_body, true );

		if ( is_array( $decoded ) ) {
			return self::normalize_fields( $decoded );
		}

		parse_str( $raw_body, $parsed );

		if ( is_array( $parsed ) && ! empty( $parsed ) ) {
			return self::normalize_fields( $parsed );
		}

		return array();
	}

	/**
	 * @param array<string, mixed> $fields Raw field map.
	 * @return array<string, string>
	 */
	private static function normalize_fields( array $fields ): array {
		$normalized = array();

		foreach ( $fields as $key => $value ) {
			if ( ! is_string( $key ) ) {
				continue;
			}

			if ( is_scalar( $value ) || null === $value ) {
				$normalized[ strtolower( $key ) ] = sanitize_textarea_field( (string) $value );
			}
		}

		return $normalized;
	}

	/**
	 * Picks the best available note text from parsed webhook fields.
	 *
	 * @param array<string, string> $fields Parsed fields.
	 */
	public static function best_content( array $fields ): string {
		foreach ( array( 'markdown', 'summary', 'transcript', 'enhancednotes', 'content', 'body', 'text' ) as $key ) {
			if ( ! empty( $fields[ $key ] ) ) {
				return $fields[ $key ];
			}
		}

		return '';
	}
}
