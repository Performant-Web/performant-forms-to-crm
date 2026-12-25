import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from './utils/debug-log';
import { submitLoginForm } from './utils/login';

// SPEC F5 and §12 entries.spec (P5): the Entries tab on the 12-entry fixture, HubSpot connected through the CRM lab.
const SCREEN = '/wp-admin/tools.php?page=performant-forms-to-crm';
const TOKEN = 'pat-e2e-entries-token-xxxxxxxxxxxxxxxx';
const LAB = 'wp-content/mu-plugins/perfcrm-crm-lab.php';
const FIXTURE = 'wp-content/plugins/performant-forms-to-crm/tests/fixtures/entries.php';


test.describe( 'Entries tab (F5)', () => {
	test.beforeAll( () => {
		testsCli(
			`mkdir -p wp-content/mu-plugins && printf '%s\\n' '<?php' "require WP_PLUGIN_DIR . '/performant-forms-to-crm/tests/e2e/fixtures/crm-lab.php';" > ${ LAB }`
		);
	} );

	test.afterAll( () => {
		testsCli( `rm -f ${ LAB } wp-content/perfcrm-lab.json wp-content/perfcrm-lab-requests.jsonl` );
		wpCli( 'option delete perfcrm_connection perfcrm_token perfcrm_fields perfcrm_mappings perfcrm_state' );
		wpCli( 'eval \'Performant\\FormsToCrm\\Entries::delete_all();\'' );
	} );

	test.beforeEach( () => {
		wpCli( 'option delete perfcrm_connection perfcrm_token perfcrm_fields perfcrm_mappings perfcrm_state' );
		wpCli( 'eval \'Performant\\FormsToCrm\\Entries::delete_all();\'' );
		testsCli( `printf '%s' '{"queue":["properties-200"]}' > wp-content/perfcrm-lab.json` );
	} );

	async function connect( page: import( '@playwright/test' ).Page ): Promise< void > {
		await page.goto( SCREEN + '&tab=connection' );
		await page.getByLabel( 'HubSpot access token' ).fill( TOKEN );
		await page.getByRole( 'button', { name: 'Connect', exact: true } ).first().click();
		await expect( page.locator( '[data-perfcrm-notice]' ) ).toContainText( 'Connected to HubSpot.' );
		wpCli( `eval-file ${ FIXTURE }` );
	}

	test( 'lists, filters, resends and deletes', async ( { page } ) => {
		await connect( page );
		await page.goto( SCREEN );
		await expect( page.locator( '.nav-tab' ).first() ).toHaveText( 'Entries' );
		await expect( page.locator( '.perfcrm-entries tbody tr' ) ).toHaveCount( 12 );

		await page.goto( SCREEN + '&tab=entries&status=undelivered' );
		await expect( page.locator( '.perfcrm-entries tbody tr' ) ).toHaveCount( 7 );

		await page.goto( SCREEN + '&tab=entries&status=failed' );
		const first = page.locator( '.perfcrm-entries tbody tr' ).first();
		// The email cell also holds the row actions, so the address is its first line.
		const email = ( await first.locator( '.column-email' ).innerText() ).split( '\n' )[ 0 ];
		await first.hover();
		await first.getByRole( 'link', { name: 'Resend' } ).click();
		await expect( page.locator( '[data-perfcrm-notice]' ) ).toContainText( '1 entry will be sent again.' );
		await page.goto( SCREEN + '&tab=entries&status=queued' );
		const resent = page.locator( '.perfcrm-entries tbody tr', { has: page.locator( '.column-email', { hasText: email } ) } );
		await expect( resent ).toContainText( 'Waiting' );
		await expect( resent.locator( '.column-attempts' ) ).toHaveText( '0' );
		await expect( page.locator( '.perfcrm-entries tbody tr' ) ).toHaveCount( 3 );

		await page.goto( SCREEN + '&tab=entries' );
		page.once( 'dialog', ( dialog ) => dialog.accept() );
		await page.getByRole( 'button', { name: 'Delete all failed (2)' } ).click();
		await expect( page.locator( '[data-perfcrm-notice]' ) ).toContainText( '2 entries deleted.' );
		await page.goto( SCREEN + '&tab=entries&status=failed' );
		await expect( page.locator( '.perfcrm-entries' ) ).toContainText( 'No entries match.' );
	} );

	test( 'the status filter is usable at 390 px', async ( { page } ) => {
		await connect( page );
		await page.setViewportSize( { width: 390, height: 800 } );
		await page.goto( SCREEN + '&tab=entries' );
		const status = page.locator( 'select[name=status]' );
		const filter = page.getByRole( 'button', { name: 'Filter', exact: true } );
		await expect( status ).toBeVisible();
		await expect( filter ).toBeVisible();
		await status.selectOption( 'failed' );
		await filter.click();
		await expect( page ).toHaveURL( /status=failed/ );
	} );

	test( 'a collapsed row shows its email and state at 390 px', async ( { page } ) => {
		await connect( page );
		await page.setViewportSize( { width: 390, height: 800 } );
		await page.goto( SCREEN + '&tab=entries' );
		const rows = page.locator( '.perfcrm-entries tbody tr' );
		await expect( rows ).toHaveCount( 12 );
		for ( const row of await rows.all() ) {
			await expect( row.locator( '.column-email' ) ).toBeVisible();
			await expect( row.locator( '.perfcrm-state-inline' ) ).toBeVisible();
		}
		const failed = rows.filter( { has: page.locator( '.column-email', { hasText: 'gus@example.com' } ) } );
		await expect( failed.locator( '.perfcrm-state-inline' ) ).toHaveText( /Refused by HubSpot|Not delivered/ );
		await expect( failed.locator( '.column-email' ) ).toContainText( 'gus@example.com' );
	} );

	test( 'a subscriber is refused', async ( { page } ) => {
		wpCli( 'user create perfcrm-sub sub@example.com --role=subscriber --user_pass=sub-pass-123 || true' );
		await page.context().clearCookies();
		await submitLoginForm( page, 'perfcrm-sub', 'sub-pass-123' );
		const response = await page.goto( SCREEN + '&tab=entries' );
		expect( response?.status() ).toBe( 403 );
	} );
} );
