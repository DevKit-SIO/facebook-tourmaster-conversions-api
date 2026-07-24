<?php
defined( 'ABSPATH' ) || exit;

class TourmasterFacebookPlugin_Activator {

	public static function activate() {
		require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
		global $wpdb;

		$table_name = $wpdb->prefix . 'tourmaster_fb_events';
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE $table_name (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			event_name varchar(255) NOT NULL,
			payload longtext NOT NULL,
			status varchar(50) DEFAULT 'new' NOT NULL,
			attempts int(11) DEFAULT 0 NOT NULL,
			next_attempt datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
			created_at datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
			updated_at datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
			PRIMARY KEY  (id)
		) $charset_collate;";

		dbDelta( $sql );

		// The cron interval will be added using a filter before this can run properly, 
        // but wp_schedule_event does not fail if schedule isn't there, it just schedules it anyway using what is currently available
        // Actually, we must add the filter first. This usually happens in the main plugin file or cron class loaded before activation hook.
		if ( ! wp_next_scheduled( 'tourmaster_fb_send_events_cron' ) ) {
			wp_schedule_event( time(), 'every_5_hours', 'tourmaster_fb_send_events_cron' );
		}
	}
}
