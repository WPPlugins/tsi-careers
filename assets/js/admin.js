( function ( $ ) {
	'use strict';

	var t = window.tsicarAdmin || {};

	$( function () {
		// Colour pickers (settings page).
		if ( $.fn.wpColorPicker ) {
			$( '.tsicar-color' ).wpColorPicker();
		}

		// Confirm single deletes.
		$( document ).on( 'click', '[data-tsicar-confirm]', function ( e ) {
			if ( ! window.confirm( t.confirmDelete ) ) {
				e.preventDefault();
			}
		} );

		// Confirm bulk deletes.
		$( '.tsicar-applications' ).on( 'click', '#doaction, #doaction2', function ( e ) {
			var action = $( this ).siblings( 'select' ).val();
			if ( 'delete' === action && ! window.confirm( t.confirmBulk ) ) {
				e.preventDefault();
			}
		} );

		// Logo picker (settings page).
		var $select = $( '#tsicar-logo-select' );
		if ( ! $select.length || ! window.wp || ! window.wp.media ) {
			return;
		}

		var $remove = $( '#tsicar-logo-remove' );
		var $field = $( '#tsicar-logo-id' );
		var $preview = $( '#tsicar-logo-preview' );
		var frame;

		$select.on( 'click', function ( e ) {
			e.preventDefault();
			if ( frame ) {
				frame.open();
				return;
			}
			frame = window.wp.media( {
				title: t.frameTitle,
				button: { text: t.frameButton },
				multiple: false,
				library: { type: 'image' }
			} );
			frame.on( 'select', function () {
				var attachment = frame.state().get( 'selection' ).first().toJSON();
				var url = attachment.sizes && attachment.sizes.medium ? attachment.sizes.medium.url : attachment.url;
				$field.val( attachment.id );
				$preview.empty().append( $( '<img>' ).attr( { src: url, alt: '' } ) );
				$select.text( t.changeLogo );
				$remove.show();
			} );
			frame.open();
		} );

		$remove.on( 'click', function ( e ) {
			e.preventDefault();
			$field.val( '0' );
			$preview.empty();
			$select.text( t.selectLogo );
			$remove.hide();
		} );
	} );
}( jQuery ) );
