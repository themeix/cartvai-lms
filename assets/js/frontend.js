/**
 * CartVai LMS front-end interactions.
 *
 * @package CartVai_LMS
 */
( function () {
	'use strict';

	var C = window.cvlmsFront || {};
	var T = C.i18n || {};

	/* ---------------------------------------------------------------- utils */

	function post( action, data ) {
		var body = new FormData();
		body.append( 'action', action );
		body.append( 'nonce', C.nonce || '' );
		Object.keys( data || {} ).forEach( function ( k ) {
			var v = data[ k ];
			if ( v && typeof v === 'object' && ! ( v instanceof Blob ) ) {
				Object.keys( v ).forEach( function ( sub ) {
					var sv = v[ sub ];
					if ( Array.isArray( sv ) ) {
						sv.forEach( function ( x ) {
							body.append( k + '[' + sub + '][]', x );
						} );
					} else {
						body.append( k + '[' + sub + ']', sv );
					}
				} );
			} else {
				body.append( k, v );
			}
		} );
		return fetch( C.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) {
				return r.json().catch( function () {
					return { success: false, data: { message: T.error } };
				} );
			} )
			.then( function ( res ) {
				if ( ! res || ! res.success ) {
					var msg = res && res.data && res.data.message ? res.data.message : T.error;
					throw new Error( msg );
				}
				return res.data;
			} );
	}

	function h( tag, cls, text ) {
		var n = document.createElement( tag );
		if ( cls ) {
			n.className = cls;
		}
		if ( text !== undefined && text !== null ) {
			n.textContent = String( text );
		}
		return n;
	}

	function toast( msg, type ) {
		var wrap = document.querySelector( '.cvlms-toasts' );
		if ( ! wrap ) {
			wrap = h( 'div', 'cvlms-toasts' );
			wrap.setAttribute( 'role', 'status' );
			wrap.setAttribute( 'aria-live', 'polite' );
			document.body.appendChild( wrap );
		}
		var t = h( 'div', 'cvlms-toast is-' + ( type || 'success' ), msg );
		wrap.appendChild( t );
		setTimeout( function () {
			t.classList.add( 'is-out' );
			setTimeout( function () {
				t.remove();
			}, 300 );
		}, 3500 );
	}

	function busy( btn, on ) {
		if ( ! btn ) {
			return;
		}
		btn.disabled = !! on;
		btn.classList.toggle( 'is-busy', !! on );
	}

	function fmtClock( s ) {
		s = Math.max( 0, Math.floor( s ) );
		var m = Math.floor( s / 60 );
		return String( m ).padStart( 2, '0' ) + ':' + String( s % 60 ).padStart( 2, '0' );
	}

	/* ---------------------------------------------------------------- modal */

	function modal( title ) {
		var overlay = h( 'div', 'cvlms-modal' );
		overlay.setAttribute( 'role', 'dialog' );
		overlay.setAttribute( 'aria-modal', 'true' );
		var card = h( 'div', 'cvlms-modal-card' );
		var head = h( 'div', 'cvlms-modal-head' );
		var ttl = h( 'h3', '', title );
		ttl.id = 'cvlms-modal-title-' + Date.now();
		overlay.setAttribute( 'aria-labelledby', ttl.id );
		var x = h( 'button', 'cvlms-modal-close', '×' );
		x.type = 'button';
		x.setAttribute( 'aria-label', T.close || 'Close' );
		var body = h( 'div', 'cvlms-modal-body' );
		head.appendChild( ttl );
		head.appendChild( x );
		card.appendChild( head );
		card.appendChild( body );
		overlay.appendChild( card );
		document.body.appendChild( overlay );
		document.body.classList.add( 'cvlms-modal-open' );
		var prev = document.activeElement;
		function close() {
			overlay.remove();
			document.body.classList.remove( 'cvlms-modal-open' );
			document.removeEventListener( 'keydown', esc );
			if ( prev && prev.focus ) {
				prev.focus();
			}
		}
		function esc( e ) {
			if ( e.key === 'Escape' ) {
				close();
			}
		}
		x.addEventListener( 'click', close );
		overlay.addEventListener( 'click', function ( e ) {
			if ( e.target === overlay ) {
				close();
			}
		} );
		document.addEventListener( 'keydown', esc );
		x.focus();
		return { body: body, close: close };
	}

	/* ---------------------------------------------------------- course tabs */

	function initTabs() {
		document.querySelectorAll( '.cvlms-course-tabs' ).forEach( function ( list ) {
			var tabs = Array.prototype.slice.call( list.querySelectorAll( '[role="tab"]' ) );
			function select( tab ) {
				tabs.forEach( function ( t ) {
					var on = t === tab;
					t.classList.toggle( 'is-active', on );
					t.setAttribute( 'aria-selected', on ? 'true' : 'false' );
					t.tabIndex = on ? 0 : -1;
					var panel = document.getElementById( t.getAttribute( 'aria-controls' ) );
					if ( panel ) {
						panel.hidden = ! on;
					}
				} );
			}
			tabs.forEach( function ( t, i ) {
				t.addEventListener( 'click', function () {
					select( t );
				} );
				t.addEventListener( 'keydown', function ( e ) {
					var n = null;
					if ( e.key === 'ArrowRight' ) {
						n = tabs[ ( i + 1 ) % tabs.length ];
					} else if ( e.key === 'ArrowLeft' ) {
						n = tabs[ ( i - 1 + tabs.length ) % tabs.length ];
					}
					if ( n ) {
						e.preventDefault();
						select( n );
						n.focus();
					}
				} );
			} );
			if ( window.location.hash ) {
				var target = list.querySelector( '[aria-controls="cvlms-panel-' + window.location.hash.slice( 1 ) + '"]' );
				if ( target ) {
					select( target );
				}
			}
		} );
	}

	/* -------------------------------------------------------------- sidebar */

	function initSidebar() {
		var sb = document.getElementById( 'cvlms-sidebar' );
		if ( ! sb ) {
			return;
		}
		var backdrop = document.querySelector( '.cvlms-sidebar-backdrop' );
		function set( open ) {
			sb.classList.toggle( 'is-open', open );
			if ( backdrop ) {
				backdrop.hidden = ! open;
			}
			document.body.classList.toggle( 'cvlms-sidebar-open', open );
		}
		document.addEventListener( 'click', function ( e ) {
			if ( e.target.closest( '[data-cvlms-sidebar-open]' ) ) {
				set( true );
			} else if ( e.target.closest( '[data-cvlms-sidebar-close]' ) ) {
				set( false );
			}
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Escape' ) {
				set( false );
			}
		} );
		var active = sb.querySelector( '.is-active' );
		if ( active && active.scrollIntoView ) {
			active.scrollIntoView( { block: 'center' } );
		}
	}

	function updateProgress( progress ) {
		if ( ! progress ) {
			return;
		}
		document.querySelectorAll( '[data-cvlms-progress] .cvlms-progress' ).forEach( function ( bar ) {
			bar.setAttribute( 'aria-valuenow', progress.percent );
			var span = bar.querySelector( 'span' );
			if ( span ) {
				span.style.width = progress.percent + '%';
			}
			var label = bar.parentNode.querySelector( '.cvlms-progress-label' );
			if ( label ) {
				label.textContent = label.textContent.replace( /\d+%/, progress.percent + '%' );
			}
		} );
	}

	function markItemDone( itemId, done ) {
		var li = document.querySelector( '.cvlms-topic-item[data-item-id="' + itemId + '"]' );
		if ( li ) {
			li.classList.toggle( 'is-done', done );
		}
	}

	/* ------------------------------------------------------ mark complete */

	function setCompleteBtn( btn, done ) {
		btn.classList.toggle( 'is-done', done );
		btn.setAttribute( 'aria-pressed', done ? 'true' : 'false' );
		var label = btn.querySelector( 'span' );
		if ( label ) {
			label.textContent = done ? T.completed : T.markComplete;
		}
	}

	function initComplete() {
		document.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest( '[data-cvlms-complete]' );
			if ( ! btn ) {
				return;
			}
			var id = btn.getAttribute( 'data-cvlms-complete' );
			var undo = btn.classList.contains( 'is-done' );
			busy( btn, true );
			post( 'cvlms_mark_complete', { item_id: id, undo: undo ? 1 : 0 } )
				.then( function ( d ) {
					setCompleteBtn( btn, d.completed );
					markItemDone( id, d.completed );
					updateProgress( d.progress );
					if ( d.completed && d.cert_url && d.progress && d.progress.percent >= 100 ) {
						toast( T.certificate );
					}
				} )
				.catch( function ( err ) {
					toast( err.message, 'error' );
				} )
				.finally( function () {
					busy( btn, false );
				} );
		} );

		document.addEventListener( 'cvlms:item-completed', function ( e ) {
			var d = e.detail || {};
			var btn = document.querySelector( '[data-cvlms-complete="' + d.itemId + '"]' );
			if ( btn ) {
				setCompleteBtn( btn, true );
			}
			markItemDone( d.itemId, true );
			updateProgress( d.progress );
			toast( T.completed );
		} );
	}

	/* ------------------------------------------------------------------ quiz */

	function initQuiz() {
		var root = document.querySelector( '.cvlms-quiz' );
		if ( ! root ) {
			return;
		}
		var quizId = root.getAttribute( 'data-quiz-id' );
		var intro = root.querySelector( '[data-cvlms-quiz-intro]' );
		var form = root.querySelector( '[data-cvlms-quiz-form]' );
		var list = root.querySelector( '[data-cvlms-quiz-questions]' );
		var result = root.querySelector( '[data-cvlms-quiz-result]' );
		var answeredEl = root.querySelector( '[data-cvlms-quiz-answered]' );
		var totalEl = root.querySelector( '[data-cvlms-quiz-total]' );
		var timerEl = document.querySelector( '[data-cvlms-timer]' );
		var startBtn = root.querySelector( '[data-cvlms-quiz-start]' );
		var countdown = null;
		var submitting = false;

		function countAnswered() {
			var n = 0;
			list.querySelectorAll( '.cvlms-question' ).forEach( function ( q ) {
				if ( q.querySelector( 'input:checked' ) ) {
					n++;
				}
				q.classList.toggle( 'is-answered', !! q.querySelector( 'input:checked' ) );
			} );
			answeredEl.textContent = n;
			return n;
		}

		function render( questions ) {
			list.innerHTML = '';
			totalEl.textContent = questions.length;
			questions.forEach( function ( q, i ) {
				var fs = h( 'fieldset', 'cvlms-question' );
				var lg = h( 'legend', 'cvlms-question-title' );
				lg.appendChild( h( 'span', 'cvlms-question-num', ( i + 1 ) + '.' ) );
				lg.appendChild( h( 'span', '', q.title ) );
				fs.appendChild( lg );
				if ( q.description ) {
					var desc = h( 'div', 'cvlms-question-desc cvlms-prose' );
					desc.innerHTML = q.description; // Sanitised server-side with wp_kses_post().
					fs.appendChild( desc );
				}
				if ( q.type === 'multiple_choice' ) {
					fs.appendChild( h( 'p', 'cvlms-question-hint', T.multiHint ) );
				}
				var opts = h( 'div', 'cvlms-q-options' );
				q.answers.forEach( function ( a ) {
					var lab = h( 'label', 'cvlms-q-option' );
					var inp = document.createElement( 'input' );
					inp.type = q.type === 'multiple_choice' ? 'checkbox' : 'radio';
					inp.name = 'q_' + q.id;
					inp.value = a.id;
					inp.setAttribute( 'data-q', q.id );
					lab.appendChild( inp );
					lab.appendChild( h( 'span', '', a.title ) );
					opts.appendChild( lab );
				} );
				fs.appendChild( opts );
				list.appendChild( fs );
			} );
			countAnswered();
		}

		function startTimer( remaining ) {
			if ( ! timerEl || ! remaining ) {
				return;
			}
			timerEl.hidden = false;
			var end = Date.now() + remaining * 1000;
			var label = timerEl.querySelector( 'span' );
			function tick() {
				var left = ( end - Date.now() ) / 1000;
				label.textContent = fmtClock( left );
				timerEl.classList.toggle( 'is-warning', left < 60 );
				if ( left <= 0 ) {
					clearInterval( countdown );
					toast( T.timeUp, 'error' );
					submit( true );
				}
			}
			tick();
			countdown = setInterval( tick, 1000 );
		}

		if ( startBtn ) {
			startBtn.addEventListener( 'click', function () {
				busy( startBtn, true );
				post( 'cvlms_start_quiz', { quiz_id: quizId } )
					.then( function ( d ) {
						render( d.questions || [] );
						intro.hidden = true;
						result.hidden = true;
						form.hidden = false;
						startTimer( d.time_limit > 0 ? Math.max( 1, d.time_remaining ) : 0 );
						var first = list.querySelector( 'input' );
						if ( first ) {
							first.focus();
						}
					} )
					.catch( function ( err ) {
						toast( err.message, 'error' );
					} )
					.finally( function () {
						busy( startBtn, false );
					} );
			} );
		}

		list.addEventListener( 'change', countAnswered );

		function collect() {
			var answers = {};
			list.querySelectorAll( 'input:checked' ).forEach( function ( inp ) {
				var q = inp.getAttribute( 'data-q' );
				( answers[ q ] = answers[ q ] || [] ).push( inp.value );
			} );
			return answers;
		}

		function submit( force ) {
			if ( submitting ) {
				return;
			}
			if ( ! force ) {
				var total = list.querySelectorAll( '.cvlms-question' ).length;
				var msg = countAnswered() < total ? T.unanswered : T.confirmSubmit;
				// eslint-disable-next-line no-alert
				if ( ! window.confirm( msg ) ) {
					return;
				}
			}
			submitting = true;
			var btn = form.querySelector( '[type="submit"]' );
			busy( btn, true );
			post( 'cvlms_submit_quiz', { quiz_id: quizId, answers: collect() } )
				.then( function ( d ) {
					clearInterval( countdown );
					if ( timerEl ) {
						timerEl.hidden = true;
					}
					form.hidden = true;
					showResult( d );
					updateProgress( d.progress );
					if ( d.passed ) {
						markItemDone( quizId, true );
					}
				} )
				.catch( function ( err ) {
					toast( err.message, 'error' );
				} )
				.finally( function () {
					submitting = false;
					busy( btn, false );
				} );
		}

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			submit( false );
		} );

		function showResult( d ) {
			result.innerHTML = '';
			result.hidden = false;
			result.className = 'cvlms-quiz-result ' + ( d.passed ? 'is-pass' : 'is-fail' );
			var head = h( 'div', 'cvlms-quiz-result__head' );
			head.appendChild( h( 'div', 'cvlms-quiz-result__pct', Math.round( d.percentage ) + '%' ) );
			var txt = h( 'div' );
			txt.appendChild( h( 'h2', '', d.timed_out ? T.timedOut : d.passed ? T.passed : T.failed ) );
			var meta = h( 'p', 'cvlms-muted' );
			meta.textContent = T.score + ': ' + d.earned_marks + ' / ' + d.total_marks + ' · ' + T.passMark + ': ' + d.passing_grade + '% · ' + T.attemptsLeft + ': ' + ( d.remaining_attempts === null ? T.unlimited : d.remaining_attempts );
			txt.appendChild( meta );
			head.appendChild( txt );
			result.appendChild( head );

			if ( d.revealed && d.details && d.details.length ) {
				var map = {};
				list.querySelectorAll( '.cvlms-question' ).forEach( function ( fs ) {
					var inp = fs.querySelector( 'input' );
					if ( inp ) {
						map[ inp.getAttribute( 'data-q' ) ] = fs;
					}
				} );
				var review = h( 'div', 'cvlms-quiz-review' );
				d.details.forEach( function ( det ) {
					var fs = map[ det.question_id ];
					if ( ! fs ) {
						return;
					}
					var clone = fs.cloneNode( true );
					clone.classList.add( det.is_correct ? 'is-correct' : 'is-wrong' );
					clone.querySelectorAll( 'input' ).forEach( function ( inp ) {
						var id = parseInt( inp.value, 10 );
						inp.disabled = true;
						inp.checked = det.chosen_ids.indexOf( id ) !== -1;
						var lab = inp.closest( 'label' );
						if ( det.correct_ids.indexOf( id ) !== -1 ) {
							lab.classList.add( 'is-correct' );
						} else if ( inp.checked ) {
							lab.classList.add( 'is-wrong' );
						}
					} );
					clone.appendChild( h( 'p', 'cvlms-question-verdict', det.is_correct ? T.correct : T.incorrect ) );
					if ( det.explanation ) {
						var ex = h( 'p', 'cvlms-question-explain' );
						ex.appendChild( h( 'strong', '', T.explanation + ': ' ) );
						ex.appendChild( document.createTextNode( det.explanation ) );
						clone.appendChild( ex );
					}
					review.appendChild( clone );
				} );
				result.appendChild( review );
			} else if ( ! d.revealed ) {
				result.appendChild( h( 'p', 'cvlms-notice is-info', T.hiddenAnswers ) );
			}

			var actions = h( 'div', 'cvlms-quiz-result__actions' );
			if ( ! d.passed && d.remaining_attempts !== 0 ) {
				var retry = h( 'button', 'cvlms-btn cvlms-btn-outline', T.retake );
				retry.type = 'button';
				retry.addEventListener( 'click', function () {
					result.hidden = true;
					intro.hidden = false;
					if ( startBtn ) {
						startBtn.click();
					}
				} );
				actions.appendChild( retry );
			}
			if ( d.cert_url ) {
				var cert = h( 'a', 'cvlms-btn cvlms-btn-outline', T.certificate );
				cert.href = d.cert_url;
				cert.target = '_blank';
				cert.rel = 'noopener';
				actions.appendChild( cert );
			}
			if ( d.next_url && ( d.passed || d.remaining_attempts === 0 ) ) {
				var next = h( 'a', 'cvlms-btn cvlms-btn-primary', T.next );
				next.href = d.next_url;
				actions.appendChild( next );
			}
			result.appendChild( actions );
			result.scrollIntoView( { behavior: 'smooth', block: 'start' } );
		}
	}

	/* ------------------------------------------------------ attempt details */

	function initAttempts() {
		document.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest( '[data-cvlms-attempt]' );
			if ( ! btn ) {
				return;
			}
			var m = modal( T.loading );
			post( 'cvlms_get_attempt_details', { attempt_id: btn.getAttribute( 'data-cvlms-attempt' ) } )
				.then( function ( d ) {
					var s = d.summary;
					m.body.parentNode.querySelector( 'h3' ).textContent = s.quiz_title;
					var grid = h( 'div', 'cvlms-summary-grid' );
					[
						[ T.score, s.earned_marks + ' / ' + s.total_marks + ' (' + s.percentage + '%)' ],
						[ T.passMark, s.passing_grade + '%' ],
						[ '', s.date_formatted ],
						[ '', s.attempt_time_formatted ]
					].forEach( function ( r ) {
						var cell = h( 'div', 'cvlms-summary-cell' );
						if ( r[ 0 ] ) {
							cell.appendChild( h( 'span', 'cvlms-muted', r[ 0 ] ) );
						}
						cell.appendChild( h( 'strong', '', r[ 1 ] ) );
						grid.appendChild( cell );
					} );
					var badge = h( 'span', 'cvlms-badge ' + ( s.result === 'pass' ? 'cvlms-badge-success' : 'cvlms-badge-danger' ), s.result === 'pass' ? T.passed : T.failed );
					m.body.appendChild( badge );
					m.body.appendChild( grid );
					if ( s.instructor_feedback ) {
						var fb = h( 'div', 'cvlms-notice is-info' );
						fb.appendChild( h( 'strong', '', T.feedback + ': ' ) );
						fb.appendChild( document.createTextNode( s.instructor_feedback ) );
						m.body.appendChild( fb );
					}
					if ( ! s.revealed ) {
						m.body.appendChild( h( 'p', 'cvlms-notice is-info', T.hiddenAnswers ) );
					}
					d.items.forEach( function ( it, i ) {
						var row = h( 'div', 'cvlms-attempt-item' + ( it.is_correct === true ? ' is-correct' : it.is_correct === false ? ' is-wrong' : '' ) );
						row.appendChild( h( 'p', 'cvlms-attempt-q', ( i + 1 ) + '. ' + it.question_title ) );
						row.appendChild( h( 'p', '', T.yourAnswer + ': ' + it.chosen ) );
						if ( it.correct ) {
							row.appendChild( h( 'p', '', T.correctAnswer + ': ' + it.correct ) );
						}
						if ( it.explanation ) {
							row.appendChild( h( 'p', 'cvlms-muted', T.explanation + ': ' + it.explanation ) );
						}
						m.body.appendChild( row );
					} );
				} )
				.catch( function ( err ) {
					m.body.appendChild( h( 'p', 'cvlms-notice is-error', err.message ) );
				} );
		} );
	}

	/* -------------------------------------------------------- forms (Q&A…) */

	function formData( form ) {
		var out = {};
		new FormData( form ).forEach( function ( v, k ) {
			out[ k ] = v;
		} );
		return out;
	}

	function initForms() {
		document.addEventListener( 'submit', function ( e ) {
			var form = e.target;
			var action = null;
			if ( form.matches( '[data-cvlms-qa-form]' ) ) {
				action = 'cvlms_submit_qa';
			} else if ( form.matches( '[data-cvlms-review-form]' ) ) {
				action = 'cvlms_submit_review';
			} else if ( form.matches( '[data-cvlms-profile-form]' ) ) {
				action = 'cvlms_save_instructor_profile';
			}
			if ( ! action ) {
				return;
			}
			e.preventDefault();
			var btn = form.querySelector( '[type="submit"]' );
			busy( btn, true );
			post( action, formData( form ) )
				.then( function ( d ) {
					toast( ( d && d.message ) || T.completed );
					if ( action === 'cvlms_submit_qa' ) {
						window.location.reload();
					}
				} )
				.catch( function ( err ) {
					toast( err.message, 'error' );
				} )
				.finally( function () {
					busy( btn, false );
				} );
		} );

		document.addEventListener( 'click', function ( e ) {
			var del = e.target.closest( '[data-cvlms-qa-delete]' );
			var tog = e.target.closest( '[data-cvlms-qa-toggle]' );
			var cert = e.target.closest( '[data-cvlms-issue-cert]' );
			if ( del ) {
				// eslint-disable-next-line no-alert
				if ( ! window.confirm( T.confirmDelete ) ) {
					return;
				}
				busy( del, true );
				post( 'cvlms_delete_qa', { id: del.getAttribute( 'data-cvlms-qa-delete' ) } )
					.then( function () {
						var card = del.closest( '.cvlms-qa-card' );
						if ( card ) {
							card.remove();
						}
					} )
					.catch( function ( err ) {
						toast( err.message, 'error' );
						busy( del, false );
					} );
			} else if ( tog ) {
				busy( tog, true );
				post( 'cvlms_toggle_qa', { id: tog.getAttribute( 'data-cvlms-qa-toggle' ) } )
					.then( function () {
						window.location.reload();
					} )
					.catch( function ( err ) {
						toast( err.message, 'error' );
						busy( tog, false );
					} );
			} else if ( cert ) {
				busy( cert, true );
				post( 'cvlms_issue_certificate', { course_id: cert.getAttribute( 'data-cvlms-issue-cert' ) } )
					.then( function ( d ) {
						window.open( d.view_url, '_blank', 'noopener' );
						window.location.reload();
					} )
					.catch( function ( err ) {
						toast( err.message, 'error' );
						busy( cert, false );
					} );
			}
		} );
	}

	function ready() {
		initTabs();
		initSidebar();
		initComplete();
		initQuiz();
		initAttempts();
		initForms();
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', ready );
	} else {
		ready();
	}
}() );
