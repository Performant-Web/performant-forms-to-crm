import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from './utils/debug-log';

// SPEC F1 and F7: the screen's shell, the Connection tab for HubSpot and the status header, against the CRM lab
// (tests/e2e/fixtures/crm-lab.php, loaded from mu-plugins for this spec only; the token never reaches HubSpot).
const SCREEN = '/wp-admin/tools.php?page=performant-forms-to-crm&tab=connection';
const TOKEN = 'pat-e2e-connect-token-xxxxxxxxxxxxxxxx';
const EMPTY_STATE = 'Connect your CRM to start sending form entries. Nothing is stored or sent until you do.';
const LAB = 'wp-content/mu-plugins/perfcrm-crm-lab.php';

function lab( queue: string[] ): void {
	testsCli( `printf '%s' '${ JSON.stringify( { queue } ) }' > wp-content/perfcrm-lab.json` );
}

function freshInstall(): void {
	wpCli( 'option delete perfcrm_connection perfcrm_token perfcrm_fields perfcrm_mappings perfcrm_state' );
	wpCli( `eval 'Performant\\FormsToCrm\\Entries::delete_all();'` );
}

test.describe( 'Connection tab (F1) and status header (F7)', () => {
	test.beforeAll( () => {
		testsCli(
			`mkdir -p wp-content/mu-plugins && printf '%s\\n' '<?php' "require WP_PLUGIN_DIR . '/performant-forms-to-crm/tests/e2e/fixtures/crm-lab.php';" > ${ LAB }`
		);
	} );

	test.afterAll( () => {
		testsCli( `rm -f ${ LAB } wp-content/perfcrm-lab.json wp-content/perfcrm-lab-requests.jsonl` );
		freshInstall();
	} );

	test.beforeEach( () => {
		freshInstall();
		lab( [] );
	} );

	test( 'connect, reload, disconnect', async ( { page } ) => {
		await page.goto( SCREEN );
		await expect( page.locator( '[data-perfcrm-status]' ) ).toHaveText( EMPTY_STATE );
		await expect( page.locator( '.nav-tab' ) ).toHaveCount( 0 );
		await expect( page.getByRole( 'heading', { name: 'HubSpot', exact: true } ) ).toBeVisible();

		lab( [ 'properties-200' ] );
		await page.getByLabel( 'HubSpot access token' ).fill( TOKEN );
		await page.getByRole( 'button', { name: 'Connect', exact: true } ).first().click();
		await expect( page.locator( '[data-perfcrm-notice]' ) ).toHaveText( 'Connected to HubSpot. 8 contact fields found.' );
		await expect( page.locator( '[data-perfcrm-status="amber"]' ) ).toHaveText( 'Connected to HubSpot. Map a form to start sending.' );
		await expect( page.getByText( '8 contact fields found', { exact: true } ) ).toBeVisible();

		await page.reload();
		expect( await page.content() ).not.toContain( TOKEN );
		await expect( page.locator( '#perfcrm-hubspot-token' ) ).toHaveValue( '' );

		page.once( 'dialog', ( dialog ) => {
			expect( dialog.message() ).toContain( 'Disconnect from HubSpot? The saved token is deleted.' );
			void dialog.accept();
		} );
		await page.getByRole( 'button', { name: 'Disconnect' } ).click();
		await expect( page.locator( '[data-perfcrm-status]' ) ).toHaveText( EMPTY_STATE );
		await expect( page.locator( '.nav-tab' ) ).toHaveCount( 0 );
	} );

	test( 'a rejected token keeps the empty state', async ( { page } ) => {
		lab( [ '401' ] );
		await page.goto( SCREEN );
		await page.getByLabel( 'HubSpot access token' ).fill( TOKEN );
		await page.getByRole( 'button', { name: 'Connect', exact: true } ).first().click();
		await expect( page.locator( '[data-perfcrm-notice]' ) ).toHaveText(
			'HubSpot rejected this token. Copy it again from HubSpot; it may have been rotated or deleted.'
		);
		await page.reload();
		await expect( page.locator( '[data-perfcrm-status]' ) ).toHaveText( EMPTY_STATE );
	} );

	test( 'Pipedrive: both choices, a bad company, connect, reload, disconnect', async ( { page } ) => {
		testsCli( 'rm -f wp-content/perfcrm-lab-requests.jsonl' );
		await page.goto( SCREEN );
		await expect( page.getByRole( 'heading', { name: 'HubSpot', exact: true } ) ).toBeVisible();
		await expect( page.getByRole( 'heading', { name: 'Pipedrive', exact: true } ) ).toBeVisible();

		await page.getByLabel( 'Pipedrive API token' ).fill( TOKEN );
		await page.getByLabel( 'Company address' ).fill( 'Acme_1' );
		await page.getByRole( 'button', { name: 'Connect', exact: true } ).nth( 1 ).click();
		await expect( page.locator( '[data-perfcrm-notice]' ) ).toContainText( 'Enter the company address' );
		expect( testsCli( 'cat wp-content/perfcrm-lab-requests.jsonl 2>/dev/null || true' ) ).not.toContain( 'pipedrive.com' );

		await page.getByLabel( 'Company address' ).fill( 'acme' );
		await page.getByRole( 'button', { name: 'Connect', exact: true } ).nth( 1 ).click();
		await expect( page.locator( '[data-perfcrm-notice]' ) ).toHaveText( /^Connected to Pipedrive\. \d+ contact fields found\.$/ );

		await page.reload();
		expect( await page.content() ).not.toContain( TOKEN );
		await expect( page.getByText( /^Connected to Pipedrive since / ) ).toBeVisible();
		await expect( page.getByLabel( 'Company address' ) ).toHaveValue( 'acme' );
		await expect( page.getByLabel( 'Replace the API token' ) ).toHaveValue( '' );

		page.once( 'dialog', ( dialog ) => void dialog.accept() );
		await page.getByRole( 'button', { name: 'Disconnect' } ).click();
		await expect( page.locator( '[data-perfcrm-status]' ) ).toHaveText( EMPTY_STATE );
		await expect( page.getByRole( 'heading', { name: 'HubSpot', exact: true } ) ).toBeVisible();
		await expect( page.getByRole( 'heading', { name: 'Pipedrive', exact: true } ) ).toBeVisible();
	} );
} );
