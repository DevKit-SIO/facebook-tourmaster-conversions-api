<?php
defined( 'ABSPATH' ) || exit;

class TourmasterFacebookPlugin_AdminPage {

	/** Allowed sort columns (whitelist to prevent SQL injection) */
	private $sortable_columns = array( 'id', 'event_name', 'status', 'created_at', 'updated_at' );

	public function init() {
		add_action( 'admin_menu', array( $this, 'register_submenu_page' ), 100 );
		add_action( 'wp_ajax_tourmaster_fb_fire_event',        array( $this, 'ajax_fire_event' ) );
		add_action( 'wp_ajax_tourmaster_fb_delete_event',      array( $this, 'ajax_delete_event' ) );
		add_action( 'wp_ajax_tourmaster_fb_bulk_delete_events', array( $this, 'ajax_bulk_delete_events' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Register the submenu page under TourMaster's admin menu.
	 */
	public function register_submenu_page() {
		add_submenu_page(
			'tourmaster_admin_option',
			esc_html__( 'Facebook Events', 'tourmaster' ),
			esc_html__( 'Facebook Events', 'tourmaster' ),
			'manage_options',
			'tourmaster_fb_events',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueue CSS & JS only on our admin page.
	 */
	public function enqueue_assets( $hook ) {
		if ( strpos( $hook, 'page_tourmaster_fb_events' ) === false ) {
			return;
		}

		wp_enqueue_style(
			'tourmaster-fb-events-admin',
			plugin_dir_url( dirname( __FILE__ ) ) . 'assets/css/admin-events.css',
			array(),
			'1.1.0'
		);

		wp_enqueue_script(
			'tourmaster-fb-events-admin',
			plugin_dir_url( dirname( __FILE__ ) ) . 'assets/js/admin-events.js',
			array( 'jquery' ),
			'1.1.0',
			true
		);

		wp_localize_script( 'tourmaster-fb-events-admin', 'tourmaster_fb_events', array(
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'tourmaster_fb_events_nonce' ),
			'i18n'     => array(
				'confirm_fire'        => esc_html__( 'Send this event to Facebook now?', 'tourmaster' ),
				'confirm_delete'      => esc_html__( 'Delete this event permanently?', 'tourmaster' ),
				'confirm_bulk_delete' => esc_html__( 'Delete all selected events? This cannot be undone.', 'tourmaster' ),
				'no_selection'        => esc_html__( 'Please select at least one event.', 'tourmaster' ),
				'firing'              => esc_html__( 'Sending…', 'tourmaster' ),
				'deleting'            => esc_html__( 'Deleting…', 'tourmaster' ),
				'bulk_deleting'       => esc_html__( 'Deleting selected…', 'tourmaster' ),
			),
		) );
	}

	/**
	 * Build a sortable column header link.
	 */
	private function sortable_header( $column, $label, $current_orderby, $current_order, $base_url ) {
		$new_order = ( $current_orderby === $column && $current_order === 'ASC' ) ? 'DESC' : 'ASC';
		$url = add_query_arg( array( 'orderby' => $column, 'order' => $new_order ), $base_url );

		$indicator = '';
		if ( $current_orderby === $column ) {
			$indicator = $current_order === 'ASC' ? ' ▲' : ' ▼';
		}

		return '<a href="' . esc_url( $url ) . '" class="tourmaster-fb-sortable-col' . ( $current_orderby === $column ? ' sorted' : '' ) . '">'
		       . esc_html( $label ) . '<span class="tourmaster-fb-sort-indicator">' . $indicator . '</span></a>';
	}

	/**
	 * Render the admin page.
	 */
	public function render_page() {
		global $wpdb;

		$table_name = $wpdb->prefix . 'tourmaster_fb_events';

		// ---- Filters ----
		$status_filter = isset( $_GET['status'] ) ? sanitize_text_field( $_GET['status'] ) : '';

		// ---- Sorting ----
		$raw_orderby = isset( $_GET['orderby'] ) ? sanitize_key( $_GET['orderby'] ) : 'id';
		$orderby     = in_array( $raw_orderby, $this->sortable_columns, true ) ? $raw_orderby : 'id';
		$raw_order   = isset( $_GET['order'] ) ? strtoupper( sanitize_text_field( $_GET['order'] ) ) : 'DESC';
		$order       = ( $raw_order === 'ASC' ) ? 'ASC' : 'DESC';

		// ---- Pagination ----
		$per_page     = 20;
		$current_page = isset( $_GET['paged'] ) ? max( 1, intval( $_GET['paged'] ) ) : 1;
		$offset       = ( $current_page - 1 ) * $per_page;

		// ---- WHERE clause ----
		$where        = '1=1';
		$prepare_args = array();
		if ( ! empty( $status_filter ) ) {
			$where          .= ' AND status = %s';
			$prepare_args[] = $status_filter;
		}

		// ---- Count total ----
		$count_query = "SELECT COUNT(*) FROM $table_name WHERE $where";
		$total_items = ! empty( $prepare_args )
			? $wpdb->get_var( $wpdb->prepare( $count_query, ...$prepare_args ) )
			: $wpdb->get_var( $count_query );
		$total_pages = $total_items > 0 ? ceil( $total_items / $per_page ) : 1;

		// ---- Fetch events ----
		$query      = "SELECT * FROM $table_name WHERE $where ORDER BY `$orderby` $order LIMIT %d OFFSET %d";
		$query_args = array_merge( $prepare_args, array( $per_page, $offset ) );
		$events     = $wpdb->get_results( $wpdb->prepare( $query, ...$query_args ) );

		// ---- Count by status ----
		$status_counts = $wpdb->get_results(
			"SELECT status, COUNT(*) as cnt FROM $table_name GROUP BY status",
			OBJECT_K
		);

		// ---- Next cron run ----
		$next_cron         = wp_next_scheduled( 'tourmaster_fb_send_events_cron' );
		$next_cron_display = $next_cron
			? date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next_cron + ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) )
			: esc_html__( 'Not scheduled', 'tourmaster' );

		// ---- URL base (preserve filter + sort when paginating) ----
		$base_url = add_query_arg(
			array_filter( array(
				'page'    => 'tourmaster_fb_events',
				'status'  => $status_filter,
				'orderby' => $orderby,
				'order'   => $order,
			) ),
			admin_url( 'admin.php' )
		);
		$filter_base_url = admin_url( 'admin.php?page=tourmaster_fb_events' );

		$statuses = array(
			''        => esc_html__( 'All', 'tourmaster' ),
			'new'     => esc_html__( 'New', 'tourmaster' ),
			'sending' => esc_html__( 'Sending', 'tourmaster' ),
			'success' => esc_html__( 'Success', 'tourmaster' ),
			'failed'  => esc_html__( 'Failed', 'tourmaster' ),
		);
		?>
		<div class="wrap tourmaster-fb-events-wrap">
			<h1 class="wp-heading-inline">
				<span class="dashicons dashicons-facebook" style="font-size: 28px; margin-right: 8px; color: #1877F2;"></span>
				<?php esc_html_e( 'Facebook Conversions API Events', 'tourmaster' ); ?>
			</h1>

			<!-- ===== Stats ===== -->
			<div class="tourmaster-fb-events-stats">
				<div class="tourmaster-fb-stat-card">
					<span class="tourmaster-fb-stat-number"><?php echo intval( $total_items ); ?></span>
					<span class="tourmaster-fb-stat-label"><?php esc_html_e( 'Total Events', 'tourmaster' ); ?></span>
				</div>
				<div class="tourmaster-fb-stat-card tourmaster-fb-stat-new">
					<span class="tourmaster-fb-stat-number"><?php echo isset( $status_counts['new'] ) ? intval( $status_counts['new']->cnt ) : 0; ?></span>
					<span class="tourmaster-fb-stat-label"><?php esc_html_e( 'Pending', 'tourmaster' ); ?></span>
				</div>
				<div class="tourmaster-fb-stat-card tourmaster-fb-stat-success">
					<span class="tourmaster-fb-stat-number"><?php echo isset( $status_counts['success'] ) ? intval( $status_counts['success']->cnt ) : 0; ?></span>
					<span class="tourmaster-fb-stat-label"><?php esc_html_e( 'Sent', 'tourmaster' ); ?></span>
				</div>
				<div class="tourmaster-fb-stat-card tourmaster-fb-stat-failed">
					<span class="tourmaster-fb-stat-number"><?php echo isset( $status_counts['failed'] ) ? intval( $status_counts['failed']->cnt ) : 0; ?></span>
					<span class="tourmaster-fb-stat-label"><?php esc_html_e( 'Failed', 'tourmaster' ); ?></span>
				</div>
				<div class="tourmaster-fb-stat-card tourmaster-fb-stat-cron">
					<span class="tourmaster-fb-stat-number" style="font-size: 14px;"><?php echo esc_html( $next_cron_display ); ?></span>
					<span class="tourmaster-fb-stat-label"><?php esc_html_e( 'Next Cron Run', 'tourmaster' ); ?></span>
				</div>
			</div>

			<!-- ===== Filter tabs ===== -->
			<div class="tourmaster-fb-events-filter">
				<?php foreach ( $statuses as $key => $label ) :
					$count  = ( $key === '' ) ? $total_items : ( isset( $status_counts[ $key ] ) ? $status_counts[ $key ]->cnt : 0 );
					$active = ( $status_filter === $key ) ? ' class="current"' : '';
					$url    = add_query_arg(
						array_filter( array(
							'page'    => 'tourmaster_fb_events',
							'status'  => $key,
							'orderby' => $orderby,
							'order'   => $order,
						) ),
						admin_url( 'admin.php' )
					);
				?>
					<a href="<?php echo esc_url( $url ); ?>"<?php echo $active; ?>>
						<?php echo esc_html( $label ); ?> <span class="count">(<?php echo intval( $count ); ?>)</span>
					</a>
				<?php endforeach; ?>
			</div>

			<!-- ===== Bulk action bar (top) ===== -->
			<div class="tourmaster-fb-bulk-bar" id="tourmaster-fb-bulk-bar-top">
				<select id="tourmaster-fb-bulk-action-top" class="tourmaster-fb-bulk-select">
					<option value=""><?php esc_html_e( 'Bulk Actions', 'tourmaster' ); ?></option>
					<option value="delete"><?php esc_html_e( 'Delete', 'tourmaster' ); ?></option>
				</select>
				<button type="button" id="tourmaster-fb-bulk-apply-top" class="button tourmaster-fb-bulk-apply">
					<?php esc_html_e( 'Apply', 'tourmaster' ); ?>
				</button>
				<span id="tourmaster-fb-bulk-feedback" class="tourmaster-fb-bulk-feedback"></span>
			</div>

			<!-- ===== Table ===== -->
			<table class="wp-list-table widefat fixed striped tourmaster-fb-events-table">
				<thead>
					<tr>
						<th class="column-cb check-column">
							<input type="checkbox" id="tourmaster-fb-select-all" title="<?php esc_attr_e( 'Select all', 'tourmaster' ); ?>">
						</th>
						<th class="column-id sortable">
							<?php echo $this->sortable_header( 'id', __( 'ID', 'tourmaster' ), $orderby, $order, $base_url ); ?>
						</th>
						<th class="column-event sortable">
							<?php echo $this->sortable_header( 'event_name', __( 'Event', 'tourmaster' ), $orderby, $order, $base_url ); ?>
						</th>
						<th class="column-status sortable">
							<?php echo $this->sortable_header( 'status', __( 'Status', 'tourmaster' ), $orderby, $order, $base_url ); ?>
						</th>
						<th class="column-attempts"><?php esc_html_e( 'Attempts', 'tourmaster' ); ?></th>
						<th class="column-payload"><?php esc_html_e( 'Payload', 'tourmaster' ); ?></th>
						<th class="column-created sortable">
							<?php echo $this->sortable_header( 'created_at', __( 'Created', 'tourmaster' ), $orderby, $order, $base_url ); ?>
						</th>
						<th class="column-updated sortable">
							<?php echo $this->sortable_header( 'updated_at', __( 'Updated', 'tourmaster' ), $orderby, $order, $base_url ); ?>
						</th>
						<th class="column-actions"><?php esc_html_e( 'Actions', 'tourmaster' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $events ) ) : ?>
						<tr>
							<td colspan="9" style="text-align: center; padding: 30px;">
								<?php esc_html_e( 'No events found.', 'tourmaster' ); ?>
							</td>
						</tr>
					<?php else : ?>
						<?php foreach ( $events as $event ) : ?>
							<tr id="tourmaster-fb-event-row-<?php echo intval( $event->id ); ?>">
								<td class="column-cb check-column">
									<input type="checkbox"
										class="tourmaster-fb-row-checkbox"
										value="<?php echo intval( $event->id ); ?>"
										name="tourmaster_fb_event_ids[]">
								</td>
								<td class="column-id"><?php echo intval( $event->id ); ?></td>
								<td class="column-event">
									<span class="tourmaster-fb-event-badge tourmaster-fb-event-<?php echo esc_attr( strtolower( $event->event_name ) ); ?>">
										<?php echo esc_html( $event->event_name ); ?>
									</span>
								</td>
								<td class="column-status">
									<span class="tourmaster-fb-status-badge tourmaster-fb-status-<?php echo esc_attr( $event->status ); ?>">
										<?php echo esc_html( ucfirst( $event->status ) ); ?>
									</span>
								</td>
								<td class="column-attempts"><?php echo intval( $event->attempts ); ?>/5</td>
								<td class="column-payload">
									<?php
									$payload = json_decode( $event->payload, true );
									if ( is_array( $payload ) && isset( $payload['custom_data'] ) ) {
										$cd    = $payload['custom_data'];
										$parts = array();
										if ( isset( $cd['value'] ) ) {
											$currency = isset( $cd['currency'] ) ? $cd['currency'] : '';
											$parts[]  = $currency . ' ' . number_format( floatval( $cd['value'] ), 2 );
										}
										if ( isset( $cd['contents'][0]['id'] ) ) {
											$parts[] = $cd['contents'][0]['id'];
										}
										if ( isset( $cd['contents'][0]['quantity'] ) ) {
											$parts[] = 'qty: ' . intval( $cd['contents'][0]['quantity'] );
										}
										if ( isset( $cd['content_name'] ) ) {
											$parts[] = $cd['content_name'];
										}
										echo '<span class="tourmaster-fb-payload-summary">' . esc_html( implode( ' · ', $parts ) ) . '</span>';
									}
									?>
									<button type="button" class="button button-small tourmaster-fb-toggle-payload" data-id="<?php echo intval( $event->id ); ?>">
										<?php esc_html_e( 'Details', 'tourmaster' ); ?>
									</button>
									<div class="tourmaster-fb-payload-detail" id="tourmaster-fb-payload-<?php echo intval( $event->id ); ?>" style="display:none;">
										<pre><?php echo esc_html( json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); ?></pre>
									</div>
								</td>
								<td class="column-created">
									<?php echo esc_html( date_i18n( 'M j, Y H:i', strtotime( $event->created_at ) ) ); ?>
								</td>
								<td class="column-updated">
									<?php echo esc_html( date_i18n( 'M j, Y H:i', strtotime( $event->updated_at ) ) ); ?>
								</td>
								<td class="column-actions">
									<?php if ( in_array( $event->status, array( 'new', 'failed' ), true ) ) : ?>
										<button type="button"
											class="button button-primary button-small tourmaster-fb-fire-event"
											data-id="<?php echo intval( $event->id ); ?>">
											<span class="dashicons dashicons-controls-play" style="font-size: 16px; line-height: 1.4;"></span>
											<?php esc_html_e( 'Send', 'tourmaster' ); ?>
										</button>
									<?php endif; ?>
									<button type="button"
										class="button button-small tourmaster-fb-delete-event"
										data-id="<?php echo intval( $event->id ); ?>">
										<span class="dashicons dashicons-trash" style="font-size: 16px; line-height: 1.4;"></span>
									</button>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
				<?php if ( ! empty( $events ) ) : ?>
				<tfoot>
					<tr>
						<th class="column-cb check-column">
							<input type="checkbox" class="tourmaster-fb-select-all-foot" title="<?php esc_attr_e( 'Select all', 'tourmaster' ); ?>">
						</th>
						<th><?php esc_html_e( 'ID', 'tourmaster' ); ?></th>
						<th><?php esc_html_e( 'Event', 'tourmaster' ); ?></th>
						<th><?php esc_html_e( 'Status', 'tourmaster' ); ?></th>
						<th><?php esc_html_e( 'Attempts', 'tourmaster' ); ?></th>
						<th><?php esc_html_e( 'Payload', 'tourmaster' ); ?></th>
						<th><?php esc_html_e( 'Created', 'tourmaster' ); ?></th>
						<th><?php esc_html_e( 'Updated', 'tourmaster' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'tourmaster' ); ?></th>
					</tr>
				</tfoot>
				<?php endif; ?>
			</table>

			<!-- ===== Bulk action bar (bottom) + Pagination ===== -->
			<div class="tablenav bottom">
				<div class="tourmaster-fb-bulk-bar" id="tourmaster-fb-bulk-bar-bottom">
					<select id="tourmaster-fb-bulk-action-bottom" class="tourmaster-fb-bulk-select">
						<option value=""><?php esc_html_e( 'Bulk Actions', 'tourmaster' ); ?></option>
						<option value="delete"><?php esc_html_e( 'Delete', 'tourmaster' ); ?></option>
					</select>
					<button type="button" id="tourmaster-fb-bulk-apply-bottom" class="button tourmaster-fb-bulk-apply">
						<?php esc_html_e( 'Apply', 'tourmaster' ); ?>
					</button>
				</div>

				<?php if ( $total_pages > 1 ) : ?>
					<div class="tablenav-pages">
						<span class="displaying-num">
							<?php printf( esc_html__( '%s items', 'tourmaster' ), number_format_i18n( $total_items ) ); ?>
						</span>
						<span class="pagination-links">
							<?php
							echo paginate_links( array(
								'base'      => add_query_arg( 'paged', '%#%' ),
								'format'    => '',
								'prev_text' => '&laquo;',
								'next_text' => '&raquo;',
								'total'     => $total_pages,
								'current'   => $current_page,
								'type'      => 'plain',
							) );
							?>
						</span>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/* =========================================================
	 * AJAX Handlers
	 * ========================================================= */

	/**
	 * AJAX: Fire (send) a single event immediately to Facebook.
	 */
	public function ajax_fire_event() {
		check_ajax_referer( 'tourmaster_fb_events_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Permission denied.', 'tourmaster' ) ) );
		}

