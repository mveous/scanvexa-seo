/**
 * Screens supplied by add-ons. An add-on's script depends on this app's script
 * and calls window.scvxAdmin.registerScreen( id, Component ) when it runs.
 */
const screens = {};
const waiting = {};

/** A settings tab shares the screen registry under its own prefix. */
const tabId = ( key ) => `settings/${ key }`;

export const registerSettingsTab = ( key, component ) => registerScreen( tabId( key ), component );
export const hasSettingsTab = ( key ) => !! screens[ tabId( key ) ];
export const loadSettingsTab = ( key ) => loadRegistered( tabId( key ) );

export function registerScreen( id, component ) {
	screens[ id ] = component;
	if ( waiting[ id ] ) {
		waiting[ id ]();
	}
}

/**
 * Resolves like import() once the screen is registered; rejects when the page
 * has finished loading without it.
 *
 * @param {string} id Screen id.
 */
export function loadRegistered( id ) {
	return new Promise( ( resolve, reject ) => {
		const done = () => resolve( { default: screens[ id ] } );
		if ( screens[ id ] ) {
			done();
			return;
		}
		waiting[ id ] = done;
		const fail = () => reject( new Error( `Screen "${ id }" was not registered.` ) );
		if ( document.readyState === 'complete' ) {
			fail();
		} else {
			window.addEventListener( 'load', fail );
		}
	} );
}
