import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { APIRequestContext, Browser } from '@playwright/test';
import { securityProbe, wpCli } from '../utils/debug-log';
import { submitLoginForm } from '../utils/login';
import { setPluginStatus } from '../utils/main-flow';

// Org pain suite, security (QUALITY §3, SPEC §13): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. An empty plugin has none. The
// PR that adds one (a REST route, an admin-ajax or admin-post action) lists it here and adds its
// refusals: anonymous, a subscriber with their own valid nonce, and the administrator with a missing
// or wrong one. tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a user's
// own nonce for an action (`nonce_for`).
// WordPress lists the namespace's own index route (`/performant-crm/v1`) once a route is registered under it.
const REST: string[] = [ '/performant-crm/v1', '/performant-crm/v1/connection', '/performant-crm/v1/fields/refresh',
	'/performant-crm/v1/status',
	'/performant-crm/v1/send',
	'/performant-crm/v1/entries/resend',
	'/performant-crm/v1/entries/delete',
	'/performant-crm/v1/settings',
	'/performant-crm/v1/mappings',
	'/performant-crm/v1/mappings/(?P<source>[a-z0-9_-]+)/(?P<form_id>\\d+)',
	'/performant-crm/v1/forms/(?P<source>[a-z0-9_-]+)/(?P<form_id>\\d+)/fields',
];
const AJAX: string[] = [];
const ADMIN_POST: string[] = [];

// Each route that changes something, with a body that would pass its own checks.
const CALLS: { method: 'POST' | 'DELETE'; path: string; data?: Record< string, unknown > }[] = [
	{ method: 'POST', path: '/connection', data: { crm: 'hubspot', token: 'e2e-test-token-xxxxxxxxxxxxxxxx' } },
	{ method: 'DELETE', path: '/connection' },
	{ method: 'POST', path: '/fields/refresh' },
	{ method: 'POST', path: '/send' },
	{ method: 'POST', path: '/entries/resend', data: { failed: true } },
	{ method: 'POST', path: '/entries/delete', data: { failed: true } },
	{ method: 'POST', path: '/settings', data: { retention_days: 7 } },
	{ method: 'POST', path: '/mappings', data: { source: 'cf7', form_id: 1, email_field: 'your-email', pairs: [] } },
	{ method: 'DELETE', path: '/mappings/cf7/1' },
];

const SUBSCRIBER = { username: 'perfcrm-e2e-subscriber', email: 'perfcrm-e2e-subscriber@example.com', password: 'perfcrm-e2e-Pass-1' };

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };

async function callAll( request: APIRequestContext, nonce: string | null ): Promise< number[] > {
	const statuses: number[] = [];
	for ( const call of CALLS ) {
		const response = await request.fetch( `/wp-json/performant-crm/v1${ call.path }`, {
			method: call.method,
			data: call.data,
			headers: null === nonce ? {} : { 'X-WP-Nonce': nonce },
		} );
		expect( await response.text(), 'no token in a refusal' ).not.toContain( 'e2e-test-token-xxxx' );
		statuses.push( response.status() );
	}
	return statuses;
}

async function freshContext( browser: Browser ) {
	return browser.newContext( { storageState: { cookies: [], origins: [] } } );
}

function connectionStored(): boolean {
	return '0' !== wpCli( 'option list --search=perfcrm_token --format=count' ).trim();
}

test.describe( 'Org pain suite: our entry points', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
	} );

	test.afterAll( () => securityProbe( 'off' ) );

	test( 'are the ones this spec checks', async ( { page } ) => {
		const response = await page.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe' );
		expect( response.status(), 'the security probe answers' ).toBe( 200 );
		const found = ( await response.json() ) as Probe;
		expect( found.rest, 'REST routes of ours (add them to this spec)' ).toEqual( REST );
		expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
		expect( found.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
	} );

	test( 'REST routes refuse anonymous users', async ( { browser } ) => {
		const context = await freshContext( browser );
		expect( await callAll( context.request, null ) ).toEqual( [ 401, 401, 401, 401, 401, 401, 401, 401, 401 ] );
		await context.close();
		expect( connectionStored() ).toBe( false );
	} );

	test( 'REST routes refuse the administrator without a valid nonce', async ( { page } ) => {
		// Without a nonce, WordPress treats the cookie as no login at all.
		expect( await callAll( page.request, null ) ).toEqual( [ 401, 401, 401, 401, 401, 401, 401, 401, 401 ] );
		expect( await callAll( page.request, 'not-a-nonce' ) ).toEqual( [ 403, 403, 403, 403, 403, 403, 403, 403, 403 ] );
		expect( connectionStored() ).toBe( false );
	} );

	test( 'REST routes refuse a subscriber with their own nonce', async ( { browser, requestUtils } ) => {
		const user = await requestUtils.createUser( { ...SUBSCRIBER, roles: [ 'subscriber' ] } );
		const context = await freshContext( browser );
		try {
			const page = await context.newPage();
			await submitLoginForm( page, SUBSCRIBER.username, SUBSCRIBER.password );
			const probe = await page.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=wp_rest' );
			const { nonce } = ( await probe.json() ) as Probe;
			expect( nonce ).not.toBe( '' );
			expect( await callAll( page.request, nonce ) ).toEqual( [ 403, 403, 403, 403, 403, 403, 403, 403, 403 ] );
			expect( connectionStored() ).toBe( false );
		} finally {
			await context.close();
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/users/${ user.id }`, params: { force: true, reassign: 1 } } );
		}
	} );
} );
