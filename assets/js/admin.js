/* AiTech Product Badges – badge editor (vanilla JS + wp-color-picker). */
( function () {
	'use strict';
	var data = window.aitpbData || { types: {}, ops: {}, i18n: {} };
	var t = data.i18n;
	var field = document.getElementById( 'aitpb-rules-json' );
	var ui = document.getElementById( 'aitpb-rules-ui' );
	var groups = [];
	try { groups = JSON.parse( field.value || '[]' ) || []; } catch ( e ) { groups = []; }

	function el( tag, attrs, kids ) {
		var n = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			if ( k === 'text' ) { n.textContent = attrs[ k ]; } else { n.setAttribute( k, attrs[ k ] ); }
		} );
		( kids || [] ).forEach( function ( c ) { n.appendChild( c ); } );
		return n;
	}
	function firstType() { return Object.keys( data.types )[ 0 ]; }
	function blank( type ) {
		var d = data.types[ type ];
		var v = '';
		if ( d.input === 'yesno' ) { v = 'yes'; } else if ( d.input === 'number' ) { v = '0'; } else if ( d.input === 'select' ) { v = Object.keys( d.options )[ 0 ]; }
		return { type: type, op: d.ops[ 0 ], value: v };
	}
	function sync() { field.value = JSON.stringify( groups ); }

	function valueInput( c ) {
		var d = data.types[ c.type ];
		var input;
		if ( d.input === 'yesno' ) {
			input = el( 'select', {}, [ el( 'option', { value: 'yes', text: t.yes } ), el( 'option', { value: 'no', text: t.no } ) ] );
		} else if ( d.input === 'select' || d.input === 'terms' ) {
			input = el( 'select', d.input === 'terms' ? { multiple: 'multiple', size: '4' } : {} );
			var selected = String( c.value ).split( ',' );
			Object.keys( d.options || {} ).forEach( function ( k ) {
				var o = el( 'option', { value: k, text: d.options[ k ] } );
				if ( selected.indexOf( k ) !== -1 ) { o.selected = true; }
				input.appendChild( o );
			} );
		} else if ( d.input === 'number' ) {
			input = el( 'input', { type: 'number', step: 'any', class: 'small-text' } );
		} else if ( d.input === 'date' ) {
			input = el( 'input', { type: 'date' } );
		} else {
			input = el( 'input', { type: 'text', placeholder: '12, 34, 56' } );
		}
		if ( d.input !== 'terms' ) { input.value = c.value; }
		input.addEventListener( 'change', function () {
			if ( d.input === 'terms' ) {
				c.value = Array.prototype.filter.call( input.options, function ( o ) { return o.selected; } ).map( function ( o ) { return o.value; } ).join( ',' );
			} else { c.value = input.value; }
			sync();
		} );
		input.className += ' aitpb-value';
		return input;
	}

	function render() {
		ui.innerHTML = '';
		if ( ! groups.length ) { ui.appendChild( el( 'p', { class: 'aitpb-empty', text: t.noRules } ) ); }
		groups.forEach( function ( g, gi ) {
			if ( gi > 0 ) { ui.appendChild( el( 'div', { class: 'aitpb-or', text: t.or } ) ); }
			var box = el( 'div', { class: 'aitpb-group' } );
			g.forEach( function ( c, ci ) {
				if ( ! data.types[ c.type ] ) { return; }
				var typeSel = el( 'select', { class: 'aitpb-type' } );
				Object.keys( data.types ).forEach( function ( k ) {
					var o = el( 'option', { value: k, text: data.types[ k ].label } );
					if ( k === c.type ) { o.selected = true; }
					typeSel.appendChild( o );
				} );
				typeSel.addEventListener( 'change', function () { g[ ci ] = blank( typeSel.value ); sync(); render(); } );
				var opSel = el( 'select', { class: 'aitpb-op' } );
				data.types[ c.type ].ops.forEach( function ( k ) {
					var o = el( 'option', { value: k, text: data.ops[ k ] || k } );
					if ( k === c.op ) { o.selected = true; }
					opSel.appendChild( o );
				} );
				opSel.addEventListener( 'change', function () { c.op = opSel.value; sync(); } );
				var rm = el( 'button', { type: 'button', class: 'button-link aitpb-remove', 'aria-label': t.remove, text: '×' } );
				rm.addEventListener( 'click', function () {
					g.splice( ci, 1 );
					if ( ! g.length ) { groups.splice( gi, 1 ); }
					sync(); render();
				} );
				box.appendChild( el( 'div', { class: 'aitpb-cond' }, [ typeSel, opSel, valueInput( c ), rm ] ) );
			} );
			var add = el( 'button', { type: 'button', class: 'button button-small', text: t.addCondition } );
			add.addEventListener( 'click', function () { g.push( blank( firstType() ) ); sync(); render(); } );
			box.appendChild( add );
			ui.appendChild( box );
		} );
		var addG = el( 'button', { type: 'button', class: 'button', text: t.addGroup } );
		addG.addEventListener( 'click', function () { groups.push( [ blank( firstType() ) ] ); sync(); render(); } );
		ui.appendChild( addG );
	}

	// ---- live preview ----
	var sample = { '{discount}': '25', '{saved}': ( data.currency || '$' ) + '15.00', '{price}': ( data.currency || '$' ) + '45.00', '{regular_price}': ( data.currency || '$' ) + '60.00', '{sale_price}': ( data.currency || '$' ) + '45.00', '{stock}': '3', '{sku}': 'HD-001', '{category}': 'Hoodies', '{title}': 'Classic Hoodie', '{sale_ends}': '2 days', '{total_sales}': '128', '{rating}': '4.8' };
	function val( id ) { var n = document.getElementById( id ); return n ? n.value : ''; }
	function preview() {
		var box = document.getElementById( 'aitpb-preview' );
		if ( ! box ) { return; }
		var text = val( 'aitpb-text' ).replace( /\{[a-z_]+\}/g, function ( m ) { return sample[ m ] !== undefined ? sample[ m ] : m; } );
		box.innerHTML = '';
		var pos = el( 'div', { class: 'aitpb-pos aitpb-pos-' + ( val( 'aitpb-position' ) || 'top-left' ) } );
		var b = el( 'span', { class: 'aitpb-badge aitpb-shape-' + val( 'aitpb-shape' ), text: text } );
		b.style.setProperty( '--aitpb-bg', val( 'aitpb-bg' ) );
		b.style.setProperty( '--aitpb-fg', val( 'aitpb-color' ) );
		b.style.setProperty( '--aitpb-fs', ( parseInt( val( 'aitpb-fs' ), 10 ) || 13 ) + 'px' );
		var anim = document.getElementById( 'aitpb-animation' );
		if ( anim && anim.value ) { b.className += ' aitpb-anim-' + anim.value; }
		pos.appendChild( b );
		box.appendChild( el( 'div', { class: 'aitpb-badges' }, [ pos ] ) );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		if ( ui && field ) { render(); }
		[ 'aitpb-text', 'aitpb-shape', 'aitpb-fs', 'aitpb-position', 'aitpb-animation' ].forEach( function ( id ) {
			var n = document.getElementById( id );
			if ( n ) { n.addEventListener( 'input', preview ); n.addEventListener( 'change', preview ); }
		} );
		document.querySelectorAll( '.aitpb-insert' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var input = document.getElementById( 'aitpb-text' );
				var s = input.selectionStart || input.value.length;
				input.value = input.value.slice( 0, s ) + btn.getAttribute( 'data-var' ) + input.value.slice( input.selectionEnd || s );
				input.focus(); preview();
			} );
		} );
		if ( window.jQuery && jQuery.fn.wpColorPicker ) {
			jQuery( '.aitpb-color' ).wpColorPicker( { change: function ( e, ui2 ) { e.target.value = ui2.color.toString(); preview(); }, clear: preview } );
		}
		preview();
	} );
}() );
