/**
 * AlphaBridge MCP settings screen: the main switch for write access, the
 * choice of the app in «Connect your AI», copy buttons, the parts folded
 * under «More settings», the fine-tuning (switches and search), and the
 * token create/rotate flow. Creating or
 * rotating a connection reveals a secret; that is done over authenticated
 * admin-ajax so the plaintext is returned once, straight to this browser, and
 * is never persisted server-side.
 *
 * Enqueued via admin_enqueue_scripts on the plugin's two pages only, «AI
 * Connection» and «Staging».
 *
 * @package AlphaBridge_MCP
 */
( function () {
	'use strict';

	var cfg = window.abMcpAdmin || {};
	var copiedLabel = cfg.copied || 'Copied';

	/* ---- An address of the page before 4.16.0 that names a part of the
	 * card «Staging» (…page=alphabridge-mcp#ab-preview, from a bookmark or
	 * an older answer): the server leads it on to «AI Connection» and never
	 * sees the anchor, which the browser keeps. Where the part is not on
	 * this page, go on to «Staging» with the same anchor, in place of this
	 * address in the history. Only an anchor of the server's list
	 * (cfg.stagingAnchors), only on «AI Connection», so «Staging» never
	 * leads on. ---- */
	( function () {
		var id = window.location.hash.slice( 1 );
		if ( 'connection' !== cfg.screen || ! cfg.stagingUrl || -1 === ( cfg.stagingAnchors || [] ).indexOf( id ) || document.getElementById( id ) ) {
			return;
		}
		window.location.replace( cfg.stagingUrl + '#' + id );
	}() );

	/* ---- Copy buttons (static value via data-copy, or live input via
	 * data-copy-target). A button says «Copied» only once the text is on the
	 * clipboard: a site without https has no navigator.clipboard, and a
	 * browser may refuse it; then the way of before (execCommand), and where
	 * that fails too, the button stays as it is. One with an end (data-left,
	 * the seconds left as the server gave the page: link and password of a
	 * shared copy) copies nothing once as many have passed since the page
	 * loaded: it is loaded anew and says what stands now. The clock of this
	 * computer may be wrong, so only the time that passed on it counts. ---- */
	var loadedAt = Date.now();

	function runOut( b ) {
		var left = b.getAttribute( 'data-left' );
		return null !== left && Date.now() - loadedAt >= parseInt( left, 10 ) * 1000;
	}

	function copyBefore( text ) {
		var t  = document.createElement( 'textarea' );
		var ok = false;
		t.value = text;
		t.setAttribute( 'readonly', '' );
		t.style.position = 'fixed';
		t.style.opacity  = '0';
		document.body.appendChild( t );
		t.select();
		try {
			ok = document.execCommand( 'copy' );
		} catch ( err ) {
			ok = false;
		}
		document.body.removeChild( t );
		return ok;
	}

	function copied( b ) {
		var o = b.textContent;
		if ( o === copiedLabel ) {
			return;
		}
		b.textContent = copiedLabel;
		setTimeout( function () {
			b.textContent = o;
		}, 1200 );
	}

	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest ? e.target.closest( '.ab-copy' ) : null;
		if ( ! b ) {
			return;
		}
		if ( runOut( b ) ) {
			window.location.reload();
			return;
		}
		var text = b.getAttribute( 'data-copy' );
		if ( null === text ) {
			var sel = b.getAttribute( 'data-copy-target' );
			var el  = sel ? document.querySelector( sel ) : null;
			text = el ? el.value : '';
		}
		if ( ! text ) {
			return;
		}
		function before() {
			if ( copyBefore( text ) ) {
				copied( b );
				b.focus();
			}
		}
		if ( navigator.clipboard ) {
			navigator.clipboard.writeText( text ).then( function () {
				copied( b );
			}, before );
		} else {
			before();
		}
	} );

	/* ---- The card «Show the copy to someone», back from the cache of the
	 * browser, shows the password of before: loaded anew. ---- */
	window.addEventListener( 'pageshow', function ( e ) {
		if ( e.persisted && document.querySelector( '.ab-share' ) ) {
			window.location.reload();
		}
	} );

	/* ---- The choice of the app in «Connect your AI»: one part shows. The
	 * choice is remembered in this browser only; one the card no longer
	 * offers («other», before O1) falls back to Claude. ---- */
	var CLIENT_KEY = 'abMcpClient';

	function pickClient( client, remember ) {
		var buttons = document.querySelectorAll( '.ab-client' );
		if ( ! buttons.length ) {
			return;
		}
		var known = false;
		buttons.forEach( function ( b ) {
			if ( b.getAttribute( 'data-client' ) === client ) {
				known = true;
			}
		} );
		if ( ! known ) {
			client = 'claude';
		}
		buttons.forEach( function ( b ) {
			b.setAttribute( 'aria-pressed', b.getAttribute( 'data-client' ) === client ? 'true' : 'false' );
		} );
		document.querySelectorAll( '.ab-panel' ).forEach( function ( p ) {
			p.hidden = p.getAttribute( 'data-panel' ) !== client;
		} );
		if ( remember ) {
			try {
				window.localStorage.setItem( CLIENT_KEY, client );
			} catch ( err ) {
				// Storage blocked: the choice simply is not remembered.
			}
		}
	}

	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest ? e.target.closest( '.ab-client' ) : null;
		if ( b ) {
			pickClient( b.getAttribute( 'data-client' ), true );
		}
	} );

	( function () {
		var stored = null;
		try {
			stored = window.localStorage.getItem( CLIENT_KEY );
		} catch ( err ) {
			stored = null;
		}
		if ( stored ) {
			pickClient( stored, false );
		}
		// Landing on a block inside a part (after a save, «Let apps sign
		// in», «Check again» or the link under the status line): show that
		// part, whatever was remembered, so the block the address names is
		// the one on screen.
		var target = window.location.hash.length > 1 ? document.getElementById( window.location.hash.slice( 1 ) ) : null;
		var panel  = target && target.closest ? target.closest( '.ab-panel' ) : null;
		if ( panel ) {
			pickClient( panel.getAttribute( 'data-panel' ), true );
		}
	}() );

	/* ---- The main switch for write access. Off, the switch unfolds the one
	 * box under it, with the lines about rights and backup, the link to the
	 * Terms of Use, «Switch on» and «Cancel»; «Switch on» works once the box
	 * is ticked (and a second box too, should one be rendered as required).
	 * While it is open the focus stays inside, Escape and Cancel fold it and
	 * give the focus back to the switch. Without this script the same fields
	 * stand in the card as a plain form. On, the switch submits the form that
	 * switches off: nothing to add here. ---- */
	( function () {
		var card = document.getElementById( 'ab-mode' );
		var sw = card ? card.querySelector( '.ab-power' ) : null;
		var dlg = document.getElementById( 'ab-mode-confirm' );
		var form = document.getElementById( 'ab-mode-form' );
		if ( ! card || ! sw || ! dlg || ! form ) {
			return;
		}
		var box = dlg.querySelector( 'input[name="confirm_full"]' );
		var terms = dlg.querySelector( 'input[name="agree_terms"]' );
		var go = dlg.querySelector( '.ab-mode__go' );
		var cancel = dlg.querySelector( '.ab-mode__cancel' );
		if ( ! box || ! go ) {
			return;
		}
		dlg.setAttribute( 'role', 'dialog' );
		dlg.setAttribute( 'aria-modal', 'false' );
		card.classList.add( 'ab-mode--js' );
		dlg.hidden = true;
		if ( cancel ) {
			cancel.hidden = false;
		}

		function sync() {
			go.disabled = ! box.checked || ( !! terms && terms.required && ! terms.checked );
		}

		function open() {
			box.checked = false;
			if ( terms ) {
				terms.checked = false;
			}
			sync();
			dlg.hidden = false;
			card.classList.add( 'is-confirming' );
			sw.setAttribute( 'aria-expanded', 'true' );
			box.focus();
		}

		function close( back ) {
			if ( dlg.hidden ) {
				return;
			}
			dlg.hidden = true;
			card.classList.remove( 'is-confirming' );
			sw.setAttribute( 'aria-expanded', 'false' );
			if ( back ) {
				sw.focus();
			}
		}

		sw.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			if ( dlg.hidden ) {
				open();
			} else {
				close( true );
			}
		} );
		box.addEventListener( 'change', sync );
		if ( terms ) {
			terms.addEventListener( 'change', sync );
		}
		if ( cancel ) {
			cancel.addEventListener( 'click', function () {
				close( true );
			} );
		}
		card.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key && ! dlg.hidden ) {
				e.preventDefault();
				close( true );
			}
		} );
		// Tab from the last control goes back to the first, and back.
		dlg.addEventListener( 'keydown', function ( e ) {
			if ( 'Tab' !== e.key ) {
				return;
			}
			var items = Array.prototype.filter.call( dlg.querySelectorAll( 'input, button' ), function ( el ) {
				return ! el.disabled && ! el.hidden;
			} );
			if ( ! items.length ) {
				return;
			}
			var first = items[ 0 ];
			var last = items[ items.length - 1 ];
			if ( e.shiftKey && document.activeElement === first ) {
				e.preventDefault();
				last.focus();
			} else if ( ! e.shiftKey && document.activeElement === last ) {
				e.preventDefault();
				first.focus();
			}
		} );
		document.addEventListener( 'click', function ( e ) {
			if ( ! dlg.hidden && ! dlg.contains( e.target ) && ! sw.contains( e.target ) ) {
				close( false );
			}
		} );
		form.addEventListener( 'submit', function ( e ) {
			if ( ! box.checked ) {
				e.preventDefault();
				if ( dlg.hidden ) {
					open();
				} else {
					box.focus();
				}
			}
		} );
	}() );

	/* ---- The review request in the header: its link opens the review form in
	 * a new tab, and admin-post records the answer there. This tab drops the
	 * strip at once instead of showing it until the next load. ---- */
	document.addEventListener( 'click', function ( e ) {
		var go = e.target.closest ? e.target.closest( '.ab-review__go' ) : null;
		var strip = go ? go.closest( '.ab-review' ) : null;
		if ( strip ) {
			strip.hidden = true;
		}
	} );

	/* ---- Folded places on this page: a main group of the fine-tuning or a
	 * tool group in it (a button with aria-expanded each), or a details
	 * element (the rows under «More settings», the card «Staging»). ---- */
	function setOpen( el, open ) {
		var sub = el.classList.contains( 'ab-sub' );
		var btn = el.querySelector( sub ? '.ab-sub__toggle' : '.ab-group__toggle' );
		var body = el.querySelector( sub ? '.ab-sub__body' : '.ab-group__body' );
		if ( ! btn || ! body ) {
			return;
		}
		btn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		body.hidden = ! open;
		el.classList.toggle( 'is-open', open );
	}

	function isOpen( el ) {
		var btn = el.querySelector( el.classList.contains( 'ab-sub' ) ? '.ab-sub__toggle' : '.ab-group__toggle' );
		return !! btn && 'true' === btn.getAttribute( 'aria-expanded' );
	}

	// Open whatever folds this element away.
	function openAround( t ) {
		for ( var el = t; el && el !== document.body; el = el.parentElement ) {
			if ( 'DETAILS' === el.tagName ) {
				el.open = true;
			} else if ( el.classList && ( el.classList.contains( 'ab-group' ) || el.classList.contains( 'ab-sub' ) ) ) {
				setOpen( el, true );
			}
		}
	}

	// Open whatever folds the element with this id away, so a link to it,
	// or the address after a save («…#ab-fine»), or the link in an answer to
	// an assistant («…#ab-tool-wp_update_post»), lands on it.
	function unfold( id ) {
		var t = id ? document.getElementById( id ) : null;
		if ( ! t ) {
			return null;
		}
		openAround( t );
		return t;
	}

	document.addEventListener( 'click', function ( e ) {
		var a = e.target.closest ? e.target.closest( 'a[href^="#ab-"]' ) : null;
		if ( a ) {
			unfold( a.getAttribute( 'href' ).slice( 1 ) );
		}
	} );

	if ( window.location.hash && /^#ab-[\w-]+$/.test( window.location.hash ) ) {
		var landed = unfold( window.location.hash.slice( 1 ) );
		if ( landed && landed.scrollIntoView ) {
			landed.scrollIntoView();
			if ( landed.classList && landed.classList.contains( 'ab-tool-row' ) ) {
				landed.classList.add( 'is-target' );
			}
		}
	}

	/* ---- Fine-tuning: all tools, main groups, tool groups, single tools,
	 * search ---- */
	var fine = document.getElementById( 'ab-fine' );
	// The form holds only its hidden fields; switches and the save button
	// join it through their form attribute, an add-on's fields too.
	var caps = document.getElementById( 'ab-caps' );
	var dirty = false;
	// Forms of add-ons of before 4.5.0 inside a main group, changed but not saved.
	var addonDirty = [];
	// Every switch the switches for a group or for all move: the tools, and
	// the items an add-on put into a group.
	var MOVED = 'input.ab-tool:not([disabled]), input.ab-item:not([disabled])';

	function fmt( s, a, b ) {
		return String( s ).replace( /%1\$[sd]/, a ).replace( /%2\$[sd]/, b );
	}

	// A switch for several: checked when all below it are on, half when some.
	function sum( scope, toggle ) {
		var items = scope.querySelectorAll( 'input.ab-tool, input.ab-item' );
		var k = 0;
		items.forEach( function ( t ) {
			if ( t.checked ) {
				k++;
			}
		} );
		if ( toggle ) {
			toggle.checked = items.length > 0 && k === items.length;
			toggle.indeterminate = k > 0 && k < items.length;
		}
	}

	// «1 ability off», «2 abilities off»: the items of an add-on (the
	// abilities of other plugins) that are off, '' for none.
	function itemsOff( n ) {
		if ( ! n ) {
			return '';
		}
		return String( 1 === n ? ( cfg.itemOff || '%s ability off' ) : ( cfg.itemsOff || '%s abilities off' ) ).replace( /%(1\$)?[sd]/, n );
	}

	// Show what an add-on's switched-off items add to a count, or nothing.
	function showMore( el, n ) {
		if ( el ) {
			el.textContent = itemsOff( n );
			el.hidden = ! n;
		}
	}

	// Recount: every tool group's switch, every main group's switch and
	// state, the counter and the switch for all. The switches for a group and
	// for all move the tools and an add-on's items alike, so they show half
	// on when an item is off; the counts say so: «x of y on» counts the tools,
	// and a line under it the items that are off («1 ability off»).
	function refresh() {
		var on = 0;
		var all = 0;
		var offAll = 0;
		fine.querySelectorAll( '.ab-sub' ).forEach( function ( sub ) {
			sum( sub, sub.querySelector( '.ab-sub-toggle' ) );
		} );
		fine.querySelectorAll( '.ab-group' ).forEach( function ( g ) {
			var tools = g.querySelectorAll( 'input.ab-tool' );
			var n = tools.length;
			var k = 0;
			var off = 0;
			tools.forEach( function ( t ) {
				if ( t.checked ) {
					k++;
				}
			} );
			g.querySelectorAll( 'input.ab-item' ).forEach( function ( t ) {
				if ( ! t.checked ) {
					off++;
				}
			} );
			on += k;
			all += n;
			offAll += off;
			sum( g, g.querySelector( '.ab-group-toggle' ) );
			var st = g.querySelector( '.ab-status' );
			if ( st ) {
				st.setAttribute( 'data-state', 0 === k && n > 0 ? 'off' : ( k === n && 0 === off ? 'on' : 'partial' ) );
				var count = st.querySelector( '.ab-status__count' );
				if ( count ) {
					count.textContent = fmt( cfg.partial || '%1$s of %2$s on', k, n );
				} else {
					st.textContent = fmt( cfg.partial || '%1$s of %2$s on', k, n );
				}
				showMore( st.querySelector( '.ab-status__more' ), off );
			}
		} );
		var c = fine.querySelector( '.ab-on-count' );
		if ( c ) {
			c.textContent = on;
		}
		showMore( fine.querySelector( '.ab-capbar__more' ), offAll );
		sum( fine, fine.querySelector( '.ab-all-toggle' ) );
	}

	function markBar( bar ) {
		if ( ! bar || bar.classList.contains( 'is-dirty' ) ) {
			return;
		}
		bar.classList.add( 'is-dirty' );
		var t = bar.querySelector( '.ab-savebar__text' );
		if ( t && t.getAttribute( 'data-dirty' ) ) {
			t.textContent = t.getAttribute( 'data-dirty' );
		}
	}

	function markDirty() {
		dirty = true;
		markBar( fine.querySelector( '.ab-fine > .ab-savebar' ) );
	}

	// A search opens the groups it finds something in, and folds them again
	// when it is cleared, unless they were open before.
	function bySearch( el, q, hits ) {
		if ( q && hits && ! isOpen( el ) ) {
			el.setAttribute( 'data-opened-by-search', '1' );
			setOpen( el, true );
		} else if ( ! q && el.hasAttribute( 'data-opened-by-search' ) ) {
			el.removeAttribute( 'data-opened-by-search' );
			setOpen( el, false );
		}
	}

	function filter( q ) {
		q = String( q || '' ).trim().toLowerCase();
		var any = false;
		fine.querySelectorAll( '.ab-group' ).forEach( function ( g ) {
			var hits = 0;
			g.querySelectorAll( '.ab-tool-row' ).forEach( function ( r ) {
				var ok = ! q || ( r.getAttribute( 'data-search' ) || '' ).indexOf( q ) !== -1;
				r.hidden = ! ok;
				if ( ok ) {
					hits++;
				}
			} );
			g.querySelectorAll( '.ab-sub' ).forEach( function ( sub ) {
				var subHits = 0;
				sub.querySelectorAll( '.ab-tool-row' ).forEach( function ( r ) {
					if ( ! r.hidden ) {
						subHits++;
					}
				} );
				sub.hidden = !! q && 0 === subHits;
				bySearch( sub, q, subHits );
			} );
			g.hidden = !! q && 0 === hits;
			bySearch( g, q, hits );
			if ( hits ) {
				any = true;
			}
		} );
		var none = fine.querySelector( '.ab-caps__none' );
		if ( none ) {
			none.hidden = any;
		}
	}

	if ( fine && caps ) {
		refresh();

		fine.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest ? e.target.closest( '.ab-group__toggle, .ab-sub__toggle' ) : null;
			if ( ! btn ) {
				return;
			}
			var el = btn.closest( btn.classList.contains( 'ab-sub__toggle' ) ? '.ab-sub' : '.ab-group' );
			el.removeAttribute( 'data-opened-by-search' );
			setOpen( el, ! isOpen( el ) );
		} );

		fine.addEventListener( 'change', function ( e ) {
			var el = e.target;
			if ( el.classList.contains( 'ab-search' ) ) {
				return;
			}
			// A field of an add-on's own form inside a group: that form is
			// unsaved, the fine-tuning is not.
			if ( el.form && el.form !== caps ) {
				if ( addonDirty.indexOf( el.form ) === -1 ) {
					addonDirty.push( el.form );
				}
				markBar( el.form.querySelector( '.ab-savebar' ) );
				return;
			}
			var scope = null;
			if ( el.classList.contains( 'ab-all-toggle' ) ) {
				scope = fine;
			} else if ( el.classList.contains( 'ab-group-toggle' ) ) {
				scope = el.closest( '.ab-group' );
			} else if ( el.classList.contains( 'ab-sub-toggle' ) ) {
				scope = el.closest( '.ab-sub' );
			}
			if ( scope ) {
				scope.querySelectorAll( MOVED ).forEach( function ( t ) {
					t.checked = el.checked;
				} );
			}
			refresh();
			markDirty();
		} );

		document.addEventListener( 'submit', function ( e ) {
			if ( e.target === caps ) {
				dirty = false;
				return;
			}
			var i = addonDirty.indexOf( e.target );
			if ( i !== -1 ) {
				addonDirty.splice( i, 1 );
			}
		} );

		var search = fine.querySelector( '.ab-search' );
		if ( search ) {
			search.addEventListener( 'input', function () {
				filter( search.value );
			} );
			// Enter in the search field must not save anything.
			search.addEventListener( 'keydown', function ( e ) {
				if ( 'Enter' === e.key ) {
					e.preventDefault();
				}
			} );
		}
	}

	// Switches or an add-on's settings changed but not saved: the browser
	// asks before leaving.
	window.addEventListener( 'beforeunload', function ( e ) {
		if ( ! dirty && 0 === addonDirty.length ) {
			return;
		}
		e.preventDefault();
		e.returnValue = '';
	} );

	/* ---- Click-to-select read-only fields (delegated, covers revealed inputs) ---- */
	document.addEventListener( 'click', function ( e ) {
		var el = e.target.closest ? e.target.closest( '.ab-select' ) : null;
		if ( el && el.select ) {
			el.select();
		}
	} );

	/* ---- Confirm-before-submit forms (delete) — delegated so dynamic rows work ---- */
	document.addEventListener( 'submit', function ( e ) {
		var f = e.target.closest ? e.target.closest( '.ab-confirm-form' ) : null;
		if ( f && ! window.confirm( f.getAttribute( 'data-confirm' ) || '' ) ) {
			e.preventDefault();
		}
	} );

	/* ---- The card «Restore points» (S1-2, T7): «Back to <time>» and ✕
	 * send their form without the field of the question, and the page that
	 * comes back asks. With JavaScript the question beside them shows at
	 * once and nothing is sent; only its «Yes», which carries the field,
	 * sends. «Cancel» hides it again. Where the page has no question (the
	 * card is locked while the copy goes back), the button is left alone.
	 * The focus goes to the title of the question where it has one («Go back
	 * to …?»), so Enter does not confirm at once; else to its «Yes». ---- */
	document.addEventListener( 'click', function ( e ) {
		var open   = e.target.closest ? e.target.closest( '.ab-rp__open' ) : null;
		var cancel = open || ! e.target.closest ? null : e.target.closest( '.ab-rp__cancel' );
		var ask    = open ? document.getElementById( open.getAttribute( 'data-ask' ) || '' ) : ( cancel ? cancel.closest( '.ab-rp__ask' ) : null );
		var first;
		if ( ! ask ) {
			return;
		}
		e.preventDefault();
		ask.hidden = ! open;
		if ( open ) {
			open.setAttribute( 'aria-expanded', 'true' );
			first = ask.querySelector( '.ab-rp__title' ) || ask.querySelector( 'button' );
			if ( first && first.focus ) {
				first.focus();
			}
			return;
		}
		open = document.querySelector( '[data-ask="' + ask.getAttribute( 'id' ) + '"]' );
		if ( open ) {
			open.setAttribute( 'aria-expanded', 'false' );
			if ( open.focus ) {
				open.focus();
			}
		}
	} );

	/* ---- Token create / rotate over ajax ---- */
	function ajax( action, data ) {
		var body = new window.FormData();
		body.append( 'action', action );
		body.append( 'nonce', cfg.nonce || '' );
		Object.keys( data || {} ).forEach( function ( k ) {
			body.append( k, data[ k ] );
		} );
		return window.fetch( cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: body
		} ).then( function ( r ) {
			return r.json();
		} );
	}

	function setVal( sel, val ) {
		var el = document.querySelector( sel );
		if ( el ) {
			el.value = val || '';
		}
	}

	// Kept from the last reveal so the one-click enable button can build the
	// connector URL without a second token round trip (the plaintext token exists
	// only in this page's memory — it is never stored readable server-side).
	var lastEndpoint = '';
	var lastToken = '';

	function showConnectorUrl() {
		var row = document.querySelector( '.ab-reveal-url-row' );
		var enable = document.querySelector( '.ab-reveal-url-enable' );
		setVal( '.ab-reveal-url', lastEndpoint + '/' + lastToken );
		if ( row ) {
			row.hidden = false;
		}
		if ( enable ) {
			enable.hidden = true;
		}
	}

	function hideConnectorUrl() {
		var row = document.querySelector( '.ab-reveal-url-row' );
		var enable = document.querySelector( '.ab-reveal-url-enable' );
		setVal( '.ab-reveal-url', '' );
		if ( row ) {
			row.hidden = true;
		}
		if ( enable ) {
			enable.hidden = false;
		}
	}

	function reveal( d ) {
		var endpoint = d.endpoint || '';
		var token = d.token || '';
		lastEndpoint = endpoint;
		lastToken = token;

		// Bearer token always; the connector URL only when it will actually
		// authenticate (path-auth on) — otherwise the enable button takes its place.
		setVal( '.ab-reveal-token', token );
		if ( d.pathAuth ) {
			showConnectorUrl();
		} else {
			hideConnectorUrl();
		}

		// Claude Code: one command, the server over HTTP with the token in the
		// Authorization header (header authentication works regardless of the
		// connector-URL setting).
		setVal( '.ab-reveal-cli', 'claude mcp add --transport http alphabridge ' + endpoint + ' --header "Authorization: Bearer ' + token + '"' );

		// Ready-made config for Cursor, through mcp-remote. Single quotes so the
		// literal ${AUTH} is not treated as a template placeholder.
		var json =
			'{\n' +
			'  "mcpServers": {\n' +
			'    "alphabridge": {\n' +
			'      "command": "npx",\n' +
			'      "args": ["mcp-remote", "' + endpoint + '", "--header", "Authorization:${AUTH}"],\n' +
			'      "env": { "AUTH": "Bearer ' + token + '" }\n' +
			'    }\n' +
			'  }\n' +
			'}';
		setVal( '.ab-reveal-json', json );

		// The reveal sits under «More settings» → «Address with token»: a
		// rotation under «Your connections» shows there too, the row opened.
		var box = document.querySelector( '.ab-reveal' );
		if ( box ) {
			openAround( box );
			box.hidden = false;
			box.scrollIntoView( { behavior: 'smooth', block: 'center' } );
		}
		var hint = document.querySelector( '.ab-connector-hint' );
		if ( hint && cfg.createHint ) {
			hint.textContent = cfg.createHint;
		}
	}

	function upsertRow( d, oldHash ) {
		if ( ! d.row ) {
			return;
		}
		var tmp = document.createElement( 'tbody' );
		tmp.innerHTML = d.row.trim();
		var row = tmp.firstChild;
		if ( ! row ) {
			return;
		}
		var body = document.querySelector( '.ab-conn-rows' );
		if ( ! body ) {
			return;
		}
		var existing = oldHash ? body.querySelector( 'tr[data-hash="' + oldHash + '"]' ) : null;
		if ( existing ) {
			existing.replaceWith( row );
		} else {
			var empty = body.querySelector( '.ab-empty-row' );
			if ( empty ) {
				empty.hidden = true;
			}
			var firstRow = body.querySelector( 'tr:not(.ab-empty-row)' );
			if ( firstRow ) {
				body.insertBefore( row, firstRow );
			} else {
				body.appendChild( row );
			}
		}
	}

	// «Is your AI connected?» (V): the row of this site as the server measured
	// it again after a connection was made or renewed, put in the card
	// without a reload, which would hide the secret shown once (A2).
	function ownRow( d ) {
		var li = d && d.own ? document.querySelector( '[data-ab-own]' ) : null;
		if ( li ) {
			li.outerHTML = d.own;
		}
	}

	function busy( btn, on ) {
		if ( ! btn ) {
			return;
		}
		btn.disabled = on;
		if ( on ) {
			btn.dataset.abLabel = btn.innerHTML;
			if ( cfg.working ) {
				btn.textContent = cfg.working;
			}
		} else if ( btn.dataset.abLabel ) {
			btn.innerHTML = btn.dataset.abLabel;
		}
	}

	function fail( msg ) {
		window.alert( msg || cfg.failed || 'Error' );
	}

	document.addEventListener( 'click', function ( e ) {
		var create = e.target.closest ? e.target.closest( '.ab-create' ) : null;
		var rotate = e.target.closest ? e.target.closest( '.ab-rotate' ) : null;

		if ( create ) {
			e.preventDefault();
			var data = {};
			if ( ! create.getAttribute( 'data-default' ) ) {
				var form = create.closest( '.ab-create-form' ) || document;
				var q = function ( n ) {
					var el = form.querySelector( '[name="' + n + '"]' );
					return el ? el.value : '';
				};
				data = {
					label: q( 'label' ),
					user_id: q( 'user_id' ),
					scope: q( 'scope' ),
					expires_days: q( 'expires_days' )
				};
			}
			busy( create, true );
			ajax( 'ab_mcp_create_token', data ).then( function ( res ) {
				busy( create, false );
				if ( res && res.success ) {
					reveal( res.data );
					upsertRow( res.data, '' );
					ownRow( res.data );
				} else {
					fail( res && res.data && res.data.message );
				}
			} ).catch( function () {
				busy( create, false );
				fail();
			} );
			return;
		}

		if ( rotate ) {
			e.preventDefault();
			if ( ! window.confirm( rotate.getAttribute( 'data-confirm' ) || '' ) ) {
				return;
			}
			var oldHash = rotate.getAttribute( 'data-hash' );
			busy( rotate, true );
			ajax( 'ab_mcp_rotate_token', { hash: oldHash } ).then( function ( res ) {
				busy( rotate, false );
				if ( res && res.success ) {
					reveal( res.data );
					upsertRow( res.data, oldHash );
					ownRow( res.data );
				} else {
					fail( res && res.data && res.data.message );
				}
			} ).catch( function () {
				busy( rotate, false );
				fail();
			} );
			return;
		}

		var enableUrl = e.target.closest ? e.target.closest( '.ab-enable-url-auth' ) : null;
		if ( enableUrl ) {
			e.preventDefault();
			busy( enableUrl, true );
			ajax( 'ab_mcp_enable_url_auth', {} ).then( function ( res ) {
				busy( enableUrl, false );
				if ( res && res.success ) {
					showConnectorUrl();
					// Keep the Advanced form's checkbox in sync with the new state.
					var adv = document.querySelector( 'input[name="connector_url_auth_enabled"]' );
					if ( adv ) {
						adv.checked = true;
					}
				} else {
					fail( res && res.data && res.data.message );
				}
			} ).catch( function () {
				busy( enableUrl, false );
				fail();
			} );
		}
	} );

	/* ---- The card «Staging»: its details element folds by itself; a click
	 * on its summary (a mouse, Enter or Space) also keeps the choice for
	 * this user, so the card opens as it was left. The click comes before
	 * the details element toggles, so open now means folded next. An
	 * address that opens the card (unfold()) changes nothing kept. ---- */
	document.addEventListener( 'click', function ( e ) {
		var summary = e.target.closest ? e.target.closest( '.ab-staging-card__summary' ) : null;
		var fold = summary ? summary.parentElement : null;
		if ( ! fold || 'DETAILS' !== fold.tagName ) {
			return;
		}
		ajax( 'ab_mcp_staging_card', { folded: fold.open ? '1' : '0' } ).catch( function () {} );
	} );

	/* ---- «Make a staging copy» on «Staging» (O1): its button works once
	 * its one box is ticked. Without this script the browser asks for the
	 * box before it sends (required), and the server refuses without it all
	 * the same. ---- */
	function copySync( box ) {
		var form = box.form || null;
		var go = form ? form.querySelector( '.ab-place__go' ) : null;
		if ( go ) {
			go.disabled = ! box.checked;
		}
	}

	document.querySelectorAll( '.ab-place__consent' ).forEach( copySync );
	document.addEventListener( 'change', function ( e ) {
		if ( e.target && e.target.classList && e.target.classList.contains( 'ab-place__consent' ) ) {
			copySync( e.target );
		}
	} );

	/* ---- When the script below sends its form next by itself, 0 for not at
	 * all: the question of the card «Show the copy to someone» waits for it. ---- */
	var fetchAt = 0;

	/* ---- Goes on by itself (Bildschirm P2): a form the server marked
	 * with data-ab-auto (the fetching of the state of the staging site, «Go
	 * on» of the open takeover of this person) is sent once, a second after
	 * the page loads, over its own button (requestSubmit, so the browser
	 * sends that button and the nonce of the form as a click would); then
	 * its buttons are locked. The pause, the counter of equal stands, the
	 * last click of the person and the sends of each stand of the last 25
	 * seconds live in localStorage under the key of the form (the site, the
	 * person, the pair or the run), so every tab of the site shares them;
	 * which tab sent, in sessionStorage. Nothing is sent: without
	 * localStorage or requestSubmit, after «Pause here», at the fifth equal
	 * stand (not where only the time counts), when it neither moved nor was
	 * clicked in the last ten minutes, when another tab sent this stand in
	 * the last 25 seconds (also where the page shows the answer of a click),
	 * while the person types in another field, once the person sends any
	 * form, follows a link or leaves the page; where another tab moved it
	 * on, the page reloads. Right before the send each of them is checked
	 * again. At most one form a load, a run before the fetching. A click of
	 * the person on such a form starts anew. No fetch, no ajax: the forms
	 * and their handlers as they are.
	 * The form of the fetching (data-ab-auto-free, H1 of «Holen») writes no
	 * content: the ten minutes do not hold it. Where the server marked a
	 * refused step it tries again by itself (data-ab-auto-retry: the tries
	 * of its code, data-ab-auto-wait: the first pause in minutes): after a
	 * pause of 1, 5, then 15 minutes (or always as long as it says), from
	 * the last send or click of any tab, so it holds over a reload and in
	 * two tabs; meanwhile the sentence and the button of the step are
	 * hidden and one line says that it tries again. At most five sends in
	 * a row, whatever the code, and the tries of the code: then its
	 * sentence and «Continue fetching» stand again. A stand without a code
	 * (it moved on) and a click start the count anew.
	 * Opening the page (data-ab-auto-open, H2 of «Holen»: the person has no
	 * valid report) presses «Fetch the state from staging» once; after each
	 * such send the next waits 1, 5, then 15 minutes from it, at most five
	 * until a report shows or the person clicks. A tab that shows a report
	 * (data-ab-auto-report) keeps its time; while it is younger than a day
	 * a tab with the form of opening reloads instead, once for it. While
	 * the fetching of another person goes on (data-ab-auto-look) the page
	 * hides «Fetch the state from staging» and reloads after 1, 5, then 15
	 * minutes, at the latest a second after that fetching counts as left
	 * off (the seconds the mark gives); after five times the button stands.
	 * While a field of the page is changed and not saved, nothing is sent
	 * and nothing reloads.
	 * ---- */
	( function () {
		var forms = Array.prototype.slice.call( document.querySelectorAll( 'form[data-ab-auto-key]' ) );
		var store = null;
		var tab   = '';
		if ( ! forms.length ) {
			return;
		}
		try {
			store = window.localStorage;
			store.setItem( 'ab-auto:probe', '1' );
			store.removeItem( 'ab-auto:probe' );
		} catch ( err ) {
			return;
		}
		// This tab: a stand it sent itself goes on with its answer; one of another tab waits 25 seconds.
		try {
			tab = window.sessionStorage.getItem( 'ab-auto:tab' ) || '';
			if ( ! tab ) {
				tab = Date.now().toString( 36 ) + Math.random().toString( 36 ).slice( 2 );
				window.sessionStorage.setItem( 'ab-auto:tab', tab );
			}
		} catch ( err ) {
			tab = '';
		}
		var WAIT  = 1000;
		var SAME  = 5;
		var FRESH = 600000;
		var SENT  = 25000;
		var TRIES = 5;
		var PAUSE = [ 60000, 300000, 900000 ];
		var DAY   = 86400000;
		var born  = Date.now();
		var own   = false;
		var gone  = false;
		var armed = null;
		var timer = null;
		var typed = [];
		function read( key ) {
			try {
				return JSON.parse( store.getItem( 'ab-auto:' + key ) || '{}' ) || {};
			} catch ( err ) {
				return {};
			}
		}
		function write( key, rec ) {
			try {
				store.setItem( 'ab-auto:' + key, JSON.stringify( rec ) );
			} catch ( err ) {}
		}
		// The form of opening the page (H2).
		function opening( form ) {
			return null !== form.getAttribute( 'data-ab-auto-open' );
		}
		// A field of the page the person changed and has not saved (as it was again: not changed).
		function edited() {
			return typed.some( function ( el ) {
				var type  = String( el.type || '' ).toLowerCase();
				var first = -1;
				if ( 'checkbox' === type || 'radio' === type ) {
					return el.checked !== el.defaultChecked;
				}
				if ( el.options ) {
					Array.prototype.forEach.call( el.options, function ( o, i ) {
						first = o.defaultSelected && first < 0 ? i : first;
					} );
					return el.options.length > 0 && el.selectedIndex !== Math.max( 0, first );
				}
				return el.value !== el.defaultValue;
			} );
		}
		function touch( e ) {
			var el   = e.target;
			var type = el ? String( el.type || ( el.getAttribute && el.getAttribute( 'type' ) ) || '' ).toLowerCase() : '';
			if ( ! el || ! /^(INPUT|TEXTAREA|SELECT)$/.test( el.tagName || '' ) || /^(hidden|search|submit|button)$/.test( type ) || ( el.closest && el.closest( 'form[data-ab-auto-key]' ) ) || typed.indexOf( el ) >= 0 ) {
				return;
			}
			typed.push( el );
		}
		document.addEventListener( 'input', touch );
		document.addEventListener( 'change', touch );
		// Another tab shows a report younger than a day: the form of opening reloads instead of beginning, once for it.
		function newer( form, key, now ) {
			var at  = read( key + ':report' ).at || 0;
			var rec = read( key );
			if ( ! opening( form ) || ! at || now - at >= DAY || at === rec.reloaded || edited() ) {
				return false;
			}
			rec.reloaded = at;
			write( key, rec );
			window.location.reload();
			return true;
		}
		function say( form, what ) {
			var line = form.querySelector( '[data-ab-auto-line]' );
			// The sentence and the button of a refused step, while the page tries again by itself.
			var away = ( null !== form.getAttribute( 'data-ab-auto-retry' ) || opening( form ) ) && ( 'wait' === what || 'goes' === what || 'working' === what );
			Array.prototype.forEach.call( form.querySelectorAll( '[data-ab-auto-hide]' ), function ( el ) {
				el.hidden = away;
			} );
			if ( ! line ) {
				return;
			}
			line.hidden = '' === what;
			Array.prototype.forEach.call( line.querySelectorAll( '[data-ab-auto-say]' ), function ( el ) {
				el.hidden = el.getAttribute( 'data-ab-auto-say' ) !== what;
			} );
			var pause = line.querySelector( '[data-ab-auto-pause]' );
			if ( pause ) {
				pause.hidden = 'goes' !== what;
			}
			// How far it is («Checking the copy…»), above the form: not beside the sentence that it rests.
			var far = form.parentElement ? form.parentElement.querySelector( '[data-ab-auto-far]' ) : null;
			if ( far ) {
				far.hidden = 'rest' === what;
			}
		}
		function stop() {
			fetchAt = 0;
			if ( timer ) {
				clearTimeout( timer );
				timer = null;
			}
		}
		function plan( go, ms ) {
			fetchAt = Date.now() + ms;
			timer   = setTimeout( go, ms );
		}
		// The person sends a form, follows a link or leaves the page: nothing goes by itself after it.
		function leave( rest ) {
			gone = true;
			stop();
			if ( rest && armed && ! armed.sent ) {
				say( armed.form, 'rest' );
			}
		}
		// The sends of the last 25 seconds, by stand.
		function lately( sends, now ) {
			var out = {};
			Object.keys( sends || {} ).forEach( function ( s ) {
				if ( sends[ s ] && now - ( sends[ s ].at || 0 ) < SENT ) {
					out[ s ] = sends[ s ];
				}
			} );
			return out;
		}
		// The tries of the code of a refused step (0: none marked).
		function tries( form ) {
			return parseInt( form.getAttribute( 'data-ab-auto-retry' ), 10 ) || 0;
		}
		// When a refused step may be tried again: its pause after the last
		// send or click of any tab (or since it was first seen here).
		function due( form, rec ) {
			var first = parseInt( form.getAttribute( 'data-ab-auto-wait' ), 10 ) || 1;
			// Opening the page: the pause after its last send.
			if ( opening( form ) ) {
				return ( rec.opens || 0 ) ? ( rec.opened || 0 ) + PAUSE[ Math.min( rec.opens - 1, PAUSE.length - 1 ) ] : 0;
			}
			var pause = first > 1 ? first * 60000 : PAUSE[ Math.min( rec.retries || 0, PAUSE.length - 1 ) ];
			return Math.max( rec.sent || 0, rec.click || 0, rec.seen || 0 ) + pause;
		}
		// Why it does not go on now ('' where it goes): paused; a refused
		// step: its tries are used (person), else only the pause counts;
		// the fifth equal stand, neither moved (the seconds of the ten
		// minutes the server gave at the load) nor clicked in the last ten
		// minutes (not for the fetching), this stand sent by another tab in
		// the last 25 seconds.
		function hold( form, rec, stand, now ) {
			var left = 1000 * ( parseInt( form.getAttribute( 'data-ab-auto-fresh' ), 10 ) || 0 );
			var last = lately( rec.sends, now )[ stand ];
			if ( rec.stop ) {
				return 'rest';
			}
			// Opening the page: five sends, then the person; between them only the pause counts.
			if ( opening( form ) ) {
				return ( rec.opens || 0 ) >= TRIES ? 'person' : '';
			}
			if ( tries( form ) ) {
				return ( rec.tries || 0 ) >= TRIES || ( ( rec.codes || {} )[ form.getAttribute( 'data-ab-auto-code' ) ] || 0 ) >= tries( form ) ? 'person' : '';
			}
			if ( 'time' !== form.getAttribute( 'data-ab-auto-limit' ) && rec.same >= SAME ) {
				return 'long';
			}
			if ( null === form.getAttribute( 'data-ab-auto-free' ) && now - born >= left && now - ( rec.click || 0 ) >= FRESH && now - ( rec.moved || 0 ) >= FRESH ) {
				return 'rest';
			}
			return last && ( '' === tab || last.tab !== tab ) ? 'rest' : '';
		}
		document.addEventListener( 'submit', function ( e ) {
			var form = e.target;
			var key  = form && form.getAttribute ? form.getAttribute( 'data-ab-auto-key' ) : null;
			// «Check again» of the card «Show the copy to someone», asked without leaving the page: it goes on.
			if ( own || ( e.defaultPrevented && form.closest( '.ab-share__again' ) ) ) {
				return;
			}
			leave( null === key );
			// A click of the person on a button of such a form: pause, counter and sends start anew.
			if ( null !== key ) {
				write( key, { click: Date.now() } );
			}
		} );
		document.addEventListener( 'click', function ( e ) {
			var link = e.target && e.target.closest ? e.target.closest( 'a[href]' ) : null;
			// A link that opens a tab of its own («Open the copy») leaves this page as it is, and so does one the page answers itself («Cancel» in the question of a restore point).
			if ( link && ! e.defaultPrevented && '_blank' !== link.getAttribute( 'target' ) ) {
				leave( true );
			}
		} );
		window.addEventListener( 'pagehide', function () {
			leave( false );
		} );
		document.addEventListener( 'click', function ( e ) {
			var btn  = e.target && e.target.closest ? e.target.closest( '[data-ab-auto-pause]' ) : null;
			var form = btn ? btn.closest( 'form' ) : null;
			if ( ! form ) {
				return;
			}
			var key = form.getAttribute( 'data-ab-auto-key' );
			var rec = read( key );
			rec.stop = true;
			write( key, rec );
			stop();
			say( form, 'rest' );
		} );
		function arm( form ) {
			var key    = form.getAttribute( 'data-ab-auto-key' );
			var stand  = form.getAttribute( 'data-ab-auto' );
			var button = form.querySelector( 'button[value="' + form.getAttribute( 'data-ab-auto-press' ) + '"]' );
			var now    = Date.now();
			if ( 'function' !== typeof form.requestSubmit || ! button ) {
				return;
			}
			var rec = read( key );
			if ( rec.stand === stand ) {
				rec.same = ( rec.same || 0 ) + 1;
			} else {
				// Moved after a send of this browser in the last ten minutes: its own progress.
				if ( undefined !== rec.sentStand && rec.sentStand === rec.stand && now - ( rec.sent || 0 ) < FRESH ) {
					rec.moved = now;
				}
				rec.stand = stand;
				rec.same  = 1;
			}
			if ( tries( form ) ) {
				// A refused step seen first, without a send or click before: its pause from now.
				rec.seen = rec.sent || rec.click || rec.seen ? rec.seen : now;
			} else {
				// It moved on without a refusal: the tries start anew.
				delete rec.tries;
				delete rec.retries;
				delete rec.codes;
				delete rec.seen;
			}
			write( key, rec );
			if ( armed || newer( form, key, now ) ) {
				return;
			}
			var why = hold( form, rec, stand, now );
			if ( 'person' === why ) {
				// Its sentence and «Continue fetching», as the server drew them.
				return;
			}
			if ( why ) {
				return say( form, why );
			}
			armed = { form: form, key: key, stand: stand, sent: false };
			var pause = tries( form ) || opening( form ) ? Math.max( WAIT, due( form, rec ) - now ) : WAIT;
			say( form, pause > WAIT ? 'wait' : 'goes' );
			plan( function go() {
				timer   = null;
				fetchAt = 0;
				var now = Date.now();
				var rec = read( key );
				if ( gone ) {
					return;
				}
				// A field of the page changed and not saved: neither a reload nor a send.
				if ( edited() ) {
					plan( go, WAIT );
					return;
				}
				if ( ! rec.stop && rec.stand !== stand ) {
					return window.location.reload();
				}
				var why = hold( form, rec, stand, now );
				if ( 'person' === why ) {
					return say( form, '' );
				}
				if ( why ) {
					return say( form, why );
				}
				// Another tab tried it again meanwhile: the next pause.
				if ( ( tries( form ) || opening( form ) ) && due( form, rec ) > now ) {
					say( form, 'wait' );
					plan( go, due( form, rec ) - now );
					return;
				}
				if ( newer( form, key, now ) ) {
					return;
				}
				var focus = document.activeElement;
				if ( focus && /^(INPUT|TEXTAREA|SELECT)$/.test( focus.tagName || '' ) && focus.closest && focus.closest( 'form' ) !== form ) {
					plan( go, WAIT );
					return;
				}
				rec.sent           = now;
				rec.sentStand      = stand;
				rec.sends          = lately( rec.sends, now );
				rec.sends[ stand ] = { at: now, tab: tab };
				// Each send counts, whatever the code; a refused step also for its code and its pause; opening the page for its own.
				rec.tries = ( rec.tries || 0 ) + 1;
				if ( opening( form ) ) {
					rec.opens  = ( rec.opens || 0 ) + 1;
					rec.opened = now;
				}
				if ( tries( form ) ) {
					rec.retries = ( rec.retries || 0 ) + 1;
					rec.codes   = rec.codes || {};
					rec.codes[ form.getAttribute( 'data-ab-auto-code' ) ] = ( rec.codes[ form.getAttribute( 'data-ab-auto-code' ) ] || 0 ) + 1;
				}
				write( key, rec );
				armed.sent = true;
				own        = true;
				try {
					form.requestSubmit( button );
				} finally {
					own = false;
				}
				Array.prototype.forEach.call( form.querySelectorAll( 'button' ), function ( b ) {
					b.disabled = true;
				} );
				say( form, 'working' );
			}, pause );
		}
		// A report that shows: its time for the other tabs, and the count of opening the page ends. A
		// form without the fetching of another person: its looks start anew.
		forms.forEach( function ( f ) {
			var key = f.getAttribute( 'data-ab-auto-key' );
			var at  = 1000 * ( parseInt( f.getAttribute( 'data-ab-auto-report' ), 10 ) || 0 );
			var rec = read( key );
			var was = JSON.stringify( rec );
			if ( at && at > ( read( key + ':report' ).at || 0 ) ) {
				write( key + ':report', { at: at } );
				delete rec.opens;
				delete rec.opened;
			}
			if ( null === f.getAttribute( 'data-ab-auto-look' ) ) {
				delete rec.looks;
				delete rec.looked;
			}
			if ( JSON.stringify( rec ) !== was ) {
				write( key, rec );
			}
		} );
		// The fetching of another person goes on: the button hidden, the page looks again after the pause.
		function look( form ) {
			var key  = form.getAttribute( 'data-ab-auto-key' );
			var rec  = read( key );
			var hide = function ( away ) {
				Array.prototype.forEach.call( form.querySelectorAll( '[data-ab-auto-hide]' ), function ( el ) {
					el.hidden = away;
				} );
			};
			if ( ( rec.looks || 0 ) >= TRIES ) {
				return hide( false );
			}
			hide( true );
			var at   = ( rec.looked || Date.now() ) + PAUSE[ Math.min( rec.looks || 0, PAUSE.length - 1 ) ];
			var left = 1000 * ( parseInt( form.getAttribute( 'data-ab-auto-look' ), 10 ) || 0 );
			// The fetching of the other person counts as left off: the page looks again right then, and its button stands (B1).
			at = left ? Math.min( at, born + left + WAIT ) : at;
			timer  = setTimeout( function again() {
				timer = null;
				if ( gone ) {
					return;
				}
				if ( edited() ) {
					timer = setTimeout( again, WAIT );
					return;
				}
				var r    = read( key );
				r.looks  = ( r.looks || 0 ) + 1;
				r.looked = Date.now();
				write( key, r );
				window.location.reload();
			}, Math.max( WAIT, at - Date.now() ) );
		}
		// A run before the fetching.
		forms.filter( function ( f ) {
			return null !== f.getAttribute( 'data-ab-auto' ) && 0 === f.getAttribute( 'data-ab-auto-key' ).indexOf( 'run' );
		} ).concat( forms.filter( function ( f ) {
			return null !== f.getAttribute( 'data-ab-auto' ) && 0 !== f.getAttribute( 'data-ab-auto-key' ).indexOf( 'run' );
		} ) ).forEach( arm );
		if ( ! armed ) {
			forms.filter( function ( f ) {
				return null !== f.getAttribute( 'data-ab-auto-look' );
			} ).slice( 0, 1 ).forEach( look );
		}
		// Another tab paused it, moved it on, or shows a report.
		window.addEventListener( 'storage', function ( e ) {
			if ( ! armed || armed.sent ) {
				return;
			}
			if ( e.key === 'ab-auto:' + armed.key + ':report' && newer( armed.form, armed.key, Date.now() ) ) {
				return stop();
			}
			if ( e.key !== 'ab-auto:' + armed.key ) {
				return;
			}
			var rec = read( armed.key );
			if ( rec.stand !== armed.stand ) {
				if ( ! edited() ) {
					window.location.reload();
				}
			} else if ( rec.stop ) {
				stop();
				say( armed.form, 'rest' );
			}
		} );
	}() );

	/* ---- «Is your AI connected?» (V): the row of the staging copy on the
	 * live site. The page never asks the copy itself; where the server marked
	 * the finding as due (none, or older than five minutes:
	 * data-ab-copy-due) the browser asks once when the page opens, over the
	 * handler of the form «Check again» and its nonce (due=1, so several tabs
	 * ask once); «Check again» asks over the same handler without due and
	 * without a reload. While it asks the row keeps its finding with its time
	 * and says «Checking…»; an answer of the handler sets the row in the
	 * words the page brought along (data-ab-copy), the times in the site's
	 * zone and form, never a text of the copy. «running» (a fetch holds the
	 * lock) and «failed» (this site could not store the question or its
	 * finding) leave the row and say so. Without a valid answer (the network,
	 * a sign-in or nonce that ran out, a limit of PHP, no answer within
	 * LIMIT, an answer the receiver of the copy's answer would not take) the
	 * row stays as the page drew it. Only the answer of the question asked
	 * last counts: each question has its number. Without fetch the form goes
	 * to the server as a form. ---- */
	( function () {
		var CODES = [ 'no_connection', 'no_permit', 'permit_account', 'key', 'no_answer', 'role' ];
		var TONES = [ 'ok', 'off', 'bad' ];
		var KEPT  = [ 'running', 'failed' ];
		var LIMIT = 30000;
		var asked = 0;

		function words( row ) {
			try {
				return JSON.parse( row.getAttribute( 'data-ab-copy' ) || '' );
			} catch ( e ) {
				return null;
			}
		}

		function two( n ) {
			return ( n < 10 ? '0' : '' ) + n;
		}

		// A time as the page writes it (AB_MCP_Admin::site_datetime()):
		// the parts in the zone of the site, or with its offset where this
		// browser does not know the zone, put into the PHP form of the page.
		function when( ts, t ) {
			var p = {};
			try {
				new Intl.DateTimeFormat( 'en-US', { timeZone: t.zone, year: 'numeric', month: 'numeric', day: 'numeric', hour: 'numeric', minute: 'numeric', hourCycle: 'h23' } ).formatToParts( new Date( ts * 1000 ) ).forEach( function ( part ) {
					p[ part.type ] = parseInt( part.value, 10 );
				} );
			} catch ( e ) {
				var d = new Date( ( ts + ( t.offset || 0 ) ) * 1000 );
				p = { year: d.getUTCFullYear(), month: d.getUTCMonth() + 1, day: d.getUTCDate(), hour: d.getUTCHours(), minute: d.getUTCMinutes() };
			}
			var hour = p.hour % 24;
			var map  = { Y: p.year, y: two( p.year % 100 ), m: two( p.month ), n: p.month, d: two( p.day ), j: p.day, H: two( hour ), G: hour, i: two( p.minute ) };
			return String( t.format ).replace( /\\?[YymndjHGi]/g, function ( c ) {
				return 1 === c.length ? String( map[ c ] ) : c.slice( 1 );
			} );
		}

		function put( text, value ) {
			return String( text ).replace( /%(?:1\$)?s/, value );
		}

		// Whether the object has exactly these keys.
		function only( a, keys ) {
			return Object.keys( a ).sort().join( ',' ) === keys.slice().sort().join( ',' );
		}

		// The answer of the handler, where it is one (AB_MCP_Admin::copy_answer()),
		// taken as strictly as this site takes the answer of the copy
		// (AB_MCP_Sync_Pickup::status_of()): exactly its keys, the four values
		// of the copy, and the state they make (B5).
		function valid( a ) {
			var whole = function ( n ) {
				return 'number' === typeof n && n >= 0 && n === Math.floor( n );
			};
			if ( ! a || 'object' !== typeof a || Array.isArray( a ) || 'string' !== typeof a.code || ! whole( a.at ) || -1 === TONES.indexOf( a.state ) ) {
				return null;
			}
			if ( -1 !== KEPT.indexOf( a.code ) ) {
				// Nothing new: the tone and time of the finding the row keeps.
				return only( a, [ 'state', 'at', 'code' ] ) ? a : null;
			}
			if ( a.at < 1 ) {
				return null;
			}
			if ( '' === a.code ) {
				return only( a, [ 'state', 'at', 'code', 'purpose', 'connected', 'writes', 'last_used' ] ) && 'status' === a.purpose && 'boolean' === typeof a.connected && 'boolean' === typeof a.writes && whole( a.last_used ) && a.state === ( a.connected ? 'ok' : 'off' ) ? a : null;
			}
			return -1 !== CODES.indexOf( a.code ) && 'bad' === a.state && only( a, [ 'state', 'at', 'code' ] ) ? a : null;
		}

		function show( row, d, a ) {
			var tone    = '' !== a.code ? 'bad' : ( a.connected ? 'ok' : 'off' );
			var checked = put( d.checked, when( a.at, d.time ) );
			var small   = 'bad' === tone ? d.ways[ a.code ] : checked;
			if ( 'ok' === tone ) {
				small = ( a.last_used > 0 ? put( d.used, when( a.last_used, d.time ) ) : d.unused ) + ' · ' + checked;
			}
			var dot  = row.querySelector( '.ab-linked__dot' );
			var open = row.querySelector( '.ab-linked__open' );
			var at   = row.querySelector( '.ab-linked__when' );
			row.setAttribute( 'class', 'ab-linked__row ab-linked__row--' + tone );
			if ( dot ) {
				dot.setAttribute( 'class', 'ab-linked__dot ab-linked__dot--' + tone );
			}
			row.querySelector( '.ab-linked__word' ).textContent  = d.words[ tone ];
			row.querySelector( '.ab-linked__small' ).textContent = small;
			if ( at ) {
				// Red: the time beside the word, the small line keeps its way (B2).
				at.textContent = 'bad' === tone ? '· ' + checked : '';
			}
			if ( open ) {
				// The button of this site's own page build (copy_view()): the one of the code, where it has one.
				open.innerHTML = d.go[ a.code ] || d.go[ tone ];
			}
		}

		function ask( row, due ) {
			var d      = words( row );
			var form   = row.querySelector( '.ab-linked__again' );
			var note   = row.querySelector( '.ab-linked__note' );
			var button = form ? form.querySelector( 'button' ) : null;
			if ( ! d || ! form || ! note || ! row.querySelector( '.ab-linked__word' ) || ! row.querySelector( '.ab-linked__small' ) || 'function' !== typeof window.fetch || 'function' !== typeof window.FormData ) {
				return false;
			}
			if ( row.abAsking ) {
				return true;
			}
			var body = new window.FormData( form );
			body.append( 'reply', 'json' );
			if ( due ) {
				body.append( 'due', '1' );
			}
			// The number of this question: an answer that comes after its
			// time is over and another question began ends nothing (B4).
			var mine         = ++asked;
			row.abAsking     = mine;
			note.textContent = d.checking;
			if ( button ) {
				button.disabled = true;
			}
			var timer = null;
			var end   = function ( answer ) {
				if ( mine !== row.abAsking ) {
					return;
				}
				row.abAsking = 0;
				if ( null !== timer ) {
					clearTimeout( timer );
				}
				if ( button ) {
					button.disabled = false;
				}
				var a = valid( answer );
				note.textContent = a && -1 !== KEPT.indexOf( a.code ) ? ( 'failed' === a.code ? d.failed || '' : d.running ) : '';
				if ( a && -1 === KEPT.indexOf( a.code ) ) {
					show( row, d, a );
				}
			};
			timer = setTimeout( function () {
				end( null );
			}, LIMIT );
			window.fetch( form.getAttribute( 'action' ), {
				method: 'POST',
				credentials: 'same-origin',
				body: body
			} ).then( function ( r ) {
				return r && r.ok ? r.json() : null;
			} ).then( end, function () {
				end( null );
			} );
			return true;
		}

		Array.prototype.forEach.call( document.querySelectorAll( '[data-ab-copy]' ), function ( row ) {
			if ( null !== row.getAttribute( 'data-ab-copy-due' ) ) {
				ask( row, true );
			}
		} );
		document.addEventListener( 'submit', function ( e ) {
			var form = e.target && e.target.closest ? e.target.closest( '.ab-linked__again' ) : null;
			var row  = form ? form.closest( '[data-ab-copy]' ) : null;
			if ( row && ask( row, false ) ) {
				e.preventDefault();
			}
		} );
	}() );

	/* ---- «Show the copy to someone» on the live site (R2,
	 * AB_MCP_Admin::copy_share_html()), and under it «Restore points» of the
	 * copy (R3a, copy_points_html()): one question, and its answer puts both
	 * in. The page never waits for the copy: where the server marked its state
	 * as due (data-ab-share-due) the browser asks once in the background, over
	 * the form «Check again» and its nonce (reply=json, due=1), and puts in
	 * the cards the server drew. The fetching that begins by itself, or tries
	 * again within the time a question may take (SOON), comes first, as both
	 * need the same lock; where something else holds it, that is no fault: it
	 * is asked again LATER, a few times, without a word. The new cards wait
	 * while the person does something in the old ones (the focus, a button
	 * under the pointer, a click or key a moment ago, an open question to
	 * remove a point). «Check again» asks without due and puts them in at
	 * once. A step goes to the server as a form, once; its answer may take as
	 * long as the copy does, so the cards say «Working…». With the click on a
	 * step of the sharing, with its end and with an answer that does not carry
	 * it any more, the password on the card may open nothing: it goes at once.
	 * Where the answer says that this site has no such copy any more (gone),
	 * the cards go, with the password. Where the copy is not connected any
	 * more (data-ab-lost, copy_lost_html()), or is again, the rest of the page
	 * is another one too, so it is loaded anew; a code that was pasted is
	 * never lost to an answer. Without a valid answer the cards stay as they
	 * are; without fetch every form goes to the server. ---- */
	( function () {
		var ID    = 'ab-copy-share';
		var UNDER = 'ab-restore-points';
		var LIMIT = 40000;
		var LATER = 20000;
		var TRIES = 6;
		var LOOK  = 3000;
		var SOON  = 20000;
		var QUIET = 10000;
		var STUCK = 90000;
		var asked = 0;
		var out   = 0;
		var last  = 0;
		var sent  = false;

		function card() {
			return document.getElementById( ID );
		}

		// Run a function with each of the two cards that stands on the page.
		function each( run ) {
			[ card(), document.getElementById( UNDER ) ].filter( Boolean ).forEach( run );
		}

		// The card this form or element is in, null for none.
		function own( el ) {
			return el && el.closest ? el.closest( '#' + ID ) || el.closest( '#' + UNDER ) : null;
		}

		// Is this the card that leads back to a copy that is not connected any more, or does it hold it?
		function lost( root ) {
			return ( !! root.getAttribute && null !== root.getAttribute( 'data-ab-lost' ) ) || null !== root.querySelector( '[data-ab-lost]' );
		}

		// The button that copies link and password; the one of the card that leads back copies only the address of this site.
		function both( root ) {
			return ! root || lost( root ) ? null : root.querySelector( '.ab-copy' );
		}

		// Did the person fill in a field here that a new card, or a new page, would empty?
		function typed( root ) {
			return Array.prototype.some.call( root.querySelectorAll( 'input, textarea' ), function ( f ) {
				return 'checkbox' === f.type || 'radio' === f.type ? f.checked !== f.defaultChecked : f.value !== f.defaultValue;
			} );
		}

		function say( what ) {
			each( function ( el ) {
				var note = el.querySelector( '.ab-share__note' );
				if ( note ) {
					note.textContent = what ? note.getAttribute( 'data-' + what ) || '' : '';
				}
			} );
		}

		function lock( locked ) {
			each( function ( el ) {
				Array.prototype.forEach.call( el.querySelectorAll( 'button' ), function ( b ) {
					b.disabled = locked;
				} );
			} );
		}

		function lockAgain( locked ) {
			each( function ( el ) {
				var form = el.querySelector( '.ab-share__again' );
				if ( form ) {
					form.querySelector( 'button' ).disabled = locked;
				}
			} );
		}

		// The fetching goes on by itself in a moment, or right now (its line says so).
		function fetching() {
			return ( fetchAt > 0 && fetchAt - Date.now() < SOON ) || Array.prototype.some.call( document.querySelectorAll( '[data-ab-auto-say]' ), function ( el ) {
				return ! el.hidden && -1 !== [ 'goes', 'working' ].indexOf( el.getAttribute( 'data-ab-auto-say' ) );
			} );
		}

		function busy() {
			var does = Date.now() - last < QUIET;
			each( function ( el ) {
				does = does || ( document.activeElement && el.contains( document.activeElement ) ) || null !== el.querySelector( 'button:hover, a:hover' )
					|| Array.prototype.some.call( el.querySelectorAll( '.ab-rp__ask' ), function ( q ) {
						return ! q.hidden;
					} );
			} );
			return does;
		}

		// The password on the card may open nothing any more: it goes, and the button that copies it.
		function hide() {
			var el = card();
			var b  = both( el );
			var p  = el ? el.querySelector( '.ab-share__password' ) : null;
			if ( b ) {
				b.closest( 'p' ).remove();
			}
			if ( p ) {
				p.closest( 'label' ).remove();
			}
		}

		// at: when the question went out; the seconds left in its answer count from there, those of the page from its load. from: the card whose «Check again» asked.
		function put( answer, due, mine, at, from ) {
			var el   = card();
			var html = answer.html;
			var next = document.createElement( 'template' );
			var old  = both( el );
			var copy;
			if ( ! el || sent || mine !== asked ) {
				return;
			}
			next.innerHTML = html;
			copy           = both( next.content );
			// Also where the new card still waits for the person.
			if ( old && ( ! copy || copy.getAttribute( 'data-copy' ) !== old.getAttribute( 'data-copy' ) ) ) {
				hide();
			}
			if ( copy && Date.now() - at >= parseInt( copy.getAttribute( 'data-left' ), 10 ) * 1000 ) {
				ask( due, TRIES );
				return;
			}
			if ( ( due && busy() ) || typed( el ) ) {
				setTimeout( function () {
					put( answer, due, mine, at, from );
				}, LOOK );
				return;
			}
			if ( lost( el ) !== lost( next.content ) && ! typed( document ) ) {
				window.location.reload();
				return;
			}
			el.outerHTML = html;
			el           = card();
			if ( ! el ) {
				return;
			}
			var under = document.getElementById( UNDER );
			if ( under ) {
				under.remove();
			}
			if ( 'string' === typeof answer.points && 0 === answer.points.indexOf( '<section ' ) ) {
				el.insertAdjacentHTML( 'afterend', answer.points );
			}
			Array.prototype.forEach.call( el.querySelectorAll( '.ab-copy[data-left]' ), function ( b ) {
				b.setAttribute( 'data-left', parseInt( b.getAttribute( 'data-left' ), 10 ) + Math.floor( ( at - loadedAt ) / 1000 ) );
			} );
			var again = due ? null : ( document.getElementById( from ) || el ).querySelector( '.ab-share__again' );
			if ( again ) {
				again.querySelector( 'button' ).focus();
			}
		}

		function ask( due, left, from ) {
			var el   = document.getElementById( from || ID );
			var form = el ? el.querySelector( '.ab-share__again' ) : null;
			if ( ! form || 'function' !== typeof window.fetch || 'function' !== typeof window.FormData ) {
				return false;
			}
			if ( out || sent ) {
				return true;
			}
			if ( due && fetching() ) {
				setTimeout( function () {
					ask( due, left );
				}, LOOK );
				return true;
			}
			var body = new window.FormData( form );
			body.append( 'reply', 'json' );
			if ( due ) {
				body.append( 'due', '1' );
			}
			// An answer that comes after its time, or after the next question began, ends nothing.
			var mine   = ++asked;
			var at     = Date.now();
			out        = mine;
			lockAgain( true );
			say( 'checking' );
			var timer = null;
			var end   = function ( answer ) {
				if ( mine !== out ) {
					return;
				}
				out = 0;
				clearTimeout( timer );
				if ( sent ) {
					return;
				}
				lockAgain( false );
				say( '' );
				if ( ! answer || 'object' !== typeof answer ) {
					return;
				}
				if ( true === answer.gone ) {
					each( function ( el ) {
						el.remove();
					} );
				} else if ( true === answer.later ) {
					if ( due && left > 0 ) {
						setTimeout( function () {
							ask( due, left - 1 );
						}, LATER );
					}
				} else if ( 'string' === typeof answer.html && 0 === answer.html.indexOf( '<section ' ) ) {
					put( answer, due, mine, at, from );
				}
			};
			timer = setTimeout( function () {
				end( null );
			}, LIMIT );
			window.fetch( form.getAttribute( 'action' ), {
				method: 'POST',
				credentials: 'same-origin',
				body: body
			} ).then( function ( r ) {
				return r && r.ok ? r.json() : null;
			} ).then( end, function () {
				end( null );
			} );
			return true;
		}

		// Each second, not one timer for the whole time: a computer that slept would be late.
		function watch() {
			var b = both( card() );
			if ( b && runOut( b ) ) {
				hide();
				ask( true, TRIES );
			}
			setTimeout( watch, 1000 );
		}

		function touch( e ) {
			if ( own( e.target ) ) {
				last = Date.now();
			}
		}

		if ( ! card() ) {
			return;
		}
		document.addEventListener( 'pointerdown', touch );
		document.addEventListener( 'keydown', touch );
		// Before the listener of the fetching that begins by itself (capture): it rests only where the page is left.
		document.addEventListener( 'submit', function ( e ) {
			var el   = own( e.target );
			var form = el ? e.target : null;
			if ( ! form ) {
				return;
			}
			if ( sent ) {
				e.preventDefault();
				return;
			}
			if ( form.closest( '.ab-share__again' ) ) {
				if ( ask( false, 0, el.id ) ) {
					e.preventDefault();
				}
				return;
			}
			sent = true;
			say( 'working' );
			if ( el === card() ) {
				hide();
			}
			// After the browser took the form: a locked button is not sent.
			setTimeout( function () {
				lock( true );
			}, 0 );
			// No answer came: the browser asks for the cards as they are.
			setTimeout( function () {
				sent = false;
				lock( false );
				say( '' );
				ask( true, TRIES );
			}, STUCK );
		}, true );
		setTimeout( watch, 1000 );
		if ( null !== card().getAttribute( 'data-ab-share-due' ) ) {
			ask( true, TRIES );
		}
	}() );
}() );
