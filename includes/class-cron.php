<?php
defined( 'ABSPATH' ) || exit;

use FacebookPixelPlugin\Core\FacebookPixel;
use FacebookPixelPlugin\Core\ServerEventFactory;
use FacebookPixelPlugin\Core\FacebookServerSideEvent;

class TourmasterFacebookPlugin_Cron {

	const TRACKING_NAME = 'wp-tourmaster-tours';

	public function init() {
		add_filter( 'cron_schedules', array( $this, 'add_cron_schedule' ) );
		add_action( 'tourmaster_fb_send_events_cron', array( $this, 'process_events' ) );
	}

	public function add_cron_schedule( $schedules ) {
		$schedules['every_5_hours'] = array(
			'interval' => 5 * HOUR_IN_SECONDS,
			'display'  => __( 'Every 5 Hours', 'tourmaster' ),
		);
		return $schedules;
	}

	public function process_events() {
		// Only run if the FacebookForWordpress is actually active 
		if ( ! class_exists( 'FacebookForWordpress' ) ) {
			return;
		}

		$events_to_process = TourmasterFacebookPlugin_DB::get_pending_events( 50 );

		if ( empty( $events_to_process ) ) {
			return;
		}

		// Mark them all as 'sending' to avoid overlapping crons
		foreach ( $events_to_process as $db_event ) {
			TourmasterFacebookPlugin_DB::update_event_status( $db_event->id, 'sending' );
		}

		foreach ( $events_to_process as $db_event ) {
			$custom_data = json_decode( $db_event->payload, true );
			if ( ! is_array( $custom_data ) ) {
				// Corrupted payload, fail it immediately
				TourmasterFacebookPlugin_DB::update_event_status( $db_event->id, 'failed', 5 );
				continue;
			}

			// Using safe_create_event format
			$event  = ServerEventFactory::safe_create_event(
				$db_event->event_name,
				array( $this, 'get_event_custom_data' ),
				array( $custom_data ),
				self::TRACKING_NAME,
				true
			);
			
			$events_array = array( $event );
			
			try {
				$result = FacebookServerSideEvent::send( $events_array );
				// If send logic succeeds (returns true/valid object)
				if ( $result ) {
					TourmasterFacebookPlugin_DB::update_event_status( $db_event->id, 'success' );
				} else {
					$this->handle_failed_event( $db_event );
				}
			} catch ( Exception $e ) {
				$this->handle_failed_event( $db_event );
			}
		}
	}

	private function handle_failed_event( $db_event ) {
		$attempts = intval($db_event->attempts) + 1;
		if ( $attempts >= 5 ) {
			TourmasterFacebookPlugin_DB::update_event_status( $db_event->id, 'failed', $attempts );
		} else {
			// Calculate next attempt (e.g. current time + attempts * 1 hour)
			// attempt 1 -> +1 hour, attempt 2 -> +2 hours...
			$delay_seconds = $attempts * HOUR_IN_SECONDS;
			$next_attempt = gmdate( 'Y-m-d H:i:s', time() + $delay_seconds + ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) );
			
			TourmasterFacebookPlugin_DB::update_event_status( $db_event->id, 'failed', $attempts, $next_attempt );
		}
	}

	public function get_event_custom_data( $custom_data ) {
		if ( empty( $custom_data ) ) {
			return array();
		} else {
			return $custom_data;
		}
	}
}
