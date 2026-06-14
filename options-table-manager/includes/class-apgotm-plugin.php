<?php

namespace Apg\OptionsTableManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once APGOTM_PLUGIN_DIR . 'includes/class-apgotm-admin-page.php';

final class Plugin {
	public static function init() {
		$admin_page = new Admin_Page();

		add_action( 'admin_menu', array( $admin_page, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $admin_page, 'enqueue_assets' ) );
		add_action( 'admin_post_apgotm_action', array( $admin_page, 'handle_post' ) );
		add_action( 'wp_ajax_apgotm_update_option', array( $admin_page, 'handle_ajax_update' ) );
	}
}
