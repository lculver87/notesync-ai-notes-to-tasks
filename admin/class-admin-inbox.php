<?php
/**
 * NoteSync Inbox admin screen.
 *
 * @package NoteSync
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the ticketing dashboard and plugin settings.
 */
class NoteSync_Admin_Inbox {

	/**
	 * Registers the inbox menu page.
	 */
	public function register_menu(): void {
		add_menu_page(
			__( 'NoteSync', 'notesync-ai-notes-to-tasks' ),
			__( 'NoteSync', 'notesync-ai-notes-to-tasks' ),
			'edit_posts',
			'notesync-inbox',
			array( $this, 'render_inbox' ),
			$this->get_menu_icon(),
			58
		);

		add_submenu_page(
			'notesync-inbox',
			__( 'Archive', 'notesync-ai-notes-to-tasks' ),
			__( 'Archive', 'notesync-ai-notes-to-tasks' ),
			'edit_posts',
			'notesync-archive',
			array( $this, 'render_archive' )
		);

		add_submenu_page(
			'notesync-inbox',
			__( 'Settings', 'notesync-ai-notes-to-tasks' ),
			__( 'Settings', 'notesync-ai-notes-to-tasks' ),
			'manage_options',
			'notesync-settings',
			array( $this, 'render_settings' )
		);
	}

	/**
	 * Admin sidebar menu icon (base64 SVG data URI).
	 */
	private function get_menu_icon(): string {
		return NoteSync_Branding::menu_icon_data_uri();
	}

