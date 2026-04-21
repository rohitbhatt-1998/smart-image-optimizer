/**
 * Smart Image Optimizer - Admin JavaScript
 *
 * Handles all AJAX interactions and UI logic.
 *
 * @package ImageOptimizerPro
 */

/* global SIO, jQuery */
( function ( $, sioConfig ) {
	'use strict';

	// -----------------------------------------------------------------------
	// State
	// -----------------------------------------------------------------------
	var state = {
		currentPage:    1,
		totalPages:     1,
		totalImages:    0,
		statusFilter:   '',
		bulkRunning:    false,
		bulkStop:       false,
		bulkProcessed:  0,
		bulkTotal:      0,
		bulkSuccess:    0,
		bulkFailed:     0,
	};

	// -----------------------------------------------------------------------
	// Init
	// -----------------------------------------------------------------------
	$( function () {
		initTabs();
		initImagesTab();
		initBulkTab();
		initSettingsTab();
	} );

	// -----------------------------------------------------------------------
	// Tabs
	// -----------------------------------------------------------------------
	function initTabs() {
		$( '.iop-tab' ).on( 'click', function () {
			var tab = $( this ).data( 'tab' );
			activateTab( tab );
		} );

		// Link from notice.
		$( document ).on( 'click', '.iop-tab-link', function ( e ) {
			e.preventDefault();
			var tab = $( this ).data( 'tab' );
			activateTab( tab );
		} );
	}

	function activateTab( tab ) {
		$( '.iop-tab' ).removeClass( 'iop-tab--active' ).attr( 'aria-selected', 'false' );
		$( '.iop-tab[data-tab="' + tab + '"]' ).addClass( 'iop-tab--active' ).attr( 'aria-selected', 'true' );
		$( '.iop-tab-content' ).removeClass( 'iop-tab-content--active' );
		$( '#tab-' + tab ).addClass( 'iop-tab-content--active' );
	}

	// -----------------------------------------------------------------------
	// Images Tab
	// -----------------------------------------------------------------------
	function initImagesTab() {
		loadImages( 1 );

		// Filter.
		$( '#iop-filter-btn' ).on( 'click', function () {
			state.statusFilter = $( '#iop-status-filter' ).val();
			loadImages( 1 );
		} );

		// Delegate action buttons.
		$( '#iop-images-tbody' ).on( 'click', '.iop-btn-optimize, .iop-btn-reoptimize', function () {
			var id = $( this ).data( 'id' );
			optimizeImage( id, $( this ).closest( 'tr' ) );
		} );

		$( '#iop-images-tbody' ).on( 'click', '.iop-btn-alt', function () {
			var id         = $( this ).data( 'id' );
			var currentAlt = $( this ).data( 'current-alt' );
			promptAltUpdate( id, currentAlt );
		} );

		$( '#iop-images-tbody' ).on( 'click', '.iop-btn-rename', function () {
			var id          = $( this ).data( 'id' );
			var currentName = $( this ).data( 'current-name' );
			promptRename( id, currentName );
		} );

		$( '#iop-images-tbody' ).on( 'click', '.iop-btn-restore', function () {
			var id = $( this ).data( 'id' );
			if ( confirm( sioConfig.i18n.confirm_restore ) ) {
				restoreImage( id, $( this ).closest( 'tr' ) );
			}
		} );
	}

	function loadImages( page ) {
		state.currentPage = page || 1;

		var $tbody = $( '#iop-images-tbody' );
		$tbody.html(
			'<tr><td colspan="8" class="iop-loading"><span class="spinner is-active"></span> ' +
			esc( sioConfig.i18n.loading ) + '</td></tr>'
		);

		ajax( 'sio_get_images', {
			paged:         state.currentPage,
			per_page:      20,
			status_filter: state.statusFilter,
		}, function ( res ) {
			if ( res.success ) {
				state.totalPages  = res.data.total_pages;
				state.totalImages = res.data.total;

				if ( res.data.html ) {
					$tbody.html( res.data.html );
				} else {
					$tbody.html(
						'<tr><td colspan="8" style="text-align:center;padding:40px;color:#646970;">' +
						esc( sioConfig.i18n.no_images ) + '</td></tr>'
					);
				}

				$( '#iop-images-count' ).text(
					res.data.total + ' ' + ( res.data.total === 1 ? 'image' : 'images' )
				);

				renderPagination( state.currentPage, state.totalPages );
			}
		} );
	}

	function renderPagination( current, total ) {
		var $pager = $( '#iop-pagination' ).empty();

		if ( total <= 1 ) return;

		$pager.append(
			'<span class="iop-pagination-info">Page ' + current + ' of ' + total + '</span>'
		);

		if ( current > 1 ) {
			$pager.append( $( '<button class="button">← Prev</button>' ).on( 'click', function () {
				loadImages( current - 1 );
			} ) );
		}

		if ( current < total ) {
			$pager.append( $( '<button class="button">Next →</button>' ).on( 'click', function () {
				loadImages( current + 1 );
			} ) );
		}
	}

	// -----------------------------------------------------------------------
	// Optimize single image
	// -----------------------------------------------------------------------
	function optimizeImage( id, $row ) {
		setRowLoading( $row, sioConfig.i18n.optimizing );

		ajax( 'sio_optimize_image', { attachment_id: id }, function ( res ) {
			clearRowLoading( $row );

			if ( res.success ) {
				if ( res.data.html ) {
					var $newRow = $( res.data.html );
					$row.replaceWith( $newRow );
					$newRow.addClass( 'iop-row--highlight' );
					setTimeout( function () { $newRow.removeClass( 'iop-row--highlight' ); }, 2000 );
				}
				showInlineMessage( id, res.data.message, 'success' );
				refreshStats();
			} else {
				showInlineMessage( id, res.data.message, 'error' );
			}
		} );
	}

	// -----------------------------------------------------------------------
	// Restore image
	// -----------------------------------------------------------------------
	function restoreImage( id, $row ) {
		setRowLoading( $row, sioConfig.i18n.restoring );

		ajax( 'sio_restore_image', { attachment_id: id }, function ( res ) {
			clearRowLoading( $row );

			if ( res.success ) {
				if ( res.data.html ) {
					$row.replaceWith( $( res.data.html ) );
				}
				refreshStats();
			} else {
				showInlineMessage( id, res.data.message, 'error' );
			}
		} );
	}

	// -----------------------------------------------------------------------
	// ALT tag prompt & update
	// -----------------------------------------------------------------------
	function promptAltUpdate( id, currentAlt ) {
		var newAlt = prompt( sioConfig.i18n.enter_alt, currentAlt || '' );
		if ( null === newAlt ) return; // Cancelled.

		ajax( 'sio_update_alt', { attachment_id: id, alt_text: newAlt }, function ( res ) {
			if ( res.success ) {
				var $cell = $( '#iop-row-' + id + ' .iop-alt-display' );
				if ( res.data.alt ) {
					$cell.html( '<span class="iop-alt-text" title="' + esc( res.data.alt ) + '">' + esc( res.data.alt.substring( 0, 40 ) ) + '</span>' );
				} else {
					$cell.html( '<span class="iop-alt-missing"><span class="dashicons dashicons-warning"></span> Missing</span>' );
				}
				$( '#iop-row-' + id + ' .iop-btn-alt' ).data( 'current-alt', res.data.alt );
				refreshStats();
			}
		} );
	}

	// -----------------------------------------------------------------------
	// Rename prompt & action
	// -----------------------------------------------------------------------
	function promptRename( id, currentName ) {
		var newName = prompt( sioConfig.i18n.enter_filename, currentName || '' );
		if ( null === newName ) return;

		ajax( 'sio_rename_file', { attachment_id: id, new_name: newName }, function ( res ) {
			if ( res.success ) {
				if ( res.data.html ) {
					var $row = $( '#iop-row-' + id );
					$row.replaceWith( $( res.data.html ) );
				}
			} else {
				alert( res.data.message );
			}
		} );
	}

	// -----------------------------------------------------------------------
	// Bulk Tab
	// -----------------------------------------------------------------------
	function initBulkTab() {

		// Bulk optimize.
		$( '#iop-bulk-optimize-btn' ).on( 'click', function () {
			if ( ! confirm( sioConfig.i18n.confirm_bulk ) ) return;
			startBulkOptimize();
		} );

		// Stop bulk.
		$( '#iop-bulk-stop-btn' ).on( 'click', function () {
			state.bulkStop = true;
			$( this ).prop( 'disabled', true ).text( 'Stopping…' );
		} );

		// Bulk ALT.
		$( '#iop-bulk-alt-btn' ).on( 'click', function () {
			if ( ! confirm( sioConfig.i18n.confirm_bulk_alt ) ) return;
			runBulkAlt();
		} );
	}

	function startBulkOptimize() {
		state.bulkRunning   = true;
		state.bulkStop      = false;
		state.bulkProcessed = 0;
		state.bulkSuccess   = 0;
		state.bulkFailed    = 0;

		$( '#iop-bulk-optimize-btn' ).prop( 'disabled', true );
		$( '#iop-bulk-stop-btn' ).show().prop( 'disabled', false ).text( 'Stop' );
		$( '#iop-bulk-progress' ).show();
		updateBulkProgress( 0, 0 );

		// Get IDs first.
		ajax( 'sio_bulk_optimize', { mode: 'get_ids' }, function ( res ) {
			if ( ! res.success || ! res.data.ids || ! res.data.ids.length ) {
				finishBulk( 0 );
				return;
			}

			state.bulkTotal = res.data.ids.length;
			updateBulkProgress( 0, state.bulkTotal );
			processBulkQueue( res.data.ids, 0 );
		} );
	}

	function processBulkQueue( ids, index ) {
		if ( state.bulkStop || index >= ids.length ) {
			finishBulk( state.bulkSuccess );
			return;
		}

		var id = ids[ index ];

		ajax( 'sio_bulk_optimize', {
			mode:          'optimize_one',
			attachment_id: id,
		}, function ( res ) {
			state.bulkProcessed++;
			if ( res.success ) {
				state.bulkSuccess++;
			} else {
				state.bulkFailed++;
			}

			updateBulkProgress( state.bulkProcessed, state.bulkTotal );

			// Process next with a small delay to avoid overloading server.
			setTimeout( function () {
				processBulkQueue( ids, index + 1 );
			}, 200 );
		} );
	}

	function updateBulkProgress( done, total ) {
		var pct = total > 0 ? Math.round( ( done / total ) * 100 ) : 0;
		$( '#iop-progress-bar' ).css( 'width', pct + '%' );
		$( '#iop-progress-text' ).text(
			total > 0
				? 'Optimizing ' + done + ' of ' + total + ' images (' + pct + '%)'
				: 'Preparing…'
		);
		$( '#iop-progress-stats' ).text(
			done > 0
				? 'Success: ' + state.bulkSuccess + ' | Failed: ' + state.bulkFailed
				: ''
		);
	}

	function finishBulk( optimized ) {
		state.bulkRunning = false;

		$( '#iop-bulk-optimize-btn' ).prop( 'disabled', false );
		$( '#iop-bulk-stop-btn' ).hide();
		$( '#iop-progress-bar' ).css( 'width', '100%' );
		$( '#iop-progress-text' ).html(
			'<strong style="color:#00a32a">✓ Complete!</strong> ' + optimized + ' images optimized.'
		);

		refreshStats();

		// Reload image list.
		if ( $( '#tab-images' ).hasClass( 'iop-tab-content--active' ) ) {
			loadImages( 1 );
		}
	}

	function runBulkAlt() {
		var $btn       = $( '#iop-bulk-alt-btn' ).prop( 'disabled', true ).text( 'Processing…' );
		var overwrite  = $( '#iop-alt-overwrite' ).is( ':checked' ) ? 1 : 0;
		var $result    = $( '#iop-bulk-alt-result' );

		ajax( 'sio_bulk_alt', { overwrite: overwrite }, function ( res ) {
			$btn.prop( 'disabled', false ).html(
				'<span class="dashicons dashicons-tag"></span> Generate ALT Tags'
			);

			var cls = res.success ? 'iop-notice--success' : 'iop-notice--error';
			$result.attr( 'class', 'iop-notice ' + cls )
				.text( res.success ? res.data.message : res.data.message )
				.show();

			refreshStats();
		} );
	}

	// -----------------------------------------------------------------------
	// Settings Tab
	// -----------------------------------------------------------------------
	function initSettingsTab() {

		// ── Validate API key ─────────────────────────────────────────────────
		// Validation is the ONLY action that touches the API key.
		// On success: key is saved server-side automatically, and BOTH the
		// inline status message AND the API Usage card are synced to the same
		// live count returned by Tinify — no mismatch possible.
		$( '#iop-validate-btn' ).on( 'click', function () {
			var key     = $( '#iop-api-key' ).val().trim();
			var $btn    = $( this );
			var $status = $( '#iop-api-status' );

			if ( ! key || key.indexOf( '*' ) !== -1 ) {
				$status
					.text( sioConfig.i18n.enter_new_key )
					.attr( 'class', 'iop-api-status error' );
				return;
			}

			$btn.prop( 'disabled', true ).text( sioConfig.i18n.validating );
			$status.text( '' ).attr( 'class', 'iop-api-status' );

			ajax( 'sio_validate_api_key', { api_key: key }, function ( res ) {
				$btn.prop( 'disabled', false ).text( sioConfig.i18n.validate_key );

				if ( res.success ) {
					var count = res.data.compressions_this_month || 0;

					// ── Inline status message ──────────────────────────────
					$status
						.text( res.data.message + ' (' + count + '/500 ' + sioConfig.i18n.used_this_month + ')' )
						.attr( 'class', 'iop-api-status success' );

					// ── Sync API Usage card to the SAME live count ─────────
					syncUsageCard( count );

					// Show "Active" badge, clear the key input (replace with placeholder)
					$( '#iop-api-key' ).val( '' ).attr( 'placeholder', sioConfig.i18n.key_saved_placeholder );
					$( '#iop-api-key-status-row' ).show();

				} else {
					$status
						.text( res.data.message )
						.attr( 'class', 'iop-api-status error' );
				}
			} );
		} );

		// ── Save settings (toggles only — completely independent of API key) ──
		// Users should NEVER need to re-enter or re-validate the API key
		// just to toggle Auto-Optimize or WebP Conversion.
		$( '#iop-save-settings-btn' ).on( 'click', function () {
			var auto        = $( '#iop-auto-optimize' ).is( ':checked' ) ? 1 : 0;
			var webp        = $( '#iop-convert-webp' ).is( ':checked' ) ? 1 : 0;
			var $btn        = $( this );
			var $saveStatus = $( '#iop-save-status' );

			// Optionally pass the key field value only if the user typed a NEW key
			// (not the masked placeholder). If empty/masked, just send toggles.
			var keyVal = $( '#iop-api-key' ).val().trim();
			var payload = {
				auto_optimize: auto,
				convert_webp:  webp,
			};
			if ( keyVal && keyVal.indexOf( '*' ) === -1 ) {
				payload.api_key = keyVal;
			}

			$btn.prop( 'disabled', true ).text( sioConfig.i18n.saving );
			$saveStatus.text( '' );

			ajax( 'sio_save_api_key', payload, function ( res ) {
				$btn.prop( 'disabled', false ).text( sioConfig.i18n.save_settings );

				if ( res.success ) {
					$saveStatus
						.text( res.data.message )
						.attr( 'class', 'iop-save-status success' );
					setTimeout( function () { $saveStatus.text( '' ); }, 3000 );

					// Refresh the stats bar so WebP note updates instantly.
					refreshStats();
				} else {
					$saveStatus
						.text( res.data.message )
						.attr( 'class', 'iop-save-status error' );
				}
			} );
		} );
	}

	// -----------------------------------------------------------------------
	// Sync the API Usage card (right panel + stats bar) to a given count.
	// Called after validation AND after every optimization so both sources
	// always agree.
	// -----------------------------------------------------------------------
	function syncUsageCard( count ) {
		var pct  = Math.min( 100, Math.round( ( count / 500 ) * 100 ) );

		// Stats bar card.
		$( '#stat-compressions' ).text( count + '/500' );
		var $statCard = $( '#stat-compressions' ).closest( '.iop-stat-card' );
		$statCard.removeClass( 'iop-stat-warning iop-stat-danger' );
		if ( count >= 490 ) { $statCard.addClass( 'iop-stat-danger' ); }
		else if ( count >= 400 ) { $statCard.addClass( 'iop-stat-warning' ); }

		// Settings tab usage card.
		$( '#iop-usage-bar' ).css( 'width', pct + '%' )
			.removeClass( 'iop-usage-bar--warning iop-usage-bar--danger' );
		if ( pct >= 90 ) { $( '#iop-usage-bar' ).addClass( 'iop-usage-bar--danger' ); }
		else if ( pct >= 70 ) { $( '#iop-usage-bar' ).addClass( 'iop-usage-bar--warning' ); }

		$( '#iop-usage-count' ).text( count + ' of 500 ' + sioConfig.i18n.free_compressions_used );
	}

	// -----------------------------------------------------------------------
	// Stats refresh
	// -----------------------------------------------------------------------
	function refreshStats() {
		ajax( 'sio_get_stats', {}, function ( res ) {
			if ( ! res.success ) return;

			$( '#stat-optimized' ).text( res.data.total_optimized );
			$( '#stat-savings' ).text( res.data.total_savings );
			$( '#stat-avg-savings' ).text( res.data.avg_savings + '%' );
			$( '#stat-missing-alts' ).text( res.data.missing_alts );

			// Single source of truth: syncUsageCard updates BOTH the stats bar
			// card AND the settings tab usage meter at the same time.
			syncUsageCard( res.data.compressions_used );

			// WebP note visibility.
			if ( res.data.webp_enabled ) {
				$( '.iop-stat-note' ).show();
			} else {
				$( '.iop-stat-note' ).hide();
			}
		} );
	}

	// -----------------------------------------------------------------------
	// Row helpers
	// -----------------------------------------------------------------------
	function setRowLoading( $row, message ) {
		$row.find( '.iop-actions' ).hide();
		$row.find( '.iop-row-status' )
			.find( '.iop-row-message' ).text( message ).end()
			.show();
	}

	function clearRowLoading( $row ) {
		$row.find( '.iop-row-status' ).hide();
		$row.find( '.iop-actions' ).show();
	}

	function showInlineMessage( id, message, type ) {
		var $row = $( '#iop-row-' + id );
		var color = 'success' === type ? '#00a32a' : '#d63638';
		$row.find( '.iop-row-message' )
			.text( message )
			.css( 'color', color );
		$row.find( '.iop-row-status .spinner' ).hide();
		$row.find( '.iop-row-status' ).show();

		setTimeout( function () {
			$row.find( '.iop-row-status' ).hide();
			$row.find( '.iop-actions' ).show();
		}, 3000 );
	}

	// -----------------------------------------------------------------------
	// Utilities
	// -----------------------------------------------------------------------
	function ajax( action, data, callback ) {
		$.post( sioConfig.ajaxUrl, $.extend( {}, data, {
			action: action,
			nonce:  sioConfig.nonce,
		} ), function ( res ) {
			if ( typeof callback === 'function' ) {
				callback( res );
			}
		} ).fail( function () {
			if ( typeof callback === 'function' ) {
				callback( { success: false, data: { message: sioConfig.i18n.error_generic } } );
			}
		} );
	}

	function esc( str ) {
		return $( '<div>' ).text( str || '' ).html();
	}

}( jQuery, SIO ) );
