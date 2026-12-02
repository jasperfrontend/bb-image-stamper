/**
 * Debug logging for the builder (only loaded when BBIS_Debug is on).
 *
 * Loaded in both builder windows: the top window (settings panel) and the
 * layout iframe. Each copy instruments whatever Beaver Builder code lives in
 * its own window, so nothing is missed whichever window runs what:
 *
 *   ajax    FLBuilder.ajax requests and responses, plus every jQuery request
 *           (aborts included), with the PHP request id from X-BBIS-Debug;
 *   hook    every FLBuilder.triggerHook call;
 *   render  layout rendering: FLBuilder._renderLayout and its queue, every
 *           step of each FLBuilderAJAXLayout, and the preview refresh;
 *   dom     modules added to or removed from the layout, with loud errors
 *           when a module disappears or appears twice;
 *   bbis    this plugin's own helpers, editor and library;
 *   error   uncaught errors and rejections.
 *
 * In the console: BBISDebug.dump() prints the last 400 lines of both
 * windows in order, BBISDebug.state() the current render state.
 */
( function () {
	'use strict';

	if ( window.BBISDebug ) {
		return;
	}

	var where = window.top === window ? 'top' : 'layout';
	var topApi = null;
	try {
		topApi = 'layout' === where && window.top.BBISDebug ? window.top.BBISDebug : null;
	} catch ( e ) {
		topApi = null;
	}

	var t0 = topApi ? topApi.t0 : Date.now();
	var trail = topApi ? topApi.trail : [];
	var colors = {
		ajax: '#087f5b',
		hook: '#6c757d',
		render: '#1864ab',
		dom: '#a85d00',
		bbis: '#7b2cbf',
		error: '#c92a2a'
	};

	var out = function ( level, kind, msg, data ) {
		var line = ( ( Date.now() - t0 ) / 1000 ).toFixed( 3 ) + 's ' + where + ' ' + kind + ' ' + msg;
		trail.push( line );
		if ( trail.length > 400 ) {
			trail.shift();
		}
		var args = [
			'%c bbis %c ' + line,
			'color:#fff;background:' + ( colors[ kind ] || '#333' ) + ';border-radius:2px',
			''
		];
		if ( undefined !== data ) {
			args.push( data );
		}
		( console[ level ] || console.log ).apply( console, args );
	};

	var api = {
		t0: t0,
		trail: trail,
		log: function ( kind, msg, data ) {
			out( 'log', kind, msg, data );
		},
		warn: function ( kind, msg, data ) {
			out( 'warn', kind, msg, data );
		},
		error: function ( kind, msg, data ) {
			out( 'error', kind, msg, data );
		},
		dump: function () {
			console.log( trail.join( '\n' ) );
		},
		state: function () {
			var FLB = window.FLBuilder;
			return FLB ? {
				rendering: !! FLB._layout,
				renderingNode: FLB._layout && FLB._layout._data ? FLB._layout._data.nodeId : null,
				queue: FLB._layoutQueue ? FLB._layoutQueue.length : null,
				previewNode: FLB.preview ? FLB.preview.nodeId : null,
				previewXhr: !! ( FLB.preview && FLB.preview._xhr )
			} : 'no FLBuilder in this window';
		}
	};
	window.BBISDebug = api;

	var safe = function ( fn ) {
		try {
			return fn();
		} catch ( e ) {
			out( 'warn', 'error', 'debug logger failed', e );
		}
	};

	var parse = function ( value ) {
		if ( 'string' !== typeof value ) {
			return value;
		}
		try {
			return JSON.parse( value );
		} catch ( e ) {
			return null;
		}
	};

	// Modules in a piece of HTML, as "type:node".
	var modulesIn = function ( html ) {
		var found = [];
		var re = /class="fl-module [^"]*?fl-module-([a-z0-9-]+)[^"]*?fl-node-([a-z0-9]+)/g;
		var m;
		while ( ( m = re.exec( String( html || '' ) ) ) ) {
			found.push( m[ 1 ] + ':' + m[ 2 ] );
		}
		return found;
	};

	var describeLayoutData = function ( data ) {
		data = parse( data ) || {};
		return {
			partial: data.partial,
			nodeId: data.nodeId,
			oldNodeId: data.oldNodeId,
			nodeType: data.nodeType,
			moduleType: data.moduleType,
			htmlBytes: data.html ? String( data.html ).length : 0,
			htmlModules: modulesIn( data.html ),
			jsBytes: data.js ? String( data.js ).length : 0,
			jsCompletesRender: data.js ? /_renderLayoutComplete/.test( data.js ) : false,
			css: data.css ? ( String( data.css ).length > 120 ? String( data.css ).length + ' chars' : data.css ) : null
		};
	};

	var wrap = function ( obj, name, make ) {
		if ( ! obj || 'function' !== typeof obj[ name ] || obj[ name ].__bbis ) {
			return false;
		}
		var orig = obj[ name ];
		var fn = make( orig );
		fn.__bbis = true;
		fn.prototype = orig.prototype;
		obj[ name ] = fn;
		return true;
	};

	// Logs entry, exit, time and exceptions of a method.
	var trace = function ( obj, name, kind, label, before, after ) {
		return wrap( obj, name, function ( orig ) {
			return function () {
				var self = this;
				var args = arguments;
				var started = Date.now();
				safe( function () {
					api.log( kind, '> ' + label + name, before ? before.call( self, args ) : undefined );
				} );
				var result;
				try {
					result = orig.apply( this, args );
				} catch ( e ) {
					api.error( 'error', label + name + ' threw', e );
					throw e;
				}
				safe( function () {
					api.log( kind, '< ' + label + name + ' ' + ( Date.now() - started ) + 'ms', after ? after.call( self, args, result ) : undefined );
				} );
				return result;
			};
		} );
	};

	var nodeCount = function ( doc, id ) {
		return id ? doc.querySelectorAll( '.fl-node-' + id ).length : null;
	};

	/* ------------------------------------------------------------------ */
	/* Errors                                                              */
	/* ------------------------------------------------------------------ */

	window.addEventListener( 'error', function ( e ) {
		api.error( 'error', 'uncaught: ' + e.message + ' @ ' + e.filename + ':' + e.lineno + ':' + e.colno, e.error );
	} );
	window.addEventListener( 'unhandledrejection', function ( e ) {
		api.error( 'error', 'unhandled rejection', e.reason );
	} );

	/* ------------------------------------------------------------------ */
	/* jQuery requests                                                     */
	/* ------------------------------------------------------------------ */

	var requestName = function ( settings ) {
		var data = String( settings && settings.data || '' );
		var m = data.match( /fl_builder_data%5Baction%5D=([^&]+)/ ) || data.match( /(?:^|&)action=([^&]+)/ );
		return m ? decodeURIComponent( m[ 1 ] ) : ( settings && settings.url ) || '?';
	};

	var watchJQuery = function () {
		var $ = window.jQuery;
		if ( ! $ || $.__bbisWatched ) {
			return;
		}
		$.__bbisWatched = true;
		$( document ).ajaxSend( function ( event, xhr, settings ) {
			settings.__bbisStart = Date.now();
			api.log( 'ajax', '-> xhr ' + requestName( settings ) );
		} );
		$( document ).ajaxComplete( function ( event, xhr, settings ) {
			var ms = Date.now() - ( settings.__bbisStart || Date.now() );
			var php = xhr.getResponseHeader ? xhr.getResponseHeader( 'X-BBIS-Debug' ) : null;
			var text = xhr.responseText || '';
			var msg = '<- xhr ' + requestName( settings ) + ' ' + xhr.status + ' ' + xhr.statusText + ' ' + ms + 'ms ' + text.length + ' bytes' + ( php ? ' php=' + php : '' );
			if ( 'abort' === xhr.statusText ) {
				api.warn( 'ajax', msg + ' (ABORTED)' );
			} else if ( xhr.status >= 400 || 0 === xhr.status ) {
				api.error( 'ajax', msg, text.slice( 0, 500 ) );
			} else {
				api.log( 'ajax', msg );
			}
		} );
	};

	/* ------------------------------------------------------------------ */
	/* Beaver Builder internals                                            */
	/* ------------------------------------------------------------------ */

	var seq = 0;
	var layoutSeq = 0;

	var instrumentBuilder = function () {
		var FLB = window.FLBuilder;
		if ( ! FLB ) {
			return false;
		}

		wrap( FLB, 'ajax', function ( orig ) {
			return function ( data, callback ) {
				var id = ++seq;
				var action = data && data.action;
				var started = Date.now();
				safe( function () {
					api.log( 'ajax', '-> #' + id + ' ' + action, {
						node_id: data.node_id,
						node_preview: data.node_preview ? ( data.node_preview.bbis_layers ? ( data.node_preview.bbis_layers.length + ' layers' ) : 'yes' ) : undefined,
						keys: Object.keys( data || {} )
					} );
				} );
				var cb = 'function' === typeof callback ? function ( response ) {
					var ctx = this;
					var args = arguments;
					safe( function () {
						var parsed = parse( response );
						api.log( 'ajax', '<- #' + id + ' ' + action + ' ' + ( Date.now() - started ) + 'ms', parsed && ( parsed.html || parsed.js ) ? describeLayoutData( parsed ) : ( 'string' === typeof response ? response.length + ' chars' : response ) );
					} );
					try {
						return callback.apply( ctx, args );
					} catch ( e ) {
						api.error( 'error', 'callback of #' + id + ' ' + action + ' threw', e );
						throw e;
					}
				} : callback;
				return orig.call( this, data, cb );
			};
		} );

		var lastHook = '';
		var lastHookAt = 0;
		var repeats = 0;
		wrap( FLB, 'triggerHook', function ( orig ) {
			return function ( hook, args ) {
				safe( function () {
					var now = Date.now();
					if ( hook === lastHook && now - lastHookAt < 300 ) {
						repeats++;
					} else {
						if ( repeats ) {
							api.log( 'hook', '  (' + lastHook + ' x' + repeats + ' more)' );
						}
						repeats = 0;
						api.log( 'hook', hook, args );
					}
					lastHook = hook;
					lastHookAt = now;
				} );
				return orig.apply( this, arguments );
			};
		} );

		var queueState = function () {
			return {
				busy: !! FLB._layout,
				busyNode: FLB._layout && FLB._layout._data ? FLB._layout._data.nodeId : null,
				queued: FLB._layoutQueue ? FLB._layoutQueue.length : null
			};
		};
		trace( FLB, '_renderLayout', 'render', 'FLBuilder.', function ( args ) {
			var state = queueState();
			state.data = describeLayoutData( args[ 0 ] );
			if ( state.busy ) {
				api.warn( 'render', 'render requested while another render is busy: it is QUEUED', state );
			}
			return state;
		}, queueState );
		trace( FLB, '_renderLayoutComplete', 'render', 'FLBuilder.', queueState, queueState );
		trace( FLB, '_updateNode', 'render', 'FLBuilder.', function ( args ) {
			return { node: args[ 0 ] };
		} );
		trace( FLB, '_updateLayout', 'render', 'FLBuilder.' );
		[ '_saveSettings', '_saveSettingsComplete', '_showModuleSettings', '_closeNestedSettings', '_lightboxClosed' ].forEach( function ( name ) {
			trace( FLB, name, 'render', 'FLBuilder.' );
		} );

		// Warn when a render never finishes: every later render then waits
		// in the queue forever.
		var busySince = 0;
		var warned = false;
		setInterval( function () {
			safe( function () {
				if ( FLB._layout ) {
					busySince = busySince || Date.now();
					if ( ! warned && Date.now() - busySince > 5000 ) {
						warned = true;
						api.error( 'render', 'a layout render has been busy for over 5s; later renders are stuck behind it', queueState() );
					}
				} else {
					if ( warned ) {
						api.log( 'render', 'the stuck render finished after ' + ( ( Date.now() - busySince ) / 1000 ).toFixed( 1 ) + 's' );
					}
					busySince = 0;
					warned = false;
				}
			} );
		}, 500 );

		return true;
	};

	var instrumentLayoutRenderer = function () {
		var Orig = window.FLBuilderAJAXLayout;
		if ( ! Orig || Orig.__bbis ) {
			return !! Orig;
		}

		var Wrapped = function ( data, callback ) {
			var self = this;
			this.__bbisId = ++layoutSeq;
			safe( function () {
				api.log( 'render', 'layout #' + self.__bbisId + ' created', describeLayoutData( data ) );
			} );
			return Orig.call( this, data, callback );
		};
		Wrapped.__bbis = true;
		Wrapped.prototype = Orig.prototype;
		window.FLBuilderAJAXLayout = Wrapped;

		var P = Orig.prototype;
		var label = function () {
			return 'layout #' + ( this.__bbisId || '?' ) + '.';
		};
		var steps = [ '_init', '_loadNewCSSFallbackComplete', '_addNewCSS', '_finish', '_cleanNewHTML', '_cleanNewAssets', '_addNewScriptsStyles', '_addNewJS', '_complete' ];
		steps.forEach( function ( name ) {
			wrap( P, name, function ( orig ) {
				return function () {
					var self = this;
					var started = Date.now();
					safe( function () {
						api.log( 'render', '> ' + label.call( self ) + name );
					} );
					try {
						return orig.apply( this, arguments );
					} catch ( e ) {
						api.error( 'error', label.call( self ) + name + ' threw', e );
						throw e;
					} finally {
						safe( function () {
							api.log( 'render', '< ' + label.call( self ) + name + ' ' + ( Date.now() - started ) + 'ms' );
						} );
					}
				};
			} );
		} );

		wrap( P, '_removeOldContentAndAssets', function ( orig ) {
			return function () {
				var self = this;
				safe( function () {
					api.log( 'render', '> ' + label.call( self ) + '_removeOldContentAndAssets: emptying ' + ( self._content ? self._content.length : 0 ) + ' element(s)', {
						content: self._content ? self._content.map( function () {
							return this.className;
						} ).get() : null
					} );
				} );
				return orig.apply( this, arguments );
			};
		} );

		wrap( P, '_addNewHTML', function ( orig ) {
			return function () {
				var self = this;
				var doc = this._body && this._body[ 0 ] ? this._body[ 0 ].ownerDocument : document;
				var id = this._data && this._data.nodeId;
				var before = nodeCount( doc, id );
				safe( function () {
					api.log( 'render', '> ' + label.call( self ) + '_addNewHTML node ' + id + ' (on page before: ' + before + ')', {
						partial: self._data.partial,
						hasParent: !! self._data.nodeParent,
						contentInDom: self._content ? self._content.map( function () {
							return doc.contains( this );
						} ).get() : null,
						htmlModules: modulesIn( self._data.html )
					} );
				} );
				try {
					return orig.apply( this, arguments );
				} catch ( e ) {
					api.error( 'error', label.call( self ) + '_addNewHTML threw', e );
					throw e;
				} finally {
					safe( function () {
						var now = nodeCount( doc, id );
						if ( id && 0 === now ) {
							api.error( 'render', label.call( self ) + '_addNewHTML: node ' + id + ' is GONE after inserting the new HTML', describeLayoutData( self._data ) );
						} else if ( id && now > 1 ) {
							api.error( 'render', label.call( self ) + '_addNewHTML: node ' + id + ' is on the page ' + now + ' TIMES', describeLayoutData( self._data ) );
						} else {
							api.log( 'render', '< ' + label.call( self ) + '_addNewHTML node ' + id + ' (on page after: ' + now + ')' );
						}
					} );
				}
			};
		} );

		return true;
	};

	var instrumentPreview = function () {
		var Preview = window.FLBuilderPreview;
		if ( ! Preview || ! Preview.prototype || Preview.prototype.__bbis ) {
			return !! Preview;
		}
		Preview.prototype.__bbis = true;
		var P = Preview.prototype;
		var nodeOf = function () {
			return { node: this.nodeId, type: this.type, xhrInFlight: !! this._xhr };
		};
		[ 'preview', 'delayPreview', '_renderPreview', '_renderPreviewComplete', 'revert', 'cancel', 'clear' ].forEach( function ( name ) {
			trace( P, name, 'render', 'preview.', function () {
				return nodeOf.call( this );
			} );
		} );
		wrap( P, '_cancelPreview', function ( orig ) {
			return function () {
				if ( this._xhr ) {
					api.warn( 'render', 'preview._cancelPreview: ABORTING the preview request in flight for node ' + this.nodeId );
				}
				return orig.apply( this, arguments );
			};
		} );
		return true;
	};

	/* ------------------------------------------------------------------ */
	/* The layout DOM                                                      */
	/* ------------------------------------------------------------------ */

	var watchLayout = function () {
		var doc = document;
		if ( doc.__bbisWatched || ! doc.querySelector( '.fl-builder-content' ) ) {
			return !! doc.__bbisWatched;
		}
		doc.__bbisWatched = true;

		var known = {};
		var describe = function ( el ) {
			return ( el.getAttribute( 'data-type' ) || '?' ) + ':' + el.getAttribute( 'data-node' );
		};
		var modulesWithin = function ( el ) {
			var list = [];
			if ( 1 !== el.nodeType ) {
				return list;
			}
			if ( el.classList.contains( 'fl-module' ) && el.getAttribute( 'data-node' ) ) {
				list.push( el );
			}
			el.querySelectorAll( '.fl-module[data-node]' ).forEach( function ( m ) {
				list.push( m );
			} );
			return list;
		};
		var stillConfigured = function ( id ) {
			try {
				var cfg = window.top.FLBuilderSettingsConfig || window.FLBuilderSettingsConfig;
				return cfg && cfg.nodes ? !! cfg.nodes[ id ] : 'unknown';
			} catch ( e ) {
				return 'unknown';
			}
		};

		doc.querySelectorAll( '.fl-module[data-node]' ).forEach( function ( m ) {
			known[ m.getAttribute( 'data-node' ) ] = describe( m );
		} );
		api.log( 'dom', 'watching ' + Object.keys( known ).length + ' modules', Object.keys( known ).map( function ( id ) {
			return known[ id ];
		} ) );

		new MutationObserver( function ( records ) {
			safe( function () {
				var removed = [];
				var added = [];
				records.forEach( function ( r ) {
					r.removedNodes.forEach( function ( n ) {
						modulesWithin( n ).forEach( function ( m ) {
							removed.push( describe( m ) );
						} );
					} );
					r.addedNodes.forEach( function ( n ) {
						modulesWithin( n ).forEach( function ( m ) {
							added.push( describe( m ) );
							known[ m.getAttribute( 'data-node' ) ] = describe( m );
						} );
					} );
				} );
				if ( ! removed.length && ! added.length ) {
					return;
				}
				api.log( 'dom', 'modules ' + ( removed.length ? '-[' + removed.join( ', ' ) + '] ' : '' ) + ( added.length ? '+[' + added.join( ', ' ) + ']' : '' ) );

				Object.keys( known ).forEach( function ( id ) {
					var count = nodeCount( doc, id );
					if ( count > 1 ) {
						api.error( 'dom', 'module ' + known[ id ] + ' is on the page ' + count + ' TIMES', api.state() );
					} else if ( 0 === count ) {
						var configured = stillConfigured( id );
						if ( false === configured ) {
							api.log( 'dom', 'module ' + known[ id ] + ' removed (deleted from the layout)' );
							delete known[ id ];
							return;
						}
						// Renders empty a node and fill it again in one go, so a
						// module missing now may be back in a moment. Check again.
						setTimeout( function () {
							if ( 0 === nodeCount( doc, id ) && false !== stillConfigured( id ) ) {
								api.error( 'dom', 'module ' + known[ id ] + ' VANISHED from the layout but still exists in the builder data. Last lines: BBISDebug.dump()', api.state() );
							}
						}, 1500 );
					}
				} );
			} );
		} ).observe( doc.body, { childList: true, subtree: true } );
		return true;
	};

	/* ------------------------------------------------------------------ */
	/* Start                                                               */
	/* ------------------------------------------------------------------ */

	api.log( 'bbis', 'debug logging on in the ' + where + ' window' );
	watchJQuery();

	var done = { builder: false, renderer: false, preview: false, dom: false };
	var tries = 0;
	var timer = setInterval( function () {
		tries++;
		safe( function () {
			watchJQuery();
			if ( ! done.builder && instrumentBuilder() ) {
				done.builder = true;
				api.log( 'bbis', 'FLBuilder instrumented in the ' + where + ' window' );
			}
			if ( ! done.renderer && instrumentLayoutRenderer() ) {
				done.renderer = true;
				api.log( 'bbis', 'FLBuilderAJAXLayout instrumented in the ' + where + ' window' );
			}
			if ( ! done.preview && instrumentPreview() ) {
				done.preview = true;
				api.log( 'bbis', 'FLBuilderPreview instrumented in the ' + where + ' window' );
			}
			if ( ! done.dom && watchLayout() ) {
				done.dom = true;
			}
		} );
		if ( ( done.builder && done.renderer && done.preview && ( done.dom || 'top' === where ) ) || tries > 600 ) {
			clearInterval( timer );
			api.log( 'bbis', 'instrumentation in the ' + where + ' window finished', done );
		}
	}, 50 );
}() );
