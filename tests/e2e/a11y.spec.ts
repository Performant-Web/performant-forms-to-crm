import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { testsCli, wpCli } from './utils/debug-log';

// SPEC §12 a11y.spec (F7): axe-core on each tab of Tools → Forms to CRM, expecting no violations.
// axe-core comes with @wordpress/scripts (it is in package-lock.json), so no new dependency.
const SCREEN = '/wp-admin/tools.php?page=performant-forms-to-crm';
const TOKEN = 'pat-e2e-a11y-token-xxxxxxxxxxxxxxxx';
const LAB = 'wp-content/mu-plugins/perfcrm-crm-lab.php';
const FIXTURE = 'wp-content/plugins/performant-forms-to-crm/tests/fixtures/entries.php';

function forgetState(): void {
	wpCli( 'option delete perfcrm_connection perfcrm_token perfcrm_fields perfcrm_mappings perfcrm_state' );
	wpCli( `eval 'Performant\\FormsToCrm\\Entries::delete_all();'` );
}

/** Run axe-core on the page as it is, and expect nothing to report. */
async function expectNoViolations( page: Page, where: string ): Promise< void > {
	await page.addScriptTag( { path: require.resolve( 'axe-core/axe.min.js' ) } );
	const violations = await page.evaluate( async () => {
		// eslint-disable-next-line @typescript-eslint/no-explicit-any
		const result = await ( window as any ).axe.run( document.querySelector( '#wpbody-content' ) ?? document );
		// eslint-disable-next-line @typescript-eslint/no-explicit-any
		return result.violations.map( ( v: any ) => ( { id: v.id, impact: v.impact, nodes: v.nodes.map( ( n: any ) => n.target.join( ' ' ) ) } ) );
	} );
	expect( violations, `axe-core violations on ${ where }` ).toEqual( [] );
}

test.describe( 'Accessibility (F7)', () => {
	let formId = '';

	test.beforeAll( () => {
		testsCli(
			`mkdir -p wp-content/mu-plugins && printf '%s\\n' '<?php' "require WP_PLUGIN_DIR . '/performant-forms-to-crm/tests/e2e/fixtures/crm-lab.php';" > ${ LAB }`
		);
		forgetState();
		formId = wpCli( 'post list --post_type=wpcf7_contact_form --orderby=ID --order=ASC --field=ID --posts_per_page=1' ).trim();
		if ( '' === formId ) {
			formId = wpCli( `eval '$f = WPCF7_ContactForm::get_template(); $f->set_title( "Contact form 1" ); echo $f->save();'` ).trim();
		}
	} );

	test.afterAll( () => {
		testsCli( `rm -f ${ LAB } wp-content/perfcrm-lab.json wp-content/perfcrm-lab-requests.jsonl` );
		forgetState();
	} );

	test( 'every tab, the empty state and the mapping editor have no axe-core violations', async ( { page } ) => {
		testsCli( `printf '%s' '{"queue":["properties-200"]}' > wp-content/perfcrm-lab.json` );

		// Not connected yet, the screen is the connect step.
		await page.goto( SCREEN );
		await expect( page.getByRole( 'heading', { name: 'Forms to CRM', level: 1 } ) ).toBeVisible();
		await expectNoViolations( page, 'empty state (not connected)' );

		await page.goto( SCREEN + '&tab=connection' );
		await expectNoViolations( page, 'Connection, not connected' );
		await page.getByLabel( 'HubSpot access token' ).fill( TOKEN );
		await page.getByRole( 'button', { name: 'Connect', exact: true } ).first().click();
		await expect( page.locator( '[data-perfcrm-notice]' ) ).toContainText( 'Connected to HubSpot.' );
		await expectNoViolations( page, 'Connection, connected' );

		await page.goto( SCREEN + '&tab=forms' );
		const row = page.locator( `[data-perfcrm-form="cf7:${ formId }"]` );
		await expect( row ).toBeVisible();
		await expectNoViolations( page, 'Forms' );
		await row.getByRole( 'link', { name: 'Map' } ).click();
		await expect( page.getByLabel( 'Email field' ) ).toBeVisible();
		await page.getByRole( 'button', { name: 'Add a field' } ).click();
		await expectNoViolations( page, 'Forms, mapping editor open' );

		wpCli( `eval-file ${ FIXTURE }` );
		await page.goto( SCREEN + '&tab=entries' );
		await expect( page.locator( '.perfcrm-entries tbody tr' ) ).toHaveCount( 12 );
		await expectNoViolations( page, 'Entries, fixture entries' );
	} );

	test( 'the Connection tab, connected to Pipedrive, has no axe-core violations', async ( { page } ) => {
		forgetState();
		testsCli( `printf '%s' '{"queue":[]}' > wp-content/perfcrm-lab.json` );

		await page.goto( SCREEN + '&tab=connection' );
		await page.getByLabel( 'Pipedrive API token' ).fill( TOKEN );
		await page.getByLabel( 'Company address' ).fill( 'acme' );
		await page.getByRole( 'button', { name: 'Connect', exact: true } ).nth( 1 ).click();
		await expect( page.locator( '[data-perfcrm-notice]' ) ).toContainText( 'Connected to Pipedrive.' );

		await page.reload();
		await expect( page.getByText( /^Connected to Pipedrive since / ) ).toBeVisible();
		await expectNoViolations( page, 'Connection, connected to Pipedrive' );

		// Disconnect, so that no state is left for the specs that run after this one.
		page.once( 'dialog', ( dialog ) => void dialog.accept() );
		await page.getByRole( 'button', { name: 'Disconnect' } ).click();
		await expect( page.getByRole( 'heading', { name: 'Pipedrive', exact: true } ) ).toBeVisible();
	} );
} );
