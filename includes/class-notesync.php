<?php
/**
 * Main plugin bootstrap.
 *
 * @package NoteSync
 */

defined( 'ABSPATH' ) || exit;

require_once NOTESYNC_PLUGIN_DIR . 'includes/class-setup.php';
require_once NOTESYNC_PLUGIN_DIR . 'includes/class-rest-api.php';
require_once NOTESYNC_PLUGIN_DIR . 'includes/class-branding.php';
require_once NOTESYNC_PLUGIN_DIR . 'includes/class-ai-prompt.php';
require_once NOTESYNC_PLUGIN_DIR . 'includes/class-note-parser.php';
require_once NOTESYNC_PLUGIN_DIR . 'includes/class-webhook-payload.php';
require_once NOTESYNC_PLUGIN_DIR . 'includes/class-ai-capture.php';
require_once NOTESYNC_PLUGIN_DIR . 'includes/class-migration.php';
require_once NOTESYNC_PLUGIN_DIR . 'includes/class-ai-provider.php';
require_once NOTESYNC_PLUGIN_DIR . 'includes/class-post-type.php';
require_once NOTESYNC_PLUGIN_DIR . 'includes/class-woocommerce-integration.php';
require_once NOTESYNC_PLUGIN_DIR . 'includes/class-task-processor.php';
require_once NOTESYNC_PLUGIN_DIR . 'includes/class-hud.php';
require_once NOTESYNC_PLUGIN_DIR . 'includes/class-hud-rest.php';
require_once NOTESYNC_PLUGIN_DIR . 'includes/class-target-assigner.php';
require_once NOTESYNC_PLUGIN_DIR . 'includes/class-inbox-rest.php';
require_once NOTESYNC_PLUGIN_DIR . 'includes/class-board.php';
require_once NOTESYNC_PLUGIN_DIR . 'includes/class-board-rest.php';
require_once NOTESYNC_PLUGIN_DIR . 'includes/class-board-theme.php';
require_once NOTESYNC_PLUGIN_DIR . 'admin/class-admin-inbox.php';

/**
 * Coordinates plugin initialization.
 */
final class NoteSync_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * @var NoteSync_AI_Provider
	 */
	public NoteSync_AI_Provider $ai;

	/**
	 * @var NoteSync_Post_Type
	 */
	public NoteSync_Post_Type $post_type;

	/**
	 * @var NoteSync_Task_Processor
	 */
	public NoteSync_Task_Processor $processor;

	/**
	 * @var NoteSync_HUD
	 */
	public NoteSync_HUD $hud;

	/**
	 * @var NoteSync_HUD_REST
	 */
	public NoteSync_HUD_REST $hud_rest;

	/**
	 * @var NoteSync_Inbox_REST
	 */
	public NoteSync_Inbox_REST $inbox_rest;

	/**
	 * @var NoteSync_Board_REST
	 */
	public NoteSync_Board_REST $board_rest;

	/**
	 * @var NoteSync_Migration
	 */
	public NoteSync_Migration $migration;

	/**
	 * @var NoteSync_Admin_Inbox
	 */
	public NoteSync_Admin_Inbox $admin;

	/**
	 * Returns the singleton instance.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Registers hooks.
	 */
	private function __construct() {
		$this->migration  = new NoteSync_Migration();
		$this->ai         = new NoteSync_AI_Provider();
		$this->post_type  = new NoteSync_Post_Type();
		$this->processor  = new NoteSync_Task_Processor();
		$this->hud        = new NoteSync_HUD();
		$this->hud_rest   = new NoteSync_HUD_REST();
		$this->inbox_rest = new NoteSync_Inbox_REST();
		$this->board_rest = new NoteSync_Board_REST();
		$this->admin      = new NoteSync_Admin_Inbox();

		add_filter( 'wp_ai_client_default_request_timeout', array( $this, 'filter_ai_request_timeout' ) );

		$this->migration->register_hooks();
		add_action( 'init', array( $this->post_type, 'register' ) );
		add_action( 'rest_api_init', array( $this->hud_rest, 'register_routes' ) );
		add_action( 'rest_api_init', array( $this->inbox_rest, 'register_routes' ) );
		add_action( 'rest_api_init', array( $this->board_rest, 'register_routes' ) );
		$this->hud->register_hooks();
		add_action( 'admin_menu', array( $this->admin, 'register_menu' ) );
		$this->admin->register_admin_hooks();
	}

	/**
	 * Allows enough time for structured AI calls during ticket processing.
	 *
	 * @param float $timeout Default timeout in seconds.
	 */
	public function filter_ai_request_timeout( float $timeout ): float {
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return max( $timeout, 120.0 );
		}

		return $timeout;
	}
}
