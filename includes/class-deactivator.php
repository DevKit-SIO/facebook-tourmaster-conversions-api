<?php
defined( 'ABSPATH' ) || exit;

class TourmasterFacebookPlugin_Deactivator {

	public static function deactivate() {
		wp_clear_scheduled_hook( 'tourmaster_fb_send_events_cron' );
	}
}
