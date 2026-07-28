(function ($) {
	'use strict';

	/* =============================================
	   Helpers
	   ============================================= */

	/** Get all checked IDs */
	function getCheckedIds() {
		var ids = [];
		$('.tourmaster-fb-row-checkbox:checked').each(function () {
			ids.push(parseInt($(this).val(), 10));
		});
		return ids;
	}

	/** Show a temporary feedback message */
	function showFeedback(msg, isError) {
		var $fb = $('#tourmaster-fb-bulk-feedback');
		$fb.removeClass('tourmaster-fb-feedback-ok tourmaster-fb-feedback-error')
			.addClass(isError ? 'tourmaster-fb-feedback-error' : 'tourmaster-fb-feedback-ok')
			.text(msg)
			.show();
		setTimeout(function () { $fb.fadeOut(400); }, 3000);
	}

	/* =============================================
	   Select All (header + footer checkboxes)
	   ============================================= */

	$(document).on('change', '#tourmaster-fb-select-all, .tourmaster-fb-select-all-foot', function () {
		var checked = $(this).prop('checked');
		$('.tourmaster-fb-row-checkbox').prop('checked', checked);
		// Sync both select-all checkboxes
		$('#tourmaster-fb-select-all, .tourmaster-fb-select-all-foot').prop('checked', checked);
	});

	// When individual rows change, update the select-all state
	$(document).on('change', '.tourmaster-fb-row-checkbox', function () {
		var total   = $('.tourmaster-fb-row-checkbox').length;
		var checked = $('.tourmaster-fb-row-checkbox:checked').length;
		$('#tourmaster-fb-select-all, .tourmaster-fb-select-all-foot').prop('checked', total === checked);
	});

	/* =============================================
	   Toggle payload detail
	   ============================================= */

	$(document).on('click', '.tourmaster-fb-toggle-payload', function () {
		var id = $(this).data('id');
		$('#tourmaster-fb-payload-' + id).slideToggle(200);
	});

	/* =============================================
	   Fire / Send single event
	   ============================================= */

	$(document).on('click', '.tourmaster-fb-fire-event', function () {
		var $btn    = $(this);
		var eventId = $btn.data('id');

		if (!confirm(tourmaster_fb_events.i18n.confirm_fire)) {
			return;
		}

		$btn.prop('disabled', true).text(tourmaster_fb_events.i18n.firing);

		$.post(tourmaster_fb_events.ajax_url, {
			action:   'tourmaster_fb_fire_event',
			nonce:    tourmaster_fb_events.nonce,
			event_id: eventId
		}, function (response) {
			if (response.success) {
				var $row = $('#tourmaster-fb-event-row-' + eventId);
				$row.find('.tourmaster-fb-status-badge')
					.removeClass('tourmaster-fb-status-new tourmaster-fb-status-failed tourmaster-fb-status-sending')
					.addClass('tourmaster-fb-status-success')
					.text('Success');
				$btn.remove();
				$row.css('background-color', '#e8f5e9');
				setTimeout(function () { $row.css('background-color', ''); }, 2000);
			} else {
				alert(response.data.message || 'Error sending event.');
				$btn.prop('disabled', false).html(
					'<span class="dashicons dashicons-controls-play" style="font-size:16px;line-height:1.4;"></span> Send'
				);
			}
		}).fail(function () {
			alert('Network error. Please try again.');
			$btn.prop('disabled', false).html(
				'<span class="dashicons dashicons-controls-play" style="font-size:16px;line-height:1.4;"></span> Send'
			);
		});
	});

	/* =============================================
	   Delete single event
	   ============================================= */

	$(document).on('click', '.tourmaster-fb-delete-event', function () {
		var $btn    = $(this);
		var eventId = $btn.data('id');

		if (!confirm(tourmaster_fb_events.i18n.confirm_delete)) {
			return;
		}

		$btn.prop('disabled', true);

		$.post(tourmaster_fb_events.ajax_url, {
			action:   'tourmaster_fb_delete_event',
			nonce:    tourmaster_fb_events.nonce,
			event_id: eventId
		}, function (response) {
			if (response.success) {
				var $row = $('#tourmaster-fb-event-row-' + eventId);
				$row.addClass('tourmaster-fb-row-fade');
				setTimeout(function () { $row.remove(); }, 400);
			} else {
				alert(response.data.message || 'Error deleting event.');
				$btn.prop('disabled', false);
			}
		}).fail(function () {
			alert('Network error. Please try again.');
			$btn.prop('disabled', false);
		});
	});

	/* =============================================
	   Bulk action apply (top + bottom)
	   ============================================= */

	function applyBulkAction(selectId) {
		var action = $('#' + selectId).val();

		if (!action) {
			showFeedback(tourmaster_fb_events.i18n.no_selection, true);
			return;
		}

		var ids = getCheckedIds();
		if (ids.length === 0) {
			showFeedback(tourmaster_fb_events.i18n.no_selection, true);
			return;
		}

		if (action === 'delete') {
			if (!confirm(tourmaster_fb_events.i18n.confirm_bulk_delete)) {
				return;
			}

			$('#tourmaster-fb-bulk-apply-top, #tourmaster-fb-bulk-apply-bottom').prop('disabled', true)
				.text(tourmaster_fb_events.i18n.bulk_deleting);

			$.post(tourmaster_fb_events.ajax_url, {
				action:    'tourmaster_fb_bulk_delete_events',
				nonce:     tourmaster_fb_events.nonce,
				event_ids: ids
			}, function (response) {
				if (response.success) {
					// Remove each deleted row with fade
					$.each(response.data.deleted_ids, function (i, id) {
						var $row = $('#tourmaster-fb-event-row-' + id);
						$row.addClass('tourmaster-fb-row-fade');
						setTimeout(function () { $row.remove(); }, 400);
					});

					showFeedback(response.data.message, false);

					// Reset select-all checkboxes
					$('#tourmaster-fb-select-all, .tourmaster-fb-select-all-foot').prop('checked', false);
				} else {
					showFeedback(response.data.message || 'Error during bulk delete.', true);
				}
			}).fail(function () {
				showFeedback('Network error. Please try again.', true);
			}).always(function () {
				$('#tourmaster-fb-bulk-apply-top, #tourmaster-fb-bulk-apply-bottom')
					.prop('disabled', false)
					.text(tourmaster_fb_events.i18n.bulk_deleting.replace('…', ''));
				// Restore button labels
				$('#tourmaster-fb-bulk-apply-top, #tourmaster-fb-bulk-apply-bottom').text('Apply');
			});
		}
	}

	$(document).on('click', '#tourmaster-fb-bulk-apply-top', function () {
		applyBulkAction('tourmaster-fb-bulk-action-top');
	});

	$(document).on('click', '#tourmaster-fb-bulk-apply-bottom', function () {
		applyBulkAction('tourmaster-fb-bulk-action-bottom');
	});

	// Sync both bulk selects so they always match
	$(document).on('change', '#tourmaster-fb-bulk-action-top', function () {
		$('#tourmaster-fb-bulk-action-bottom').val($(this).val());
	});
	$(document).on('change', '#tourmaster-fb-bulk-action-bottom', function () {
		$('#tourmaster-fb-bulk-action-top').val($(this).val());
	});

})(jQuery);
