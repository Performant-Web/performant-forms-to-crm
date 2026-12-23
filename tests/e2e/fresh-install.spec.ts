import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { forgetOurOptions, outboundLogger, outboundRequests, wpCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// SPEC §12 P4, §7 and §13: the first run after activation asks for the CRM's access token and nothing else.
// No input on our three tabs asks for an account, a licence key or a card, or for an email address of ours;
// no link goes to our site except the "Learn more" guides; and the plugin sends nothing off the site
// (SPEC §14 "Makes no request"). The outbound logger is the test-only mu-plugin in tests/e2e/fixtures.
const SCREEN = '/wp-admin/tools.php?page=performant-forms-to-crm';
const TABS = [ '', '&tab=forms', '&tab=entries' ];
const ASKS_FOR_OURS = /licen|card|account|api key of ours/i;

type Control = { type: string; name: string; label: string };

/** Every form control on the current screen: its type, name and the text of its label. */
async function controls( page: Page ): Promise< Control[] > {
	return page.evaluate( () =>
		Array.from( document.querySelectorAll< HTMLInputElement >( 'input, select, textarea' ) ).map( ( el ) => {
			const byFor = el.id ? document.querySelector( `label[for="${ el.id }"]` )?.textContent : '';
			const wrapping = el.closest( 'label' )?.textContent ?? '';
			return {
				type: el.getAttribute( 'type' ) ?? el.tagName.toLowerCase(),
				name: el.getAttribute( 'name' ) ?? '',
				label: ( el.getAttribute( 'aria-label' ) ?? byFor ?? wrapping ).trim(),
			};
		} )
	);
}

/** Every link to our own site on the current screen, as its text and address. */
async function linksToUs( page: Page ): Promise< string[] > {
	return page.evaluate( () =>
		Array.from( document.querySelectorAll< HTMLAnchorElement >( 'a[href*="performantweb.com"]' ) ).map(
			( a ) => `${ a.textContent?.trim() ?? '' } → ${ a.href }`
		)
	);
}

test.describe( 'Fresh install (SPEC §12 P4)', () => {
	test.beforeAll( () => {
		outboundLogger( 'on' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		outboundLogger( 'off' );
		await setPluginStatus( requestUtils, 'active' );
		forgetOurOptions();
	} );

	test( 'the first run asks for the CRM token and nothing about an account, a key of ours or a card, and sends nothing', async ( { page, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'inactive' );
		forgetOurOptions();
		outboundRequests(); // Empties the logger, so it holds only what activation and the visit do.
		await setPluginStatus( requestUtils, 'active' );
		// Our classes load only while the plugin is active, so the entries are emptied after activation.
		wpCli( `eval 'Performant\\FormsToCrm\\Entries::delete_all();'` );

		await page.goto( SCREEN );
		await expect( page.locator( '.nav-tab' ) ).toHaveCount( 0 );
		await expect( page.getByRole( 'heading', { name: 'HubSpot', exact: true } ) ).toBeVisible();
		await expect( page.getByLabel( 'HubSpot access token' ) ).toBeVisible();
		await expect( page.locator( 'input[type="radio"]' ) ).toHaveCount( 0 );

		const asked: string[] = [];
		const links: string[] = [];
		for ( const tab of TABS ) {
			await page.goto( SCREEN + tab );
			for ( const control of await controls( page ) ) {
				if ( control.type === 'email' || ASKS_FOR_OURS.test( `${ control.name } ${ control.label }` ) ) {
					asked.push( `${ tab || '&connection' }: ${ control.type } "${ control.name }" ${ control.label }` );
				}
			}
			for ( const link of await linksToUs( page ) ) {
				if ( ! /^learn more/i.test( link ) ) {
					links.push( `${ tab || '&connection' }: ${ link }` );
				}
			}
		}
		expect( asked, 'inputs that ask for an account, a key of ours, a card or an email address of ours' ).toEqual( [] );
		expect( links, 'links to our site other than the "Learn more" guides' ).toEqual( [] );

		const requests = outboundRequests().filter( ( request ) => ! request.loopback );
		expect( requests, 'requests to other hosts during activation and the visit (SPEC §14)' ).toEqual( [] );
	} );
} );
