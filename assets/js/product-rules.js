/**
 * Per-product shipping rules table on the product edit screen (products and variations).
 *
 * @package Shipeach
 */
/* global jQuery */
( function ( $ ) {
	'use strict';

	var config = window.shipeachRules || { states: {}, rowTemplate: '', i18n: {} };

	// Give every field in a table the name base[row][field], rows numbered in table order.
	function renumber( $box ) {
		var base = $box.data( 'name' );
		$box.find( 'tbody tr' ).each( function ( row ) {
			$( this ).find( '[data-field]' ).each( function () {
				this.name = base + '[' + row + '][' + $( this ).data( 'field' ) + ']';
			} );
		} );
	}

	// Renumber, then tell WooCommerce the variation changed so "Save changes" picks it up.
	function changed( $box ) {
		renumber( $box );
		$box.find( '.shipeach-toggle' ).trigger( 'change' );
	}

	// A state select for countries WooCommerce lists states for, a code field otherwise.
	function stateField( country ) {
		var states = config.states[ country ];
		var $field;
		if ( states && ! $.isEmptyObject( states ) ) {
			$field = $( '<select></select>' ).append( $( '<option></option>' ).val( '' ).text( config.i18n.anyState ) );
			$.each( states, function ( code, name ) {
				$field.append( $( '<option></option>' ).val( code ).text( name ) );
			} );
		} else {
			$field = $( '<input type="text" />' )
				.attr( 'placeholder', config.i18n.any )
				.prop( 'disabled', ! country );
		}
		return $field
			.addClass( 'shipeach-state' )
			.attr( { 'data-field': 'state', 'aria-label': config.i18n.state } );
	}

	$( document.body )
		.on( 'change', '.shipeach-toggle', function () {
			$( this )
				.closest( '.shipeach-rules' )
				.find( '.shipeach-rules-wrap' )
				.toggleClass( 'shipeach-hidden', ! this.checked );
		} )
		.on( 'click', '.shipeach-add-row', function ( event ) {
			var $box = $( this ).closest( '.shipeach-rules' );
			var $row = $( $.parseHTML( String( config.rowTemplate || '' ).trim() ) );
			event.preventDefault();
			if ( ! $row.length ) {
				return;
			}
			$box.find( 'tbody' ).append( $row );
			changed( $box );
			$row.find( 'select' ).first().trigger( 'focus' );
		} )
		.on( 'click', '.shipeach-remove-row', function ( event ) {
			var $box = $( this ).closest( '.shipeach-rules' );
			event.preventDefault();
			$( this ).closest( 'tr' ).remove();
			changed( $box );
			$box.find( '.shipeach-add-row' ).trigger( 'focus' );
		} )
		.on( 'change', '.shipeach-country', function () {
			var $box = $( this ).closest( '.shipeach-rules' );
			$( this ).closest( 'tr' ).find( '.shipeach-state' ).replaceWith( stateField( this.value ) );
			renumber( $box );
		} );
}( jQuery ) );
