import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Browser, Page } from '@playwright/test';
import { testsCli, wpCli } from './utils/debug-log';

// SPEC §11 compatibility, run as plugin-conflict cases (hardening pass): LiteSpeed Cache with page caching on,
// Akismet with Contact Form 7, the three form plugins together, and Contact Form 7 inside Elementor's shortcode
// widget. HubSpot is connected through the CRM lab (tests/e2e/fixtures/crm-lab.php); outbound requests are read
// from its log. The conflict plugins are installed by the spec and removed again.
const CONNECTION = '/wp-admin/tools.php?page=performant-forms-to-crm&tab=connection';
const TOKEN = 'pat-e2e-conflicts-token-xxxxxxxxxxxxxxxx';
const LAB = 'wp-content/mu-plugins/perfcrm-crm-lab.php';
const REQUEST_LOG = 'wp-content/perfcrm-lab-requests.jsonl';
const SETUP = 'wp-content/perfcrm-conflicts-setup.php';
const CONFLICT_PLUGINS = [ 'litespeed-cache', 'akismet', 'elementor' ];
const CF7_FORM = '<label>Name [text* your-name akismet:author]</label>\n<label>Email [email* your-email akismet:author_email]</label>\n[submit "Send"]';

/** Activate a conflict plugin and prove it is active: a spec that ran without it would pass for the wrong reason. */
function activate( slug: string ): void {
	// Without downloads.wordpress.org the plugin can't be installed. Say so (a skip, in the report) unless
	// PERFCRM_REQUIRE_CONFLICT_PLUGINS is set, as the nightly run does where the network is there.
	const installedHere = wpCli( `plugin is-installed ${ slug } && echo yes` ).includes( 'yes' );
	test.skip( ! installedHere && ! process.env.PERFCRM_REQUIRE_CONFLICT_PLUGINS, `${ slug } could not be installed (no downloads.wordpress.org)` );
	wpCli( `plugin activate ${ slug }` );
	expect( wpCli( `plugin is-active ${ slug } && echo active` ), `${ slug } must be installed (the stack needs downloads.wordpress.org)` ).toContain( 'active' );
}

type Row = { source: string; status: string };


function hubspotRequests(): number {
	return testsCli( `cat ${ REQUEST_LOG } 2>/dev/null || true` )
		.split( '\n' )
		.filter( ( line ) => line.includes( '"api.hubapi.com"' ) ).length;
}

function rows(): Row[] {
	const json = wpCli(
		`eval 'global $wpdb; echo wp_json_encode( $wpdb->get_results( "SELECT source, status FROM " . Performant\\FormsToCrm\\Entries::table(), ARRAY_A ) );'`
	);
	return json.trim() ? ( JSON.parse( json ) as Row[] ) : [];
}

function clearRows(): void {
	wpCli( `eval 'Performant\\FormsToCrm\\Entries::delete_all();'` );
	testsCli( `rm -f ${ REQUEST_LOG }` );
}

/** Run PHP on the site (a file, so no shell quoting) and return what it printed. */
function php( code: string ): string {
	testsCli( `echo ${ Buffer.from( `<?php\n${ code }` ).toString( 'base64' ) } | base64 -d > ${ SETUP }` );
	const out = wpCli( `eval-file ${ SETUP }` ).trim();
	testsCli( `rm -f ${ SETUP }` );
	return out;
}

function page( title: string, content: string ): { id: string; url: string } {
	const id = wpCli( `post create --post_type=page --post_status=publish --post_title=${ JSON.stringify( title ) } --post_content='${ content }' --porcelain` ).trim();
	return { id, url: wpCli( `post list --post_type=page --post__in=${ id } --field=url` ).trim() };
}

async function map( requestUtils: any, source: string, formId: string, email: string ): Promise< void > {
	await requestUtils.rest( {
		path: '/performant-crm/v1/mappings',
		method: 'POST',
		data: { source, form_id: Number( formId ), email_field: email, consent_field: null, pairs: [] },
	} );
}

async function visitor( browser: Browser ): Promise< Page > {
	return ( await browser.newContext( { storageState: { cookies: [], origins: [] } } ) ).newPage();
}

