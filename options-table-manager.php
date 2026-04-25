<?php
/**
 * Plugin Name: Options Table Manager
 * Plugin URI: https://apgyorfi.dev/options-table-manager
 * Description: Admin-only viewer, searcher and editor for the WordPress options table.
 * Version: 1.0.0
 * Author: apgyorfi
 * Author URI: https://apgyorfi.dev
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: options-table-manager
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OTM_Plugin {
	const SLUG             = 'otm-options-manager';
	const NONCE_ACTION     = 'otm_action_nonce';
	const NONCE_FIELD      = 'otm_nonce';
	const AJAX_NONCE       = 'otm_ajax_nonce';
	const PER_PAGE_DEFAULT = 20;

	public static function init() {
		$self = new self();
		add_action( 'init', array( $self, 'load_translations' ) );
		add_action( 'admin_menu', array( $self, 'admin_menu' ) );
		add_action( 'admin_post_otm_action', array( $self, 'handle_post' ) );
		add_action( 'wp_ajax_otm_update_option', array( $self, 'handle_ajax_update' ) );
	}

	public function load_translations() {
		$locale = determine_locale();
		$mofile = plugin_dir_path( __FILE__ ) . 'languages/options-table-manager-' . $locale . '.mo';

		if ( file_exists( $mofile ) ) {
			load_textdomain( 'options-table-manager', $mofile );
		}
	}

	public function admin_menu() {
		add_management_page(
			esc_html__( 'Options Table Manager', 'options-table-manager' ),
			esc_html__( 'Options Table Manager', 'options-table-manager' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render_page' )
		);
	}

	private function verify_post_request() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'options-table-manager' ) );
		}

		check_admin_referer( self::NONCE_ACTION, self::NONCE_FIELD );
	}

	private function verify_ajax_request() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to access this page.', 'options-table-manager' ) ), 403 );
		}

		check_ajax_referer( self::AJAX_NONCE, 'nonce' );
	}

	private function get_redirect_url() {
		$default = admin_url( 'tools.php?page=' . self::SLUG );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified before this method is called in POST handler.
		$referer = isset( $_POST['_wp_http_referer'] ) ? sanitize_url( wp_unslash( $_POST['_wp_http_referer'] ) ) : '';

		if ( empty( $referer ) ) {
			return $default;
		}

		return remove_query_arg( array( 'otm_msg', 'otm_err' ), $referer );
	}

	private function redirect_with_message( $key, $error = false ) {
		$arg = $error ? 'otm_err' : 'otm_msg';
		wp_safe_redirect( add_query_arg( $arg, sanitize_key( $key ), $this->get_redirect_url() ) );
		exit;
	}

	private function get_option_name_by_id( $id ) {
		global $wpdb;

		// Direct table lookup is intentional because this tool edits wp_options rows by option_id.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_var( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_id = %d", $id ) );
	}

	private function update_option_value_by_id( $id, $new_value ) {
		global $wpdb;

		$name = $this->get_option_name_by_id( $id );

		if ( ! $name ) {
			return false;
		}

		// Direct table update is intentional to preserve raw option_value text from the editor.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->update(
			$wpdb->options,
			array( 'option_value' => $new_value ),
			array( 'option_id' => $id ),
			array( '%s' ),
			array( '%d' )
		);

		wp_cache_delete( $name, 'options' );
		wp_cache_delete( 'alloptions', 'options' );

		return false !== $updated;
	}

	public function handle_post() {
		$this->verify_post_request();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
		$action = isset( $_POST['otm_do'] ) ? sanitize_key( wp_unslash( $_POST['otm_do'] ) ) : '';

		if ( 'add' === $action ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
			$name = isset( $_POST['option_name'] ) ? sanitize_key( wp_unslash( $_POST['option_name'] ) ) : '';
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw option values must be preserved intentionally.
			$value = isset( $_POST['option_value'] ) ? (string) wp_unslash( $_POST['option_value'] ) : '';

			if ( '' === $name ) {
				$this->redirect_with_message( 'empty_name', true );
			}

			if ( false !== get_option( $name, false ) ) {
				$this->redirect_with_message( 'exists', true );
			}

			add_option( $name, $value );
			$this->redirect_with_message( 'added' );
		}

		if ( 'update' === $action ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
			$id = isset( $_POST['option_id'] ) ? absint( wp_unslash( $_POST['option_id'] ) ) : 0;
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw option values must be preserved intentionally.
			$new_value = isset( $_POST['option_value'] ) ? (string) wp_unslash( $_POST['option_value'] ) : '';

			if ( ! $id || ! $this->update_option_value_by_id( $id, $new_value ) ) {
				$this->redirect_with_message( 'invalid', true );
			}

			$this->redirect_with_message( 'updated' );
		}

		if ( 'delete' === $action ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
			$id = isset( $_POST['option_id'] ) ? absint( wp_unslash( $_POST['option_id'] ) ) : 0;

			if ( $id ) {
				$name = $this->get_option_name_by_id( $id );

				if ( $name ) {
					delete_option( $name );
				}
			}

			$this->redirect_with_message( 'deleted' );
		}

		$this->redirect_with_message( 'invalid', true );
	}

	public function handle_ajax_update() {
		$this->verify_ajax_request();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- AJAX nonce verified above.
		$id = isset( $_POST['option_id'] ) ? absint( wp_unslash( $_POST['option_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw option values must be preserved intentionally.
		$new_value = isset( $_POST['option_value'] ) ? (string) wp_unslash( $_POST['option_value'] ) : '';

		if ( ! $id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid request.', 'options-table-manager' ) ), 400 );
		}

		if ( ! $this->update_option_value_by_id( $id, $new_value ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid request.', 'options-table-manager' ) ), 400 );
		}

		wp_send_json_success( array( 'message' => __( 'Changes saved.', 'options-table-manager' ) ) );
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
				'page'     => self::SLUG,
				's'        => $search,
				'per_page' => $per_page,
				'paged'    => $page,
			),
			admin_url( 'tools.php' )
		);
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		global $wpdb;

		// Read-only GET values; nonce is not required for filtering/pagination.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$per_page_raw = isset( $_GET['per_page'] ) ? sanitize_text_field( wp_unslash( $_GET['per_page'] ) ) : (string) self::PER_PAGE_DEFAULT;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;

		$per_page = 'all' === $per_page_raw ? 'all' : max( 1, min( 500, absint( $per_page_raw ) ) );

		if ( '' !== $search ) {
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			// Direct query is required because this plugin intentionally browses the options table.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s OR option_value LIKE %s", $like, $like ) );
		} else {
			// Direct query is required because this plugin intentionally browses the options table.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
			$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options}" );
		}

		if ( 'all' === $per_page ) {
			$total_pages = 1;
			if ( '' !== $search ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_id, option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s OR option_value LIKE %s ORDER BY option_id ASC", $like, $like ) );
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
				$rows = $wpdb->get_results( "SELECT option_id, option_name, option_value FROM {$wpdb->options} ORDER BY option_id ASC" );
			}
		} else {
			$offset      = ( $paged - 1 ) * $per_page;
			$total_pages = max( 1, (int) ceil( $total / $per_page ) );

			if ( '' !== $search ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_id, option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s OR option_value LIKE %s ORDER BY option_id ASC LIMIT %d OFFSET %d", $like, $like, $per_page, $offset ) );
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_id, option_name, option_value FROM {$wpdb->options} ORDER BY option_id ASC LIMIT %d OFFSET %d", $per_page, $offset ) );
			}
		}

		$base_url   = admin_url( 'tools.php?page=' . self::SLUG );
		$ajax_nonce = wp_create_nonce( self::AJAX_NONCE );
		?>
		<div class="wrap otm-wrap">
			<h1><?php echo esc_html__( 'Options Table Manager', 'options-table-manager' ); ?></h1>

			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<?php if ( ! empty( $_GET['otm_msg'] ) ) : ?>
				<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $this->get_message_text( sanitize_key( wp_unslash( $_GET['otm_msg'] ) ) ) ); ?></p></div>
			<?php endif; ?>

			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<?php if ( ! empty( $_GET['otm_err'] ) ) : ?>
				<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-error is-dismissible"><p><?php echo esc_html( $this->get_message_text( sanitize_key( wp_unslash( $_GET['otm_err'] ) ) ) ); ?></p></div>
			<?php endif; ?>

			<div class="notice notice-error"><p><strong><?php echo esc_html__( 'Warning: only modify options you fully understand. Wrong changes can easily break or crash the website.', 'options-table-manager' ); ?></strong></p></div>

			<div id="otm-ajax-notice" class="notice is-dismissible otm-hidden"><p></p></div>

			<div class="otm-card">
				<form method="get" class="otm-search">
					<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php echo esc_attr__( 'Search option name or value...', 'options-table-manager' ); ?>">
					<label><?php echo esc_html__( 'Show', 'options-table-manager' ); ?>
						<select name="per_page">
							<option value="20" <?php selected( $per_page_raw, '20' ); ?>>20</option>
							<option value="50" <?php selected( $per_page_raw, '50' ); ?>>50</option>
							<option value="100" <?php selected( $per_page_raw, '100' ); ?>>100</option>
							<option value="all" <?php selected( $per_page_raw, 'all' ); ?>><?php echo esc_html__( 'All', 'options-table-manager' ); ?></option>
						</select> <?php echo esc_html__( 'rows', 'options-table-manager' ); ?>
					</label>
					<button class="button button-primary"><?php echo esc_html__( 'Search', 'options-table-manager' ); ?></button>
					<a class="button" href="<?php echo esc_url( $base_url ); ?>"><?php echo esc_html__( 'Clear', 'options-table-manager' ); ?></a>
				</form>
				<?php if ( 'all' === $per_page ) : ?><p class="description otm-danger"><?php echo esc_html__( 'Showing all rows can be slow on large sites.', 'options-table-manager' ); ?></p><?php endif; ?>
			</div>

			<div class="otm-card">
				<h2><?php echo esc_html__( 'Add new option', 'options-table-manager' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="otm-add-form otm-confirm" data-confirm="<?php echo esc_attr__( 'Add this option?', 'options-table-manager' ); ?>">
					<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
					<input type="hidden" name="action" value="otm_action">
					<input type="hidden" name="otm_do" value="add">
					<input type="text" name="option_name" placeholder="<?php echo esc_attr__( 'Option name', 'options-table-manager' ); ?>" required>
					<textarea name="option_value" placeholder="<?php echo esc_attr__( 'Option value', 'options-table-manager' ); ?>"></textarea>
					<button class="button button-primary"><?php echo esc_html__( 'Add option', 'options-table-manager' ); ?></button>
				</form>
			</div>

			<div class="otm-table-wrap">
				<table class="widefat striped otm-table">
					<thead><tr><th><?php echo esc_html__( 'ID', 'options-table-manager' ); ?></th><th><?php echo esc_html__( 'Name', 'options-table-manager' ); ?></th><th><?php echo esc_html__( 'Value', 'options-table-manager' ); ?></th><th><?php echo esc_html__( 'Actions', 'options-table-manager' ); ?></th></tr></thead>
					<tbody>
					<?php if ( empty( $rows ) ) : ?>
						<tr><td colspan="4"><?php echo esc_html__( 'No options found.', 'options-table-manager' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $rows as $row ) : ?>
							<tr>
								<td data-label="<?php echo esc_attr__( 'ID', 'options-table-manager' ); ?>"><?php echo esc_html( $row->option_id ); ?></td>
								<td data-label="<?php echo esc_attr__( 'Name', 'options-table-manager' ); ?>"><code><?php echo esc_html( $row->option_name ); ?></code></td>
								<td data-label="<?php echo esc_attr__( 'Value', 'options-table-manager' ); ?>">
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="otm-update-<?php echo esc_attr( $row->option_id ); ?>" class="otm-row-form" data-option-id="<?php echo esc_attr( $row->option_id ); ?>">
										<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
										<input type="hidden" name="action" value="otm_action">
										<input type="hidden" name="otm_do" value="update">
										<input type="hidden" name="option_id" value="<?php echo esc_attr( $row->option_id ); ?>">
										<textarea name="option_value"><?php echo esc_textarea( $row->option_value ); ?></textarea>
									</form>
								</td>
								<td data-label="<?php echo esc_attr__( 'Actions', 'options-table-manager' ); ?>">
									<button class="button button-primary otm-save-row" type="submit" form="otm-update-<?php echo esc_attr( $row->option_id ); ?>"><?php echo esc_html__( 'Save', 'options-table-manager' ); ?></button>
									<span class="otm-row-status" aria-live="polite"></span>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="otm-delete-form otm-confirm" data-confirm="<?php echo esc_attr__( 'Delete this option? This cannot be undone.', 'options-table-manager' ); ?>">
										<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
										<input type="hidden" name="action" value="otm_action">
										<input type="hidden" name="otm_do" value="delete">
										<input type="hidden" name="option_id" value="<?php echo esc_attr( $row->option_id ); ?>">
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
				<div class="otm-pagination">
					<?php
					$first = $this->get_pagination_url( 1, $search, $per_page );
					$prev  = $this->get_pagination_url( max( 1, $paged - 1 ), $search, $per_page );
					$next  = $this->get_pagination_url( min( $total_pages, $paged + 1 ), $search, $per_page );
					$last  = $this->get_pagination_url( $total_pages, $search, $per_page );
					?>
					<a class="button <?php echo $paged <= 1 ? 'disabled' : ''; ?>" href="<?php echo esc_url( $first ); ?>"><?php echo esc_html__( 'First', 'options-table-manager' ); ?></a>
					<a class="button <?php echo $paged <= 1 ? 'disabled' : ''; ?>" href="<?php echo esc_url( $prev ); ?>"><?php echo esc_html__( 'Previous', 'options-table-manager' ); ?></a>
						<?php /* translators: 1: current page number, 2: total number of pages. */ ?>
					<span><?php echo esc_html( sprintf( __( 'Page %1$d of %2$d', 'options-table-manager' ), $paged, $total_pages ) ); ?></span>
					<a class="button <?php echo $paged >= $total_pages ? 'disabled' : ''; ?>" href="<?php echo esc_url( $next ); ?>"><?php echo esc_html__( 'Next', 'options-table-manager' ); ?></a>
					<a class="button <?php echo $paged >= $total_pages ? 'disabled' : ''; ?>" href="<?php echo esc_url( $last ); ?>"><?php echo esc_html__( 'Last', 'options-table-manager' ); ?></a>
				</div>
			<?php endif; ?>
		</div>

			<style>
				.otm-wrap{max-width:1400px}.otm-card{background:#fff;border:1px solid #c3c4c7;border-radius:8px;padding:16px;margin:16px 0;box-shadow:0 1px 2px rgba(0,0,0,.04)}.otm-search,.otm-add-form{display:flex;gap:12px;align-items:center;flex-wrap:wrap}.otm-search input[type="search"]{min-width:280px;max-width:520px;flex:1}.otm-add-form input[type="text"]{min-width:260px}.otm-add-form textarea{min-width:320px;min-height:70px;flex:1}.otm-table-wrap{overflow-x:auto;background:#fff;border:1px solid #c3c4c7;border-radius:8px}.otm-table textarea{width:100%;min-width:360px;min-height:86px;font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;font-size:12px}.otm-table code{white-space:normal;word-break:break-word}.otm-danger{color:#b32d2e;font-weight:600}.otm-pagination{margin:18px 0;display:flex;gap:12px;align-items:center;flex-wrap:wrap}.otm-pagination .disabled{pointer-events:none;opacity:.45}.otm-delete-form{display:inline-block;margin-left:8px}.otm-row-form{margin:0}.otm-row-status{display:inline-flex;align-items:center;justify-content:center;width:22px;height:22px;margin-left:8px;border-radius:50%;font-weight:700;vertical-align:middle;opacity:0;transition:opacity .2s ease}.otm-row-status.is-success{opacity:1;background:#00a32a;color:#fff}.otm-row-status.is-error{opacity:1;background:#d63638;color:#fff}.otm-save-row{transition:background-color .2s ease,border-color .2s ease,color .2s ease}.otm-save-row.is-saving{opacity:.75}.otm-save-row.is-saved{background:#00a32a!important;border-color:#008a20!important;color:#fff!important}.otm-hidden{display:none!important}@media (max-width:782px){.otm-search,.otm-add-form{flex-direction:column;align-items:stretch}.otm-search input[type="search"],.otm-add-form input[type="text"],.otm-add-form textarea,.otm-table textarea{min-width:0;width:100%}.otm-table thead{display:none}.otm-table tr{display:block;border-bottom:1px solid #dcdcde;padding:12px}.otm-table td{display:block;width:100%;border:none;padding:8px 0}.otm-table td:before{content:attr(data-label);display:block;font-weight:700;margin-bottom:4px}.otm-delete-form{display:block;margin:8px 0 0}.otm-row-status{margin:8px 0 0}}
			</style>

			<script>
				(function(){
					const ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
					const ajaxNonce = <?php echo wp_json_encode( $ajax_nonce ); ?>;
					const genericConfirm = <?php echo wp_json_encode( __( 'Are you sure? This operation modifies the WordPress options table and can break the website.', 'options-table-manager' ) ); ?>;
					const saveConfirm = <?php echo wp_json_encode( __( 'Save this option change?', 'options-table-manager' ) ); ?>;
					const savingText = <?php echo wp_json_encode( __( 'Saving...', 'options-table-manager' ) ); ?>;
					const savedText = <?php echo wp_json_encode( __( 'Saved.', 'options-table-manager' ) ); ?>;
					const errorText = <?php echo wp_json_encode( __( 'Saving failed.', 'options-table-manager' ) ); ?>;

					document.querySelectorAll('.otm-confirm').forEach(function(form){
						form.addEventListener('submit', function(e){
							const message = form.getAttribute('data-confirm') || genericConfirm;
							if (!confirm(message + '\n\n' + genericConfirm)) e.preventDefault();
						});
					});

					document.querySelectorAll('.otm-row-form').forEach(function(form){
						form.addEventListener('submit', function(e){
							e.preventDefault();

							if (!confirm(saveConfirm + '\n\n' + genericConfirm)) return;

							const row = form.closest('tr');
							const button = row ? row.querySelector('.otm-save-row') : null;
							const status = row ? row.querySelector('.otm-row-status') : null;
							const data = new FormData();

							data.append('action', 'otm_update_option');
							data.append('nonce', ajaxNonce);
							data.append('option_id', form.querySelector('input[name="option_id"]').value);
							data.append('option_value', form.querySelector('textarea[name="option_value"]').value);

							if (button) {
								button.disabled = true;
								button.classList.remove('is-saved');
								button.classList.add('is-saving');
							}
							if (status) {
								status.className = 'otm-row-status';
								status.textContent = '';
								status.title = savingText;
							}

							fetch(ajaxUrl, {
								method: 'POST',
								credentials: 'same-origin',
								body: data
							}).then(function(response){
								return response.json();
							}).then(function(payload){
								if (!payload || !payload.success) {
									throw new Error(payload && payload.data && payload.data.message ? payload.data.message : errorText);
								}
								if (button) {
									button.classList.add('is-saved');
								}
								if (status) {
									status.className = 'otm-row-status is-success';
									status.textContent = '✓';
									status.title = payload.data && payload.data.message ? payload.data.message : savedText;
								}
							}).catch(function(error){
								if (status) {
									status.className = 'otm-row-status is-error';
									status.textContent = '!';
									status.title = error && error.message ? error.message : errorText;
								}
							}).finally(function(){
								if (button) {
									button.disabled = false;
									button.classList.remove('is-saving');
								}
								window.setTimeout(function(){
									if (button) button.classList.remove('is-saved');
									if (status && status.classList.contains('is-success')) {
										status.className = 'otm-row-status';
										status.textContent = '';
										status.title = '';
									}
								}, 2500);
							});
						});
					});
				})();
			</script>
		<?php
	}
}

OTM_Plugin::init();
