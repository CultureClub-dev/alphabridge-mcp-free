// The choice of the app in «Connect your AI» on «AI Connection»
// (assets/admin.js, O1): one part shows, the choice is remembered in this
// browser, a choice the card no longer offers («other», before O1) falls
// back to Claude, and an address that names a block inside a part
// (#ab-oauth-claude, #ab-oauth-chatgpt — where a save, «Let apps sign in»,
// «Check again» or the link under the status line lands) shows that part
// whatever was remembered. Then T8 of O1: «Switch on» stays locked until the
// one box is ticked, and an address or a link to a part under «More
// settings» unfolds it. Runs the real script in a small in-memory stand-in
// for the DOM: node tests/admin-js-test.mjs
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';
import vm from 'node:vm';
import assert from 'node:assert/strict';

const code    = readFileSync( join( dirname( fileURLToPath( import.meta.url ) ), '..', 'assets', 'admin.js' ), 'utf8' );
const CLIENTS = [ 'claude', 'chatgpt', 'cursor' ];

/** One run of admin.js on a card with the three parts, the two blocks the
 * addresses name, a remembered choice and an address. */
function run( { stored = null, hash = '', storageBlocked = false } ) {
	const listeners = {};
	const el = ( attrs, parent = null ) => ( {
		attrs,
		parent,
		hidden: 'hidden' in attrs,
		getAttribute( k ) { return k in this.attrs ? this.attrs[ k ] : null; },
		setAttribute( k, v ) { this.attrs[ k ] = String( v ); },
		closest( sel ) {
			if ( '.ab-panel' === sel ) { return 'data-panel' in this.attrs ? this : this.parent; }
			if ( '.ab-client' === sel ) { return 'data-client' in this.attrs ? this : null; }
			return null;
		},
	} );
	const buttons = CLIENTS.map( ( c ) => el( { 'data-client': c, 'aria-pressed': 'claude' === c ? 'true' : 'false' } ) );
	const panels  = CLIENTS.map( ( c ) => el( 'claude' === c ? { 'data-panel': c } : { 'data-panel': c, hidden: '' } ) );
	const byId    = {
		'ab-oauth-claude':  el( { id: 'ab-oauth-claude' }, panels[ 0 ] ),
		'ab-oauth-chatgpt': el( { id: 'ab-oauth-chatgpt' }, panels[ 1 ] ),
		// Under «More settings», in no part.
		'ab-url-auth':      el( { id: 'ab-url-auth' } ),
	};
	const document = {
		addEventListener( kind, fn ) { ( listeners[ kind ] = listeners[ kind ] || [] ).push( fn ); },
		querySelector() { return null; },
		querySelectorAll( q ) {
			if ( '.ab-client' === q ) { return buttons; }
			if ( '.ab-panel' === q ) { return panels; }
			return [];
		},
		getElementById( id ) { return byId[ id ] || null; },
	};
	let remembered = stored;
	const window = {
		location: { hash },
		localStorage: {
			getItem() { if ( storageBlocked ) { throw new Error( 'blocked' ); } return remembered; },
			setItem( k, v ) { if ( storageBlocked ) { throw new Error( 'blocked' ); } remembered = v; },
		},
		addEventListener() {},
	};
	vm.runInNewContext( code, { document, window, console } );

	const shown = () => {
		const visible = panels.filter( ( p ) => ! p.hidden ).map( ( p ) => p.attrs[ 'data-panel' ] );
		const pressed = buttons.filter( ( b ) => 'true' === b.attrs[ 'aria-pressed' ] ).map( ( b ) => b.attrs[ 'data-client' ] );
		assert.equal( visible.length, 1, 'exactly one part shows' );
		assert.deepEqual( pressed, visible, 'the pressed button is the part shown' );
		return visible[ 0 ];
	};
	const click = ( client ) => {
		for ( const fn of listeners.click || [] ) {
			fn( { target: buttons[ CLIENTS.indexOf( client ) ], preventDefault() {} } );
		}
	};
	return { shown, click, remembered: () => remembered };
}

let cases = 0;
const expectStart = ( stored, hash, storageBlocked ) => {
	let expected = ! storageBlocked && CLIENTS.includes( stored ) ? stored : 'claude';
	if ( '#ab-oauth-claude' === hash ) { expected = 'claude'; }
	if ( '#ab-oauth-chatgpt' === hash ) { expected = 'chatgpt'; }
	return expected;
};

for ( const storageBlocked of [ false, true ] ) {
	for ( const stored of [ null, 'claude', 'chatgpt', 'cursor', 'other', 'elsewhere' ] ) {
		for ( const hash of [ '', '#ab-oauth-claude', '#ab-oauth-chatgpt', '#ab-url-auth', '#unknown' ] ) {
			const page = run( { stored, hash, storageBlocked } );
			const want = expectStart( stored, hash, storageBlocked );
			assert.equal( page.shown(), want, `start: stored=${ stored } hash=${ hash } blocked=${ storageBlocked }` );
			cases++;
			// Every click shows that part and, where storage works, remembers it.
			for ( const client of CLIENTS ) {
				page.click( client );
				assert.equal( page.shown(), client, `click ${ client }` );
				if ( ! storageBlocked ) {
					assert.equal( page.remembered(), client, 'remembered' );
				}
				cases++;
			}
		}
	}
}

/* ---- T8 of O1 on a stand-in of «AI Connection»: the switch, the card with
 * its three parts and «More settings» with its three folded rows, as
 * AB_MCP_Admin draws them (AIConnectionPageTest). ---- */
