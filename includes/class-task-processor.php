<?php
/**
 * LLM-first note parsing: infer post titles and tasks, then match posts in WordPress.
 *
 * @package NoteSync
 */

defined( 'ABSPATH' ) || exit;

/**
 * Converts note markdown into structured NoteSync tasks.
 */
class NoteSync_Task_Processor {

	/**
	 * Runs entity extraction, database verification, and task assembly.
	 *
	 * @param int                  $ticket_id Ticket post ID.
	 * @param array<string, mixed> $payload   Normalized webhook payload.
	 * @return array{target_id: int|null, tasks: list<array<string, mixed>>}|WP_Error
	 */
	public function process_ticket( int $ticket_id, array $payload ) {
		$result = $this->process_into_tickets( $ticket_id, $payload );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$resolutions = $result['resolutions'] ?? array();

		if ( empty( $resolutions ) ) {
			return new WP_Error( 'notesync_no_tasks', __( 'Could not extract tasks from the note.', 'notesync-ai-notes-to-tasks' ) );
		}

		return $resolutions[0];
	}

	/**
	 * Splits a note into one or more target-scoped resolutions (multi-page notes → multiple tickets).
	 *
	 * @param int                  $ticket_id Primary ticket post ID.
	 * @param array<string, mixed> $payload   Normalized webhook payload.
	 * @return array{resolutions: list<array{target_label: string, target_id: int|null, tasks: list<array<string, mixed>>, scope_text: string}>, path: string}|WP_Error
	 */
	public function process_into_tickets( int $ticket_id, array $payload ) {
		NoteSync_AI_Capture::begin( $ticket_id );

		$result = $this->process_into_tickets_body( $ticket_id, $payload );

		NoteSync_AI_Capture::commit();

		return $result;
	}

	/**
	 * @param int                  $ticket_id Ticket post ID.
	 * @param array<string, mixed> $payload   Normalized webhook payload.
	 * @return array{resolutions: list<array{target_label: string, target_id: int|null, tasks: list<array<string, mixed>>, scope_text: string}>, path: string}|WP_Error
	 */
	private function process_into_tickets_body( int $ticket_id, array $payload ) {
		$ai_ready = notesync()->ai->require_ready();
		if ( is_wp_error( $ai_ready ) ) {
			NoteSync_AI_Capture::set_resolution_path( 'error' );
			NoteSync_AI_Capture::record_non_ai(
				'ai_not_configured',
				array(
					'error_code'    => $ai_ready->get_error_code(),
					'error_message' => $ai_ready->get_error_message(),
				)
			);

			return $ai_ready;
		}

		$markdown = isset( $payload['summary'] ) ? (string) $payload['summary'] : '';

		if ( '' === trim( $markdown ) ) {
			NoteSync_AI_Capture::set_resolution_path( 'error' );

			return new WP_Error( 'notesync_empty_markdown', __( 'Ticket has no markdown to process.', 'notesync-ai-notes-to-tasks' ) );
		}

		$work_content = NoteSync_Note_Parser::normalize_inbound_text( trim( $markdown ) );
		$note_title   = isset( $payload['title'] ) ? trim( (string) $payload['title'] ) : '';
		$folder_label = isset( $payload['folder'] ) ? trim( (string) $payload['folder'] ) : '';

		if ( NoteSync_Note_Parser::looks_like_reference_only( $work_content ) ) {
			NoteSync_AI_Capture::set_resolution_path( 'error' );

			return new WP_Error(
				'notesync_reference_only_payload',
				__( 'The stored note content looks like a reference ID, not the meeting note. Paste the full note text on the ticket and retry.', 'notesync-ai-notes-to-tasks' )
			);
		}

		$extracted = $this->extract_targets_with_tasks( $work_content, $note_title, $folder_label );

		if ( is_wp_error( $extracted ) ) {
			NoteSync_AI_Capture::set_resolution_path( 'error' );

			return $extracted;
		}

		$resolutions = array();

		foreach ( $extracted as $target ) {
			if ( ! is_array( $target ) ) {
				continue;
			}

			$resolution = $this->finalize_extracted_target( $target, $work_content );

			if ( is_wp_error( $resolution ) ) {
				NoteSync_AI_Capture::set_resolution_path( 'error' );

				return $resolution;
			}

			if ( ! empty( $resolution['tasks'] ) ) {
				$resolutions[] = $resolution;
			}
		}

		$used_fallback = false;

		if ( empty( $resolutions ) ) {
			$fallback = $this->build_fallback_tasks( $work_content, array(), $note_title );

			if ( empty( $fallback['tasks'] ) ) {
				NoteSync_AI_Capture::set_resolution_path( 'error' );

				return new WP_Error(
					'notesync_no_tasks',
					__( 'Could not extract tasks from the note. Try adding clearer page names or bullet points, then click Retry AI.', 'notesync-ai-notes-to-tasks' )
				);
			}

			$used_fallback = true;
			$target_label  = $this->guess_target_label( $work_content, $note_title, $fallback['target_id'] ?? null );
			$resolutions[] = array_merge(
				$fallback,
				array(
					'title'        => $this->fallback_ticket_title( $target_label, $fallback['tasks'] ),
					'target_label' => $target_label,
					'scope_text'   => $work_content,
				)
			);
		}

		$path = $used_fallback ? 'fallback' : ( count( $resolutions ) > 1 ? 'multi_target' : 'ai' );
		NoteSync_AI_Capture::set_resolution_path( $path );

		if ( $used_fallback ) {
			NoteSync_AI_Capture::record_non_ai(
				'fallback',
				array(
					'task_count' => count( $resolutions[0]['tasks'] ?? array() ),
					'target_id'  => $resolutions[0]['target_id'] ?? null,
				)
			);
		} elseif ( count( $resolutions ) > 1 ) {
			NoteSync_AI_Capture::record_non_ai(
				'multi_target',
				array(
					'section_count' => count( $resolutions ),
					'sections'      => array_map(
						static function ( array $resolution ): array {
							return array(
								'post_title' => (string) ( $resolution['target_label'] ?? '' ),
								'target_id'  => $resolution['target_id'] ?? null,
								'task_count' => count( $resolution['tasks'] ?? array() ),
							);
						},
						$resolutions
					),
				)
			);
		}

		if ( 1 === count( $resolutions ) ) {
			do_action( 'notesync_ticket_processed', $ticket_id, $resolutions[0] );
		} else {
			do_action( 'notesync_tickets_processed', $ticket_id, $resolutions );
		}

		return array(
			'resolutions' => $resolutions,
			'path'        => $path,
		);
	}