	/**
	 * Registers admin assets and body classes for all NoteSync screens.
	 */
	public function register_admin_hooks(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'admin_body_class', array( $this, 'filter_admin_body_class' ) );
		add_action( 'admin_notices', array( $this, 'render_setup_notice' ) );
		add_action( 'admin_notices', array( $this, 'render_inbox_notice' ) );
		add_action( 'admin_post_notesync_retry_ticket', array( $this, 'handle_retry_ticket' ) );
		add_action( 'admin_post_notesync_update_note', array( $this, 'handle_update_note' ) );
		add_action( 'admin_post_notesync_delete_ticket', array( $this, 'handle_delete_ticket' ) );
		add_action( 'admin_post_notesync_archive_ticket', array( $this, 'handle_archive_ticket' ) );
		add_action( 'admin_post_notesync_archive_complete', array( $this, 'handle_archive_complete' ) );
		add_action( 'admin_post_notesync_unarchive_ticket', array( $this, 'handle_unarchive_ticket' ) );
	}

	/**
	 * Enqueues admin styles on NoteSync screens.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( ! $this->is_notesync_admin_screen( $hook_suffix ) ) {
			return;
		}

		wp_enqueue_style(
			'notesync-admin',
			NOTESYNC_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			NOTESYNC_VERSION
		);

		wp_add_inline_style(
			'notesync-admin',
			'body.notesync-admin{' . NoteSync_Board_Theme::css_variables_attr() . '}'
		);

		$notesync_hooks = $this->get_notesync_admin_hooks();

		if ( in_array( $hook_suffix, array( 'toplevel_page_notesync-inbox', 'notesync_page_notesync-archive' ), true ) ) {
			wp_enqueue_script(
				'notesync-admin-inbox',
				NOTESYNC_PLUGIN_URL . 'assets/js/admin-inbox.js',
				array(),
				NOTESYNC_VERSION,
				true
			);
		}

		if ( 'toplevel_page_notesync-inbox' === $hook_suffix ) {
			wp_add_inline_style(
				'notesync-admin',
				'body.notesync-board-admin{' . NoteSync_Board_Theme::css_variables_attr() . '}'
			);

			wp_enqueue_script(
				'notesync-admin-board-aurora',
				NOTESYNC_PLUGIN_URL . 'assets/js/admin-board-aurora.js',
				array( 'notesync-admin-inbox' ),
				NOTESYNC_VERSION,
				true
			);

			$columns = NoteSync_Board::get_columns();
			$setup   = NoteSync_Setup::get_status();

			wp_localize_script(
				'notesync-admin-inbox',
				'notesyncInbox',
				array(
					'restUrl'    => esc_url_raw( trailingslashit( rest_url( NoteSync_REST_API::NAMESPACE ) ) ),
					'nonce'      => wp_create_nonce( 'wp_rest' ),
					'columns'    => $columns,
					'minColumns' => NoteSync_Board::MIN_COLUMNS,
					'maxColumns' => NoteSync_Board::MAX_COLUMNS,
					'canManage'  => current_user_can( 'manage_options' ),
					'strings'    => array(
						'assign'              => __( 'Assign', 'notesync-ai-notes-to-tasks' ),
						'reassign'            => __( 'Reassign', 'notesync-ai-notes-to-tasks' ),
						'targetLabel'         => __( 'Target', 'notesync-ai-notes-to-tasks' ),
						'unassigned'          => __( 'Unassigned', 'notesync-ai-notes-to-tasks' ),
						'searchPlaceholder'   => __( 'Search posts…', 'notesync-ai-notes-to-tasks' ),
						'loading'             => __( 'Loading…', 'notesync-ai-notes-to-tasks' ),
						'empty'               => __( 'No matching posts.', 'notesync-ai-notes-to-tasks' ),
						'loadError'           => __( 'Could not load posts.', 'notesync-ai-notes-to-tasks' ),
						'saveError'           => __( 'Could not assign that post.', 'notesync-ai-notes-to-tasks' ),
						'clearTarget'         => __( 'Clear assignment', 'notesync-ai-notes-to-tasks' ),
						'markComplete'        => __( 'Mark task complete', 'notesync-ai-notes-to-tasks' ),
						'markIncomplete'      => __( 'Mark task incomplete', 'notesync-ai-notes-to-tasks' ),
						'taskToggleError'     => __( 'Could not update that task.', 'notesync-ai-notes-to-tasks' ),
						'allTasksDone'        => __( 'All tasks completed', 'notesync-ai-notes-to-tasks' ),
						'moveError'           => __( 'Could not move that ticket.', 'notesync-ai-notes-to-tasks' ),
						'columnSaveError'     => __( 'Could not save board columns.', 'notesync-ai-notes-to-tasks' ),
						'addColumn'           => __( 'Add column', 'notesync-ai-notes-to-tasks' ),
						'maxColumns'          => __( 'Maximum columns reached.', 'notesync-ai-notes-to-tasks' ),
						'columnTitlePrompt'   => __( 'Column name', 'notesync-ai-notes-to-tasks' ),
						'columnRenamePrompt'  => __( 'Rename column', 'notesync-ai-notes-to-tasks' ),
						'columnDeleteConfirm' => __( 'Delete this column? Tickets in it will move to the first column.', 'notesync-ai-notes-to-tasks' ),
						'columnDeleteBlocked' => __( 'The board must keep at least one column.', 'notesync-ai-notes-to-tasks' ),
						'columnMoveBlocked'   => __( 'This column cannot move further in that direction.', 'notesync-ai-notes-to-tasks' ),
						'themeColors'         => __( 'Colours', 'notesync-ai-notes-to-tasks' ),
						'themeSave'           => __( 'Save colours', 'notesync-ai-notes-to-tasks' ),
						'themeSaved'          => __( 'Saved', 'notesync-ai-notes-to-tasks' ),
						'themeSaveError'      => __( 'Could not save board colours.', 'notesync-ai-notes-to-tasks' ),
						'autoTicketsGenerate' => __( 'Generate tickets', 'notesync-ai-notes-to-tasks' ),
						'autoTicketsConfirm'  => __( 'Submit tickets', 'notesync-ai-notes-to-tasks' ),
						'autoTicketsBack'     => __( 'Back', 'notesync-ai-notes-to-tasks' ),
						'autoTicketsEmpty'    => __( 'No tickets were generated from that note.', 'notesync-ai-notes-to-tasks' ),
						'autoTicketsError'    => __( 'Could not generate tickets from that note.', 'notesync-ai-notes-to-tasks' ),
						'autoTicketsConfirmError' => __( 'Could not add tickets to the board.', 'notesync-ai-notes-to-tasks' ),
						'autoTicketsLoadingAnalyze' => __( 'Analysing note…', 'notesync-ai-notes-to-tasks' ),
						'autoTicketsLoadingIdentify' => __( 'Identifying pages and tasks…', 'notesync-ai-notes-to-tasks' ),
						'autoTicketsLoadingMatch' => __( 'Matching pages and posts…', 'notesync-ai-notes-to-tasks' ),
						'autoTicketsSubmitting' => __( 'Submitting tickets…', 'notesync-ai-notes-to-tasks' ),
						'autoTicketsPreviewIntro' => __( 'Review each ticket, assign a page or post, edit tasks, then submit.', 'notesync-ai-notes-to-tasks' ),
						'autoTicketsTicketTitle' => __( 'Ticket title', 'notesync-ai-notes-to-tasks' ),
						'autoTicketsPageLabel' => __( 'Page or post', 'notesync-ai-notes-to-tasks' ),
						'autoTicketsAssignPage' => __( 'Click to assign page or post', 'notesync-ai-notes-to-tasks' ),
						'autoTicketsInclude' => __( 'Include this ticket', 'notesync-ai-notes-to-tasks' ),
						'addTicket'           => __( 'Add ticket', 'notesync-ai-notes-to-tasks' ),
						'createTicket'        => __( 'Create ticket', 'notesync-ai-notes-to-tasks' ),
						'createTicketError'   => __( 'Could not create that ticket.', 'notesync-ai-notes-to-tasks' ),
						'addTask'             => __( 'Add', 'notesync-ai-notes-to-tasks' ),
						'addTaskRow'          => __( '+ Add task', 'notesync-ai-notes-to-tasks' ),
						'organizeTasks'       => __( 'Organise with AI', 'notesync-ai-notes-to-tasks' ),
						'organizeError'       => __( 'Could not organise those tasks.', 'notesync-ai-notes-to-tasks' ),
						'extractTasks'        => __( 'Extract tasks with AI', 'notesync-ai-notes-to-tasks' ),
						'extractTasksLabel'   => __( 'Extract tasks with AI', 'notesync-ai-notes-to-tasks' ),
						'extractTasksError'   => __( 'Could not extract tasks from those notes.', 'notesync-ai-notes-to-tasks' ),
						'extractingTasks'     => __( 'Extracting tasks…', 'notesync-ai-notes-to-tasks' ),
						'removeTask'          => __( 'Remove task', 'notesync-ai-notes-to-tasks' ),
						'removeTaskConfirm'   => __( 'Remove this task?', 'notesync-ai-notes-to-tasks' ),
						'editTask'            => __( 'Edit task', 'notesync-ai-notes-to-tasks' ),
						'saveTask'            => __( 'Save', 'notesync-ai-notes-to-tasks' ),
						'cancelTaskEdit'      => __( 'Cancel', 'notesync-ai-notes-to-tasks' ),
						'proposedValue'       => __( 'Proposed value', 'notesync-ai-notes-to-tasks' ),
						'taskIntentLabel'     => __( 'Task description', 'notesync-ai-notes-to-tasks' ),
						'taskValueLabel'      => __( 'Value', 'notesync-ai-notes-to-tasks' ),
						'taskPreviewIntro'    => __( 'Review each task before confirming. Edit the description or value as needed.', 'notesync-ai-notes-to-tasks' ),
						'confirmExtractTasks' => __( 'Add these tasks', 'notesync-ai-notes-to-tasks' ),
						'cancelExtractTasks'  => __( 'Cancel', 'notesync-ai-notes-to-tasks' ),
						'addTasks'            => __( 'Add tasks', 'notesync-ai-notes-to-tasks' ),
						'tasksLabel'          => __( 'Tasks', 'notesync-ai-notes-to-tasks' ),
						'ticketTitleRequired' => __( 'Ticket title is required.', 'notesync-ai-notes-to-tasks' ),
						'newTaskPlaceholder'  => __( 'Task description', 'notesync-ai-notes-to-tasks' ),
						'noTasksYet'          => __( 'No tasks yet', 'notesync-ai-notes-to-tasks' ),
						'dropHere'            => __( 'Drop tickets here', 'notesync-ai-notes-to-tasks' ),
						'descriptionLabel'    => __( 'Description', 'notesync-ai-notes-to-tasks' ),
						'descriptionPlaceholder' => __( 'Add context for this ticket…', 'notesync-ai-notes-to-tasks' ),
						'descriptionSaveError' => __( 'Could not save that description.', 'notesync-ai-notes-to-tasks' ),
						'ticketDetailError'   => __( 'Could not load that ticket.', 'notesync-ai-notes-to-tasks' ),
						'pageUnassigned'      => __( 'Unassigned', 'notesync-ai-notes-to-tasks' ),
						'aiReady'             => $setup['ai_ready'] ?? false,
						'aiRequiredTooltip'   => __( 'Connect an AI provider under Settings → Connectors to use this feature.', 'notesync-ai-notes-to-tasks' ),
						'connectorsUrl'       => notesync()->ai->get_connectors_admin_url(),
					),
				)
			);
		}

		if ( in_array( $hook_suffix, $notesync_hooks, true ) ) {
			wp_enqueue_script(
				'notesync-admin-copy',
				NOTESYNC_PLUGIN_URL . 'assets/js/admin-copy.js',
				array(),
				NOTESYNC_VERSION,
				true
			);

			wp_localize_script(
				'notesync-admin-copy',
				'notesyncAdmin',
				array(
					'copiedLabel'     => __( 'Copied!', 'notesync-ai-notes-to-tasks' ),
					'copyFailedLabel' => __( 'Could not copy to clipboard. Select the text and copy manually.', 'notesync-ai-notes-to-tasks' ),
				)
			);
		}
	}

	/**
	 * Shows a setup reminder on NoteSync admin pages.
	 */
	public function render_setup_notice(): void {
		if ( ! $this->is_notesync_screen() ) {
			return;
		}

		$setup = NoteSync_Setup::get_status();

		if ( $setup['ai_ready'] ) {
			return;
		}

		echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'NoteSync needs an AI provider.', 'notesync-ai-notes-to-tasks' ) . '</strong> ';
		printf(
			/* translators: %s: settings URL */
			wp_kses_post( __( 'Add an OpenAI, Anthropic, or Google Gemini API key under <a href="%s">Settings → Connectors</a> to generate tickets from your notes.', 'notesync-ai-notes-to-tasks' ) ),
			esc_url( notesync()->ai->get_connectors_admin_url() )
		);
		echo '</p></div>';
	}

	/**
	 * Primary page heading for WordPress (notices anchor after the first h1 in .wrap).
	 */
	public function render_page_heading_h1( string $title ): void {
		echo '<h1 class="screen-reader-text">' . esc_html( $title ) . '</h1>';
	}

	/**
	 * Adds a body class on the board screen for full-page aurora styling.
	 *
	 * @param string $classes Space-separated admin body classes.
	 */
	public function filter_admin_body_class( string $classes ): string {
		$page = $this->get_current_notesync_page();

		if ( ! in_array( $page, $this->get_notesync_admin_pages(), true ) ) {
			return $classes;
		}

		$classes .= ' notesync-admin';

		if ( 'notesync-inbox' === $page ) {
			$classes .= ' notesync-board-admin';

			$theme = NoteSync_Board_Theme::get_theme();

			if ( empty( $theme['aurora_enabled'] ) ) {
				$classes .= ' notesync-board--plain';
			}
		}

		return $classes;
	}

	/**
	 * PlumPlot-style aurora layers behind the board.
	 */
	private function render_board_aurora(): void {
		$positions = array(
			array( 'top:5%;left:-10%;', 1 ),
			array( 'top:40%;left:45%;', 2 ),
			array( 'top:55%;left:15%;', 3 ),
			array( 'top:10%;left:55%;', 4 ),
			array( 'top:70%;left:60%;', 5 ),
			array( 'top:20%;left:25%;', 6 ),
			array( 'top:35%;left:-5%;', 7 ),
		);
		?>
		<div class="notesync-aurora" aria-hidden="true">
			<?php foreach ( $positions as $position ) : ?>
				<?php
				$style = $position[0];
				$index = (int) $position[1];
				?>
				<div class="notesync-aurora__layer" style="<?php echo esc_attr( $style ); ?>" data-aurora-blob>
					<div class="notesync-aurora__blob notesync-aurora__blob--<?php echo esc_attr( (string) $index ); ?>"></div>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Toolbar dropdown for board color schemes and custom tuning.
	 */
	private function render_board_theme_dropdown(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$theme          = NoteSync_Board_Theme::get_theme();
		$active_preset  = NoteSync_Board_Theme::detect_active_preset();
		?>
		<details class="notesync-board-theme-dropdown" id="notesync-board-theme-dropdown">
			<summary
				class="notesync-inbox-btn notesync-inbox-btn--ghost notesync-inbox-btn--compact notesync-board-theme-dropdown__trigger"
				aria-haspopup="true"
			>
				<?php esc_html_e( 'Colours', 'notesync-ai-notes-to-tasks' ); ?>
			</summary>
			<div class="notesync-board-theme" id="notesync-board-theme-panel" role="dialog" aria-label="<?php esc_attr_e( 'Board colours', 'notesync-ai-notes-to-tasks' ); ?>">
				<label class="notesync-board-theme__preset-select">
					<span><?php esc_html_e( 'Colour scheme', 'notesync-ai-notes-to-tasks' ); ?></span>
					<select data-theme-preset-select>
						<option value="" <?php selected( '', $active_preset ); ?>><?php esc_html_e( 'Custom', 'notesync-ai-notes-to-tasks' ); ?></option>
						<?php foreach ( NoteSync_Board_Theme::presets() as $preset ) : ?>
							<option value="<?php echo esc_attr( (string) $preset['id'] ); ?>" <?php selected( (string) $preset['id'], $active_preset ); ?>>
								<?php echo esc_html( (string) $preset['label'] ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="notesync-board-theme__field">
					<span><?php esc_html_e( 'Background', 'notesync-ai-notes-to-tasks' ); ?></span>
					<input type="color" data-theme-base value="<?php echo esc_attr( (string) $theme['base'] ); ?>" />
				</label>
				<label class="notesync-board-theme__field">
					<span><?php esc_html_e( 'Accent', 'notesync-ai-notes-to-tasks' ); ?></span>
					<input type="color" data-theme-accent value="<?php echo esc_attr( (string) $theme['accent'] ); ?>" />
				</label>
				<label class="notesync-board-theme__field notesync-board-theme__field--range">
					<span><?php esc_html_e( 'Glass opacity', 'notesync-ai-notes-to-tasks' ); ?></span>
					<input type="range" min="0.25" max="1" step="0.01" data-theme-glass value="<?php echo esc_attr( (string) $theme['glass'] ); ?>" />
				</label>
				<div class="notesync-board-theme__aurora-grid">
					<?php foreach ( $theme['aurora'] as $index => $color ) : ?>
						<label class="notesync-board-theme__swatch">
							<span class="screen-reader-text"><?php
								/* translators: %d: aurora colour swatch number */
								echo esc_html( sprintf( __( 'Aurora %d', 'notesync-ai-notes-to-tasks' ), $index + 1 ) );
							?></span>
							<input type="color" data-theme-aurora value="<?php echo esc_attr( (string) $color ); ?>" />
						</label>
					<?php endforeach; ?>
				</div>
				<button type="button" class="notesync-inbox-btn notesync-inbox-btn--primary notesync-board-theme__save" data-theme-save>
					<?php esc_html_e( 'Save colours', 'notesync-ai-notes-to-tasks' ); ?>
				</button>
			</div>
		</details>
		<?php
	}

	/**
	 * Renders the Kanban board.
	 */
	public function render_inbox(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to access the NoteSync board.', 'notesync-ai-notes-to-tasks' ) );
		}

		$setup   = NoteSync_Setup::get_status();
		$columns = NoteSync_Board::get_columns();
		$tickets = notesync()->post_type->get_board_tickets( 200 );
		$grouped = NoteSync_Board::group_tickets_by_column( $tickets );
		$modal   = isset( $_GET['notesync_modal'] ) ? sanitize_key( wp_unslash( (string) $_GET['notesync_modal'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$theme_attr = NoteSync_Board_Theme::css_variables_attr();
		$theme      = NoteSync_Board_Theme::get_theme();
		$plain      = empty( $theme['aurora_enabled'] );

		?>
		<div class="wrap notesync-wrap notesync-wrap--inbox notesync-wrap--board<?php echo $plain ? ' notesync-board--plain' : ''; ?>" style="<?php echo esc_attr( $theme_attr ); ?>">
			<?php $this->render_page_heading_h1( __( 'NoteSync', 'notesync-ai-notes-to-tasks' ) ); ?>
			<?php $this->render_board_aurora(); ?>

			<div class="notesync-board-shell">
				<header class="notesync-board-toolbar">
					<div class="notesync-board-toolbar__brand">
						<?php NoteSync_Branding::render_mark( array( 'class' => 'notesync-brand-mark notesync-brand-mark--toolbar' ) ); ?>
						<div class="notesync-board-toolbar__titles">
							<span class="notesync-board-toolbar__title"><?php esc_html_e( 'NoteSync', 'notesync-ai-notes-to-tasks' ); ?></span>
							<span class="notesync-board-toolbar__tagline"><?php esc_html_e( 'Create work tickets from your notes using AI', 'notesync-ai-notes-to-tasks' ); ?></span>
						</div>
					</div>
					<div class="notesync-board-toolbar__actions">
						<?php if ( current_user_can( 'edit_posts' ) ) : ?>
							<?php
							$ai_tooltip = __( 'Connect an AI provider under Settings → Connectors to generate tickets from your notes.', 'notesync-ai-notes-to-tasks' );
							?>
							<?php if ( ! $setup['ai_ready'] ) : ?>
								<span class="notesync-ai-feature-wrap" title="<?php echo esc_attr( $ai_tooltip ); ?>">
							<?php endif; ?>
							<button
								type="button"
								class="notesync-inbox-btn notesync-inbox-btn--primary notesync-inbox-btn--compact<?php echo $setup['ai_ready'] ? '' : ' is-disabled'; ?>"
								data-notesync-open-modal="auto-tickets"
								data-requires-ai="1"
								<?php disabled( ! $setup['ai_ready'] ); ?>
								<?php echo $setup['ai_ready'] ? 'title="' . esc_attr__( 'Generate tickets from your notes', 'notesync-ai-notes-to-tasks' ) . '"' : ''; ?>
							>
								<?php esc_html_e( 'Generate tickets', 'notesync-ai-notes-to-tasks' ); ?>
							</button>
							<?php if ( ! $setup['ai_ready'] ) : ?>
								</span>
							<?php endif; ?>
						<?php endif; ?>
						<a class="notesync-inbox-btn notesync-inbox-btn--ghost notesync-inbox-btn--compact" href="<?php echo esc_url( $this->archive_url() ); ?>">
							<?php esc_html_e( 'Archive', 'notesync-ai-notes-to-tasks' ); ?>
						</a>
						<?php if ( current_user_can( 'manage_options' ) ) : ?>
							<?php $this->render_board_theme_dropdown(); ?>
							<a class="notesync-inbox-btn notesync-inbox-btn--ghost notesync-inbox-btn--compact" href="<?php echo esc_url( admin_url( 'admin.php?page=notesync-settings' ) ); ?>">
								<?php esc_html_e( 'Settings', 'notesync-ai-notes-to-tasks' ); ?>
							</a>
						<?php endif; ?>
					</div>
				</header>

			<div class="notesync-board" id="notesync-board">
				<?php foreach ( $columns as $column ) : ?>
					<?php
					$column_id    = (string) $column['id'];
					$column_posts = $grouped[ $column_id ] ?? array();
					$views        = array_map(
						function ( WP_Post $ticket ) use ( $column_id ): array {
							return $this->prepare_ticket_view( $ticket, $column_id );
						},
						$column_posts
					);
					?>
					<section class="notesync-board-column" data-column-id="<?php echo esc_attr( $column_id ); ?>">
						<header class="notesync-board-column__header">
							<h3
								class="notesync-board-column__title"
								data-column-title
								<?php echo current_user_can( 'manage_options' ) ? 'title="' . esc_attr__( 'Double-click to rename', 'notesync-ai-notes-to-tasks' ) . '"' : ''; ?>
							><?php echo esc_html( (string) $column['title'] ); ?></h3>
							<div class="notesync-board-column__header-actions">
								<span class="notesync-board-column__count"><?php echo esc_html( (string) count( $views ) ); ?></span>
								<?php if ( current_user_can( 'manage_options' ) ) : ?>
									<details class="notesync-column-menu">
										<summary class="notesync-column-menu__trigger" aria-label="<?php esc_attr_e( 'Column options', 'notesync-ai-notes-to-tasks' ); ?>">
											<span aria-hidden="true">&#8942;</span>
										</summary>
										<div class="notesync-column-menu__panel">
											<button type="button" class="notesync-column-menu__item" data-notesync-column-rename>
												<?php esc_html_e( 'Rename', 'notesync-ai-notes-to-tasks' ); ?>
											</button>
											<button type="button" class="notesync-column-menu__item" data-notesync-column-move="left">
												<?php esc_html_e( 'Move left', 'notesync-ai-notes-to-tasks' ); ?>
											</button>
											<button type="button" class="notesync-column-menu__item" data-notesync-column-move="right">
												<?php esc_html_e( 'Move right', 'notesync-ai-notes-to-tasks' ); ?>
											</button>
											<?php if ( count( $columns ) > NoteSync_Board::MIN_COLUMNS ) : ?>
												<button type="button" class="notesync-column-menu__item notesync-column-menu__item--danger" data-notesync-column-delete>
													<?php esc_html_e( 'Delete column', 'notesync-ai-notes-to-tasks' ); ?>
												</button>
											<?php endif; ?>
										</div>
									</details>
								<?php endif; ?>
							</div>
						</header>
						<?php if ( current_user_can( 'edit_posts' ) ) : ?>
							<div class="notesync-board-column__toolbar">
								<button
									type="button"
									class="notesync-board-column__add-ticket"
									data-notesync-add-ticket
									data-column-id="<?php echo esc_attr( $column_id ); ?>"
								>
									<?php esc_html_e( 'Add ticket', 'notesync-ai-notes-to-tasks' ); ?>
								</button>
							</div>
						<?php endif; ?>
						<div class="notesync-board-column__body" data-column-dropzone>
							<?php if ( empty( $views ) ) : ?>
								<p class="notesync-board-column__empty"><?php esc_html_e( 'Drop tickets here', 'notesync-ai-notes-to-tasks' ); ?></p>
							<?php else : ?>
								<?php foreach ( $views as $view ) : ?>
									<?php $this->render_inbox_ticket_card( $view, $column_id ); ?>
								<?php endforeach; ?>
							<?php endif; ?>
						</div>
					</section>
				<?php endforeach; ?>

				<?php if ( current_user_can( 'manage_options' ) && count( $columns ) < NoteSync_Board::MAX_COLUMNS ) : ?>
					<div class="notesync-board-column notesync-board-column--add">
						<button type="button" class="notesync-board-add-column" id="notesync-add-column">
							<?php esc_html_e( '+ Add column', 'notesync-ai-notes-to-tasks' ); ?>
						</button>
					</div>
				<?php endif; ?>
			</div>

			<?php $this->render_board_modals( $setup, $modal ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Read-only list of archived tickets (removed from the board).
	 */
	public function render_archive(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to access the archive.', 'notesync-ai-notes-to-tasks' ) );
		}

		$tickets = notesync()->post_type->get_archived_tickets( 200 );
		$views   = array_map( array( $this, 'prepare_ticket_view' ), $tickets );

		?>
		<div class="wrap notesync-wrap notesync-wrap--inbox notesync-wrap--archive">
			<?php $this->render_page_heading_h1( __( 'NoteSync Archive', 'notesync-ai-notes-to-tasks' ) ); ?>

			<header class="notesync-inbox-hero notesync-archive-hero">
				<div class="notesync-inbox-hero__intro">
					<?php NoteSync_Branding::render_mark( array( 'class' => 'notesync-brand-mark notesync-brand-mark--hero' ) ); ?>
					<div class="notesync-inbox-hero__copy">
						<p class="notesync-inbox-hero__eyebrow"><?php esc_html_e( 'NoteSync', 'notesync-ai-notes-to-tasks' ); ?></p>
						<h2 class="notesync-inbox-hero__title"><?php esc_html_e( 'Archived tickets', 'notesync-ai-notes-to-tasks' ); ?></h2>
						<p class="notesync-inbox-hero__subtitle"><?php esc_html_e( 'Completed work kept for reference. Restore a ticket to return it to the board.', 'notesync-ai-notes-to-tasks' ); ?></p>
					</div>
				</div>
				<div class="notesync-inbox-hero__actions">
					<a class="notesync-inbox-btn notesync-inbox-btn--primary" href="<?php echo esc_url( $this->inbox_url() ); ?>">
						<?php esc_html_e( 'Back to board', 'notesync-ai-notes-to-tasks' ); ?>
					</a>
				</div>
			</header>

			<?php if ( empty( $views ) ) : ?>
				<div class="notesync-archive-empty">
					<p><?php esc_html_e( 'No archived tickets yet. Archive completed tickets from the board menu when you are done with them.', 'notesync-ai-notes-to-tasks' ); ?></p>
				</div>
			<?php else : ?>
				<div class="notesync-archive-list">
					<?php foreach ( $views as $view ) : ?>
						<?php $this->render_archive_ticket_card( $view ); ?>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Reference card for an archived ticket.
	 *
	 * @param array<string, mixed> $view Ticket view data.
	 */
	private function render_archive_ticket_card( array $view ): void {
		$task_count = (int) $view['task_count'];
		$completed  = (int) $view['completed'];
		?>
		<article class="notesync-archive-card">
			<div class="notesync-archive-card__body">
				<header class="notesync-archive-card__head">
					<h3 class="notesync-archive-card__title"><?php echo esc_html( (string) $view['title'] ); ?></h3>
					<details class="notesync-card-menu">
						<summary class="notesync-card-menu__trigger" aria-label="<?php esc_attr_e( 'Ticket actions', 'notesync-ai-notes-to-tasks' ); ?>">
							<span aria-hidden="true">&#8942;</span>
						</summary>
						<div class="notesync-card-menu__panel">
							<?php if ( current_user_can( 'edit_post', $view['id'] ) ) : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="notesync-card-menu__item-form">
									<?php wp_nonce_field( 'notesync_unarchive_ticket_' . $view['id'] ); ?>
									<input type="hidden" name="action" value="notesync_unarchive_ticket" />
									<input type="hidden" name="ticket_id" value="<?php echo esc_attr( (string) $view['id'] ); ?>" />
									<input type="hidden" name="notesync_return_page" value="archive" />
									<button type="submit" class="notesync-card-menu__item">
										<?php esc_html_e( 'Restore to board', 'notesync-ai-notes-to-tasks' ); ?>
									</button>
								</form>
							<?php endif; ?>

							<?php if ( current_user_can( 'delete_post', $view['id'] ) ) : ?>
								<form
									method="post"
									action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
									class="notesync-card-menu__item-form"
									onsubmit="return confirm('<?php echo esc_js( __( 'Delete this ticket permanently?', 'notesync-ai-notes-to-tasks' ) ); ?>');"
								>
									<?php wp_nonce_field( 'notesync_delete_ticket_' . $view['id'] ); ?>
									<input type="hidden" name="action" value="notesync_delete_ticket" />
									<input type="hidden" name="ticket_id" value="<?php echo esc_attr( (string) $view['id'] ); ?>" />
									<input type="hidden" name="notesync_return_page" value="archive" />
									<button type="submit" class="notesync-card-menu__item notesync-card-menu__item--danger">
										<?php esc_html_e( 'Delete', 'notesync-ai-notes-to-tasks' ); ?>
									</button>
								</form>
							<?php endif; ?>
						</div>
					</details>
				</header>

				<div class="notesync-archive-card__meta">
					<time datetime="<?php echo esc_attr( get_post_time( 'c', true, $view['id'] ) ); ?>">
						<?php echo esc_html( (string) $view['received_exact'] ); ?>
					</time>
					<?php if ( (int) $view['target_id'] > 0 ) : ?>
						<span class="notesync-archive-card__target"><?php echo esc_html( (string) $view['target_title'] ); ?></span>
					<?php endif; ?>
					<?php if ( $task_count > 0 ) : ?>
						<span class="notesync-archive-card__tasks"><?php echo esc_html( sprintf( '%d/%d %s', $completed, $task_count, __( 'tasks', 'notesync-ai-notes-to-tasks' ) ) ); ?></span>
					<?php endif; ?>
				</div>

				<?php if ( $task_count > 0 ) : ?>
					<button
						type="button"
						class="notesync-archive-card__tasks-toggle notesync-task-list-toggle"
						aria-expanded="false"
						aria-controls="<?php echo esc_attr( 'notesync-task-list-' . (int) $view['id'] ); ?>"
						data-label-open="<?php esc_attr_e( 'View tasks', 'notesync-ai-notes-to-tasks' ); ?>"
						data-label-close="<?php esc_attr_e( 'Hide tasks', 'notesync-ai-notes-to-tasks' ); ?>"
					>
						<?php esc_html_e( 'View tasks', 'notesync-ai-notes-to-tasks' ); ?>
					</button>
				<?php endif; ?>
			</div>

			<?php
			$view['can_toggle_tasks'] = false;
			$this->render_ticket_task_checklist( $view );
			?>
		</article>
		<?php
	}


	/**
	 * Creation modals for board workflows.
	 */
	private function render_board_modals( array $setup, string $open_modal ): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$default_column = NoteSync_Board::default_column_id();
		?>
		<div class="notesync-modal-backdrop" id="notesync-modal-backdrop" hidden></div>

		<div class="notesync-modal notesync-modal--auto-tickets" id="notesync-modal-auto-tickets" role="dialog" aria-modal="true" aria-labelledby="notesync-modal-auto-tickets-title" <?php echo in_array( $open_modal, array( 'auto-tickets', 'paste-notes' ), true ) ? '' : 'hidden'; ?>>
			<div class="notesync-modal__panel notesync-modal__panel--wide">
				<header class="notesync-modal__header">
					<h2 id="notesync-modal-auto-tickets-title"><?php esc_html_e( 'Generate from notes', 'notesync-ai-notes-to-tasks' ); ?></h2>
					<button type="button" class="notesync-modal__close" data-notesync-close-modal aria-label="<?php esc_attr_e( 'Close', 'notesync-ai-notes-to-tasks' ); ?>">&times;</button>
				</header>

				<div class="notesync-auto-tickets__step" data-auto-tickets-step="input">
					<p class="notesync-modal__intro"><?php esc_html_e( 'Paste your meeting notes. AI will suggest ticket titles, tasks, and page assignments for you to review.', 'notesync-ai-notes-to-tasks' ); ?></p>
					<?php if ( ! $setup['ai_ready'] ) : ?>
						<p class="notesync-add-notes__warning">
							<?php
							printf(
								/* translators: %s: connectors settings URL */
								wp_kses_post( __( 'Connect an AI provider in <a href="%s">Settings → Connectors</a> before generating tickets.', 'notesync-ai-notes-to-tasks' ) ),
								esc_url( notesync()->ai->get_connectors_admin_url() )
							);
							?>
						</p>
					<?php endif; ?>
					<div class="notesync-add-notes__field">
						<label for="notesync-auto-tickets-content-input">
							<textarea id="notesync-auto-tickets-content-input" rows="12" placeholder="<?php esc_attr_e( 'Type or paste your meeting notes here…', 'notesync-ai-notes-to-tasks' ); ?>" <?php echo $setup['ai_ready'] ? '' : 'disabled'; ?>></textarea>
						</label>
					</div>
					<div class="notesync-add-notes__actions">
						<button type="button" class="notesync-inbox-btn notesync-inbox-btn--primary" id="notesync-auto-tickets-generate" <?php echo $setup['ai_ready'] ? '' : 'disabled'; ?>>
							<?php esc_html_e( 'Generate tickets', 'notesync-ai-notes-to-tasks' ); ?>
						</button>
					</div>
				</div>

				<div class="notesync-auto-tickets__step" data-auto-tickets-step="loading" hidden>
					<div class="notesync-auto-tickets__loading" role="status" aria-live="polite">
						<span class="notesync-auto-tickets__spinner" aria-hidden="true"></span>
						<p class="notesync-auto-tickets__loading-text" id="notesync-auto-tickets-loading-text"><?php esc_html_e( 'Analysing note…', 'notesync-ai-notes-to-tasks' ); ?></p>
					</div>
				</div>

				<div class="notesync-auto-tickets__step" data-auto-tickets-step="preview" hidden>
					<p class="notesync-modal__intro"><?php esc_html_e( 'Review each ticket, assign a page or post, then confirm the task description and value for each task.', 'notesync-ai-notes-to-tasks' ); ?></p>
					<div class="notesync-auto-tickets__preview" id="notesync-auto-tickets-preview" aria-live="polite"></div>
					<div
						id="notesync-auto-tickets-target-picker"
						class="notesync-target-picker"
						data-preview-mode="1"
						hidden
					>
						<label class="screen-reader-text" for="notesync-auto-tickets-target-search"><?php esc_html_e( 'Search pages and posts', 'notesync-ai-notes-to-tasks' ); ?></label>
						<input
							type="search"
							id="notesync-auto-tickets-target-search"
							class="notesync-target-picker__search"
							placeholder="<?php esc_attr_e( 'Search pages, posts, products…', 'notesync-ai-notes-to-tasks' ); ?>"
							autocomplete="off"
						/>
						<div class="notesync-target-picker__results" aria-live="polite"></div>
					</div>
					<div class="notesync-add-notes__actions">
						<button type="button" class="notesync-inbox-btn notesync-inbox-btn--ghost" id="notesync-auto-tickets-back">
							<?php esc_html_e( 'Back', 'notesync-ai-notes-to-tasks' ); ?>
						</button>
						<button type="button" class="notesync-inbox-btn notesync-inbox-btn--primary" id="notesync-auto-tickets-confirm">
							<?php esc_html_e( 'Submit tickets', 'notesync-ai-notes-to-tasks' ); ?>
						</button>
					</div>
				</div>
			</div>
		</div>

		<div class="notesync-modal notesync-modal--add-ticket" id="notesync-modal-add-ticket" role="dialog" aria-modal="true" aria-labelledby="notesync-modal-add-ticket-title" hidden>
			<div class="notesync-modal__panel">
				<header class="notesync-modal__header">
					<h2 id="notesync-modal-add-ticket-title"><?php esc_html_e( 'Add ticket', 'notesync-ai-notes-to-tasks' ); ?></h2>
					<button type="button" class="notesync-modal__close" data-notesync-close-modal aria-label="<?php esc_attr_e( 'Close', 'notesync-ai-notes-to-tasks' ); ?>">&times;</button>
				</header>
				<p class="notesync-modal__intro"><?php esc_html_e( 'Create a ticket with a title, optional page assignment, and checklist tasks.', 'notesync-ai-notes-to-tasks' ); ?></p>
				<div class="notesync-add-ticket__body">
				<input type="hidden" id="notesync-add-ticket-column-id" value="<?php echo esc_attr( $default_column ); ?>" />
				<div class="notesync-add-ticket__section notesync-add-ticket__section--title">
					<label class="notesync-add-ticket__field" for="notesync-add-ticket-title-input">
						<span class="notesync-add-ticket__label"><?php esc_html_e( 'Ticket title', 'notesync-ai-notes-to-tasks' ); ?></span>
						<input type="text" id="notesync-add-ticket-title-input" required />
					</label>
				</div>
				<div class="notesync-add-ticket__section notesync-add-ticket__section--target">
					<span class="notesync-add-ticket__label"><?php esc_html_e( 'Page or post', 'notesync-ai-notes-to-tasks' ); ?></span>
					<button
						type="button"
						class="notesync-auto-tickets__page-pill notesync-preview-assign-trigger is-muted"
						id="notesync-add-ticket-target-pill"
						data-preview-id="add-ticket"
						title="<?php esc_attr_e( 'Click to assign page or post', 'notesync-ai-notes-to-tasks' ); ?>"
					>
						<?php esc_html_e( 'Unassigned', 'notesync-ai-notes-to-tasks' ); ?>
					</button>
					<div
						id="notesync-add-ticket-target-picker"
						class="notesync-target-picker"
						data-preview-mode="1"
						hidden
					>
						<label class="screen-reader-text" for="notesync-add-ticket-target-search"><?php esc_html_e( 'Search pages and posts', 'notesync-ai-notes-to-tasks' ); ?></label>
						<input
							type="search"
							id="notesync-add-ticket-target-search"
							class="notesync-target-picker__search"
							placeholder="<?php esc_attr_e( 'Search pages, posts, products…', 'notesync-ai-notes-to-tasks' ); ?>"
							autocomplete="off"
						/>
						<div class="notesync-target-picker__results" aria-live="polite"></div>
					</div>
				</div>
				<div class="notesync-add-ticket__section notesync-add-ticket__tasks notesync-ticket-detail__tasks">
					<div class="notesync-add-ticket__tasks-header notesync-ticket-detail__tasks-header">
						<h3 class="notesync-ticket-detail__tasks-heading"><?php esc_html_e( 'Tasks', 'notesync-ai-notes-to-tasks' ); ?></h3>
						<button type="button" class="notesync-add-ticket__add-row" id="notesync-add-ticket-add-row">
							<?php esc_html_e( '+ Add task', 'notesync-ai-notes-to-tasks' ); ?>
						</button>
					</div>
					<div class="notesync-add-ticket__task-rows" id="notesync-add-ticket-task-rows"></div>
					<div class="notesync-add-ticket__task-tools notesync-task-checklist__editor">
						<?php
						$extract_tooltip = __( 'Connect an AI provider under Settings → Connectors to extract tasks with AI.', 'notesync-ai-notes-to-tasks' );
						?>
						<details
							class="notesync-task-checklist__organize notesync-detail-modal__organize<?php echo $setup['ai_ready'] ? '' : ' is-ai-disabled'; ?>"
							<?php echo $setup['ai_ready'] ? '' : 'title="' . esc_attr( $extract_tooltip ) . '"'; ?>
						>
							<summary><?php esc_html_e( 'Extract tasks with AI', 'notesync-ai-notes-to-tasks' ); ?></summary>
							<?php if ( ! $setup['ai_ready'] ) : ?>
								<p class="notesync-add-notes__warning">
									<?php
									printf(
										/* translators: %s: connectors settings URL */
										wp_kses_post( __( 'Connect an AI provider in <a href="%s">Settings → Connectors</a> to use this.', 'notesync-ai-notes-to-tasks' ) ),
										esc_url( notesync()->ai->get_connectors_admin_url() )
									);
									?>
								</p>
							<?php endif; ?>
							<label class="notesync-detail-modal__organize-field" for="notesync-add-ticket-extract-input">
								<span class="screen-reader-text"><?php esc_html_e( 'Meeting notes or task list', 'notesync-ai-notes-to-tasks' ); ?></span>
								<textarea
									id="notesync-add-ticket-extract-input"
									class="notesync-task-checklist__organize-input"
									rows="4"
									placeholder="<?php esc_attr_e( 'Paste meeting notes or bullet points about changes for this page…', 'notesync-ai-notes-to-tasks' ); ?>"
									<?php disabled( ! $setup['ai_ready'] ); ?>
								></textarea>
							</label>
							<button
								type="button"
								class="notesync-inbox-btn notesync-inbox-btn--secondary notesync-inbox-btn--compact"
								id="notesync-add-ticket-extract"
								data-requires-ai="1"
								data-default-label="<?php esc_attr_e( 'Extract tasks with AI', 'notesync-ai-notes-to-tasks' ); ?>"
								<?php disabled( ! $setup['ai_ready'] ); ?>
							>
								<?php esc_html_e( 'Extract tasks with AI', 'notesync-ai-notes-to-tasks' ); ?>
							</button>
						</details>
						<div class="notesync-task-extract-preview" id="notesync-add-ticket-extract-preview" hidden>
							<p class="notesync-task-preview__hint"><?php esc_html_e( 'Review extracted tasks before adding them to this ticket.', 'notesync-ai-notes-to-tasks' ); ?></p>
							<div class="notesync-task-extract-preview__rows" id="notesync-add-ticket-extract-rows"></div>
							<div class="notesync-task-extract-preview__actions">
								<button type="button" class="notesync-inbox-btn notesync-inbox-btn--ghost notesync-inbox-btn--compact" id="notesync-add-ticket-extract-cancel">
									<?php esc_html_e( 'Cancel', 'notesync-ai-notes-to-tasks' ); ?>
								</button>
								<button type="button" class="notesync-inbox-btn notesync-inbox-btn--primary notesync-inbox-btn--compact" id="notesync-add-ticket-extract-confirm">
									<?php esc_html_e( 'Add these tasks', 'notesync-ai-notes-to-tasks' ); ?>
								</button>
							</div>
						</div>
					</div>
				</div>
				<div class="notesync-add-notes__actions notesync-add-ticket__actions">
					<button type="button" class="notesync-inbox-btn notesync-inbox-btn--primary" id="notesync-add-ticket-submit">
						<?php esc_html_e( 'Create ticket', 'notesync-ai-notes-to-tasks' ); ?>
					</button>
				</div>
				</div>
			</div>
		</div>

		<div class="notesync-modal notesync-modal--ticket-detail" id="notesync-modal-ticket-detail" role="dialog" aria-modal="true" aria-labelledby="notesync-modal-ticket-detail-title" hidden>
			<div class="notesync-modal__panel notesync-modal__panel--detail">
				<header class="notesync-detail-modal__header">
					<div class="notesync-detail-modal__toolbar">
						<button
							type="button"
							class="notesync-board-card__page-pill notesync-target-assign-trigger is-muted"
							id="notesync-ticket-detail-page-pill"
							data-ticket-id=""
							data-target-id="0"
							aria-expanded="false"
							aria-controls="notesync-ticket-detail-target-picker"
							hidden
						>
							<?php esc_html_e( 'Unassigned', 'notesync-ai-notes-to-tasks' ); ?>
						</button>
						<button type="button" class="notesync-detail-modal__close" data-notesync-close-modal aria-label="<?php esc_attr_e( 'Close', 'notesync-ai-notes-to-tasks' ); ?>">
							<span aria-hidden="true">&times;</span>
						</button>
					</div>
					<h2 id="notesync-modal-ticket-detail-title" class="notesync-detail-modal__title"></h2>
					<p class="notesync-detail-modal__error" id="notesync-ticket-detail-error" hidden></p>
				</header>

				<div class="notesync-detail-modal__body">
					<article class="notesync-ticket-card notesync-ticket-detail" id="notesync-ticket-detail-card" data-ticket-id="">
						<label class="notesync-ticket-detail__description-field" for="notesync-ticket-detail-description">
							<span><?php esc_html_e( 'Description', 'notesync-ai-notes-to-tasks' ); ?></span>
							<textarea
								id="notesync-ticket-detail-description"
								class="notesync-ticket-detail__description"
								rows="3"
								placeholder="<?php esc_attr_e( 'Add context for this ticket…', 'notesync-ai-notes-to-tasks' ); ?>"
							></textarea>
						</label>

						<section class="notesync-ticket-detail__tasks">
							<div class="notesync-ticket-detail__tasks-header">
								<h3 class="notesync-ticket-detail__tasks-heading"><?php esc_html_e( 'Tasks', 'notesync-ai-notes-to-tasks' ); ?></h3>
								<span class="notesync-ticket-detail__tasks-count" id="notesync-ticket-detail-tasks-count"></span>
							</div>
							<div
								id="notesync-ticket-detail-checklist"
								class="notesync-ticket-card__checklist notesync-ticket-detail__checklist"
								data-ticket-id=""
							>
								<ul class="notesync-task-checklist is-interactive is-list"></ul>
								<div class="notesync-task-checklist__editor" hidden>
									<form class="notesync-task-checklist__add-form" data-notesync-add-task>
										<input
											type="text"
											class="notesync-task-checklist__add-input"
											placeholder="<?php esc_attr_e( 'Add a task…', 'notesync-ai-notes-to-tasks' ); ?>"
											aria-label="<?php esc_attr_e( 'New task', 'notesync-ai-notes-to-tasks' ); ?>"
										/>
										<button type="submit" class="notesync-inbox-btn notesync-inbox-btn--secondary notesync-inbox-btn--compact">
											<?php esc_html_e( 'Add', 'notesync-ai-notes-to-tasks' ); ?>
										</button>
									</form>
									<details class="notesync-task-checklist__organize notesync-detail-modal__organize">
										<summary><?php esc_html_e( 'Extract tasks with AI', 'notesync-ai-notes-to-tasks' ); ?></summary>
										<label class="notesync-detail-modal__organize-field" for="notesync-ticket-detail-organize-input">
											<span class="screen-reader-text"><?php esc_html_e( 'Meeting notes or task list', 'notesync-ai-notes-to-tasks' ); ?></span>
											<textarea
												id="notesync-ticket-detail-organize-input"
												class="notesync-task-checklist__organize-input"
												rows="4"
												placeholder="<?php esc_attr_e( "Paste meeting notes or bullet points about changes for this page…", 'notesync-ai-notes-to-tasks' ); ?>"
											></textarea>
										</label>
										<button type="button" class="notesync-inbox-btn notesync-inbox-btn--secondary notesync-inbox-btn--compact" data-notesync-organize-tasks data-default-label="<?php esc_attr_e( 'Extract tasks with AI', 'notesync-ai-notes-to-tasks' ); ?>">
											<?php esc_html_e( 'Extract tasks with AI', 'notesync-ai-notes-to-tasks' ); ?>
										</button>
									</details>
									<div class="notesync-task-extract-preview" id="notesync-ticket-detail-extract-preview" hidden>
										<p class="notesync-task-preview__hint"><?php esc_html_e( 'Review extracted tasks before adding them to this ticket.', 'notesync-ai-notes-to-tasks' ); ?></p>
										<div class="notesync-task-extract-preview__rows" id="notesync-ticket-detail-extract-rows"></div>
										<div class="notesync-task-extract-preview__actions">
											<button type="button" class="notesync-inbox-btn notesync-inbox-btn--ghost notesync-inbox-btn--compact" id="notesync-ticket-detail-extract-cancel">
												<?php esc_html_e( 'Cancel', 'notesync-ai-notes-to-tasks' ); ?>
											</button>
											<button type="button" class="notesync-inbox-btn notesync-inbox-btn--primary notesync-inbox-btn--compact" id="notesync-ticket-detail-extract-confirm">
												<?php esc_html_e( 'Add these tasks', 'notesync-ai-notes-to-tasks' ); ?>
											</button>
										</div>
									</div>
								</div>
							</div>
						</section>
					</article>
				</div>

				<footer class="notesync-detail-modal__footer">
					<a
						class="notesync-inbox-btn notesync-inbox-btn--primary"
						id="notesync-ticket-detail-action"
						href="#"
						hidden
					></a>
				</footer>

				<div
					id="notesync-ticket-detail-target-picker"
					class="notesync-target-picker notesync-ticket-detail__picker"
					data-ticket-id=""
					hidden
				>
					<label class="screen-reader-text" for="notesync-ticket-detail-target-search">
						<?php esc_html_e( 'Search posts to assign', 'notesync-ai-notes-to-tasks' ); ?>
					</label>
					<input
						type="search"
						class="notesync-target-picker__search"
						id="notesync-ticket-detail-target-search"
						placeholder="<?php esc_attr_e( 'Search posts…', 'notesync-ai-notes-to-tasks' ); ?>"
						autocomplete="off"
					/>
					<div class="notesync-target-picker__results" aria-live="polite"></div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * @param array<int, array<string, mixed>> $views Prepared ticket views.
	 * @return array{incomplete: int, complete: int, archived: int}
	 */
	private function compute_inbox_bucket_counts( array $views ): array {
		$counts = array(
			NoteSync_Post_Type::INBOX_INCOMPLETE => 0,
			NoteSync_Post_Type::INBOX_COMPLETE   => 0,
			NoteSync_Post_Type::INBOX_ARCHIVED   => 0,
		);

		foreach ( $views as $view ) {
			$bucket = (string) $view['inbox_bucket'];

			if ( isset( $counts[ $bucket ] ) ) {
				++$counts[ $bucket ];
			}
		}

		return $counts;
	}

	/**
	 * @param array{incomplete: int, complete: int, archived: int} $bucket_counts Bucket totals.
	 * @param array{
	 *     ai_ready: bool,
	 *     folder_ready: bool,
	 *     webhook_ready: bool,
	 *     is_ready: bool,
	 *     active_provider_id: ?string,
	 *     active_provider_name: string,
	 *     folder: string
	 * } $setup Setup status.
	 */
	private function get_inbox_filter(): string {
		$filter = isset( $_GET['filter'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			? sanitize_key( wp_unslash( (string) $_GET['filter'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			: NoteSync_Post_Type::INBOX_INCOMPLETE;

		$allowed = array(
			NoteSync_Post_Type::INBOX_INCOMPLETE,
			NoteSync_Post_Type::INBOX_COMPLETE,
			NoteSync_Post_Type::INBOX_ARCHIVED,
		);

		return in_array( $filter, $allowed, true ) ? $filter : NoteSync_Post_Type::INBOX_INCOMPLETE;
	}

	private function get_inbox_filter_label( string $filter ): string {
		$labels = array(
			NoteSync_Post_Type::INBOX_INCOMPLETE => __( 'Incomplete', 'notesync-ai-notes-to-tasks' ),
			NoteSync_Post_Type::INBOX_COMPLETE   => __( 'Complete', 'notesync-ai-notes-to-tasks' ),
			NoteSync_Post_Type::INBOX_ARCHIVED   => __( 'Archived', 'notesync-ai-notes-to-tasks' ),
		);

		return $labels[ $filter ] ?? __( 'Tickets', 'notesync-ai-notes-to-tasks' );
	}

	/**
	 * Normalizes ticket data for inbox cards.
	 *
	 * @param WP_Post    $ticket          Ticket post.
	 * @param string|null $board_column_id Column the ticket is rendered in (for save-and-next origin).
	 * @return array<string, mixed>
	 */
	private function prepare_ticket_view( WP_Post $ticket, ?string $board_column_id = null ): array {
		$status        = (string) get_post_meta( $ticket->ID, NoteSync_Post_Type::META_STATUS, true );
		$target_id     = (int) get_post_meta( $ticket->ID, NoteSync_Post_Type::META_TARGET_ID, true );
		$tasks         = notesync()->post_type->get_tasks( (int) $ticket->ID );
		$task_count    = count( $tasks );
		$completed     = NoteSync_Post_Type::count_completed_tasks( $tasks );
		$source_link   = (string) get_post_meta( $ticket->ID, NoteSync_Post_Type::META_SOURCE_LINK, true );
		$error_message = (string) get_post_meta( $ticket->ID, NoteSync_Post_Type::META_ERROR_MESSAGE, true );
		$raw_markdown  = (string) get_post_meta( $ticket->ID, NoteSync_Post_Type::META_RAW_MARKDOWN, true );
		$needs_content = NoteSync_Note_Parser::looks_like_reference_only( $raw_markdown );
		$is_error      = NoteSync_Post_Type::STATUS_ERROR === $status;
		$has_no_tasks  = 0 === $task_count;
		$can_retry     = current_user_can( 'edit_post', $ticket->ID ) && ( $is_error || $has_no_tasks );
		$column_id     = is_string( $board_column_id ) && '' !== sanitize_key( $board_column_id )
			? sanitize_key( $board_column_id )
			: NoteSync_Board::get_ticket_column_id( (int) $ticket->ID );
		$action_url    = $target_id > 0 ? NoteSync_HUD::get_action_url( (int) $ticket->ID, $target_id ) : null;

		if ( $action_url && '' !== $column_id ) {
			$action_url = NoteSync_HUD::append_origin_column_to_url( $action_url, $column_id );
		}

		$action_label  = $target_id > 0 ? NoteSync_HUD::get_action_label( $target_id ) : '';
		$is_completed  = notesync()->post_type->ticket_is_completed( (int) $ticket->ID, $tasks );
		$is_archived   = notesync()->post_type->is_archived( (int) $ticket->ID );
		$inbox_bucket  = notesync()->post_type->get_inbox_bucket( (int) $ticket->ID, $is_completed );
		$display_status = $is_archived
			? 'archived'
			: ( $is_error
				? NoteSync_Post_Type::STATUS_ERROR
				: ( $is_completed ? NoteSync_Post_Type::STATUS_COMPLETED : ( $status ?: NoteSync_Post_Type::STATUS_PENDING ) ) );
		$is_actionable = ! $is_archived && in_array(
			$display_status,
			array( NoteSync_Post_Type::STATUS_READY, NoteSync_Post_Type::STATUS_COMPLETED ),
			true
		);
		$card_state = $is_archived
			? 'archived'
			: ( $is_error ? 'error' : ( $is_completed ? 'complete' : 'incomplete' ) );
		$received_ts = get_post_time( 'U', true, $ticket );
		$progress    = $task_count > 0 ? (int) round( ( $completed / $task_count ) * 100 ) : 0;
		$badge       = $this->get_inbox_status_badge( $inbox_bucket, $status, $is_error, $has_no_tasks );

		return array(
			'id'               => (int) $ticket->ID,
			'title'            => get_the_title( $ticket ),
			'display_status'   => $badge['status'],
			'status_label'     => $badge['label'],
			'status_class'     => $badge['class'],
			'inbox_bucket'     => $inbox_bucket,
			'column_id'        => $column_id,
			'sort_order'       => NoteSync_Board::get_ticket_sort_order( (int) $ticket->ID ),
			'card_state'       => $card_state,
			'target_id'        => $target_id,
			'target_title'     => $target_id > 0 ? get_the_title( $target_id ) : '',
			'task_count'       => $task_count,
			'completed'        => $completed,
			'progress_percent' => $progress,
			'source_link'      => $source_link,
			'error_message'    => $error_message,
			'needs_content'    => $needs_content,
			'is_error'         => $is_error,
			'has_no_tasks'     => $has_no_tasks,
			'can_retry'        => $can_retry,
			'action_url'       => $action_url,
			'action_label'     => $action_label,
			'is_completed'     => $is_completed,
			'is_archived'      => $is_archived,
			'can_archive'      => $is_completed && ! $is_archived && current_user_can( 'edit_post', $ticket->ID ),
			'is_actionable'    => $is_actionable,
			'target_edit_url'  => $target_id > 0 ? get_edit_post_link( $target_id, 'raw' ) : '',
			'can_assign_target'=> current_user_can( 'edit_post', $ticket->ID ),
			'can_toggle_tasks' => ! $is_archived && current_user_can( 'edit_post', $ticket->ID ),
			'can_edit_tasks'   => ! $is_archived && current_user_can( 'edit_post', $ticket->ID ),
			'received_exact'   => get_the_date( 'M j, Y · g:i a', $ticket ),
			'received_relative'=> is_numeric( $received_ts )
				? sprintf(
					/* translators: %s: human-readable time difference */
					__( '%s ago', 'notesync-ai-notes-to-tasks' ),
					human_time_diff( (int) $received_ts, time() )
				)
				: '',
			'tasks'            => $this->prepare_task_checklist_items( $tasks ),
			'description'      => notesync()->post_type->get_description( (int) $ticket->ID ),
		);
	}

	/**
	 * @param list<array<string, mixed>> $tasks Stored ticket tasks.
	 * @return list<array{index: int, intent: string, value: string, completed: bool}>
	 */
	private function prepare_task_checklist_items( array $tasks ): array {
		$items = array();

		foreach ( $tasks as $index => $task ) {
			if ( ! is_array( $task ) ) {
				continue;
			}

			$intent = trim( (string) ( $task['intent'] ?? '' ) );

			if ( '' === $intent ) {
				continue;
			}

			$items[] = array(
				'index'     => (int) $index,
				'intent'    => $intent,
				'value'     => trim( (string) ( $task['value'] ?? '' ) ),
				'completed' => ! empty( $task['completed'] ),
			);
		}

		return $items;
	}

	/**
	 * @param array<string, mixed> $view Ticket view data.
	 */
	private function render_ticket_task_checklist( array $view ): void {
		$tasks = isset( $view['tasks'] ) && is_array( $view['tasks'] ) ? $view['tasks'] : array();

		$can_toggle = ! empty( $view['can_toggle_tasks'] );
		$can_edit   = ! empty( $view['can_edit_tasks'] );
		$ticket_id  = (int) $view['id'];

		if ( empty( $tasks ) && ! $can_edit ) {
			return;
		}

		$list_id = 'notesync-task-list-' . $ticket_id;
		?>
		<div
			id="<?php echo esc_attr( $list_id ); ?>"
			class="notesync-ticket-card__checklist"
			data-ticket-id="<?php echo esc_attr( (string) $ticket_id ); ?>"
			hidden
		>
			<ul class="notesync-task-checklist is-compact<?php echo $can_toggle || $can_edit ? ' is-interactive' : ''; ?>">
				<?php foreach ( $tasks as $task ) : ?>
					<?php
					$index      = (int) ( $task['index'] ?? 0 );
					$intent     = (string) ( $task['intent'] ?? '' );
					$value      = (string) ( $task['value'] ?? '' );
					$completed  = ! empty( $task['completed'] );
					$show_value = '' !== $value && $value !== $intent;
					?>
					<li
						class="notesync-task-checklist__item<?php echo $completed ? ' is-completed' : ''; ?>"
						data-task-index="<?php echo esc_attr( (string) $index ); ?>"
					>
						<?php if ( $can_toggle ) : ?>
							<button
								type="button"
								class="notesync-task-checklist__toggle"
								aria-pressed="<?php echo $completed ? 'true' : 'false'; ?>"
								aria-label="<?php echo esc_attr( $intent ); ?>"
							>
								<span class="notesync-task-checklist__mark" aria-hidden="true"><?php echo $completed ? '&#10003;' : '&#9675;'; ?></span>
							</button>
						<?php else : ?>
							<span class="notesync-task-checklist__mark" aria-hidden="true"><?php echo $completed ? '&#10003;' : '&#9675;'; ?></span>
						<?php endif; ?>
						<span class="notesync-task-checklist__text">
							<span class="notesync-task-checklist__intent"><?php echo esc_html( $intent ); ?></span>
							<?php if ( $show_value ) : ?>
								<span class="notesync-task-checklist__value"><?php echo esc_html( $value ); ?></span>
							<?php endif; ?>
						</span>
						<?php if ( $can_edit ) : ?>
							<button
								type="button"
								class="notesync-task-checklist__edit"
								data-notesync-edit-task
								aria-label="<?php esc_attr_e( 'Edit task', 'notesync-ai-notes-to-tasks' ); ?>"
							>&#9998;</button>
							<button
								type="button"
								class="notesync-task-checklist__remove"
								data-notesync-remove-task
								aria-label="<?php esc_attr_e( 'Remove task', 'notesync-ai-notes-to-tasks' ); ?>"
							>&times;</button>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>

			<?php if ( $can_edit ) : ?>
				<div class="notesync-task-checklist__editor">
					<form class="notesync-task-checklist__add-form" data-notesync-add-task>
						<input
							type="text"
							class="notesync-task-checklist__add-input"
							placeholder="<?php esc_attr_e( 'Add a task…', 'notesync-ai-notes-to-tasks' ); ?>"
							aria-label="<?php esc_attr_e( 'New task', 'notesync-ai-notes-to-tasks' ); ?>"
						/>
						<button type="submit" class="notesync-task-checklist__add-btn">
							<?php esc_html_e( 'Add', 'notesync-ai-notes-to-tasks' ); ?>
						</button>
					</form>

					<details class="notesync-task-checklist__organize">
						<summary><?php esc_html_e( 'Extract tasks with AI', 'notesync-ai-notes-to-tasks' ); ?></summary>
						<label class="notesync-add-notes__field" for="<?php echo esc_attr( 'notesync-organize-input-' . $ticket_id ); ?>">
							<span class="screen-reader-text"><?php esc_html_e( 'Meeting notes or task list', 'notesync-ai-notes-to-tasks' ); ?></span>
							<textarea
								id="<?php echo esc_attr( 'notesync-organize-input-' . $ticket_id ); ?>"
								class="notesync-task-checklist__organize-input"
								rows="4"
								placeholder="<?php esc_attr_e( "Paste meeting notes or bullet points about changes for this page…", 'notesync-ai-notes-to-tasks' ); ?>"
							></textarea>
						</label>
						<button type="button" class="notesync-inbox-btn notesync-inbox-btn--secondary notesync-inbox-btn--compact" data-notesync-organize-tasks data-default-label="<?php esc_attr_e( 'Extract tasks with AI', 'notesync-ai-notes-to-tasks' ); ?>">
							<?php esc_html_e( 'Extract tasks with AI', 'notesync-ai-notes-to-tasks' ); ?>
						</button>
					</details>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Compact Kanban card — page pill, title, progress; opens detail modal on click.
	 *
	 * @param array<string, mixed> $view Ticket view data.
	 */
	private function render_board_ticket_card( array $view, string $board_column_id ): void {
		$task_count = (int) $view['task_count'];
		$completed  = (int) $view['completed'];
		$hint       = '';

		if ( $view['is_error'] && '' !== $view['error_message'] ) {
			$hint = (string) $view['error_message'];
		} elseif ( $view['has_no_tasks'] ) {
			$hint = __( 'No tasks yet', 'notesync-ai-notes-to-tasks' );
		} elseif ( $view['needs_content'] ) {
			$hint = __( 'Paste note content', 'notesync-ai-notes-to-tasks' );
		}

		$picker_id = 'notesync-target-picker-' . (int) $view['id'];
		$has_target = (int) $view['target_id'] > 0;

		?>
		<article
			class="notesync-ticket-card notesync-board-card is-<?php echo esc_attr( (string) $view['card_state'] ); ?>"
			draggable="true"
			data-ticket-id="<?php echo esc_attr( (string) $view['id'] ); ?>"
			data-column-id="<?php echo esc_attr( $board_column_id ); ?>"
			data-sort-order="<?php echo esc_attr( (string) (int) ( $view['sort_order'] ?? 0 ) ); ?>"
		>
			<div class="notesync-board-card__top">
				<?php if ( ! empty( $view['can_assign_target'] ) ) : ?>
					<button
						type="button"
						class="notesync-board-card__page-pill notesync-target-assign-trigger<?php echo $has_target ? '' : ' is-muted'; ?>"
						data-ticket-id="<?php echo esc_attr( (string) $view['id'] ); ?>"
						data-target-id="<?php echo esc_attr( (string) $view['target_id'] ); ?>"
						aria-expanded="false"
						aria-controls="<?php echo esc_attr( $picker_id ); ?>"
					>
						<?php
						if ( $has_target ) {
							echo esc_html( (string) $view['target_title'] );
						} else {
							esc_html_e( 'Unassigned', 'notesync-ai-notes-to-tasks' );
						}
						?>
					</button>
				<?php elseif ( $has_target ) : ?>
					<span class="notesync-board-card__page-pill"><?php echo esc_html( (string) $view['target_title'] ); ?></span>
				<?php endif; ?>

				<?php $this->render_ticket_card_menu( $view, array( 'show_primary_action' => true, 'show_retry' => true ) ); ?>
			</div>

			<div class="notesync-board-card__body" data-notesync-open-ticket>
				<h3 class="notesync-board-card__title"><?php echo esc_html( (string) $view['title'] ); ?></h3>

				<?php if ( $task_count > 0 ) : ?>
					<div class="notesync-board-card__footer">
						<span class="notesync-board-card__tasks"><?php echo esc_html( sprintf( '%d/%d', $completed, $task_count ) ); ?></span>
						<div
							class="notesync-board-card__bar"
							role="progressbar"
							aria-valuenow="<?php echo esc_attr( (string) $view['progress_percent'] ); ?>"
							aria-valuemin="0"
							aria-valuemax="100"
							aria-label="<?php esc_attr_e( 'Task progress', 'notesync-ai-notes-to-tasks' ); ?>"
						>
							<span style="width: <?php echo esc_attr( (string) $view['progress_percent'] ); ?>%;"></span>
						</div>
					</div>
				<?php endif; ?>

				<?php if ( '' !== $hint ) : ?>
					<p class="notesync-board-card__hint<?php echo $view['is_error'] ? ' is-error' : ''; ?>"><?php echo esc_html( $hint ); ?></p>
				<?php endif; ?>
			</div>

			<?php if ( ! empty( $view['can_assign_target'] ) ) : ?>
				<div
					id="<?php echo esc_attr( $picker_id ); ?>"
					class="notesync-target-picker notesync-board-card__picker"
					data-ticket-id="<?php echo esc_attr( (string) $view['id'] ); ?>"
					hidden
				>
					<label class="screen-reader-text" for="<?php echo esc_attr( 'notesync-target-search-' . (int) $view['id'] ); ?>">
						<?php esc_html_e( 'Search posts to assign', 'notesync-ai-notes-to-tasks' ); ?>
					</label>
					<input
						type="search"
						class="notesync-target-picker__search"
						id="<?php echo esc_attr( 'notesync-target-search-' . (int) $view['id'] ); ?>"
						placeholder="<?php esc_attr_e( 'Search posts…', 'notesync-ai-notes-to-tasks' ); ?>"
						autocomplete="off"
					/>
					<div class="notesync-target-picker__results" aria-live="polite"></div>
				</div>
			<?php endif; ?>
		</article>
		<?php
	}

	/**
	 * Whether the card menu should include a separate WordPress editor link.
	 *
	 * @param array<string, mixed> $view    Ticket view data.
	 * @param array<string, bool>  $options Menu options.
	 */
	private function should_show_target_edit_link( array $view, array $options ): bool {
		$target_edit_url = is_string( $view['target_edit_url'] ?? '' ) ? $view['target_edit_url'] : '';
		$target_id       = (int) ( $view['target_id'] ?? 0 );

		if ( '' === $target_edit_url || $target_id <= 0 || ! current_user_can( 'edit_post', $target_id ) ) {
			return false;
		}

		if (
			$options['show_primary_action']
			&& ! empty( $view['is_actionable'] )
			&& ! empty( $view['action_url'] )
			&& (int) ( $view['task_count'] ?? 0 ) > 0
		) {
			$normalized_action = remove_query_arg(
				NoteSync_Post_Type::TICKET_QUERY_ARG,
				(string) $view['action_url']
			);

			if ( untrailingslashit( $normalized_action ) === untrailingslashit( $target_edit_url ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @param array<string, mixed> $view Ticket view data.
	 * @param array<string, bool>  $options show_primary_action, show_retry, use_inbox_filter.
	 */
	private function render_ticket_card_menu( array $view, array $options = array() ): void {
		$options = array_merge(
			array(
				'show_primary_action' => false,
				'show_retry'          => false,
				'use_inbox_filter'    => true,
			),
			$options
		);

		$target_edit_url = is_string( $view['target_edit_url'] ) ? $view['target_edit_url'] : '';
		$show_target_edit = $this->should_show_target_edit_link( $view, $options );
		$has_menu        = $view['can_archive']
			|| $view['is_archived']
			|| ( $options['show_primary_action'] && $view['is_actionable'] && $view['action_url'] && (int) $view['task_count'] > 0 )
			|| ( $options['show_retry'] && ! empty( $view['can_retry'] ) )
			|| $show_target_edit
			|| current_user_can( 'delete_post', $view['id'] );

		if ( ! $has_menu ) {
			return;
		}

		$filter_field = $options['use_inbox_filter']
			? '<input type="hidden" name="notesync_inbox_filter" value="' . esc_attr( $this->get_inbox_filter() ) . '" />'
			: '';
		?>
		<details class="notesync-card-menu">
			<summary class="notesync-card-menu__trigger" aria-label="<?php esc_attr_e( 'Ticket actions', 'notesync-ai-notes-to-tasks' ); ?>">
				<span aria-hidden="true">&#8942;</span>
			</summary>
			<div class="notesync-card-menu__panel">
				<?php if ( $options['show_primary_action'] && $view['is_actionable'] && $view['action_url'] && (int) $view['task_count'] > 0 ) : ?>
					<a class="notesync-card-menu__item" href="<?php echo esc_url( (string) $view['action_url'] ); ?>">
						<?php echo esc_html( (string) $view['action_label'] ); ?>
					</a>
				<?php endif; ?>

				<?php if ( $options['show_retry'] && ! empty( $view['can_retry'] ) ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="notesync-card-menu__item-form">
						<?php wp_nonce_field( 'notesync_retry_ticket_' . $view['id'] ); ?>
						<input type="hidden" name="action" value="notesync_retry_ticket" />
						<input type="hidden" name="ticket_id" value="<?php echo esc_attr( (string) $view['id'] ); ?>" />
						<?php echo $filter_field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<button type="submit" class="notesync-card-menu__item">
							<?php esc_html_e( 'Retry AI', 'notesync-ai-notes-to-tasks' ); ?>
						</button>
					</form>
				<?php endif; ?>

				<?php if ( $view['can_archive'] ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="notesync-card-menu__item-form">
						<?php wp_nonce_field( 'notesync_archive_ticket_' . $view['id'] ); ?>
						<input type="hidden" name="action" value="notesync_archive_ticket" />
						<input type="hidden" name="ticket_id" value="<?php echo esc_attr( (string) $view['id'] ); ?>" />
						<?php echo $filter_field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<button type="submit" class="notesync-card-menu__item">
							<?php esc_html_e( 'Archive', 'notesync-ai-notes-to-tasks' ); ?>
						</button>
					</form>
				<?php endif; ?>

				<?php if ( $view['is_archived'] && current_user_can( 'edit_post', $view['id'] ) ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="notesync-card-menu__item-form">
						<?php wp_nonce_field( 'notesync_unarchive_ticket_' . $view['id'] ); ?>
						<input type="hidden" name="action" value="notesync_unarchive_ticket" />
						<input type="hidden" name="ticket_id" value="<?php echo esc_attr( (string) $view['id'] ); ?>" />
						<?php echo $filter_field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<button type="submit" class="notesync-card-menu__item">
							<?php esc_html_e( 'Restore to inbox', 'notesync-ai-notes-to-tasks' ); ?>
						</button>
					</form>
				<?php endif; ?>

				<?php if ( $show_target_edit ) : ?>
					<a class="notesync-card-menu__item" href="<?php echo esc_url( $target_edit_url ); ?>">
						<?php esc_html_e( 'Open in WordPress', 'notesync-ai-notes-to-tasks' ); ?>
					</a>
				<?php endif; ?>

				<?php if ( current_user_can( 'delete_post', $view['id'] ) ) : ?>
					<form
						method="post"
						action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
						class="notesync-card-menu__item-form"
						onsubmit="return confirm('<?php echo esc_js( __( 'Delete this ticket permanently?', 'notesync-ai-notes-to-tasks' ) ); ?>');"
					>
						<?php wp_nonce_field( 'notesync_delete_ticket_' . $view['id'] ); ?>
						<input type="hidden" name="action" value="notesync_delete_ticket" />
						<input type="hidden" name="ticket_id" value="<?php echo esc_attr( (string) $view['id'] ); ?>" />
						<?php echo $filter_field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<button type="submit" class="notesync-card-menu__item notesync-card-menu__item--danger">
							<?php esc_html_e( 'Delete', 'notesync-ai-notes-to-tasks' ); ?>
						</button>
					</form>
				<?php endif; ?>
			</div>
		</details>
		<?php
	}

	/**
	 * @param array<string, mixed> $view Ticket view data.
	 */
	private function render_inbox_ticket_card( array $view, string $board_column_id = '' ): void {
		if ( '' !== $board_column_id ) {
			$this->render_board_ticket_card( $view, $board_column_id );
			return;
		}

		?>
		<article class="notesync-ticket-card is-<?php echo esc_attr( (string) $view['card_state'] ); ?>">
			<div class="notesync-ticket-card__shell">
				<div class="notesync-ticket-card__main">
					<div class="notesync-ticket-card__header">
						<div class="notesync-ticket-card__header-main">
							<span class="notesync-status-pill <?php echo esc_attr( (string) $view['status_class'] ); ?>">
								<?php echo esc_html( (string) $view['status_label'] ); ?>
							</span>
						</div>

						<?php $this->render_ticket_card_menu( $view ); ?>
					</div>

					<h2 class="notesync-ticket-card__title"><?php echo esc_html( (string) $view['title'] ); ?></h2>
					<time class="notesync-ticket-card__created" datetime="<?php echo esc_attr( get_post_time( 'c', true, $view['id'] ) ); ?>">
						<?php echo esc_html( (string) $view['received_exact'] ); ?>
					</time>

					<div class="notesync-ticket-card__target-row">
						<p class="notesync-ticket-card__target<?php echo (int) $view['target_id'] > 0 ? '' : ' is-muted'; ?>">
							<span class="notesync-ticket-card__target-label"><?php esc_html_e( 'Target', 'notesync-ai-notes-to-tasks' ); ?></span>
							<span class="notesync-ticket-card__target-value">
								<?php if ( (int) $view['target_id'] > 0 ) : ?>
									<?php echo esc_html( (string) $view['target_title'] ); ?>
								<?php else : ?>
									<em><?php esc_html_e( 'Unassigned', 'notesync-ai-notes-to-tasks' ); ?></em>
								<?php endif; ?>
							</span>
						</p>

						<?php if ( ! empty( $view['can_assign_target'] ) ) : ?>
							<button
								type="button"
								class="notesync-target-assign-trigger"
								data-ticket-id="<?php echo esc_attr( (string) $view['id'] ); ?>"
								data-target-id="<?php echo esc_attr( (string) $view['target_id'] ); ?>"
								aria-expanded="false"
								aria-controls="<?php echo esc_attr( 'notesync-target-picker-' . (int) $view['id'] ); ?>"
							>
								<?php echo (int) $view['target_id'] > 0 ? esc_html__( 'Reassign', 'notesync-ai-notes-to-tasks' ) : esc_html__( 'Assign', 'notesync-ai-notes-to-tasks' ); ?>
							</button>
						<?php endif; ?>
					</div>

					<?php if ( ! empty( $view['can_assign_target'] ) ) : ?>
						<div
							id="<?php echo esc_attr( 'notesync-target-picker-' . (int) $view['id'] ); ?>"
							class="notesync-target-picker"
							data-ticket-id="<?php echo esc_attr( (string) $view['id'] ); ?>"
							hidden
						>
							<label class="screen-reader-text" for="<?php echo esc_attr( 'notesync-target-search-' . (int) $view['id'] ); ?>">
								<?php esc_html_e( 'Search posts to assign', 'notesync-ai-notes-to-tasks' ); ?>
							</label>
							<input
								type="search"
								class="notesync-target-picker__search"
								id="<?php echo esc_attr( 'notesync-target-search-' . (int) $view['id'] ); ?>"
								placeholder="<?php esc_attr_e( 'Search posts…', 'notesync-ai-notes-to-tasks' ); ?>"
								autocomplete="off"
							/>
							<div class="notesync-target-picker__results" aria-live="polite"></div>
						</div>
					<?php endif; ?>

					<?php if ( $view['is_archived'] ) : ?>
						<p class="notesync-ticket-card__note is-muted"><?php esc_html_e( 'Archived ticket', 'notesync-ai-notes-to-tasks' ); ?></p>
					<?php elseif ( $view['is_completed'] ) : ?>
						<p class="notesync-ticket-card__note is-success"><?php esc_html_e( 'All tasks completed', 'notesync-ai-notes-to-tasks' ); ?></p>
					<?php elseif ( $view['is_error'] && '' !== $view['error_message'] ) : ?>
						<p class="notesync-ticket-card__note is-error"><?php echo esc_html( (string) $view['error_message'] ); ?></p>
					<?php elseif ( $view['has_no_tasks'] ) : ?>
						<p class="notesync-ticket-card__note is-warning"><?php esc_html_e( 'No tasks generated yet.', 'notesync-ai-notes-to-tasks' ); ?></p>
					<?php endif; ?>
				</div>

				<div class="notesync-ticket-card__aside">
					<div class="notesync-task-progress" aria-label="<?php esc_attr_e( 'Task progress', 'notesync-ai-notes-to-tasks' ); ?>">
						<div class="notesync-task-progress__header">
							<span><?php esc_html_e( 'Tasks', 'notesync-ai-notes-to-tasks' ); ?></span>
							<strong><?php echo esc_html( sprintf( '%d / %d', (int) $view['completed'], (int) $view['task_count'] ) ); ?></strong>
						</div>
						<div class="notesync-task-progress__track">
							<div class="notesync-task-progress__fill" style="width: <?php echo esc_attr( (string) $view['progress_percent'] ); ?>%;"></div>
						</div>
						<?php if ( (int) $view['task_count'] > 0 ) : ?>
							<button
								type="button"
								class="notesync-task-list-toggle"
								aria-expanded="false"
								aria-controls="<?php echo esc_attr( 'notesync-task-list-' . (int) $view['id'] ); ?>"
								data-label-open="<?php esc_attr_e( 'Open Task List', 'notesync-ai-notes-to-tasks' ); ?>"
								data-label-close="<?php esc_attr_e( 'Close Task List', 'notesync-ai-notes-to-tasks' ); ?>"
							>
								<?php esc_html_e( 'Open Task List', 'notesync-ai-notes-to-tasks' ); ?>
							</button>
						<?php endif; ?>
					</div>

					<div class="notesync-ticket-card__actions">
						<?php if ( $view['needs_content'] && current_user_can( 'edit_post', $view['id'] ) ) : ?>
							<details class="notesync-note-fix">
								<summary class="notesync-inbox-btn notesync-inbox-btn--secondary"><?php esc_html_e( 'Paste note content', 'notesync-ai-notes-to-tasks' ); ?></summary>
								<div class="notesync-note-fix__panel">
									<p><?php esc_html_e( 'This ticket only has a reference or ID — paste the full note text to generate tasks.', 'notesync-ai-notes-to-tasks' ); ?></p>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="notesync-note-fix-form">
										<?php wp_nonce_field( 'notesync_update_note_' . $view['id'] ); ?>
										<input type="hidden" name="action" value="notesync_update_note" />
										<input type="hidden" name="ticket_id" value="<?php echo esc_attr( (string) $view['id'] ); ?>" />
										<input type="hidden" name="notesync_inbox_filter" value="<?php echo esc_attr( $this->get_inbox_filter() ); ?>" />
										<textarea name="notesync_note_content" rows="4" placeholder="<?php esc_attr_e( 'Paste the full note text here…', 'notesync-ai-notes-to-tasks' ); ?>" required></textarea>
										<button type="submit" class="notesync-inbox-btn notesync-inbox-btn--primary">
											<?php esc_html_e( 'Save & process', 'notesync-ai-notes-to-tasks' ); ?>
										</button>
									</form>
								</div>
							</details>
						<?php elseif ( $view['is_actionable'] && $view['action_url'] && $view['task_count'] > 0 ) : ?>
							<a class="notesync-inbox-btn notesync-inbox-btn--primary" href="<?php echo esc_url( (string) $view['action_url'] ); ?>">
								<?php echo esc_html( (string) $view['action_label'] ); ?>
							</a>
						<?php elseif ( $view['can_retry'] ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="notesync-inline-form">
								<?php wp_nonce_field( 'notesync_retry_ticket_' . $view['id'] ); ?>
								<input type="hidden" name="action" value="notesync_retry_ticket" />
								<input type="hidden" name="ticket_id" value="<?php echo esc_attr( (string) $view['id'] ); ?>" />
								<input type="hidden" name="notesync_inbox_filter" value="<?php echo esc_attr( $this->get_inbox_filter() ); ?>" />
								<button type="submit" class="notesync-inbox-btn notesync-inbox-btn--primary">
									<?php esc_html_e( 'Retry AI', 'notesync-ai-notes-to-tasks' ); ?>
								</button>
							</form>
						<?php endif; ?>
					</div>
				</div>
			</div>
			<?php $this->render_ticket_task_checklist( $view ); ?>
		</article>
		<?php
	}

private function get_inbox_status_badge( string $inbox_bucket, string $status, bool $is_error, bool $has_no_tasks ): array {
		if ( NoteSync_Post_Type::INBOX_ARCHIVED === $inbox_bucket ) {
			return array(
				'status' => 'archived',
				'label'  => __( 'Archived', 'notesync-ai-notes-to-tasks' ),
				'class'  => 'is-archived',
			);
		}

		if ( $is_error ) {
			return array(
				'status' => NoteSync_Post_Type::STATUS_ERROR,
				'label'  => __( 'Error', 'notesync-ai-notes-to-tasks' ),
				'class'  => 'is-error',
			);
		}

		if ( NoteSync_Post_Type::INBOX_COMPLETE === $inbox_bucket ) {
			return array(
				'status' => NoteSync_Post_Type::STATUS_COMPLETED,
				'label'  => __( 'Complete', 'notesync-ai-notes-to-tasks' ),
				'class'  => 'is-completed',
			);
		}

		if ( $has_no_tasks ) {
			return array(
				'status' => 'attention',
				'label'  => __( 'Needs attention', 'notesync-ai-notes-to-tasks' ),
				'class'  => 'is-warning',
			);
		}

		if ( NoteSync_Post_Type::STATUS_PROCESSING === $status ) {
			return array(
				'status' => NoteSync_Post_Type::STATUS_PROCESSING,
				'label'  => __( 'Processing', 'notesync-ai-notes-to-tasks' ),
				'class'  => 'is-processing',
			);
		}

		if ( NoteSync_Post_Type::STATUS_PENDING === $status || '' === $status ) {
			return array(
				'status' => NoteSync_Post_Type::STATUS_PENDING,
				'label'  => __( 'Pending', 'notesync-ai-notes-to-tasks' ),
				'class'  => 'is-pending',
			);
		}

		return array(
			'status' => 'in_progress',
			'label'  => __( 'In progress', 'notesync-ai-notes-to-tasks' ),
			'class'  => 'is-incomplete',
		);
	}

	private function get_status_label( string $status ): string {
		if ( 'archived' === $status ) {
			return __( 'Archived', 'notesync-ai-notes-to-tasks' );
		}

		$labels = array(
			NoteSync_Post_Type::STATUS_PENDING    => __( 'Pending', 'notesync-ai-notes-to-tasks' ),
			NoteSync_Post_Type::STATUS_PROCESSING => __( 'Processing', 'notesync-ai-notes-to-tasks' ),
			NoteSync_Post_Type::STATUS_READY      => __( 'Ready', 'notesync-ai-notes-to-tasks' ),
			NoteSync_Post_Type::STATUS_COMPLETED  => __( 'Completed', 'notesync-ai-notes-to-tasks' ),
			NoteSync_Post_Type::STATUS_ERROR      => __( 'Error', 'notesync-ai-notes-to-tasks' ),
		);

		return $labels[ $status ] ?? ucfirst( $status );
	}

	private function get_status_pill_class( string $status ): string {
		if ( 'archived' === $status ) {
			return 'is-archived';
		}

		$classes = array(
			NoteSync_Post_Type::STATUS_PENDING    => 'is-pending',
			NoteSync_Post_Type::STATUS_PROCESSING => 'is-processing',
			NoteSync_Post_Type::STATUS_READY      => 'is-ready',
			NoteSync_Post_Type::STATUS_COMPLETED  => 'is-completed',
			NoteSync_Post_Type::STATUS_ERROR      => 'is-error',
		);

		return $classes[ $status ] ?? 'is-pending';
	}

	/**
	 * Builds an inbox admin URL.
	 *
	 * @param array<string, scalar> $args Query arguments.
	 */
	private function inbox_url( array $args = array() ): string {
		$query = array_merge(
			array(
				'page' => 'notesync-inbox',
			),
			$args
		);

		return add_query_arg( $query, admin_url( 'admin.php' ) );
	}

	/**
	 * @param array<string, scalar> $args Optional redirect query args.
	 */
	private function redirect_inbox( array $args = array() ): void {
		wp_safe_redirect( $this->inbox_url( $args ) );
		exit;
	}

	/**
	 * @param array<string, scalar> $args Query arguments.
	 */
	private function archive_url( array $args = array() ): string {
		return add_query_arg(
			array_merge(
				array(
					'page' => 'notesync-archive',
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * @param array<string, scalar> $args Optional redirect query args.
	 */
	private function redirect_archive( array $args = array() ): void {
		wp_safe_redirect( $this->archive_url( $args ) );
		exit;
	}

	/**
	 * Redirects to the board or archive page after a ticket action.
	 *
	 * @param array<string, scalar> $args Query arguments.
	 */
	private function redirect_after_ticket_action( array $args = array() ): void {
		$return_page = isset( $_POST['notesync_return_page'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			? sanitize_key( wp_unslash( (string) $_POST['notesync_return_page'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			: 'board';

		if ( 'archive' === $return_page ) {
			$this->redirect_archive( $args );
		}

		$this->redirect_inbox( $args );
	}

	private function get_redirect_filter(): string {
		$filter = isset( $_POST['notesync_inbox_filter'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			? sanitize_key( wp_unslash( (string) $_POST['notesync_inbox_filter'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			: NoteSync_Post_Type::INBOX_INCOMPLETE;

		$allowed = array(
			NoteSync_Post_Type::INBOX_INCOMPLETE,
			NoteSync_Post_Type::INBOX_COMPLETE,
			NoteSync_Post_Type::INBOX_ARCHIVED,
		);

		return in_array( $filter, $allowed, true ) ? $filter : NoteSync_Post_Type::INBOX_INCOMPLETE;
	}

	/**
	 * Creates one or more tickets from manually pasted meeting notes.
	 */
	public function handle_update_note(): void {
		$ticket_id = isset( $_POST['ticket_id'] ) ? absint( wp_unslash( $_POST['ticket_id'] ) ) : 0;

		check_admin_referer( 'notesync_update_note_' . $ticket_id );

		if ( ! current_user_can( 'edit_post', $ticket_id ) ) {
			wp_die( esc_html__( 'You do not have permission to update ticket content.', 'notesync-ai-notes-to-tasks' ) );
		}

		$content = isset( $_POST['notesync_note_content'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['notesync_note_content'] ) ) : '';

		if ( '' === trim( $content ) ) {
			wp_die( esc_html__( 'Note content cannot be empty.', 'notesync-ai-notes-to-tasks' ) );
		}

		$ticket = get_post( $ticket_id );

		if ( ! $ticket instanceof WP_Post || NoteSync_Post_Type::POST_TYPE !== $ticket->post_type ) {
			wp_die( esc_html__( 'Ticket not found.', 'notesync-ai-notes-to-tasks' ) );
		}

		update_post_meta( $ticket_id, NoteSync_Post_Type::META_RAW_MARKDOWN, $content );
		wp_update_post(
			array(
				'ID'           => $ticket_id,
				'post_content' => $content,
			)
		);

		$payload = array(
			'title'        => (string) get_post_meta( $ticket_id, NoteSync_Post_Type::META_SOURCE_TITLE, true ),
			'summary'      => $content,
			'folder'       => (string) get_post_meta( $ticket_id, NoteSync_Post_Type::META_SOURCE_FOLDER, true ),
			'source_link' => (string) get_post_meta( $ticket_id, NoteSync_Post_Type::META_SOURCE_LINK, true ),
		);

		$result = $this->run_ai_processing_for_ticket( $ticket_id, $payload );

		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( $this->inbox_url( array( 'filter' => $this->get_redirect_filter() ) ) );
			exit;
		}

		wp_safe_redirect( $this->inbox_url( array( 'filter' => $this->get_redirect_filter() ) ) );
		exit;
	}

	/**
	 * Runs LLM task extraction and saves resulting ticket(s).
	 *
	 * @param array<string, mixed> $payload Normalized note payload.
	 * @return int|WP_Error Number of tickets saved.
	 */
	private function run_ai_processing_for_ticket( int $ticket_id, array $payload ) {
		update_post_meta( $ticket_id, NoteSync_Post_Type::META_STATUS, NoteSync_Post_Type::STATUS_PROCESSING );

		$result = notesync()->processor->process_into_tickets( $ticket_id, $payload );

		if ( is_wp_error( $result ) ) {
			notesync()->post_type->mark_error( $ticket_id, $result->get_error_message() );

			return $result;
		}

		$ticket_ids = notesync()->post_type->apply_resolutions( $ticket_id, $payload, $result );

		if ( is_wp_error( $ticket_ids ) ) {
			notesync()->post_type->mark_error( $ticket_id, $ticket_ids->get_error_message() );

			return $ticket_ids;
		}

		return count( $ticket_ids );
	}

	/**
	 * Builds a default title for pasted notes when none is provided.
	 */
	private function default_pasted_note_title( string $content ): string {
		$first_line = trim( strtok( NoteSync_Note_Parser::normalize_inbound_text( $content ), "\n" ) ?: '' );

		if ( '' !== $first_line && strlen( $first_line ) <= 80 && ! NoteSync_Note_Parser::looks_like_reference_only( $first_line ) ) {
			return sanitize_text_field( $first_line );
		}

		return sprintf(
			/* translators: %s: localized date */
			__( 'Pasted note — %s', 'notesync-ai-notes-to-tasks' ),
			wp_date( get_option( 'date_format' ) )
		);
	}

	/**
	 * Re-runs AI processing for a failed ticket.
	 */
	public function handle_retry_ticket(): void {
		$ticket_id = isset( $_POST['ticket_id'] ) ? absint( wp_unslash( $_POST['ticket_id'] ) ) : 0;

		check_admin_referer( 'notesync_retry_ticket_' . $ticket_id );

		if ( ! current_user_can( 'edit_post', $ticket_id ) ) {
			wp_die( esc_html__( 'You do not have permission to retry ticket processing.', 'notesync-ai-notes-to-tasks' ) );
		}

		$ticket = get_post( $ticket_id );

		if ( ! $ticket instanceof WP_Post || NoteSync_Post_Type::POST_TYPE !== $ticket->post_type ) {
			wp_die( esc_html__( 'Ticket not found.', 'notesync-ai-notes-to-tasks' ) );
		}

		$payload = NoteSync_Webhook_Payload::payload_for_ticket( $ticket_id, true );
		$payload['source_link'] = (string) get_post_meta( $ticket_id, NoteSync_Post_Type::META_SOURCE_LINK, true );

		update_post_meta( $ticket_id, NoteSync_Post_Type::META_RAW_MARKDOWN, $payload['summary'] );
		wp_update_post(
			array(
				'ID'           => $ticket_id,
				'post_content' => $payload['summary'],
			)
		);

		update_post_meta( $ticket_id, NoteSync_Post_Type::META_STATUS, NoteSync_Post_Type::STATUS_PROCESSING );

		$result = notesync()->processor->process_into_tickets( $ticket_id, $payload );

		if ( is_wp_error( $result ) ) {
			notesync()->post_type->mark_error( $ticket_id, $result->get_error_message() );
		} else {
			notesync()->post_type->apply_resolutions( $ticket_id, $payload, $result );
		}

		$this->redirect_inbox(
			array(
				'filter'            => $this->get_redirect_filter(),
				'notesync_retried' => is_wp_error( $result ) ? '0' : '1',
			)
		);
	}

	/**
	 * Archives a completed ticket.
	 */
	public function handle_archive_ticket(): void {
		$ticket_id = isset( $_POST['ticket_id'] ) ? absint( wp_unslash( $_POST['ticket_id'] ) ) : 0;

		check_admin_referer( 'notesync_archive_ticket_' . $ticket_id );

		if ( ! current_user_can( 'edit_post', $ticket_id ) ) {
			wp_die( esc_html__( 'You do not have permission to archive this ticket.', 'notesync-ai-notes-to-tasks' ) );
		}

		$ticket = get_post( $ticket_id );

		if ( ! $ticket instanceof WP_Post || NoteSync_Post_Type::POST_TYPE !== $ticket->post_type ) {
			wp_die( esc_html__( 'Ticket not found.', 'notesync-ai-notes-to-tasks' ) );
		}

		$tasks = notesync()->post_type->get_tasks( $ticket_id );

		if ( ! notesync()->post_type->ticket_is_completed( $ticket_id, $tasks ) ) {
			wp_die( esc_html__( 'Only completed tickets can be archived.', 'notesync-ai-notes-to-tasks' ) );
		}

		notesync()->post_type->set_archived( $ticket_id, true );

		$this->redirect_inbox(
			array(
				'notesync_archived' => '1',
			)
		);
	}

	/**
	 * Archives every completed ticket that is not already archived.
	 */
	public function handle_archive_complete(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to archive tickets.', 'notesync-ai-notes-to-tasks' ) );
		}

		check_admin_referer( 'notesync_archive_complete' );

		$tickets = get_posts(
			array(
				'post_type'      => NoteSync_Post_Type::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		$archived = 0;

		foreach ( $tickets as $ticket_id ) {
			$ticket_id = (int) $ticket_id;

			if ( ! current_user_can( 'edit_post', $ticket_id ) ) {
				continue;
			}

			if ( notesync()->post_type->is_archived( $ticket_id ) ) {
				continue;
			}

			$tasks = notesync()->post_type->get_tasks( $ticket_id );

			if ( ! notesync()->post_type->ticket_is_completed( $ticket_id, $tasks ) ) {
				continue;
			}

			notesync()->post_type->set_archived( $ticket_id, true );
			++$archived;
		}

		$this->redirect_archive(
			array(
				'notesync_archived_bulk' => (string) $archived,
			)
		);
	}

	/**
	 * Restores an archived ticket to the active inbox.
	 */
	public function handle_unarchive_ticket(): void {
		$ticket_id = isset( $_POST['ticket_id'] ) ? absint( wp_unslash( $_POST['ticket_id'] ) ) : 0;

		check_admin_referer( 'notesync_unarchive_ticket_' . $ticket_id );

		if ( ! current_user_can( 'edit_post', $ticket_id ) ) {
			wp_die( esc_html__( 'You do not have permission to restore this ticket.', 'notesync-ai-notes-to-tasks' ) );
		}

		$ticket = get_post( $ticket_id );

		if ( ! $ticket instanceof WP_Post || NoteSync_Post_Type::POST_TYPE !== $ticket->post_type ) {
			wp_die( esc_html__( 'Ticket not found.', 'notesync-ai-notes-to-tasks' ) );
		}

		notesync()->post_type->set_archived( $ticket_id, false );

		$this->redirect_inbox(
			array(
				'notesync_unarchived' => '1',
			)
		);
	}

	/**
	 * Permanently deletes a ticket.
	 */
	public function handle_delete_ticket(): void {
		$ticket_id = isset( $_POST['ticket_id'] ) ? absint( wp_unslash( $_POST['ticket_id'] ) ) : 0;

		check_admin_referer( 'notesync_delete_ticket_' . $ticket_id );

		if ( ! current_user_can( 'delete_post', $ticket_id ) ) {
			wp_die( esc_html__( 'You do not have permission to delete this ticket.', 'notesync-ai-notes-to-tasks' ) );
		}

		$ticket = get_post( $ticket_id );

		if ( ! $ticket instanceof WP_Post || NoteSync_Post_Type::POST_TYPE !== $ticket->post_type ) {
			wp_die( esc_html__( 'Ticket not found.', 'notesync-ai-notes-to-tasks' ) );
		}

		$deleted = wp_delete_post( $ticket_id, true );

		$this->redirect_after_ticket_action(
			array(
				'notesync_deleted' => $deleted ? '1' : '0',
			)
		);
	}

	/**
	 * Shows feedback after inbox actions.
	 */
	public function render_inbox_notice(): void {
		if ( ! $this->is_notesync_screen() || ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		if ( isset( $_GET['notesync_deleted'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( '1' === sanitize_text_field( wp_unslash( (string) $_GET['notesync_deleted'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Ticket deleted.', 'notesync-ai-notes-to-tasks' ) . '</p></div>';
				return;
			}

			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Could not delete the ticket.', 'notesync-ai-notes-to-tasks' ) . '</p></div>';
			return;
		}

		if ( isset( $_GET['notesync_archived'] ) && '1' === sanitize_text_field( wp_unslash( (string) $_GET['notesync_archived'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Ticket archived.', 'notesync-ai-notes-to-tasks' ) . '</p></div>';
			return;
		}

		if ( isset( $_GET['notesync_archived_bulk'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$count = absint( wp_unslash( $_GET['notesync_archived_bulk'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

			if ( $count > 0 ) {
				printf(
					'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
					esc_html(
						sprintf(
							/* translators: %d: number of tickets archived */
							_n( '%d ticket archived.', '%d tickets archived.', $count, 'notesync-ai-notes-to-tasks' ),
							$count
						)
					)
				);
				return;
			}

			echo '<div class="notice notice-info is-dismissible"><p>' . esc_html__( 'No completed tickets were ready to archive.', 'notesync-ai-notes-to-tasks' ) . '</p></div>';
			return;
		}

		if ( isset( $_GET['notesync_unarchived'] ) && '1' === sanitize_text_field( wp_unslash( (string) $_GET['notesync_unarchived'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Ticket restored to the inbox.', 'notesync-ai-notes-to-tasks' ) . '</p></div>';
			return;
		}

		if ( isset( $_GET['notesync_retried'] ) && '1' === sanitize_text_field( wp_unslash( (string) $_GET['notesync_retried'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'AI processing re-run for this ticket.', 'notesync-ai-notes-to-tasks' ) . '</p></div>';
			return;
		}

		if ( isset( $_GET['notesync_imported'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$count = absint( wp_unslash( $_GET['notesync_imported'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

			if ( $count > 0 ) {
				printf(
					'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
					esc_html(
						sprintf(
							/* translators: %d: number of tickets created */
							_n( 'Added %d ticket to the board.', 'Added %d tickets to the board.', $count, 'notesync-ai-notes-to-tasks' ),
							$count
						)
					)
				);
			}
		}
	}

	/**
	 * @param array{
	 *     ai_ready: bool,
	 *     is_ready: bool,
	 *     active_provider_id: ?string,
	 *     active_provider_name: string
	 * } $setup Setup status.
	 */
	private function render_setup_status_cards( array $setup ): void {
		?>
		<div class="notesync-status-grid">
			<div class="notesync-status-card <?php echo $setup['ai_ready'] ? 'is-ready' : 'is-warning'; ?>">
				<span class="notesync-status-badge <?php echo $setup['ai_ready'] ? 'is-ready' : 'is-warning'; ?>">
					<?php echo $setup['ai_ready'] ? esc_html__( 'Ready', 'notesync-ai-notes-to-tasks' ) : esc_html__( 'Required', 'notesync-ai-notes-to-tasks' ); ?>
				</span>
				<h2><?php esc_html_e( 'AI Provider', 'notesync-ai-notes-to-tasks' ); ?></h2>
				<p>
					<?php
					if ( $setup['ai_ready'] ) {
						printf(
							/* translators: %s: provider name */
							esc_html__( 'Connected via %s.', 'notesync-ai-notes-to-tasks' ),
							esc_html( $setup['active_provider_name'] )
						);
					} else {
						esc_html_e( 'Add an OpenAI, Anthropic, or Google Gemini API key to generate tickets from your notes.', 'notesync-ai-notes-to-tasks' );
					}
					?>
				</p>
			</div>

			<div class="notesync-status-card <?php echo $setup['is_ready'] ? 'is-ready' : 'is-warning'; ?>">
				<span class="notesync-status-badge <?php echo $setup['is_ready'] ? 'is-ready' : 'is-warning'; ?>">
					<?php echo $setup['is_ready'] ? esc_html__( 'Live', 'notesync-ai-notes-to-tasks' ) : esc_html__( 'Waiting', 'notesync-ai-notes-to-tasks' ); ?>
				</span>
				<h2><?php esc_html_e( 'AI ticket generation', 'notesync-ai-notes-to-tasks' ); ?></h2>
				<p>
					<?php
					echo $setup['is_ready']
						? esc_html__( 'Ready. Use Generate tickets on the board to create work from your notes.', 'notesync-ai-notes-to-tasks' )
						: esc_html__( 'Connect an AI provider to generate tickets from your notes.', 'notesync-ai-notes-to-tasks' );
					?>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders plugin settings.
	 */
	public function render_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access NoteSync settings.', 'notesync-ai-notes-to-tasks' ) );
		}

		$setup = NoteSync_Setup::get_status();
		?>
		<div class="wrap notesync-wrap notesync-wrap--inbox notesync-wrap--settings">
			<?php $this->render_page_heading_h1( __( 'NoteSync Settings', 'notesync-ai-notes-to-tasks' ) ); ?>

			<div class="notesync-inbox-hero notesync-settings-hero">
				<div class="notesync-inbox-hero__intro">
					<?php NoteSync_Branding::render_mark( array( 'class' => 'notesync-brand-mark notesync-brand-mark--hero' ) ); ?>
					<div class="notesync-inbox-hero__copy">
						<p class="notesync-inbox-hero__eyebrow"><?php esc_html_e( 'Settings', 'notesync-ai-notes-to-tasks' ); ?></p>
						<h2 class="notesync-inbox-hero__title"><?php esc_html_e( 'NoteSync', 'notesync-ai-notes-to-tasks' ); ?></h2>
						<p class="notesync-inbox-hero__subtitle">
							<?php esc_html_e( 'Connect AI to generate tickets from your notes.', 'notesync-ai-notes-to-tasks' ); ?>
						</p>
					</div>
				</div>
			</div>

			<?php $this->render_setup_status_cards( $setup ); ?>

			<div class="notesync-panel">
				<h2><?php esc_html_e( 'AI Provider Status', 'notesync-ai-notes-to-tasks' ); ?></h2>
				<p><?php esc_html_e( 'Install one provider plugin, then add its API key under Settings → Connectors. NoteSync uses WordPress AI to read your notes and extract website change tasks.', 'notesync-ai-notes-to-tasks' ); ?></p>
				<?php $this->render_provider_table(); ?>
				<p>
					<a class="button button-secondary" href="<?php echo esc_url( notesync()->ai->get_connectors_admin_url() ); ?>">
						<?php esc_html_e( 'Open Connectors Settings', 'notesync-ai-notes-to-tasks' ); ?>
					</a>
				</p>
			</div>

		</div>
		<?php
	}

	/**
	 * Renders the AI provider status table.
	 */
	public function render_provider_table(): void {
		$statuses = notesync()->ai->get_provider_statuses();
		?>
		<table class="widefat striped notesync-provider-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Provider', 'notesync-ai-notes-to-tasks' ); ?></th>
					<th><?php esc_html_e( 'Plugin', 'notesync-ai-notes-to-tasks' ); ?></th>
					<th><?php esc_html_e( 'API Key', 'notesync-ai-notes-to-tasks' ); ?></th>
					<th><?php esc_html_e( 'Status', 'notesync-ai-notes-to-tasks' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $statuses as $status ) : ?>
					<tr>
						<td>
							<strong><?php echo esc_html( $status['name'] ); ?></strong>
							<?php if ( '' !== $status['credentials_url'] ) : ?>
								<br><a href="<?php echo esc_url( $status['credentials_url'] ); ?>" target="_blank" rel="noreferrer"><?php esc_html_e( 'Get API key', 'notesync-ai-notes-to-tasks' ); ?></a>
							<?php endif; ?>
						</td>
						<td>
							<?php
							if ( $status['plugin_active'] ) {
								esc_html_e( 'Active', 'notesync-ai-notes-to-tasks' );
							} elseif ( $status['plugin_installed'] ) {
								esc_html_e( 'Installed, not active', 'notesync-ai-notes-to-tasks' );
							} else {
								esc_html_e( 'Not installed', 'notesync-ai-notes-to-tasks' );
							}
							?>
						</td>
						<td>
							<?php echo $status['has_api_key'] ? esc_html__( 'Present', 'notesync-ai-notes-to-tasks' ) : esc_html__( 'Missing', 'notesync-ai-notes-to-tasks' ); ?>
						</td>
						<td>
							<span class="notesync-provider-pill <?php echo $status['is_configured'] ? 'is-ready' : 'is-warning'; ?>">
								<?php echo $status['is_configured'] ? esc_html__( 'Ready', 'notesync-ai-notes-to-tasks' ) : esc_html__( 'Not ready', 'notesync-ai-notes-to-tasks' ); ?>
							</span>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Whether the current screen belongs to NoteSync.
	 */
	private function is_notesync_screen(): bool {
		return in_array( $this->get_current_notesync_page(), $this->get_notesync_admin_pages(), true );
	}

	/**
	 * @return list<string>
	 */
	private function get_notesync_admin_pages(): array {
		return array( 'notesync-inbox', 'notesync-archive', 'notesync-settings' );
	}

	/**
	 * @return list<string>
	 */
	private function get_notesync_admin_hooks(): array {
		return array(
			'toplevel_page_notesync-inbox',
			'notesync_page_notesync-archive',
			'notesync_page_notesync-settings',
		);
	}

	private function get_current_notesync_page(): string {
		return isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	private function is_notesync_admin_screen( string $hook_suffix ): bool {
		if ( in_array( $hook_suffix, $this->get_notesync_admin_hooks(), true ) ) {
			return true;
		}

		return in_array( $this->get_current_notesync_page(), $this->get_notesync_admin_pages(), true );
	}
}