		$event_id = isset( $_POST['event_id'] ) ? intval( $_POST['event_id'] ) : 0;
		if ( empty( $event_id ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Invalid event ID.', 'tourmaster' ) ) );
		}

		global $wpdb;
		$table_name = $wpdb->prefix . 'tourmaster_fb_events';
		$db_event   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_name WHERE id = %d", $event_id ) );

		if ( empty( $db_event ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Event not found.', 'tourmaster' ) ) );
		}

		if ( ! in_array( $db_event->status, array( 'new', 'failed' ), true ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'This event has already been sent or is currently being sent.', 'tourmaster' ) ) );
		}

		if ( ! class_exists( 'FacebookForWordpress' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Official Facebook Pixel plugin is not active.', 'tourmaster' ) ) );
		}

		TourmasterFacebookPlugin_DB::update_event_status( $event_id, 'sending' );

		$custom_data = json_decode( $db_event->payload, true );
		if ( ! is_array( $custom_data ) ) {
			TourmasterFacebookPlugin_DB::update_event_status( $event_id, 'failed', 5 );
			wp_send_json_error( array( 'message' => esc_html__( 'Corrupted payload.', 'tourmaster' ) ) );
		}

		$cron = new TourmasterFacebookPlugin_Cron();

		if ( ! class_exists( 'FacebookPixelPlugin\\Core\\ServerEventFactory' ) ) {
			TourmasterFacebookPlugin_DB::update_event_status( $event_id, 'failed', intval( $db_event->attempts ) + 1 );
			wp_send_json_error( array( 'message' => esc_html__( 'Facebook Pixel Server Event classes not loaded.', 'tourmaster' ) ) );
		}

		$event = \FacebookPixelPlugin\Core\ServerEventFactory::safe_create_event(
			$db_event->event_name,
			array( $cron, 'get_event_custom_data' ),
			array( $custom_data ),
			TourmasterFacebookPlugin_Cron::TRACKING_NAME,
			true
		);

		try {
			$result = \FacebookPixelPlugin\Core\FacebookServerSideEvent::send( array( $event ) );
			if ( $result ) {
				TourmasterFacebookPlugin_DB::update_event_status( $event_id, 'success' );
				wp_send_json_success( array(
					'message' => esc_html__( 'Event sent successfully!', 'tourmaster' ),
					'status'  => 'success',
				) );
			} else {
				$attempts = intval( $db_event->attempts ) + 1;
				TourmasterFacebookPlugin_DB::update_event_status( $event_id, 'failed', $attempts );
				wp_send_json_error( array( 'message' => esc_html__( 'Facebook API returned an error.', 'tourmaster' ) ) );
			}
		} catch ( \Exception $e ) {
			$attempts = intval( $db_event->attempts ) + 1;
			TourmasterFacebookPlugin_DB::update_event_status( $event_id, 'failed', $attempts );
			wp_send_json_error( array( 'message' => sprintf( esc_html__( 'Error: %s', 'tourmaster' ), $e->getMessage() ) ) );
		}
	}

