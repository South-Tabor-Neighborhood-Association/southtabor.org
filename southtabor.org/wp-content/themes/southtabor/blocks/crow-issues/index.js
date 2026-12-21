/**
 * Editor side of southtabor/crow-issues. Plain script with no build step:
 * it shows the server-rendered issue list so editors see what visitors see.
 */
( function ( wp ) {
	var el = wp.element.createElement;

	wp.blocks.registerBlockType( 'southtabor/crow-issues', {
		edit: function () {
			return el(
				'div',
				wp.blockEditor.useBlockProps(),
				el( wp.serverSideRender, { block: 'southtabor/crow-issues' } )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
