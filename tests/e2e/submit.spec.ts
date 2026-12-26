import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { testsCli, wpCli } from './utils/debug-log';

// SPEC §12 submit.spec (P2, P3, P5; Must never 2, 3, 4, 6, 8): a logged-out visitor submits a Contact Form 7 form
// on a real page, and the entry follows to HubSpot through the CRM lab (tests/e2e/fixtures/crm-lab.php).
const CONNECTION = '/wp-admin/tools.php?page=performant-forms-to-crm&tab=connection';
const ENTRIES = '/wp-admin/tools.php?page=performant-forms-to-crm&tab=entries';
const TOKEN = 'pat-e2e-submit-token-xxxxxxxxxxxxxxxx';
const LAB = 'wp-content/mu-plugins/perfcrm-crm-lab.php';
const REQUEST_LOG = 'wp-content/perfcrm-lab-requests.jsonl';
const PLUGIN = 'performant-forms-to-crm';
const MESSAGE = 'Secret message body 7731';
const FORM = '<label>Name [text* your-name]</label>\n<label>Email [email* your-email]</label>\n<label>Phone [tel your-phone]</label>\n<label>Message [textarea your-message]</label>\n<label>File [file your-file limit:1mb filetypes:txt]</label>\n[acceptance consent] I agree [/acceptance]\n[submit "Send"]';

type Row = { status: string; reason: string | null; payload: string | null; email: string | null };
type LabRequest = { method: string; host: string; path: string; body: Record< string, any > | null };

function labRequests(): LabRequest[] {
	return testsCli( `cat ${ REQUEST_LOG } 2>/dev/null || true` )
		.split( '\n' )
		.filter( ( line ) => line.trim() )
		.map( ( line ) => JSON.parse( line ) as LabRequest );
}

function hubspotRequests(): LabRequest[] {
	return labRequests().filter( ( request ) => 'api.hubapi.com' === request.host );
}

function rowsFor( email: string ): Row[] {
	const json = wpCli(
		`eval 'global $wpdb; echo wp_json_encode( $wpdb->get_results( $wpdb->prepare( "SELECT status, reason, payload, email FROM " . Performant\\FormsToCrm\\Entries::table() . " WHERE email = %s", "${ email }" ), ARRAY_A ) );'`
	);
	return json.trim() ? ( JSON.parse( json ) as Row[] ) : [];
}

function allRows(): Row[] {
	const json = wpCli(
		`eval 'global $wpdb; echo wp_json_encode( $wpdb->get_results( "SELECT status, reason, payload, email FROM " . Performant\\FormsToCrm\\Entries::table(), ARRAY_A ) );'`
	);
	return json.trim() ? ( JSON.parse( json ) as Row[] ) : [];
}

function createFormAndPage(): { formId: string; pageId: string } {
	const php = `<?php
$form = WPCF7_ContactForm::get_template();
$form->set_title( 'perfcrm submit spec' );
$form->set_properties( array( 'form' => ${ JSON.stringify( FORM ).replace( /\$/g, '\\$' ) } ) );
echo $form->save();`;
	testsCli( `echo ${ Buffer.from( php ).toString( 'base64' ) } | base64 -d > wp-content/perfcrm-submit-setup.php` );
	const formId = wpCli( 'eval-file wp-content/perfcrm-submit-setup.php' ).trim();
	testsCli( 'rm -f wp-content/perfcrm-submit-setup.php' );
	const pageId = wpCli(
		`post create --post_type=page --post_status=publish --post_title='perfcrm submit spec' --post_content='[contact-form-7 id="${ formId }"]' --porcelain`
	).trim();
	return { formId, pageId };
}

/** Fill the form as a visitor and submit; resolves with Contact Form 7's own JSON answer. */
async function submit( page: Page, url: string, email: string, consent: boolean, send = true ): Promise< { status: string; message: string } > {
	await page.goto( url );
	await page.locator( 'input[name="your-name"]' ).fill( 'Ada Visitor' );
	await page.locator( 'input[name="your-email"]' ).fill( email );
	await page.locator( 'input[name="your-phone"]' ).fill( '555-0142' );
	await page.locator( 'textarea[name="your-message"]' ).fill( MESSAGE );
	await page.locator( 'input[name="your-file"]' ).setInputFiles( { name: 'note.txt', mimeType: 'text/plain', buffer: Buffer.from( 'file body 4417' ) } );
	if ( consent ) {
		await page.locator( 'input[name="consent"]' ).check();
	}
	if ( ! send ) {
		return { status: 'not_sent', message: '' };
	}
	const feedback = page.waitForResponse( ( response ) => response.url().includes( '/feedback' ) && 'POST' === response.request().method() );
	await page.locator( 'input[type="submit"], button[type="submit"]' ).first().click();
	const answer = await ( await feedback ).json();
	return { status: String( answer.status ), message: String( answer.message ) };
}