async function submitCf7( guest: Page, url: string, name: string, email: string ): Promise< string > {
	await guest.goto( url );
	await guest.locator( 'input[name="your-name"]' ).fill( name );
	await guest.locator( 'input[name="your-email"]' ).fill( email );
	const feedback = guest.waitForResponse( ( r ) => r.url().includes( '/feedback' ) && 'POST' === r.request().method() );
	await guest.locator( 'input[type="submit"], button[type="submit"]' ).first().click();
	return String( ( await ( await feedback ).json() ).status );
}

test.describe( 'Plugin conflicts (SPEC §11)', () => {
	const cleanup: string[] = [];
	const installed: string[] = [];
	let cf7Id = '';
	let cf7Page = { id: '', url: '' };

	test.beforeAll( async ( { browser, requestUtils } ) => {
		test.setTimeout( 300_000 );
		testsCli(
			`mkdir -p wp-content/mu-plugins && printf '%s\\n' '<?php' "require WP_PLUGIN_DIR . '/performant-forms-to-crm/tests/e2e/fixtures/crm-lab.php';" "add_filter( 'pre_wp_mail', '__return_true', 20 );" > ${ LAB } && rm -f wp-content/perfcrm-lab.json ${ REQUEST_LOG }`
		);
		wpCli( 'option delete perfcrm_connection perfcrm_token perfcrm_fields perfcrm_mappings perfcrm_state' );
		// Only what this spec installs is removed again: Akismet, say, may be there already.
		for ( const slug of CONFLICT_PLUGINS ) {
			if ( ! wpCli( `plugin is-installed ${ slug } && echo yes` ).includes( 'yes' ) ) {
				wpCli( `plugin install ${ slug }` );
				installed.push( slug );
			}
		}
		const admin = await browser.newPage();
		await admin.goto( CONNECTION );
		await admin.getByLabel( 'HubSpot access token' ).fill( TOKEN );
		await admin.getByRole( 'button', { name: 'Connect', exact: true } ).first().click();
		await expect( admin.locator( '[data-perfcrm-notice]' ) ).toContainText( 'Connected to HubSpot.' );
		await admin.close();

		cf7Id = php( `$f = WPCF7_ContactForm::get_template(); $f->set_title( 'perfcrm conflicts' ); $f->set_properties( array( 'form' => ${ JSON.stringify( CF7_FORM ).replace( /\$/g, '\\$' ) } ) ); echo $f->save();` );
		cf7Page = page( 'perfcrm conflicts cf7', `[contact-form-7 id="${ cf7Id }"]` );
		await map( requestUtils, 'cf7', cf7Id, 'your-email' );
	} );

	test.afterAll( () => {
		for ( const slug of installed ) {
			wpCli( `plugin deactivate ${ slug }` );
			wpCli( `plugin delete ${ slug }` );
		}
		for ( const id of cleanup ) {
			wpCli( `post delete ${ id } --force` );
		}
		wpCli( `post delete ${ cf7Page.id } ${ cf7Id } --force` );
		php( `global $wpdb; $wpdb->delete( $wpdb->prefix . 'fluentform_forms', array( 'title' => 'perfcrm conflicts' ) );` );
		testsCli( `rm -f ${ LAB } wp-content/perfcrm-lab.json ${ REQUEST_LOG } ${ SETUP }` );
		wpCli( 'option delete perfcrm_connection perfcrm_token perfcrm_fields perfcrm_mappings perfcrm_state' );
		wpCli( `eval 'Performant\\FormsToCrm\\Entries::delete_all();'` );
	} );

	test.beforeEach( () => clearRows() );

	test( '1: LiteSpeed Cache with page caching on: a cached page still submits, one queued row, no outbound request', async ( { browser } ) => {
		activate( 'litespeed-cache' );
		wpCli( 'litespeed-option set cache true' );
		try {
			const first = await visitor( browser );
			await first.goto( cf7Page.url );
			await first.context().close();
			const guest = await visitor( browser );
			const email = 'cache.visitor@example.com';
			expect( await submitCf7( guest, cf7Page.url, 'Cache Visitor', email ) ).toBe( 'mail_sent' );
			await guest.context().close();
			await expect.poll( () => rows().length ).toBe( 1 );
			expect( rows()[ 0 ] ).toEqual( { source: 'cf7', status: 'queued' } );
			expect( hubspotRequests() ).toBe( 0 );
		} finally {
			wpCli( 'plugin deactivate litespeed-cache' );
		}
	} );

	test( '2: Akismet marks a Contact Form 7 submission as spam: no row', async ( { browser } ) => {
		activate( 'akismet' );
		// Offline: Akismet answers "true" (spam) for its test author, and the key counts as valid.
		testsCli( 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-forms-to-crm/tests/e2e/fixtures/akismet-offline.php wp-content/mu-plugins/perfcrm-akismet-offline.php' );
		try {
			const guest = await visitor( browser );
			const status = await submitCf7( guest, cf7Page.url, 'akismet-guaranteed-spam', 'spam.visitor@example.com' );
			await guest.context().close();
			const seen = wpCli( `eval 'echo get_option( "wordpress_api_key" ), " ", has_filter( "pre_http_request" ) ? "filtered" : "unfiltered", " ", class_exists( "Akismet" ) ? "akismet" : "no-akismet";'` );
			expect( status, `Akismet offline fixture state: ${ seen }` ).toBe( 'spam' );
			expect( rows() ).toHaveLength( 0 );
			expect( hubspotRequests() ).toBe( 0 );
		} finally {
			testsCli( 'rm -f wp-content/mu-plugins/perfcrm-akismet-offline.php' );
			wpCli( 'plugin deactivate akismet' );
		}
	} );

	test( '3: Contact Form 7, WPForms Lite and Fluent Forms together: one row each, with the right source', async ( { browser, requestUtils } ) => {
		const fluentId = php( `global $wpdb;
$field = array( 'index' => 0, 'element' => 'input_email', 'attributes' => array( 'type' => 'email', 'name' => 'email', 'value' => '', 'id' => '', 'class' => '', 'placeholder' => '' ), 'settings' => array( 'container_class' => '', 'label' => 'Email', 'label_placement' => '', 'help_message' => '', 'admin_field_label' => '', 'validation_rules' => array( 'required' => array( 'value' => true, 'message' => 'Required' ), 'email' => array( 'value' => true, 'message' => 'Invalid' ) ), 'conditional_logics' => array() ), 'editor_options' => array( 'title' => 'Email', 'icon_class' => 'ff-edit-email', 'template' => 'inputText' ), 'uniqElKey' => 'el_1' );
$submit = array( 'uniqElKey' => 'el_2', 'element' => 'button', 'attributes' => array( 'type' => 'submit', 'class' => '' ), 'settings' => array( 'align' => 'left', 'button_style' => 'default', 'container_class' => '', 'help_message' => '', 'background_color' => '#409EFF', 'button_size' => 'md', 'color' => '#ffffff', 'button_ui' => array( 'type' => 'default', 'text' => 'Send', 'img_url' => '' ), 'normal_styles' => array(), 'hover_styles' => array(), 'current_state' => 'normal_styles' ), 'editor_options' => array( 'title' => 'Submit Button' ) );
$wpdb->insert( $wpdb->prefix . 'fluentform_forms', array( 'title' => 'perfcrm conflicts', 'status' => 'published', 'appearance_settings' => '', 'form_fields' => wp_json_encode( array( 'fields' => array( $field ), 'submitButton' => $submit ) ), 'has_payment' => 0, 'type' => 'form', 'conditions' => '', 'created_by' => 1, 'created_at' => current_time( 'mysql' ), 'updated_at' => current_time( 'mysql' ) ) );
echo $wpdb->insert_id;` );
		const wpformsId = php( `$id = wp_insert_post( array( 'post_type' => 'wpforms', 'post_status' => 'publish', 'post_title' => 'perfcrm conflicts' ) );
$data = array( 'id' => (string) $id, 'field_id' => 2, 'fields' => array( 1 => array( 'id' => '1', 'type' => 'email', 'label' => 'Email', 'required' => '1', 'size' => 'medium' ) ), 'settings' => array( 'form_title' => 'perfcrm conflicts', 'submit_text' => 'Send', 'antispam' => '0', 'notification_enable' => '0', 'ajax_submit' => '0' ) );
wp_update_post( array( 'ID' => $id, 'post_content' => wpforms_encode( $data ) ) );
echo $id;` );
		expect( Number( fluentId ) ).toBeGreaterThan( 0 );
		expect( Number( wpformsId ) ).toBeGreaterThan( 0 );
		const all = page( 'perfcrm conflicts three', `[contact-form-7 id="${ cf7Id }"] [wpforms id="${ wpformsId }"] [fluentform id="${ fluentId }"]` );
		cleanup.push( all.id, wpformsId );
		await map( requestUtils, 'wpforms', wpformsId, '1' );
		await map( requestUtils, 'fluentforms', fluentId, 'email' );

		const guest = await visitor( browser );
		await guest.goto( all.url );
		await guest.locator( 'input[name="your-name"]' ).fill( 'Three Visitor' );
		await guest.locator( 'input[name="your-email"]' ).fill( 'three.cf7@example.com' );
		await guest.locator( '.wpcf7 input[type="submit"], .wpcf7 button[type="submit"]' ).first().click();
		await expect( guest.locator( '.wpcf7-response-output' ) ).toContainText( /\S/ );
		await expect.poll( () => rows().length ).toBe( 1 );

		await guest.locator( 'input[name="wpforms[fields][1]"]' ).fill( 'three.wpforms@example.com' );
		await guest.locator( '.wpforms-container button[type="submit"]' ).click();
		await expect.poll( () => rows().length ).toBe( 2 );

		// Fluent Forms' own public submit call, as its front-end script makes it.
		const answer = await guest.request.post( '/wp-admin/admin-ajax.php', {
			form: { action: 'fluentform_submit', form_id: fluentId, data: 'email=three.fluent%40example.com' },
		} );
		expect( answer.ok() ).toBe( true );
		await expect.poll( () => rows().length ).toBe( 3 );
		await guest.context().close();

		expect( rows().map( ( r ) => r.source ).sort() ).toEqual( [ 'cf7', 'fluentforms', 'wpforms' ] );
		expect( hubspotRequests() ).toBe( 0 );
	} );

	test( '4: a Contact Form 7 form in Elementor\'s shortcode widget creates one row', async ( { browser } ) => {
		activate( 'elementor' );
		try {
			const widget = JSON.stringify( [ { id: 'a1b2c3d', elType: 'section', settings: [], elements: [ { id: 'e4f5a6b', elType: 'column', settings: { _column_size: 100 }, elements: [ { id: 'c7d8e9f', elType: 'widget', widgetType: 'shortcode', settings: { shortcode: `[contact-form-7 id="${ cf7Id }"]` }, elements: [] } ] } ] } ] );
			const el = php( `$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'perfcrm conflicts elementor', 'post_content' => '' ) );
update_post_meta( $id, '_elementor_edit_mode', 'builder' );
update_post_meta( $id, '_elementor_template_type', 'wp-page' );
update_post_meta( $id, '_elementor_version', ELEMENTOR_VERSION );
update_post_meta( $id, '_elementor_data', wp_slash( '${ widget.replace( /'/g, "\\'" ) }' ) );
echo $id;` );
			cleanup.push( el );
			const url = wpCli( `post list --post_type=page --post__in=${ el } --field=url` ).trim();
			const guest = await visitor( browser );
			await guest.goto( url );
			await expect( guest.locator( '.elementor-widget-shortcode input[name="your-email"]' ) ).toBeVisible();
			expect( await submitCf7( guest, url, 'Elementor Visitor', 'elementor.visitor@example.com' ) ).toBe( 'mail_sent' );
			await guest.context().close();
			await expect.poll( () => rows().length ).toBe( 1 );
			expect( rows()[ 0 ].source ).toBe( 'cf7' );
		} finally {
			wpCli( 'plugin deactivate elementor' );
		}
	} );
} );
