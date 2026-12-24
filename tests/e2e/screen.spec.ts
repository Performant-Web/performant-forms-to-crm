import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from './utils/debug-log';

// SPEC F7 and §12 screen.spec: the status header's lines that a browser can reach, against the CRM lab. Each line's
// link goes where F7 says. The 401 is real (Refresh fields against the lab's 401); the 429 pause is set as Sender sets it.
const SCREEN = '/wp-admin/tools.php?page=performant-forms-to-crm';
const TOKEN = 'pat-e2e-screen-token-xxxxxxxxxxxxxxxx';
const LAB = 'wp-content/mu-plugins/perfcrm-crm-lab.php';
const EMPTY_STATE = 'Connect your CRM to start sending form entries. Nothing is stored or sent until you do.';
const E = '\\Performant\\FormsToCrm';

function lab( queue: string[] ): void {
	testsCli( `printf '%s' '${ JSON.stringify( { queue } ) }' > wp-content/perfcrm-lab.json` );
}

function freshInstall(): void {
	wpCli( 'option delete perfcrm_connection perfcrm_token perfcrm_fields perfcrm_mappings perfcrm_state' );
	wpCli( `eval '${ E }\\Entries::delete_all();'` );
}

/** One entry of a status, for form 1 of Contact Form 7, due in an hour. */
function entry( status: string ): void {
	wpCli(
		`eval '${ E }\\Entries::insert( array( "source" => "cf7", "form_id" => 1, "created" => ${ E }\\Core\\Clock::mysql( ${ E }\\Core\\Clock::now() - 60 ), "status" => "${ status }", "crm" => "hubspot", "email" => "ada@example.com", "payload" => "{}", "next_try" => ${ E }\\Core\\Clock::mysql( ${ E }\\Core\\Clock::now() + 3600 ) ) );'`
	);
}

test.describe( 'Status header (F7)', () => {
	let formId = '';

	test.beforeAll( () => {
		testsCli(
			`mkdir -p wp-content/mu-plugins && printf '%s\\n' '<?php' "require WP_PLUGIN_DIR . '/performant-forms-to-crm/tests/e2e/fixtures/crm-lab.php';" > ${ LAB }`
		);
		formId = wpCli( 'post list --post_type=wpcf7_contact_form --orderby=ID --order=ASC --field=ID --posts_per_page=1' ).trim();
		if ( '' === formId ) {
			formId = wpCli( `eval '$f = WPCF7_ContactForm::get_template(); $f->set_title( "Contact form 1" ); echo $f->save();'` ).trim();
		}
	} );

	test.afterAll( () => {
		testsCli( `rm -f ${ LAB } wp-content/perfcrm-lab.json wp-content/perfcrm-lab-requests.jsonl` );
		freshInstall();
	} );

	test.beforeEach( () => {
		freshInstall();
		lab( [ 'properties-200' ] );
	} );

	async function connect( page: import( '@playwright/test' ).Page ): Promise< void > {
		await page.goto( SCREEN + '&tab=connection' );
		await page.getByLabel( 'HubSpot access token' ).fill( TOKEN );
		await page.getByRole( 'button', { name: 'Connect', exact: true } ).first().click();
		await expect( page.locator( '[data-perfcrm-notice]' ) ).toContainText( 'Connected to HubSpot.' );
	}

	const header = ( page: import( '@playwright/test' ).Page, colour: string ) => page.locator( `[data-perfcrm-status="${ colour }"]` );

	test( 'not connected, then connected with no form mapped, then green', async ( { page } ) => {
		await page.goto( SCREEN );
		await expect( page.locator( '[data-perfcrm-status="grey"]' ) ).toHaveText( EMPTY_STATE );

		await connect( page );
		await expect( header( page, 'amber' ) ).toHaveText( 'Connected to HubSpot. Map a form to start sending.' );

		wpCli(
			`eval '${ E }\\Mappings::save( array( "source" => "cf7", "form_id" => ${ formId }, "email_field" => "your-email" ) );'`
		);
		await page.goto( SCREEN + '&tab=forms' );
		await expect( header( page, 'green' ) ).toContainText( 'Connected to HubSpot.' );
		await expect( header( page, 'green' ) ).toContainText( 'entries sent in the last' );
	} );

	test( 'failed entries link to the filtered list', async ( { page } ) => {
		await connect( page );
		entry( 'failed' );
		await page.goto( SCREEN + '&tab=forms' );
		await expect( header( page, 'red' ) ).toContainText( '1 entry could not be delivered.' );
		await expect( header( page, 'red' ).getByRole( 'button', { name: 'Resend all failed' } ) ).toBeVisible();
		await header( page, 'red' ).getByRole( 'link', { name: 'See them' } ).click();
		await expect( page ).toHaveURL( /tab=entries&status=failed|status=failed&tab=entries/ );
		await expect( page.locator( '.perfcrm-entries tbody tr' ) ).toHaveCount( 1 );
	} );

	test( 'a 401 breaks the connection and the line links to the Connection tab', async ( { page } ) => {
		await connect( page );
		entry( 'queued' );
		lab( [ '401' ] );
		await page.getByRole( 'button', { name: 'Refresh fields' } ).click();
		await page.goto( SCREEN + '&tab=forms' );
		await expect( header( page, 'red' ) ).toContainText( 'HubSpot rejected the saved token.' );
		await expect( header( page, 'red' ) ).toContainText( '1 entry is waiting and will be sent when you connect again.' );
		await header( page, 'red' ).getByRole( 'link', { name: 'Connection' } ).click();
		await expect( page ).toHaveURL( /tab=connection/ );
	} );

	test( 'a 429 pauses sending', async ( { page } ) => {
		await connect( page );
		entry( 'queued' );
		wpCli(
			`eval '$s = (array) get_option( "perfcrm_state", array() ); $s["paused_until"] = ${ E }\\Core\\Clock::mysql( ${ E }\\Core\\Clock::now() + 600 ); update_option( "perfcrm_state", $s, false );'`
		);
		await page.goto( SCREEN + '&tab=forms' );
		await expect( header( page, 'amber' ) ).toContainText( 'HubSpot asked us to slow down. Sending resumes at' );
		await expect( header( page, 'amber' ) ).toContainText( '1 entry is waiting.' );
	} );
} );