function runConnectionPage( { hash = '', stored = null } ) {
	const docListeners = {};
	const simple = ( one ) => {
		const m = /^([a-z]+)?((?:#[\w-]+|\.[\w-]+|\[[\w-]+(?:\^?="[^"]*")?\])*)$/i.exec( one );
		if ( ! m ) {
			throw new Error( 'selector not supported by the stand-in: ' + one );
		}
		const parts = m[ 2 ].match( /#[\w-]+|\.[\w-]+|\[[^\]]+\]/g ) || [];
		return ( n ) => ( ! m[ 1 ] || n.tagName === m[ 1 ].toUpperCase() ) && parts.every( ( p ) => {
			if ( '#' === p[ 0 ] ) { return n.attrs.id === p.slice( 1 ); }
			if ( '.' === p[ 0 ] ) { return ( n.attrs.class || '' ).split( ' ' ).includes( p.slice( 1 ) ); }
			const a = /^\[([\w-]+)(?:(\^?)="([^"]*)")?\]$/.exec( p );
			if ( ! ( a[ 1 ] in n.attrs ) ) { return false; }
			if ( undefined === a[ 3 ] ) { return true; }
			return a[ 2 ] ? String( n.attrs[ a[ 1 ] ] ).startsWith( a[ 3 ] ) : String( n.attrs[ a[ 1 ] ] ) === a[ 3 ];
		} );
	};
	const matches = ( n, sel ) => sel.split( ',' ).some( ( complex ) => {
		const chain = complex.trim().split( /\s*>\s*|\s+/ ).map( simple );
		if ( ! chain[ chain.length - 1 ]( n ) ) { return false; }
		let i = chain.length - 2;
		for ( let up = n.parentElement; up && i >= 0; up = up.parentElement ) {
			if ( up.attrs && chain[ i ]( up ) ) { i--; }
		}
		return i < 0;
	} );
	const node = ( tagName, attrs = {}, children = [] ) => {
		const n = {
			tagName, attrs, children, parentElement: null, hidden: 'hidden' in attrs, open: 'open' in attrs,
			value: attrs.value || '', textContent: '', checked: false, disabled: false, dataset: {}, listeners: {},
			classList: {
				contains: ( c ) => ( attrs.class || '' ).split( ' ' ).includes( c ),
				add: ( c ) => { if ( ! ( attrs.class || '' ).split( ' ' ).includes( c ) ) { attrs.class = ( ( attrs.class || '' ) + ' ' + c ).trim(); } },
				remove: ( c ) => { attrs.class = ( attrs.class || '' ).split( ' ' ).filter( ( x ) => x !== c ).join( ' ' ); },
				toggle() {},
			},
			getAttribute( k ) { return k in this.attrs ? this.attrs[ k ] : null; },
			setAttribute( k, v ) { this.attrs[ k ] = String( v ); },
			addEventListener( kind, fn ) { ( this.listeners[ kind ] = this.listeners[ kind ] || [] ).push( fn ); },
			dispatch( kind, extra = {} ) {
				const e = { type: kind, target: this, defaultPrevented: false, preventDefault() { this.defaultPrevented = true; }, ...extra };
				for ( let c = this; c; c = c.parentElement ) {
					for ( const fn of c.listeners[ kind ] || [] ) { fn( e ); }
				}
				for ( const fn of docListeners[ kind ] || [] ) { fn( e ); }
				return e;
			},
			focus() { document.activeElement = this; },
			contains( other ) { for ( let c = other; c; c = c.parentElement ) { if ( c === this ) { return true; } } return false; },
			matches( sel ) { return matches( this, sel ); },
			closest( sel ) { for ( let c = this; c && c.attrs; c = c.parentElement ) { if ( matches( c, sel ) ) { return c; } } return null; },
			all() { return this.children.flatMap( ( c ) => [ c, ...c.all() ] ); },
			querySelector( sel ) { return this.all().find( ( c ) => matches( c, sel ) ) || null; },
			querySelectorAll( sel ) { return this.all().filter( ( c ) => matches( c, sel ) ); },
			scrollIntoView() { this.scrolled = true; },
		};
		for ( const c of children ) { c.parentElement = n; }
		return n;
	};
	// The switch and its one box.
	const sw     = node( 'BUTTON', { type: 'submit', form: 'ab-mode-form', class: 'ab-power', role: 'switch', 'aria-checked': 'false', 'aria-expanded': 'false' } );
	const box    = node( 'INPUT', { type: 'checkbox', name: 'confirm_full', value: '1', required: '' } );
	const go     = node( 'BUTTON', { type: 'submit', class: 'ab-btn ab-mode__go' } );
	const cancel = node( 'BUTTON', { type: 'button', class: 'ab-btn ab-btn--ghost ab-mode__cancel', hidden: '' } );
	const dlg    = node( 'DIV', { class: 'ab-mode__dialog', id: 'ab-mode-confirm' }, [ node( 'LABEL', { class: 'ab-mode__confirm' }, [ box ] ), node( 'P', { class: 'ab-mode__actions' }, [ go, cancel ] ) ] );
	const form   = node( 'FORM', { method: 'post', class: 'ab-mode__form', id: 'ab-mode-form' }, [ dlg ] );
	const mode   = node( 'SECTION', { class: 'ab-mode ab-mode--read', id: 'ab-mode' }, [ node( 'DIV', { class: 'ab-mode__head' }, [ sw ] ), form ] );
	// The card: the three apps and their parts.
	const buttons = CLIENTS.map( ( c ) => node( 'BUTTON', { type: 'button', class: 'ab-client', 'data-client': c, 'aria-pressed': 'claude' === c ? 'true' : 'false' } ) );
	const panels  = CLIENTS.map( ( c ) => node( 'DIV', Object.assign( { class: 'ab-panel', id: 'ab-panel-' + c, 'data-panel': c }, 'claude' === c ? {} : { hidden: '' } ), 'cursor' === c ? [ node( 'A', { class: 'ab-more', href: '#ab-token' } ) ] : [ node( 'DIV', { class: 'ab-signin-part', id: 'ab-oauth-' + c } ) ] ) );
	const connect = node( 'DIV', { class: 'ab-card ab-connect', id: 'ab-connect' }, [ node( 'DIV', { class: 'ab-clients' }, buttons ), ...panels ] );
	// «More settings», open, with its three folded rows.
	const row = ( inner ) => node( 'DETAILS', { class: 'ab-moreset__row' }, [ node( 'SUMMARY', { class: 'ab-moreset__head' } ), node( 'DIV', { class: 'ab-moreset__body' }, inner ) ] );
	const tool    = node( 'DIV', { class: 'ab-tool-row', id: 'ab-tool-wp_list_posts' } );
	const reveal  = node( 'DIV', { class: 'ab-reveal', hidden: '' } );
	const rows    = [
		row( [ node( 'DIV', { class: 'ab-card ab-doctor', id: 'ab-doctor' } ), node( 'SECTION', { class: 'ab-setting', id: 'ab-signin' } ) ] ),
		row( [ node( 'SECTION', { class: 'ab-card ab-fine', id: 'ab-fine' }, [ tool ] ) ] ),
		row( [ node( 'DIV', { class: 'ab-token', id: 'ab-token' } ), reveal, node( 'SECTION', { class: 'ab-setting', id: 'ab-url-auth' } ) ] ),
	];
	const more = node( 'DETAILS', { class: 'ab-moreset', id: 'ab-more-settings', open: '' }, [ node( 'SUMMARY', { class: 'ab-moreset__summary' } ), node( 'DIV', { class: 'ab-moreset__rows' }, rows ) ] );
	const rotate = node( 'BUTTON', { type: 'button', class: 'ab-btn ab-btn--ghost ab-btn--sm ab-rotate', 'data-hash': 'h1', 'data-confirm': 'Rotate?' } );
	const conns  = node( 'DIV', { class: 'ab-card ab-connections', id: 'ab-connections' }, [ rotate ] );
	const body   = node( 'BODY', {}, [ node( 'DIV', { class: 'wrap ab-mcp' }, [ node( 'H1' ), node( 'HR', { class: 'wp-header-end' } ), node( 'DIV', { class: 'ab-main' }, [ mode, connect, conns, more ] ) ] ) ] );
	const document = {
		body,
		activeElement: body,
		addEventListener( kind, fn ) { ( docListeners[ kind ] = docListeners[ kind ] || [] ).push( fn ); },
		querySelector( sel ) { return body.querySelector( sel ); },
		querySelectorAll( sel ) { return body.querySelectorAll( sel ); },
		getElementById( id ) { return body.all().find( ( c ) => c.attrs.id === id ) || null; },
	};
	const window = {
		abMcpAdmin: { ajaxUrl: 'https://example.test/wp-admin/admin-ajax.php', nonce: 'n', screen: 'connection', stagingAnchors: [], stagingUrl: '' },
		location: { hash, replace() {} },
		localStorage: { getItem() { return stored; }, setItem( k, v ) { stored = v; } },
		addEventListener() {},
		FormData: class { constructor() { this.fields = {}; } append( k, v ) { this.fields[ k ] = v; } },
		fetch() { return Promise.resolve( { json: () => Promise.resolve( { success: true, data: { token: 'tok', endpoint: 'https://example.test/wp-json/mcp', pathAuth: false } } ) } ); },
		alert( msg ) { throw new Error( 'alert: ' + msg ); },
		confirm() { return true; },
	};
	vm.runInNewContext( code, { document, window, console, navigator: {}, setTimeout } );
	const visible = () => panels.filter( ( p ) => ! p.hidden ).map( ( p ) => p.attrs[ 'data-panel' ] );
	return { sw, box, go, cancel, dlg, form, buttons, panels, rows, more, tool, reveal, rotate, visible, document };
}

{
	// The choice shows exactly one part, Claude first; «other» of before falls back.
	for ( const stored of [ null, 'other', 'chatgpt' ] ) {
		const page = runConnectionPage( { stored } );
		assert.deepEqual( page.visible(), [ 'other' === stored || null === stored ? 'claude' : stored ], `stored ${ stored }` );
		for ( const b of page.buttons ) {
			b.dispatch( 'click' );
			assert.deepEqual( page.visible(), [ b.attrs[ 'data-client' ] ], 'one part after a click' );
		}
		cases++;
	}
}
{
	// «Switch on» is locked until the one box is ticked.
	const page = runConnectionPage( {} );
	assert.equal( page.dlg.hidden, true, 'the box waits folded under the switch' );
	assert.equal( page.cancel.hidden, false, '«Cancel» shows with the script' );
	page.sw.dispatch( 'click' );
	assert.equal( page.dlg.hidden, false, 'the switch unfolds the box' );
	assert.equal( page.sw.attrs[ 'aria-expanded' ], 'true' );
	assert.equal( page.box.checked, false );
	assert.equal( page.go.disabled, true, '«Switch on» locked without the box' );
	page.box.checked = true;
	page.box.dispatch( 'change' );
	assert.equal( page.go.disabled, false, 'ticked: «Switch on» works' );
	page.box.checked = false;
	page.box.dispatch( 'change' );
	assert.equal( page.go.disabled, true, 'unticked again: locked again' );
	assert.equal( page.form.dispatch( 'submit' ).defaultPrevented, true, 'without the box the form is not sent' );
	page.box.checked = true;
	page.box.dispatch( 'change' );
	assert.equal( page.form.dispatch( 'submit' ).defaultPrevented, false, 'with it, it is' );
	page.cancel.dispatch( 'click' );
	assert.equal( page.dlg.hidden, true, '«Cancel» folds it' );
	cases++;
}
{
	// An address naming a part under «More settings» opens its row.
	for ( const [ hash, i ] of [ [ '#ab-fine', 1 ], [ '#ab-tool-wp_list_posts', 1 ], [ '#ab-url-auth', 2 ], [ '#ab-signin', 0 ], [ '#ab-doctor', 0 ] ] ) {
		const page = runConnectionPage( { hash } );
		assert.equal( page.rows[ i ].open, true, hash + ' opens its row' );
		assert.equal( page.rows.filter( ( r ) => r.open ).length, 1, hash + ': only that row' );
		assert.equal( page.more.open, true );
		cases++;
	}
	const page = runConnectionPage( {} );
	assert.equal( page.rows.filter( ( r ) => r.open ).length, 0, 'without an address every row is folded' );
	// The link «Address with token» in Cursor's part opens the row.
	page.buttons[ 2 ].dispatch( 'click' );
	page.panels[ 2 ].children[ 0 ].dispatch( 'click' );
	assert.equal( page.rows[ 2 ].open, true, 'the link to the token form opens its row' );
	cases++;
}
{
	// A token shows once: rotated under «Your connections», the reveal opens
	// its folded row «Address with token», or the token would be lost.
	const page = runConnectionPage( {} );
	assert.equal( page.rows[ 2 ].open, false );
	page.rotate.dispatch( 'click' );
	await new Promise( ( r ) => setTimeout( r, 0 ) );
	assert.equal( page.reveal.hidden, false, 'the reveal shows' );
	assert.equal( page.rows[ 2 ].open, true, 'in its opened row' );
	assert.equal( page.reveal.scrolled, true, 'and is scrolled to' );
	cases++;
}
/* ---- A copy button («Copy link and password» of the card «Show the copy to
 * someone», and every other) says «Copied» only once the text is on the
 * clipboard: over navigator.clipboard, and where that is missing (a copy
 * without https) or refuses, the way of before (execCommand). Where both
 * fail it keeps its name. A second click while it says so does not leave
 * «Copied» there for good. ---- */
async function runCopy( { clipboard = null, command = false, clicks = 1, attrs = { 'data-copy': 'https://copy.example.test/\nPassword: a-b' }, card = true, back = null, clock = null } ) {
	const listeners = {};
	const timers    = [];
	const written   = [];
	const said      = [];
	const page      = [];
	const reloads   = [];
	const onWindow  = {};
	let label = 'Copy link and password';
	const button = {
		get textContent() { return label; },
		set textContent( t ) { label = t; said.push( t ); },
		getAttribute( k ) { return k in attrs ? attrs[ k ] : null; },
		closest( sel ) { return '.ab-copy' === sel ? this : null; },
		focus() {},
	};
	const document = {
		addEventListener( kind, fn ) { ( listeners[ kind ] = listeners[ kind ] || [] ).push( fn ); },
		querySelector( sel ) { return card && '.ab-share' === sel ? {} : null; },
		querySelectorAll() { return []; },
		getElementById() { return null; },
		createElement() { return { style: {}, value: '', setAttribute() {}, select() { this.selected = true; } }; },
		execCommand( what ) {
			if ( 'throw' === command ) { throw new Error( 'refused' ); }
			if ( command && 'copy' === what && 1 === page.length && page[ 0 ].selected ) { written.push( page[ 0 ].value ); }
			return command;
		},
		body: { appendChild( el ) { page.push( el ); }, removeChild( el ) { page.splice( page.indexOf( el ), 1 ); } },
	};
	const navigator = null === clipboard ? {} : { clipboard: { writeText( text ) { if ( clipboard ) { written.push( text ); return Promise.resolve(); } return Promise.reject( new Error( 'refused' ) ); } } };
	const window = {
		abMcpAdmin: { copied: 'Copied' },
		location: { hash: '', reload() { reloads.push( true ); } },
		localStorage: { getItem() { return null; }, setItem() {} },
		addEventListener( kind, fn ) { ( onWindow[ kind ] = onWindow[ kind ] || [] ).push( fn ); },
	};
	// The clock of the person's computer, in seconds: at the load and at the click.
	const at = null === clock ? {} : { Date: { now: () => clock[ 0 ] * 1000 } };
	vm.runInNewContext( code, { document, window, console, navigator, ...at, setTimeout( fn ) { timers.push( fn ); return timers.length; } } );
	timers.length = 0;
	if ( null !== clock ) {
		clock = [ clock[ 1 ] ];
	}
	if ( null !== back ) {
		( onWindow.pageshow || [] ).forEach( ( fn ) => fn( { persisted: back } ) );
	}
	for ( let i = 0; i < clicks; i++ ) {
		for ( const fn of listeners.click || [] ) {
			fn( { target: button, preventDefault() {} } );
		}
		await new Promise( ( r ) => setTimeout( r, 0 ) );
	}
	timers.forEach( ( fn ) => fn() );
	return { written, said, label, left: page.length, reloads: reloads.length };
}

for ( const [ name, how, copied ] of [
	[ 'the clipboard takes it', { clipboard: true }, true ],
	[ 'no clipboard on http, the way of before works', { command: true }, true ],
	[ 'the clipboard refuses, the way of before works', { clipboard: false, command: true }, true ],
	[ 'no clipboard, and the way of before fails', { command: false }, false ],
	[ 'the clipboard refuses, and the way of before throws', { clipboard: false, command: 'throw' }, false ],
	[ 'nothing to copy', { clipboard: true, command: true, attrs: {} }, false ],
] ) {
	const out = await runCopy( how );
	assert.deepEqual( out.written, copied ? [ 'https://copy.example.test/\nPassword: a-b' ] : [], name + ': link and password, in two lines' );
	assert.deepEqual( out.said, copied ? [ 'Copied', 'Copy link and password' ] : [], name + ': «Copied» only once it is' );
	assert.equal( out.label, 'Copy link and password', name );
	assert.equal( out.left, 0, name + ': nothing left on the page' );
	cases++;
}
{
	const out = await runCopy( { clipboard: true, clicks: 2 } );
	assert.equal( out.written.length, 2 );
	assert.equal( out.label, 'Copy link and password', 'two quick clicks: the button gets its name back' );
	cases++;
}
// The seconds the sharing has left as the server gave the page (data-left): once as many have passed since, nothing is
// copied and the page is loaded anew, so the card says what stands now; before, it copies as ever. The clock of the
// computer may be wrong by days: only the time that passed on it counts.
const server = Math.floor( Date.now() / 1000 );
const DAYS   = 2 * 86400;
for ( const [ name, off ] of [ [ 'the clock is right', 0 ], [ 'the clock is two days ahead', DAYS ], [ 'the clock is two days behind', -DAYS ] ] ) {
	for ( const [ when, passed, ends ] of [ [ 'at once', 0, false ], [ 'a second before the end', 3599, false ], [ 'at the end', 3600, true ], [ 'days after', DAYS, true ] ] ) {
		const attrs = { 'data-copy': 'https://copy.example.test/\nPassword: a-b', 'data-left': '3600' };
		const out   = await runCopy( { clipboard: true, command: true, attrs, clock: [ server + off, server + off + passed ] } );
		assert.deepEqual( [ out.written.length, out.said.length, out.reloads ], ends ? [ 0, 0, 1 ] : [ 1, 2, 0 ], name + ', ' + when );
		cases++;
	}
}
// The page back from the cache of the browser shows a password of before: loaded anew where the card stands, nowhere else.
for ( const [ name, how, reloads ] of [
	[ 'back from the cache', { back: true }, 1 ],
	[ 'loaded as usual', { back: false }, 0 ],
	[ 'back, without the card', { back: true, card: false }, 0 ],
] ) {
	assert.equal( ( await runCopy( { clicks: 0, ...how } ) ).reloads, reloads, name );
	cases++;
}

/* ---- The card «Staging»: its details element folds by itself; a click on
 * its summary also keeps the choice for this user over ajax (folded=1 when
 * it was open, 0 when it was folded). A click elsewhere sends nothing, and
 * an address naming a part inside the folded card opens it without
 * changing what is kept. ---- */
async function runCard( { hash = '', open = true } ) {
	const listeners = {};
	const sent = [];
	const mk = ( tagName, attrs, parent ) => ( {
		tagName, attrs, parentElement: parent, hidden: false, open: false,
		classList: { contains: ( c ) => ( attrs.class || '' ).split( ' ' ).includes( c ) },
		getAttribute( k ) { return k in this.attrs ? this.attrs[ k ] : null; },
		closest( sel ) {
			for ( let c = this; c; c = c.parentElement ) {
				if ( sel.startsWith( '.' ) && ! sel.includes( ',' ) && c.classList.contains( sel.slice( 1 ) ) ) { return c; }
			}
			return null;
		},
		scrollIntoView() {},
	} );
	const body    = mk( 'BODY', {}, null );
	const card    = mk( 'SECTION', { id: 'ab-staging-card', class: 'ab-card ab-staging-card' }, body );
	const details = mk( 'DETAILS', { class: 'ab-staging-card__fold' }, card );
	details.open  = open;
	const summary = mk( 'SUMMARY', { class: 'ab-staging-card__summary' }, details );
	const part    = mk( 'DIV', { id: 'ab-staging-first', class: 'ab-staging ab-staging-first' }, details );
	const title   = mk( 'H2', { class: 'ab-card__title' }, card );
	const byId    = { 'ab-staging-card': card, 'ab-staging-first': part };
	const document = {
		body,
		addEventListener( kind, fn ) { ( listeners[ kind ] = listeners[ kind ] || [] ).push( fn ); },
		querySelector() { return null; },
		querySelectorAll() { return []; },
		getElementById( id ) { return byId[ id ] || null; },
	};
	const window = {
		abMcpAdmin: { ajaxUrl: 'https://example.test/wp-admin/admin-ajax.php', nonce: 'n' },
		location: { hash },
		localStorage: { getItem() { return null; }, setItem() {} },
		addEventListener() {},
		FormData: class { constructor() { this.fields = {}; } append( k, v ) { this.fields[ k ] = v; } },
		fetch( url, init ) { sent.push( { url, body: init.body.fields } ); return Promise.resolve( { json: () => Promise.resolve( { success: true, data: {} } ) } ); },
		alert( msg ) { throw new Error( 'alert: ' + msg ); },
	};
	vm.runInNewContext( code, { document, window, console } );
	const click = async ( target ) => {
		for ( const fn of listeners.click || [] ) {
			fn( { target, preventDefault() {} } );
		}
		await new Promise( ( r ) => setTimeout( r, 0 ) );
	};
	return { details, summary, title, sent, click };
}

{
	const page = await runCard( { open: true } );
	await page.click( page.summary );
	assert.deepEqual( page.sent.map( ( s ) => s.body ), [ { action: 'ab_mcp_staging_card', nonce: 'n', folded: '1' } ], 'open, a click folds it and keeps that' );
	assert.equal( page.sent[ 0 ].url, 'https://example.test/wp-admin/admin-ajax.php' );
	page.details.open = false; // The browser folds the details element itself.
	await page.click( page.summary );
	assert.deepEqual( page.sent[ 1 ].body, { action: 'ab_mcp_staging_card', nonce: 'n', folded: '0' }, 'folded, a click unfolds it' );
	await page.click( page.title );
	assert.equal( page.sent.length, 2, 'a click elsewhere keeps nothing' );
	cases++;
}
{
	const page = await runCard( { open: false, hash: '#ab-staging-first' } );
	assert.equal( page.details.open, true, 'an address naming a part inside opens the folded card' );
	assert.equal( page.sent.length, 0, 'and changes nothing kept' );
	cases++;
}
{
	const page = await runCard( { open: false, hash: '#ab-elsewhere' } );
	assert.equal( page.details.open, false, 'another address leaves it folded' );
	assert.equal( page.sent.length, 0 );
	cases++;
}

/* ---- An anchor of the card «Staging» on «AI Connection» (since 4.16.0):
 * the server leads an address of the page before 4.16.0 on to «AI
 * Connection» and never sees the anchor (…alphabridge-mcp#ab-preview). The
 * script goes on to «Staging» with the same anchor, with location.replace(),
 * when the anchor is one of the server's list (abMcpAdmin.stagingAnchors,
 * AB_MCP_Guidance::STAGING_ANCHORS, read here from the PHP file; AdminMenuTest
 * holds what the server sends to it),
 * the page is «AI Connection» and the part is not on it. Nothing else leads
 * on: another anchor, the page «Staging», a part that is there, a page
 * without the list or the address. ---- */
// The table itself, read from includes/class-guidance.php, as the server sends it.
const guidance        = readFileSync( join( dirname( fileURLToPath( import.meta.url ) ), '..', 'includes', 'class-guidance.php' ), 'utf8' );
const STAGING_ANCHORS = [ ...( /const STAGING_ANCHORS = array\(([^;]*)\);/.exec( guidance ) || [ '', '' ] )[ 1 ].matchAll( /'([^']+)'/g ) ].map( ( m ) => m[ 1 ] );
assert.ok( STAGING_ANCHORS.length >= 3 && STAGING_ANCHORS.includes( 'ab-preview' ), 'the table of the anchors of «Staging» is found' );
const STAGING_URL     = 'https://example.test/wp-admin/admin.php?page=alphabridge-staging';
// The sentence of the place after five looks (K4b of «Einrichtung»), read from includes/class-admin.php.
const CHECK           = ( /__\( '(The copy has not reported yet \(ready until %s\)\.[^']*)'/.exec( readFileSync( join( dirname( fileURLToPath( import.meta.url ) ), '..', 'includes', 'class-admin.php' ), 'utf8' ) ) || [ '', '' ] )[ 1 ].replace( '%s', '2030-01-01 00:00' );
function runLanding( { hash, screen = 'connection', present = [], cfg = null } ) {
	const replaced = [];
	const byId     = Object.fromEntries( present.map( ( id ) => [ id, { attrs: { id }, hidden: false, closest() { return null; }, getAttribute() { return null; } } ] ) );
	const document = {
		addEventListener() {},
		querySelector() { return null; },
		querySelectorAll() { return []; },
		getElementById( id ) { return byId[ id ] || null; },
	};
	const location = { hash, href: 'https://example.test/wp-admin/admin.php?page=alphabridge-connection' + hash, replace( url ) { replaced.push( url ); } };
	const window   = {
		abMcpAdmin: cfg || { ajaxUrl: 'https://example.test/wp-admin/admin-ajax.php', nonce: 'n', screen, stagingAnchors: STAGING_ANCHORS, stagingUrl: STAGING_URL },
		location,
		localStorage: { getItem() { return null; }, setItem() {} },
		addEventListener() {},
	};
	vm.runInNewContext( code, { document, window, console } );
	return { replaced, href: location.href };
}

for ( const id of STAGING_ANCHORS ) {
	const page = runLanding( { hash: '#' + id } );
	assert.deepEqual( page.replaced, [ STAGING_URL + '#' + id ], `#${ id } on «AI Connection» goes on to «Staging» with the same anchor` );
	assert.equal( page.href, 'https://example.test/wp-admin/admin.php?page=alphabridge-connection#' + id, 'in place of this address (replace, not a new entry in the history)' );
	cases++;
}
for ( const hash of [ '', '#', '#ab-mode', '#ab-fine', '#ab-tool-wp_list_posts', '#ab-undo', '#ab-staging-elsewhere', '#ab-previewx', '#xab-preview', '#AB-PREVIEW' ] ) {
	assert.deepEqual( runLanding( { hash } ).replaced, [], `${ hash || 'no anchor' }: not an anchor of «Staging», nothing leads on` );
	cases++;
}
assert.deepEqual( runLanding( { hash: '#ab-preview', screen: 'staging' } ).replaced, [], 'on «Staging» itself nothing leads on, even where the part is missing' );
assert.deepEqual( runLanding( { hash: '#ab-preview', present: [ 'ab-preview' ] } ).replaced, [], 'a part that is on this page is landed on here' );
assert.deepEqual( runLanding( { hash: '#ab-preview', cfg: { stagingAnchors: STAGING_ANCHORS, stagingUrl: STAGING_URL } } ).replaced, [], 'a page that does not say it is «AI Connection» leads nowhere' );
assert.deepEqual( runLanding( { hash: '#ab-preview', cfg: { screen: 'connection', stagingAnchors: STAGING_ANCHORS } } ).replaced, [], 'without the address of «Staging» nothing leads on' );
assert.deepEqual( runLanding( { hash: '#ab-preview', cfg: { screen: 'connection', stagingUrl: STAGING_URL } } ).replaced, [], 'without the list nothing leads on' );
cases += 5;

/* ---- The page «Staging» (since 4.16.0): the script runs on a page that
 * carries the card «Staging» and nothing of «AI Connection» (no switch for
 * write access, no assistants, no fine-tuning, no connections), without an
 * error; an address naming a part opens the folded card, «Switch on» of the
 * preview protection asks over ajax and shows the password, and the fold is
 * kept. The elements are the ones the page «Staging» draws
 * (AdminPagesTest::testThePageStagingCarriesWhatAdminJsUsesThere). ---- */
async function runStagingPage( { hash = '', open = true } ) {
	const listeners = {};
	const sent = [];
	// A small stand-in for the DOM: tag, id, classes and attributes, also
	// inside the parts a descendant selector names. A selector it cannot
	// read throws, so the test fails rather than finds nothing.
	const simple = ( one ) => {
		const m = /^([a-z]+)?((?:#[\w-]+|\.[\w-]+|\[[\w-]+(?:\^?="[^"]*")?\])*)$/i.exec( one );
		if ( ! m ) {
			throw new Error( 'selector not supported by the stand-in: ' + one );
		}
		const parts = m[ 2 ].match( /#[\w-]+|\.[\w-]+|\[[^\]]+\]/g ) || [];
		return ( n ) => ( ! m[ 1 ] || n.tagName === m[ 1 ].toUpperCase() ) && parts.every( ( p ) => {
			if ( '#' === p[ 0 ] ) { return n.attrs.id === p.slice( 1 ); }
			if ( '.' === p[ 0 ] ) { return ( n.attrs.class || '' ).split( ' ' ).includes( p.slice( 1 ) ); }
			const a = /^\[([\w-]+)(?:(\^?)="([^"]*)")?\]$/.exec( p );
			if ( ! ( a[ 1 ] in n.attrs ) ) { return false; }
			if ( undefined === a[ 3 ] ) { return true; }
			return a[ 2 ] ? String( n.attrs[ a[ 1 ] ] ).startsWith( a[ 3 ] ) : String( n.attrs[ a[ 1 ] ] ) === a[ 3 ];
		} );
	};
	const matches = ( n, sel ) => sel.split( ',' ).some( ( complex ) => {
		const chain = complex.trim().split( /\s*>\s*|\s+/ ).map( simple );
		if ( ! chain[ chain.length - 1 ]( n ) ) { return false; }
		let i = chain.length - 2;
		for ( let up = n.parentElement; up && i >= 0; up = up.parentElement ) {
			if ( up.attrs && chain[ i ]( up ) ) { i--; }
		}
		return i < 0;
	} );
	const node = ( tagName, attrs = {}, children = [] ) => {
		const n = {
			tagName, attrs, children, parentElement: null, hidden: 'hidden' in attrs, open: false,
			value: '', textContent: '', innerHTML: '', outerHTML: '', disabled: false, dataset: {},
			classList: {
				contains: ( c ) => ( attrs.class || '' ).split( ' ' ).includes( c ),
				add: ( c ) => { attrs.class = ( ( attrs.class || '' ) + ' ' + c ).trim(); },
				toggle() {},
			},
			getAttribute( k ) { return k in this.attrs ? this.attrs[ k ] : null; },
			setAttribute( k, v ) { this.attrs[ k ] = String( v ); },
			matches( sel ) { return matches( this, sel ); },
			closest( sel ) { for ( let c = this; c && c.attrs; c = c.parentElement ) { if ( matches( c, sel ) ) { return c; } } return null; },
			all() { return this.children.flatMap( ( c ) => [ c, ...c.all() ] ); },
			querySelector( sel ) { return this.all().find( ( c ) => matches( c, sel ) ) || null; },
			querySelectorAll( sel ) { return this.all().filter( ( c ) => matches( c, sel ) ); },
			scrollIntoView() { this.scrolled = true; },
		};
		for ( const c of children ) { c.parentElement = n; }
		return n;
	};
	// The section «Password protection» outside a staging copy; on one the card stands above, not folded (ShareCardTest).
	const preview  = node( 'DIV', { id: 'ab-preview', class: 'ab-staging ab-preview' }, [ node( 'H3', { class: 'ab-setting__title' } ), node( 'P', { class: 'ab-direct__status ab-preview-status' } ), node( 'DIV', { class: 'ab-preview__actions' }, [ node( 'FORM', { method: 'post', class: 'ab-preview__off' }, [ node( 'BUTTON', { type: 'submit', class: 'ab-btn ab-btn--ghost' } ) ] ) ] ) ] );
	const checklist = node( 'DIV', { id: 'ab-staging-checklist', class: 'ab-staging ab-staging-checklist' } );
	const record    = node( 'DIV', { id: 'ab-staging', class: 'ab-staging' }, [ node( 'FORM', { method: 'post' }, [ node( 'INPUT', { type: 'url', id: 'ab-staging-partner', name: 'partner_url' } ), node( 'SELECT', { id: 'ab-staging-host', name: 'host', class: 'ab-select' } ) ] ) ] );
	const copyPart  = node( 'DIV', { id: 'ab-staging-copy', class: 'ab-staging ab-staging-copy' } );
	const first     = node( 'DIV', { id: 'ab-staging-first', class: 'ab-staging ab-staging-first' }, [ node( 'FORM', { method: 'post', class: 'ab-staging-first__form' } ) ] );
	const summary   = node( 'SUMMARY', { class: 'ab-staging-card__summary' } );
	const details   = node( 'DETAILS', { class: 'ab-staging-card__fold' }, [ summary, node( 'P', { class: 'ab-lead' } ), checklist, record, copyPart, preview, first ] );
	details.open    = open;
	const stateLine = node( 'P', { class: 'ab-direct__status ab-staging-card__state' } );
	const card      = node( 'SECTION', { id: 'ab-staging-card', class: 'ab-card ab-staging-card' }, [ node( 'P', { class: 'ab-eyebrow' } ), node( 'H2', { id: 'ab-staging-card-title', class: 'ab-card__title' } ), stateLine, details ] );
	// Since O1 the card stands in «More settings», folded (14a).
	const more      = node( 'DETAILS', { class: 'ab-moreset ab-moreset--staging' }, [ node( 'SUMMARY', { class: 'ab-moreset__summary' } ), card ] );
	const wrap      = node( 'DIV', { class: 'wrap ab-mcp ab-mcp--staging' }, [ node( 'H1', { class: 'ab-title' } ), node( 'P', { class: 'ab-lead' } ), node( 'HR', { class: 'wp-header-end' } ), node( 'DIV', { class: 'ab-main' }, [ more ] ) ] );
	const body      = node( 'BODY', {}, [ wrap ] );
	const document = {
		body,
		activeElement: body,
		addEventListener( kind, fn ) { ( listeners[ kind ] = listeners[ kind ] || [] ).push( fn ); },
		querySelector( sel ) { return body.querySelector( sel ); },
		querySelectorAll( sel ) { return body.querySelectorAll( sel ); },
		getElementById( id ) { return body.all().find( ( c ) => c.attrs.id === id ) || null; },
		createElement( tagName ) { return node( tagName.toUpperCase() ); },
	};
	const answer = { success: true, data: {} };
	const replaced = [];
	const window = {
		abMcpAdmin: { ajaxUrl: 'https://example.test/wp-admin/admin-ajax.php', nonce: 'n', working: 'Working…', screen: 'staging', stagingAnchors: STAGING_ANCHORS, stagingUrl: STAGING_URL },
		location: { hash, replace( url ) { replaced.push( url ); } },
		localStorage: { getItem() { return 'chatgpt'; }, setItem() {} },
		addEventListener() {},
		FormData: class { constructor() { this.fields = {}; } append( k, v ) { this.fields[ k ] = v; } },
		fetch( url, init ) { sent.push( { url, body: init.body.fields } ); return Promise.resolve( { json: () => Promise.resolve( answer ) } ); },
		alert( msg ) { throw new Error( 'alert: ' + msg ); },
		confirm() { return true; },
	};
	vm.runInNewContext( code, { document, window, console, navigator: {}, setTimeout } );
	const click = async ( target ) => {
		for ( const fn of listeners.click || [] ) {
			fn( { target, preventDefault() {} } );
		}
		await new Promise( ( r ) => setTimeout( r, 0 ) );
	};
	return { sent, click, details, summary, preview, replaced, more };
}

{
	// Landing after «Switch off» (…#ab-preview) on a card the user folded.
	const page = await runStagingPage( { hash: '#ab-preview', open: false } );
	assert.equal( page.details.open, true, 'the address opens the folded card at the part it names' );
	assert.equal( page.more.open, true, 'and «More settings» around it' );
	assert.equal( page.preview.scrolled, true, 'and lands on it' );
	assert.equal( page.sent.length, 0, 'loading sends nothing' );
	assert.deepEqual( page.replaced, [], '«Staging» itself never leads on' );
	cases++;
}
{
	const page = await runStagingPage( { open: true } );
	await page.click( page.summary );
	assert.deepEqual( page.sent.map( ( s ) => s.body ), [ { action: 'ab_mcp_staging_card', nonce: 'n', folded: '1' } ], 'the fold is kept on «Staging» too' );
	cases++;
}

/* ---- B-4 (Bildschirm P2): a form with the mark data-ab-auto goes on by
 * itself once, after a second, over its own button (form.requestSubmit with
 * «Continue fetching», pickup=go_on in what is sent), never another form;
 * five times the same stand, «Pause here» (also in a second document of
 * the same site), a stand from the day before, a send of this stand by
 * another tab in the last 25 seconds (also with the answer of a click on
 * the page; the tab that sent it goes on), no requestSubmit or no
 * localStorage, «Abort» or another form, a link, leaving the page, the ten
 * minutes over while it waited for the focus: nothing is sent and the
 * button stays. The elements are the ones AB_MCP_Transfer_View draws
 * (StagingPieceRowsTest B-5). ---- */
function runAuto( { store = {}, forms = [ 'pickup' ], noRequestSubmit = false, storageBlocked = false, focus = null, session = null, clock = null, answer = false, tries = '5', report = '1762680000', left = '' } ) {
	const listeners = {};
	const winListeners = {};
	const sent = [];
	const timers = [];
	const reloads = [];
	const node = ( tagName, attrs = {}, children = [] ) => {
		const n = {
			tagName, attrs, children, parentElement: null, hidden: 'hidden' in attrs, disabled: false, textContent: attrs.text || '',
			getAttribute( k ) { return k in this.attrs ? this.attrs[ k ] : null; },
			all() { return this.children.flatMap( ( c ) => [ c, ...c.all() ] ); },
			matches( sel ) {
				const m = /^([a-z]+)?(?:\.([\w-]+))?(?:\[([\w-]+)(?:(\^?)="([^"]*)")?\])?$/i.exec( sel );
				if ( ! m ) { throw new Error( 'selector not supported by the stand-in: ' + sel ); }
				const value = m[ 3 ] in this.attrs ? String( this.attrs[ m[ 3 ] ] ) : null;
				return ( ! m[ 1 ] || this.tagName === m[ 1 ].toUpperCase() ) && ( ! m[ 2 ] || ( this.attrs.class || '' ).split( ' ' ).includes( m[ 2 ] ) ) && ( ! m[ 3 ] || ( null !== value && ( undefined === m[ 5 ] || ( m[ 4 ] ? value.startsWith( m[ 5 ] ) : value === m[ 5 ] ) ) ) );
			},
			querySelector( sel ) { return this.all().find( ( c ) => c.matches( sel ) ) || null; },
			querySelectorAll( sel ) { return this.all().filter( ( c ) => c.matches( sel ) ); },
			closest( sel ) { for ( let c = this; c; c = c.parentElement ) { if ( c.matches && c.matches( sel ) ) { return c; } } return null; },
		};
		for ( const c of children ) { c.parentElement = n; }
		return n;
	};
	const line = ( rest ) => node( 'P', { 'data-ab-auto-line': '', hidden: '' }, [
		node( 'SPAN', { 'data-ab-auto-say': 'goes', hidden: '', text: 'This page goes on by itself.' } ),
		node( 'SPAN', { 'data-ab-auto-say': 'working', hidden: '', text: 'Working…' } ),
		node( 'SPAN', { 'data-ab-auto-say': 'long', hidden: '', text: 'This takes longer than usual. Go on when you are ready.' } ),
		node( 'SPAN', { 'data-ab-auto-say': 'rest', hidden: '', text: rest } ),
		node( 'SPAN', { 'data-ab-auto-say': 'wait', hidden: '', text: 'Fetching did not go through this time: this page tries again by itself in a few minutes.' } ),
		node( 'BUTTON', { type: 'button', 'data-ab-auto-pause': '', hidden: '' } ),
	] );
	const make = {
		// The form of the fetching (pickup_html()), with the mark.
		// answer: the attribute the page drew where it showed the answer of the last click (before S2 of the Behebung; the script reads it no more).
		pickup: () => node( 'FORM', Object.assign( { method: 'post', 'data-ab-auto-key': 'pk', 'data-ab-auto': 'objects:7:0:f00d', 'data-ab-auto-press': 'go_on', 'data-ab-auto-fresh': '0' }, answer ? { 'data-ab-auto-answer': '1' } : {} ), [
			node( 'INPUT', { type: 'hidden', name: 'action', value: 'ab_mcp_transfer_pickup' } ),
			node( 'P', {}, [ node( 'BUTTON', { name: 'pickup', value: 'go_on' } ), node( 'BUTTON', { name: 'pickup', value: 'begin' } ) ] ),
			line( 'Paused: fetching rests until you click Continue fetching.' ),
		] ),
		// H1: a refused step the page tries again (pickup_html() with care self): its tries, its pause, its code; its sentence and button to hide.
		retry: () => node( 'FORM', { method: 'post', 'data-ab-auto-key': 'pk', 'data-ab-auto': 'busy|objects:7:0:f00d', 'data-ab-auto-press': 'go_on', 'data-ab-auto-fresh': '0', 'data-ab-auto-free': '', 'data-ab-auto-retry': tries, 'data-ab-auto-wait': '1', 'data-ab-auto-code': 'busy' }, [
			node( 'INPUT', { type: 'hidden', name: 'action', value: 'ab_mcp_transfer_pickup' } ),
			node( 'P', { 'data-ab-auto-hide': '', text: 'The staging site is already making a package for this site: wait a minute, then try again.' } ),
			node( 'P', { 'data-ab-auto-hide': '' }, [ node( 'BUTTON', { name: 'pickup', value: 'go_on' } ) ] ),
			line( 'Paused: fetching rests until you click Continue fetching.' ),
		] ),
		// H2: opening the page without a valid report (pickup_html() with open): «Fetch the state from staging».
		open: () => node( 'FORM', { method: 'post', 'data-ab-auto-key': 'pk', 'data-ab-auto': 'open:unknown:', 'data-ab-auto-press': 'begin', 'data-ab-auto-fresh': '0', 'data-ab-auto-limit': 'time', 'data-ab-auto-free': '', 'data-ab-auto-open': '' }, [
			node( 'INPUT', { type: 'hidden', name: 'action', value: 'ab_mcp_transfer_pickup' } ),
			node( 'P', {}, [ node( 'BUTTON', { name: 'pickup', value: 'begin' } ) ] ),
			line( 'Paused: use Fetch the state from staging when you are ready.' ),
		] ),
		// B2 of the Behebung: an open takeover the page does not see refused the last click (pickup_html()): tried again as a
		// step the page solves itself, its sentence standing, «Continue fetching» to hide.
		blind: () => node( 'FORM', { method: 'post', 'data-ab-auto-key': 'pk', 'data-ab-auto': 'run|report:3:0:f00d', 'data-ab-auto-press': 'go_on', 'data-ab-auto-fresh': '0', 'data-ab-auto-free': '', 'data-ab-auto-retry': '5', 'data-ab-auto-wait': '1', 'data-ab-auto-code': 'run' }, [
			node( 'INPUT', { type: 'hidden', name: 'action', value: 'ab_mcp_transfer_pickup' } ),
			node( 'P', { text: 'A takeover is still open on this site: finish or abort it on the page AlphaBridge → Staging, then try again.' } ),
			node( 'P', { 'data-ab-auto-hide': '' }, [ node( 'BUTTON', { name: 'pickup', value: 'go_on' } ) ] ),
			line( 'Paused: fetching rests until you click Continue fetching.' ),
		] ),
		// H2: the fetching of another person goes on: its sentence, the button to hide while the page looks again; B1: the
		// seconds until it counts as left off.
		look: () => node( 'FORM', { method: 'post', 'data-ab-auto-key': 'pk', 'data-ab-auto-look': left }, [
			node( 'INPUT', { type: 'hidden', name: 'action', value: 'ab_mcp_transfer_pickup' } ),
			node( 'P', { text: 'Someone else is fetching the state of the staging site right now: wait here, this page reloads by itself when it is done.' } ),
			node( 'P', { 'data-ab-auto-hide': '' }, [ node( 'BUTTON', { name: 'pickup', value: 'begin' } ) ] ),
		] ),
		// K4b of «Einrichtung»: the live site waits for its copy (place_html(), waiting): a form of the script only; the
		// sentence with «Check again» (a link on this page) to hide while the page looks again.
		place: () => node( 'FORM', { 'data-ab-auto-key': 'pl', 'data-ab-auto-look': '0' }, [
			node( 'P', { class: 'ab-note', 'data-ab-auto-hide': '', text: CHECK }, [ node( 'A', { href: STAGING_URL, text: 'Check again' } ) ] ),
		] ),
		// H2: a report that holds, its time for the other tabs.
		shown: () => node( 'FORM', { method: 'post', 'data-ab-auto-key': 'pk', 'data-ab-auto-report': report }, [
			node( 'INPUT', { type: 'hidden', name: 'action', value: 'ab_mcp_transfer_pickup' } ),
			node( 'P', {}, [ node( 'BUTTON', { name: 'pickup', value: 'begin' } ) ] ),
		] ),
		// The same without the mark: done, an error, a refusal.
		plain: () => node( 'FORM', { method: 'post', 'data-ab-auto-key': 'pk' }, [
			node( 'INPUT', { type: 'hidden', name: 'action', value: 'ab_mcp_transfer_pickup' } ),
			node( 'P', {}, [ node( 'BUTTON', { name: 'pickup', value: 'begin' } ) ] ),
		] ),
		// «Go on» of the open run of this person (run_line()).
		run: () => node( 'FORM', { method: 'post', 'data-ab-auto-key': 'run17', 'data-ab-auto': 'run17:2:5:open', 'data-ab-auto-press': 'go_on', 'data-ab-auto-fresh': '600' }, [
			node( 'INPUT', { type: 'hidden', name: 'action', value: 'ab_mcp_transfer_go_on' } ),
			node( 'INPUT', { type: 'hidden', name: 'run_id', value: '17' } ),
			node( 'BUTTON', { value: 'go_on' } ),
			line( 'Stopped at step 3 of 5: the takeover rests until you click Go on with the takeover.' ),
		] ),
		// «Go on with taking over all» of the open chain of this person (chain_html()), with the mark.
		all: () => node( 'FORM', { method: 'post', 'data-ab-auto-key': 'allk', 'data-ab-auto': 'allf00d:1:1', 'data-ab-auto-press': 'go_on', 'data-ab-auto-fresh': '540' }, [
			node( 'INPUT', { type: 'hidden', name: 'action', value: 'ab_mcp_transfer_all' } ),
			node( 'INPUT', { type: 'hidden', name: 'report_id', value: 'r1' } ),
			node( 'INPUT', { type: 'hidden', name: 'state', value: 'f00d' } ),
			node( 'INPUT', { type: 'hidden', name: 'do', value: 'go' } ),
			node( 'P', {}, [ node( 'BUTTON', { class: 'ab-btn', value: 'go_on' } ) ] ),
			line( 'Taking over all rests at 1 of 3 until you click Go on with taking over all.' ),
		] ),
		// The same form without the mark (all_html() before the first click, a held chain, past ten minutes): the key, no data-ab-auto.
		allplain: () => node( 'FORM', { method: 'post', 'data-ab-auto-key': 'allj' }, [
			node( 'INPUT', { type: 'hidden', name: 'action', value: 'ab_mcp_transfer_all' } ),
			node( 'INPUT', { type: 'hidden', name: 'report_id', value: 'r1' } ),
			node( 'INPUT', { type: 'hidden', name: 'state', value: 'beef' } ),
			node( 'INPUT', { type: 'hidden', name: 'do', value: 'go' } ),
			node( 'P', {}, [ node( 'BUTTON', { class: 'ab-btn', value: 'go_on' } ) ] ),
		] ),
		// «Abort» of the open run (run_line()): its own form, without the key.
		abort: () => node( 'FORM', { method: 'post' }, [ node( 'INPUT', { type: 'hidden', name: 'action', value: 'ab_mcp_transfer_abort' } ), node( 'INPUT', { type: 'hidden', name: 'run_id', value: '17' } ), node( 'BUTTON', {} ) ] ),
		// The question before ✕ of a restore point, open: its «Cancel» (restore_point_yes()).
		ask: () => node( 'DIV', { class: 'ab-rp__ask', id: 'ab-rp-ask-remove-1' }, [ node( 'A', { class: 'ab-btn ab-btn--ghost ab-rp__cancel', href: '#ab-restore-points' } ) ] ),
		// Another form of the page (Take over of a piece).
		other: () => node( 'FORM', { method: 'post' }, [ node( 'INPUT', { type: 'hidden', name: 'action', value: 'ab_mcp_transfer_take' } ), node( 'BUTTON', {} ) ] ),
	};
	const built = forms.map( ( f ) => make[ f ]() );
	const field = node( 'INPUT', { type: 'text', name: 'partner_url' } );
	const link  = node( 'A', { href: 'https://example.test/wp-admin/admin.php?page=alphabridge-connection' } );
	const body  = node( 'BODY', {}, [ ...built, node( 'FORM', {}, [ field ] ), link ] );
	const document = {
		body,
		activeElement: 'field' === focus ? field : body,
		addEventListener( kind, fn ) { ( listeners[ kind ] = listeners[ kind ] || [] ).push( fn ); },
		querySelector( sel ) { return body.querySelector( sel ); },
		querySelectorAll( sel ) {
			if ( 'form[data-ab-auto-key]' === sel ) { return body.all().filter( ( c ) => 'FORM' === c.tagName && 'data-ab-auto-key' in c.attrs ); }
			return body.querySelectorAll( sel );
		},
		getElementById() { return null; },
	};
	const submit = ( form, submitter ) => {
		for ( const fn of listeners.submit || [] ) { fn( { target: form, submitter, preventDefault() {} } ); }
		const fields = {};
		for ( const input of form.querySelectorAll( 'input' ) ) { fields[ input.attrs.name ] = input.attrs.value; }
		if ( submitter && submitter.attrs.name ) { fields[ submitter.attrs.name ] = submitter.attrs.value; }
		sent.push( { form, fields } );
	};
	for ( const form of built ) {
		if ( ! noRequestSubmit ) {
			form.requestSubmit = ( submitter ) => submit( form, submitter );
		}
	}
	const window = {
		abMcpAdmin: { working: 'Working…', screen: 'staging' },
		location: { hash: '', reload() { reloads.push( true ); } },
		localStorage: {
			getItem( k ) { if ( storageBlocked ) { throw new Error( 'blocked' ); } return k in store ? store[ k ] : null; },
			setItem( k, v ) { if ( storageBlocked ) { throw new Error( 'blocked' ); } store[ k ] = String( v ); },
			removeItem( k ) { delete store[ k ]; },
		},
		addEventListener( kind, fn ) { ( winListeners[ kind ] = winListeners[ kind ] || [] ).push( fn ); },
	};
	// The storage of this tab (sessionStorage), where the test gives one.
	if ( null !== session ) {
		window.sessionStorage = { getItem( k ) { return k in session ? session[ k ] : null; }, setItem( k, v ) { session[ k ] = String( v ); }, removeItem( k ) { delete session[ k ]; } };
	}
	const setTimeout = ( fn, ms ) => { timers.push( { fn, ms } ); return timers.length; };
	const clearTimeout = ( id ) => { if ( timers[ id - 1 ] ) { timers[ id - 1 ].fn = null; } };
	vm.runInNewContext( code, Object.assign( { document, window, console, navigator: {}, setTimeout, clearTimeout }, clock ? { Date: { now: () => clock.now } } : {} ) );
	const tick = () => { const due = timers.splice( 0 ); for ( const t of due ) { if ( t.fn ) { assert.equal( t.ms, 1000, 'after one second' ); t.fn(); } } };
	// H1: the timers as they are, with their pause; the clock moves on by it.
	const wait = () => { const due = timers.splice( 0 ); const ms = []; for ( const t of due ) { if ( t.fn ) { ms.push( t.ms ); if ( clock ) { clock.now += t.ms; } t.fn(); } } return ms; };
	const click = ( target ) => { const e = { target, defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } }; for ( const fn of listeners.click || [] ) { fn( e ); } };
	const said = ( form ) => { const l = form.querySelector( '[data-ab-auto-line]' ); return l && ! l.hidden ? l.children.filter( ( c ) => 'SPAN' === c.tagName && ! c.hidden ).map( ( c ) => c.textContent ).join( '' ) : ''; };
	const leave = () => { for ( const fn of winListeners.pagehide || [] ) { fn( {} ); } };
	// H2: the person types into a field of the page.
	const fire = ( kind, target ) => { for ( const fn of listeners[ kind ] || [] ) { fn( { target } ); } };
	return { built, sent, tick, wait, timers, click, said, store, session, reloads, submit, winListeners, leave, link, doc: document, field, fire, pause: ( form ) => form.querySelector( '[data-ab-auto-pause]' ) };
}
const recent = () => JSON.stringify( { click: Date.now() - 60000 } );
{
	// With the mark, a click of this person a minute ago: one send after a second, over «Continue fetching».
	const page = runAuto( { store: { 'ab-auto:pk': recent() } } );
	const form = page.built[ 0 ];
	assert.equal( page.sent.length, 0, 'nothing at once' );
	assert.equal( page.said( form ), 'This page goes on by itself.' );
	assert.equal( page.pause( form ).hidden, false, '«Pause here» shows while it waits' );
	page.tick();
	assert.equal( page.sent.length, 1, 'one send' );
	assert.equal( page.sent[ 0 ].form, form, 'the form with the mark, no other' );
	assert.deepEqual( page.sent[ 0 ].fields, { action: 'ab_mcp_transfer_pickup', pickup: 'go_on' }, 'over the button with pickup=go_on' );
	assert.ok( form.querySelectorAll( 'button' ).filter( ( b ) => b.attrs.name ).every( ( b ) => b.disabled ), 'the buttons are locked after the send' );
	assert.equal( page.said( form ), 'Working…' );
	page.tick();
	assert.equal( page.sent.length, 1, 'once only' );
	cases++;
}
{
	// Without the mark: nothing; without requestSubmit or localStorage: nothing.
	assert.equal( ( () => { const p = runAuto( { forms: [ 'plain', 'other' ], store: { 'ab-auto:pk': recent() } } ); p.tick(); return p.sent.length; } )(), 0, 'no mark, no send' );
	assert.equal( ( () => { const p = runAuto( { noRequestSubmit: true, store: { 'ab-auto:pk': recent() } } ); p.tick(); return p.sent.length + ( p.said( p.built[ 0 ] ) ? 1 : 0 ); } )(), 0, 'without requestSubmit nothing is sent and nothing promised' );
	assert.equal( ( () => { const p = runAuto( { storageBlocked: true } ); p.tick(); return p.sent.length; } )(), 0, 'without localStorage nothing goes on by itself' );
	cases++;
}
{
	// The counter over two reloads: the fourth equal stand still sends, the fifth not; the button stays.
	const store = { 'ab-auto:pk': JSON.stringify( { click: Date.now() - 60000, stand: 'objects:7:0:f00d', same: 3 } ) };
	const first = runAuto( { store } );
	first.tick();
	assert.equal( first.sent.length, 1, 'the fourth equal stand sends' );
	const second = runAuto( { store } );
	second.tick();
	assert.equal( second.sent.length, 0, 'the fifth does not' );
	assert.equal( second.said( second.built[ 0 ] ), 'This takes longer than usual. Go on when you are ready.' );
	assert.ok( second.built[ 0 ].querySelectorAll( 'button' ).every( ( b ) => ! b.disabled ), 'the button stays' );
	// A click of the person starts anew.
	second.submit( second.built[ 0 ], second.built[ 0 ].querySelector( 'button[value="go_on"]' ) );
	const third = runAuto( { store } );
	third.tick();
	assert.equal( third.sent.length, 1, 'after a click it goes on by itself again' );
	cases++;
}
{
	// «Pause here»: nothing is sent, also not in a second document of the same site.
	const store = { 'ab-auto:pk': recent() };
	const page  = runAuto( { store } );
	page.click( page.pause( page.built[ 0 ] ) );
	page.tick();
	assert.equal( page.sent.length, 0, 'paused' );
	assert.equal( page.said( page.built[ 0 ] ), 'Paused: fetching rests until you click Continue fetching.' );
	const other = runAuto( { store } );
	other.tick();
	assert.equal( other.sent.length, 0, 'the pause holds in another document of the site' );
	cases++;
}
{
	// How far the click is («Checking the copy…», put_html()) stands above the form, and not beside the sentence that it rests.
	const far  = { hidden: false };
	const page = runAuto( { store: { 'ab-auto:pk': recent() } } );
	const form = page.built[ 0 ];
	form.parentElement = { querySelector: ( sel ) => ( '[data-ab-auto-far]' === sel ? far : null ) };
	page.click( page.pause( form ) );
	assert.equal( far.hidden, true, 'it rests: only the sentence of the pause' );
	assert.equal( page.said( form ), 'Paused: fetching rests until you click Continue fetching.' );
	cases++;
}
{
	// A stand from the day before: no click in the last ten minutes, not moved: it rests.
	const stale = runAuto( { store: { 'ab-auto:pk': JSON.stringify( { click: Date.now() - 86400000 } ) } } );
	stale.tick();
	assert.equal( stale.sent.length, 0 );
	assert.equal( stale.said( stale.built[ 0 ] ), 'Paused: fetching rests until you click Continue fetching.' );
	// The run moved in the last ten minutes (fresh from the server): it goes on; before the fetching, one form a load.
	const both = runAuto( { forms: [ 'pickup', 'run' ], store: { 'ab-auto:pk': recent() } } );
	both.tick();
	assert.deepEqual( both.sent.map( ( s ) => s.fields.action ), [ 'ab_mcp_transfer_go_on' ], 'the run first, one form a load' );
	cases++;
}
/* ---- N6 of «alles übernehmen» (step 7): the form of the open chain of
 * «Take over all» (chain_html(), «Go on with taking over all») goes on by
 * itself exactly once with the mark; the same form without data-ab-auto
 * («Take over all» before the first click, a held chain, past ten minutes:
 * its key only, so the click counts) is never pressed; of two forms only
 * the marked one. Sonst: a script that presses at data-ab-auto-key presses
 * the unmarked one. ---- */
{
	const page = runAuto( { forms: [ 'all' ], store: { 'ab-auto:allk': recent() } } );
	assert.equal( page.said( page.built[ 0 ] ), 'This page goes on by itself.' );
	page.tick();
	assert.equal( page.sent.length, 1, 'the form of the chain is sent' );
	assert.deepEqual( page.sent[ 0 ].fields, { action: 'ab_mcp_transfer_all', report_id: 'r1', state: 'f00d', do: 'go' }, 'with its report, print and do=go' );
	page.tick();
	assert.equal( page.sent.length, 1, 'once only' );
	cases++;
}
{
	const page = runAuto( { forms: [ 'allplain' ], store: { 'ab-auto:allj': recent() } } );
	page.tick();
	page.wait();
	assert.equal( page.sent.length, 0, 'without the mark nothing is sent, the click of a minute ago notwithstanding' );
	assert.equal( page.said( page.built[ 0 ] ), '', 'and nothing is promised' );
	cases++;
}
{
	const page = runAuto( { forms: [ 'allplain', 'all' ], store: { 'ab-auto:allj': recent(), 'ab-auto:allk': recent() } } );
	page.tick();
	page.tick();
	assert.equal( page.sent.length, 1, 'one send' );
	assert.equal( page.sent[ 0 ].form, page.built[ 1 ], 'the marked form, never the unmarked one' );
	cases++;
}
{
	// Another tab sent from this stand in the last 25 seconds: this one does not; it moved on: this one reloads.
	const store = { 'ab-auto:pk': recent() };
	const page  = runAuto( { store } );
	const rec   = JSON.parse( store[ 'ab-auto:pk' ] );
	store[ 'ab-auto:pk' ] = JSON.stringify( Object.assign( rec, { sends: { 'objects:7:0:f00d': { at: Date.now() - 2000, tab: 'other' } } } ) );
	page.tick();
	assert.equal( page.sent.length, 0, 'a send of another tab is not repeated' );
	const moved = runAuto( { store: { 'ab-auto:pk': recent() } } );
	moved.store[ 'ab-auto:pk' ] = JSON.stringify( Object.assign( JSON.parse( moved.store[ 'ab-auto:pk' ] ), { stand: 'objects:9:0:beef' } ) );
	moved.tick();
	assert.equal( moved.sent.length, 0 );
	assert.equal( moved.reloads.length, 1, 'progress of another tab: reload, not send' );
	// The focus in another field of the page: it waits.
	const typing = runAuto( { store: { 'ab-auto:pk': recent() }, focus: 'field' } );
	typing.tick();
	assert.equal( typing.sent.length, 0, 'not while the person types elsewhere' );
	cases++;
}

{
	// S1 (Behebung, Prüfstelle B1): «Abort» (its own form, without the key), a link or leaving the page in the waiting second: no «Go on» after it.
	const page  = runAuto( { forms: [ 'run', 'abort' ] } );
	const abort = page.built[ 1 ];
	page.submit( abort, abort.querySelector( 'button' ) );
	page.tick();
	assert.deepEqual( page.sent.map( ( s ) => s.fields.action ), [ 'ab_mcp_transfer_abort' ], 'only the click of the person, no go_on after «Abort»' );
	const link = runAuto( { forms: [ 'run' ] } );
	link.click( link.link );
	link.tick();
	assert.equal( link.sent.length, 0, 'a link: nothing after it' );
	// Codex 52d6264731f96045: «Open the copy» opens a tab of its own, and this page goes on; red at 18d7cadd, it stood still without a word.
	const tab = runAuto( { forms: [ 'run' ] } );
	tab.link.attrs.target = '_blank';
	tab.click( tab.link );
	assert.equal( tab.said( tab.built[ 0 ] ), 'This page goes on by itself.' );
	tab.tick();
	assert.equal( tab.sent.length, 1, 'a link into a tab of its own: this page goes on' );
	// «Cancel» in the question of a restore point stays on the page: the question hides, and the page goes on.
	const stay = runAuto( { forms: [ 'run', 'ask' ] } );
	stay.click( stay.built[ 1 ].querySelector( '.ab-rp__cancel' ) );
	assert.equal( stay.built[ 1 ].hidden, true, '«Cancel» hides the question' );
	assert.equal( stay.said( stay.built[ 0 ] ), 'This page goes on by itself.' );
	stay.tick();
	assert.equal( stay.sent.length, 1, '«Cancel»: this page goes on' );
	const hide = runAuto( { forms: [ 'run' ] } );
	hide.leave();
	hide.tick();
	assert.equal( hide.sent.length, 0, 'leaving the page: nothing after it' );
	cases++;
}
{
	// S1: it waits for the focus in another field past the ten minutes: right before the send each condition is checked again, so it rests.
	const clock = { now: Date.now() };
	const page  = runAuto( { store: { 'ab-auto:pk': JSON.stringify( { click: clock.now - 60000 } ) }, focus: 'field', clock } );
	page.tick();
	assert.equal( page.sent.length, 0, 'not while the person types elsewhere' );
	clock.now += 600000;
	page.doc.activeElement = page.doc.body;
	page.tick();
	assert.equal( page.sent.length, 0, 'no send after the ten minutes' );
	assert.equal( page.said( page.built[ 0 ] ), 'Paused: fetching rests until you click Continue fetching.' );
	cases++;
}
{
	// S2 (Codex F2): a second tab whose page shows the answer of a click does not send a stand another tab sent in the last 25 seconds; the tab that sent it goes on with its answer.
	const store  = { 'ab-auto:pk': recent() };
	const first  = runAuto( { store, session: {}, answer: true } );
	first.tick();
	assert.equal( first.sent.length, 1, 'the first tab sends' );
	const second = runAuto( { store, session: {}, answer: true } );
	second.tick();
	assert.equal( second.sent.length, 0, 'the second tab does not send the same stand within 25 seconds, also with the answer on its page' );
	assert.equal( second.said( second.built[ 0 ] ), 'Paused: fetching rests until you click Continue fetching.' );
	const again  = runAuto( { store, session: first.session, answer: true } );
	again.tick();
	assert.equal( again.sent.length, 1, 'the tab that sent goes on with its own answer (the stage of the report stands still)' );
	cases++;
}

{
	// H-2 (H1 of «Holen»): a refused step the page solves itself (busy) is tried again after 1, 5 and 15 minutes, over
	// «Continue fetching», its sentence and button hidden meanwhile; the pause holds over a reload and in a second tab
	// (localStorage); five sends that failed in a row, and its sentence with «Continue fetching» stands, no send more.
	const clock = { now: Date.now() };
	const store = { 'ab-auto:pk': JSON.stringify( { click: clock.now } ) };
	const pauses = [];
	for ( let n = 0; n < 5; n++ ) {
		const page = runAuto( { forms: [ 'retry' ], store, clock, session: {} } );
		const form = page.built[ 0 ];
		assert.equal( page.said( form ), 'Fetching did not go through this time: this page tries again by itself in a few minutes.', 'try ' + n + ': the line, no button' );
		assert.ok( form.querySelectorAll( '[data-ab-auto-hide]' ).every( ( el ) => el.hidden ), 'the sentence and the button of the step are hidden while it waits' );
		assert.equal( page.pause( form ).hidden, true, 'no button while it waits' );
		if ( 1 === n ) {
			// A reload in the pause, and a second tab: no send before it is over.
			const again = runAuto( { forms: [ 'retry' ], store, clock: { now: clock.now + 1000 }, session: {} } );
			assert.ok( again.timers[ 0 ].ms > 200000, 'the pause goes on after a reload, also in another tab: ' + again.timers[ 0 ].ms );
		}
		pauses.push( page.wait()[ 0 ] );
		assert.equal( page.sent.length, 1, 'send ' + n );
		assert.deepEqual( page.sent[ 0 ].fields, { action: 'ab_mcp_transfer_pickup', pickup: 'go_on' }, 'over «Continue fetching»' );
	}
	assert.deepEqual( pauses, [ 60000, 300000, 900000, 900000, 900000 ], 'pauses of 1, 5, then 15 minutes' );
	// The answer of the fifth send was refused again: its sentence and «Continue fetching», nothing sent.
	const last = runAuto( { forms: [ 'retry' ], store, clock, session: {} } );
	const form = last.built[ 0 ];
	last.wait();
	assert.equal( last.sent.length, 0, 'after five failed sends no sixth' );
	assert.equal( last.said( form ), '', 'no line that it tries again' );
	assert.ok( form.querySelectorAll( '[data-ab-auto-hide]' ).every( ( el ) => ! el.hidden ), 'its sentence and «Continue fetching» stand' );
	// A click starts the count anew.
	last.submit( form, form.querySelector( 'button[value="go_on"]' ) );
	const fresh = runAuto( { forms: [ 'retry' ], store, clock, session: {} } );
	fresh.wait();
	assert.equal( fresh.sent.length, 1, 'after a click the page tries again by itself' );
	// The tries of its code: a code with two (import, chunks) tried twice already waits for the person; with five it tries on.
	const twice = () => ( { 'ab-auto:pk': JSON.stringify( { click: clock.now - 3600000, codes: { busy: 2 }, tries: 2, retries: 2 } ) } );
	const two   = runAuto( { forms: [ 'retry' ], store: twice(), clock, session: {}, tries: '2' } );
	two.wait();
	assert.equal( two.sent.length, 0, 'its two tries are used: the person' );
	assert.ok( two.built[ 0 ].querySelectorAll( '[data-ab-auto-hide]' ).every( ( el ) => ! el.hidden ), 'its sentence and its button' );
	const five = runAuto( { forms: [ 'retry' ], store: twice(), clock, session: {} } );
	five.wait();
	assert.equal( five.sent.length, 1, 'five tries: the third goes' );
	cases++;
}

{
	// H-4 (H2 of «Holen»): opening the page without a valid report presses «Fetch the state from staging» once, a
	// second after the load; after a failure no send before the pause (1, 5, 15 minutes from the last send, over a
	// reload and in another tab), then exactly one; five sends and the button stands, no sixth, until a click.
	const clock = { now: Date.now() };
	const store = {};
	const first = runAuto( { forms: [ 'open' ], store, clock, session: {} } );
	assert.equal( first.said( first.built[ 0 ] ), 'This page goes on by itself.' );
	first.tick();
	assert.equal( first.sent.length, 1, 'opening the page: one send' );
	assert.deepEqual( first.sent[ 0 ].fields, { action: 'ab_mcp_transfer_pickup', pickup: 'begin' }, 'over «Fetch the state from staging»' );
	const pauses = [ 1000 ];
	for ( let n = 1; n < 5; n++ ) {
		// The begin failed: the page shows the form of opening again.
		clock.now += 10000;
		const page = runAuto( { forms: [ 'open' ], store, clock, session: {} } );
		assert.equal( page.sent.length, 0, 'try ' + n + ': nothing before the pause' );
		assert.equal( page.said( page.built[ 0 ] ), 'Fetching did not go through this time: this page tries again by itself in a few minutes.', 'try ' + n + ': the line' );
		const tab = runAuto( { forms: [ 'open' ], store, clock: { now: clock.now + 1000 }, session: {} } );
		assert.ok( tab.timers[ 0 ].ms > 40000, 'the pause holds after a reload and in another tab: ' + tab.timers[ 0 ].ms );
		pauses.push( 10000 + page.wait()[ 0 ] );
		assert.equal( page.sent.length, 1, 'try ' + n + ': exactly one send after the pause' );
		assert.equal( page.sent[ 0 ].fields.pickup, 'begin' );
	}
	assert.deepEqual( pauses, [ 1000, 60000, 300000, 900000, 900000 ], 'pauses of 1, 5, then 15 minutes after each send' );
	clock.now += 3600000;
	const last = runAuto( { forms: [ 'open' ], store, clock, session: {} } );
	last.wait();
	assert.equal( last.sent.length, 0, 'five sends: no sixth' );
	assert.equal( last.said( last.built[ 0 ] ), '', 'no line' );
	assert.ok( last.built[ 0 ].querySelectorAll( 'button[value="begin"]' ).every( ( b ) => ! b.hidden && ! b.disabled ), '«Fetch the state from staging» stands' );
	last.submit( last.built[ 0 ], last.built[ 0 ].querySelector( 'button[value="begin"]' ) );
	const anew = runAuto( { forms: [ 'open' ], store, clock, session: {} } );
	anew.tick();
	assert.equal( anew.sent.length, 1, 'a click starts the count anew' );
	cases++;
}

{
	// H-4, two tabs: a tab that shows a report that holds keeps its time and ends the count; another tab with the form of
	// opening reloads instead of beginning while that report is younger than a day (once for it, then the server decides).
	const clock = { now: 1762683600000 };
	const store = { 'ab-auto:pk': JSON.stringify( { opens: 3, opened: clock.now - 4000000 } ) };
	const shown = runAuto( { forms: [ 'shown' ], store, clock, session: {} } );
	assert.equal( shown.sent.length + shown.timers.length, 0, 'a report: nothing goes' );
	assert.equal( JSON.parse( store[ 'ab-auto:pk:report' ] ).at, 1762680000000, 'its time for the other tabs' );
	assert.equal( JSON.parse( store[ 'ab-auto:pk' ] ).opens, undefined, 'a report ends the count' );
	const other = runAuto( { forms: [ 'open' ], store, clock, session: {} } );
	assert.equal( other.reloads.length, 1, 'another tab with the form of opening reloads' );
	other.wait();
	assert.equal( other.sent.length, 0, 'and begins nothing' );
	const after = runAuto( { forms: [ 'open' ], store, clock, session: {} } );
	after.tick();
	assert.deepEqual( [ after.reloads.length, after.sent.length ], [ 0, 1 ], 'once for that report; the page shows no report after the reload: it begins' );
	const old = runAuto( { forms: [ 'open' ], store: { 'ab-auto:pk:report': JSON.stringify( { at: clock.now - 90000000 } ) }, clock, session: {} } );
	old.tick();
	assert.deepEqual( [ old.reloads.length, old.sent.length ], [ 0, 1 ], 'a report older than a day: it begins' );
	// Another tab shows a report while this one waits a second to begin: reload, no send.
	const late = runAuto( { forms: [ 'open' ], store: {}, clock, session: {} } );
	late.store[ 'ab-auto:pk:report' ] = JSON.stringify( { at: clock.now - 1000 } );
	late.tick();
	assert.deepEqual( [ late.reloads.length, late.sent.length ], [ 1, 0 ], 'checked again right before the send' );
	cases++;
}

{
	// H-4, the fetching of another person: no begin; the button hidden while the page looks again after 1, 5, 15
	// minutes; after five looks it stands. A field changed and not saved: nothing goes, until it is as it was.
	const clock = { now: Date.now() };
	const store = {};
	const waits = [];
	for ( let n = 0; n < 5; n++ ) {
		const page = runAuto( { forms: [ 'look' ], store, clock, session: {} } );
		assert.ok( page.built[ 0 ].querySelectorAll( '[data-ab-auto-hide]' ).every( ( el ) => el.hidden ), 'look ' + n + ': no button' );
		waits.push( page.wait()[ 0 ] );
		assert.deepEqual( [ page.reloads.length, page.sent.length ], [ 1, 0 ], 'look ' + n + ': it reloads, it sends nothing' );
	}
	assert.deepEqual( waits, [ 60000, 300000, 900000, 900000, 900000 ] );
	const done = runAuto( { forms: [ 'look' ], store, clock, session: {} } );
	assert.equal( done.timers.length, 0, 'after five looks no more' );
	assert.ok( done.built[ 0 ].querySelectorAll( '[data-ab-auto-hide]' ).every( ( el ) => ! el.hidden ), 'its button stands' );
	// B1: the fetching of the other person counts as left off in 90 seconds: the page looks again a second after, not
	// after its pause of five minutes (then its button stands, the server draws no look for one left off).
	const soon = runAuto( { forms: [ 'look' ], store: { 'ab-auto:pk': JSON.stringify( { looks: 1, looked: clock.now } ) }, clock, session: {}, left: '90' } );
	assert.deepEqual( [ soon.wait()[ 0 ], soon.reloads.length ], [ 91000, 1 ], 'right after it counts as left off' );
	const later = runAuto( { forms: [ 'look' ], store: { 'ab-auto:pk': JSON.stringify( { looks: 0, looked: clock.now } ) }, clock, session: {}, left: '500' } );
	assert.equal( later.wait()[ 0 ], 60000, 'a pause that ends before: the pause' );
	const typed = runAuto( { forms: [ 'open' ], store: {}, clock, session: {} } );
	typed.field.defaultValue = '';
	typed.field.value        = 'https://staging.example.test';
	typed.fire( 'input', typed.field );
	typed.wait();
	assert.equal( typed.sent.length, 0, 'a field changed and not saved: no send' );
	typed.field.value = '';
	typed.wait();
	assert.equal( typed.sent.length, 1, 'as it was again: the send' );
	cases++;
}

{
	// B2 of the Behebung of «Holen»: an open takeover the page does not see refuses each «Continue fetching» (the runs
	// cannot be read): five sends at most, after 1, 5, then 15 minutes, its sentence standing while the page waits;
	// then no sixth, its sentence and «Continue fetching» stand.
	const clock  = { now: Date.now() };
	const store  = { 'ab-auto:pk': JSON.stringify( { click: clock.now } ) };
	const pauses = [];
	for ( let n = 0; n < 5; n++ ) {
		const page = runAuto( { forms: [ 'blind' ], store, clock, session: {} } );
		const form = page.built[ 0 ];
		assert.equal( page.said( form ), 'Fetching did not go through this time: this page tries again by itself in a few minutes.', 'send ' + n + ': it waits' );
		assert.equal( form.querySelector( 'p' ).hidden, false, 'send ' + n + ': its sentence stands while it waits' );
		assert.ok( form.querySelectorAll( '[data-ab-auto-hide]' ).every( ( el ) => el.hidden ), '«Continue fetching» hidden meanwhile' );
		assert.equal( page.timers.length, 1, 'one timer' );
		pauses.push( page.wait()[ 0 ] );
		assert.equal( page.sent.length, 1, 'send ' + n );
	}
	assert.deepEqual( pauses, [ 60000, 300000, 900000, 900000, 900000 ], 'pauses of 1, 5, then 15 minutes, never a second' );
	const last = runAuto( { forms: [ 'blind' ], store, clock, session: {} } );
	last.wait();
	assert.equal( last.sent.length, 0, 'after five no sixth' );
	assert.ok( last.built[ 0 ].querySelectorAll( '[data-ab-auto-hide]' ).every( ( el ) => ! el.hidden ), 'its sentence and «Continue fetching» stand' );
	cases++;
}

{
	// T-1 of part K4b of «Einrichtung»: while the live site waits for its copy the page looks again after 1, 5, then 15
	// minutes (1, 6, 21, 36, 51 after opening) and sends nothing; after five looks the sentence with «Check again», a
	// link on this page, stands, never «reload», and nothing more goes. The copy reports while the tab is open: the
	// next look shows the form of opening (the server draws it after the report), which begins fetching without a
	// click. Without a tab nothing begins: the report fetches nothing on either site (SyncCopyTest).
	assert.ok( CHECK.endsWith( 'use Check again, and fetching begins by itself.' ), 'the sentence after five looks, read from class-admin.php: ' + CHECK );
	const clock = { now: Date.now() };
	const store = {};
	const waits = [];
	for ( let n = 0; n < 5; n++ ) {
		const page = runAuto( { forms: [ 'place' ], store, clock, session: {} } );
		assert.equal( page.built[ 0 ].querySelector( 'p' ).hidden, true, 'look ' + n + ': the sentence hidden' );
		waits.push( page.wait()[ 0 ] );
		assert.deepEqual( [ page.reloads.length, page.sent.length ], [ 1, 0 ], 'look ' + n + ': it reloads, it sends nothing' );
	}
	assert.deepEqual( waits, [ 60000, 300000, 900000, 900000, 900000 ] );
	const done = runAuto( { forms: [ 'place' ], store, clock, session: {} } );
	const line = done.built[ 0 ].querySelector( 'p' );
	assert.deepEqual( [ done.timers.length, done.reloads.length, line.hidden ], [ 0, 0, false ], 'after five looks: no more, the sentence stands' );
	assert.deepEqual( [ line.querySelector( 'a' ).textContent, line.querySelector( 'a' ).attrs.href ], [ 'Check again', STAGING_URL ], 'a link on this page' );
	assert.ok( ! /reload/i.test( line.textContent ), 'never «reload»' );
	// The copy reports while the tab is open.
	const tab = runAuto( { forms: [ 'place' ], store: {}, clock, session: {} } );
	tab.wait();
	assert.equal( tab.reloads.length, 1, 'the page looks again' );
	const open = runAuto( { forms: [ 'open' ], store: tab.store, clock, session: {} } );
	open.tick();
	assert.deepEqual( open.sent.map( ( s ) => [ s.fields.action, s.fields.pickup ] ), [ [ 'ab_mcp_transfer_pickup', 'begin' ] ], 'fetching begins without a click' );
	cases++;
}

/* ---- «Make a staging copy» on «Staging» (O1, part 3): the button stays
 * locked until its one box is ticked, and locks again when the box is
 * cleared; a change elsewhere leaves it as it is. ---- */
{
	const listeners = {};
	const go   = { disabled: false };
	const form = { querySelector( sel ) { return '.ab-place__go' === sel ? go : null; } };
	const box  = { form, checked: false, classList: { contains: ( c ) => 'ab-place__consent' === c } };
	const other = { form, checked: true, classList: { contains: () => false } };
	const document = {
		addEventListener( kind, fn ) { ( listeners[ kind ] = listeners[ kind ] || [] ).push( fn ); },
		querySelector() { return null; },
		querySelectorAll( sel ) { return '.ab-place__consent' === sel ? [ box ] : []; },
		getElementById() { return null; },
	};
	const window = { abMcpAdmin: { ajaxUrl: '', nonce: 'n', screen: 'staging', stagingAnchors: [], stagingUrl: '' }, location: { hash: '' }, localStorage: { getItem() { return null; }, setItem() {} }, addEventListener() {} };
	vm.runInNewContext( code, { document, window, console } );
	const change = ( target ) => { for ( const fn of listeners.change || [] ) { fn( { target } ); } };
	assert.equal( go.disabled, true, 'locked until the box is ticked' );
	change( other );
	assert.equal( go.disabled, true, 'another field leaves it locked' );
	box.checked = true;
	change( box );
	assert.equal( go.disabled, false, 'ticked: «Make a staging copy» works' );
	box.checked = false;
	change( box );
	assert.equal( go.disabled, true, 'cleared: locked again' );
	cases++;
}

/* ---- V, part 2b: the row of the staging copy in «Is your AI connected?»
 * on the live site (AB_MCP_Admin::copy_row(), AICopyStatusTest). The page
 * never asks: where the server marked the finding as due, the browser asks
 * once when the page opens (reply=json, due=1) over the form «Check again»
 * and its nonce; «Check again» asks over the same handler without due and
 * without a reload. While it asks the row keeps its finding and the note
 * says «Checking…»; an answer of the handler sets the row in the words the
 * page brought along, the times in the site's zone and form; «running»
 * leaves the row and says why; without a valid answer the row stays as the
 * page drew it. Without fetch the form goes to the server as a form. ---- */
const COPY_DATA = {
	words: { ok: 'Verbunden', off: 'Noch nicht verbunden', bad: 'Nicht erreichbar' },
	used: 'Zuletzt verwendet am %s',
	unused: 'Noch nicht verwendet',
	checked: 'Geprüft am %s',
	ways: { no_connection: 'Way of no_connection.', no_permit: 'Way of no_permit.', permit_account: 'Way of permit_account.', key: 'Way of key.', no_answer: 'Way of no_answer.', role: 'Way of role.' },
	running: 'Gerade läuft ein Abholen. Gleich noch einmal prüfen.',
	checking: 'Wird geprüft …',
	go: { ok: '<a class="ab-btn ab-btn--sm" href="https://staging.example.com/x#ab-connected">Kopie öffnen</a>', off: '<a class="ab-btn ab-btn--sm" href="https://staging.example.com/x#ab-connect">Auf der Kopie verbinden</a>', bad: '<a class="ab-btn ab-btn--sm" href="https://staging.example.com/x#ab-connected">Kopie öffnen</a>', key: '<a href="https://example.test/y#ab-copy-share">Verbindung neu herstellen (key)</a>', role: '<a href="https://example.test/y#ab-copy-share">Verbindung neu herstellen (role)</a>' },
	time: { format: 'd.m.Y, H:i', zone: 'Europe/Zurich', offset: 3600 },
};
const COPY_OK = { state: 'ok', at: 1766066460, code: '', purpose: 'status', connected: true, writes: false, last_used: 1750000000 };

function runCopyRow( { due = false, answer = COPY_OK, ok = true, data = COPY_DATA, fetch = true, throws = false, when = false, manual = false, own = false } ) {
	const listeners = {};
	const sent = [];
	const matches = ( n, sel ) => {
		// Attribute, class or tag alone; the other parts of admin.js ask for more and find nothing here.
		const m = /^(?:\[([\w-]+)\]|\.([\w-]+)|([a-z]+))$/i.exec( sel );
		if ( ! m ) {
			return false;
		}
		if ( m[ 1 ] ) { return m[ 1 ] in n.attrs; }
		if ( m[ 2 ] ) { return ( n.attrs.class || '' ).split( ' ' ).includes( m[ 2 ] ); }
		return n.tagName === m[ 3 ].toUpperCase();
	};
	const node = ( tagName, attrs = {}, children = [], text = '' ) => {
		const n = {
			tagName, attrs, children, parentElement: null, textContent: text, innerHTML: '', outerHTML: '', disabled: false, dataset: {},
			getAttribute( k ) { return k in this.attrs ? this.attrs[ k ] : null; },
			setAttribute( k, v ) { this.attrs[ k ] = String( v ); },
			closest( sel ) { for ( let c = this; c; c = c.parentElement ) { if ( matches( c, sel ) ) { return c; } } return null; },
			all() { return this.children.flatMap( ( c ) => [ c, ...c.all() ] ); },
			querySelector( sel ) { return this.all().find( ( c ) => matches( c, sel ) ) || null; },
			querySelectorAll( sel ) { return this.all().filter( ( c ) => matches( c, sel ) ); },
		};
		for ( const c of children ) { c.parentElement = n; }
		return n;
	};
	const dot    = node( 'SPAN', { class: 'ab-linked__dot ab-linked__dot--ok', 'aria-hidden': 'true' } );
	const word   = node( 'SPAN', { class: 'ab-linked__word' }, [], 'Verbunden' );
	const small  = node( 'SMALL', { class: 'ab-linked__small' }, [], 'Noch nicht verwendet · Geprüft am 17.12.2025, 20:33' );
	const note   = node( 'SPAN', { class: 'ab-linked__note', role: 'status' } );
	const open   = node( 'SPAN', { class: 'ab-linked__open' } );
	open.innerHTML = 'the button the server drew';
	const button = node( 'BUTTON', { type: 'submit', class: 'ab-btn ab-btn--ghost ab-btn--sm' }, [], 'Erneut prüfen' );
	const form   = node( 'FORM', { class: 'ab-linked__again', method: 'post', action: 'https://example.test/wp-admin/admin-post.php' }, [
		node( 'INPUT', { type: 'hidden', name: 'action', value: 'ab_mcp_copy_status' } ),
		node( 'INPUT', { type: 'hidden', name: '_wpnonce', value: 'n-copy' } ),
		button,
	] );
	const rowAttrs = { class: 'ab-linked__row ab-linked__row--ok', 'data-ab-copy': JSON.stringify( data ) };
	if ( due ) {
		rowAttrs[ 'data-ab-copy-due' ] = '1';
	}
	// The time beside the word of a red finding (B2 of Codex at the end of V), as the page draws it since.
	const whenEl = when ? node( 'SPAN', { class: 'ab-linked__when' } ) : null;
	const row  = node( 'LI', rowAttrs, [ dot, node( 'SPAN', { class: 'ab-linked__text' }, [ node( 'SPAN', { class: 'ab-linked__name' }, [], 'Staging-Kopie' ), word, ...( whenEl ? [ whenEl ] : [] ), small, note ] ), node( 'SPAN', { class: 'ab-linked__acts' }, [ open, form ] ) ] );
	// The row of this site and «Create connection» below (A2 of Codex at the end of V).
	const ownRow = own ? node( 'LI', { class: 'ab-linked__row ab-linked__row--off', 'data-ab-own': '1' }, [ node( 'SPAN', { class: 'ab-linked__word' }, [], 'Noch nicht verbunden' ) ] ) : null;
	const create = own ? node( 'BUTTON', { type: 'button', class: 'ab-btn ab-create', 'data-default': '1' }, [], 'Verbindung erstellen' ) : null;
	const body = node( 'BODY', {}, [ node( 'SECTION', { id: 'ab-connected', class: 'ab-card ab-linked' }, [ node( 'UL', { class: 'ab-linked__rows' }, [ row, ...( ownRow ? [ ownRow ] : [] ) ] ) ] ), ...( create ? [ create ] : [] ) ] );
	const document = {
		addEventListener( kind, fn ) { ( listeners[ kind ] = listeners[ kind ] || [] ).push( fn ); },
		querySelector( sel ) { return body.querySelector( sel ); },
		querySelectorAll( sel ) { return body.querySelectorAll( sel ); },
		getElementById( id ) { return body.all().find( ( c ) => c.attrs.id === id ) || null; },
	};
	const window = {
		abMcpAdmin: { ajaxUrl: 'https://example.test/wp-admin/admin-ajax.php', nonce: 'n', screen: 'connection', stagingAnchors: [], stagingUrl: '' },
		location: { hash: '', replace() {} },
		localStorage: { getItem() { return null; }, setItem() {} },
		addEventListener() {},
		FormData: class {
			constructor( f ) {
				this.fields = {};
				for ( const i of ( f ? f.querySelectorAll( 'input' ) : [] ) ) { this.fields[ i.attrs.name ] = i.attrs.value; }
			}
			append( k, v ) { this.fields[ k ] = v; }
		},
	};
	// manual: each request waits until the test answers it, and the timers of the script run when the test says.
	const pending = [];
	const timers  = [];
	if ( fetch ) {
		window.fetch = ( url, init ) => {
			sent.push( { url, method: init.method, credentials: init.credentials, fields: init.body.fields } );
			if ( manual ) {
				return new Promise( ( resolve ) => pending.push( ( a ) => resolve( { ok: true, json: () => Promise.resolve( a ) } ) ) );
			}
			return Promise.resolve( { ok, json: () => ( throws ? Promise.reject( new SyntaxError( 'not JSON' ) ) : Promise.resolve( answer ) ) } );
		};
	}
	const clock = manual
		? { setTimeout: ( fn ) => timers.push( { fn, live: true } ) - 1, clearTimeout: ( id ) => { if ( timers[ id ] ) { timers[ id ].live = false; } } }
		: { setTimeout, clearTimeout };
	vm.runInNewContext( code, { document, window, console, navigator: {}, ...clock, Intl, Date, JSON } );
	const submit = async () => {
		let prevented = false;
		for ( const fn of listeners.submit || [] ) {
			fn( { target: form, preventDefault() { prevented = true; } } );
		}
		return prevented;
	};
	const settle = () => new Promise( ( r ) => setTimeout( r, 0 ) );
	const shown = () => ( { row: row.attrs.class, dot: dot.attrs.class, word: word.textContent, ...( whenEl ? { when: whenEl.textContent } : {} ), small: small.textContent, note: note.textContent, open: open.innerHTML, locked: button.disabled } );
	const click = ( target ) => { for ( const fn of listeners.click || [] ) { fn( { target, preventDefault() {} } ); } };
	const answerNext = ( i, a ) => pending[ i ]( a );
	const fire = ( i ) => { if ( timers[ i ].live ) { timers[ i ].live = false; timers[ i ].fn(); } };
	return { sent, submit, settle, shown, click, create, ownRow, answerNext, fire, timers };
}

{
	// Due: the page opens, the browser asks once with due, «Checking…» while it waits, the row keeps its finding.
	const page = runCopyRow( { due: true } );
	assert.equal( page.sent.length, 1, 'one question when the page opens' );
	assert.deepEqual( page.sent[ 0 ], { url: 'https://example.test/wp-admin/admin-post.php', method: 'POST', credentials: 'same-origin', fields: { action: 'ab_mcp_copy_status', _wpnonce: 'n-copy', reply: 'json', due: '1' } }, 'to the handler of the form, with its nonce' );
	assert.deepEqual( page.shown(), { row: 'ab-linked__row ab-linked__row--ok', dot: 'ab-linked__dot ab-linked__dot--ok', word: 'Verbunden', small: 'Noch nicht verwendet · Geprüft am 17.12.2025, 20:33', note: 'Wird geprüft …', open: 'the button the server drew', locked: true }, 'the last finding with its time, and «Checking…»' );
	await page.settle();
	assert.deepEqual( page.shown(), { row: 'ab-linked__row ab-linked__row--ok', dot: 'ab-linked__dot ab-linked__dot--ok', word: 'Verbunden', small: 'Zuletzt verwendet am 15.06.2025, 17:06 · Geprüft am 18.12.2025, 15:01', note: '', open: COPY_DATA.go.ok, locked: false }, 'the answer in the words and times of the page (summer time in June)' );
	cases++;
}
{
	// Not due: nothing on opening; «Check again» asks without due and without a reload.
	const page = runCopyRow( { answer: { state: 'off', at: 1766066460, code: '', purpose: 'status', connected: false, writes: false, last_used: 0 } } );
	assert.equal( page.sent.length, 0, 'a fresh finding: nothing asked on opening' );
	assert.equal( await page.submit(), true, 'the script sends it' );
	assert.deepEqual( page.sent.map( ( s ) => s.fields ), [ { action: 'ab_mcp_copy_status', _wpnonce: 'n-copy', reply: 'json' } ], 'Check again: no due' );
	await page.settle();
	assert.deepEqual( page.shown(), { row: 'ab-linked__row ab-linked__row--off', dot: 'ab-linked__dot ab-linked__dot--off', word: 'Noch nicht verbunden', small: 'Geprüft am 18.12.2025, 15:01', note: '', open: COPY_DATA.go.off, locked: false } );
	cases++;
}
{
	// A failed question: red, one line with its way, «Open the copy»; where it is not connected any more, the link that leads back.
	for ( const code of [ 'no_connection', 'no_permit', 'permit_account', 'key', 'no_answer', 'role' ] ) {
		const page = runCopyRow( { answer: { state: 'bad', at: 1766066460, code } } );
		await page.submit();
		await page.settle();
		assert.deepEqual( page.shown(), { row: 'ab-linked__row ab-linked__row--bad', dot: 'ab-linked__dot ab-linked__dot--bad', word: 'Nicht erreichbar', small: 'Way of ' + code + '.', note: '', open: COPY_DATA.go[ code ] || COPY_DATA.go.bad, locked: false }, code );
	}
	cases++;
}
{
	// The lock is held: nothing was asked, the row keeps its finding and says why.
	const page = runCopyRow( { due: true, answer: { state: 'ok', at: 1766000000, code: 'running' } } );
	await page.settle();
	assert.deepEqual( page.shown(), { row: 'ab-linked__row ab-linked__row--ok', dot: 'ab-linked__dot ab-linked__dot--ok', word: 'Verbunden', small: 'Noch nicht verwendet · Geprüft am 17.12.2025, 20:33', note: 'Gerade läuft ein Abholen. Gleich noch einmal prüfen.', open: 'the button the server drew', locked: false } );
	cases++;
}
{
	// No valid answer of the handler (a refusal of the server, a page instead of JSON, a code the row has no
	// words for, a value of the wrong kind, a text of the copy): the row as the page drew it.
	const drawn = { row: 'ab-linked__row ab-linked__row--ok', dot: 'ab-linked__dot ab-linked__dot--ok', word: 'Verbunden', small: 'Noch nicht verwendet · Geprüft am 17.12.2025, 20:33', note: '', open: 'the button the server drew', locked: false };
	for ( const [ name, args ] of [
		[ 'status 403', { ok: false } ],
		[ 'not JSON', { throws: true } ],
		[ 'no key confirmed', { answer: { state: 'off', at: 0, code: 'anchor' } } ],
		[ 'a code of the pickup', { answer: { state: 'bad', at: 1766066460, code: 'not_taken' } } ],
		[ 'connected a string', { answer: { ...COPY_OK, connected: 'yes' } } ],
		[ 'last_used below 0', { answer: { ...COPY_OK, last_used: -1 } } ],
		[ 'no time', { answer: { ...COPY_OK, at: 0 } } ],
		[ 'null', { answer: null } ],
	] ) {
		const page = runCopyRow( { due: true, ...args } );
		await page.settle();
		assert.deepEqual( page.shown(), drawn, name );
	}
	cases++;
}
{
	// The zone of the site unknown to the browser: the offset the page brought along.
	const page = runCopyRow( { due: true, data: { ...COPY_DATA, time: { format: 'Y-m-d H:i', zone: 'Not/AZone', offset: 3600 } } } );
	await page.settle();
	assert.equal( page.shown().small, 'Zuletzt verwendet am 2025-06-15 16:06 · Geprüft am 2025-12-18 15:01' );
	// Without fetch the form goes to the server as a form.
	const plain = runCopyRow( { fetch: false } );
	assert.equal( await plain.submit(), false, 'not prevented' );
	assert.equal( plain.shown().note, '' );
	cases++;
}

/* ---- V after Codex at the end of the branch: B2 (a red finding shows its
 * time beside the word, the small line keeps its way), B4 (an answer that
 * comes after its time ends no newer question), B5 (the answer of the
 * handler is taken only as strictly as the receiver of the copy's answer
 * takes it, the four values and the state), B7 (a fault of this site keeps
 * the row and says so), A2 (a connection made on the page puts the row of
 * this site in the card, without a reload). ---- */
const COPY_FAILED = 'Die Prüfung konnte auf dieser Website nicht gespeichert werden.';
{
	// B2: red, the time of the question beside the word; then green, the time back in the small line.
	const page = runCopyRow( { when: true, answer: { state: 'bad', at: 1766066460, code: 'no_answer' } } );
	await page.submit();
	await page.settle();
	assert.deepEqual( [ page.shown().word, page.shown().when, page.shown().small ], [ 'Nicht erreichbar', '· Geprüft am 18.12.2025, 15:01', 'Way of no_answer.' ], 'beside the word, one line of its way' );
	const green = runCopyRow( { when: true } );
	await green.submit();
	await green.settle();
	assert.deepEqual( [ green.shown().when, green.shown().small ], [ '', 'Zuletzt verwendet am 15.06.2025, 17:06 · Geprüft am 18.12.2025, 15:01' ], 'green: nothing beside the word' );
	cases++;
}
{
	// B4: question A runs past its time, B begins, then A comes: it ends nothing; B's answer sets the row.
	const page = runCopyRow( { manual: true } );
	await page.submit();
	assert.equal( page.sent.length, 1 );
	page.fire( 0 );
	assert.deepEqual( [ page.shown().note, page.shown().locked ], [ '', false ], 'A over its time: the row as drawn, the button free' );
	await page.submit();
	assert.equal( page.sent.length, 2, 'B asks' );
	page.answerNext( 0, { state: 'bad', at: 1766000000, code: 'no_connection' } );
	await page.settle();
	assert.deepEqual( [ page.shown().word, page.shown().note, page.shown().locked ], [ 'Verbunden', 'Wird geprüft …', true ], 'the late answer of A ends nothing: B still asks' );
	page.answerNext( 1, { state: 'off', at: 1766066460, code: '', purpose: 'status', connected: false, writes: false, last_used: 0 } );
	await page.settle();
	assert.deepEqual( [ page.shown().word, page.shown().small, page.shown().note, page.shown().locked ], [ 'Noch nicht verbunden', 'Geprüft am 18.12.2025, 15:01', '', false ], 'B sets the row' );
	cases++;
}
{
	// B5: an answer that lacks a value of the copy, or whose state does not fit, sets nothing.
	const drawn = { row: 'ab-linked__row ab-linked__row--ok', dot: 'ab-linked__dot ab-linked__dot--ok', word: 'Verbunden', small: 'Noch nicht verwendet · Geprüft am 17.12.2025, 20:33', note: '', open: 'the button the server drew', locked: false };
	const without = ( key ) => { const a = { ...COPY_OK, state: 'ok', connected: true }; delete a[ key ]; return a; };
	for ( const [ name, answer ] of [
		[ 'no purpose', without( 'purpose' ) ],
		[ 'no writes', without( 'writes' ) ],
		[ 'no state', without( 'state' ) ],
		[ 'Codex B5: time, empty code, connected, last_used alone', { at: 1766066460, code: '', connected: true, last_used: 1750000000 } ],
		[ 'another purpose', { ...COPY_OK, purpose: 'inventory' } ],
		[ 'writes not a bool', { ...COPY_OK, writes: 1 } ],
		[ 'a state that does not fit', { ...COPY_OK, state: 'off' } ],
		[ 'a fifth key', { ...COPY_OK, label: 'Claude' } ],
		[ 'a red code with values', { state: 'bad', at: 1766066460, code: 'key', connected: false } ],
		[ 'a red code not red', { state: 'ok', at: 1766066460, code: 'key' } ],
		[ 'running without a state', { at: 1766000000, code: 'running' } ],
	] ) {
		const page = runCopyRow( { due: true, answer } );
		await page.settle();
		assert.deepEqual( page.shown(), drawn, name );
	}
	cases++;
}
{
	// B7: this site could not store the question or its finding: the row as it was, the note says why.
	const page = runCopyRow( { due: true, answer: { state: 'ok', at: 1766000000, code: 'failed' }, data: { ...COPY_DATA, failed: COPY_FAILED } } );
	await page.settle();
	assert.deepEqual( page.shown(), { row: 'ab-linked__row ab-linked__row--ok', dot: 'ab-linked__dot ab-linked__dot--ok', word: 'Verbunden', small: 'Noch nicht verwendet · Geprüft am 17.12.2025, 20:33', note: COPY_FAILED, open: 'the button the server drew', locked: false } );
	cases++;
}
{
	// A2: «Create connection» puts the row of this site the server measured again in the card, without a reload.
	const own  = '<li class="ab-linked__row ab-linked__row--ok" data-ab-own="1"><span class="ab-linked__word">Verbunden</span></li>';
	const page = runCopyRow( { own: true, answer: { success: true, data: { token: 'abmcp_x', endpoint: 'https://example.test/wp-json/alphabridge/v1/mcp', connector: '', pathAuth: false, hash: 'h', row: '', own } } } );
	assert.equal( page.sent.length, 0, 'nothing asked on opening' );
	page.click( page.create );
	await page.settle();
	assert.deepEqual( page.sent.map( ( s ) => [ s.url, s.fields.action ] ), [ [ 'https://example.test/wp-admin/admin-ajax.php', 'ab_mcp_create_token' ] ] );
	assert.equal( page.ownRow.outerHTML, own, 'the row of this site as the server drew it now' );
	cases++;
}

/* ---- T7 of S1-2 on a stand-in of the card «Restore points», as
 * AB_MCP_Admin draws a point (RestorePointsCardTest): «Back to <time>» and ✕
 * send their form without the field of the question; the question waits
 * hidden beside them. A click on either shows its question and sends
 * nothing; «Yes, go back» and «Yes, remove», which carry the field, send;
 * «Cancel» hides the question again. Where the page has no question (the
 * card is locked), the button is left to send, and the page asks. ---- */
function runRestorePoints( { withQuestions = true } = {} ) {
	const listeners = {};
	const node = ( attrs, parent = null ) => ( {
		attrs, parent, hidden: 'hidden' in attrs, focused: false,
		getAttribute( k ) { return k in this.attrs ? String( this.attrs[ k ] ) : null; },
		setAttribute( k, v ) { this.attrs[ k ] = String( v ); },
		closest( sel ) {
			for ( let n = this; n; n = n.parent ) {
				if ( ( n.attrs.class || '' ).split( ' ' ).includes( sel.slice( 1 ) ) ) { return n; }
			}
			return null;
		},
		querySelector( sel ) { return 'button' === sel ? ( this.button || null ) : ( '.ab-rp__title' === sel ? ( this.title || null ) : null ); },
		focus() { this.focused = true; },
	} );
	const byId  = {};
	const parts = {};
	for ( const kind of [ 'back', 'remove' ] ) {
		const open = node( { class: 'back' === kind ? 'ab-btn ab-btn--ghost ab-rp__open' : 'ab-rp__x ab-rp__open', 'data-ask': 'ab-rp-ask-' + kind + '-1', 'aria-expanded': 'false', type: 'submit' } );
		const ask  = node( { class: 'ab-rp__ask', id: 'ab-rp-ask-' + kind + '-1', hidden: '' } );
		const yes  = node( { class: 'ab-btn', type: 'submit', form: 'ab-rp-' + kind + '-1', name: 'confirm', value: '1' }, ask );
		const no   = node( { class: 'ab-btn ab-btn--ghost ab-rp__cancel', href: '#ab-restore-points' }, ask );
		ask.button = yes;
		// «Go back to …?» is the title of the question before «Back to», reachable by the focus (tabindex -1); the one before ✕ has none.
		const title = 'back' === kind ? node( { class: 'ab-rp__title', tabindex: '-1' }, ask ) : null;
		ask.title   = title;
		if ( withQuestions ) {
			byId[ ask.attrs.id ] = ask;
		}
		parts[ kind ] = { open, ask, yes, no, title };
	}
	const document = {
		addEventListener( kind, fn ) { ( listeners[ kind ] = listeners[ kind ] || [] ).push( fn ); },
		querySelector( sel ) {
			const m = /^\[data-ask="([\w-]+)"\]$/.exec( sel );
			return m ? Object.values( parts ).map( ( p ) => p.open ).find( ( o ) => o.attrs[ 'data-ask' ] === m[ 1 ] ) || null : null;
		},
		querySelectorAll() { return []; },
		getElementById( id ) { return byId[ id ] || null; },
	};
	const window = {
		location: { hash: '' },
		localStorage: { getItem() { return null; }, setItem() {} },
		addEventListener() {},
	};
	vm.runInNewContext( code, { document, window, console } );
	// A click on a node: whether it was kept from sending (or following its link).
	const click = ( target ) => {
		let prevented = false;
		for ( const fn of listeners.click || [] ) {
			fn( { target, preventDefault() { prevented = true; } } );
		}
		return prevented;
	};
	return { parts, click };
}

for ( const kind of [ 'back', 'remove' ] ) {
	const page = runRestorePoints();
	const { open, ask, yes, no, title } = page.parts[ kind ];
	assert.equal( ask.hidden, true, kind + ': the question waits hidden' );
	assert.equal( page.click( open ), true, kind + ': the button sends nothing' );
	assert.equal( ask.hidden, false, kind + ': its question shows' );
	assert.equal( open.getAttribute( 'aria-expanded' ), 'true', kind + ': and says so' );
	if ( 'back' === kind ) {
		// Codex B: the focus on «Yes, go back» let Enter go back before the exceptions could be read.
		assert.equal( title.focused, true, 'back: the title «Go back to …?» has the focus' );
		assert.equal( yes.focused, false, 'back: not «Yes, go back», so Enter does not go back at once' );
	} else {
		assert.equal( yes.focused, true, kind + ': «Yes» has the focus' );
	}
	assert.equal( page.parts[ 'back' === kind ? 'remove' : 'back' ].ask.hidden, true, kind + ': the other question stays hidden' );
	assert.equal( page.click( no ), true, kind + ': «Cancel» stays on the page' );
	assert.equal( ask.hidden, true, kind + ': the question hides again' );
	assert.equal( open.getAttribute( 'aria-expanded' ), 'false', kind + ': and says so' );
	assert.equal( page.click( open ), true, kind + ': asked again' );
	assert.equal( page.click( yes ), false, kind + ': «Yes» with the field sends' );
	cases++;

	const locked = runRestorePoints( { withQuestions: false } );
	assert.equal( locked.click( locked.parts[ kind ].open ), false, kind + ': without a question on the page the form goes, and the page asks' );
	cases++;
}

/* ---- R2: the card «Show the copy to someone» on the live site
 * (AB_MCP_Admin::copy_share_html(), CopyBoardTest). The page never waits for
 * the copy: where the server marked its state as due, the browser asks once
 * in the background, over the form «Check again» and its nonce (reply=json,
 * due=1), and puts in the card the server drew. The fetching that begins by
 * itself comes first; a lock that is held is no fault, it is asked again
 * later. The card stays while the person does something in it. «Check again»
 * asks without due; a step goes to the server as a form, once. With
 * { points: true } the card «Restore points» of the copy stands under it
 * (R3a): one question, one answer for both. ---- */
const SHARE_NEW  = '<section class="ab-card ab-share" id="ab-copy-share">new</section>';
const POINTS_NEW = '<section class="ab-card ab-rp" id="ab-restore-points">new</section>';
// One that is shared, with what its button copies and the seconds left; the card the page has copies x.
const shareCard = ( copy, left ) => `<section class="ab-card ab-share" id="ab-copy-share"><button class="ab-copy" data-copy="${ copy }" data-left="${ left }">x</button></section>`;

// The card that leads back to a copy that is not connected any more (copy_lost_html()): the button in it copies the address of the live site.
const SHARE_LOST = '<section class="ab-card ab-share ab-share--lost" id="ab-copy-share" data-ab-lost="1">lost</section>';

function runShare( { due = false, fetch = true, auto = null, fetching = null, left = '100', lost = false, points = false } = {} ) {
	const listeners = {};
	const sent      = [];
	const pending   = [];
	const timers    = [];
	const puts      = [];
	let now         = 1766000000000;
	const matches   = ( n, sel ) => sel.split( ',' ).map( ( s ) => s.trim() ).some( ( s ) => {
		if ( s.endsWith( ':hover' ) ) { return n.hovered && n.tagName === s.slice( 0, -6 ).toUpperCase(); }
		const own = /^([a-z]+)\[([\w-]+)(?:="([^"]*)")?\]$/i.exec( s );
		if ( own ) { return n.tagName === own[ 1 ].toUpperCase() && own[ 2 ] in n.attrs && ( undefined === own[ 3 ] || n.attrs[ own[ 2 ] ] === own[ 3 ] ); }
		const m = /^(?:#([\w-]+)|\.([\w-]+)|\.([\w-]+)\[([\w-]+)\]|\[([\w-]+)\]|([a-z]+))$/i.exec( s );
		if ( ! m ) { return false; }
		const has = ( c ) => ( n.attrs.class || '' ).split( ' ' ).includes( c );
		if ( m[ 1 ] ) { return n.attrs.id === m[ 1 ]; }
		if ( m[ 2 ] ) { return has( m[ 2 ] ); }
		if ( m[ 3 ] ) { return has( m[ 3 ] ) && m[ 4 ] in n.attrs; }
		return m[ 5 ] ? m[ 5 ] in n.attrs : n.tagName === m[ 6 ].toUpperCase();
	} );
	const node = ( tagName, attrs = {}, children = [] ) => {
		const n = {
			tagName, attrs, children, id: attrs.id || '', parentElement: null, textContent: '', disabled: false, hidden: false, hovered: false,
			getAttribute( k ) { return k in this.attrs ? this.attrs[ k ] : null; },
			setAttribute( k, v ) { this.attrs[ k ] = String( v ); },
			closest( sel ) { for ( let c = this; c; c = c.parentElement ) { if ( matches( c, sel ) ) { return c; } } return null; },
			contains( other ) { for ( let c = other; c; c = c.parentElement ) { if ( c === this ) { return true; } } return false; },
			all() { return this.children.flatMap( ( c ) => [ c, ...c.all() ] ); },
			querySelector( sel ) { return this.all().find( ( c ) => matches( c, sel ) ) || null; },
			querySelectorAll( sel ) { return this.all().filter( ( c ) => matches( c, sel ) ); },
			focus() { document.activeElement = this; },
			// As in a browser: the focus of what goes is on nothing.
			remove() {
				if ( document.activeElement && this.contains( document.activeElement ) ) { document.activeElement = null; }
				if ( current && current.el === this ) { current = { ...current, el: null }; } else if ( under && under.el === this ) { under = null; } else { this.parentElement.children = this.parentElement.children.filter( ( c ) => c !== this ); }
			},
		};
		for ( const c of children ) { c.parentElement = n; }
		return n;
	};
	let current = null;
	// The card «Restore points» under it, null for none: with «Check again», ✕ of a point and its question, «Save this state»; every one put there anew.
	let under   = null;
	const placed = [];
	const below  = () => {
		const again = node( 'FORM', { class: 'ab-share__again', action: 'https://example.test/wp-admin/admin-post.php' }, [ node( 'INPUT', { name: 'action', value: 'ab_mcp_copy_board' } ), node( 'INPUT', { name: '_wpnonce', value: 'n-board' } ), node( 'INPUT', { name: 'card', value: 'points' } ), node( 'BUTTON', { type: 'submit' } ) ] );
		const cross = node( 'FORM', { class: 'ab-rp__remove', id: 'ab-rp-remove-a' }, [ node( 'BUTTON', { type: 'submit', class: 'ab-rp__open' } ) ] );
		const yes   = node( 'BUTTON', { type: 'submit', name: 'confirm' } );
		const ask   = node( 'DIV', { class: 'ab-rp__ask' }, [ yes ] );
		const save  = node( 'FORM', { class: 'ab-rp__save' }, [ node( 'BUTTON', { type: 'submit' } ) ] );
		const note  = node( 'SPAN', { class: 'ab-share__note', 'data-checking': 'Wird geprüft …', 'data-working': 'Wird ausgeführt …' } );
		ask.hidden  = true;
		under       = { el: node( 'SECTION', { id: 'ab-restore-points', class: 'ab-card ab-rp' }, [ cross, ask, save, again, note ] ), again, cross, ask, yes, save, note };
	};
	const draw  = ( marked ) => {
		const step  = node( 'FORM', { class: 'ab-preview__share' }, [ node( 'BUTTON', { type: 'submit' } ) ] );
		const again = node( 'FORM', { class: 'ab-share__again', action: 'https://example.test/wp-admin/admin-post.php' }, [ node( 'INPUT', { name: 'action', value: 'ab_mcp_copy_board' } ), node( 'INPUT', { name: '_wpnonce', value: 'n-board' } ), node( 'BUTTON', { type: 'submit' } ) ] );
		const copy  = node( 'BUTTON', { type: 'button', class: 'ab-btn ab-copy', 'data-copy': 'x', 'data-left': left } );
		const pass  = node( 'INPUT', { class: 'ab-select ab-share__password', value: 'x' } );
		const note  = node( 'SPAN', { class: 'ab-share__note', 'data-checking': 'Wird geprüft …', 'data-working': 'Wird ausgeführt …' } );
		const code  = node( 'TEXTAREA', { name: 'pairing_code' } );
		const save  = node( 'FORM', {}, [ code, node( 'BUTTON', { type: 'submit' } ) ] );
		code.value  = code.defaultValue = '';
		const el    = lost ? node( 'SECTION', { id: 'ab-copy-share', class: 'ab-card ab-share', 'data-ab-lost': '1', ...( marked ? { 'data-ab-share-due': '1' } : {} ) }, [ node( 'DIV', { class: 'ab-field' }, [ node( 'BUTTON', { type: 'button', class: 'ab-btn ab-copy', 'data-copy': 'live' } ) ] ), save, again, note ] ) : node( 'SECTION', { id: 'ab-copy-share', class: 'ab-card ab-share', ...( marked ? { 'data-ab-share-due': '1' } : {} ) }, [ node( 'LABEL', { class: 'ab-share__field ab-field' }, [ node( 'INPUT', { class: 'ab-select ab-share__link' } ) ] ), node( 'LABEL', { class: 'ab-share__field ab-field' }, [ pass ] ), node( 'P', {}, [ copy ] ), step, again, note ] );
		Object.defineProperty( el, 'outerHTML', { set( html ) { puts.push( html ); draw( false ); } } );
		el.insertAdjacentHTML = ( where, html ) => { placed.push( [ where, html ] ); below(); };
		current = { el, step, again, copy, note, code, save };
	};
	const say      = auto ? node( 'SPAN', { 'data-ab-auto-say': auto } ) : null;
	const other    = node( 'INPUT' );
	other.value    = other.defaultValue = '';
	// The form of the fetching beside the card (pickup_html()), which the script itself sends: a second after the load, or
	// ({ retry: seconds }) as a refused step whose last send lies so long ago that its pause of a minute ends in so many seconds.
	const store    = { 'ab-auto:pk': JSON.stringify( { click: now - 60000, sent: fetching ? now - 60000 + 1000 * ( fetching.retry || 0 ) : 0 } ) };
	const pages    = [];
	const goes     = ! fetching ? null : node( 'FORM', { 'data-ab-auto-key': 'pk', 'data-ab-auto': 'objects:7', 'data-ab-auto-press': 'go_on', 'data-ab-auto-fresh': '0', ...( fetching.retry ? { 'data-ab-auto-retry': '5', 'data-ab-auto-wait': '1', 'data-ab-auto-code': 'busy' } : {} ) }, [
		node( 'BUTTON', { value: 'go_on' } ),
		node( 'P', { 'data-ab-auto-line': '' }, [ 'goes', 'working', 'long', 'rest', 'wait' ].map( ( what ) => { const s = node( 'SPAN', { 'data-ab-auto-say': what } ); s.hidden = true; return s; } ).concat( node( 'BUTTON', { 'data-ab-auto-pause': '' } ) ) ),
	] );
	if ( goes ) { goes.requestSubmit = () => { fire( 'submit', goes ); pages.push( 'fetching' ); }; }
	const document = {
		activeElement: null,
		// A listener that captures runs before every other.
		addEventListener( kind, fn, capture ) { listeners[ kind ] = capture ? [ fn, ...( listeners[ kind ] || [] ) ] : [ ...( listeners[ kind ] || [] ), fn ]; },
		querySelector( sel ) { return matches( current.el, sel ) ? current.el : current.el.querySelector( sel ); },
		querySelectorAll( sel ) { return [ other, ...( say ? [ say ] : [] ), ...( goes ? [ goes, ...goes.all() ] : [] ), current.el, ...current.el.all() ].filter( ( c ) => matches( c, sel ) ); },
		getElementById( id ) { return 'ab-copy-share' === id ? current.el : ( 'ab-restore-points' === id && under ? under.el : null ); },
		// A template: of the card in it only its copy button.
		createElement() {
			return { set innerHTML( html ) {
				const b      = /class="ab-copy" data-copy="([^"]*)" data-left="(\d+)"/.exec( html );
				const gone   = html.includes( 'data-ab-lost' );
				this.content = node( 'DIV', {}, b || gone ? [ node( 'SECTION', gone ? { 'data-ab-lost': '1' } : {}, [ node( 'BUTTON', { class: 'ab-copy', 'data-copy': b ? b[ 1 ] : 'live', ...( b ? { 'data-left': b[ 2 ] } : {} ) } ) ] ) ] : [] );
			} };
		},
	};
	draw( due );
	if ( points ) { below(); }
	const window = {
		abMcpAdmin: { ajaxUrl: '', nonce: 'n', screen: 'staging', stagingAnchors: [], stagingUrl: '' },
		location: { hash: '', replace() {}, reload() { pages.push( 'reload' ); } },
		localStorage: { getItem( k ) { return fetching && k in store ? store[ k ] : null; }, setItem( k, v ) { store[ k ] = v; }, ...( fetching ? { removeItem( k ) { delete store[ k ]; } } : {} ) },
		addEventListener() {},
		FormData: class {
			constructor( f ) { this.fields = {}; for ( const i of f.querySelectorAll( 'input' ) ) { this.fields[ i.attrs.name ] = i.attrs.value; } }
			append( k, v ) { this.fields[ k ] = v; }
		},
	};
	if ( fetch ) {
		window.fetch = ( url, init ) => { sent.push( { url, method: init.method, credentials: init.credentials, fields: init.body.fields } ); return new Promise( ( resolve ) => pending.push( resolve ) ); };
	}
	const fire = ( kind, target ) => {
		const e = { target, defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
		for ( const fn of listeners[ kind ] || [] ) { fn( e ); }
		return e.defaultPrevented;
	};
	class Clock extends Date { static now() { return now; } }
	vm.runInNewContext( code, { document, window, console, navigator: {}, Date: Clock, Intl, JSON, setTimeout: ( fn, ms ) => timers.push( { fn, at: now + ms } ), clearTimeout: ( id ) => { if ( timers[ id - 1 ] ) { timers[ id - 1 ].fn = null; } } } );
	const settle = () => new Promise( ( r ) => setTimeout( r, 0 ) );
	return {
		sent, puts, placed, other, document, pages, fire,
		get points() { return under; },
		pause() { for ( const fn of listeners.click ) { fn( { target: goes.querySelector( '[data-ab-auto-pause]' ) } ); } },
		// The link, the password and the button that copies both, as they stand on the card.
		offers() { return [ '.ab-share__link', '.ab-share__password', '.ab-copy' ].map( ( sel ) => null !== current.el.querySelector( sel ) ); },
		said() { return goes.querySelectorAll( '[data-ab-auto-say]' ).filter( ( s ) => ! s.hidden ).map( ( s ) => s.attrs[ 'data-ab-auto-say' ] ); },
		get card() { return current; },
		auto( what ) { say.hidden = null === what; },
		async answer( a, ok = true ) { pending.shift()( { ok, json: () => ( a instanceof Error ? Promise.reject( a ) : Promise.resolve( a ) ) } ); await settle(); },
		// The clock goes on, and every timer whose time came runs.
		async wait( ms ) {
			const end = now + ms;
			for ( let next; ( next = timers.filter( ( t ) => t.fn && t.at <= end ).sort( ( x, y ) => x.at - y.at )[ 0 ] ); ) { now = next.at; const fn = next.fn; next.fn = null; fn(); }
			now = end;
			await settle();
		},
	};
}

{
	// Due: one question in the background with due; the card stands meanwhile, then the one the server drew takes its place.
	const page = runShare( { due: true } );
	assert.deepEqual( page.sent, [ { url: 'https://example.test/wp-admin/admin-post.php', method: 'POST', credentials: 'same-origin', fields: { action: 'ab_mcp_copy_board', _wpnonce: 'n-board', reply: 'json', due: '1' } } ] );
	assert.deepEqual( [ page.card.note.textContent, page.puts.length ], [ 'Wird geprüft …', 0 ] );
	await page.wait( 5000 );
	await page.answer( { html: SHARE_NEW, later: false } );
	assert.deepEqual( [ page.puts, page.card.note.textContent, page.document.activeElement ], [ [ SHARE_NEW ], '', null ], 'and the focus stays where it is' );
	assert.equal( page.card.copy.attrs[ 'data-left' ], '100', 'the seconds left count from when the question went out, never more than there are' );
	assert.equal( page.sent.length, 1, 'once' );
	cases++;
}
{
	// Not due: nothing by itself. «Check again»: without due, without a reload; the focus goes to its button in the new card.
	const page = runShare();
	assert.equal( page.sent.length, 0 );
	assert.equal( page.fire( 'submit', page.card.again ), true );
	assert.deepEqual( page.sent.map( ( s ) => s.fields ), [ { action: 'ab_mcp_copy_board', _wpnonce: 'n-board', reply: 'json' } ] );
	assert.equal( page.card.again.children[ 2 ].disabled, true );
	page.card.again.children[ 2 ].focus();
	await page.answer( { html: SHARE_NEW, later: false } );
	assert.equal( page.puts.length, 1, 'also with the focus in the card: the person asked for it' );
	assert.equal( page.document.activeElement, page.card.again.children[ 2 ] );
	// Without fetch the form goes to the server.
	assert.equal( runShare( { fetch: false } ).fire( 'submit', page.card.again ), false );
	cases++;
}
{
	// K1: the copy is not connected any more: the password goes at once, and the page is drawn anew, as nothing can go live from it; so it is where the copy is back.
	const page = runShare( { due: true } );
	await page.answer( { html: SHARE_LOST, later: false } );
	assert.deepEqual( [ page.pages, page.puts, page.offers().slice( 1 ) ], [ [ 'reload' ], [], [ false, false ] ] );
	const back = runShare( { due: true, lost: true } );
	await back.answer( { html: SHARE_NEW, later: false } );
	assert.deepEqual( [ back.pages, back.puts ], [ [ 'reload' ], [] ] );
	// Not under what the person typed elsewhere on the page: then the card alone.
	const typed = runShare( { due: true } );
	typed.other.value = 'x';
	await typed.answer( { html: SHARE_LOST, later: false } );
	assert.deepEqual( [ typed.pages, typed.puts ], [ [], [ SHARE_LOST ] ] );
	cases++;
}
{
	// The card that leads back: the same again takes its place, never under a code the person pasted, also after «Check again»; «Save and fetch» goes to the server once, and the address of the live site stays to copy.
	const page = runShare( { due: true, lost: true } );
	await page.answer( { html: SHARE_LOST, later: false } );
	assert.deepEqual( [ page.pages, page.puts ], [ [], [ SHARE_LOST ] ] );
	page.card.code.value = 'a code';
	assert.equal( page.fire( 'submit', page.card.again ), true );
	await page.answer( { html: SHARE_LOST, later: false } );
	await page.wait( 60000 );
	assert.deepEqual( [ page.puts.length, page.card.code.value ], [ 1, 'a code' ] );
	assert.equal( page.fire( 'submit', page.card.save ), false );
	assert.deepEqual( [ page.card.note.textContent, null !== page.card.el.querySelector( '.ab-copy' ) ], [ 'Wird ausgeführt …', true ] );
	assert.equal( page.fire( 'submit', page.card.save ), true, 'once' );
	cases++;
}
{
	// The lock is held: no fault, nothing is said; asked again later, a few times.
	const page = runShare( { due: true, left: '1000' } );
	for ( let i = 1; i <= 7; i++ ) {
		assert.equal( page.sent.length, i );
		await page.answer( { html: '', later: true } );
		assert.deepEqual( [ page.puts.length, page.card.note.textContent ], [ 0, '' ] );
		await page.wait( 10000 );
		assert.equal( page.sent.length, i, 'not at once' );
		await page.wait( 10000 );
	}
	assert.equal( page.sent.length, 7, 'then the person' );
	cases++;
}
{
	// The fetching that begins by itself comes first.
	const page = runShare( { due: true, auto: 'goes' } );
	await page.wait( 60000 );
	assert.equal( page.sent.length, 0, 'it waits' );
	page.auto( null );
	await page.wait( 3000 );
	assert.equal( page.sent.length, 1, 'and asks once the fetching rests' );
	const rests = runShare( { due: true, auto: 'rest' } );
	assert.equal( rests.sent.length, 1, 'a fetching that rests holds nothing back' );
	// A refused step that is tried again within the time a question may take: it comes first too; one that comes later holds nothing back.
	for ( const seconds of [ 5, 19 ] ) {
		const soon = runShare( { due: true, fetching: { retry: seconds } } );
		assert.deepEqual( soon.said(), [ 'wait' ] );
		await soon.wait( 1000 * seconds - 1 );
		assert.deepEqual( [ soon.sent.length, soon.pages.length ], [ 0, 0 ], seconds + ' seconds' );
		await soon.wait( 1 );
		assert.deepEqual( [ soon.sent.length, soon.pages ], [ 0, [ 'fetching' ] ] );
	}
	assert.equal( runShare( { due: true, fetching: { retry: 40 } } ).sent.length, 1 );
	// The person ends the fetching while the question waits for it: it goes out.
	const ended = runShare( { due: true, fetching: { retry: 10 } } );
	ended.pause();
	await ended.wait( 3000 );
	assert.equal( ended.sent.length, 1 );
	await ended.wait( 60000 );
	assert.deepEqual( ended.pages, [] );
	cases++;
}
{
	// «Check again» leaves the page as it is, so the fetching that begins by itself goes on after it; a step leaves the page, and nothing goes by itself any more.
	const page = runShare( { fetching: {} } );
	assert.deepEqual( page.said(), [ 'goes' ] );
	assert.equal( page.fire( 'submit', page.card.again ), true );
	assert.deepEqual( [ page.sent.length, page.said() ], [ 1, [ 'goes' ] ] );
	await page.answer( { html: SHARE_NEW, later: false } );
	await page.wait( 1000 );
	assert.deepEqual( page.pages, [ 'fetching' ] );
	const again = runShare( { fetching: { retry: 50 } } );
	again.fire( 'submit', again.card.again );
	await again.wait( 50000 );
	assert.deepEqual( again.pages, [ 'fetching' ], 'so does the next try of a refused step' );
	for ( const [ name, begin ] of [
		[ 'a step', ( p ) => p.fire( 'submit', p.card.step ) ],
		[ '«Check again» as a form', ( p ) => p.fire( 'submit', p.card.again ) ],
	] ) {
		const left = runShare( { fetching: {}, fetch: 'a step' === name } );
		assert.equal( begin( left ), false );
		assert.deepEqual( left.said(), [ 'rest' ], name );
		await left.wait( 5000 );
		assert.deepEqual( left.pages, [], name );
	}
	cases++;
}
{
	// While the person does something in the card it stays; the new one comes after.
	for ( const [ name, begin, end ] of [
		[ 'marks the password', ( p ) => { p.document.activeElement = p.card.copy; }, ( p ) => { p.document.activeElement = p.other; } ],
		[ 'is about to click', ( p ) => { p.card.step.children[ 0 ].hovered = true; }, ( p ) => { p.card.step.children[ 0 ].hovered = false; } ],
		[ 'has just clicked', ( p ) => { p.fire( 'pointerdown', p.card.copy ); }, () => {} ],
	] ) {
		const page = runShare( { due: true } );
		begin( page );
		await page.answer( { html: shareCard( 'x', 90 ), later: false } );
		await page.wait( 6000 );
		assert.deepEqual( [ page.puts.length, page.offers() ], [ 0, [ true, true, true ] ], name );
		end( page );
		await page.wait( 7000 );
		assert.equal( page.puts.length, 1, name + ': after it' );
	}
	cases++;
}
{
	// The sharing ends while the page is open: password and button go, also while the person is in the card, and the browser fetches the card as it stands then.
	const page = runShare();
	page.document.activeElement = page.card.copy;
	await page.wait( 99000 );
	assert.deepEqual( [ page.offers(), page.sent.length ], [ [ true, true, true ], 0 ] );
	await page.wait( 1000 );
	assert.deepEqual( page.offers(), [ true, false, false ] );
	assert.deepEqual( page.sent.map( ( s ) => s.fields.due ), [ '1' ] );
	page.document.activeElement = null;
	await page.answer( { html: SHARE_NEW, later: false, gone: false } );
	assert.equal( page.puts.length, 1 );
	assert.equal( page.sent.length, 1, 'once' );
	// One without an end stays.
	const open = runShare( { left: undefined } );
	delete open.card.copy.attrs[ 'data-left' ];
	await open.wait( 100000 );
	assert.deepEqual( [ open.offers(), open.sent.length ], [ [ true, true, true ], 0 ] );
	cases++;
}
{
	// An answer whose sharing ended while it waited for the person is not put in; the browser asks anew.
	const ENDED = shareCard( 'x', 5 );
	const page  = runShare( { due: true } );
	page.document.activeElement = page.card.copy;
	await page.answer( { html: ENDED, later: false, gone: false } );
	await page.wait( 4000 );
	page.document.activeElement = null;
	await page.wait( 3000 );
	assert.deepEqual( [ page.puts.length, page.sent.length ], [ 0, 2 ] );
	await page.answer( { html: SHARE_NEW, later: false, gone: false } );
	assert.deepEqual( page.puts, [ SHARE_NEW ] );
	// Nor one that was on its way longer than its sharing goes on.
	const slow = runShare( { due: true } );
	await slow.wait( 2000 );
	await slow.answer( { html: shareCard( 'x', 1 ), later: false, gone: false } );
	assert.deepEqual( [ slow.puts.length, slow.sent.length ], [ 0, 2 ] );
	const later = runShare();
	await later.wait( 30000 );
	later.fire( 'submit', later.card.again );
	await later.wait( 5000 );
	await later.answer( { html: shareCard( 'x', 100 ), later: false, gone: false } );
	assert.equal( later.card.copy.attrs[ 'data-left' ], '130', 'of a question 30 seconds after the load' );
	const fresh = runShare( { due: true } );
	await fresh.answer( { html: ENDED, later: false, gone: false } );
	assert.deepEqual( fresh.puts, [ ENDED ], 'one that still runs is put in' );
	cases++;
}
{
	// With the click on a step the password may be over: it goes at once. Where no answer ever comes, the browser asks for the state.
	const page = runShare();
	assert.equal( page.fire( 'submit', page.card.step ), false, 'the form goes to the server' );
	assert.deepEqual( page.offers(), [ true, false, false ] );
	await page.wait( 89000 );
	assert.deepEqual( [ page.card.step.children[ 0 ].disabled, page.sent.length ], [ true, 0 ] );
	await page.wait( 1000 );
	assert.deepEqual( [ page.card.step.children[ 0 ].disabled, page.offers(), page.sent.length ], [ false, [ true, false, false ], 1 ] );
	// «Check again» changes nothing on the copy: the password stays.
	const asks = runShare();
	asks.fire( 'submit', asks.card.again );
	assert.deepEqual( asks.offers(), [ true, true, true ] );
	cases++;
}
{
	// The answer in the background does not carry this password any more: it goes at once, and the new card comes when the person is done.
	for ( const [ name, html ] of [ [ 'private by now', SHARE_NEW ], [ 'another password', shareCard( 'y', 90 ) ] ] ) {
		const page = runShare( { due: true } );
		page.card.step.children[ 0 ].hovered = true;
		await page.answer( { html, later: false, gone: false } );
		assert.deepEqual( [ page.puts.length, page.offers() ], [ 0, [ true, false, false ] ], name );
		page.card.step.children[ 0 ].hovered = false;
		await page.wait( 3000 );
		assert.deepEqual( page.puts, [ html ], name );
	}
	cases++;
}
{
	// A step goes to the server as a form, once; the answer to the question before it changes nothing any more.
	const page = runShare( { due: true } );
	assert.equal( page.fire( 'submit', page.card.step ), false, 'as a form' );
	assert.equal( page.card.note.textContent, 'Wird ausgeführt …' );
	await page.wait( 0 );
	assert.deepEqual( [ page.card.step.children[ 0 ].disabled, page.card.again.children[ 2 ].disabled ], [ true, true ] );
	assert.equal( page.fire( 'submit', page.card.step ), true, 'a double click sends once' );
	await page.answer( { html: SHARE_NEW, later: false } );
	await page.wait( 30000 );
	assert.equal( page.puts.length, 0 );
	assert.deepEqual( [ page.card.note.textContent, page.card.step.children[ 0 ].disabled ], [ 'Wird ausgeführt …', true ] );
	cases++;
}
{
	// The pair is gone: the server says so, and the card goes with its password, at once, also while the person is in it.
	for ( const due of [ true, false ] ) {
		const page = runShare( { due } );
		if ( ! due ) { page.fire( 'submit', page.card.again ); }
		page.document.activeElement = page.card.copy;
		await page.answer( { html: '', later: false, gone: true } );
		assert.deepEqual( [ page.card.el, page.puts.length ], [ null, 0 ], due ? 'in the background' : '«Check again»' );
		await page.wait( 60000 );
		assert.equal( page.sent.length, 1, 'nothing is asked any more' );
	}
	cases++;
}
{
	// No valid answer, or none in time: the card as it stands, its button free.
	for ( const [ name, answer, ok ] of [ [ 'status 403', { html: SHARE_NEW, later: false }, false ], [ 'a sign-in page', new SyntaxError( 'not JSON' ), true ], [ 'null', null, true ], [ 'nothing in it', { html: '', later: false, gone: false }, true ], [ 'an empty one', {}, true ], [ 'a pair that is not gone for sure', { html: '', later: false, gone: 1 }, true ], [ 'no card', { html: '<p>x</p>', later: false }, true ] ] ) {
		const page = runShare( { due: true } );
		await page.answer( answer, ok );
		assert.ok( page.card.el, name );
		assert.deepEqual( [ page.puts.length, page.card.note.textContent, page.card.again.children[ 2 ].disabled ], [ 0, '', false ], name );
	}
	const late = runShare( { due: true } );
	await late.wait( 60000 );
	assert.deepEqual( [ late.card.note.textContent, late.card.again.children[ 2 ].disabled ], [ '', false ] );
	await late.answer( { html: SHARE_NEW, later: false } );
	assert.equal( late.puts.length, 0, 'an answer after its time' );
	cases++;
}
{
	// R3a: one question for both cards, and one answer puts both in; the card «Restore points» goes where the answer has none, and comes where it had none.
	const page = runShare( { due: true, points: true } );
	const old  = page.points.el;
	assert.equal( page.sent.length, 1 );
	assert.deepEqual( [ page.points.note.textContent, page.points.again.children[ 3 ].disabled ], [ 'Wird geprüft …', true ] );
	await page.answer( { html: SHARE_NEW, points: POINTS_NEW, later: false } );
	assert.deepEqual( [ page.puts, page.placed, page.points.el === old, page.document.activeElement ], [ [ SHARE_NEW ], [ [ 'afterend', POINTS_NEW ] ], false, null ] );
	page.fire( 'submit', page.card.again );
	await page.answer( { html: SHARE_NEW, points: '', later: false } );
	assert.deepEqual( [ page.puts.length, page.points ], [ 2, null ] );
	const comes = runShare( { due: true } );
	await comes.answer( { html: SHARE_NEW, points: POINTS_NEW, later: false } );
	assert.equal( comes.placed.length, 1 );
	// Without a valid answer both stand, their buttons free.
	const none = runShare( { due: true, points: true } );
	await none.answer( null );
	assert.deepEqual( [ none.placed.length, none.points.note.textContent, none.points.again.children[ 3 ].disabled ], [ 0, '', false ] );
	// The pair is gone: both go.
	const gone = runShare( { due: true, points: true } );
	await gone.answer( { html: '', points: '', later: false, gone: true } );
	assert.deepEqual( [ gone.card.el, gone.points ], [ null, null ] );
	// The copy is not connected any more, and the person typed elsewhere: only the card that leads back is left.
	const lost = runShare( { due: true, points: true } );
	lost.other.value = 'x';
	await lost.answer( { html: SHARE_LOST, points: '', later: false } );
	assert.deepEqual( [ lost.puts, lost.points ], [ [ SHARE_LOST ], null ] );
	cases++;
}
{
	// «Check again» of the card «Restore points» asks with its own form, and the focus stays there.
	const page = runShare( { points: true } );
	assert.equal( page.fire( 'submit', page.points.again ), true );
	assert.deepEqual( page.sent.map( ( s ) => s.fields ), [ { action: 'ab_mcp_copy_board', _wpnonce: 'n-board', card: 'points', reply: 'json' } ] );
	await page.answer( { html: SHARE_NEW, points: POINTS_NEW, later: false } );
	assert.equal( page.document.activeElement, page.points.again.children[ 3 ] );
	cases++;
}
{
	// While a question to remove a point is open, or the person is in the card, both stay; they come after it.
	for ( const [ name, begin, end ] of [
		[ 'is asked', ( p ) => { p.points.ask.hidden = false; }, ( p ) => { p.points.ask.hidden = true; } ],
		[ 'is about to click', ( p ) => { p.points.save.children[ 0 ].hovered = true; }, ( p ) => { p.points.save.children[ 0 ].hovered = false; } ],
		[ 'has just clicked', ( p ) => { p.fire( 'pointerdown', p.points.save ); }, () => {} ],
	] ) {
		const page = runShare( { due: true, points: true } );
		begin( page );
		await page.answer( { html: SHARE_NEW, points: POINTS_NEW, later: false } );
		await page.wait( 5000 );
		assert.deepEqual( [ page.puts.length, page.placed.length ], [ 0, 0 ], name );
		end( page );
		await page.wait( 10000 );
		assert.deepEqual( [ page.puts.length, page.placed.length ], [ 1, 1 ], name );
	}
	cases++;
}
{
	// A step about the points goes to the server as a form, once; nothing takes its place meanwhile. Link and password of the sharing stay, as it goes on.
	for ( const kind of [ 'save', 'cross' ] ) {
		const page = runShare( { due: true, points: true } );
		assert.equal( page.fire( 'submit', page.points[ kind ] ), false, kind );
		await page.wait( 0 );
		assert.deepEqual( [ page.points.note.textContent, page.points.save.children[ 0 ].disabled, page.card.step.children[ 0 ].disabled, page.offers() ], [ 'Wird ausgeführt …', true, true, [ true, true, true ] ] );
		assert.equal( page.fire( 'submit', page.points[ kind ] ), true, 'a double click sends once' );
		assert.equal( page.fire( 'submit', page.card.step ), true, 'nor a step of the other card' );
		await page.answer( { html: SHARE_NEW, points: POINTS_NEW, later: false } );
		assert.deepEqual( [ page.puts.length, page.placed.length ], [ 0, 0 ] );
	}
	// Without fetch «Check again» of the card goes to the server.
	const plain = runShare( { fetch: false, points: true } );
	assert.equal( plain.fire( 'submit', plain.points.again ), false );
	cases++;
}

console.log( `admin-js-test: ${ cases } cases passed` );
