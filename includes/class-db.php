<?php
defined( 'ABSPATH' ) || exit;

class TourmasterFacebookPlugin_DB {

	public static function insert_event($event_name, $payload) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'tourmaster_fb_events';

		return $wpdb->insert(
			$table_name,
			array(
				'event_name' => $event_name,
				'payload' => json_encode($payload),
				'status' => 'new',
				'attempts' => 0,
				'next_attempt' => current_time('mysql'),
				'created_at' => current_time('mysql'),
				'updated_at' => current_time('mysql'),
			),
			array( '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
		);
	}

	public static function get_pending_events($limit = 50) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'tourmaster_fb_events';
		$now = current_time('mysql');

		$query = $wpdb->prepare("
			SELECT * FROM $table_name 
			WHERE (status = 'new' OR (status = 'failed' AND attempts < 5 AND next_attempt <= %s))
			ORDER BY id ASC
			LIMIT %d
		", $now, $limit);

		return $wpdb->get_results($query);
	}

	public static function update_event_status($id, $status, $attempts = null, $next_attempt = null) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'tourmaster_fb_events';

		$data = array(
			'status' => $status,
			'updated_at' => current_time('mysql')
		);
		$format = array('%s', '%s');

		if ($attempts !== null) {
			$data['attempts'] = $attempts;
			$format[] = '%d';
		}
		
		if ($next_attempt !== null) {
			$data['next_attempt'] = $next_attempt;
			$format[] = '%s';
		}

		return $wpdb->update(
			$table_name,
			$data,
			array( 'id' => $id ),
			$format,
			array( '%d' )
		);
	}
}