	/**
	 * LLM-first: infer WordPress post/page/product titles and tasks from the full note.
	 *
	 * @return list<array{post_title: string, scope_text: string, tasks: list<array<string, mixed>>}>|WP_Error
	 */
	private function extract_targets_with_tasks( string $work_content, string $note_title = '', string $folder_label = '' ) {
		$context     = $this->build_note_context( $note_title, $folder_label );
		$user_prompt = "{$context}Read this meeting note and identify every WordPress page, post, or product that needs changes.\n\n" .
			"For each target return:\n" .
			"- post_title: the likely WordPress title (e.g. \"Home\", \"About Us\", \"Cyclone Electric Pump\")\n" .
			"- ticket_title: a short board-friendly ticket name for this work (e.g. \"Homepage banner refresh\", \"Update cyclone pump pricing\")\n" .
			"- scope_text: only the note text that applies to that target (preserve line breaks)\n" .
			"- tasks: one task per distinct change on that target\n\n" .
			"Task rules:\n" .
			"- intent = what to change (e.g. \"Update homepage banner text\")\n" .
			"- value = the exact new copy or value from the note (never a note ID or vague reference)\n" .
			"- type = text, layout, price, or acf as appropriate\n" .
			"- action = update unless clearly adding/removing content\n" .
			"- selector = empty string unless a specific CSS selector is obvious\n" .
			"- completed = false for every task\n\n" .
			"Group all bullets for the same page/product under one target. Use \"Home\" or \"Home page\" for homepage changes.\n\n" .
			"Note:\n{$work_content}";

		$response = NoteSync_AI_Prompt::builder()
			->using_system_instruction(
				'You are NoteSync. Infer which WordPress content each change belongs to from the note text alone. ' .
				'Output only valid JSON. Notes are pre-approved for development. ' .
				'Never invent post IDs — only human-readable post_title and ticket_title values, plus tasks.'
			)
			->with_text( $user_prompt )
			->as_json_response( NoteSync_AI_Prompt::targets_with_tasks_schema() )
			->generate_text();

		if ( is_wp_error( $response ) ) {
			NoteSync_AI_Capture::record_step( 'extract_targets_with_tasks', $user_prompt, $response );

			return $this->wrap_ai_error( $response, __( 'Failed while identifying pages and tasks in the note.', 'notesync-ai-notes-to-tasks' ) );
		}

		$decoded = NoteSync_AI_Prompt::decode_json( $response );

		NoteSync_AI_Capture::record_step( 'extract_targets_with_tasks', $user_prompt, $response, $decoded );

		if ( is_wp_error( $decoded ) || ! isset( $decoded['targets'] ) || ! is_array( $decoded['targets'] ) ) {
			return new WP_Error( 'notesync_invalid_ai_response', __( 'AI returned an invalid targets payload.', 'notesync-ai-notes-to-tasks' ) );
		}

		$targets = array();

		foreach ( $decoded['targets'] as $target ) {
			if ( ! is_array( $target ) ) {
				continue;
			}

			$post_title   = sanitize_text_field( (string) ( $target['post_title'] ?? '' ) );
			$ticket_title = sanitize_text_field( (string) ( $target['ticket_title'] ?? '' ) );
			$scope_text   = sanitize_textarea_field( (string) ( $target['scope_text'] ?? '' ) );
			$tasks        = isset( $target['tasks'] ) && is_array( $target['tasks'] ) ? $target['tasks'] : array();

			if ( '' === $post_title || empty( $tasks ) ) {
				continue;
			}

			$targets[] = array(
				'post_title'   => $post_title,
				'ticket_title' => $ticket_title,
				'scope_text'   => $scope_text,
				'tasks'        => $tasks,
			);
		}

		return $targets;
	}

	/**
	 * Maps LLM-inferred post title to a WordPress post, then normalizes tasks.
	 *
	 * @param array{post_title: string, scope_text: string, tasks: list<array<string, mixed>>} $target LLM target row.
	 * @return array{target_label: string, target_id: int|null, tasks: list<array<string, mixed>>, scope_text: string}|WP_Error
	 */
	private function finalize_extracted_target( array $target, string $work_content ) {
		$post_title   = trim( (string) ( $target['post_title'] ?? '' ) );
		$ticket_title = trim( (string) ( $target['ticket_title'] ?? '' ) );
		$scope_text   = trim( (string) ( $target['scope_text'] ?? '' ) );
		$tasks        = isset( $target['tasks'] ) && is_array( $target['tasks'] ) ? $target['tasks'] : array();

		if ( '' === $post_title || empty( $tasks ) ) {
			return new WP_Error( 'notesync_empty_target', __( 'A target from the AI response is missing its title or tasks.', 'notesync-ai-notes-to-tasks' ) );
		}

		if ( '' === $scope_text ) {
			$scope_text = $this->scope_text_from_tasks( $tasks, $work_content );
		}

		if ( '' === $ticket_title ) {
			$ticket_title = $this->fallback_ticket_title( $post_title, $tasks );
		}

		$target_id = $this->resolve_post_title_to_target_id( $post_title, $scope_text );
		$tasks     = $this->normalize_llm_tasks( $tasks, $target_id );

		if ( empty( $tasks ) ) {
			return new WP_Error(
				'notesync_no_tasks',
				sprintf(
					/* translators: %s: inferred post title */
					__( 'Could not extract tasks for "%s".', 'notesync-ai-notes-to-tasks' ),
					$post_title
				)
			);
		}

		if ( null !== $target_id && $target_id > 0 ) {
			$tasks = NoteSync_WooCommerce_Integration::enrich_tasks( $tasks, $target_id );
		}

		return array(
			'title'        => sanitize_text_field( $ticket_title ),
			'target_label' => $post_title,
			'target_id'    => $target_id,
			'tasks'        => $tasks,
			'scope_text'   => $scope_text,
		);
	}

	/**
	 * Builds a readable ticket title when the model omits ticket_title.
	 *
	 * @param list<array<string, mixed>> $tasks Task checklist.
	 */
	private function fallback_ticket_title( string $target_label, array $tasks ): string {
		if ( '' !== trim( $target_label ) ) {
			return sprintf(
				/* translators: %s: WordPress page or product name */
				__( 'Updates to %s', 'notesync-ai-notes-to-tasks' ),
				$target_label
			);
		}

		foreach ( $tasks as $task ) {
			if ( ! is_array( $task ) ) {
				continue;
			}

			$intent = trim( (string) ( $task['intent'] ?? '' ) );

			if ( '' !== $intent ) {
				return sanitize_text_field( $intent );
			}
		}

		return __( 'Website updates', 'notesync-ai-notes-to-tasks' );
	}

	/**
	 * Matches an LLM-inferred title to a WordPress post (runs after extraction, not before).
	 */
	private function resolve_post_title_to_target_id( string $post_title, string $scope_text = '' ): ?int {
		$candidates = $this->search_candidates( array( $post_title ), $scope_text );
		$target_id  = $this->resolve_target_id( $post_title, $scope_text, $candidates );

		if ( null !== $target_id ) {
			return $target_id;
		}

		return $this->fuzzy_resolve_target_id( $post_title, $scope_text, $candidates );
	}

