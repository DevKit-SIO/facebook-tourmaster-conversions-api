<?php
defined( 'ABSPATH' ) || exit;

use FacebookPixelPlugin\Core\AAMSettingsFields;

class TourmasterFacebookPlugin_EventCapture {

	public function init() {
		// Purchase and Lead
		add_action('goodlayers_set_payment_complete', [$this, 'capture_purchase']);
		add_action('wp_ajax_tourmaster_send_enquiry_form', [$this, 'capture_enquiry'], 1);
		add_action('wp_ajax_nopriv_tourmaster_send_enquiry_form', [$this, 'capture_enquiry'], 1);
		
		// Registration and Checkout
		add_action('tourmaster_user_register', [$this, 'capture_registration']);
		add_action('goodlayers_payment_page_init', [$this, 'capture_initiate_checkout']);
		add_action('goodlayers_room_payment_page_init', [$this, 'capture_initiate_checkout']);
	}

	public function capture_purchase($tid, $payment_info) {
		$result = tourmaster_get_booking_data(array('id' => $tid), array('single' => true));
		if( empty($result) ) return;

		$contact_info = json_decode($result->contact_info, true);

		$source_currency = 'MAD';
		if( !empty($result->currency) ){
			$booking_currency = json_decode($result->currency, true);
			$source_currency  = strtoupper($booking_currency['currency-code']);
		}else{
			$source_currency = strtoupper(tourmaster_get_option('general', 'currency-code', 'MAD'));
		}

		$tour_slug = get_post_field('post_name', $result->tour_id);
		$tour_url = esc_url(get_permalink($result->tour_id));
		$tour_quantity = 1;
		if (!empty($result->traveller_amount)) {
			$traveller_amount = $result->traveller_amount;
			if (is_string($traveller_amount)) {
				$decoded = json_decode($traveller_amount, true);
				if (is_array($decoded)) {
					$traveller_amount = $decoded;
				} else {
					$unserialized = @unserialize($traveller_amount);
					if (is_array($unserialized)) {
						$traveller_amount = $unserialized;
					}
				}
			}
			
			if (is_array($traveller_amount) && isset($traveller_amount['sum'])) {
				$tour_quantity = intval($traveller_amount['sum']);
			} else if (is_numeric($traveller_amount)) {
				$tour_quantity = intval($traveller_amount);
			}
		}

		$external_id = !empty($result->user_id) ? $result->user_id : null;

		$custom_data = [
			'custom_data'=> [
				'currency'=> $source_currency,
				'value'=> $result->total_price,
	        	'contents'=> [
	            	[
	            		'id'=> $tour_slug,
	            		'quantity'=> $tour_quantity,
	            		'delivery_category'=> 'in_store',
	            	]
	        	],
	        	'content_type'=> 'product',
		        'event_source_url'=> $tour_url,
		        'action_source'=> 'website',
			], 
			'user_data'=> [
				AAMSettingsFields::EMAIL=> !empty($contact_info['email']) ? $contact_info['email'] : '',
				AAMSettingsFields::FIRST_NAME=> !empty($contact_info['first_name']) ? $contact_info['first_name'] : '',
				AAMSettingsFields::LAST_NAME=> !empty($contact_info['last_name']) ? $contact_info['last_name'] : '',
				AAMSettingsFields::PHONE=> !empty($contact_info['phone']) ? $contact_info['phone'] : '',
				AAMSettingsFields::COUNTRY=> !empty($contact_info['country']) ? $contact_info['country'] : '',
				AAMSettingsFields::ZIP_CODE=> !empty($contact_info['zipcode']) ? $contact_info['zipcode'] : '',
				AAMSettingsFields::CITY=> !empty($contact_info['city']) ? $contact_info['city'] : '',
				AAMSettingsFields::EXTERNAL_ID=> $external_id,
			]
		];

		// We assume FacebookPixel::PURCHASE or simply 'Purchase'
		// It's safer to use the string 'Purchase' just in case class is unavailable when queued
		TourmasterFacebookPlugin_DB::insert_event('Purchase', $custom_data);
	}