test.describe.serial( 'A Contact Form 7 entry reaches HubSpot (SPEC §12)', () => {
	let formId = '';
	let pageId = '';
	let pageUrl = '';

	test.beforeAll( async ( { browser, requestUtils } ) => {
		testsCli(
			`mkdir -p wp-content/mu-plugins && printf '%s\\n' '<?php' "require WP_PLUGIN_DIR . '/performant-forms-to-crm/tests/e2e/fixtures/crm-lab.php';" "// The dev site has no mail transport: let the form's own email count as sent." "add_filter( 'pre_wp_mail', '__return_true', 20 );" > ${ LAB } && rm -f wp-content/perfcrm-lab.json ${ REQUEST_LOG }`
		);
		wpCli( 'option delete perfcrm_connection perfcrm_token perfcrm_fields perfcrm_mappings perfcrm_state' );
		wpCli( `eval 'Performant\\FormsToCrm\\Entries::delete_all();'` );

		const admin = await browser.newPage();
		await admin.goto( CONNECTION );
		await admin.getByLabel( 'HubSpot access token' ).fill( TOKEN );
		await admin.getByRole( 'button', { name: 'Connect', exact: true } ).first().click();
		await expect( admin.locator( '[data-perfcrm-notice]' ) ).toContainText( 'Connected to HubSpot.' );
		await admin.close();

		( { formId, pageId } = createFormAndPage() );
		pageUrl = wpCli( `post list --post_type=page --post__in=${ pageId } --field=url` ).trim();
		await requestUtils.rest( {
			path: '/performant-crm/v1/mappings',
			method: 'POST',
			data: {
				source: 'cf7',
				form_id: Number( formId ),
				email_field: 'your-email',
				consent_field: 'consent',
				pairs: [
					{ crm_field: 'firstname', form_field: 'your-name' },
					{ crm_field: 'phone', form_field: 'your-phone' },
				],
			},
		} );
		expect( wpCli( 'option get perfcrm_mappings --format=json' ) ).toContain( 'your-phone' );
	} );

	test.afterAll( () => {
		wpCli( `plugin activate ${ PLUGIN }` );
		wpCli( `post delete ${ pageId } --force` );
		wpCli( `post delete ${ formId } --force` );
		testsCli( `rm -f ${ LAB } wp-content/perfcrm-lab.json ${ REQUEST_LOG } wp-content/perfcrm-submit-setup.php` );
		wpCli( 'option delete perfcrm_connection perfcrm_token perfcrm_fields perfcrm_mappings perfcrm_state' );
		wpCli( `eval 'Performant\\FormsToCrm\\Entries::delete_all();'` );
	} );

	async function visitor( browser: import( '@playwright/test' ).Browser ): Promise< Page > {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		return context.newPage();
	}

	test( 'leg 1: delivered, after Send now', async ( { browser, page, requestUtils } ) => {
		const email = 'ada.delivered@example.com';
		testsCli( `rm -f ${ REQUEST_LOG }` );
		const guest = await visitor( browser );
		const answer = await submit( guest, pageUrl, email, true );
		expect( answer.status ).toBe( 'mail_sent' );
		await expect( guest.locator( '.wpcf7-response-output' ) ).toContainText( answer.message );
		await guest.context().close();

		// Must never 2: nothing went to HubSpot during the submission.
		expect( hubspotRequests() ).toHaveLength( 0 );
		await expect.poll( () => rowsFor( email ).length ).toBe( 1 );
		expect( rowsFor( email )[ 0 ].status ).toBe( 'queued' );
		expect( hubspotRequests() ).toHaveLength( 0 );

		await requestUtils.rest( { path: '/performant-crm/v1/send', method: 'POST' } );
		await expect.poll( () => hubspotRequests().length ).toBe( 1 );
		const request = hubspotRequests()[ 0 ];
		expect( request.method ).toBe( 'POST' );
		expect( request.path ).toBe( '/crm/v3/objects/contacts' );
		expect( request.body?.properties ).toMatchObject( { email, firstname: 'Ada Visitor', phone: '555-0142' } );
		const sent = JSON.stringify( request.body );
		expect( sent ).not.toContain( MESSAGE );
		expect( sent ).not.toContain( 'file body 4417' );
		expect( sent ).not.toContain( 'note.txt' );

		await expect.poll( () => rowsFor( email )[ 0 ]?.status ).toBe( 'sent' );
		expect( rowsFor( email )[ 0 ].payload ).toBeNull();
		await page.goto( `${ ENTRIES }&s=${ encodeURIComponent( email ) }` );
		const row = page.locator( '.perfcrm-entries tbody tr', { hasText: email } );
		await expect( row ).toHaveCount( 1 );
		await expect( row ).toContainText( 'Sent' );
	} );

	test( 'leg 2: consent not ticked sends nothing', async ( { browser } ) => {
		const email = 'ada.noconsent@example.com';
		testsCli( `rm -f ${ REQUEST_LOG }` );
		const guest = await visitor( browser );
		// Contact Form 7 answers an unticked acceptance field by keeping its Send button disabled; we don't change that.
		await submit( guest, pageUrl, email, false, false );
		await expect( guest.locator( 'input[type="submit"]' ) ).toBeDisabled();
		await guest.context().close();

		const rows = rowsFor( email );
		expect( rows.filter( ( row ) => 'queued' === row.status ) ).toHaveLength( 0 );
		expect( allRows().filter( ( row ) => 'queued' === row.status && row.email === email ) ).toHaveLength( 0 );
		for ( const row of allRows().filter( ( r ) => 'skipped' === r.status ) ) {
			expect( row.reason ).toBe( 'consent' );
		}
		expect( hubspotRequests() ).toHaveLength( 0 );
	} );

	test( 'leg 3: an empty required email creates no row', async ( { browser } ) => {
		const before = allRows().length;
		const guest = await visitor( browser );
		const answer = await submit( guest, pageUrl, '', true );
		expect( answer.status ).toBe( 'validation_failed' );
		await expect( guest.locator( '.wpcf7-not-valid-tip' ).first() ).toBeVisible();
		await guest.context().close();
		expect( allRows() ).toHaveLength( before );
		expect( hubspotRequests() ).toHaveLength( 0 );
	} );

	test( 'Must never 6: the form plugin answers the same with our plugin inactive', async ( { browser } ) => {
		const guest = await visitor( browser );
		const active = await submit( guest, pageUrl, 'ada.active@example.com', true );
		wpCli( `plugin deactivate ${ PLUGIN }` );
		try {
			const inactive = await submit( guest, pageUrl, 'ada.inactive@example.com', true );
			expect( inactive ).toEqual( active );
			expect( active.status ).toBe( 'mail_sent' );
		} finally {
			wpCli( `plugin activate ${ PLUGIN }` );
			await guest.context().close();
		}
		expect( rowsFor( 'ada.inactive@example.com' ) ).toHaveLength( 0 );
	} );
} );

