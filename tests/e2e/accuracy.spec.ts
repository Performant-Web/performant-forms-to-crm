import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { testsCli, wpCli } from './utils/debug-log';

// QUALITY §9 accuracy: every number and time the plugin states about the site (the status header, the Entries tab,
// the alert email, the privacy exporter, Copy diagnostics) is compared with a count taken outside the plugin's code
// path: `wp db query` on the entries table, the scheduler's own event list, WP-CLI's plugin and PHP versions.
// The CRM is the lab (no real CRM). The spec removes exactly what it inserts.
const SCREEN = '/wp-admin/tools.php?page=performant-forms-to-crm';
const TOKEN = 'pat-e2e-accuracy-token-xxxxxxxxxxxxxxxx';
const LAB = 'wp-content/mu-plugins/perfcrm-crm-lab.php';
const MAIL = 'wp-content/mu-plugins/perfcrm-mail-logger.php';
const MAIL_LOG = 'wp-content/perfcrm-mail.jsonl';
const E = '\\Performant\\FormsToCrm';
const DOMAIN = 'accuracy.example.invalid';
const ADA = `ada@${ DOMAIN }`;

let table = '';
let formId = '';
let ids: string[] = [];

/** One SQL statement through WP-CLI, tab-separated rows without a header. */
function sql( query: string ): string {
	return wpCli( `db query "${ query }" --skip-column-names` ).trim();
}

/** The count of a status, taken straight from the table. */
function dbCount( status: string ): number {
	return Number( sql( `SELECT COUNT(*) FROM ${ table } WHERE status='${ status }'` ) );
}

function dbTotal(): number {
	return Number( sql( `SELECT COUNT(*) FROM ${ table }` ) );
}

function insertRow( status: string, form: number, email: string, createdAgo: string, sentAgo: string | null, nextIn: string | null ): void {
	const sent = sentAgo ? `UTC_TIMESTAMP() - INTERVAL ${ sentAgo }` : 'NULL';
	const next = nextIn ? `UTC_TIMESTAMP() + INTERVAL ${ nextIn }` : 'NULL';
	sql(
		`INSERT INTO ${ table } (source, form_id, created, status, crm, email, payload, next_try, sent_at) VALUES ('cf7', ${ form }, UTC_TIMESTAMP() - INTERVAL ${ createdAgo }, '${ status }', 'hubspot', '${ email }', '{}', ${ next }, ${ sent })`
	);
}

const header = ( page: Page, colour: string ) => page.locator( `[data-perfcrm-status="${ colour }"]` );

/** The number in a sentence of the screen, e.g. "2 entries could not be delivered". */
function numberIn( text: string, pattern: RegExp ): number {
	const match = pattern.exec( text );
	expect( match, `"${ text }" should match ${ pattern }` ).not.toBeNull();
	return Number( match![ 1 ] );
}

async function diagnostics( page: Page ): Promise< Record< string, string > > {
	await page.goto( SCREEN );
	const text = await page.locator( '#perfcrm-diagnostics' ).inputValue();
	const out: Record< string, string > = {};
	for ( const line of text.split( '\n' ) ) {
		const at = line.indexOf( ': ' );
		if ( at > 0 && ! line.startsWith( ' ' ) ) {
			out[ line.slice( 0, at ) ] = line.slice( at + 2 );
		}
	}
	return out;
}

/** The mails the logger recorded, oldest first. */
function mails(): { to: string; subject: string; message: string }[] {
	const raw = testsCli( `cat ${ MAIL_LOG } 2>/dev/null || true` ).trim();
	return raw ? raw.split( '\n' ).map( ( line ) => JSON.parse( line ) ) : [];
}

/** The send job's next run in UTC, from the scheduler itself (WP-Cron, or Action Scheduler when the stack runs it). */
function schedulerNextRun(): string {
	const cron = JSON.parse( wpCli( 'cron event list --hook=perfcrm_job_send --fields=hook,next_run_gmt --format=json' ).trim() || '[]' );
	if ( cron.length ) {
		return String( cron[ 0 ].next_run_gmt );
	}
	const as = JSON.parse( wpCli( 'action-scheduler action list --hook=perfcrm_job_send --status=pending --fields=hook,scheduled_date --format=json' ).trim() || '[]' );
	return String( as[ 0 ]?.scheduled_date ?? '' ).replace( 'T', ' ' );
}

