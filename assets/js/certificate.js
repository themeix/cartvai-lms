/**
 * CartVai LMS certificate print button.
 *
 * @package CartVai_LMS
 */
( function () {
	'use strict';
	var btn = document.querySelector( '[data-cvlms-print]' );
	if ( btn ) {
		btn.addEventListener( 'click', function () {
			window.print();
		} );
	}
}() );
