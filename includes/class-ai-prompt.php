<?php
/**
 * Shared WordPress AI Client helpers for NoteSync.
 *
 * @package NoteSync
 */

defined( 'ABSPATH' ) || exit;

/**
 * Configures AI prompts and parses structured responses.
 */
class NoteSync_AI_Prompt {

	/**
	 * Returns a prompt builder bound to the active NoteSync provider.
	 */
	public static function builder(): WP_AI_Client_Prompt_Builder {
		$builder = wp_ai_client_prompt();

		$provider_id = notesync()->ai->get_active_provider_id();

		if ( is_string( $provider_id ) && '' !== $provider_id ) {
			$builder = $builder->using_provider( $provider_id );
		}

		return $builder;
	}

	/**
	 * Decodes AI JSON output, stripping optional markdown fences.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public static function decode_json( string $response ) {
		$response = trim( $response );

		if ( '' === $response ) {
			return new WP_Error( 'notesync_empty_ai_response', __( 'AI returned an empty response.', 'notesync-ai-notes-to-tasks' ) );
		}

		if ( preg_match( '/```(?:json)?\s*([\s\S]*?)```/i', $response, $matches ) ) {
			$response = trim( $matches[1] );
		}

		$decoded = json_decode( $response, true );

		if ( ! is_array( $decoded ) ) {
			return new WP_Error(
				'notesync_invalid_ai_response',
				__( 'AI returned a response that could not be parsed as JSON.', 'notesync-ai-notes-to-tasks' ),
				array(
					'raw' => substr( $response, 0, 500 ),
				)
			);
		}

		return $decoded;
	}

	/**
	 * Converts schema target_id values to nullable integers (0 means none).
	 */
	public static function normalize_target_id( mixed $target_id ): ?int {
		if ( null === $target_id || '' === $target_id ) {
			return null;
		}

		$target_id = (int) $target_id;

		return $target_id > 0 ? $target_id : null;
	}

	/**
	 * JSON schema fragment for a single task (OpenAI strict-mode compatible).
	 *
	 * @return array<string, mixed>
	 */
	public static function task_item_schema(): array {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'intent'    => array( 'type' => 'string' ),
				'target_id' => array( 'type' => 'integer' ),
				'action'    => array( 'type' => 'string' ),
				'type'      => array(
					'type' => 'string',
					'enum' => array( 'text', 'layout', 'price', 'acf' ),
				),
				'value'     => array( 'type' => 'string' ),
				'selector'  => array( 'type' => 'string' ),
				'completed' => array( 'type' => 'boolean' ),
			),
			'required'             => array( 'intent', 'target_id', 'action', 'type', 'value', 'selector', 'completed' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Task shape returned by LLM extraction (no post ID — resolved afterward in PHP).
	 *
	 * @return array<string, mixed>
	 */
	public static function extracted_task_schema(): array {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'intent'    => array( 'type' => 'string' ),
				'action'    => array( 'type' => 'string' ),
				'type'      => array(
					'type' => 'string',
					'enum' => array( 'text', 'layout', 'price', 'acf' ),
				),
				'value'     => array( 'type' => 'string' ),
				'selector'  => array( 'type' => 'string' ),
				'completed' => array( 'type' => 'boolean' ),
			),
			'required'             => array( 'intent', 'action', 'type', 'value', 'selector', 'completed' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Schema for LLM-first extraction: inferred post titles plus tasks per target.
	 *
	 * @return array<string, mixed>
	 */
	public static function targets_with_tasks_schema(): array {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'targets' => array(
					'type'  => 'array',
					'items' => array(
						'type'                 => 'object',
						'properties'           => array(
							'post_title'   => array( 'type' => 'string' ),
							'ticket_title' => array( 'type' => 'string' ),
							'scope_text'   => array( 'type' => 'string' ),
							'tasks'        => array(
								'type'  => 'array',
								'items' => self::extracted_task_schema(),
							),
						),
						'required'             => array( 'post_title', 'ticket_title', 'scope_text', 'tasks' ),
						'additionalProperties' => false,
					),
				),
			),
			'required'             => array( 'targets' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Schema for organizing a pasted task list into structured tasks.
	 *
	 * @return array<string, mixed>
	 */
	public static function organized_tasks_schema(): array {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'tasks' => array(
					'type'  => 'array',
					'items' => self::extracted_task_schema(),
				),
			),
			'required'             => array( 'tasks' ),
			'additionalProperties' => false,
		);
	}
}