	/**
	 * @param list<array<string, mixed>> $tasks Raw tasks from the LLM.
	 * @return list<array<string, mixed>>
	 */
	private function normalize_llm_tasks( array $tasks, ?int $target_id ): array {
		$normalized = array();

		foreach ( $tasks as $task ) {
			if ( ! is_array( $task ) ) {
				continue;
			}

			$intent = trim( (string) ( $task['intent'] ?? '' ) );

			if ( '' === $intent ) {
				continue;
			}

			$normalized[] = array(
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

		return array_values( $normalized );
	}

	/**
	 * Builds scope text for a ticket when the model omits scope_text.
	 *
	 * @param list<array<string, mixed>> $tasks LLM tasks.
	 */
	private function scope_text_from_tasks( array $tasks, string $fallback ): string {
		$lines = array();

		foreach ( $tasks as $task ) {
			if ( ! is_array( $task ) ) {
				continue;
			}

			$intent = trim( (string) ( $task['intent'] ?? '' ) );
			$value  = trim( (string) ( $task['value'] ?? '' ) );

			if ( '' !== $intent && '' !== $value && $intent !== $value ) {
				$lines[] = $intent . ': ' . $value;
			} elseif ( '' !== $intent ) {
				$lines[] = $intent;
			}
		}

		return ! empty( $lines ) ? implode( "\n\n", $lines ) : $fallback;
	}

	/**
	 * Extracts tasks from pasted notes for a ticket that already has (or may have) an assigned target.
	 * Uses full task assembly when a WordPress post is assigned; otherwise a lighter extraction prompt.
	 *
	 * @return list<array<string, mixed>>|WP_Error
	 */
	public function extract_tasks_for_ticket( int $ticket_id, string $note_text ) {
		$ticket       = get_post( $ticket_id );
		$ticket_title = $ticket instanceof WP_Post ? get_the_title( $ticket ) : '';
		$target_id    = (int) get_post_meta( $ticket_id, NoteSync_Post_Type::META_TARGET_ID, true );

		return $this->extract_tasks_for_context(
			$note_text,
			$ticket_title,
			$target_id > 0 ? $target_id : null
		);
	}

	/**
	 * Extracts tasks from pasted notes for a draft ticket (add-ticket modal) or existing ticket.
	 *
	 * @return list<array<string, mixed>>|WP_Error
	 */
	public function extract_tasks_for_context( string $note_text, string $ticket_title = '', ?int $target_id = null ) {
		$note_text = NoteSync_Note_Parser::normalize_inbound_text( trim( $note_text ) );

		if ( '' === $note_text ) {
			return new WP_Error( 'notesync_empty_tasks', __( 'Paste notes or tasks to extract.', 'notesync-ai-notes-to-tasks' ) );
		}

		$ai_ready = notesync()->ai->require_ready();

		if ( is_wp_error( $ai_ready ) ) {
			return $ai_ready;
		}

		if ( null !== $target_id && $target_id > 0 ) {
			$target_post = get_post( $target_id );

			if ( $target_post instanceof WP_Post ) {
				$candidates = array(
					array(
						'id'        => $target_id,
						'title'     => get_the_title( $target_id ),
						'post_type' => $target_post->post_type,
					),
				);

				$result = $this->assemble_tasks(
					$note_text,
					$candidates,
					$ticket_title,
					'',
					get_the_title( $target_id ),
					$target_id
				);

				if ( is_wp_error( $result ) ) {
					return $result;
				}

				$tasks = $result['tasks'] ?? array();

				return is_array( $tasks ) ? $tasks : array();
			}
		}

		return $this->extract_tasks_from_notes( $note_text, $ticket_title, $target_id );
	}

	/**
	 * Extracts structured tasks from pasted notes when the target is known or unassigned.
	 *
	 * @return list<array<string, mixed>>|WP_Error
	 */
	private function extract_tasks_from_notes( string $note_text, string $ticket_title = '', ?int $target_id = null ) {
		$context = '';

		if ( '' !== trim( $ticket_title ) ) {
			$context .= "Ticket: {$ticket_title}\n\n";
		}

		if ( null !== $target_id && $target_id > 0 ) {
			$context .= 'Assigned WordPress content: ' . get_the_title( $target_id ) . " (post ID {$target_id})\n\n";
		}

		$user_prompt = "{$context}Extract actionable website tasks from these meeting notes or pasted text.\n\n" .
			"The WordPress page or product for this ticket is already known — do not split work across multiple targets or re-assign pages.\n" .
			'Return one task per distinct approved change (copy, layout, images, prices, links, etc.). ' .
			'Use intent, action, type, value, selector, completed=false. ' .
			"For copy changes, value must be the exact new text from the notes.\n\n" .
			"Notes:\n{$note_text}";

		$response = NoteSync_AI_Prompt::builder()
			->using_system_instruction(
				'You extract website development tasks from meeting notes. Output only valid JSON. ' .
				'Do not invent work beyond what the notes describe. Prefer creating tasks over returning an empty list.'
			)
			->with_text( $user_prompt )
			->as_json_response( NoteSync_AI_Prompt::organized_tasks_schema() )
			->generate_text();

		if ( is_wp_error( $response ) ) {
			return $this->wrap_ai_error( $response, __( 'Failed while extracting tasks from the notes.', 'notesync-ai-notes-to-tasks' ) );
		}

		$decoded = NoteSync_AI_Prompt::decode_json( $response );

		if ( is_wp_error( $decoded ) || ! isset( $decoded['tasks'] ) || ! is_array( $decoded['tasks'] ) ) {
			return new WP_Error( 'notesync_invalid_ai_response', __( 'AI returned an invalid task list.', 'notesync-ai-notes-to-tasks' ) );
		}

		$tasks = $this->normalize_llm_tasks( $decoded['tasks'], $target_id );

		if ( empty( $tasks ) ) {
			return new WP_Error( 'notesync_no_tasks', __( 'Could not extract any tasks from that text.', 'notesync-ai-notes-to-tasks' ) );
		}

		return $tasks;
	}

	/**
	 * Turns a pasted bullet list or rough task notes into structured tasks for one ticket.
	 *
	 * @return list<array<string, mixed>>|WP_Error
	 */
	public function organize_tasks_from_text( string $task_text, string $ticket_title = '' ) {
		$task_text = NoteSync_Note_Parser::normalize_inbound_text( trim( $task_text ) );

		if ( '' === $task_text ) {
			return new WP_Error( 'notesync_empty_tasks', __( 'Paste at least one task to organise.', 'notesync-ai-notes-to-tasks' ) );
		}

		$ai_ready = notesync()->ai->require_ready();

		if ( is_wp_error( $ai_ready ) ) {
			return $ai_ready;
		}

		$context = '' !== trim( $ticket_title )
			? "Ticket title: {$ticket_title}\n\n"
			: '';

		$user_prompt = "{$context}Organize this rough task list into a structured checklist for one WordPress page or product.\n\n" .
			"Return one task per distinct change. Use the same task rules as NoteSync (intent, action, type, value, selector, completed=false).\n\n" .
			"Task list:\n{$task_text}";

		$response = NoteSync_AI_Prompt::builder()
			->using_system_instruction(
				'You organize website task lists into structured JSON tasks. Output only valid JSON. ' .
				'Do not invent extra work beyond what is listed.'
			)
			->with_text( $user_prompt )
			->as_json_response( NoteSync_AI_Prompt::organized_tasks_schema() )
			->generate_text();

		if ( is_wp_error( $response ) ) {
			return $this->wrap_ai_error( $response, __( 'Failed while organising the task list.', 'notesync-ai-notes-to-tasks' ) );
		}

		$decoded = NoteSync_AI_Prompt::decode_json( $response );

		if ( is_wp_error( $decoded ) || ! isset( $decoded['tasks'] ) || ! is_array( $decoded['tasks'] ) ) {
			return new WP_Error( 'notesync_invalid_ai_response', __( 'AI returned an invalid task list.', 'notesync-ai-notes-to-tasks' ) );
		}

		$tasks = $this->normalize_llm_tasks( $decoded['tasks'], null );

		if ( empty( $tasks ) ) {
			return new WP_Error( 'notesync_no_tasks', __( 'Could not organise any tasks from that text.', 'notesync-ai-notes-to-tasks' ) );
		}

		return $tasks;
	}

	/**
	 * Parses one task per non-empty line (manual entry, no AI).
	 *
	 * @return list<array<string, mixed>>
	 */
	public function tasks_from_manual_lines( string $task_text ): array {
		$lines = preg_split( '/\r?\n/', NoteSync_Note_Parser::normalize_inbound_text( $task_text ) ) ?: array();
		$tasks = array();

		foreach ( $lines as $line ) {
			$line = trim( preg_replace( '/^(?:[-*•]|\d+[.)])\s+/', '', trim( $line ) ) ?? '' );

			if ( '' === $line ) {
				continue;
			}

			$tasks[] = array(
				'intent'    => sanitize_text_field( $line ),
				'target_id' => null,
				'action'    => 'update',
				'type'      => 'text',
				'value'     => sanitize_textarea_field( $line ),
				'selector'  => '',
				'field'     => '',
				'completed' => false,
			);
		}

		return $tasks;
	}

	/**
	 * Uses AI to group a note into target-scoped work packages when headings are ambiguous.
	 *
	 * @return list<array{target_label: string, scope_text: string, changes: list<string>}>|WP_Error
	 */
	private function extract_work_packages_ai( string $work_content, string $note_title = '', string $folder_label = '' ) {
		$schema = array(
			'type'                 => 'object',
			'properties'           => array(
				'packages' => array(
					'type'  => 'array',
					'items' => array(
						'type'                 => 'object',
						'properties'           => array(
							'target_label' => array( 'type' => 'string' ),
							'scope_text'   => array( 'type' => 'string' ),
						),
						'required'             => array( 'target_label', 'scope_text' ),
						'additionalProperties' => false,
					),
				),
			),
			'required'             => array( 'packages' ),
			'additionalProperties' => false,
		);

		$context     = $this->build_note_context( $note_title, $folder_label );
		$user_prompt = "{$context}Split this meeting note into work packages — one package per WordPress page, post, or product that needs changes.\n\n" .
			"Each package needs:\n" .
			"- target_label: concise WordPress search name (e.g. \"Home page\", \"About Us\", \"Cyclone Electric Pump\")\n" .
			"- scope_text: all approved changes for that target only (preserve line breaks)\n\n" .
			"Do not create a package per individual bullet if they share the same page/product.\n\n" .
			"Note:\n{$work_content}";

		$response = NoteSync_AI_Prompt::builder()
			->using_system_instruction(
				'You group website change notes by WordPress target. Output only valid JSON. ' .
				'Notes are pre-approved. Combine changes that belong to the same page or product.'
			)
			->with_text( $user_prompt )
			->as_json_response( $schema )
			->generate_text();

		if ( is_wp_error( $response ) ) {
			return $this->wrap_ai_error( $response, __( 'Failed while grouping the note by page or product.', 'notesync-ai-notes-to-tasks' ) );
		}

		$decoded = NoteSync_AI_Prompt::decode_json( $response );

		NoteSync_AI_Capture::record_step( 'extract_work_packages', $user_prompt, $response, $decoded );

		if ( is_wp_error( $decoded ) || ! isset( $decoded['packages'] ) || ! is_array( $decoded['packages'] ) ) {
			return new WP_Error( 'notesync_invalid_ai_response', __( 'AI returned an invalid work package payload.', 'notesync-ai-notes-to-tasks' ) );
		}

		$packages = array();

		foreach ( $decoded['packages'] as $package ) {
			if ( ! is_array( $package ) ) {
				continue;
			}

			$target_label = sanitize_text_field( (string) ( $package['target_label'] ?? '' ) );
			$scope_text   = sanitize_textarea_field( (string) ( $package['scope_text'] ?? '' ) );

			if ( '' === $target_label || '' === trim( $scope_text ) ) {
				continue;
			}

			$changes = array_values(
				array_filter(
					preg_split( '/\n\s*\n/', trim( $scope_text ) ) ?: array(),
					static fn( string $line ): bool => '' !== trim( $line )
				)
			);

			$packages[] = array(
				'target_label' => $target_label,
				'scope_text'   => $scope_text,
				'changes'      => $changes,
			);
		}

		return $packages;
	}

	/**
	 * Resolves one section to a target post and task checklist.
	 *
	 * @param array{target_label: string, scope_text: string, changes: list<string>} $section Note section.
	 * @return array{target_label: string, target_id: int|null, tasks: list<array<string, mixed>>, scope_text: string}|WP_Error
	 */
	private function resolve_work_section( array $section, string $note_title = '', string $folder_label = '' ) {
		$target_label = trim( (string) ( $section['target_label'] ?? '' ) );
		$scope_text   = trim( (string) ( $section['scope_text'] ?? '' ) );

		if ( '' === $target_label || '' === $scope_text ) {
			return new WP_Error( 'notesync_empty_section', __( 'A note section is missing its target or changes.', 'notesync-ai-notes-to-tasks' ) );
		}

		$candidates = $this->search_candidates( array( $target_label ), $scope_text );
		$target_id  = $this->resolve_target_id( $target_label, $scope_text, $candidates );

		if ( null === $target_id ) {
			$target_id = $this->fuzzy_resolve_target_id( $target_label, $scope_text, $candidates );
		}

		$locked_target_id = ( null !== $target_id && $target_id > 0 ) ? $target_id : null;
		$focused_candidates = $this->focus_candidates( $candidates, $locked_target_id );
		$resolution         = $this->assemble_tasks( $scope_text, $focused_candidates, $note_title, $folder_label, $target_label, $locked_target_id );

		if ( is_wp_error( $resolution ) ) {
			return $resolution;
		}

		if ( null === $locked_target_id ) {
			$resolution = $this->apply_unassigned_target( $resolution );
			$target_id  = null;
		}

		$resolution['tasks'] = $this->constrain_tasks_to_section( $resolution['tasks'], $section );

		$used_fallback = false;

		if ( empty( $resolution['tasks'] ) || NoteSync_Note_Parser::tasks_are_too_vague( $resolution['tasks'], $scope_text ) ) {
			$fallback = $this->build_section_fallback_tasks( $section, $target_id, $focused_candidates );
			if ( ! empty( $fallback['tasks'] ) ) {
				$resolution    = $fallback;
				$used_fallback = true;
			}
		}

		if ( empty( $resolution['tasks'] ) ) {
			return new WP_Error(
				'notesync_no_tasks',
				sprintf(
					/* translators: %s: target label such as Home page */
					__( 'Could not extract tasks for "%s".', 'notesync-ai-notes-to-tasks' ),
					$target_label
				)
			);
		}

		$tasks = $this->ensure_tasks_target_id( $resolution['tasks'], $target_id );

		if ( null !== $target_id && $target_id > 0 ) {
			$tasks = NoteSync_WooCommerce_Integration::enrich_tasks( $tasks, $target_id );
		}

		return array(
			'target_label'  => $target_label,
			'target_id'     => $target_id,
			'tasks'         => $tasks,
			'scope_text'    => $scope_text,
			'used_fallback' => $used_fallback,
		);
	}

	/**
	 * Whether a section label refers to the site front page (not e.g. "about us page").
	 */
	private function label_indicates_home_page( string $target_label ): bool {
		return (bool) preg_match( '/\b(home\s*page|homepage|front\s*page)\b/i', $target_label );
	}

	/**
	 * Whether a section label refers to an About page.
	 */
	private function label_indicates_about_page( string $target_label ): bool {
		return (bool) preg_match( '/\babout(\s+us)?(\s+page)?\b/i', $target_label );
	}

	/**
	 * Whether a section label or scope refers to a WooCommerce product.
	 */
	private function label_indicates_product( string $target_label, string $scope_text ): bool {
		return (bool) preg_match( '/\bproduct\b/i', $target_label )
			|| (bool) preg_match( '/\b(?:price|woocommerce|sku)\b/i', $scope_text );
	}

	/**
	 * Strips generic suffixes so WP search matches real post titles.
	 */
	private function search_term_from_label( string $target_label ): string {
		$term = trim( preg_replace( '/\s+(?:page|product)\s*$/i', '', trim( $target_label ) ) ?? $target_label );

		return '' !== $term ? $term : trim( $target_label );
	}

	/**
	 * @param list<array{id: int, title: string, post_type: string}> $candidates Database shortlist.
	 */
	private function pick_candidate_by_title( array $candidates, string $title_pattern, string $post_type = '' ): ?int {
		foreach ( $candidates as $candidate ) {
			if ( '' !== $post_type && $candidate['post_type'] !== $post_type ) {
				continue;
			}

			if ( preg_match( $title_pattern, $candidate['title'] ) ) {
				return (int) $candidate['id'];
			}
		}

		return null;
	}

	/**
	 * @param list<string> $post_types Post types to search.
	 */
	private function search_post_id_by_term( string $term, array $post_types = array( 'page', 'post', 'product' ) ): ?int {
		$term = trim( $term );

		if ( '' === $term ) {
			return null;
		}

		$query = new WP_Query(
			array(
				'post_type'              => $post_types,
				'post_status'            => array( 'publish', 'draft', 'private' ),
				's'                      => $term,
				'posts_per_page'         => 1,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		if ( empty( $query->posts[0] ) || ! $query->posts[0] instanceof WP_Post ) {
			return null;
		}

		return (int) $query->posts[0]->ID;
	}

	/**
	 * @param list<array{id: int, title: string, post_type: string}> $candidates Database shortlist.
	 */
	private function resolve_target_id( string $target_label, string $scope_text, array $candidates ): ?int {
		$label_norm = strtolower( trim( $target_label ) );

		if ( $this->label_indicates_home_page( $target_label ) ) {
			$front_page_id = (int) get_option( 'page_on_front' );

			if ( $front_page_id > 0 ) {
				return $front_page_id;
			}
		}

		if ( $this->label_indicates_about_page( $target_label ) ) {
			$about_id = $this->pick_candidate_by_title( $candidates, '/about/i', 'page' );

			if ( null !== $about_id ) {
				return $about_id;
			}

			$about_id = $this->search_post_id_by_term( 'About', array( 'page' ) );

			if ( null !== $about_id ) {
				return $about_id;
			}
		}

		if ( $this->label_indicates_product( $target_label, $scope_text ) ) {
			$product_term = $this->search_term_from_label( $target_label );
			$product_id   = $this->pick_candidate_by_title( $candidates, '/' . preg_quote( $product_term, '/' ) . '/i', 'product' );

			if ( null === $product_id ) {
				$product_id = NoteSync_Target_Assigner::fuzzy_match_post( $product_term, array( 'product' ), $candidates );
			}

			if ( null !== $product_id ) {
				return $product_id;
			}

			$product_id = $this->search_post_id_by_term( $product_term, array( 'product' ) );

			if ( null !== $product_id ) {
				return $product_id;
			}
		}

		foreach ( $candidates as $candidate ) {
			if ( strtolower( trim( $candidate['title'] ) ) === $label_norm ) {
				return (int) $candidate['id'];
			}
		}

		$search_term       = $this->search_term_from_label( $target_label );
		$search_term_norm  = strtolower( $search_term );
		$contains_matches  = array();

		foreach ( $candidates as $candidate ) {
			$title_norm = strtolower( trim( $candidate['title'] ) );

			if ( $title_norm === $search_term_norm ) {
				return (int) $candidate['id'];
			}

			if ( str_contains( $title_norm, $search_term_norm ) || str_contains( $search_term_norm, $title_norm ) ) {
				$contains_matches[] = (int) $candidate['id'];
			}
		}

		if ( 1 === count( $contains_matches ) ) {
			return $contains_matches[0];
		}

		if ( count( $contains_matches ) > 1 ) {
			$subset = array_values(
				array_filter(
					$candidates,
					static fn( array $candidate ): bool => in_array( (int) $candidate['id'], $contains_matches, true )
				)
			);

			return NoteSync_Target_Assigner::fuzzy_match_post(
				$search_term,
				$this->post_types_for_label( $target_label, $scope_text ),
				$subset
			);
		}

		return NoteSync_Target_Assigner::fuzzy_match_post(
			$search_term,
			$this->post_types_for_label( $target_label, $scope_text ),
			$candidates
		);
	}

	/**
	 * @param list<array{id: int, title: string, post_type: string}> $candidates Database shortlist.
	 */
	private function fuzzy_resolve_target_id( string $target_label, string $scope_text, array $candidates ): ?int {
		return NoteSync_Target_Assigner::fuzzy_match_post(
			$this->search_term_from_label( $target_label ),
			$this->post_types_for_label( $target_label, $scope_text ),
			$candidates
		);
	}

	/**
	 * @return list<string>
	 */
	private function post_types_for_label( string $target_label, string $scope_text ): array {
		if ( $this->label_indicates_product( $target_label, $scope_text ) ) {
			return array( 'product' );
		}

		if ( $this->label_indicates_about_page( $target_label ) || $this->label_indicates_home_page( $target_label ) ) {
			return array( 'page' );
		}

		return array( 'page', 'post', 'product' );
	}

	/**
	 * Clears AI-assigned targets when no post could be matched confidently.
	 *
	 * @param array{target_id: int|null, tasks: list<array<string, mixed>>} $resolution Task resolution.
	 * @return array{target_id: int|null, tasks: list<array<string, mixed>>}
	 */
	private function apply_unassigned_target( array $resolution ): array {
		$resolution['target_id'] = null;

		foreach ( $resolution['tasks'] as $index => $task ) {
			if ( ! is_array( $task ) ) {
				continue;
			}

			$resolution['tasks'][ $index ]['target_id'] = null;
		}

		return $resolution;
	}

	/**
	 * @param list<array{id: int, title: string, post_type: string}> $candidates Database shortlist.
	 */
	private function disambiguate_target_id( string $target_label, string $scope_text, array $candidates, string $note_title = '', string $folder_label = '' ): ?int {
		$schema = array(
			'type'                 => 'object',
			'properties'           => array(
				'target_id' => array( 'type' => 'integer' ),
			),
			'required'             => array( 'target_id' ),
			'additionalProperties' => false,
		);

		$context        = $this->build_note_context( $note_title, $folder_label );
		$candidate_json = wp_json_encode( $candidates );
		$user_prompt    = "{$context}Pick the best WordPress post ID for this work package.\n\n" .
			"Target label: {$target_label}\n\n" .
			"Changes:\n{$scope_text}\n\n" .
			"Candidate posts:\n{$candidate_json}\n\n" .
			'Return target_id from the shortlist. Use 0 only if none match.';

		$response = NoteSync_AI_Prompt::builder()
			->using_system_instruction(
				'You match website change notes to WordPress posts. Output only valid JSON. ' .
				'Never invent post IDs outside the shortlist.'
			)
			->with_text( $user_prompt )
			->as_json_response( $schema )
			->generate_text();

		if ( is_wp_error( $response ) ) {
			NoteSync_AI_Capture::record_step( 'disambiguate_target', $user_prompt, $response );

			return null;
		}

		$decoded = NoteSync_AI_Prompt::decode_json( $response );

		NoteSync_AI_Capture::record_step( 'disambiguate_target', $user_prompt, $response, $decoded );

		if ( is_wp_error( $decoded ) ) {
			return null;
		}

		$target_id   = NoteSync_AI_Prompt::normalize_target_id( $decoded['target_id'] ?? null );
		$allowed_ids = array_column( $candidates, 'id' );

		if ( null !== $target_id && in_array( $target_id, $allowed_ids, true ) ) {
			return $target_id;
		}

		return null;
	}

	/**
	 * @param list<array{id: int, title: string, post_type: string}> $candidates Database shortlist.
	 * @return list<array{id: int, title: string, post_type: string}>
	 */
	private function focus_candidates( array $candidates, ?int $target_id ): array {
		if ( null === $target_id || $target_id <= 0 ) {
			return $candidates;
		}

		foreach ( $candidates as $candidate ) {
			if ( (int) $candidate['id'] === $target_id ) {
				return array( $candidate );
			}
		}

		$post = get_post( $target_id );

		if ( $post instanceof WP_Post ) {
			return array(
				array(
					'id'        => $target_id,
					'title'     => get_the_title( $post ),
					'post_type' => $post->post_type,
				),
			);
		}

		return $candidates;
	}

	/**
	 * @param list<array<string, mixed>> $tasks Task list.
	 * @return list<array<string, mixed>>
	 */
	private function ensure_tasks_target_id( array $tasks, ?int $target_id ): array {
		if ( null === $target_id || $target_id <= 0 ) {
			return $tasks;
		}

		foreach ( $tasks as $index => $task ) {
			if ( empty( $task['target_id'] ) ) {
				$tasks[ $index ]['target_id'] = $target_id;
			}
		}

		return $tasks;
	}

	/**
	 * @param array{target_label: string, scope_text: string, changes: list<string>} $section Note section.
	 * @param list<array{id: int, title: string, post_type: string}>                   $candidates Database shortlist.
	 * @return array{target_id: int|null, tasks: list<array<string, mixed>>}
	 */
	private function build_section_fallback_tasks( array $section, ?int $target_id, array $candidates ): array {
		$tasks = array();

		foreach ( $section['changes'] as $change ) {
			$change = trim( $change );

			if ( '' === $change || NoteSync_Note_Parser::is_work_section_header_line( $change ) ) {
				continue;
			}

			$tasks[] = array(
				'intent'    => sanitize_text_field( $change ),
				'target_id' => $target_id,
				'action'    => 'update',
				'type'      => 'text',
				'value'     => sanitize_textarea_field( $change ),
				'selector'  => '',
				'field'     => '',
				'completed' => false,
			);
		}

		return array(
			'target_id' => $target_id,
			'tasks'     => $this->attach_target_to_tasks( $tasks, $target_id, $candidates ),
		);
	}

	/**
	 * Keeps only tasks that belong to one section's scope (prevents spillover onto split tickets).
	 *
	 * @param list<array<string, mixed>>                                                         $tasks   Candidate tasks.
	 * @param array{target_label: string, scope_text: string, changes: list<string>} $section Note section.
	 * @return list<array<string, mixed>>
	 */
	private function constrain_tasks_to_section( array $tasks, array $section ): array {
		$changes = isset( $section['changes'] ) && is_array( $section['changes'] ) ? $section['changes'] : array();
		$scope   = strtolower( trim( (string) ( $section['scope_text'] ?? '' ) ) );

		if ( empty( $tasks ) || '' === $scope ) {
			return $tasks;
		}

		$filtered = array();

		foreach ( $tasks as $task ) {
			if ( ! is_array( $task ) ) {
				continue;
			}

			$intent = trim( (string) ( $task['intent'] ?? '' ) );

			if ( '' === $intent || NoteSync_Note_Parser::is_work_section_header_line( $intent ) ) {
				continue;
			}

			if ( $this->task_belongs_to_section( $intent, (string) ( $task['value'] ?? '' ), $section ) ) {
				$filtered[] = $task;
			}
		}

		if ( ! empty( $filtered ) ) {
			return array_values( $filtered );
		}

		if ( count( $tasks ) > count( $changes ) && count( $changes ) >= 1 ) {
			return array();
		}

		return $tasks;
	}

	/**
	 * @param array{target_label: string, scope_text: string, changes: list<string>} $section Note section.
	 */
	private function task_belongs_to_section( string $intent, string $value, array $section ): bool {
		$scope        = strtolower( trim( (string) ( $section['scope_text'] ?? '' ) ) );
		$target_label = strtolower( trim( (string) ( $section['target_label'] ?? '' ) ) );
		$intent_lower = strtolower( $intent );
		$value_lower  = strtolower( trim( $value ) );

		if ( preg_match( '/\babout(?:\s+us)?(?:\s+page)?\s*:/i', $intent ) && ! str_contains( $target_label, 'about' ) ) {
			return false;
		}

		if ( preg_match( '/\bproduct\s*:/i', $intent ) && ! str_contains( $target_label, 'product' ) ) {
			return false;
		}

		if ( preg_match( '/\b(?:home\s*page|homepage)\s*:/i', $intent ) && ! $this->label_indicates_home_page( (string) ( $section['target_label'] ?? '' ) ) ) {
			return false;
		}

		if ( str_contains( $scope, $intent_lower ) ) {
			return true;
		}

		foreach ( $section['changes'] as $change ) {
			$change_lower = strtolower( trim( $change ) );

			if ( '' === $change_lower ) {
				continue;
			}

			if ( $change_lower === $intent_lower || $change_lower === $value_lower ) {
				return true;
			}

			if ( str_contains( $change_lower, $intent_lower ) || str_contains( $intent_lower, $change_lower ) ) {
				return true;
			}

			if ( strlen( $intent_lower ) >= 12 && str_contains( $change_lower, substr( $intent_lower, 0, 24 ) ) ) {
				return true;
			}
		}

		return false;
	}

	private function guess_target_label( string $work_content, string $note_title, ?int $target_id ): string {
		if ( null !== $target_id && $target_id > 0 ) {
			$title = get_the_title( $target_id );

			if ( is_string( $title ) && '' !== trim( $title ) ) {
				return trim( $title );
			}
		}

		if ( preg_match( '/\b(home\s*page|homepage|front\s*page)\b/i', $work_content . ' ' . $note_title ) ) {
			return __( 'Home page', 'notesync-ai-notes-to-tasks' );
		}

		return '' !== trim( $note_title ) ? trim( $note_title ) : __( 'Website changes', 'notesync-ai-notes-to-tasks' );
	}

	/**
	 * Builds tasks from prose copy patterns only (no LLM).
	 *
	 * @param array<string, mixed> $payload Normalized note payload.
	 * @return array{target_id: int|null, tasks: list<array<string, mixed>>}|null
	 */
	public function resolve_prose_only( array $payload ): ?array {
		$markdown = NoteSync_Note_Parser::normalize_inbound_text( trim( (string) $payload['summary'] ) );

		if ( '' === $markdown || NoteSync_Note_Parser::looks_like_reference_only( $markdown ) ) {
			return null;
		}

		$note_title   = isset( $payload['title'] ) ? trim( (string) $payload['title'] ) : '';
		$parsed_tasks = $this->tasks_from_note_text( $markdown, array() );

		if ( empty( $parsed_tasks ) ) {
			return null;
		}

		$candidates = $this->search_candidates( array(), $markdown, $note_title );
		$target_id  = $this->default_target_id( $candidates );

		return array(
			'target_id' => $target_id,
			'tasks'     => $this->attach_target_to_tasks( $parsed_tasks, $target_id, $candidates ),
		);
	}

	/**
	 * Step 1: Ask the AI for target entity names mentioned in the note.
	 *
	 * @return list<string>|WP_Error
	 */
	private function extract_target_names( string $work_content, string $note_title = '', string $folder_label = '' ) {
		$schema = array(
			'type'                 => 'object',
			'properties'           => array(
				'target_names' => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
			),
			'required'             => array( 'target_names' ),
			'additionalProperties' => false,
		);

		$context = $this->build_note_context( $note_title, $folder_label );
		$user_prompt = "{$context}Extract target names from this note:\n\n{$work_content}";

		$response = NoteSync_AI_Prompt::builder()
			->using_system_instruction(
				'You extract WordPress content target names from meeting notes. ' .
				'Notes sent to NoteSync are already in a development-ready folder — every website edit mentioned is approved. ' .
				'Return page, product, or post titles that need work. ' .
				'For homepage or site-wide changes, include "Homepage". ' .
				'Infer targets from the note title when helpful (e.g. "Website changes" often means Homepage). ' .
				'Use concise names as they would appear in the WordPress admin.'
			)
			->with_text( $user_prompt )
			->as_json_response( $schema )
			->generate_text();

		if ( is_wp_error( $response ) ) {
			NoteSync_AI_Capture::record_step( 'extract_target_names', $user_prompt, $response );

			return $this->wrap_ai_error( $response, __( 'Failed while identifying pages or products in the note.', 'notesync-ai-notes-to-tasks' ) );
		}

		$decoded = NoteSync_AI_Prompt::decode_json( $response );

		NoteSync_AI_Capture::record_step( 'extract_target_names', $user_prompt, $response, $decoded );

		if ( is_wp_error( $decoded ) ) {
			return $decoded;
		}

		if ( ! isset( $decoded['target_names'] ) || ! is_array( $decoded['target_names'] ) ) {
			return new WP_Error( 'notesync_invalid_ai_response', __( 'AI returned an invalid target name payload.', 'notesync-ai-notes-to-tasks' ) );
		}

		return array_values(
			array_filter(
				array_map( 'sanitize_text_field', $decoded['target_names'] ),
				static fn( string $name ): bool => '' !== $name
			)
		);
	}

	/**
	 * Step 2: Query WordPress for likely post matches.
	 *
	 * @param list<string> $target_names Names from entity extraction.
	 * @return list<array{id: int, title: string, post_type: string}>
	 */
	private function search_candidates( array $target_names, string $work_content, string $note_title = '' ): array {
		if ( empty( $target_names ) ) {
			$target_names = $this->infer_search_terms( $work_content, $note_title );
		}

		$candidates = array();
		$seen       = array();

		$front_page_id = (int) get_option( 'page_on_front' );

		if ( $front_page_id > 0 && $this->content_mentions_home_page( $work_content, $target_names ) ) {
			$post = get_post( $front_page_id );
			if ( $post instanceof WP_Post ) {
				$seen[ $front_page_id ] = true;
				$candidates[]           = array(
					'id'        => $front_page_id,
					'title'     => get_the_title( $post ),
					'post_type' => $post->post_type,
				);
			}
		}

		foreach ( $target_names as $name ) {
			$search_term = $this->search_term_from_label( $name );

			if ( $this->label_indicates_home_page( $name ) ) {
				continue;
			}

			$post_types = array( 'page', 'post', 'product' );

			if ( $this->label_indicates_product( $name, $work_content ) ) {
				$post_types = array( 'product' );
			} elseif ( $this->label_indicates_about_page( $name ) ) {
				$post_types = array( 'page' );
			}

			$query = new WP_Query(
				array(
					'post_type'              => $post_types,
					'post_status'            => array( 'publish', 'draft', 'private' ),
					's'                      => $search_term,
					'posts_per_page'         => 5,
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);

			foreach ( $query->posts as $post ) {
				if ( isset( $seen[ $post->ID ] ) ) {
					continue;
				}

				$seen[ $post->ID ] = true;
				$candidates[]      = array(
					'id'        => (int) $post->ID,
					'title'     => get_the_title( $post ),
					'post_type' => $post->post_type,
				);
			}
		}

		return array_slice( $candidates, 0, 8 );
	}

	/**
	 * @param list<string> $target_names Section or entity names being resolved.
	 */
	private function content_mentions_home_page( string $work_content, array $target_names = array() ): bool {
		foreach ( $target_names as $name ) {
			if ( $this->label_indicates_home_page( $name ) ) {
				return true;
			}
		}

		return (bool) preg_match( '/\b(home\s*page|homepage|front\s*page)\b/i', $work_content );
	}

	/**
	 * Step 3: Match intent to post IDs and build the task checklist.
	 *
	 * @param list<array{id: int, title: string, post_type: string}> $candidates Database shortlist.
	 * @return array{target_id: int|null, tasks: list<array<string, mixed>>}|WP_Error
	 */
	private function assemble_tasks( string $work_content, array $candidates, string $note_title = '', string $folder_label = '', string $target_label = '', ?int $locked_target_id = null ) {
		$schema = array(
			'type'                 => 'object',
			'properties'           => array(
				'target_id' => array( 'type' => 'integer' ),
				'tasks'     => array(
					'type'  => 'array',
					'items' => NoteSync_AI_Prompt::task_item_schema(),
				),
			),
			'required'             => array( 'target_id', 'tasks' ),
			'additionalProperties' => false,
		);

		$context        = $this->build_note_context( $note_title, $folder_label );
		$candidate_json = wp_json_encode( $candidates );
		$target_line    = '' !== trim( $target_label )
			? "Target for this package: {$target_label}\n\n"
			: '';
		$locked_line    = ( null !== $locked_target_id && $locked_target_id > 0 )
			? "Resolved WordPress post ID for this package (use this target_id on every task): {$locked_target_id}\n\n"
			: "No WordPress post matched this package yet — set target_id to 0 on every task.\n\n";
		$prompt_text    = "{$context}{$target_line}{$locked_line}Meeting note section:\n{$work_content}\n\nCandidate posts:\n{$candidate_json}\n\n" .
			'This note is in a development-ready folder — treat every website change mentioned as approved work. ' .
			'Create one task per distinct change in this section only (copy, layout, images, prices, sections, links, etc.). ' .
			'All tasks must target the same page or product from this package. ' .
			'For copy/text changes: intent = what to change (e.g. "Update homepage banner text"), value = the exact new text only (e.g. "Cool off!"). ' .
			'Never put note IDs or vague references in value — use the literal new copy from the note. ' .
			'Match each task to the best post ID from the shortlist. Use target_id 0 only for a brand-new page. ' .
			'When in doubt, include the change as a task rather than skipping it. ' .
			'Set completed to false for every task.' .
			NoteSync_WooCommerce_Integration::get_ai_prompt_appendix( $candidates );

		$response = NoteSync_AI_Prompt::builder()
			->using_system_instruction(
				'You are NoteSync, an agency task parser. Output only valid JSON matching the schema. ' .
				'Notes you receive are pre-approved for development — do not second-guess whether changes are signed off. ' .
				'Each task describes one website change a developer can verify in WordPress. ' .
				'Never invent post IDs outside the shortlist — use 0 instead. ' .
				'Prefer creating tasks over returning an empty list.'
			)
			->with_text( $prompt_text )
			->as_json_response( $schema )
			->generate_text();

		if ( is_wp_error( $response ) ) {
			NoteSync_AI_Capture::record_step( 'assemble_tasks', $prompt_text, $response );

			return $this->wrap_ai_error( $response, __( 'Failed while building the task checklist from the note.', 'notesync-ai-notes-to-tasks' ) );
		}

		$decoded = NoteSync_AI_Prompt::decode_json( $response );

		NoteSync_AI_Capture::record_step(
			'assemble_tasks',
			$prompt_text,
			$response,
			$decoded,
			array(
				'candidate_count' => count( $candidates ),
				'candidates'      => $candidates,
			)
		);

		if ( is_wp_error( $decoded ) ) {
			return $decoded;
		}

		if ( ! isset( $decoded['tasks'] ) || ! is_array( $decoded['tasks'] ) ) {
			return new WP_Error( 'notesync_invalid_task_payload', __( 'AI returned an invalid task payload.', 'notesync-ai-notes-to-tasks' ) );
		}

		$target_id = NoteSync_AI_Prompt::normalize_target_id( $decoded['target_id'] ?? null );

		if ( null !== $locked_target_id && $locked_target_id > 0 ) {
			$target_id = $locked_target_id;
		}

		$allowed_ids = array_column( $candidates, 'id' );

		$tasks = array_map(
			function ( array $task ) use ( $allowed_ids, $locked_target_id ): array {
				$task_target = NoteSync_AI_Prompt::normalize_target_id( $task['target_id'] ?? null );

				if ( null !== $locked_target_id && $locked_target_id > 0 ) {
					$task_target = $locked_target_id;
				} elseif ( null !== $task_target && ! in_array( $task_target, $allowed_ids, true ) ) {
					$task_target = null;
				}

				return array(
					'intent'    => sanitize_text_field( (string) ( $task['intent'] ?? '' ) ),
					'target_id' => $task_target,
					'action'    => sanitize_text_field( (string) ( $task['action'] ?? 'update' ) ),
					'type'      => sanitize_key( (string) ( $task['type'] ?? 'text' ) ),
					'value'     => sanitize_textarea_field( (string) ( $task['value'] ?? '' ) ),
					'selector'  => sanitize_text_field( (string) ( $task['selector'] ?? '' ) ),
					'field'     => sanitize_key( (string) ( $task['field'] ?? '' ) ),
					'completed' => ! empty( $task['completed'] ),
				);
			},
			$decoded['tasks']
		);

		$tasks = array_values(
			array_filter(
				$tasks,
				static fn( array $task ): bool => '' !== trim( $task['intent'] )
			)
		);

		if ( null === $target_id && ! empty( $tasks ) && null !== $locked_target_id && $locked_target_id > 0 ) {
			$target_id = $locked_target_id;
		}

		if ( null !== $target_id && $target_id > 0 ) {
			$tasks = NoteSync_WooCommerce_Integration::enrich_tasks( $tasks, $target_id );
		}

		return array(
			'target_id' => $target_id,
			'tasks'     => $tasks,
		);
	}

	/**
	 * Fallback search terms when the model returns no explicit targets.
	 *
	 * @return list<string>
	 */
	private function infer_search_terms( string $work_content, string $note_title = '' ): array {
		$terms    = array();
		$combined = strtolower( $work_content . ' ' . $note_title );

		if ( preg_match( '/\b(home\s*page|homepage|front\s*page)\b/i', $combined ) ) {
			$terms[] = 'Home';
		}

		if ( preg_match( '/\babout\s*(us|page)?\b/i', $combined ) ) {
			$terms[] = 'About';
		}

		if ( preg_match( '/\b(contact|shop|store)\b/i', $combined ) ) {
			if ( preg_match( '/\bcontact\b/i', $combined ) ) {
				$terms[] = 'Contact';
			}
			if ( preg_match( '/\b(shop|store)\b/i', $combined ) ) {
				$terms[] = 'Shop';
			}
		}

		return $terms;
	}

	/**
	 * Builds a liberal task list when the primary AI pass returns nothing.
	 *
	 * @param list<array{id: int, title: string, post_type: string}> $candidates Database shortlist.
	 * @return array{target_id: int|null, tasks: list<array<string, mixed>>}
	 */
	private function build_fallback_tasks( string $work_content, array $candidates, string $note_title = '' ): array {
		$default_target = $this->default_target_id( $candidates );
		$parsed         = $this->tasks_from_note_text( $work_content, $candidates );

		if ( ! empty( $parsed ) ) {
			return array(
				'target_id' => $default_target,
				'tasks'     => $this->attach_target_to_tasks( $parsed, $default_target, $candidates ),
			);
		}

		$lines = NoteSync_Note_Parser::extract_instruction_lines( $work_content );

		if ( ! empty( $lines ) ) {
			$default_target = $this->default_target_id( $candidates );
			$tasks          = array();

			foreach ( $lines as $line ) {
				$tasks[] = array(
					'intent'    => sanitize_text_field( $line ),
					'target_id' => $default_target,
					'action'    => 'update',
					'type'      => 'text',
					'value'     => sanitize_textarea_field( $line ),
					'selector'  => '',
					'field'     => '',
					'completed' => false,
				);
			}

			return array(
				'target_id' => $default_target,
				'tasks'     => $tasks,
			);
		}

		$default_target = $this->default_target_id( $candidates );
		$intent         = '' !== $note_title ? $note_title : __( 'Apply website changes from meeting note', 'notesync-ai-notes-to-tasks' );

		return array(
			'target_id' => $default_target,
			'tasks'     => array(
				array(
					'intent'    => sanitize_text_field( $intent ),
					'target_id' => $default_target,
					'action'    => 'update',
					'type'      => 'text',
					'value'     => sanitize_textarea_field( $work_content ),
					'selector'  => '',
					'field'     => '',
					'completed' => false,
				),
			),
		);
	}

	/**
	 * Builds tasks from prose copy-change patterns and bullet lines.
	 *
	 * @param list<array{id: int, title: string, post_type: string}> $candidates Database shortlist.
	 * @return list<array<string, mixed>>
	 */
	private function tasks_from_note_text( string $work_content, array $candidates ): array {
		$default_target      = $this->default_target_id( $candidates );
		$instruction_lines   = NoteSync_Note_Parser::extract_instruction_lines( $work_content );
		$copy_change_tasks   = array();

		foreach ( NoteSync_Note_Parser::extract_copy_changes( $work_content ) as $change ) {
			$copy_change_tasks[] = array(
				'intent'    => sanitize_text_field( $change['intent'] ),
				'target_id' => $default_target,
				'action'    => 'update',
				'type'      => 'text',
				'value'     => sanitize_textarea_field( $change['value'] ),
				'selector'  => '',
				'field'     => '',
				'completed' => false,
			);
		}

		if ( count( $instruction_lines ) >= 2 && count( $instruction_lines ) > count( $copy_change_tasks ) ) {
			$tasks = array();

			foreach ( $instruction_lines as $line ) {
				$tasks[] = array(
					'intent'    => sanitize_text_field( $line ),
					'target_id' => $default_target,
					'action'    => 'update',
					'type'      => 'text',
					'value'     => sanitize_textarea_field( $line ),
					'selector'  => '',
					'field'     => '',
					'completed' => false,
				);
			}

			return $tasks;
		}

		if ( ! empty( $copy_change_tasks ) ) {
			return $copy_change_tasks;
		}

		$tasks = array();

		foreach ( $instruction_lines as $line ) {
			$tasks[] = array(
				'intent'    => sanitize_text_field( $line ),
				'target_id' => $default_target,
				'action'    => 'update',
				'type'      => 'text',
				'value'     => sanitize_textarea_field( $line ),
				'selector'  => '',
				'field'     => '',
				'completed' => false,
			);
		}

		return $tasks;
	}

	/**
	 * @param list<array<string, mixed>> $tasks Task list.
	 * @param list<array{id: int, title: string, post_type: string}> $candidates Database shortlist.
	 * @return list<array<string, mixed>>
	 */
	private function attach_target_to_tasks( array $tasks, ?int $target_id, array $candidates ): array {
		if ( null !== $target_id && $target_id > 0 ) {
			$tasks = NoteSync_WooCommerce_Integration::enrich_tasks( $tasks, $target_id );
		}

		return $tasks;
	}

	/**
	 * Picks the best default post ID from candidates for a section label.
	 */
	private function default_target_id( array $candidates, string $target_label = '' ): ?int {
		if ( '' !== trim( $target_label ) ) {
			$resolved = $this->resolve_target_id( $target_label, '', $candidates );

			if ( null !== $resolved ) {
				return $resolved;
			}

			$searched = NoteSync_Target_Assigner::fuzzy_match_post(
				$this->search_term_from_label( $target_label ),
				$this->post_types_for_label( $target_label, '' ),
				$candidates
			);

			if ( null === $searched ) {
				$searched = $this->search_post_id_by_term(
					$this->search_term_from_label( $target_label ),
					$this->post_types_for_label( $target_label, '' )
				);
			}

			if ( null !== $searched ) {
				return $searched;
			}
		}

		return null;
	}

	/**
	 * Prefix for AI prompts with note metadata.
	 */
	private function build_note_context( string $note_title, string $folder_label ): string {
		$parts = array();

		if ( '' !== $note_title ) {
			$parts[] = "Note title: {$note_title}";
		}

		if ( '' !== $folder_label ) {
			$parts[] = "Source folder: {$folder_label}";
		}

		if ( empty( $parts ) ) {
			return '';
		}

		return implode( "\n", $parts ) . "\n\n";
	}

	/**
	 * Adds user-facing context to upstream AI errors.
	 *
	 * @param WP_Error $error   Original AI error.
	 * @param string   $context Short description of the step that failed.
	 */
	private function wrap_ai_error( WP_Error $error, string $context ): WP_Error {
		$message = trim( $context . ' ' . $error->get_error_message() );

		return new WP_Error(
			$error->get_error_code(),
			$message,
			$error->get_error_data()
		);
	}
}
