<?php

namespace Apg\OptionsTableManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Admin_Page {
	const PAGE_SLUG        = 'apgotm-options-manager';
	const NONCE_ACTION     = 'apgotm_action';
	const NONCE_FIELD      = 'apgotm_nonce';
	const AJAX_NONCE       = 'apgotm_ajax_action';
	const PER_PAGE_DEFAULT = 20;

	public function register_menu() {
		add_management_page(
			esc_html__( 'Options Table Manager', 'options-table-manager' ),
			esc_html__( 'Options Table Manager', 'options-table-manager' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	public function enqueue_assets( $hook_suffix ) {
		if ( 'tools_page_' . self::PAGE_SLUG !== $hook_suffix ) {
			return;
		}

		wp_register_style(
			'apgotm-admin',
			APGOTM_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			APGOTM_PLUGIN_VERSION
		);

		wp_register_script(
			'apgotm-admin',
			APGOTM_PLUGIN_URL . 'assets/js/admin.js',
			array(),
			APGOTM_PLUGIN_VERSION,
			true
		);

		wp_enqueue_style( 'apgotm-admin' );
		wp_enqueue_script( 'apgotm-admin' );

		wp_localize_script(
			'apgotm-admin',
			'apgotmAdmin',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'ajaxNonce'      => wp_create_nonce( self::AJAX_NONCE ),
				'ajaxAction'     => 'apgotm_update_option',
				'genericConfirm' => __( 'Are you sure? This operation modifies the WordPress options table and can break the website.', 'options-table-manager' ),
				'saveConfirm'    => __( 'Save this option change?', 'options-table-manager' ),
				'savingText'     => __( 'Saving...', 'options-table-manager' ),
				'savedText'      => __( 'Saved.', 'options-table-manager' ),
				'errorText'      => __( 'Saving failed.', 'options-table-manager' ),
				'successSymbol'  => 'OK',
				'errorSymbol'    => '!',
			)
		);
	}

	public function handle_post() {
		$this->verify_manage_options();
		check_admin_referer( self::NONCE_ACTION, self::NONCE_FIELD );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
		$action = isset( $_POST['apgotm_do'] ) ? sanitize_key( wp_unslash( $_POST['apgotm_do'] ) ) : '';

		switch ( $action ) {
			case 'add':
				$this->handle_add();
				break;
			case 'update':
				$this->handle_update();
				break;
			case 'delete':
				$this->handle_delete();
				break;
			default:
				$this->redirect_with_message( 'invalid', true );
		}
	}

	public function handle_ajax_update() {
		$this->verify_manage_options( true );
		check_ajax_referer( self::AJAX_NONCE, 'nonce' );

		$option_id    = $this->get_posted_option_id();
		$option_value = $this->get_posted_option_value();

		if ( 0 === $option_id || ! $this->update_option_value_by_id( $option_id, $option_value ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid request.', 'options-table-manager' ),
				),
				400
			);
		}

		wp_send_json_success(
			array(
				'message' => __( 'Changes saved.', 'options-table-manager' ),
			)
		);
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		global $wpdb;

		$search       = $this->get_search_term();
		$per_page_raw = $this->get_per_page_raw();
		$paged        = $this->get_current_page();
		$per_page     = 'all' === $per_page_raw ? 'all' : max( 1, min( 500, absint( $per_page_raw ) ) );
		$total        = 0;
		$rows         = array();
		$like         = '';

		if ( '' !== $search ) {
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$total = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s OR option_value LIKE %s",
					$like,
					$like
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
			$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options}" );
		}

		if ( 'all' === $per_page ) {
			$total_pages = 1;

			if ( '' !== $search ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT option_id, option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s OR option_value LIKE %s ORDER BY option_id ASC",
						$like,
						$like
					)
				);
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
				$rows = $wpdb->get_results( "SELECT option_id, option_name, option_value FROM {$wpdb->options} ORDER BY option_id ASC" );
			}
		} else {
			$offset      = ( $paged - 1 ) * $per_page;
			$total_pages = max( 1, (int) ceil( $total / $per_page ) );

			if ( '' !== $search ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT option_id, option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s OR option_value LIKE %s ORDER BY option_id ASC LIMIT %d OFFSET %d",
						$like,
						$like,
						$per_page,
						$offset
					)
				);
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT option_id, option_name, option_value FROM {$wpdb->options} ORDER BY option_id ASC LIMIT %d OFFSET %d",
						$per_page,
						$offset
					)
				);
			}
		}

		$base_url = admin_url( 'tools.php?page=' . self::PAGE_SLUG );
		?>
		<div class="wrap apgotm-wrap">
			<h1><?php echo esc_html__( 'Options Table Manager', 'options-table-manager' ); ?></h1>

			<?php $this->render_notice(); ?>

			<div class="notice notice-warning">
				<p><strong><?php echo esc_html__( 'Warning: only modify options you fully understand. Incorrect changes can break the website.', 'options-table-manager' ); ?></strong></p>
			</div>

			<div class="apgotm-card">
				<form method="get" class="apgotm-search">
					<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_SLUG ); ?>">
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php echo esc_attr__( 'Search option name or value...', 'options-table-manager' ); ?>">
					<label for="apgotm-per-page">
						<?php echo esc_html__( 'Show', 'options-table-manager' ); ?>
					</label>
					<select id="apgotm-per-page" name="per_page">
						<option value="20" <?php selected( $per_page_raw, '20' ); ?>>20</option>
						<option value="50" <?php selected( $per_page_raw, '50' ); ?>>50</option>
						<option value="100" <?php selected( $per_page_raw, '100' ); ?>>100</option>
						<option value="all" <?php selected( $per_page_raw, 'all' ); ?>><?php echo esc_html__( 'All', 'options-table-manager' ); ?></option>
					</select>
					<span><?php echo esc_html__( 'rows', 'options-table-manager' ); ?></span>
					<button type="submit" class="button button-primary"><?php echo esc_html__( 'Search', 'options-table-manager' ); ?></button>
					<a class="button" href="<?php echo esc_url( $base_url ); ?>"><?php echo esc_html__( 'Clear', 'options-table-manager' ); ?></a>
				</form>
				<?php if ( 'all' === $per_page ) : ?>
					<p class="description apgotm-danger"><?php echo esc_html__( 'Showing all rows can be slow on large sites.', 'options-table-manager' ); ?></p>
				<?php endif; ?>
			</div>

			<div class="apgotm-card">
				<h2><?php echo esc_html__( 'Add new option', 'options-table-manager' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="apgotm-add-form apgotm-confirm" data-confirm="<?php echo esc_attr__( 'Add this option?', 'options-table-manager' ); ?>">
					<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
					<input type="hidden" name="action" value="apgotm_action">
					<input type="hidden" name="apgotm_do" value="add">
					<input type="text" name="option_name" placeholder="<?php echo esc_attr__( 'Option name', 'options-table-manager' ); ?>" required pattern="[A-Za-z0-9_\-]+">
					<textarea name="option_value" placeholder="<?php echo esc_attr__( 'Option value', 'options-table-manager' ); ?>"></textarea>
					<button type="submit" class="button button-primary"><?php echo esc_html__( 'Add option', 'options-table-manager' ); ?></button>
				</form>
				<p class="description"><?php echo esc_html__( 'Option names are limited to letters, numbers, underscores, and hyphens.', 'options-table-manager' ); ?></p>
			</div>

			<div class="apgotm-table-wrap">
				<table class="widefat striped apgotm-table">
					<thead>
						<tr>
							<th><?php echo esc_html__( 'ID', 'options-table-manager' ); ?></th>
							<th><?php echo esc_html__( 'Name', 'options-table-manager' ); ?></th>
							<th><?php echo esc_html__( 'Value', 'options-table-manager' ); ?></th>
							<th><?php echo esc_html__( 'Actions', 'options-table-manager' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( empty( $rows ) ) : ?>
							<tr>
								<td colspan="4"><?php echo esc_html__( 'No options found.', 'options-table-manager' ); ?></td>
							</tr>
						<?php else : ?>
							<?php foreach ( $rows as $row ) : ?>
								<tr>
									<td data-label="<?php echo esc_attr__( 'ID', 'options-table-manager' ); ?>"><?php echo esc_html( (string) $row->option_id ); ?></td>
									<td data-label="<?php echo esc_attr__( 'Name', 'options-table-manager' ); ?>"><code><?php echo esc_html( $row->option_name ); ?></code></td>
									<td data-label="<?php echo esc_attr__( 'Value', 'options-table-manager' ); ?>">
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="apgotm-update-<?php echo esc_attr( (string) $row->option_id ); ?>" class="apgotm-row-form" data-option-id="<?php echo esc_attr( (string) $row->option_id ); ?>">
											<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
											<input type="hidden" name="action" value="apgotm_action">
											<input type="hidden" name="apgotm_do" value="update">
											<input type="hidden" name="option_id" value="<?php echo esc_attr( (string) $row->option_id ); ?>">
											<textarea name="option_value"><?php echo esc_textarea( $row->option_value ); ?></textarea>
										</form>
									</td>
									<td data-label="<?php echo esc_attr__( 'Actions', 'options-table-manager' ); ?>">
										<button class="button button-primary apgotm-save-row" type="submit" form="apgotm-update-<?php echo esc_attr( (string) $row->option_id ); ?>"><?php echo esc_html__( 'Save', 'options-table-manager' ); ?></button>
										<span class="apgotm-row-status" aria-live="polite"></span>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="apgotm-delete-form apgotm-confirm" data-confirm="<?php echo esc_attr__( 'Delete this option? This cannot be undone.', 'options-table-manager' ); ?>">
											<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
											<input type="hidden" name="action" value="apgotm_action">
											<input type="hidden" name="apgotm_do" value="delete">
											<input type="hidden" name="option_id" value="<?php echo esc_attr( (string) $row->option_id ); ?>">
											<button class="button button-link-delete" type="submit"><?php echo esc_html__( 'Delete', 'options-table-manager' ); ?></button>
										</form>
									</td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			</div>

			<?php if ( 'all' !== $per_page && $total_pages > 1 ) : ?>
				<div class="apgotm-pagination">
					<?php
					$first = $this->get_pagination_url( 1, $search, $per_page );
					$prev  = $this->get_pagination_url( max( 1, $paged - 1 ), $search, $per_page );
					$next  = $this->get_pagination_url( min( $total_pages, $paged + 1 ), $search, $per_page );
					$last  = $this->get_pagination_url( $total_pages, $search, $per_page );
					?>
					<a class="button <?php echo 1 >= $paged ? 'apgotm-disabled' : ''; ?>" href="<?php echo esc_url( $first ); ?>"><?php echo esc_html__( 'First', 'options-table-manager' ); ?></a>
					<a class="button <?php echo 1 >= $paged ? 'apgotm-disabled' : ''; ?>" href="<?php echo esc_url( $prev ); ?>"><?php echo esc_html__( 'Previous', 'options-table-manager' ); ?></a>
					<span>
						<?php
						$page_label = sprintf(
							/* translators: 1: current page number, 2: total number of pages. */
							esc_html__( 'Page %1$d of %2$d', 'options-table-manager' ),
							absint( $paged ),
							absint( $total_pages )
						);

						echo esc_html( $page_label );
						?>
					</span>
					<a class="button <?php echo $paged >= $total_pages ? 'apgotm-disabled' : ''; ?>" href="<?php echo esc_url( $next ); ?>"><?php echo esc_html__( 'Next', 'options-table-manager' ); ?></a>
					<a class="button <?php echo $paged >= $total_pages ? 'apgotm-disabled' : ''; ?>" href="<?php echo esc_url( $last ); ?>"><?php echo esc_html__( 'Last', 'options-table-manager' ); ?></a>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	private function render_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin notice query args.
		$notice_key = isset( $_GET['apgotm_msg'] ) ? sanitize_key( wp_unslash( $_GET['apgotm_msg'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin notice query args.
		$error_key = isset( $_GET['apgotm_err'] ) ? sanitize_key( wp_unslash( $_GET['apgotm_err'] ) ) : '';

		if ( '' !== $notice_key ) {
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
				esc_html( $this->get_message_text( $notice_key ) )
			);
		}

		if ( '' !== $error_key ) {
			printf(
				'<div class="notice notice-error is-dismissible"><p>%s</p></div>',
				esc_html( $this->get_message_text( $error_key ) )
			);
		}
	}

	private function verify_manage_options( $is_ajax = false ) {
		if ( current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( $is_ajax ) {
			wp_send_json_error(
				array(
					'message' => __( 'You do not have permission to access this page.', 'options-table-manager' ),
				),
				403
			);
		}

		wp_die( esc_html__( 'You do not have permission to access this page.', 'options-table-manager' ) );
	}

	private function handle_add() {
		$option_name  = $this->get_posted_option_name();
		$option_value = $this->get_posted_option_value();

		if ( '' === $option_name ) {
			$this->redirect_with_message( 'empty_name', true );
		}

		if ( false !== get_option( $option_name, false ) ) {
			$this->redirect_with_message( 'exists', true );
		}

		if ( ! add_option( $option_name, $option_value ) ) {
			$this->redirect_with_message( 'invalid', true );
		}

		$this->redirect_with_message( 'added' );
	}

	private function handle_update() {
		$option_id    = $this->get_posted_option_id();
		$option_value = $this->get_posted_option_value();

		if ( 0 === $option_id || ! $this->update_option_value_by_id( $option_id, $option_value ) ) {
			$this->redirect_with_message( 'invalid', true );
		}

		$this->redirect_with_message( 'updated' );
	}

	private function handle_delete() {
		$option_id = $this->get_posted_option_id();

		if ( 0 === $option_id ) {
			$this->redirect_with_message( 'invalid', true );
		}

		$option_name = $this->get_option_name_by_id( $option_id );

		if ( ! $option_name ) {
			$this->redirect_with_message( 'invalid', true );
		}

		delete_option( $option_name );
		$this->redirect_with_message( 'deleted' );
	}

	private function get_redirect_url() {
		$default = admin_url( 'tools.php?page=' . self::PAGE_SLUG );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by the caller before redirect.
		$referer = isset( $_POST['_wp_http_referer'] ) ? esc_url_raw( wp_unslash( $_POST['_wp_http_referer'] ) ) : '';

		if ( '' === $referer ) {
			return $default;
		}

		$referer = wp_validate_redirect( $referer, $default );

		return remove_query_arg( array( 'apgotm_msg', 'apgotm_err' ), $referer );
	}

	private function redirect_with_message( $key, $error = false ) {
		$arg = $error ? 'apgotm_err' : 'apgotm_msg';
		wp_safe_redirect( add_query_arg( $arg, sanitize_key( $key ), $this->get_redirect_url() ) );
		exit;
	}

	private function get_message_text( $key ) {
		$messages = array(
			'updated'    => __( 'Changes saved.', 'options-table-manager' ),
			'added'      => __( 'Option added.', 'options-table-manager' ),
			'deleted'    => __( 'Option deleted.', 'options-table-manager' ),
			'invalid'    => __( 'Invalid request.', 'options-table-manager' ),
			'exists'     => __( 'This option already exists.', 'options-table-manager' ),
			'empty_name' => __( 'Option name cannot be empty.', 'options-table-manager' ),
		);

		return isset( $messages[ $key ] ) ? $messages[ $key ] : __( 'Done.', 'options-table-manager' );
	}

	private function get_pagination_url( $page, $search, $per_page ) {
		return add_query_arg(
			array(
				'page'     => self::PAGE_SLUG,
				's'        => $search,
				'per_page' => $per_page,
				'paged'    => $page,
			),
			admin_url( 'tools.php' )
		);
	}

	private function get_option_name_by_id( $option_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$option_name = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_id = %d",
				$option_id
			)
		);

		return is_string( $option_name ) ? $option_name : null;
	}

	private function update_option_value_by_id( $option_id, $new_value ) {
		global $wpdb;

		$option_name = $this->get_option_name_by_id( $option_id );

		if ( ! $option_name ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->update(
			$wpdb->options,
			array(
				'option_value' => $new_value,
			),
			array(
				'option_id' => $option_id,
			),
			array( '%s' ),
			array( '%d' )
		);

		if ( false === $updated ) {
			return false;
		}

		wp_cache_delete( $option_name, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );

		return true;
	}

	private function get_posted_option_name() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by the caller before reading POST data.
		$option_name = isset( $_POST['option_name'] ) ? sanitize_key( wp_unslash( $_POST['option_name'] ) ) : '';

		if ( ! is_string( $option_name ) ) {
			return '';
		}

		return $option_name;
	}

	private function get_posted_option_value() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by the caller before reading POST data.
		$option_value = isset( $_POST['option_value'] ) ? sanitize_textarea_field( wp_unslash( $_POST['option_value'] ) ) : '';

		return is_string( $option_value ) ? $option_value : '';
	}

	private function get_posted_option_id() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by the caller before reading POST data.
		$option_id = isset( $_POST['option_id'] ) ? absint( wp_unslash( $_POST['option_id'] ) ) : 0;

		return $option_id > 0 ? $option_id : 0;
	}

	private function get_search_term() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filtering for the admin list table.
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';

		return is_string( $search ) ? $search : '';
	}

	private function get_per_page_raw() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filtering for the admin list table.
		$per_page_raw = isset( $_GET['per_page'] ) ? sanitize_text_field( wp_unslash( $_GET['per_page'] ) ) : '';

		if ( ! is_string( $per_page_raw ) || '' === $per_page_raw ) {
			return (string) self::PER_PAGE_DEFAULT;
		}

		if ( 'all' === $per_page_raw ) {
			return 'all';
		}

		$validated = absint( $per_page_raw );

		return $validated > 0 ? (string) $validated : (string) self::PER_PAGE_DEFAULT;
	}

	private function get_current_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination input.
		$paged = isset( $_GET['paged'] ) ? absint( wp_unslash( $_GET['paged'] ) ) : 1;

		return $paged > 0 ? $paged : 1;
	}
}