	public function capture_enquiry() {
		if( empty($_POST['data']) ) return;
		
		$data = array();
		parse_str($_POST['data'], $data);
		
		if (empty($data['email-address']) || !is_email($data['email-address'])) {
			return;
		}

		$tour_id = !empty($data['tour-id']) ? $data['tour-id'] : 0;
		$tour_slug = '';
		$tour_url = '';
		if (!empty($tour_id)) {
			$tour_slug = get_post_field('post_name', $tour_id);
			$tour_url = esc_url(get_permalink($tour_id));
		}

		$quantity = 0;
		if (!empty($data['guests-number'])) {
			$quantity += intval($data['guests-number']);
		}
		if (!empty($data['children-number'])) {
			$quantity += intval($data['children-number']);
		}
		if ($quantity <= 0) {
			$quantity = 1;
		}

		$custom_data = [
			'custom_data'=> [
	        	'contents'=> [
	            	[
	            		'id'=> $tour_slug,
	            		'quantity'=> $quantity,
	            	]
	        	],
	        	'content_type'=> 'product',
		        'event_source_url'=> $tour_url,
		        'action_source'=> 'website',
			], 
			'user_data'=> [
				AAMSettingsFields::EMAIL=> !empty($data['email-address']) ? $data['email-address'] : '',
				AAMSettingsFields::FIRST_NAME=> !empty($data['full-name']) ? $data['full-name'] : '',
				AAMSettingsFields::PHONE=> !empty($data['telephone']) ? $data['telephone'] : '',
			]
		];

		TourmasterFacebookPlugin_DB::insert_event('Lead', $custom_data);
	}

	public function capture_registration($user_id) {
		$user_info = get_userdata($user_id);
		if (!$user_info) return;

		$custom_data = [
			'custom_data' => [
				'content_name' => 'User Registration',
				'status' => true
			],
			'user_data' => [
				AAMSettingsFields::EMAIL => !empty($user_info->user_email) ? $user_info->user_email : '',
				AAMSettingsFields::FIRST_NAME => !empty($user_info->first_name) ? $user_info->first_name : '',
				AAMSettingsFields::LAST_NAME => !empty($user_info->last_name) ? $user_info->last_name : '',
				AAMSettingsFields::EXTERNAL_ID => $user_id,
			]
		];

		TourmasterFacebookPlugin_DB::insert_event('CompleteRegistration', $custom_data);
	}

	public function capture_initiate_checkout() {
		$booking_detail = array();
		if( !empty($_POST) && !empty($_POST['tour-id']) ){
			$booking_detail = stripslashes_deep($_POST);
		} else if( !empty($_COOKIE['tourmaster-booking-detail']) ){
			$booking_detail = json_decode(wp_unslash($_COOKIE['tourmaster-booking-detail']), true);
			$booking_detail = stripslashes_deep($booking_detail); 
		}

		if (empty($booking_detail) || empty($booking_detail['tour-id'])) {
			return;
		}

		$tour_id = intval($booking_detail['tour-id']);
		$tour_slug = get_post_field('post_name', $tour_id);
		$tour_url = esc_url(get_permalink($tour_id));

		$tour_quantity = 1;
		$total_price = 0;
		$source_currency = strtoupper(tourmaster_get_option('general', 'currency-code', 'MAD'));

		if (function_exists('tourmaster_get_tour_date_price') && !empty($booking_detail['tour-date'])) {
			$tour_option = tourmaster_get_post_meta($tour_id, 'tourmaster-tour-option');
			$date_price = tourmaster_get_tour_date_price($tour_option, $tour_id, $booking_detail['tour-date']);
			$date_price = tourmaster_get_tour_date_price_package($date_price, $booking_detail);
			
			if (function_exists('tourmaster_get_tour_people_amount')) {
				$amount = tourmaster_get_tour_people_amount($tour_option, $date_price, $booking_detail, 'sum');
				if (is_numeric($amount)) {
					$tour_quantity = intval($amount);
				} else if (is_array($amount) && isset($amount['sum'])) {
					$tour_quantity = intval($amount['sum']);
				}
			}
			if (function_exists('tourmaster_get_tour_price')) {
				$tour_price = tourmaster_get_tour_price($tour_option, $date_price, $booking_detail);
				$total_price = !empty($tour_price['total-price']) ? $tour_price['total-price'] : 0;
			}
		}

		// Ensure we don't trigger the same event multiple times on reload
		// We could use a static variable or a transient, but for now we'll just send it.
		// It's acceptable for InitiateCheckout to fire multiple times if they reload step 2.

		$external_id = is_user_logged_in() ? get_current_user_id() : null;
		$current_user = wp_get_current_user();

		$custom_data = [
			'custom_data' => [
				'currency'         => $source_currency,
				'value'            => $total_price,
				'contents'         => [
					[
						'id'                => $tour_slug,
						'quantity'          => $tour_quantity,
						'delivery_category' => 'in_store',
					],
				],
				'content_type'     => 'product',
				'event_source_url' => $tour_url,
				'action_source'    => 'website',
			],
			'user_data' => [
				AAMSettingsFields::EMAIL       => ($external_id && !empty($current_user->user_email)) ? $current_user->user_email : '',
				AAMSettingsFields::FIRST_NAME  => ($external_id && !empty($current_user->first_name)) ? $current_user->first_name : '',
				AAMSettingsFields::LAST_NAME   => ($external_id && !empty($current_user->last_name)) ? $current_user->last_name : '',
				AAMSettingsFields::EXTERNAL_ID => $external_id,
			],
		];

		TourmasterFacebookPlugin_DB::insert_event('InitiateCheckout', $custom_data);
	}
}
