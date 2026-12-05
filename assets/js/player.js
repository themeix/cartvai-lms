/**
 * CartVai LMS video player.
 *
 * YouTube: privacy-enhanced embed driven by the IFrame API with our own control
 * bar. A transparent shield sits over the iframe so YouTube's hover chrome
 * (title bar, share, "watch on YouTube") is never triggered, and a poster
 * overlay covers the "more videos" panel when paused or ended. YouTube's
 * terms require that its player is not altered to hide attribution entirely,
 * so the small watermark YouTube itself renders may still appear briefly.
 *
 * HTML5 / Vimeo: native controls with progress tracking.
 *
 * @package CartVai_LMS
 */
( function () {
	'use strict';

	var L = window.cvlmsPlayer || {};
	var F = window.cvlmsFront || {};
	var threshold = parseInt( L.threshold, 10 ) || 0;
	var ytQueue = [];
	var ytLoading = false;

	function el( tag, cls, attrs ) {
		var n = document.createElement( tag );
		if ( cls ) {
			n.className = cls;
		}
		Object.keys( attrs || {} ).forEach( function ( k ) {
			n.setAttribute( k, attrs[ k ] );
		} );
		return n;
	}

	function icon( name ) {
		var p = {
			play: '<path d="M8 5v14l11-7z" fill="currentColor"/>',
			pause: '<path d="M7 5h4v14H7zM13 5h4v14h-4z" fill="currentColor"/>',
			replay: '<path d="M3 12a9 9 0 1 0 3-6.7L3 8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M3 3v5h5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>',
			vol: '<path d="M4 9v6h4l5 4V5L8 9H4z" fill="currentColor"/><path d="M16 8.5a5 5 0 0 1 0 7M18.5 6a8.5 8.5 0 0 1 0 12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>',
			mute: '<path d="M4 9v6h4l5 4V5L8 9H4z" fill="currentColor"/><path d="M17 9l5 6M22 9l-5 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>',
			full: '<path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>',
			back: '<path d="M11 7l-5 5 5 5M18 7l-5 5 5 5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>',
			fwd: '<path d="M13 7l5 5-5 5M6 7l5 5-5 5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>'
		};
		return '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false">' + ( p[ name ] || '' ) + '</svg>';
	}

	function fmt( s ) {
		s = Math.max( 0, Math.floor( s || 0 ) );
		var h = Math.floor( s / 3600 );
		var m = Math.floor( ( s % 3600 ) / 60 );
		var sec = s % 60;
		var mm = h ? String( m ).padStart( 2, '0' ) : String( m );
		return ( h ? h + ':' : '' ) + mm + ':' + String( sec ).padStart( 2, '0' );
	}

	/* ---------------------------------------------------- progress tracking */

	function Tracker( root ) {
		this.itemId = parseInt( root.getAttribute( 'data-item-id' ), 10 ) || 0;
		this.sent = false;
		this.maxPct = 0;
	}
	Tracker.prototype.update = function ( current, duration ) {
		if ( ! this.itemId || this.sent || ! threshold || ! duration || ! F.nonce ) {
			return;
		}
		var pct = Math.floor( ( current / duration ) * 100 );
		if ( pct > this.maxPct ) {
			this.maxPct = pct;
		}
		if ( this.maxPct >= threshold ) {
			this.sent = true;
			var body = new URLSearchParams();
			body.append( 'action', 'cvlms_video_progress' );
			body.append( 'nonce', F.nonce );
			body.append( 'item_id', String( this.itemId ) );
			body.append( 'percent', String( this.maxPct ) );
			var id = this.itemId;
			fetch( F.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
				.then( function ( r ) {
					return r.json();
				} )
				.then( function ( res ) {
					if ( res && res.success && res.data && res.data.completed ) {
						document.dispatchEvent( new CustomEvent( 'cvlms:item-completed', { detail: { itemId: id, progress: res.data.progress } } ) );
					}
				} )
				.catch( function () {} );
		}
	};

	/* --------------------------------------------------------------- YouTube */

	function loadYT( cb ) {
		if ( window.YT && window.YT.Player ) {
			cb();
			return;
		}
		ytQueue.push( cb );
		if ( ytLoading ) {
			return;
		}
		ytLoading = true;
		var prev = window.onYouTubeIframeAPIReady;
		window.onYouTubeIframeAPIReady = function () {
			if ( typeof prev === 'function' ) {
				prev();
			}
			ytQueue.splice( 0 ).forEach( function ( fn ) {
				fn();
			} );
		};
		var s = document.createElement( 'script' );
		s.src = 'https://www.youtube.com/iframe_api';
		s.async = true;
		document.head.appendChild( s );
	}

	function YouTubePlayer( root ) {
		this.root = root;
		this.videoId = root.getAttribute( 'data-video-id' );
		this.custom = root.getAttribute( 'data-custom' ) === '1';
		this.speed = root.getAttribute( 'data-speed' ) === '1';
		this.poster = root.getAttribute( 'data-poster' );
		this.ratio = root.querySelector( '.cvlms-player__ratio' );
		this.tracker = new Tracker( root );
		this.timer = null;
		this.started = false;
		var self = this;
		var facade = root.querySelector( '.cvlms-player__facade' );
		if ( facade ) {
			facade.addEventListener( 'click', function () {
				self.boot();
			} );
		}
	}

	YouTubePlayer.prototype.boot = function () {
		var self = this;
		this.root.classList.add( 'is-loading' );
		this.ratio.innerHTML = '';
		var mount = el( 'div', 'cvlms-player__mount' );
		this.ratio.appendChild( mount );

		if ( this.custom ) {
			this.shield = el( 'div', 'cvlms-player__shield', { 'aria-hidden': 'true' } );
			this.cover = el( 'button', 'cvlms-player__cover', { type: 'button', 'aria-label': L.play || 'Play' } );
			this.cover.innerHTML = ( this.poster ? '<img src="' + encodeURI( this.poster ) + '" alt="" />' : '' ) + '<span class="cvlms-player__bigplay">' + icon( 'play' ) + '</span>';
			this.ratio.appendChild( this.shield );
			this.ratio.appendChild( this.cover );
			this.buildControls();
			this.shield.addEventListener( 'click', function () {
				self.toggle();
			} );
			this.shield.addEventListener( 'dblclick', function () {
				self.fullscreen();
			} );
			this.cover.addEventListener( 'click', function () {
				self.play();
			} );
			this.root.setAttribute( 'tabindex', '0' );
			this.root.addEventListener( 'keydown', function ( e ) {
				self.keys( e );
			} );
			this.root.addEventListener( 'contextmenu', function ( e ) {
				e.preventDefault();
			} );
		}

		loadYT( function () {
			self.player = new window.YT.Player( mount, {
				host: 'https://www.youtube-nocookie.com',
				videoId: self.videoId,
				playerVars: {
					autoplay: 1,
					controls: self.custom ? 0 : 1,
					disablekb: self.custom ? 1 : 0,
					fs: self.custom ? 0 : 1,
					rel: 0,
					iv_load_policy: 3,
					playsinline: 1,
					cc_load_policy: 0,
					origin: window.location.origin
				},
				events: {
					onReady: function () {
						self.root.classList.remove( 'is-loading' );
						self.root.classList.add( 'is-ready' );
						self.play();
					},
					onStateChange: function ( e ) {
						self.state( e.data );
					}
				}
			} );
		} );
	};

	YouTubePlayer.prototype.buildControls = function () {
		var self = this;
		var bar = el( 'div', 'cvlms-player__controls' );
		bar.innerHTML =
			'<button type="button" class="cvlms-pc-btn" data-a="toggle" aria-label="' + ( L.play || 'Play' ) + '">' + icon( 'play' ) + '</button>' +
			'<button type="button" class="cvlms-pc-btn cvlms-pc-hide-sm" data-a="back" aria-label="' + ( L.back10 || '' ) + '">' + icon( 'back' ) + '</button>' +
			'<button type="button" class="cvlms-pc-btn cvlms-pc-hide-sm" data-a="fwd" aria-label="' + ( L.fwd10 || '' ) + '">' + icon( 'fwd' ) + '</button>' +
			'<span class="cvlms-pc-time"><span data-t="cur">0:00</span> / <span data-t="dur">0:00</span></span>' +
			'<input type="range" class="cvlms-pc-seek" min="0" max="1000" step="1" value="0" aria-label="' + ( L.seek || 'Seek' ) + '" />' +
			'<button type="button" class="cvlms-pc-btn" data-a="mute" aria-label="' + ( L.mute || 'Mute' ) + '">' + icon( 'vol' ) + '</button>' +
			'<input type="range" class="cvlms-pc-vol cvlms-pc-hide-sm" min="0" max="100" step="1" value="100" aria-label="' + ( L.volume || 'Volume' ) + '" />' +
			( this.speed ? '<select class="cvlms-pc-speed" aria-label="' + ( L.speed || 'Speed' ) + '"><option value="0.5">0.5×</option><option value="0.75">0.75×</option><option value="1" selected>1×</option><option value="1.25">1.25×</option><option value="1.5">1.5×</option><option value="1.75">1.75×</option><option value="2">2×</option></select>' : '' ) +
			'<button type="button" class="cvlms-pc-btn" data-a="full" aria-label="' + ( L.fullscreen || 'Fullscreen' ) + '">' + icon( 'full' ) + '</button>';
		this.root.appendChild( bar );
		this.bar = bar;
		this.btnToggle = bar.querySelector( '[data-a="toggle"]' );
		this.btnMute = bar.querySelector( '[data-a="mute"]' );
		this.seek = bar.querySelector( '.cvlms-pc-seek' );
		this.vol = bar.querySelector( '.cvlms-pc-vol' );
		this.tCur = bar.querySelector( '[data-t="cur"]' );
		this.tDur = bar.querySelector( '[data-t="dur"]' );
		this.seeking = false;

		bar.addEventListener( 'click', function ( e ) {
			var b = e.target.closest( '[data-a]' );
			if ( ! b ) {
				return;
			}
			var a = b.getAttribute( 'data-a' );
			if ( a === 'toggle' ) {
				self.toggle();
			} else if ( a === 'back' ) {
				self.skip( -10 );
			} else if ( a === 'fwd' ) {
				self.skip( 10 );
			} else if ( a === 'mute' ) {
				self.toggleMute();
			} else if ( a === 'full' ) {
				self.fullscreen();
			}
		} );
		this.seek.addEventListener( 'input', function () {
			self.seeking = true;
			var d = self.duration();
			self.tCur.textContent = fmt( ( self.seek.value / 1000 ) * d );
		} );
		this.seek.addEventListener( 'change', function () {
			var d = self.duration();
			if ( self.player && d ) {
				self.player.seekTo( ( self.seek.value / 1000 ) * d, true );
			}
			self.seeking = false;
		} );
		if ( this.vol ) {
			this.vol.addEventListener( 'input', function () {
				if ( ! self.player ) {
					return;
				}
				self.player.setVolume( parseInt( self.vol.value, 10 ) );
				if ( parseInt( self.vol.value, 10 ) > 0 && self.player.isMuted() ) {
					self.player.unMute();
				}
				self.syncMute();
			} );
		}
		var speed = bar.querySelector( '.cvlms-pc-speed' );
		if ( speed ) {
			speed.addEventListener( 'change', function () {
				if ( self.player ) {
					self.player.setPlaybackRate( parseFloat( speed.value ) );
				}
			} );
		}
		document.addEventListener( 'fullscreenchange', function () {
			self.root.classList.toggle( 'is-fullscreen', document.fullscreenElement === self.root );
		} );
	};

	YouTubePlayer.prototype.duration = function () {
		return this.player && this.player.getDuration ? this.player.getDuration() || 0 : 0;
	};
	YouTubePlayer.prototype.play = function () {
		if ( this.player && this.player.playVideo ) {
			this.player.playVideo();
		}
	};
	YouTubePlayer.prototype.toggle = function () {
		if ( ! this.player || ! this.player.getPlayerState ) {
			return;
		}
		if ( this.player.getPlayerState() === 1 ) {
			this.player.pauseVideo();
		} else {
			this.player.playVideo();
		}
	};
	YouTubePlayer.prototype.skip = function ( sec ) {
		if ( ! this.player ) {
			return;
		}
		var t = Math.max( 0, Math.min( this.duration(), this.player.getCurrentTime() + sec ) );
		this.player.seekTo( t, true );
	};
	YouTubePlayer.prototype.toggleMute = function () {
		if ( ! this.player ) {
			return;
		}
		if ( this.player.isMuted() ) {
			this.player.unMute();
		} else {
			this.player.mute();
		}
		var self = this;
		setTimeout( function () {
			self.syncMute();
		}, 50 );
	};
	YouTubePlayer.prototype.syncMute = function () {
		if ( ! this.btnMute || ! this.player ) {
			return;
		}
		var m = this.player.isMuted();
		this.btnMute.innerHTML = icon( m ? 'mute' : 'vol' );
		this.btnMute.setAttribute( 'aria-label', m ? L.unmute || 'Unmute' : L.mute || 'Mute' );
	};
	YouTubePlayer.prototype.fullscreen = function () {
		var r = this.root;
		if ( document.fullscreenElement ) {
			document.exitFullscreen();
		} else if ( r.requestFullscreen ) {
			r.requestFullscreen().catch( function () {} );
		} else if ( r.webkitRequestFullscreen ) {
			r.webkitRequestFullscreen();
		}
	};
	YouTubePlayer.prototype.keys = function ( e ) {
		if ( e.target.closest( 'input, select' ) ) {
			return;
		}
		var k = e.key.toLowerCase();
		if ( k === ' ' || k === 'k' ) {
			e.preventDefault();
			this.toggle();
		} else if ( k === 'arrowleft' || k === 'j' ) {
			e.preventDefault();
			this.skip( k === 'j' ? -10 : -5 );
		} else if ( k === 'arrowright' || k === 'l' ) {
			e.preventDefault();
			this.skip( k === 'l' ? 10 : 5 );
		} else if ( k === 'm' ) {
			this.toggleMute();
		} else if ( k === 'f' ) {
			this.fullscreen();
		}
	};
	YouTubePlayer.prototype.state = function ( s ) {
		var self = this;
		var playing = s === 1;
		this.root.classList.toggle( 'is-playing', playing );
		this.root.classList.toggle( 'is-paused', s === 2 );
		this.root.classList.toggle( 'is-ended', s === 0 );
		if ( playing ) {
			this.started = true;
		}
		if ( this.btnToggle ) {
			this.btnToggle.innerHTML = icon( playing ? 'pause' : s === 0 ? 'replay' : 'play' );
			this.btnToggle.setAttribute( 'aria-label', playing ? L.pause || 'Pause' : s === 0 ? L.replay || 'Replay' : L.play || 'Play' );
		}
		if ( this.cover ) {
			// Cover the iframe whenever it is not playing (hides "more videos").
			this.cover.hidden = playing || s === 3;
			var big = this.cover.querySelector( '.cvlms-player__bigplay' );
			if ( big ) {
				big.innerHTML = icon( s === 0 ? 'replay' : 'play' );
			}
			this.cover.classList.toggle( 'is-dim', this.started && s !== 0 );
		}
		clearInterval( this.timer );
		if ( playing ) {
			this.timer = setInterval( function () {
				self.tick();
			}, 500 );
		}
		this.tick();
		if ( s === 0 ) {
			this.tracker.update( 1, 1 );
		}
	};
	YouTubePlayer.prototype.tick = function () {
		if ( ! this.player || ! this.player.getCurrentTime ) {
			return;
		}
		var cur = this.player.getCurrentTime() || 0;
		var d = this.duration();
		this.tracker.update( cur, d );
		if ( ! this.bar ) {
			return;
		}
		if ( ! this.seeking ) {
			this.seek.value = d ? Math.round( ( cur / d ) * 1000 ) : 0;
			this.tCur.textContent = fmt( cur );
		}
		this.seek.style.setProperty( '--cvlms-seek', ( d ? ( cur / d ) * 100 : 0 ) + '%' );
		this.tDur.textContent = fmt( d );
		this.syncMute();
	};

	/* ----------------------------------------------------- HTML5 and Vimeo */

	function initHtml5( root ) {
		var v = root.querySelector( 'video' );
		if ( ! v ) {
			return;
		}
		var t = new Tracker( root );
		v.addEventListener( 'timeupdate', function () {
			t.update( v.currentTime, v.duration );
		} );
		v.addEventListener( 'ended', function () {
			t.update( 1, 1 );
		} );
		if ( v.hasAttribute( 'controlslist' ) ) {
			v.addEventListener( 'contextmenu', function ( e ) {
				e.preventDefault();
			} );
		}
	}

	function initVimeo( root ) {
		var frame = root.querySelector( 'iframe' );
		var t = new Tracker( root );
		if ( ! frame ) {
			return;
		}
		window.addEventListener( 'message', function ( e ) {
			if ( e.source !== frame.contentWindow || ! /vimeo\.com$/.test( new URL( e.origin ).hostname ) ) {
				return;
			}
			var d;
			try {
				d = typeof e.data === 'string' ? JSON.parse( e.data ) : e.data;
			} catch ( err ) {
				return;
			}
			if ( d && d.event === 'ready' ) {
				[ 'timeupdate', 'ended' ].forEach( function ( ev ) {
					frame.contentWindow.postMessage( JSON.stringify( { method: 'addEventListener', value: ev } ), e.origin );
				} );
			} else if ( d && d.event === 'timeupdate' && d.data ) {
				t.update( d.data.seconds, d.data.duration );
			} else if ( d && d.event === 'ended' ) {
				t.update( 1, 1 );
			}
		} );
	}

	function init( scope ) {
		( scope || document ).querySelectorAll( '.cvlms-player:not([data-ready])' ).forEach( function ( root ) {
			root.setAttribute( 'data-ready', '1' );
			var p = root.getAttribute( 'data-provider' );
			if ( p === 'youtube' ) {
				root.cvlmsPlayer = new YouTubePlayer( root );
			} else if ( p === 'vimeo' ) {
				initVimeo( root );
			} else {
				initHtml5( root );
			}
		} );
	}

	window.cvlmsInitPlayers = init;
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			init();
		} );
	} else {
		init();
	}
}() );
