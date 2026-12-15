/* global jQuery, DSS_Admin */
( function ( $ ) {
	'use strict';

	if ( typeof DSS_Admin === 'undefined' ) {
		return;
	}

	var $status = null;

	function setStatus( state, message ) {
		if ( ! $status || ! $status.length ) {
			return;
		}

		$status
			.removeClass( 'dss-status--busy dss-status--success dss-status--error' )
			.addClass( 'dss-status--' + state )
			.text( message );
	}

	/**
	 * اجرای یک همگام‌سازی.
	 */
	function runSync( $button ) {
		var mode      = $button.data( 'mode' );
		var productId = $button.data( 'product' );
		var $all      = $( '.dss-btn' );

		if ( 'create' !== mode && DSS_Admin.i18n.confirmSync ) {
			if ( ! window.confirm( DSS_Admin.i18n.confirmSync ) ) {
				return;
			}
		}

		$all.addClass( 'is-busy' );
		setStatus( 'busy', DSS_Admin.i18n.working );

		$.post( DSS_Admin.ajaxUrl, {
			action: 'dss_sync',
			mode: mode,
			product_id: productId,
			nonce: DSS_Admin.nonce
		} )
			.done( function ( response ) {
				if ( response && response.success ) {
					setStatus( 'success', '✓ ' + response.data );

					// پس از ایجاد موفق، دکمه‌ی ایجاد دیگر معنا ندارد.
					if ( 'create' === mode ) {
						$( '.dss-btn--create' ).remove();
					}

					// مثل ربات تلگرام: بعد از همگام سازی با قیمت، قیمت سایت دوم را بپرس
					if ( 'full' === mode || 'create' === mode ) {
						openPeer( productId );
					}
				} else {
					setStatus( 'error', '✗ ' + ( response && response.data ? response.data : 'خطای نامشخص' ) );
				}
			} )
			.fail( function () {
				setStatus( 'error', '✗ ' + DSS_Admin.i18n.networkError );
			} )
			.always( function () {
				$all.removeClass( 'is-busy' );
			} );
	}


	/* ---------------- قیمت سایت دوم ---------------- */

	var peerProduct = 0;

	function faNumber( n ) {
		return Number( n ).toLocaleString( 'fa-IR' );
	}

	function money( n ) {
		return faNumber( n ) + ' ' + ( DSS_Admin.peer.currency || '' );
	}

	// همان گرد کردن ربات: اول عدد صحیح، بعد به بالا تا ۵۰ هزار
	function suggest( base, percent ) {
		var b = parseFloat( base );
		if ( ! b ) {
			return '';
		}
		var v = b * ( 1 + ( parseFloat( percent ) || 0 ) / 100 );
		if ( v <= 0 ) {
			return '';
		}
		v = Math.round( v );
		return String( v >= 50000 ? Math.ceil( v / 50000 ) * 50000 : v );
	}

	// رقم فارسی و جداکننده را پیش از حساب کنار بگذار
	function toLatin( value ) {
		return String( value || '' )
			.replace( /[۰-۹]/g, function ( d ) { return String( d.charCodeAt( 0 ) - 1776 ); } )
			.replace( /[٠-٩]/g, function ( d ) { return String( d.charCodeAt( 0 ) - 1632 ); } )
			.replace( /[,،٬\s]/g, '' );
	}

	function rowHint( $row ) {
		var base  = $row.data( 'base' );
		var value = parseFloat( toLatin( $row.find( '.dss-peer-val' ).val() ) );
		var text  = 'سایت اول: ' + ( base ? money( base ) : 'بدون قیمت' );

		if ( value && base ) {
			var diff = value - parseFloat( base );
			text += ' ← ' + money( value ) + ' (' + ( diff >= 0 ? '+' : '−' ) + faNumber( Math.abs( diff ) ) + ')';
		}

		$row.find( '.dss-peer-hint' ).text( text );
	}

	function peerStatus( state, message ) {
		$( '#dss-peer .dss-peer-status' )
			.removeClass( 'dss-status--busy dss-status--success dss-status--error' )
			.addClass( 'dss-status--' + state )
			.text( message );
	}

	function renderPeer( data ) {
		var $box = $( '#dss-peer' ).empty();

		$box.append( $( '<div class="dss-peer-title">' ).text( 'قیمت سایت دوم («' + DSS_Admin.peer.target + '»)' ) );

		if ( ! data.rows.length ) {
			$box.append( $( '<p class="dss-hint">' ).text( 'هیچ قلمی SKU ندارد؛ سایت دوم قیمت را با SKU پیدا می کند.' ) );
			return;
		}

		var $pct = $( '<input type="number" step="0.1" class="dss-peer-pct small-text">' ).val( data.percent );
		$box.append( $( '<label class="dss-peer-pct-row">' ).append( 'درصد نسبت به سایت اول: ', $pct, ' ٪' ) );

		var $list = $( '<div class="dss-peer-list">' );

		$.each( data.rows, function ( i, row ) {
			var $input = $( '<input type="text" inputmode="numeric" class="dss-peer-val" dir="ltr">' )
				.attr( 'name', 'dss_peer[' + row.id + ']' )
				.val( row.current !== '' ? row.current : row.suggest );

			// قیمت جدایی که از قبل دارد را با تغییر درصد عوض نکن
			if ( row.current !== '' ) {
				$input.data( 'touched', true );
			}

			var $row = $( '<div class="dss-peer-row">' )
				.attr( 'data-id', row.id )
				.attr( 'data-base', row.base )
				.append( $( '<div class="dss-peer-name">' ).text( row.name + ( data.rows.length > 1 ? ' · ' + row.sku : '' ) ) )
				.append( $input )
				.append( '<div class="dss-peer-hint"></div>' );

			$list.append( $row );
			rowHint( $row );
		} );

		$box.append( $list );

		if ( data.no_sku ) {
			$box.append( $( '<p class="dss-hint">' ).text( faNumber( data.no_sku ) + ' قلم SKU ندارد و کنار ماند.' ) );
		}

		$box.append(
			$( '<div class="dss-peer-actions">' ).append(
				'<button type="button" class="button button-primary dss-peer-save">ثبت در سایت دوم</button>',
				'<button type="button" class="button dss-peer-skip">همان قیمت سایت اول بماند</button>'
			),
			'<p class="dss-hint">خانه خالی یعنی قیمت آن قلم دست نخورد.</p>',
			'<div class="dss-status dss-peer-status" aria-live="polite"></div>'
		);
	}

	function openPeer( productId ) {
		if ( ! DSS_Admin.peer ) {
			return;
		}

		peerProduct = productId;
		$( '.dss-peer-open' ).prop( 'hidden', false );

		var $box = $( '#dss-peer' ).prop( 'hidden', false ).empty()
			.append( $( '<div class="dss-status dss-status--busy">' ).text( DSS_Admin.i18n.working ) );

		$.post( DSS_Admin.ajaxUrl, {
			action: 'dss_peer_rows',
			product_id: productId,
			nonce: DSS_Admin.nonce
		} )
			.done( function ( response ) {
				if ( response && response.success ) {
					renderPeer( response.data );
				} else {
					$box.empty().append( $( '<div class="dss-status dss-status--error">' ).text( '✗ ' + ( response && response.data ? response.data : 'خطای نامشخص' ) ) );
				}
			} )
			.fail( function () {
				$box.empty().append( $( '<div class="dss-status dss-status--error">' ).text( '✗ ' + DSS_Admin.i18n.networkError ) );
			} );
	}

	function savePeer() {
		var prices = {};

		$( '#dss-peer .dss-peer-row' ).each( function () {
			prices[ $( this ).data( 'id' ) ] = toLatin( $( this ).find( '.dss-peer-val' ).val() );
		} );

		var $buttons = $( '#dss-peer button' ).prop( 'disabled', true );
		peerStatus( 'busy', DSS_Admin.i18n.working );

		$.post( DSS_Admin.ajaxUrl, {
			action: 'dss_peer_save',
			product_id: peerProduct,
			prices: prices,
			nonce: DSS_Admin.nonce
		} )
			.done( function ( response ) {
				if ( response && response.success ) {
					peerStatus( response.data.ok ? 'success' : 'error', ( response.data.ok ? '✓ ' : '⚠ ' ) + response.data.message );
				} else {
					peerStatus( 'error', '✗ ' + ( response && response.data ? response.data : 'خطای نامشخص' ) );
				}
			} )
			.fail( function () {
				peerStatus( 'error', '✗ ' + DSS_Admin.i18n.networkError );
			} )
			.always( function () {
				$buttons.prop( 'disabled', false );
			} );
	}

	$( function () {
		$status = $( '#dss-status' );

		$( document ).on( 'click', '.dss-peer-open', function ( event ) {
			event.preventDefault();
			openPeer( $( this ).data( 'product' ) );
		} );

		$( document ).on( 'click', '.dss-peer-save', function ( event ) {
			event.preventDefault();
			savePeer();
		} );

		$( document ).on( 'click', '.dss-peer-skip', function ( event ) {
			event.preventDefault();
			$( '#dss-peer' ).prop( 'hidden', true ).empty();
		} );

		$( document ).on( 'input', '#dss-peer .dss-peer-val', function () {
			$( this ).data( 'touched', true );
			rowHint( $( this ).closest( '.dss-peer-row' ) );
		} );

		$( document ).on( 'input', '#dss-peer .dss-peer-pct', function () {
			var percent = toLatin( $( this ).val() );

			$( '#dss-peer .dss-peer-row' ).each( function () {
				var $input = $( this ).find( '.dss-peer-val' );
				if ( ! $input.data( 'touched' ) ) {
					$input.val( suggest( $( this ).data( 'base' ), percent ) );
				}
				rowHint( $( this ) );
			} );
		} );

		// Enter در خانه قیمت فرم محصول را نفرستد
		$( document ).on( 'keydown', '#dss-peer input', function ( event ) {
			if ( 13 === event.which ) {
				event.preventDefault();
				savePeer();
			}
		} );

		$( document ).on( 'click', '.dss-btn', function ( event ) {
			event.preventDefault();
			runSync( $( this ) );
		} );

		$( document ).on( 'click', '#dss-ping', function ( event ) {
			event.preventDefault();

			var $button = $( this );
			var $result = $( '#dss-ping-result' );

			$button.prop( 'disabled', true );
			$result.removeClass( 'dss-good dss-bad' ).text( DSS_Admin.i18n.working );

			$.post( DSS_Admin.ajaxUrl, {
				action: 'dss_ping',
				nonce: DSS_Admin.nonce
			} )
				.done( function ( response ) {
					if ( response && response.success ) {
						$result.addClass( 'dss-good' ).text( '✓ ' + response.data );
					} else {
						$result.addClass( 'dss-bad' ).text( '✗ ' + ( response && response.data ? response.data : 'خطای نامشخص' ) );
					}
				} )
				.fail( function () {
					$result.addClass( 'dss-bad' ).text( '✗ ' + DSS_Admin.i18n.networkError );
				} )
				.always( function () {
					$button.prop( 'disabled', false );
				} );
		} );
	} );
}( jQuery ) );
