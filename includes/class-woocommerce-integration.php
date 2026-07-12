<?php
/**
 * WooCommerce field targeting for NoteSync tasks.
 *
 * @package NoteSync
 */

defined( 'ABSPATH' ) || exit;

/**
 * Maps product tasks to WooCommerce admin fields and enriches task metadata.
 */
class NoteSync_WooCommerce_Integration {

	/**
	 * Whether WooCommerce is available.
	 */
	public static function is_active(): bool {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * Whether a post ID is a WooCommerce product.
	 */
	public static function is_product( int $post_id ): bool {
		return self::is_active() && 'product' === get_post_type( $post_id );
	}

	/**
	 * @return array<string, array{
	 *     selector: string,
	 *     tab: ?string,
	 *     label: string,
	 *     type: string,
	 *     keywords: list<string>
	 * }>
	 */
	public static function get_field_map(): array {
		return array(
			'regular_price'     => array(
				'selector' => '#_regular_price',
				'tab'      => 'general',
				'label'    => __( 'Regular price', 'notesync-ai-notes-to-tasks' ),
				'type'     => 'price',
				'keywords' => array( 'regular price', 'price', 'rrp', 'cost' ),
			),
			'sale_price'        => array(
				'selector' => '#_sale_price',
				'tab'      => 'general',
				'label'    => __( 'Sale price', 'notesync-ai-notes-to-tasks' ),
				'type'     => 'price',
				'keywords' => array( 'sale price', 'discount price', 'promo price' ),
			),
			'short_description' => array(
				'selector' => '#excerpt',
				'tab'      => 'general',
				'label'    => __( 'Short description', 'notesync-ai-notes-to-tasks' ),
				'type'     => 'text',
				'keywords' => array( 'short description', 'excerpt', 'product summary' ),
			),
			'description'       => array(
				'selector' => '#content',
				'tab'      => null,
				'label'    => __( 'Description', 'notesync-ai-notes-to-tasks' ),
				'type'     => 'text',
				'keywords' => array( 'description', 'long description', 'product description' ),
			),
			'sku'               => array(
				'selector' => '#_sku',
				'tab'      => 'inventory',
				'label'    => __( 'SKU', 'notesync-ai-notes-to-tasks' ),
				'type'     => 'text',
				'keywords' => array( 'sku', 'stock keeping unit' ),
			),
			'stock_quantity'    => array(
				'selector' => '#_stock',
				'tab'      => 'inventory',
				'label'    => __( 'Stock quantity', 'notesync-ai-notes-to-tasks' ),
				'type'     => 'text',
				'keywords' => array( 'stock', 'inventory', 'quantity' ),
			),
		);
	}

	/**
	 * Field map formatted for the HUD JavaScript runtime.
	 *
	 * @return array<string, array{selector: string, tab: ?string, label: string, type: string}>
	 */
	public static function get_field_map_for_js(): array {
		$map = array();

		foreach ( self::get_field_map() as $key => $field ) {
			$map[ $key ] = array(
				'selector' => $field['selector'],
				'tab'      => $field['tab'],
				'label'    => $field['label'],
				'type'     => $field['type'],
			);
		}

		return $map;
	}

	/**
	 * Enriches each task with WooCommerce selector and tab metadata.
	 *
	 * @param list<array<string, mixed>> $tasks     Task checklist.
	 * @param int                        $target_id Product post ID.
	 * @return list<array<string, mixed>>
	 */
	public static function enrich_tasks( array $tasks, int $target_id ): array {
		if ( ! self::is_product( $target_id ) ) {
			return $tasks;
		}

		return array_map(
			static function ( array $task ) use ( $target_id ): array {
				return self::enrich_task( $task, $target_id );
			},
			$tasks
		);
	}

	/**
	 * @param array<string, mixed> $task      Task payload.
	 * @param int                  $target_id Product post ID.
	 * @return array<string, mixed>
	 */
	public static function enrich_task( array $task, int $target_id ): array {
		if ( ! self::is_product( $target_id ) ) {
			return $task;
		}

		$field_key = isset( $task['field'] ) ? sanitize_key( (string) $task['field'] ) : '';
		$selector  = isset( $task['selector'] ) ? sanitize_text_field( (string) $task['selector'] ) : '';
		$field_map = self::get_field_map();

		if ( '' === $field_key && '' !== $selector ) {
			$field_key = self::field_key_for_selector( $selector, $field_map );
		}

		if ( '' === $field_key ) {
			$field_key = self::guess_field_key( $task, $field_map );
		}

		if ( '' !== $field_key && isset( $field_map[ $field_key ] ) ) {
			$field = $field_map[ $field_key ];

			if ( '' === $selector ) {
				$task['selector'] = $field['selector'];
			}

			$task['field']    = $field_key;
			$task['woo_tab']  = $field['tab'];
			$task['field_label'] = $field['label'];

			if ( empty( $task['type'] ) || 'text' === $task['type'] ) {
				$task['type'] = $field['type'];
			}
		}

		/**
		 * Filters a WooCommerce task after selector enrichment.
		 *
		 * @param array<string, mixed> $task      Task payload.
		 * @param int                  $target_id Product post ID.
		 */
		return apply_filters( 'notesync_enrich_woocommerce_task', $task, $target_id );
	}

	/**
	 * AI prompt appendix when product candidates are present.
	 *
	 * @param list<array{id: int, title: string, post_type: string}> $candidates Candidate posts.
	 */
	public static function get_ai_prompt_appendix( array $candidates ): string {
		$has_product = false;

		foreach ( $candidates as $candidate ) {
			if ( 'product' === ( $candidate['post_type'] ?? '' ) ) {
				$has_product = true;
				break;
			}
		}

		if ( ! $has_product || ! self::is_active() ) {
			return '';
		}

		return ' For WooCommerce product changes, set type to price for pricing updates and include selectors: ' .
			'#_regular_price for regular price, #_sale_price for sale price, #excerpt for short description, ' .
			'#content for long description, #_sku for SKU, #_stock for stock quantity. ' .
			'Prefer numeric values without currency symbols for price tasks.';
	}

	/**
	 * @param string $selector  CSS selector.
	 * @param array  $field_map Field registry.
	 */
	private static function field_key_for_selector( string $selector, array $field_map ): string {
		foreach ( $field_map as $key => $field ) {
			if ( $field['selector'] === $selector ) {
				return $key;
			}
		}

		return '';
	}

	/**
	 * @param array<string, mixed> $task      Task payload.
	 * @param array                $field_map Field registry.
	 */
	private static function guess_field_key( array $task, array $field_map ): string {
		$haystack = strtolower(
			trim(
				(string) ( $task['intent'] ?? '' ) . ' ' .
				(string) ( $task['value'] ?? '' ) . ' ' .
				(string) ( $task['type'] ?? '' )
			)
		);

		if ( 'price' === ( $task['type'] ?? '' ) ) {
			if ( str_contains( $haystack, 'sale' ) ) {
				return 'sale_price';
			}

			return 'regular_price';
		}

		$best_key   = '';
		$best_score = 0;

		foreach ( $field_map as $key => $field ) {
			foreach ( $field['keywords'] as $keyword ) {
				if ( str_contains( $haystack, strtolower( $keyword ) ) ) {
					$score = strlen( $keyword );

					if ( $score > $best_score ) {
						$best_score = $score;
						$best_key   = $key;
					}
				}
			}
		}

		return $best_key;
	}
}
