( function ( $ ) {
	'use strict';

	function slugify( text ) {
		return text
			.toString()
			.toLowerCase()
			.trim()
			.replace( /\s+/g, '-' )
			.replace( /[^\w\-]+/g, '' )
			.replace( /\-\-+/g, '-' )
			.replace( /^-+/, '' )
			.replace( /-+$/, '' );
	}

	// Keep a day's start times in chronological order however they were added, so
	// the timetable reads the way the day runs rather than the way it was typed.
	function abkSortTimetableRow( $list ) {
		var $times = $list.children( '.appointdash-timetable__time' ).get();

		$times.sort( function ( a, b ) {
			var av = $( a ).find( 'input' ).val() || '';
			var bv = $( b ).find( 'input' ).val() || '';
			return av < bv ? -1 : ( av > bv ? 1 : 0 );
		} );

		$.each( $times, function ( i, node ) {
			$list.append( node );
		} );
	}

	function formatDate( date ) {
		var d = new Date( date ),
			month = '' + ( d.getMonth() + 1 ),
			day = '' + d.getDate(),
			year = d.getFullYear();

		if ( month.length < 2 ) {
			month = '0' + month;
		}
		if ( day.length < 2 ) {
			day = '0' + day;
		}

		return [ year, month, day ].join( '-' );
	}

	function getNextWeekday( dayOfWeek ) {
		var today = new Date();
		var resultDate = new Date( today.getTime() );
		resultDate.setDate( today.getDate() + ( 7 + dayOfWeek - today.getDay() ) % 7 );
		if ( resultDate.toDateString() === today.toDateString() ) {
			resultDate.setDate( resultDate.getDate() + 7 );
		}
		return resultDate;
	}

	function activateTab( $wrap, target ) {
		var $btn = $wrap.find( '.appointdash-tab-btn[data-tab="' + target + '"]' );
		if ( ! $btn.length ) {
			return;
		}

		$btn.addClass( 'is-active' ).siblings().removeClass( 'is-active' );
		$wrap.find( '.appointdash-tab-panel' ).removeClass( 'is-active' );
		$wrap.find( '#' + target ).addClass( 'is-active' );
	}

	$( function () {
		// Wrap admin tables so wide layouts can scroll horizontally on mobile.
		$( '.appointdash-admin-wrap .appointdash-table' ).each( function () {
			var $table = $( this );
			if ( $table.parent().hasClass( 'appointdash-table-scroll' ) ) {
				return;
			}
			$table.wrap( '<div class="appointdash-table-scroll"></div>' );
		} );

		// Fullscreen app shell — mobile sidebar toggle.
		var $body = $( 'body' );
		var $sidebar = $( '#appointdash-app-sidebar' );
		var $overlay = $( '#appointdash-app-overlay' );
		var $toggle = $( '#appointdash-app-menu-toggle' );

		function setNavOpen( open ) {
			if ( ! $sidebar.length ) {
				return;
			}

			$sidebar.toggleClass( 'is-open', open );
			$body.toggleClass( 'appointdash-nav-open', open );
			$toggle.attr( 'aria-expanded', open ? 'true' : 'false' );
			$toggle.attr(
				'aria-label',
				open ? 'Close menu' : 'Open menu'
			);

			if ( open ) {
				$overlay.prop( 'hidden', false );
				window.requestAnimationFrame( function () {
					$overlay.addClass( 'is-visible' );
				} );
			} else {
				$overlay.removeClass( 'is-visible' );
				window.setTimeout( function () {
					if ( ! $sidebar.hasClass( 'is-open' ) ) {
						$overlay.prop( 'hidden', true );
					}
				}, 220 );
			}
		}

		$toggle.on( 'click', function () {
			setNavOpen( ! $sidebar.hasClass( 'is-open' ) );
		} );

		$( '#appointdash-app-menu-close, #appointdash-app-overlay' ).on( 'click', function () {
			setNavOpen( false );
		} );

		$( document ).on( 'keydown', function ( e ) {
			if ( e.key === 'Escape' && $sidebar.hasClass( 'is-open' ) ) {
				setNavOpen( false );
			}
		} );

		$( window ).on( 'resize', function () {
			if ( window.innerWidth > 782 && $sidebar.hasClass( 'is-open' ) ) {
				setNavOpen( false );
			}
		} );

		// Restore tab from redirect query string.
		var tabParam = new URLSearchParams( window.location.search ).get( 'tab' );
		if ( tabParam ) {
			$( '.appointdash-admin-wrap' ).each( function () {
				activateTab( $( this ), tabParam );
			} );
		}

		// Tabs Navigation
		$( '.appointdash-tabs-nav' ).on( 'click', '.appointdash-tab-btn', function ( e ) {
			e.preventDefault();
			var $btn = $( this );
			activateTab( $btn.closest( '.appointdash-admin-wrap' ), $btn.data( 'tab' ) );
		} );

		// Preserve active tab across form save/update redirects.
		$( '.appointdash-admin-wrap' ).on( 'submit', 'form', function () {
			var $form = $( this );
			var $wrap = $form.closest( '.appointdash-admin-wrap' );
			var $active = $wrap.find( '.appointdash-tab-btn.is-active' );
			if ( ! $active.length ) {
				return;
			}

			var tab = $active.data( 'tab' );
			var $field = $form.find( 'input[name="appointdash_active_tab"]' );
			if ( ! $field.length ) {
				$field = $( '<input type="hidden" name="appointdash_active_tab" />' ).appendTo( $form );
			}
			$field.val( tab );
		} );

		// Auto slug from service name.
		var $name = $( '#name' );
		var $slug = $( '#slug' );
		var $preview = $( '#appointdash-slug-preview' );
		var slugTouched = $slug.val() !== '';

		if ( $name.length && $slug.length ) {
			$name.on( 'input', function () {
				var generated = slugify( $name.val() ) || 'service-name';
				if ( ! slugTouched || ! $slug.val() ) {
					$slug.val( generated );
					$preview.text( generated );
				}
			} );
		}

		// Shortcode preview.
		var $shortcode = $( '#shortcode_slug' );
		var $shortcodePreview = $( '#appointdash-shortcode-preview' );
		if ( $shortcode.length && $shortcodePreview.length ) {
			$shortcode.on( 'input', function () {
				var tag = slugify( $shortcode.val() ) || 'appointdash_booking_widget';
				$shortcodePreview.text( '[' + tag + ']' );
			} );
		}

		// Duration / Buffer / Interval presets.
		$( '.appointdash-preset-group' ).on( 'click', '.appointdash-preset', function ( e ) {
			e.preventDefault();
			var $btn = $( this );
			var $group = $btn.closest( '.appointdash-preset-group' );
			var targetSelector = $group.data( 'target' );

			if ( ! targetSelector ) {
				return;
			}

			var $target = $( targetSelector );
			$btn.siblings().removeClass( 'is-active' );
			$btn.addClass( 'is-active' );
			$target.val( $btn.data( 'value' ) ).trigger( 'change' );
		} );

		// Sync preset buttons state when input is manually typed
		$( '#duration_minutes, #buffer_before_minutes, #buffer_after_minutes, #slot_interval_minutes' ).on( 'input change', function () {
			var $input = $( this );
			var val = parseInt( $input.val(), 10 );
			var $group = $( '.appointdash-preset-group[data-target="#' + $input.attr('id') + '"]' );
			if ( $group.length ) {
				$group.find( '.appointdash-preset' ).removeClass( 'is-active' );
				$group.find( '.appointdash-preset[data-value="' + val + '"]' ).addClass( 'is-active' );
			}
		} );

		// Exception date quick preset pills.
		$( '.appointdash-exception-form' ).on( 'click', '.appointdash-date-preset', function ( e ) {
			e.preventDefault();
			var $pill = $( this );
			var val = $pill.data( 'value' );
			var dateVal;

			if ( val === 'today' ) {
				dateVal = formatDate( new Date() );
			} else if ( val === 'tomorrow' ) {
				var tomorrow = new Date();
				tomorrow.setDate( tomorrow.getDate() + 1 );
				dateVal = formatDate( tomorrow );
			} else if ( val === 'next-monday' ) {
				dateVal = formatDate( getNextWeekday( 1 ) );
			} else if ( val === 'next-friday' ) {
				dateVal = formatDate( getNextWeekday( 5 ) );
			}

			if ( dateVal ) {
				$( '#exception_date' ).val( dateVal );
				if ( $( '#exception_type' ).val() === 'day_off' ) {
					$( '#exception_end_date' ).val( dateVal );
				}
				$pill.addClass( 'is-active' ).siblings( '.appointdash-date-preset' ).removeClass( 'is-active' );
			}
		} );

		// Staff photo media picker.
		var mediaFrame;
		$( '#appointdash-photo-select' ).on( 'click', function ( e ) {
			e.preventDefault();

			if ( mediaFrame ) {
				mediaFrame.open();
				return;
			}

			mediaFrame = wp.media( {
				title: appointdashAdmin.mediaTitle,
				button: { text: appointdashAdmin.mediaButton },
				library: { type: 'image' },
				multiple: false,
			} );

			mediaFrame.on( 'select', function () {
				var attachment = mediaFrame.state().get( 'selection' ).first().toJSON();
				var thumb = attachment.sizes && attachment.sizes.thumbnail
					? attachment.sizes.thumbnail.url
					: attachment.url;

				$( '#photo_id' ).val( attachment.id );
				$( '#appointdash-photo-preview' ).html( '<img src="' + thumb + '" alt="" />' );
				$( '#appointdash-photo-remove' ).removeClass( 'hidden' );
			} );

			mediaFrame.open();
		} );

		$( '#appointdash-photo-remove' ).on( 'click', function ( e ) {
			e.preventDefault();
			$( '#photo_id' ).val( '0' );
			$( '#appointdash-photo-preview' ).html( '<span class="dashicons dashicons-admin-users"></span>' );
			$( this ).addClass( 'hidden' );
		} );

		// Service schedule: the weekday grid only applies when the service is
		// restricted to set times, so hide it rather than leave it looking active.
		$( '#limit_schedule' ).on( 'change', function () {
			var on = $( this ).is( ':checked' );
			$( '#appointdash-service-schedule' ).prop( 'hidden', ! on );
			$( '#appointdash-schedule-mode' ).prop( 'hidden', ! on );
		} );

		// Open windows and a fixed timetable are two ways of saying the same thing,
		// so only one grid is ever posted; the other is hidden, not disabled, and the
		// save handler reads whichever the chosen mode names.
		$( 'input[name="schedule_mode"]' ).on( 'change', function () {
			var fixed = 'times' === $( this ).val();
			$( '#appointdash-schedule-times' ).prop( 'hidden', ! fixed );
			$( '#appointdash-schedule-window' ).prop( 'hidden', fixed );
		} );

		$( '#appointdash-schedule-times' ).on( 'click', '[data-role="add-time"]', function () {
			var $row  = $( this ).closest( '.appointdash-timetable-row' );
			var day   = $row.data( 'day' );
			var value = $row.find( '[data-role="time-picker"]' ).val();
			var $list = $row.find( '[data-role="times"]' );
			var taken = false;

			$list.find( 'input' ).each( function () {
				if ( $( this ).val() === value ) {
					taken = true;
				}
			} );

			if ( ! value || taken ) {
				return;
			}

			$list.append(
				$( '<span class="appointdash-timetable__time"></span>' )
					.append( $( '<input type="hidden" />' ).attr( 'name', 'service_times[' + day + '][]' ).val( value ) )
					.append( document.createTextNode( value ) )
					.append( '<button type="button" class="appointdash-timetable__remove" aria-label="' + ( ( window.appointdashAdmin && appointdashAdmin.i18n && appointdashAdmin.i18n.removeTime ) || 'Remove' ) + '">&times;</button>' )
			);

			abkSortTimetableRow( $list );
		} );

		// Length options repeater. Row names are re-indexed after every change so a
		// removed row never leaves a gap PHP would read as a different option.
		function abkReindexDurationOptions() {
			$( '#appointdash-duration-options tbody tr' ).each( function ( i ) {
				$( this ).find( 'input' ).each( function () {
					var name = $( this ).attr( 'name' ) || '';
					$( this ).attr( 'name', name.replace( /duration_options\[\d*\]/, 'duration_options[' + i + ']' ) );
				} );
			} );
		}

		$( '#appointdash-add-duration-option' ).on( 'click', function () {
			var i = $( '#appointdash-duration-options tbody tr' ).length;

			$( '#appointdash-duration-options tbody' ).append(
				'<tr class="appointdash-duration-option">' +
					'<td><input type="text" class="appointdash-input" name="duration_options[' + i + '][label]" value="" /></td>' +
					'<td><input type="number" min="1" class="appointdash-input appointdash-input--sm" name="duration_options[' + i + '][minutes]" value="" /></td>' +
					'<td><input type="number" min="0" step="0.01" class="appointdash-input appointdash-input--sm" name="duration_options[' + i + '][price]" value="" /></td>' +
					'<td><button type="button" class="appointdash-duration-option__remove">&times;</button></td>' +
				'</tr>'
			);
		} );

		$( '#appointdash-duration-options' ).on( 'click', '.appointdash-duration-option__remove', function () {
			$( this ).closest( 'tr' ).remove();
			abkReindexDurationOptions();
		} );

		$( '#appointdash-schedule-times' ).on( 'click', '.appointdash-timetable__remove', function () {
			var $list = $( this ).closest( '[data-role="times"]' );
			$( this ).closest( '.appointdash-timetable__time' ).remove();
			abkSortTimetableRow( $list );
		} );

		// Schedule row toggles.
		$( '.appointdash-schedule-grid' ).on( 'change', '.appointdash-day-toggle', function () {
			var $row = $( this ).closest( '.appointdash-schedule-row' );
			var on = $( this ).is( ':checked' );
			$row.toggleClass( 'appointdash-schedule-row--off', ! on );
			$row.find( 'input[type="time"]' ).not( '.appointdash-break-toggle' ).prop( 'disabled', ! on );
			$row.find( '.appointdash-break-toggle' ).prop( 'disabled', ! on );
			if ( ! on ) {
				$row.find( '.appointdash-break-toggle' ).prop( 'checked', false );
				$row.find( 'input[name*="breaks"]' ).prop( 'disabled', true );
			}
		} );

		$( '.appointdash-schedule-grid' ).on( 'change', '.appointdash-break-toggle', function () {
			var $row = $( this ).closest( '.appointdash-schedule-row' );
			var on = $( this ).is( ':checked' ) && $row.find( '.appointdash-day-toggle' ).is( ':checked' );
			$row.find( 'input[name*="breaks"][type="time"]' ).prop( 'disabled', ! on );
		} );

		// Schedule Presets Control Panel events
		$( '#appointdash-preset-mon-fri' ).on( 'click', function ( e ) {
			e.preventDefault();
			$( '.appointdash-schedule-row' ).each( function () {
				var $row = $( this );
				var day = parseInt( $row.data( 'day' ), 10 );
				var isWeekday = day >= 1 && day <= 5;
				
				var $toggle = $row.find( '.appointdash-day-toggle' );
				$toggle.prop( 'checked', isWeekday ).trigger( 'change' );
				
				if ( isWeekday ) {
					$row.find( 'input[name*="working_hours"][name*="[start]"]' ).val( '09:00' );
					$row.find( 'input[name*="working_hours"][name*="[end]"]' ).val( '17:00' );
				}
			} );
		} );

		$( '#appointdash-preset-weekend' ).on( 'click', function ( e ) {
			e.preventDefault();
			$( '.appointdash-schedule-row' ).each( function () {
				var $row = $( this );
				var day = parseInt( $row.data( 'day' ), 10 );
				var isWeekend = day === 0 || day === 6;
				
				var $toggle = $row.find( '.appointdash-day-toggle' );
				$toggle.prop( 'checked', isWeekend ).trigger( 'change' );
				
				if ( isWeekend ) {
					$row.find( 'input[name*="working_hours"][name*="[start]"]' ).val( '09:00' );
					$row.find( 'input[name*="working_hours"][name*="[end]"]' ).val( '17:00' );
				}
			} );
		} );

		$( '#appointdash-preset-clear' ).on( 'click', function ( e ) {
			e.preventDefault();
			$( '.appointdash-schedule-row' ).each( function () {
				var $row = $( this );
				$row.find( '.appointdash-day-toggle' ).prop( 'checked', false ).trigger( 'change' );
			} );
		} );

		$( '#appointdash-preset-copy-mon' ).on( 'click', function ( e ) {
			e.preventDefault();
			var $monRow = $( '.appointdash-schedule-row[data-day="1"]' );
			if ( ! $monRow.length ) {
				return;
			}
			
			var active = $monRow.find( '.appointdash-day-toggle' ).is( ':checked' );
			var start = $monRow.find( 'input[name="working_hours[1][start]"]' ).val();
			var end = $monRow.find( 'input[name="working_hours[1][end]"]' ).val();
			
			var breakActive = $monRow.find( '.appointdash-break-toggle' ).is( ':checked' );
			var breakStart = $monRow.find( 'input[name="breaks[1][start]"]' ).val();
			var breakEnd = $monRow.find( 'input[name="breaks[1][end]"]' ).val();
			
			for ( var d = 2; d <= 5; d++ ) {
				var $row = $( '.appointdash-schedule-row[data-day="' + d + '"]' );
				if ( $row.length ) {
					$row.find( '.appointdash-day-toggle' ).prop( 'checked', active ).trigger( 'change' );
					$row.find( 'input[name="working_hours[' + d + '][start]"]' ).val( start );
					$row.find( 'input[name="working_hours[' + d + '][end]"]' ).val( end );
					
					$row.find( '.appointdash-break-toggle' ).prop( 'checked', breakActive ).trigger( 'change' );
					$row.find( 'input[name="breaks[' + d + '][start]"]' ).val( breakStart );
					$row.find( 'input[name="breaks[' + d + '][end]"]' ).val( breakEnd );
				}
			}
		} );

		// Exception type — toggle time range, vacation end date, and labels.
		var $exceptionType = $( '#exception_type' );
		var $exceptionTimes = $( '.appointdash-exception-times' );
		var $exceptionEndDate = $( '.appointdash-exception-end-date' );
		var $exceptionDateLabel = $( '#exception_date_label' );
		var $exceptionForm = $( '#appointdash-exception-form' );

		function toggleExceptionFields() {
			if ( ! $exceptionType.length ) {
				return;
			}
			var isDayOff = $exceptionType.val() === 'day_off';
			$exceptionTimes.toggleClass( 'hidden', isDayOff );
			$exceptionEndDate.toggleClass( 'hidden', ! isDayOff );
			if ( $exceptionDateLabel.length && $exceptionForm.length ) {
				$exceptionDateLabel.text(
					isDayOff ? $exceptionForm.data( 'labelStart' ) : $exceptionForm.data( 'labelDate' )
				);
			}
			if ( ! isDayOff ) {
				$( '#exception_end_date' ).val( '' );
			}
		}

		$exceptionType.on( 'change', toggleExceptionFields );
		toggleExceptionFields();

		// Custom delete/archive confirmation modal (links + form triggers)
		var $deleteModal = $( '#appointdash-delete-confirm-modal' );
		var $deleteYesBtn = $( '#appointdash-delete-confirm-yes' );
		var $deleteMessage = $( '#appointdash-delete-confirm-message' );
		var $pendingDeleteForm = null;
		var pendingBulkAction = null;

		function openDeleteModal( confirmText ) {
			$deleteMessage.text( confirmText || 'Are you sure you want to delete this?' );
			$deleteModal.addClass( 'is-visible' );
		}

		function closeDeleteModal() {
			$deleteModal.removeClass( 'is-visible' );
			$pendingDeleteForm = null;
			pendingBulkAction = null;
			$deleteYesBtn.attr( 'href', '#' ).off( 'click.abkDeleteSubmit' );
		}

		function hasCheckedBookings() {
			return $( '.appointdash-booking-check:checked' ).length > 0;
		}

		function syncBulkActionsVisibility() {
			var $actions = $( '#appointdash-bulk-actions' );
			if ( ! $actions.length ) {
				return;
			}
			if ( hasCheckedBookings() ) {
				$actions.removeClass( 'is-hidden' );
			} else {
				$actions.addClass( 'is-hidden' );
			}
		}

		$( '#appointdash-select-all-bookings' ).on( 'change', function () {
			$( '.appointdash-booking-check' ).prop( 'checked', $( this ).is( ':checked' ) );
			syncBulkActionsVisibility();
		} );

		$( document ).on( 'change', '.appointdash-booking-check', function () {
			var total = $( '.appointdash-booking-check' ).length;
			var checked = $( '.appointdash-booking-check:checked' ).length;
			$( '#appointdash-select-all-bookings' ).prop( 'checked', total > 0 && total === checked );
			syncBulkActionsVisibility();
		} );

		syncBulkActionsVisibility();

		$( '#appointdash-bulk-approve' ).on( 'click', function () {
			if ( ! hasCheckedBookings() ) {
				openDeleteModal( 'Please select at least one booking.' );
				$deleteYesBtn.attr( 'href', '#' ).off( 'click.abkDeleteSubmit' ).on( 'click.abkDeleteSubmit', function ( ev ) {
					ev.preventDefault();
					closeDeleteModal();
				} );
				return;
			}
			$( '#appointdash-bulk-action' ).val( 'bulk_approve' );
			$( '#appointdash-bookings-bulk-form' ).trigger( 'submit' );
		} );

		$( document ).on( 'click', '.appointdash-action-btn--danger, .appointdash-delete-trigger', function ( e ) {
			e.preventDefault();
			var $btn = $( this );
			var confirmText = $btn.data( 'confirm' ) || 'Are you sure you want to delete this?';
			var bookingId = $btn.data( 'booking-id' );

			$pendingDeleteForm = null;
			pendingBulkAction = null;
			$deleteYesBtn.off( 'click.abkDeleteSubmit' );

			if ( $btn.is( '#appointdash-bulk-archive' ) ) {
				if ( ! hasCheckedBookings() ) {
					openDeleteModal( 'Please select at least one booking.' );
					$deleteYesBtn.attr( 'href', '#' ).on( 'click.abkDeleteSubmit', function ( ev ) {
						ev.preventDefault();
						closeDeleteModal();
					} );
					return;
				}
				pendingBulkAction = 'bulk_delete';
				$deleteYesBtn.attr( 'href', '#' );
				$deleteYesBtn.on( 'click.abkDeleteSubmit', function ( ev ) {
					ev.preventDefault();
					$( '#appointdash-bulk-action' ).val( pendingBulkAction );
					$( '#appointdash-bookings-bulk-form' ).trigger( 'submit' );
				} );
				openDeleteModal( confirmText );
				return;
			}

			if ( bookingId ) {
				$( '#appointdash-single-delete-id' ).val( bookingId );
				$pendingDeleteForm = $( '#appointdash-single-delete-form' );
				$deleteYesBtn.attr( 'href', '#' );
				$deleteYesBtn.on( 'click.abkDeleteSubmit', function ( ev ) {
					ev.preventDefault();
					if ( $pendingDeleteForm && $pendingDeleteForm.length ) {
						$pendingDeleteForm.trigger( 'submit' );
					}
				} );
				openDeleteModal( confirmText );
				return;
			}

			if ( $btn.is( 'a' ) ) {
				$deleteYesBtn.attr( 'href', $btn.attr( 'href' ) || '#' );
			} else {
				$pendingDeleteForm = $btn.closest( 'form' );
				$deleteYesBtn.attr( 'href', '#' );
				$deleteYesBtn.on( 'click.abkDeleteSubmit', function ( ev ) {
					ev.preventDefault();
					if ( $pendingDeleteForm && $pendingDeleteForm.length ) {
						$pendingDeleteForm.trigger( 'submit' );
					}
				} );
			}

			openDeleteModal( confirmText );
		} );

		$( '#appointdash-delete-confirm-cancel, #appointdash-delete-confirm-modal' ).on( 'click', function ( e ) {
			if ( e.target === this || $( e.target ).attr( 'id' ) === 'appointdash-delete-confirm-cancel' ) {
				e.preventDefault();
				closeDeleteModal();
			}
		} );

		// Close modal on escape key
		$( document ).on( 'keydown', function ( e ) {
			if ( e.key === 'Escape' && $deleteModal.hasClass( 'is-visible' ) ) {
				closeDeleteModal();
			}
		} );

		// Toggle Advanced Filters Drawer
		$( '#appointdash-toggle-filters' ).on( 'click', function ( e ) {
			e.preventDefault();
			$( '#appointdash-filters-drawer' ).slideToggle( 150 );
		} );

		// Calendar filters modal
		var $calFiltersModal = $( '#appointdash-cal-filters-modal' );
		// Quick time-blocking modal (calendar).
		var $blockModal = $( '#appointdash-cal-block-modal' );
		var $blockBtn = $( '#appointdash-cal-open-block' );
		if ( $blockModal.length && $blockBtn.length ) {
			var $ownerType = $( '#appointdash-block-owner-type' );
			var $staffField = $( '#appointdash-block-staff-field' );
			var $locationField = $( '#appointdash-block-location-field' );
			var $staffSelect = $( '#appointdash-block-staff' );
			var $locationSelect = $( '#appointdash-block-location' );

			// Only the visible select carries name="owner_id", so the form always
			// posts exactly one owner.
			function syncBlockOwner() {
				var isLocation = $ownerType.val() === 'location';
				$staffField.toggle( ! isLocation );
				$locationField.toggle( isLocation );
				$staffSelect.prop( 'disabled', isLocation ).attr( 'name', isLocation ? null : 'owner_id' );
				$locationSelect.prop( 'disabled', ! isLocation ).attr( 'name', isLocation ? 'owner_id' : null );
			}

			$ownerType.on( 'change', syncBlockOwner );
			syncBlockOwner();

			$blockBtn.on( 'click', function ( e ) {
				e.preventDefault();
				$blockModal.addClass( 'is-visible' );
				$blockBtn.attr( 'aria-expanded', 'true' );
			} );

			$( '#appointdash-cal-block-close, #appointdash-cal-block-cancel, #appointdash-cal-block-modal' ).on( 'click', function ( e ) {
				if ( e.target === this || $( e.target ).attr( 'id' ) === 'appointdash-cal-block-close' || $( e.target ).attr( 'id' ) === 'appointdash-cal-block-cancel' ) {
					e.preventDefault();
					$blockModal.removeClass( 'is-visible' );
					$blockBtn.attr( 'aria-expanded', 'false' );
				}
			} );

			$( document ).on( 'keydown', function ( e ) {
				if ( e.key === 'Escape' && $blockModal.hasClass( 'is-visible' ) ) {
					$blockModal.removeClass( 'is-visible' );
					$blockBtn.attr( 'aria-expanded', 'false' );
				}
			} );
		}

		var $calFiltersBtn = $( '#appointdash-cal-open-filters' );
		if ( $calFiltersModal.length && $calFiltersBtn.length ) {
			function openCalFilters() {
				$calFiltersModal.addClass( 'is-visible' );
				$calFiltersBtn.attr( 'aria-expanded', 'true' );
			}

			function closeCalFilters() {
				$calFiltersModal.removeClass( 'is-visible' );
				$calFiltersBtn.attr( 'aria-expanded', 'false' );
			}

			$calFiltersBtn.on( 'click', function ( e ) {
				e.preventDefault();
				openCalFilters();
			} );

			$( '#appointdash-cal-filters-close, #appointdash-cal-filters-cancel, #appointdash-cal-filters-modal' ).on( 'click', function ( e ) {
				if ( e.target === this || $( e.target ).attr( 'id' ) === 'appointdash-cal-filters-close' || $( e.target ).attr( 'id' ) === 'appointdash-cal-filters-cancel' ) {
					e.preventDefault();
					closeCalFilters();
				}
			} );

			$( document ).on( 'keydown', function ( e ) {
				if ( e.key === 'Escape' && $calFiltersModal.hasClass( 'is-visible' ) ) {
					closeCalFilters();
				}
			} );
		}

		// Calendar booking quick view
		var $calModal = $( '#appointdash-cal-quickview' );
		if ( $calModal.length ) {
			function closeCalQuickview() {
				$calModal.removeClass( 'is-visible' );
			}

			function openCalQuickview( $btn ) {
				var status = String( $btn.data( 'status' ) || '' );
				var bookingId = String( $btn.data( 'booking-id' ) || '' );
				var statusLabel = status ? status.charAt( 0 ).toUpperCase() + status.slice( 1 ) : '';
				$( '#appointdash-cal-qv-title' ).text( $btn.data( 'service' ) || 'Booking' );
				$( '#appointdash-cal-qv-status' )
					.text( statusLabel )
					.attr( 'class', 'appointdash-cal-qv-badge' + ( status ? ' is-' + status : '' ) );
				$( '#appointdash-cal-qv-datetime' ).text( $btn.data( 'datetime' ) || '—' );
				$( '#appointdash-cal-qv-service' ).text( $btn.data( 'service' ) || '—' );
				$( '#appointdash-cal-qv-staff' ).text( $btn.data( 'staff' ) || '—' );
				$( '#appointdash-cal-qv-customer' ).text( $btn.data( 'customer' ) || '—' );
				$( '#appointdash-cal-qv-location' ).text( $btn.data( 'location' ) || '—' );
				$( '#appointdash-cal-qv-view' ).attr( 'href', $btn.data( 'view-url' ) || '#' );
				var editUrl = $btn.data( 'edit-url' ) || '#';
				var $editBtn = $( '#appointdash-cal-qv-edit' );
				$editBtn.attr( 'href', editUrl );
				$( '#appointdash-cal-qv-booking-id-approve, #appointdash-cal-qv-booking-id-reject' ).val( bookingId );


				if ( status === 'pending' ) {
					$calModal.find( '.appointdash-cal-qv-pending-only' ).show();
				} else {
					$calModal.find( '.appointdash-cal-qv-pending-only' ).hide();
				}

				$calModal.addClass( 'is-visible' );
			}

			$( document ).on( 'click', '.appointdash-cal-event-trigger', function ( e ) {
				e.preventDefault();
				openCalQuickview( $( this ) );
			} );

			$( '#appointdash-cal-qv-close, #appointdash-cal-quickview' ).on( 'click', function ( e ) {
				if ( e.target === this || $( e.target ).attr( 'id' ) === 'appointdash-cal-qv-close' ) {
					e.preventDefault();
					closeCalQuickview();
				}
			} );

			$( document ).on( 'keydown', function ( e ) {
				if ( e.key === 'Escape' && $calModal.hasClass( 'is-visible' ) ) {
					closeCalQuickview();
				}
			} );
		}

		// Tag color picker preview.
		$( document ).on( 'input change', '#appointdash-tag-form #color', function () {
			var color = $( this ).val() || '#0f766e';
			$( '#appointdash-tag-color-preview' ).css( '--appointdash-tag-color', color );
		} );

		// Theme color + step-order live preview (Milestone 08 Phase 8.2).
		function abkHexToRgb( hex ) {
			hex = String( hex || '' ).replace( '#', '' );
			if ( hex.length === 3 ) {
				hex = hex[0] + hex[0] + hex[1] + hex[1] + hex[2] + hex[2];
			}
			if ( ! /^[a-f0-9]{6}$/i.test( hex ) ) {
				hex = '0f766e';
			}
			return {
				r: parseInt( hex.slice( 0, 2 ), 16 ),
				g: parseInt( hex.slice( 2, 4 ), 16 ),
				b: parseInt( hex.slice( 4, 6 ), 16 )
			};
		}

		function abkAdjustHex( hex, percent ) {
			var rgb = abkHexToRgb( hex );
			[ 'r', 'g', 'b' ].forEach( function ( key ) {
				var val = rgb[ key ];
				if ( percent > 0 ) {
					val = Math.round( val + ( ( 255 - val ) * ( percent / 100 ) ) );
				} else {
					val = Math.round( val * ( 1 + ( percent / 100 ) ) );
				}
				rgb[ key ] = Math.max( 0, Math.min( 255, val ) );
			} );
			return '#' + [ rgb.r, rgb.g, rgb.b ].map( function ( n ) {
				return ( '0' + n.toString( 16 ) ).slice( -2 );
			} ).join( '' );
		}

		function abkMixHex( a, b, percent ) {
			var aRgb = abkHexToRgb( a );
			var bRgb = abkHexToRgb( b );
			var p = Math.max( 0, Math.min( 100, percent ) ) / 100;
			return '#' + [ 'r', 'g', 'b' ].map( function ( key ) {
				var n = Math.round( aRgb[ key ] + ( ( bRgb[ key ] - aRgb[ key ] ) * p ) );
				return ( '0' + n.toString( 16 ) ).slice( -2 );
			} ).join( '' );
		}

		function abkApplyPreviewColor( hex ) {
			var $preview = $( '#appointdash-widget-preview' );
			if ( ! $preview.length ) {
				return;
			}
			var primary = hex || ( window.appointdashAdmin && appointdashAdmin.themeDefault ) || '#0f766e';
			var rgb = abkHexToRgb( primary );
			$preview.css( {
				'--appointdash-primary': primary,
				'--appointdash-primary-hover': abkAdjustHex( primary, 12 ),
				'--appointdash-primary-deep': abkAdjustHex( primary, -18 ),
				'--appointdash-primary-soft': 'rgba(' + rgb.r + ', ' + rgb.g + ', ' + rgb.b + ', 0.10)',
				'--appointdash-primary-light': 'rgba(' + rgb.r + ', ' + rgb.g + ', ' + rgb.b + ', 0.08)',
				'--appointdash-primary-ring': 'rgba(' + rgb.r + ', ' + rgb.g + ', ' + rgb.b + ', 0.22)',
				'--appointdash-primary-tint': abkMixHex( primary, '#ffffff', 88 ),
				'--appointdash-primary-rgb': rgb.r + ', ' + rgb.g + ', ' + rgb.b
			} );
		}

		function abkReadStepOrder() {
			var order = [];
			$( '#appointdash-step-order .appointdash-step-order__item' ).each( function () {
				order.push( $( this ).data( 'step' ) );
			} );
			return order;
		}

		function abkRenderStepPreview() {
			var $steps = $( '#appointdash-widget-preview-steps' );
			if ( ! $steps.length ) {
				return;
			}
			var labels = ( window.appointdashAdmin && appointdashAdmin.stepLabels ) || {};
			var order = abkReadStepOrder();
			$steps.empty();
			order.forEach( function ( key, index ) {
				var $step = $( '<span class="appointdash-widget-preview__step" />' );
				if ( index === 0 ) {
					$step.addClass( 'is-active' );
				}
				$step.append( $( '<span class="appointdash-widget-preview__step-index" />' ).text( String( index + 1 ) ) );
				$step.append( document.createTextNode( ' ' + ( labels[ key ] || key ) ) );
				$steps.append( $step );
			} );
		}

		function abkSyncStepOrderInputs() {
			$( '#appointdash-step-order .appointdash-step-order__item' ).each( function () {
				$( this ).find( 'input[name="widget_step_order[]"]' ).val( $( this ).data( 'step' ) );
			} );
			abkRenderStepPreview();
		}

		$( document ).on( 'input change', '#theme_color', function () {
			abkApplyPreviewColor( $( this ).val() );
		} );
		$( document ).on( 'click', '#appointdash-theme-color-reset', function ( e ) {
			e.preventDefault();
			var def = $( this ).data( 'default' ) || ( window.appointdashAdmin && appointdashAdmin.themeDefault ) || '#0f766e';
			$( '#theme_color' ).val( def ).trigger( 'change' );
		} );
		$( document ).on( 'click', '.appointdash-color-reset', function ( e ) {
			e.preventDefault();
			var target = $( this ).data( 'target' );
			var def = $( this ).data( 'default' );
			if ( target && def ) {
				$( '#' + target ).val( def ).trigger( 'change' );
			}
		} );
		$( document ).on( 'click', '.appointdash-step-order__up', function ( e ) {
			e.preventDefault();
			var $item = $( this ).closest( '.appointdash-step-order__item' );
			if ( $item.hasClass( 'appointdash-step-order__item--fixed' ) ) {
				return;
			}
			var $prev = $item.prev( '.appointdash-step-order__item:not(.appointdash-step-order__item--fixed)' );
			if ( $prev.length ) {
				$item.insertBefore( $prev );
				abkSyncStepOrderInputs();
			}
		} );
		$( document ).on( 'click', '.appointdash-step-order__down', function ( e ) {
			e.preventDefault();
			var $item = $( this ).closest( '.appointdash-step-order__item' );
			if ( $item.hasClass( 'appointdash-step-order__item--fixed' ) ) {
				return;
			}
			var $next = $item.next( '.appointdash-step-order__item:not(.appointdash-step-order__item--fixed)' );
			if ( $next.length ) {
				$item.insertAfter( $next );
				abkSyncStepOrderInputs();
			}
		} );
		if ( $( '#appointdash-widget-preview' ).length ) {
			abkApplyPreviewColor( $( '#theme_color' ).val() );
			abkRenderStepPreview();
		}

		/**
		 * Searchable timezone pickers (admin settings / locations / customers).
		 */
		function initTimezonePickers( context ) {
			$( context || document ).find( '[data-appointdash-timezone-picker], [data-appointdash-searchable-picker]' ).each( function () {
				var $root = $( this );
				if ( $root.data( 'appointdash-tz-ready' ) ) {
					return;
				}
				$root.data( 'appointdash-tz-ready', true );

				var $search = $root.find( '.appointdash-timezone-picker__search' );
				var $select = $root.find( '.appointdash-timezone-picker__select' );
				var $list = $root.find( '.appointdash-timezone-picker__list' );
				var $toggle = $root.find( '.appointdash-timezone-picker__toggle' );
				if ( ! $search.length || ! $select.length || ! $list.length ) {
					return;
				}

				var options = [];
				$select.find( 'option' ).each( function () {
					options.push( {
						value: this.value,
						label: $( this ).attr( 'data-label' ) || $( this ).text()
					} );
				} );
				var isOpen = false;

				function selectedLabel() {
					var current = $select.val();
					var match = options.filter( function ( opt ) {
						return opt.value === current;
					} )[ 0 ];
					return match ? match.label : '';
				}

				function positionList() {
					var $control = $root.find( '.appointdash-timezone-picker__control' );
					if ( ! $control.length ) {
						return;
					}
					var rect = $control[ 0 ].getBoundingClientRect();
					var gap = 4;
					var maxHeight = Math.min( 320, Math.floor( window.innerHeight * 0.5 ) );
					var spaceBelow = window.innerHeight - rect.bottom - gap;
					var spaceAbove = rect.top - gap;
					var openUp = spaceBelow < 180 && spaceAbove > spaceBelow;
					var height = Math.max( 160, Math.min( maxHeight, openUp ? spaceAbove : spaceBelow ) );
					var top = openUp ? Math.max( 8, rect.top - gap - height ) : rect.bottom + gap;

					if ( ! $list.parent().is( 'body' ) ) {
						$list.appendTo( document.body );
					}

					$list.css( {
						position: 'fixed',
						top: top + 'px',
						left: Math.max( 8, rect.left ) + 'px',
						width: Math.max( rect.width, 260 ) + 'px',
						maxHeight: height + 'px',
						zIndex: 100000
					} );
				}

				function closeList() {
					isOpen = false;
					$root.removeClass( 'is-open' );
					$list.prop( 'hidden', true ).empty();
					$search.attr( 'aria-expanded', 'false' );
					$( window ).off( '.abkTimezonePicker' );
					if ( $list.parent().is( 'body' ) ) {
						$list.appendTo( $root );
					}
				}

				function openList( filterText, forceAll ) {
					var selected = selectedLabel();
					var q = forceAll ? '' : String( filterText || '' ).trim().toLowerCase();
					if ( q && q === String( selected ).trim().toLowerCase() ) {
						q = '';
					}

					var matches = options.filter( function ( opt ) {
						if ( ! q ) {
							return true;
						}
						return opt.label.toLowerCase().indexOf( q ) !== -1 || String( opt.value ).toLowerCase().indexOf( q ) !== -1;
					} ).slice( 0, 100 );

					$list.empty();
					if ( ! matches.length ) {
						$list.append( $( '<li/>', { class: 'appointdash-timezone-picker__empty', text: 'No results found.' } ) );
					} else {
						matches.forEach( function ( opt ) {
							var $item = $( '<li/>', {
								class: 'appointdash-timezone-picker__option' + ( opt.value === $select.val() ? ' is-active' : '' ),
								role: 'option',
								text: opt.label,
								'data-value': opt.value
							} );
							$item.on( 'mousedown', function ( e ) {
								e.preventDefault();
								$select.val( opt.value );
								$search.val( opt.label );
								closeList();
							} );
							$list.append( $item );
						} );
					}

					isOpen = true;
					$root.addClass( 'is-open' );
					$list.prop( 'hidden', false );
					$search.attr( 'aria-expanded', 'true' );
					positionList();

					$( window ).off( '.abkTimezonePicker' ).on( 'scroll.abkTimezonePicker resize.abkTimezonePicker', function () {
						if ( isOpen ) {
							positionList();
						}
					} );

					var $active = $list.find( '.appointdash-timezone-picker__option.is-active' ).first();
					if ( $active.length && $active[ 0 ].scrollIntoView ) {
						$active[ 0 ].scrollIntoView( { block: 'nearest' } );
					}
				}

				function openAndSelectText() {
					openList( '', true );
					$search.trigger( 'select' );
				}

				$search.on( 'focus click', function () {
					openAndSelectText();
				} );
				$search.on( 'input', function () {
					openList( $search.val(), false );
				} );
				$search.on( 'blur', function () {
					window.setTimeout( function () {
						$search.val( selectedLabel() );
						closeList();
					}, 120 );
				} );
				$search.on( 'keydown', function ( e ) {
					if ( e.key === 'Escape' ) {
						$search.val( selectedLabel() );
						closeList();
						$search.trigger( 'blur' );
					} else if ( e.key === 'ArrowDown' && ! isOpen ) {
						e.preventDefault();
						openAndSelectText();
					}
				} );

				$toggle.on( 'mousedown', function ( e ) {
					e.preventDefault();
					if ( isOpen ) {
						closeList();
					} else {
						$search.trigger( 'focus' );
						openAndSelectText();
					}
				} );
			} );
		}

		initTimezonePickers( document );

		/**
		 * Cascading location → staff → service selects.
		 * Expects a root element with data-appointdash-relations JSON and
		 * .appointdash-cascade-location / .appointdash-cascade-staff / .appointdash-cascade-service children.
		 */
		function parseRelations( $root ) {
			var raw = $root.attr( 'data-appointdash-relations' ) || '{}';
			try {
				return JSON.parse( raw );
			} catch ( err ) {
				return {
					location_staff: {},
					location_services: {},
					staff_services: {}
				};
			}
		}

		function optionValue( $opt ) {
			return String( $opt.val() || '' );
		}

		function isEmptyFilterValue( value ) {
			return value === '' || value === '0';
		}

		function intersectIds( a, b ) {
			if ( ! a ) {
				return b ? b.slice() : null;
			}
			if ( ! b ) {
				return a.slice();
			}
			var set = {};
			a.forEach( function ( id ) {
				set[ String( id ) ] = true;
			} );
			return b.filter( function ( id ) {
				return set[ String( id ) ];
			} );
		}

		function applyCascade( $root, options ) {
			options = options || {};
			var maps = parseRelations( $root );
			var $location = $root.find( '.appointdash-cascade-location' ).first();
			var $staff = $root.find( '.appointdash-cascade-staff' ).first();
			var $service = $root.find( '.appointdash-cascade-service' ).first();
			if ( ! $staff.length || ! $service.length ) {
				return;
			}

			if ( ! $staff.data( 'appointdash-cascade-ready' ) ) {
				$staff.data( 'appointdash-all-options', $staff.find( 'option' ).clone( true ) );
				$service.data( 'appointdash-all-options', $service.find( 'option' ).clone( true ) );
				$staff.data( 'appointdash-cascade-ready', true );
			}

			var locationId = $location.length ? String( $location.val() || '' ) : '';
			var staffId = String( $staff.val() || '' );
			var serviceId = String( $service.val() || '' );
			var clearStaff = !! options.clearStaff;
			var clearService = !! options.clearService;

			var allowedStaff = null;
			if ( ! isEmptyFilterValue( locationId ) && maps.location_staff ) {
				allowedStaff = ( maps.location_staff[ locationId ] || [] ).map( String );
			}

			var $staffAll = $staff.data( 'appointdash-all-options' );
			$staff.empty();
			$staffAll.each( function () {
				var $opt = $( this ).clone( true );
				var val = optionValue( $opt );
				if ( isEmptyFilterValue( val ) || ! allowedStaff || allowedStaff.indexOf( val ) !== -1 ) {
					$staff.append( $opt );
				}
			} );

			if ( clearStaff || ( ! isEmptyFilterValue( staffId ) && allowedStaff && allowedStaff.indexOf( staffId ) === -1 ) ) {
				staffId = optionValue( $staff.find( 'option' ).first() );
			}
			$staff.val( staffId );
			staffId = String( $staff.val() || '' );

			var allowedServices = null;
			if ( ! isEmptyFilterValue( locationId ) && maps.location_services ) {
				allowedServices = ( maps.location_services[ locationId ] || [] ).map( String );
			}
			if ( ! isEmptyFilterValue( staffId ) && maps.staff_services ) {
				var staffServices = ( maps.staff_services[ staffId ] || [] ).map( String );
				allowedServices = intersectIds( allowedServices, staffServices );
			}

			var $serviceAll = $service.data( 'appointdash-all-options' );
			$service.empty();
			$serviceAll.each( function () {
				var $opt = $( this ).clone( true );
				var val = optionValue( $opt );
				if ( isEmptyFilterValue( val ) || ! allowedServices || allowedServices.indexOf( val ) !== -1 ) {
					$service.append( $opt );
				}
			} );

			if ( clearService || ( ! isEmptyFilterValue( serviceId ) && allowedServices && allowedServices.indexOf( serviceId ) === -1 ) ) {
				serviceId = optionValue( $service.find( 'option' ).first() );
			}
			$service.val( serviceId );
		}

		function bindCascade( $root ) {
			if ( ! $root.length || $root.data( 'appointdash-cascade-bound' ) ) {
				return;
			}
			$root.data( 'appointdash-cascade-bound', true );
			applyCascade( $root );

			$root.on( 'change', '.appointdash-cascade-location', function () {
				applyCascade( $root, { clearStaff: true, clearService: true } );
			} );
			$root.on( 'change', '.appointdash-cascade-staff', function () {
				applyCascade( $root, { clearService: true } );
			} );
		}

		bindCascade( $( '#appointdash-cal-filters-modal' ) );
		bindCascade( $( '#appointdash-bookings-filters' ) );
		bindCascade( $( '#appointdash-booking-form' ) );

		// Admin booking form: load available time slots (same rules as the frontend widget).
		( function bindAdminBookingSlots() {
			var $form = $( '#appointdash-booking-form' );
			var $slots = $( '#appointdash-admin-slots' );
			var $time = $( '#booking_time' );
			if ( ! $form.length || ! $slots.length || ! $time.length ) {
				return;
			}

			var cfg = window.appointdashAdmin || {};
			var i18n = cfg.i18n || {};
			var requestId = 0;
			var timezone = String( $form.data( 'appointdash-timezone' ) || 'UTC' );
			var bookingId = parseInt( String( $form.data( 'appointdash-booking-id' ) || '0' ), 10 ) || 0;
			var isEdit = bookingId > 0;
			var preferredTime = String( $form.data( 'appointdash-initial-time' ) || $time.val() || '' ).slice( 0, 5 );
			var initialDate = String( $( '#booking_date' ).val() || '' );

			function setHint( message ) {
				$slots.html( '<p class="appointdash-help appointdash-admin-slots__hint"></p>' );
				$slots.find( 'p' ).text( message );
			}

			function slotTime24( slot ) {
				if ( slot && slot.time_24 ) {
					return String( slot.time_24 ).slice( 0, 5 );
				}
				return '';
			}

			function selectTime( time ) {
				preferredTime = time || '';
				$time.val( preferredTime );
				$slots.find( '.appointdash-admin-slot' ).each( function () {
					var $btn = $( this );
					$btn.toggleClass( 'is-selected', $btn.data( 'time' ) === preferredTime );
					$btn.attr( 'aria-pressed', $btn.data( 'time' ) === preferredTime ? 'true' : 'false' );
				} );
			}

			function ensureCurrentSlot( slots, date ) {
				var list = Array.isArray( slots ) ? slots.slice() : [];
				if ( ! isEdit || ! preferredTime ) {
					return list;
				}
				// Keep the booking's existing time selectable even if hours/rules changed.
				if ( initialDate && date && date !== initialDate ) {
					return list;
				}
				var exists = list.some( function ( slot ) {
					return slotTime24( slot ) === preferredTime;
				} );
				if ( ! exists ) {
					list.unshift( {
						time: preferredTime,
						time_24: preferredTime,
					} );
				}
				return list;
			}

			function renderSlots( slots ) {
				$slots.empty();
				if ( ! slots.length ) {
					setHint( i18n.noSlots || 'No available times for this date.' );
					if ( isEdit && preferredTime ) {
						$time.val( preferredTime );
					} else {
						$time.val( '' );
					}
					return;
				}

				var $grid = $( '<div class="appointdash-admin-slots__grid" role="listbox"></div>' );
				var hasPreferred = false;
				slots.forEach( function ( slot ) {
					var time24 = slotTime24( slot );
					if ( ! time24 ) {
						return;
					}
					if ( time24 === preferredTime ) {
						hasPreferred = true;
					}
					var $btn = $( '<button type="button" class="appointdash-admin-slot"></button>' );
					$btn.text( String( slot.time || time24 ) );
					$btn.attr( 'data-time', time24 );
					$btn.attr( 'aria-pressed', 'false' );
					$btn.on( 'click', function () {
						selectTime( time24 );
					} );
					$grid.append( $btn );
				} );
				$slots.append( $grid );

				if ( hasPreferred ) {
					selectTime( preferredTime );
				} else if ( slots.length === 1 ) {
					selectTime( slotTime24( slots[0] ) );
				} else if ( isEdit && preferredTime ) {
					// Preserve existing appointment time if admin hasn't chosen another.
					$time.val( preferredTime );
				} else {
					$time.val( '' );
					preferredTime = '';
				}
			}

			function loadSlots() {
				var serviceId = parseInt( String( $( '#service_id' ).val() || '0' ), 10 ) || 0;
				var staffId = parseInt( String( $( '#staff_id' ).val() || '0' ), 10 ) || 0;
				var locationId = parseInt( String( $( '#location_id' ).val() || '0' ), 10 ) || 0;
				var date = String( $( '#booking_date' ).val() || '' );

				if ( ! serviceId || ! staffId || ! date ) {
					setHint( i18n.selectStaffServiceDate || 'Select staff, service, and date to load available times.' );
					return;
				}

				if ( ! cfg.restUrl ) {
					setHint( i18n.slotsError || 'Could not load available times.' );
					return;
				}

				requestId += 1;
				var currentRequest = requestId;
				setHint( i18n.loadingTimes || 'Loading available times…' );

				var url = cfg.restUrl.replace( /\/$/, '' ) + '/availability' +
					'?service_id=' + encodeURIComponent( serviceId ) +
					'&staff_id=' + encodeURIComponent( staffId ) +
					'&date_from=' + encodeURIComponent( date ) +
					'&timezone=' + encodeURIComponent( timezone );
				if ( locationId > 0 ) {
					url += '&location_id=' + encodeURIComponent( locationId );
				}
				if ( isEdit ) {
					url += '&exclude_booking_id=' + encodeURIComponent( bookingId );
					// Past appointments must still show their slots when editing.
					url += '&allow_past=1';
				}

				$.ajax( {
					url: url,
					method: 'GET',
					beforeSend: function ( xhr ) {
						if ( cfg.restNonce ) {
							xhr.setRequestHeader( 'X-WP-Nonce', cfg.restNonce );
						}
					},
				} ).done( function ( response ) {
					if ( currentRequest !== requestId ) {
						return;
					}
					var slots = ( response && response.data && response.data.slots ) ? response.data.slots : ( response && response.slots ? response.slots : [] );
					renderSlots( ensureCurrentSlot( Array.isArray( slots ) ? slots : [], date ) );
				} ).fail( function () {
					if ( currentRequest !== requestId ) {
						return;
					}
					// Still keep the existing appointment time usable on edit if the request fails.
					renderSlots( ensureCurrentSlot( [], date ) );
					if ( ! isEdit || ! preferredTime ) {
						setHint( i18n.slotsError || 'Could not load available times.' );
					}
				} );
			}

			$form.on( 'change', '#staff_id, #service_id, #location_id, #booking_date', function () {
				if ( this.id !== 'booking_date' ) {
					preferredTime = '';
					$time.val( '' );
				}
				loadSlots();
			} );

			$form.on( 'submit', function ( e ) {
				if ( ! String( $time.val() || '' ) ) {
					e.preventDefault();
					setHint( i18n.noSlots || 'No available times for this date.' );
					$slots.get( 0 ).scrollIntoView( { behavior: 'smooth', block: 'center' } );
				}
			} );

			loadSlots();
		}() );

	} );
}( jQuery ) );