// A new source's main flow (SPEC F8, §12): a visitor submits a Formidable Forms form and the entry reaches HubSpot.
test.describe.serial( 'A Formidable Forms entry reaches HubSpot (SPEC F8)', () => {
	let formId = '';
	let pageId = '';
	let pageUrl = '';
	let ids: { name: string; email: string };
	const email = 'ada.formidable@example.com';

	test.beforeAll( async ( { browser, requestUtils } ) => {
		if ( 'yes' !== wpCli( `eval 'echo function_exists( "load_formidable_forms" ) ? "yes" : "no";'` ).trim() ) {
			return;
		}
		testsCli(
			`mkdir -p wp-content/mu-plugins && printf '%s\\n' '<?php' "require WP_PLUGIN_DIR . '/performant-forms-to-crm/tests/e2e/fixtures/crm-lab.php';" > ${ LAB } && rm -f wp-content/perfcrm-lab.json ${ REQUEST_LOG }`
		);
		wpCli( 'option delete perfcrm_connection perfcrm_token perfcrm_fields perfcrm_mappings perfcrm_state' );
		wpCli( `eval 'Performant\\FormsToCrm\\Entries::delete_all();'` );

		const admin = await browser.newPage();
		await admin.goto( CONNECTION );
		await admin.getByLabel( 'HubSpot access token' ).fill( TOKEN );
		await admin.getByRole( 'button', { name: 'Connect', exact: true } ).first().click();
		await expect( admin.locator( '[data-perfcrm-notice]' ) ).toContainText( 'Connected to HubSpot.' );
		await admin.close();

		const php = `<?php
$form = (int) FrmForm::create( array( 'name' => 'perfcrm formidable spec', 'status' => 'published' ) );
$out  = array( 'form' => $form );
foreach ( array( 'name' => 'text', 'email' => 'email' ) as $label => $type ) {
	$out[ $label ] = (int) FrmField::create( array( 'form_id' => $form, 'type' => $type, 'name' => ucfirst( $label ), 'field_options' => array(), 'options' => '' ) );
}
echo wp_json_encode( $out );`;
		testsCli( `echo ${ Buffer.from( php ).toString( 'base64' ) } | base64 -d > wp-content/perfcrm-submit-setup.php` );
		const made = JSON.parse( wpCli( 'eval-file wp-content/perfcrm-submit-setup.php' ).trim() );
		testsCli( 'rm -f wp-content/perfcrm-submit-setup.php' );
		formId = String( made.form );
		ids = { name: String( made.name ), email: String( made.email ) };
		pageId = wpCli(
			`post create --post_type=page --post_status=publish --post_title='perfcrm formidable spec' --post_content='[formidable id="${ formId }"]' --porcelain`
		).trim();
		pageUrl = wpCli( `post list --post_type=page --post__in=${ pageId } --field=url` ).trim();
		await requestUtils.rest( {
			path: '/performant-crm/v1/mappings',
			method: 'POST',
			data: {
				source: 'formidable',
				form_id: Number( formId ),
				email_field: ids.email,
				consent_field: '',
				pairs: [ { crm_field: 'firstname', form_field: ids.name } ],
			},
		} );
	} );

	test.afterAll( () => {
		if ( pageId ) {
			wpCli( `post delete ${ pageId } --force` );
			wpCli( `eval 'FrmForm::destroy( ${ formId } );'` );
		}
		testsCli( `rm -f ${ LAB } wp-content/perfcrm-lab.json ${ REQUEST_LOG } wp-content/perfcrm-submit-setup.php` );
		wpCli( 'option delete perfcrm_connection perfcrm_token perfcrm_fields perfcrm_mappings perfcrm_state' );
		wpCli( `eval 'Performant\\FormsToCrm\\Entries::delete_all();'` );
	} );

	test( 'a submitted entry is queued without a request to HubSpot, then sent', async ( { browser, requestUtils } ) => {
		test.skip( ! formId, 'Formidable Forms is not active.' );
		testsCli( `rm -f ${ REQUEST_LOG }` );
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const guest = await context.newPage();
		await guest.goto( pageUrl );
		await guest.locator( `[name="item_meta[${ ids.name }]"]` ).fill( 'Ada Visitor' );
		await guest.locator( `[name="item_meta[${ ids.email }]"]` ).fill( email );
		await guest.locator( 'input[type="submit"], button[type="submit"]' ).first().click();
		await expect( guest.locator( '.frm_message' ) ).toBeVisible();
		await context.close();

		expect( hubspotRequests() ).toHaveLength( 0 );
		await expect.poll( () => rowsFor( email ).length ).toBe( 1 );
		expect( rowsFor( email )[ 0 ].status ).toBe( 'queued' );

		await requestUtils.rest( { path: '/performant-crm/v1/send', method: 'POST' } );
		await expect.poll( () => hubspotRequests().length ).toBe( 1 );
		expect( hubspotRequests()[ 0 ].body?.properties ).toMatchObject( { email, firstname: 'Ada Visitor' } );
		await expect.poll( () => rowsFor( email )[ 0 ]?.status ).toBe( 'sent' );
	} );
} );

