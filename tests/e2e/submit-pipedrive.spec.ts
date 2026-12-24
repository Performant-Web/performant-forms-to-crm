import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { testsCli, wpCli } from './utils/debug-log';

// SPEC §12 (P1, P2, P4; Must never 2, 3): a logged-out visitor's Contact Form 7 entry reaches Pipedrive through the
// CRM lab (tests/e2e/fixtures/crm-lab.php), with a phone and a custom field. Helpers are copied from submit.spec.ts.
const CONNECTION = '/wp-admin/tools.php?page=performant-forms-to-crm&tab=connection';
const ENTRIES = '/wp-admin/tools.php?page=performant-forms-to-crm&tab=entries';
const TOKEN = 'pat-e2e-pipedrive-token-xxxxxxxxxxxxxxxx';
const COMPANY = 'acme';
const HOST = 'acme.pipedrive.com';
const LAB = 'wp-content/mu-plugins/perfcrm-crm-lab.php';
const REQUEST_LOG = 'wp-content/perfcrm-lab-requests.jsonl';
const PLUGIN = 'performant-forms-to-crm';
const MESSAGE = 'Secret message body 8842';
const CUSTOM_FIELD = 'lab_varchar';
const FORM = '<label>Name [text* your-name]</label>\n<label>Email [email* your-email]</label>\n<label>Phone [tel your-phone]</label>\n<label>Message [textarea your-message]</label>\n<label>File [file your-file limit:1mb filetypes:txt]</label>\n[acceptance consent] I agree [/acceptance]\n[submit "Send"]';

type Row = { status: string; reason: string | null; payload: string | null; email: string | null; crm_id: string | null };
type LabRequest = { method: string; host: string; path: string; body: Record< string, any > | null };

function labRequests(): LabRequest[] {
	return testsCli( `cat ${ REQUEST_LOG } 2>/dev/null || true` )
		.split( '\n' )
		.filter( ( line ) => line.trim() )
		.map( ( line ) => JSON.parse( line ) as LabRequest );
}

function pipedriveRequests(): LabRequest[] {
	return labRequests().filter( ( request ) => request.host.endsWith( '.pipedrive.com' ) );
}

function rowsFor( email: string ): Row[] {
	const json = wpCli(
		`eval 'global $wpdb; echo wp_json_encode( $wpdb->get_results( $wpdb->prepare( "SELECT status, reason, payload, email, crm_id FROM " . Performant\\FormsToCrm\\Entries::table() . " WHERE email = %s", "${ email }" ), ARRAY_A ) );'`
	);
	return json.trim() ? ( JSON.parse( json ) as Row[] ) : [];
}

function createFormAndPage(): { formId: string; pageId: string; pageUrl: string } {
	const php = `<?php
$form = WPCF7_ContactForm::get_template();
$form->set_title( 'perfcrm submit pipedrive spec' );
$form->set_properties( array( 'form' => ${ JSON.stringify( FORM ).replace( /\$/g, '\\$' ) } ) );
echo $form->save();`;
	testsCli( `echo ${ Buffer.from( php ).toString( 'base64' ) } | base64 -d > wp-content/perfcrm-submit-pipedrive-setup.php` );
	const formId = wpCli( 'eval-file wp-content/perfcrm-submit-pipedrive-setup.php' ).trim();
	testsCli( 'rm -f wp-content/perfcrm-submit-pipedrive-setup.php' );
	const pageId = wpCli(
		`post create --post_type=page --post_status=publish --post_title='perfcrm submit pipedrive spec' --post_content='[contact-form-7 id="${ formId }"]' --porcelain`
	).trim();
	const pageUrl = wpCli( `post list --post_type=page --post__in=${ pageId } --field=url` ).trim();
	return { formId, pageId, pageUrl };
}

/** Fill the form as a visitor and submit; resolves with Contact Form 7's own JSON answer. */
async function submit( page: Page, url: string, email: string ): Promise< { status: string; message: string } > {
	await page.goto( url );
	await page.locator( 'input[name="your-name"]' ).fill( 'Ada Visitor' );
	await page.locator( 'input[name="your-email"]' ).fill( email );
	await page.locator( 'input[name="your-phone"]' ).fill( '555-0199' );
	await page.locator( 'textarea[name="your-message"]' ).fill( MESSAGE );
	await page.locator( 'input[name="your-file"]' ).setInputFiles( { name: 'note.txt', mimeType: 'text/plain', buffer: Buffer.from( 'file body 9913' ) } );
	await page.locator( 'input[name="consent"]' ).check();
	const feedback = page.waitForResponse( ( response ) => response.url().includes( '/feedback' ) && 'POST' === response.request().method() );
	await page.locator( 'input[type="submit"], button[type="submit"]' ).first().click();
	const answer = await ( await feedback ).json();
	return { status: String( answer.status ), message: String( answer.message ) };
}

