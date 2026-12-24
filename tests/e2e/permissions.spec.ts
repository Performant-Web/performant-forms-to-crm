import { test, expect, type APIRequestContext, type Browser } from '@playwright/test';
import { testsCli, wpCli } from './utils/debug-log';
import { submitLoginForm } from './utils/login';

// SPEC F5 and §12 permissions.spec: every route src/Rest.php registers answers 401 to a logged-out visitor and 403 to a
// subscriber, changing nothing; as the owner, a malformed body answers 400. HubSpot is connected through the CRM lab.
const SCREEN = '/wp-admin/tools.php?page=performant-forms-to-crm&tab=connection';
const TOKEN = 'pat-e2e-permissions-token-xxxxxxxxxxxxxxxx';
const LAB = 'wp-content/mu-plugins/perfcrm-crm-lab.php';
const BASE = '/?rest_route=/performant-crm/v1';

const ROUTES: [ string, string, object ][] = [
	[ 'POST', '/connection', { crm: 'hubspot', token: 'x' } ],
	[ 'DELETE', '/connection', {} ],
	[ 'POST', '/fields/refresh', {} ],
	[ 'POST', '/mappings', { source: 'cf7', form_id: 1, email_field: 'your-email' } ],
	[ 'POST', '/entries/resend', { failed: true } ],
	[ 'POST', '/entries/delete', { failed: true } ],
	[ 'POST', '/send', {} ],
	[ 'POST', '/settings', { retention_days: 7 } ],
	[ 'GET', '/status', {} ],
];

function freshInstall(): void {
	wpCli( 'option delete perfcrm_connection perfcrm_token perfcrm_fields perfcrm_mappings perfcrm_state perfcrm_settings' );
	wpCli( `eval '\\Performant\\FormsToCrm\\Entries::delete_all();'` );
}

/** What the routes must not change: our options and the entry count. */
function snapshot(): string {
	return wpCli(
		`eval 'echo wp_json_encode( array( get_option( "perfcrm_connection" ), get_option( "perfcrm_mappings" ), get_option( "perfcrm_state" ), get_option( "perfcrm_settings" ), count( \\Performant\\FormsToCrm\\Entries::count_by_status() ), array_sum( \\Performant\\FormsToCrm\\Entries::count_by_status() ) ) );'`
	);
}

async function call( api: APIRequestContext, method: string, path: string, body: object, nonce?: string ) {
	return api.fetch( BASE + path, {
		method,
		headers: nonce ? { 'X-WP-Nonce': nonce } : {},
		data: 'GET' === method ? undefined : body,
	} );
}

async function nonceOf( api: APIRequestContext ): Promise< string > {
	return ( await ( await api.get( '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text() ).trim();
}

async function asUser( browser: Browser, login: string, password: string ) {
	const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
	await submitLoginForm( await context.newPage(), login, password );
	return context;
}

test.describe( 'REST permissions (F5)', () => {
	test.beforeAll( () => {
		testsCli(
			`mkdir -p wp-content/mu-plugins && printf '%s\\n' '<?php' "require WP_PLUGIN_DIR . '/performant-forms-to-crm/tests/e2e/fixtures/crm-lab.php';" > ${ LAB }`
		);
		wpCli( 'user create perfcrm-sub sub@example.com --role=subscriber --user_pass=sub-pass-123 || true' );
	} );

	test.afterAll( () => {
		testsCli( `rm -f ${ LAB } wp-content/perfcrm-lab.json wp-content/perfcrm-lab-requests.jsonl` );
		freshInstall();
	} );

	test.beforeEach( async ( { page } ) => {
		freshInstall();
		testsCli( `printf '%s' '{"queue":["properties-200"]}' > wp-content/perfcrm-lab.json` );
		await page.goto( SCREEN );
		await page.getByLabel( 'HubSpot access token' ).fill( TOKEN );
		await page.getByRole( 'button', { name: 'Connect', exact: true } ).first().click();
		await expect( page.locator( '[data-perfcrm-notice]' ) ).toContainText( 'Connected to HubSpot.' );
	} );

	test( 'a logged-out visitor gets 401 and nothing changes', async ( { playwright, baseURL } ) => {
		const api = await playwright.request.newContext( { baseURL } );
		const before = snapshot();
		for ( const [ method, path, body ] of ROUTES ) {
			expect( ( await call( api, method, path, body ) ).status(), `${ method } ${ path }` ).toBe( 401 );
		}
		expect( snapshot() ).toBe( before );
	} );

	test( 'a subscriber gets 403 and nothing changes', async ( { browser } ) => {
		const context = await asUser( browser, 'perfcrm-sub', 'sub-pass-123' );
		const nonce = await nonceOf( context.request );
		const before = snapshot();
		for ( const [ method, path, body ] of ROUTES ) {
			expect( ( await call( context.request, method, path, body, nonce ) ).status(), `${ method } ${ path }` ).toBe( 403 );
		}
		expect( snapshot() ).toBe( before );
		await context.close();
	} );

	test( 'the owner gets 400 for a malformed body and nothing changes', async ( { browser } ) => {
		const context = await asUser( browser, process.env.WP_USERNAME ?? 'admin', process.env.WP_PASSWORD ?? 'password' );
		const nonce = await nonceOf( context.request );
		const before = snapshot();

		const mapping = await call( context.request, 'POST', '/mappings', { source: 'cf7', form_id: 0, email_field: '' }, nonce );
		expect( mapping.status() ).toBe( 400 );
		expect( ( await mapping.json() ).data.field ).toBe( 'form_id' );

		const resend = await call( context.request, 'POST', '/entries/resend', { ids: 'not a list' }, nonce );
		expect( resend.status() ).toBe( 400 );
		const error = await resend.json();
		expect( error.code ).toBe( 'perfcrm_bad_ids' );
		expect( error.message ).toContain( 'Choose between 1 and 50 entries.' );

		expect( snapshot() ).toBe( before );
		await context.close();
	} );
} );
