import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from './utils/debug-log';

// SPEC F2 and §12 mapping.spec (P4): the Forms tab and the mapping editor, with HubSpot connected through the CRM
// lab (tests/e2e/fixtures/crm-lab.php) and Contact Form 7's default form.
const FORMS = '/wp-admin/tools.php?page=performant-forms-to-crm&tab=forms';
const CONNECTION = '/wp-admin/tools.php?page=performant-forms-to-crm&tab=connection';
const TOKEN = 'pat-e2e-mapping-token-xxxxxxxxxxxxxxxx';
const LAB = 'wp-content/mu-plugins/perfcrm-crm-lab.php';

function lab( queue: string[] ): void {
	testsCli( `printf '%s' '${ JSON.stringify( { queue } ) }' > wp-content/perfcrm-lab.json` );
}

function freshInstall(): void {
	wpCli( 'option delete perfcrm_connection perfcrm_token perfcrm_fields perfcrm_mappings perfcrm_state' );
}

test.describe( 'Forms tab and mapping editor (F2)', () => {
	let formId = '';

	test.beforeAll( () => {
		testsCli(
			`mkdir -p wp-content/mu-plugins && printf '%s\\n' '<?php' "require WP_PLUGIN_DIR . '/performant-forms-to-crm/tests/e2e/fixtures/crm-lab.php';" > ${ LAB }`
		);
		formId = wpCli( 'post list --post_type=wpcf7_contact_form --orderby=ID --order=ASC --field=ID --posts_per_page=1' ).trim();
		if ( '' === formId ) {
			formId = wpCli(
				`eval '$f = WPCF7_ContactForm::get_template(); $f->set_title( "Contact form 1" ); echo $f->save();'`
			).trim();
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

	test( 'map the default form, reopen it, refuse a duplicate, delete it', async ( { page } ) => {
		await page.goto( CONNECTION );
		await page.getByLabel( 'HubSpot access token' ).fill( TOKEN );
		await page.getByRole( 'button', { name: 'Connect', exact: true } ).first().click();
		await expect( page.locator( '[data-perfcrm-notice]' ) ).toContainText( 'Connected to HubSpot.' );

		await page.goto( FORMS );
		const row = page.locator( `[data-perfcrm-form="cf7:${ formId }"]` );
		await expect( row ).toContainText( 'Not mapped' );
		await row.getByRole( 'link', { name: 'Map' } ).click();

		const editor = page.locator( '#perfcrm-mapping' );
		await editor.getByLabel( 'Email field' ).selectOption( 'your-email' );
		const choices: [ string, string ][] = [
			[ 'perfcrm:fullname', 'your-name' ],
			[ 'favorite_color', 'your-subject' ],
			[ 'phone', 'your-message' ],
		];
		const pairs = editor.locator( '[data-perfcrm-pairs] [data-perfcrm-pair]' );
		for ( const [ index, [ crm, field ] ] of choices.entries() ) {
			await editor.getByRole( 'button', { name: 'Add a field' } ).click();
			await pairs.nth( index ).getByLabel( 'CRM field' ).selectOption( crm );
			await pairs.nth( index ).getByLabel( 'Form field' ).selectOption( field );
		}
		await editor.getByRole( 'button', { name: 'Save' } ).click();
		await expect( page.locator( '[data-perfcrm-notice]' ) ).toHaveText( 'Mapping saved.' );
		await expect( page ).toHaveURL( /tab=forms$/ );
		await expect( row ).toContainText( 'On' );

		await row.getByRole( 'link', { name: 'Edit' } ).click();
		await expect( editor.getByLabel( 'Email field' ) ).toHaveValue( 'your-email' );
		await expect( pairs ).toHaveCount( 3 );
		await expect( pairs.nth( 0 ).getByLabel( 'CRM field' ) ).toHaveValue( 'perfcrm:fullname' );
		await expect( pairs.nth( 0 ).getByLabel( 'Form field' ) ).toHaveValue( 'your-name' );
		await expect( pairs.nth( 1 ).getByLabel( 'CRM field' ) ).toHaveValue( 'favorite_color' );
		await expect( pairs.nth( 1 ).getByLabel( 'Form field' ) ).toHaveValue( 'your-subject' );
		await expect( pairs.nth( 2 ).getByLabel( 'CRM field' ) ).toHaveValue( 'phone' );
		await expect( pairs.nth( 2 ).getByLabel( 'Form field' ) ).toHaveValue( 'your-message' );

		const before = wpCli( 'option get perfcrm_mappings --format=json' );
		await pairs.nth( 2 ).getByLabel( 'CRM field' ).selectOption( 'favorite_color' );
		await editor.getByRole( 'button', { name: 'Save' } ).click();
		await expect( pairs.nth( 2 ).locator( '[data-perfcrm-error]' ) ).toHaveText( 'Each CRM field can be used once.' );
		expect( wpCli( 'option get perfcrm_mappings --format=json' ) ).toBe( before );

		await editor.getByRole( 'link', { name: 'Cancel' } ).click();
		page.once( 'dialog', ( dialog ) => {
			expect( dialog.message() ).toContain( 'Delete the mapping of' );
			void dialog.accept();
		} );
		await row.getByRole( 'button', { name: 'Delete' } ).click();
		await expect( row ).toContainText( 'Not mapped' );
	} );

	test( 'a v0.1 field list offers text fields only until Refresh fields, then shows kinds and notes', async ( { page } ) => {
		await page.goto( CONNECTION );
		await page.getByLabel( 'HubSpot access token' ).fill( TOKEN );
		await page.getByRole( 'button', { name: 'Connect', exact: true } ).first().click();
		await expect( page.locator( '[data-perfcrm-notice]' ) ).toContainText( 'Connected to HubSpot.' );
		// What a v0.1 install stored: no kinds.
		wpCli( `eval '$o = get_option( "perfcrm_fields" ); foreach ( $o["fields"] as $i => $f ) { unset( $o["fields"][ $i ]["kind"], $o["fields"][ $i ]["options"] ); } update_option( "perfcrm_fields", $o, false );'` );

		await page.goto( `${ FORMS }&edit=cf7:${ formId }` );
		const editor = page.locator( '#perfcrm-mapping' );
		await expect( editor ).toContainText( 'Refresh fields to map more field types' );
		await editor.getByRole( 'button', { name: 'Add a field' } ).click();
		await expect( editor.locator( '[name="crm_field"] option', { hasText: 'Lab date' } ) ).toHaveCount( 0 );

		lab( [ 'properties-kinds-200' ] );
		await editor.getByRole( 'button', { name: 'Refresh fields' } ).click();
		await expect( page.locator( '[data-perfcrm-notice]' ) ).toBeVisible();
		await page.goto( `${ FORMS }&edit=cf7:${ formId }` );
		await expect( editor ).not.toContainText( 'Refresh fields to map more field types' );

		await editor.getByLabel( 'Email field' ).selectOption( 'your-email' );
		await editor.getByRole( 'button', { name: 'Add a field' } ).click();
		await editor.getByRole( 'button', { name: 'Add a field' } ).click();
		const pairs = editor.locator( '[data-perfcrm-pairs] [data-perfcrm-pair]' );
		await pairs.nth( 0 ).getByLabel( 'CRM field' ).selectOption( { label: 'Lab date (Date)' } );
		await expect( pairs.nth( 0 ) ).toContainText( 'The form must send the date as YYYY-MM-DD' );
		await pairs.nth( 0 ).getByLabel( 'Form field' ).selectOption( 'your-subject' );
		await pairs.nth( 1 ).getByLabel( 'CRM field' ).selectOption( { label: 'Lab choice (Dropdown)' } );
		await expect( pairs.nth( 1 ) ).toContainText( "Only the CRM's own options are accepted" );
		await pairs.nth( 1 ).getByLabel( 'Form field' ).selectOption( 'your-message' );
		await editor.getByRole( 'button', { name: 'Save' } ).click();
		await expect( page.locator( '[data-perfcrm-notice]' ) ).toHaveText( 'Mapping saved.' );
	} );

	test( '"Only send when" rule rows: add, limit to 5, hide the value for "is empty", save and reopen, remove', async ( { page } ) => {
		await page.goto( CONNECTION );
		await page.getByLabel( 'HubSpot access token' ).fill( TOKEN );
		await page.getByRole( 'button', { name: 'Connect', exact: true } ).first().click();
		await expect( page.locator( '[data-perfcrm-notice]' ) ).toContainText( 'Connected to HubSpot.' );

		await page.goto( `${ FORMS }&edit=cf7:${ formId }` );
		const editor = page.locator( '#perfcrm-mapping' );
		const rules = editor.locator( '[data-perfcrm-rule]' );
		await editor.getByLabel( 'Email field' ).selectOption( 'your-email' );
		await editor.getByRole( 'button', { name: 'Add a rule' } ).click();
		await rules.nth( 0 ).getByLabel( 'Form field' ).selectOption( 'your-subject' );
		await rules.nth( 0 ).getByLabel( 'Operator' ).selectOption( 'is' );
		await rules.nth( 0 ).getByLabel( 'Value' ).fill( 'Canada' );
		await editor.getByRole( 'button', { name: 'Save' } ).click();
		await expect( page.locator( '[data-perfcrm-notice]' ) ).toHaveText( 'Mapping saved.' );

		await page.goto( `${ FORMS }&edit=cf7:${ formId }` );
		await expect( rules ).toHaveCount( 1 );
		await expect( rules.nth( 0 ).getByLabel( 'Form field' ) ).toHaveValue( 'your-subject' );
		await expect( rules.nth( 0 ).getByLabel( 'Operator' ) ).toHaveValue( 'is' );
		await expect( rules.nth( 0 ).getByLabel( 'Value' ) ).toHaveValue( 'Canada' );

		for ( let i = 1; i < 5; i++ ) {
			await editor.getByRole( 'button', { name: 'Add a rule' } ).click();
		}
		await expect( rules ).toHaveCount( 5 );
		await expect( editor.getByRole( 'button', { name: 'Add a rule' } ) ).toBeDisabled();
		await expect( editor ).toContainText( 'A form can have 5 rules at most.' );

		await rules.nth( 1 ).getByLabel( 'Operator' ).selectOption( 'empty' );
		await expect( rules.nth( 1 ).getByLabel( 'Value' ) ).toBeHidden();

		// "Is empty" sends no value; a 400 naming rules.1.op shows inside row 2.
		const isMappingSave = ( request: { method(): string; url(): string } ) => request.method() === 'POST' && request.url().includes( 'mappings' );
		const sent = page.waitForRequest( isMappingSave );
		await page.route( /mappings/, ( route ) => route.request().method() !== 'POST' ? route.fallback() : route.fulfill( {
			status: 400,
			contentType: 'application/json',
			body: JSON.stringify( { code: 'perfcrm_invalid_mapping', message: 'Choose how to compare the field.', data: { status: 400, field: 'rules.1.op' } } ),
		} ), { times: 1 } );
		await editor.getByRole( 'button', { name: 'Save' } ).click();
		const body = ( await sent ).postDataJSON();
		expect( body.rules[ 0 ] ).toHaveProperty( 'value', 'Canada' );
		expect( body.rules[ 1 ] ).toEqual( { form_field: '', op: 'empty' } );
		await expect( rules.nth( 1 ) ).toContainText( 'Choose how to compare the field.' );
		await expect( rules.nth( 0 ) ).not.toContainText( 'Choose how to compare the field.' );

		for ( let i = 0; i < 5; i++ ) {
			await rules.nth( 0 ).getByRole( 'button', { name: 'Remove' } ).click();
		}
		await expect( rules ).toHaveCount( 0 );
		await editor.getByRole( 'button', { name: 'Save' } ).click();
		await expect( page.locator( '[data-perfcrm-notice]' ) ).toHaveText( 'Mapping saved.' );
		expect( wpCli( 'option get perfcrm_mappings --format=json' ) ).not.toContain( '"rules"' );
	} );
} );
