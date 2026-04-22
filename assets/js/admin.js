jQuery( function ( $ ) {
	const $container = $( '.cuw-product-upsells' );
	const $body = $( '#cuw-product-upsells-body' );
	const template = $( '#tmpl-cuw-product-upsell-row' ).html();

	if ( ! $container.length || ! $body.length || ! template ) {
		return;
	}

	const initializeEnhancedSelects = function () {
		$( document.body ).trigger( 'wc-enhanced-select-init' );
	};

	$( document ).on( 'click', '#cuw-add-product-upsell', function ( event ) {
		event.preventDefault();

		const nextIndex = parseInt( $container.attr( 'data-next-index' ), 10 ) || 0;
		const rowMarkup = template.replace( /__INDEX__/g, String( nextIndex ) );
		const $row = $( rowMarkup );

		$body.append( $row );
		$container.attr( 'data-next-index', nextIndex + 1 );
		initializeEnhancedSelects();
	} );

	$body.on( 'click', '.cuw-remove-product-upsell', function () {
		$( this ).closest( '.cuw-product-upsell-row' ).remove();
	} );

	initializeEnhancedSelects();
} );