test.describe.serial( 'A Contact Form 7 entry reaches Pipedrive (SPEC §12)', () => {
	let formId = '';
	let pageId = '';
	let pageUrl = '';
	const email = 'ada.pipedrive@example.com';

	test.beforeAll( async ( { browser, requestUtils } ) => {
		testsCli(
			`mkdir -p wp-content/mu-plugins && printf '%s\\n' '<?php' "require WP_PLUGIN_DIR . '/performant-forms-to-crm/tests/e2e/fixtures/crm-lab.php';" "// The dev site has no mail transport: let the form's own email count as sent." "add_filter( 'pre_wp_mail', '__return_true', 20 );" > ${ LAB } && rm -f wp-content/perfcrm-lab.json ${ REQUEST_LOG }`
		);
		wpCli( 'option delete perfcrm_connection perfcrm_token perfcrm_fields perfcrm_mappings perfcrm_state' );
		wpCli( `eval 'Performant\\FormsToCrm\\Entries::delete_all();'` );

		const admin = await browser.newPage();
		await admin.goto( CONNECTION );
		await admin.getByLabel( 'Pipedrive API token' ).fill( TOKEN );
		await admin.getByLabel( 'Company address' ).fill( COMPANY );
		await admin.getByRole( 'button', { name: 'Connect', exact: true } ).nth( 1 ).click();
		await expect( admin.locator( '[data-perfcrm-notice]' ) ).toContainText( /^Connected to Pipedrive\./ );
		await admin.close();

		( { formId, pageId, pageUrl } = createFormAndPage() );
		await requestUtils.rest( {
			path: '/performant-crm/v1/mappings',
			method: 'POST',
			data: {
				source: 'cf7',
				form_id: Number( formId ),
				email_field: 'your-email',
				consent_field: 'consent',
				pairs: [
					{ crm_field: 'name', form_field: 'your-name' },
					{ crm_field: 'phone', form_field: 'your-phone' },
					{ crm_field: CUSTOM_FIELD, form_field: 'your-message' },
				],
			},
		} );
		expect( wpCli( 'option get perfcrm_mappings --format=json' ) ).toContain( CUSTOM_FIELD );
	} );

	test.afterAll( () => {
		wpCli( `plugin activate ${ PLUGIN }` );
		wpCli( `post delete ${ pageId } --force` );
		wpCli( `post delete ${ formId } --force` );
		testsCli( `rm -f ${ LAB } wp-content/perfcrm-lab.json ${ REQUEST_LOG } wp-content/perfcrm-submit-pipedrive-setup.php` );
		wpCli( 'option delete perfcrm_connection perfcrm_token perfcrm_fields perfcrm_mappings perfcrm_state' );
		wpCli( `eval 'Performant\\FormsToCrm\\Entries::delete_all();'` );
	} );

	test( 'a visitor submits; nothing reaches Pipedrive until Send now; then one search and one create', async ( { browser, page, requestUtils } ) => {
		testsCli( `rm -f ${ REQUEST_LOG }` );
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const guest = await context.newPage();
		const answer = await submit( guest, pageUrl, email );
		expect( answer.status ).toBe( 'mail_sent' );
		await expect( guest.locator( '.wpcf7-response-output' ) ).toContainText( answer.message );
		await context.close();

		// Must never 2: while the row is queued, nothing went to Pipedrive.
		await expect.poll( () => rowsFor( email ).length ).toBe( 1 );
		expect( rowsFor( email )[ 0 ].status ).toBe( 'queued' );
		expect( pipedriveRequests() ).toHaveLength( 0 );

		await requestUtils.rest( { path: '/performant-crm/v1/send', method: 'POST' } );
		await expect.poll( () => pipedriveRequests().length ).toBe( 2 );
		const requests = pipedriveRequests();
		expect( requests.map( ( r ) => `${ r.method } ${ r.path }` ) ).toEqual( [
			'GET /api/v2/persons/search',
			'POST /api/v2/persons',
		] );
		expect( requests.every( ( r ) => r.host === HOST ) ).toBe( true );
		expect( labRequests().filter( ( r ) => r.host !== HOST ) ).toHaveLength( 0 );

		const create = requests[ 1 ].body as Record< string, any >;
		expect( create.name ).toBe( 'Ada Visitor' );
		expect( create.emails[ 0 ].value ).toBe( email );
		expect( create.phones[ 0 ].value ).toBe( '555-0199' );
		expect( create.custom_fields[ CUSTOM_FIELD ] ).toBe( MESSAGE );
		const sent = JSON.stringify( requests.map( ( r ) => r.body ) );
		expect( sent ).not.toContain( 'file body 9913' );
		expect( sent ).not.toContain( 'note.txt' );

		await expect.poll( () => rowsFor( email )[ 0 ]?.status ).toBe( 'sent' );
		const row = rowsFor( email )[ 0 ];
		expect( row.crm_id ).toBe( '77' );
		expect( row.payload ).toBeNull();

		await page.goto( `${ ENTRIES }&s=${ encodeURIComponent( email ) }` );
		const entry = page.locator( '.perfcrm-entries tbody tr', { hasText: email } );
		await expect( entry ).toHaveCount( 1 );
		await expect( entry ).toContainText( 'Sent' );
	} );
} );
