<?php
/**
 * Parses inbound note payloads and copy-change instructions.
 *
 * @package NoteSync
 */

defined( 'ABSPATH' ) || exit;

/**
 * Selects note body text and extracts structured change tasks from prose.
 */
class NoteSync_Note_Parser {

	/**
	 * Field keys automation tools may use for note body (priority order).
	 *
	 * @return list<string>
	 */
	public static function content_field_keys(): array {
		return array(
			'markdown',
			'summary',
			'transcript',
			'enhancednotes',
			'enhanced_notes',
			'mynotes',
			'my_notes',
			'content',
			'note_content',
			'body',
			'notes',
			'text',
		);
	}

	/**
	 * Picks the best note body from webhook fields (longest substantive text wins).
	 *
	 * @param array<string, mixed> $sources Key/value pairs from the request.
	 */
	public static function pick_best_content( array $sources ): string {
		foreach ( array( 'summary_base64', 'markdown_base64', 'content_base64' ) as $key ) {
			if ( ! isset( $sources[ $key ] ) || ! is_string( $sources[ $key ] ) ) {
				continue;
			}

			$decoded = base64_decode( trim( $sources[ $key ] ), true );

			if ( is_string( $decoded ) && '' !== trim( $decoded ) ) {
				return self::normalize_inbound_text( $decoded );
			}
		}

		$candidates = array();

		foreach ( self::content_field_keys() as $key ) {
			if ( ! isset( $sources[ $key ] ) || ! is_string( $sources[ $key ] ) ) {
				continue;
			}

			$value = trim( $sources[ $key ] );

			if ( '' === $value || self::looks_like_reference_only( $value ) ) {
				continue;
			}

			$candidates[] = $value;
		}

		if ( empty( $candidates ) ) {
			foreach ( $sources as $key => $value ) {
				if ( ! is_string( $value ) ) {
					continue;
				}

				if ( self::is_link_field_key( (string) $key ) ) {
					continue;
				}

				$value = trim( $value );

				if ( '' !== $value && ! self::looks_like_reference_only( $value ) ) {
					$candidates[] = $value;
				}
			}
		}

		if ( empty( $candidates ) ) {
			return '';
		}

		usort(
			$candidates,
			static function ( string $a, string $b ): int {
				return self::content_quality_score( $b ) <=> self::content_quality_score( $a );
			}
		);

		return $candidates[0];
	}