	/**
	 * AJAX: Delete a single event.
	 */
	public function ajax_delete_event() {
		check_ajax_referer( 'tourmaster_fb_events_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Permission denied.', 'tourmaster' ) ) );
		}

		$event_id = isset( $_POST['event_id'] ) ? intval( $_POST['event_id'] ) : 0;
		if ( empty( $event_id ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Invalid event ID.', 'tourmaster' ) ) );
		}

		global $wpdb;
		$table_name = $wpdb->prefix . 'tourmaster_fb_events';
		$deleted    = $wpdb->delete( $table_name, array( 'id' => $event_id ), array( '%d' ) );

		if ( $deleted ) {
			wp_send_json_success( array( 'message' => esc_html__( 'Event deleted.', 'tourmaster' ) ) );
		} else {
			wp_send_json_error( array( 'message' => esc_html__( 'Failed to delete event.', 'tourmaster' ) ) );
		}
	}

	/**
	 * AJAX: Bulk delete selected events.
	 */
	public function ajax_bulk_delete_events() {
		check_ajax_referer( 'tourmaster_fb_events_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Permission denied.', 'tourmaster' ) ) );
		}

		$raw_ids = isset( $_POST['event_ids'] ) ? (array) $_POST['event_ids'] : array();
		$ids     = array_map( 'intval', $raw_ids );
		$ids     = array_filter( $ids ); // remove zeroes

		if ( empty( $ids ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'No valid event IDs provided.', 'tourmaster' ) ) );
		}

		global $wpdb;
		$table_name  = $wpdb->prefix . 'tourmaster_fb_events';
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM $table_name WHERE id IN ($placeholders)", ...$ids ) );

		if ( $deleted !== false ) {
			wp_send_json_success( array(
				'message'      => sprintf(
					/* translators: %d: number of deleted events */
					esc_html__( '%d event(s) deleted successfully.', 'tourmaster' ),
					intval( $deleted )
				),
				'deleted_ids'  => $ids,
				'deleted_count'=> intval( $deleted ),
			) );
		} else {
			wp_send_json_error( array( 'message' => esc_html__( 'Failed to delete events.', 'tourmaster' ) ) );
		}
	}
}
