/**
 * Editor side of southtabor/sidebar-links. Plain script with no build step:
 * it shows the server-rendered list, so editors see what visitors see.
 */
( function ( wp ) {
	var el = wp.element.createElement;

	wp.blocks.registerBlockType( 'southtabor/sidebar-links', {
		edit: function ( props ) {
			return el(
				'div',
				wp.blockEditor.useBlockProps(),
				el( wp.serverSideRender, { block: 'southtabor/sidebar-links', attributes: props.attributes } )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