	/**
	 * Whether a string looks like a note ID rather than note content.
	 */
	public static function looks_like_reference_only( string $value ): bool {
		$value = trim( $value );

		if ( '' === $value ) {
			return true;
		}

		if ( self::looks_like_url_only( $value ) ) {
			return true;
		}

		if ( preg_match( '/^\d{5,}$/', $value ) ) {
			return true;
		}

		if ( preg_match( '/^(?:note|meeting|ref(?:erence)?)\s*[#:]?\s*\d+$/i', $value ) ) {
			return true;
		}

		if ( strlen( $value ) < 24 && ! preg_match( '/[a-zA-Z]{4,}/', $value ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Whether a string is only a URL (e.g. a source link wrongly mapped to summary).
	 */
	public static function looks_like_url_only( string $value ): bool {
		$value = trim( $value );

		if ( '' === $value ) {
			return false;
		}

		if ( preg_match( '#^https?://[^\s<>"\']+$#i', $value ) ) {
			return true;
		}

		return false;
	}

	/**
	 * @param string $key Webhook field key.
	 */
	private static function is_link_field_key( string $key ): bool {
		return in_array( strtolower( $key ), array( 'link', 'source_link', 'note_url', 'url' ), true );
	}

	/**
	 * Scores how likely a string is real note content.
	 */
	public static function content_quality_score( string $value ): int {
		$score = strlen( $value );

		if ( preg_match( '/\b(update|change|homepage|banner|text|price|page)\b/i', $value ) ) {
			$score += 50;
		}

		if ( preg_match('/["\'].+["\']/', $value ) ) {
			$score += 30;
		}

		if ( preg_match( '/[-*•]\s+\S/', $value ) ) {
			$score += 20;
		}

		if ( self::looks_like_reference_only( $value ) ) {
			$score -= 200;
		}

		return $score;
	}

	/**
	 * Decodes JSON-style escape sequences when they arrive as literal characters in a string.
	 */
	public static function normalize_inbound_text( string $text ): string {
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );

		if ( str_contains( $text, '\\' ) ) {
			$decoded = preg_replace_callback(
				'/\\\\([nrt\\\\"\'\/])/',
				static function ( array $matches ): string {
					return match ( $matches[1] ) {
						'n'    => "\n",
						'r'    => "\r",
						't'    => "\t",
						'\\'   => '\\',
						'"'    => '"',
						"'"    => "'",
						'/'    => '/',
						default => $matches[0],
					};
				},
				$text
			);

			$text = is_string( $decoded ) ? $decoded : $text;
		}

		$text = self::repair_collapsed_newlines( $text );
		$text = preg_replace( "/\n{3,}/", "\n\n", $text ) ?? $text;

		return trim( $text );
	}

	/**
	 * Some automation webhooks deliver collapsed "\\n\\n" as the literal letters "nn".
	 * Only repairs when the pattern is unambiguous (won't split words like "planning").
	 */
	public static function repair_collapsed_newlines( string $text ): string {
		if ( str_contains( $text, "\n" ) || ! self::looks_like_collapsed_newlines( $text ) ) {
			return $text;
		}

		$text = preg_replace( '/:\s*nn(?=\S)/', ":\n\n", $text ) ?? $text;
		$text = preg_replace( '/([.!?\'"])([a-z]*)\s*nn\s*(?=[A-Z])/', '$1$2' . "\n\n", $text ) ?? $text;
		$text = preg_replace( '/([a-z]{4,})nn(?=[A-Z])/', '$1' . "\n\n", $text ) ?? $text;
		$text = preg_replace( '/([a-z]{4,})nn(?=[a-z]{4,})/', '$1' . "\n\n", $text ) ?? $text;
		$text = preg_replace( '/([a-z])nn(?=\b(?:change|add|drop|update)\b)/i', '$1' . "\n\n", $text ) ?? $text;

		return $text;
	}

	/**
	 * Whether note text looks like collapsed newlines encoded as literal "nn".
	 */
	public static function looks_like_collapsed_newlines( string $value ): bool {
		$value = trim( $value );

		if ( '' === $value || str_contains( $value, "\n" ) || strlen( $value ) < 40 ) {
			return false;
		}

		if ( preg_match( '/:\s*nn[a-z]/', $value ) ) {
			return true;
		}

		if ( preg_match( '/[.!?\'"][a-z]*\s*nn\s*[A-Z]/', $value ) ) {
			return true;
		}

		if ( preg_match( '/[a-z]{4,}nn(?:Update|Change|Add|Drop|Set|Remove|Fix|About|Cyclone|Homepage)\b/', $value ) ) {
			return true;
		}

		return (bool) preg_match( '/[a-z]{4,}nn(?=[A-Z][a-z])/', $value );
	}

	/**
	 * Splits a note into one line per actionable instruction (bullets, paragraphs, or plain lines).
	 *
	 * @return list<string>
	 */
	public static function extract_instruction_lines( string $work_content ): array {
		$work_content = self::normalize_inbound_text( self::normalize_quotes( trim( $work_content ) ) );

		if ( '' === $work_content ) {
			return array();
		}

		$lines   = preg_split( '/\n/', $work_content ) ?: array();
		$bullets = array();

		foreach ( $lines as $line ) {
			$line = trim( $line );

			if ( preg_match( '/^(?:[-*•]|\d+[.)])\s+(.+)$/', $line, $matches ) ) {
				$bullets[] = trim( $matches[1] );
			}
		}

		if ( ! empty( $bullets ) ) {
			return self::dedupe_strings( $bullets );
		}

		$paragraphs = preg_split( '/\n\s*\n/', $work_content ) ?: array();

		if ( count( $paragraphs ) > 1 ) {
			$actions = array();
			$count   = count( $paragraphs );
			$i       = 0;

			while ( $i < $count ) {
				$paragraph = trim( preg_replace( '/[ \t]+/', ' ', str_replace( "\n", ' ', trim( $paragraphs[ $i ] ) ) ) );

				if ( preg_match( '/:$/', $paragraph ) && $i + 1 < $count ) {
					$next = trim( preg_replace( '/[ \t]+/', ' ', str_replace( "\n", ' ', trim( $paragraphs[ $i + 1 ] ) ) ) );

					if ( strlen( $next ) >= 3 ) {
						$actions[] = rtrim( $paragraph, ': ' ) . ': ' . $next;
						$i        += 2;
						continue;
					}
				}

				if ( strlen( $paragraph ) >= 6 ) {
					$actions[] = $paragraph;
				}

				++$i;
			}

			return self::dedupe_strings( $actions );
		}

		$raw_lines = array();

		foreach ( $lines as $line ) {
			$line = trim( $line );

			if ( '' !== $line ) {
				$raw_lines[] = $line;
			}
		}

		if ( count( $raw_lines ) >= 2 ) {
			return self::dedupe_strings( self::merge_heading_lines( $raw_lines ) );
		}

		return array();
	}

	/**
	 * @param list<string> $lines Non-empty trimmed lines.
	 * @return list<string>
	 */
	private static function merge_heading_lines( array $lines ): array {
		$merged = array();
		$count  = count( $lines );
		$i      = 0;

		while ( $i < $count ) {
			$line = $lines[ $i ];

			if ( preg_match( '/:$/', $line ) ) {
				$combined = rtrim( $line, ': ' );
				++$i;

				while ( $i < $count && ! preg_match( '/^(?:Update|Change|Add|Drop|Replace|Set|Remove|Fix|Move)\b/i', $lines[ $i ] ) && ! preg_match( '/:$/', $lines[ $i ] ) ) {
					$combined .= ': ' . $lines[ $i ];
					++$i;
				}

				$merged[] = $combined;
				continue;
			}

			$merged[] = $line;
			++$i;
		}

		return $merged;
	}

	/**
	 * @param list<string> $strings Candidate strings.
	 * @return list<string>
	 */
	private static function dedupe_strings( array $strings ): array {
		$unique = array();

		foreach ( $strings as $string ) {
			$string = trim( $string );

			if ( '' !== $string ) {
				$unique[] = $string;
			}
		}

		return array_values( array_unique( $unique ) );
	}

	/**
	 * Whether a line opens a new target section (home page, about us, product, etc.).
	 */
	public static function is_work_section_header_line( string $line ): bool {
		return null !== self::parse_work_section_header_line( $line );
	}

	/**
	 * @return array{target_label: string, inline_change: string}|null
	 */
	public static function parse_work_section_header_line( string $line ): ?array {
		$line = trim( $line );

		if ( '' === $line ) {
			return null;
		}

		$product_price_patterns = array(
			'/(?:^\d+\.\s*)?(?<label>.+?)\s*(?:→|->)\s*(?<change>.+)$/u',
			'/(?:^\d+\.\s*)?(?:change\s+)?(?:special\s+offer\s+)?price\s+of\s+(?<label>.+?)\s+to\s+(?<change>.+)$/iu',
			'/(?:^\d+\.\s*)?(?<label>.+?)\s*:\s*(?<change>(?:change\s+)?(?:special\s+offer\s+)?price\b.+)$/iu',
		);

		foreach ( $product_price_patterns as $pattern ) {
			if ( ! preg_match( $pattern, $line, $matches ) ) {
				continue;
			}

			$label  = self::normalize_product_section_label( trim( (string) ( $matches['label'] ?? '' ) ) );
			$change = trim( (string) ( $matches['change'] ?? '' ) );

			if ( '' === $label || '' === $change ) {
				continue;
			}

			if ( ! preg_match( '/\b(?:price|special\s+offer)\b/i', $line ) ) {
				continue;
			}

			if ( strlen( $change ) < 20 ) {
				$change = trim( preg_replace( '/^\d+\.\s*/', '', $line ) ?? $line );
			}

			return array(
				'target_label'  => $label,
				'inline_change' => $change,
			);
		}

		if ( ! str_contains( $line, ':' ) ) {
			return null;
		}

		$patterns = array(
			'/(?:^\d+\.\s*)?(?<label>.+?\sproduct)\s*:\s*(?<change>.*)$/iu',
			'/(?:^\d+\.\s*)?(?<label>\b(?:home\s*page|homepage|front\s*page))\s*:\s*(?<change>.*)$/iu',
			'/(?:^\d+\.\s*)?(?<label>\babout(?:\s+us)?(?:\s+page)?)\s*:\s*(?<change>.*)$/iu',
		);

		foreach ( $patterns as $pattern ) {
			if ( ! preg_match( $pattern, $line, $matches ) ) {
				continue;
			}

			$label = trim( (string) ( $matches['label'] ?? '' ) );

			if ( '' === $label ) {
				continue;
			}

			return array(
				'target_label'  => self::normalize_section_target_label( $label ),
				'inline_change' => trim( (string) ( $matches['change'] ?? '' ) ),
			);
		}

		return null;
	}

	/**
	 * Strips list numbering and noise from a product name in a price-change line.
	 */
	public static function normalize_product_section_label( string $label ): string {
		$label = trim( preg_replace( '/^\d+\.\s*/', '', $label ) ?? $label );
		$label = trim( preg_replace( '/\s+/', ' ', $label ) ?? $label );

		return $label;
	}

	/**
	 * @return string Normalized label such as "home page" or "Cyclone Electric Pump product".
	 */
	public static function normalize_section_target_label( string $label ): string {
		$label = trim( preg_replace( '/\s+/', ' ', $label ) ?? $label );

		if ( preg_match( '/\b(home\s*page|homepage|front\s*page)\b/i', $label, $matches ) ) {
			return strtolower( preg_replace( '/\s+/', ' ', trim( $matches[1] ) ) ?? 'home page' );
		}

		if ( preg_match( '/\babout(?:\s+us)?(?:\s+page)?\b/i', $label ) ) {
			return 'about us page';
		}

		return $label;
	}

	/**
	 * Groups a multi-target note into sections (e.g. home page, about us, product).
	 *
	 * @return list<array{target_label: string, scope_text: string, changes: list<string>}>
	 */
	public static function extract_work_sections( string $work_content ): array {
		$work_content = self::normalize_inbound_text( self::normalize_quotes( trim( $work_content ) ) );

		if ( '' === $work_content ) {
			return array();
		}

		$line_sections = self::extract_work_sections_from_lines( $work_content );

		if ( count( $line_sections ) >= 2 ) {
			return $line_sections;
		}

		return self::extract_work_sections_from_blocks( $work_content );
	}

	/**
	 * @return list<array{target_label: string, scope_text: string, changes: list<string>}>
	 */
	private static function extract_work_sections_from_lines( string $work_content ): array {
		$lines    = preg_split( '/\r?\n/', $work_content ) ?: array();
		$sections = array();
		$current  = null;

		foreach ( $lines as $line ) {
			$line = trim( $line );

			if ( '' === $line ) {
				continue;
			}

			$header = self::parse_work_section_header_line( $line );

			if ( null !== $header ) {
				if ( null !== $current && ! empty( $current['changes'] ) ) {
					$sections[] = self::finalize_work_section( $current );
				}

				$current = array(
					'target_label' => $header['target_label'],
					'changes'      => array(),
				);

				if ( '' !== $header['inline_change'] ) {
					$current['changes'][] = $header['inline_change'];
				}

				continue;
			}

			if ( null === $current ) {
				continue;
			}

			$current['changes'][] = $line;
		}

		if ( null !== $current && ! empty( $current['changes'] ) ) {
			$sections[] = self::finalize_work_section( $current );
		}

		return self::filter_valid_work_sections( $sections );
	}

	/**
	 * @return list<array{target_label: string, scope_text: string, changes: list<string>}>
	 */
	private static function extract_work_sections_from_blocks( string $work_content ): array {
		$blocks   = preg_split( '/\n\s*\n/', $work_content ) ?: array();
		$sections = array();
		$current  = null;

		foreach ( $blocks as $block ) {
			$block = trim( $block );

			if ( '' === $block ) {
				continue;
			}

			if ( preg_match( '/^([^\n]+):\s*$/', $block, $matches ) ) {
				$label = self::normalize_section_target_label( trim( $matches[1] ) );

				if ( null !== $current && ! empty( $current['changes'] ) ) {
					$sections[] = self::finalize_work_section( $current );
				}

				if ( null !== $current && empty( $current['changes'] ) ) {
					$current['target_label'] = $label;
				} else {
					$current = array(
						'target_label' => $label,
						'changes'      => array(),
					);
				}

				continue;
			}

			if ( null === $current ) {
				continue;
			}

			$current['changes'][] = $block;
		}

		if ( null !== $current && ! empty( $current['changes'] ) ) {
			$sections[] = self::finalize_work_section( $current );
		}

		return self::filter_valid_work_sections( $sections );
	}

	/**
	 * @param list<array{target_label: string, scope_text?: string, changes: list<string>}> $sections Draft sections.
	 * @return list<array{target_label: string, scope_text: string, changes: list<string>}>
	 */
	private static function filter_valid_work_sections( array $sections ): array {
		return array_values(
			array_filter(
				$sections,
				static function ( array $section ): bool {
					return '' !== trim( $section['target_label'] ) && ! empty( $section['changes'] );
				}
			)
		);
	}

	/**
	 * @param array{target_label: string, changes: list<string>} $section Draft section.
	 * @return array{target_label: string, scope_text: string, changes: list<string>}
	 */
	private static function finalize_work_section( array $section ): array {
		$changes = array_values(
			array_filter(
				array_map( 'trim', $section['changes'] ),
				static fn( string $change ): bool => '' !== $change
			)
		);

		return array(
			'target_label' => trim( $section['target_label'] ),
			'scope_text'   => implode( "\n\n", $changes ),
			'changes'      => $changes,
		);
	}

	/**
	 * Extracts copy-change tasks from natural language notes.
	 *
	 * @return list<array{intent: string, value: string}>
	 */
	public static function extract_copy_changes( string $work_content ): array {
		$text = self::normalize_inbound_text( self::normalize_quotes( trim( $work_content ) ) );

		if ( '' === $text ) {
			return array();
		}

		$tasks  = array();
		$chunks = self::split_change_clauses( $text );

		foreach ( $chunks as $chunk ) {
			$parsed = self::parse_change_clause( $chunk );

			if ( null !== $parsed ) {
				$tasks[] = $parsed;
			}
		}

		return self::dedupe_tasks( $tasks );
	}

	/**
	 * Whether AI/fallback tasks are too vague to be useful.
	 *
	 * @param list<array<string, mixed>> $tasks Task list.
	 */
	public static function tasks_are_too_vague( array $tasks, string $work_content ): bool {
		if ( empty( $tasks ) ) {
			return true;
		}

		if ( self::looks_like_reference_only( $work_content ) ) {
			return true;
		}

		if ( count( $tasks ) === 1 ) {
			$task   = $tasks[0];
			$intent = strtolower( (string) ( $task['intent'] ?? '' ) );
			$value  = trim( (string) ( $task['value'] ?? '' ) );

			if ( self::looks_like_reference_only( $value ) ) {
				return true;
			}

			if ( str_contains( $intent, 'meeting note reference' ) || str_contains( $intent, 'as documented there' ) ) {
				return true;
			}

			if ( strlen( $value ) < 20 && strlen( $work_content ) > 40 ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return list<string>
	 */
	private static function split_change_clauses( string $text ): array {
		$text = self::normalize_inbound_text( $text );

		$chunks = preg_split(
			'/\.\s+(?=(?:And|and|Also|also|We need|we need|Then|then)\s)/',
			$text
		);

		if ( ! is_array( $chunks ) || 1 === count( $chunks ) ) {
			$chunks = preg_split(
				'/\s+(?:And|and)\s+(?=the\s+\w+\s+(?:text|copy|headline|title|image|banner|section)\s+to\b)/',
				$text
			);
		}

		if ( ! is_array( $chunks ) || 1 === count( $chunks ) ) {
			$instructions = self::extract_instruction_lines( $text );

			if ( count( $instructions ) >= 2 ) {
				return $instructions;
			}
		}

		if ( ! is_array( $chunks ) ) {
			return array( $text );
		}

		$normalized = array();

		foreach ( $chunks as $chunk ) {
			$chunk = trim( $chunk, " \t\n\r\0\x0B.," );

			if ( '' !== $chunk ) {
				$normalized[] = $chunk;
			}
		}

		return ! empty( $normalized ) ? $normalized : array( $text );
	}

	/**
	 * @return array{intent: string, value: string}|null
	 */
	private static function parse_change_clause( string $clause ): ?array {
		$patterns = array(
			'/(?:update|change|set|replace)\s+(?:the\s+)?(.+?)\s+to[:\s]+["“]([^"”]+)["”]/iu',
			'/(?:the\s+)?(.+?)\s+to[:\s]+["“]([^"”]+)["”]/iu',
			'/(?:update|change|set|replace)\s+(?:the\s+)?(.+?)\s+to[:\s]+([^\n.]+?)(?:\.|$)/iu',
		);

		foreach ( $patterns as $pattern ) {
			if ( ! preg_match( $pattern, $clause, $matches ) ) {
				continue;
			}

			$element = trim( preg_replace( '/\s+/', ' ', $matches[1] ) );
			$value   = trim( $matches[2], " \t\n\r\0\x0B.,\"'“”" );

			if ( '' === $element || '' === $value ) {
				continue;
			}

			$element = preg_replace( '/^(?:on the homepage,?\s*)?(?:we need to\s*)?/i', '', $element ) ?? $element;
			$element = ucfirst( trim( $element ) );

			return array(
				'intent' => sprintf(
					/* translators: 1: element name, 2: new value */
					__( 'Update %1$s to "%2$s"', 'notesync-ai-notes-to-tasks' ),
					$element,
					$value
				),
				'value'  => $value,
			);
		}

		return null;
	}

	/**
	 * @param list<array{intent: string, value: string}> $tasks Tasks.
	 * @return list<array{intent: string, value: string}>
	 */
	private static function dedupe_tasks( array $tasks ): array {
		$seen    = array();
		$unique  = array();

		foreach ( $tasks as $task ) {
			$key = strtolower( $task['intent'] . '|' . $task['value'] );

			if ( isset( $seen[ $key ] ) ) {
				continue;
			}

			$seen[ $key ] = true;
			$unique[]     = $task;
		}

		return $unique;
	}

	private static function normalize_quotes( string $text ): string {
		return str_replace( array( '“', '”', '‘', '’' ), array( '"', '"', "'", "'" ), $text );
	}
}