// A new source's main flow (SPEC F8, §12): a visitor submits a Ninja Forms form and the entry reaches HubSpot.
test.describe.serial( 'A Ninja Forms entry reaches HubSpot (SPEC F8)', () => {
	let formId = '';
	let pageId = '';
	let pageUrl = '';
	let ids: { name: string; email: string; submit: string };
	const email = 'ada.ninja@example.com';

	test.beforeAll( async ( { browser, requestUtils } ) => {
		if ( 'yes' !== wpCli( `eval 'echo defined( "Ninja_Forms::VERSION" ) ? "yes" : "no";'` ).trim() ) {
			return;
		}
		testsCli(
			`mkdir -p wp-content/mu-plugins && printf '%s\\n' '<?php' "require WP_PLUGIN_DIR . '/performant-forms-to-crm/tests/e2e/fixtures/crm-lab.php';" > ${ LAB } && rm -f wp-content/perfcrm-lab.json ${ REQUEST_LOG }`
		);
		wpCli( 'option delete perfcrm_connection perfcrm_token perfcrm_fields perfcrm_mappings perfcrm_state' );
		wpCli( `eval 'Performant\\FormsToCrm\\Entries::delete_all();'` );

		const admin = await browser.newPage();
		await admin.goto( CONNECTION );
		await admin.getByLabel( 'HubSpot access token' ).fill( TOKEN );
		await admin.getByRole( 'button', { name: 'Connect', exact: true } ).first().click();
		await expect( admin.locator( '[data-perfcrm-notice]' ) ).toContainText( 'Connected to HubSpot.' );
		await admin.close();

		const php = `<?php
$form = Ninja_Forms()->form()->get();
$form->update_setting( 'title', 'perfcrm ninja spec' );
$form->save();
$id  = (int) $form->get_id();
$out = array( 'form' => $id );
$order = 0;
foreach ( array( 'name' => 'textbox', 'email' => 'email', 'submit' => 'submit' ) as $label => $type ) {
	$field = Ninja_Forms()->form( $id )->field()->get();
	$field->update_settings( array( 'type' => $type, 'label' => ucfirst( $label ), 'key' => $label . '_' . $id, 'order' => ++$order ) );
	$field->save();
	$out[ $label ] = (int) $field->get_id();
}
$action = Ninja_Forms()->form( $id )->action()->get();
$action->update_settings( array( 'type' => 'successmessage', 'active' => 1, 'label' => 'Success', 'success_msg' => 'Thanks, we got it.' ) );
$action->save();
echo wp_json_encode( $out );`;
		testsCli( `echo ${ Buffer.from( php ).toString( 'base64' ) } | base64 -d > wp-content/perfcrm-submit-setup.php` );
		const made = JSON.parse( wpCli( 'eval-file wp-content/perfcrm-submit-setup.php' ).trim() );
		testsCli( 'rm -f wp-content/perfcrm-submit-setup.php' );
		formId = String( made.form );
		ids = { name: String( made.name ), email: String( made.email ), submit: String( made.submit ) };
		pageId = wpCli(
			`post create --post_type=page --post_status=publish --post_title='perfcrm ninja spec' --post_content='[ninja_form id=${ formId }]' --porcelain`
		).trim();
		pageUrl = wpCli( `post list --post_type=page --post__in=${ pageId } --field=url` ).trim();
		await requestUtils.rest( {
			path: '/performant-crm/v1/mappings',
			method: 'POST',
			data: {
				source: 'ninjaforms',
				form_id: Number( formId ),
				email_field: ids.email,
				consent_field: '',
				pairs: [ { crm_field: 'firstname', form_field: ids.name } ],
			},
		} );
	} );

	test.afterAll( () => {
		if ( pageId ) {
			wpCli( `post delete ${ pageId } --force` );
			wpCli( `eval 'Ninja_Forms()->form( ${ formId } )->get()->delete();'` );
		}
		testsCli( `rm -f ${ LAB } wp-content/perfcrm-lab.json ${ REQUEST_LOG } wp-content/perfcrm-submit-setup.php` );
		wpCli( 'option delete perfcrm_connection perfcrm_token perfcrm_fields perfcrm_mappings perfcrm_state' );
		wpCli( `eval 'Performant\\FormsToCrm\\Entries::delete_all();'` );
	} );

	test( 'a submitted entry is queued without a request to HubSpot, then sent', async ( { browser, requestUtils } ) => {
		test.skip( ! formId, 'Ninja Forms is not active.' );
		testsCli( `rm -f ${ REQUEST_LOG }` );
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const guest = await context.newPage();
		await guest.goto( pageUrl );
		await guest.locator( `#nf-field-${ ids.name }` ).fill( 'Ada Visitor' );
		await guest.locator( `#nf-field-${ ids.email }` ).fill( email );
		await guest.locator( `#nf-field-${ ids.submit }` ).click();
		await expect( guest.locator( '.nf-response-msg' ) ).toContainText( 'Thanks, we got it.' );
		await context.close();

		expect( hubspotRequests() ).toHaveLength( 0 );
		await expect.poll( () => rowsFor( email ).length ).toBe( 1 );
		expect( rowsFor( email )[ 0 ].status ).toBe( 'queued' );

		await requestUtils.rest( { path: '/performant-crm/v1/send', method: 'POST' } );
		await expect.poll( () => hubspotRequests().length ).toBe( 1 );
		expect( hubspotRequests()[ 0 ].body?.properties ).toMatchObject( { email, firstname: 'Ada Visitor' } );
		await expect.poll( () => rowsFor( email )[ 0 ]?.status ).toBe( 'sent' );
	} );
} );
