<?php
/*
	Plugin Name: Tour Master Facebook Conversions API
	Plugin URI: 
	Description: Tour Master Facebook Conversions API plugin - asynchronous, DB-backed queue
	Version: 2.0.1
	Author: DevKit SIO
	Author URI: http://www.devkit-sio.com
	License: GPLv2 or later
	*/

	/*
	Tour Master Facebook Conversions API is free software: you can redistribute it and/or modify
	it under the terms of the GNU General Public License as published by
	the Free Software Foundation, either version 2 of the License, or
	(at your option) any later version.

	Tour Master Facebook Conversions API is distributed in the hope that it will be useful,
	but WITHOUT ANY WARRANTY; without even the implied warranty of
	MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
	GNU General Public License for more details.

	You should have received a copy of the GNU General Public License
	along with Example Plugin. If not, see <https://www.gnu.org/licenses/>.
	*/
defined( 'ABSPATH' ) || exit;

if ( ! defined( 'TOURMASTER_FACEBOOK_PLUGIN_PATH' ) ) {
	define( 'TOURMASTER_FACEBOOK_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
}

// Include the necessary files unconditionally so activation hooks can be registered
require_once TOURMASTER_FACEBOOK_PLUGIN_PATH . 'includes/class-activator.php';
require_once TOURMASTER_FACEBOOK_PLUGIN_PATH . 'includes/class-deactivator.php';
require_once TOURMASTER_FACEBOOK_PLUGIN_PATH . 'includes/class-db.php';
require_once TOURMASTER_FACEBOOK_PLUGIN_PATH . 'includes/class-event-capture.php';
require_once TOURMASTER_FACEBOOK_PLUGIN_PATH . 'includes/class-cron.php';
require_once TOURMASTER_FACEBOOK_PLUGIN_PATH . 'includes/class-admin-page.php';

register_activation_hook( __FILE__, array( 'TourmasterFacebookPlugin_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'TourmasterFacebookPlugin_Deactivator', 'deactivate' ) );

class TourmasterFacebookPlugin_Main {

	private $missing_dependencies = array();

	public function run() {
		add_action( 'plugins_loaded', array( $this, 'check_dependencies' ) );
	}

	public function check_dependencies() {
		$missing_dependencies = array();

		// Check for official facebook plugin
		if ( ! class_exists( 'FacebookForWordpress' ) ) {
			if ( ! function_exists( 'is_plugin_active' ) ) {
				include_once( ABSPATH . 'wp-admin/includes/plugin.php' );
			}
			if ( ! is_plugin_active( 'official-facebook-pixel/facebook-for-wordpress.php' ) ) {
				$missing_dependencies[] = 'official-facebook-pixel';
			}
		}

		// Check for Tour Master
		if ( ! defined( 'TOURMASTER_URL' ) && ! class_exists( 'TourMaster' ) ) {
			// Using is_plugin_active as fallback if URL isn't defined yet
			if ( ! function_exists( 'is_plugin_active' ) ) {
				include_once( ABSPATH . 'wp-admin/includes/plugin.php' );
			}
			if( ! is_plugin_active('tourmaster/tourmaster.php') ) {
				$missing_dependencies[] = 'tourmaster';
			}
		}

		if ( ! empty( $missing_dependencies ) ) {
			$this->missing_dependencies = $missing_dependencies;
			add_action( 'admin_notices', array( $this, 'show_admin_notice' ) );
			return; // Stop execution
		}

		// Dependencies are met, start the plugin
		$this->bootstrap();
	}

	public function show_admin_notice() {
		$links = array();
		if ( in_array( 'official-facebook-pixel', $this->missing_dependencies ) ) {
			$links[] = '<a href="' . esc_url( admin_url( 'plugin-install.php?s=official-facebook-pixel&tab=search&type=term' ) ) . '">Official Facebook Pixel</a>';
		}
		if ( in_array( 'tourmaster', $this->missing_dependencies ) ) {
			$links[] = '<a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">Tour Master</a>';
		}

		$message = sprintf(
			esc_html__( 'The %1$sTour Master Facebook Conversions API%2$s plugin requires the following plugins to be installed and activated: %3$s.', 'tourmaster' ),
			'<strong>',
			'</strong>',
			implode( ' and ', $links )
		);
		?>
		<div class="notice notice-error is-dismissible">
			<p><?php echo wp_kses_post( $message ); ?></p>
		</div>
		<?php
	}

	private function bootstrap() {
		$event_capture = new TourmasterFacebookPlugin_EventCapture();
		$event_capture->init();

		$cron = new TourmasterFacebookPlugin_Cron();
		$cron->init();

		if ( is_admin() ) {
			$admin_page = new TourmasterFacebookPlugin_AdminPage();
			$admin_page->init();
		}
	}
}

$tourmaster_fb_main = new TourmasterFacebookPlugin_Main();
$tourmaster_fb_main->run();