const toMinute = ( time: string ): string => time.slice( 0, 16 );

test.describe.configure( { mode: 'serial' } );

test.describe( 'Accuracy: what the plugin states about the site (QUALITY §9)', () => {
	let before = 0;

	test.beforeAll( () => {
		testsCli(
			`mkdir -p wp-content/mu-plugins && printf '%s\\n' '<?php' "require WP_PLUGIN_DIR . '/performant-forms-to-crm/tests/e2e/fixtures/crm-lab.php';" > ${ LAB } && cp wp-content/plugins/performant-forms-to-crm/tests/e2e/fixtures/mail-logger.php ${ MAIL } && rm -f ${ MAIL_LOG }`
		);
		testsCli( `printf '%s' '${ JSON.stringify( { queue: [ 'properties-200' ] } ) }' > wp-content/perfcrm-lab.json` );
		table = wpCli( `eval 'echo ${ E }\\Entries::table();'` ).trim();
		formId = wpCli( 'post list --post_type=wpcf7_contact_form --orderby=ID --order=ASC --field=ID --posts_per_page=1' ).trim();
		if ( '' === formId ) {
			formId = wpCli( `eval '$f = WPCF7_ContactForm::get_template(); $f->set_title( "Contact form 1" ); echo $f->save();'` ).trim();
		}
		// A clean slate, so the empty-state test can have an empty table (as screen.spec does).
		wpCli( 'option delete perfcrm_connection perfcrm_token perfcrm_fields perfcrm_mappings perfcrm_state perfcrm_settings perfcrm_accuracy_backup' );
		wpCli( `eval '${ E }\\Entries::delete_all();'` );
		before = dbTotal();

		// The known state: 3 sent (2 inside the 30-day window, 1 outside), 2 failed, 1 queued, 1 skipped; two forms.
		insertRow( 'sent', 1, ADA, '3 DAY', '1 DAY', null );
		insertRow( 'sent', 2, `bob@${ DOMAIN }`, '4 DAY', '2 DAY', null );
		insertRow( 'sent', 1, `bob@${ DOMAIN }`, '61 DAY', '60 DAY', null );
		insertRow( 'failed', 1, ADA, '1 DAY', null, null );
		insertRow( 'failed', 2, `carol@${ DOMAIN }`, '1 DAY', null, null );
		insertRow( 'queued', 1, ADA, '1 HOUR', null, '1 HOUR' );
		insertRow( 'skipped', 2, `dave@${ DOMAIN }`, '1 DAY', null, null );
		ids = sql( `SELECT id FROM ${ table } WHERE email LIKE '%@${ DOMAIN }' ORDER BY id` ).split( /\s+/ ).filter( Boolean );
	} );

	test.afterAll( () => {
		if ( ids.length ) {
			sql( `DELETE FROM ${ table } WHERE id IN (${ ids.join( ',' ) })` );
		}
		wpCli( 'cron event delete perfcrm_job_send' );
		testsCli( `rm -f ${ LAB } ${ MAIL } ${ MAIL_LOG } wp-content/perfcrm-lab.json wp-content/perfcrm-lab-requests.jsonl` );
		wpCli( 'option delete perfcrm_connection perfcrm_token perfcrm_fields perfcrm_mappings perfcrm_state perfcrm_settings perfcrm_accuracy_backup' );
		expect( dbTotal(), 'the entries table is back to its count before the spec' ).toBe( before );
		expect( testsCli( `ls ${ MAIL } 2>/dev/null || true` ).trim() ).toBe( '' );
		expect( wpCli( 'cron event list --hook=perfcrm_job_send --format=count' ).trim() ).toBe( '0' );
	} );

	test( 'the known state is what the table holds', () => {
		expect( ids ).toHaveLength( 7 );
		expect( dbTotal() ).toBe( before + 7 );
		expect( [ dbCount( 'sent' ), dbCount( 'failed' ), dbCount( 'queued' ), dbCount( 'skipped' ) ] ).toEqual( [ 3, 2, 1, 1 ] );
	} );

	test( 'connect, map a form, schedule the send job', async ( { page } ) => {
		await page.goto( SCREEN + '&tab=connection' );
		await page.getByLabel( 'HubSpot access token' ).fill( TOKEN );
		await page.getByRole( 'button', { name: 'Connect', exact: true } ).first().click();
		await expect( page.locator( '[data-perfcrm-notice]' ) ).toContainText( 'Connected to HubSpot.' );
		wpCli( `eval '${ E }\\Mappings::save( array( "source" => "cf7", "form_id" => ${ formId }, "email_field" => "your-email" ) );'` );
		wpCli( `eval '${ E }\\Core\\Jobs::schedule( "send", time() + 7200 );'` );
		expect( schedulerNextRun() ).not.toBe( '' );
	} );

	test( 'header and Entries tab: the undelivered count, and Resend all failed (N)', async ( { page } ) => {
		const expected = dbCount( 'failed' );
		expect( expected ).toBe( 2 );
		await page.goto( SCREEN + '&tab=forms' );
		const text = await header( page, 'red' ).innerText();
		expect( numberIn( text, /(\d+) entr(?:y|ies) could not be delivered/ ) ).toBe( expected );

		await page.goto( SCREEN + '&tab=entries' );
		const button = await page.getByRole( 'button', { name: /^Resend all failed \(\d+\)$/ } ).innerText();
		expect( numberIn( button, /\((\d+)\)/ ) ).toBe( dbCount( 'failed' ) );
	} );

	test( 'Copy diagnostics: counts, next run, plugin and PHP versions', async ( { page } ) => {
		const block = await diagnostics( page );
		const sourceCounts = [ 'queued', 'retry', 'failed', 'sent', 'skipped' ].map( ( status ) => `${ status } ${ dbCount( status ) }` ).join( ', ' );
		expect( block.Entries ).toBe( sourceCounts );
		expect( block[ 'Plugin version' ] ).toBe( wpCli( 'plugin get performant-forms-to-crm --field=version' ).trim() );
		expect( block.PHP ).toBe( wpCli( `eval 'echo PHP_VERSION;'` ).trim() );
		expect( toMinute( block[ 'Next run' ] ) ).toBe( toMinute( schedulerNextRun() ) );
	} );

	test( 'header: entries sent in the last 30 days (green)', async ( { page } ) => {
		// Green needs no failed row: park the two failed rows as skipped for this test, and put them back.
		const failedIds = sql( `SELECT id FROM ${ table } WHERE status='failed' AND email LIKE '%@${ DOMAIN }'` ).split( /\s+/ ).filter( Boolean );
		sql( `UPDATE ${ table } SET status='skipped' WHERE id IN (${ failedIds.join( ',' ) })` );
		try {
			const inWindow = Number( sql( `SELECT COUNT(*) FROM ${ table } WHERE status='sent' AND sent_at >= UTC_TIMESTAMP() - INTERVAL 30 DAY` ) );
			expect( inWindow ).toBe( 2 );
			await page.goto( SCREEN + '&tab=forms' );
			const text = await header( page, 'green' ).innerText();
			expect( numberIn( text, /(\d+) entr(?:y|ies) sent in the last/ ) ).toBe( inWindow );
			expect( numberIn( text, /sent in the last (\d+) days/ ) ).toBe( 30 );
		} finally {
			sql( `UPDATE ${ table } SET status='failed' WHERE id IN (${ failedIds.join( ',' ) })` );
		}
	} );

	test( 'header: entries waiting (connection broken)', async ( { page } ) => {
		wpCli( `eval 'update_option( "perfcrm_accuracy_backup", get_option( "perfcrm_connection" ) ); $c = get_option( "perfcrm_connection" ); $c["state"] = "broken"; $c["reason"] = "token"; update_option( "perfcrm_connection", $c );'` );
		try {
			const waiting = dbCount( 'queued' ) + dbCount( 'retry' );
			expect( waiting ).toBe( 1 );
			await page.goto( SCREEN + '&tab=forms' );
			const text = await header( page, 'red' ).innerText();
			expect( numberIn( text, /(\d+) entr(?:y is|ies are) waiting/ ) ).toBe( waiting );
		} finally {
			wpCli( `eval 'update_option( "perfcrm_connection", get_option( "perfcrm_accuracy_backup" ) ); delete_option( "perfcrm_accuracy_backup" );'` );
		}
	} );

	test( 'alert email: the count of entries not delivered, and the connection line', () => {
		wpCli( `eval 'update_option( "perfcrm_settings", array( "alert_on" => true, "alert_email" => "owner@${ DOMAIN }" ) );'` );
		const failed = dbCount( 'failed' );
		wpCli( `eval '${ E }\\Alert::after_batch( ${ failed }, false );'` );
		let sent = mails();
		expect( sent ).toHaveLength( 1 );
		expect( sent[ 0 ].to ).toBe( `owner@${ DOMAIN }` );
		expect( numberIn( sent[ 0 ].subject, /Forms to CRM: (\d+) entr(?:y|ies) (?:was|were) not delivered/ ) ).toBe( dbCount( 'failed' ) );
		expect( numberIn( sent[ 0 ].message, /^(\d+) entr(?:y|ies) could/ ) ).toBe( dbCount( 'failed' ) );

		// The daily limit allows one alert a day; clear it, then a newly broken connection.
		wpCli( `eval '$s = get_option( "perfcrm_state" ); unset( $s["last_alert"] ); update_option( "perfcrm_state", $s );'` );
		wpCli( `eval 'update_option( "perfcrm_accuracy_backup", get_option( "perfcrm_connection" ) ); $c = get_option( "perfcrm_connection" ); $c["state"] = "broken"; $c["reason"] = "token"; update_option( "perfcrm_connection", $c ); ${ E }\\Alert::after_batch( 0, true ); update_option( "perfcrm_connection", get_option( "perfcrm_accuracy_backup" ) ); delete_option( "perfcrm_accuracy_backup" );'` );
		sent = mails();
		expect( sent ).toHaveLength( 2 );
		expect( sent[ 1 ].subject ).toContain( 'the connection to HubSpot needs attention' );
		expect( numberIn( sent[ 1 ].message, /(\d+) entr(?:y is|ies are) waiting/ ) ).toBe( dbCount( 'queued' ) + dbCount( 'retry' ) );
	} );

	test( 'privacy exporter: one item per row of the address', () => {
		const expected = Number( sql( `SELECT COUNT(*) FROM ${ table } WHERE email='${ ADA }'` ) );
		expect( expected ).toBe( 3 );
		const items = wpCli(
			`eval '$n = 0; foreach ( apply_filters( "wp_privacy_personal_data_exporters", array() ) as $e ) { if ( "Forms to CRM entries" === ( $e["exporter_friendly_name"] ?? "" ) ) { $r = call_user_func( $e["callback"], "${ ADA }", 1 ); $n += count( $r["data"] ); } } echo $n;'`
		).trim();
		expect( Number( items ) ).toBe( expected );
	} );

	test( 'empty table: no undelivered line, no Resend all failed, and the source count is 0', async ( { page } ) => {
		sql( `DELETE FROM ${ table } WHERE id IN (${ ids.join( ',' ) })` );
		ids = [];
		expect( dbTotal() ).toBe( 0 );
		expect( dbCount( 'failed' ) ).toBe( 0 );
		await page.goto( SCREEN + '&tab=entries' );
		await expect( page.locator( '[data-perfcrm-status="red"]' ) ).toHaveCount( 0 );
		await expect( page.getByText( /could not be delivered/ ) ).toHaveCount( 0 );
		await expect( page.getByRole( 'button', { name: /Resend all failed/ } ) ).toHaveCount( 0 );
		const text = await header( page, 'green' ).innerText();
		expect( numberIn( text, /(\d+) entr(?:y|ies) sent in the last/ ) ).toBe( 0 );
	} );
} );
