/**
 * CartVai LMS — admin scripts.
 *
 * Curriculum builder, quiz question editor, media pickers and small
 * list-screen helpers. No dependencies besides wp.media (when enqueued).
 */
( function () {
	'use strict';

	var cfg = window.cvlmsAdmin || { ajaxUrl: '', nonce: '', i18n: {} };
	var t = cfg.i18n || {};

	/* ------------------------------------------------------------ helpers */

	function el( tag, attrs, children ) {
		var node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( key ) {
			var val = attrs[ key ];
			if ( val === null || val === undefined || val === false ) {
				return;
			}
			if ( key === 'class' ) {
				node.className = val;
			} else if ( key === 'text' ) {
				node.textContent = val;
			} else if ( key.indexOf( 'on' ) === 0 && typeof val === 'function' ) {
				node.addEventListener( key.slice( 2 ), val );
			} else {
				node.setAttribute( key, val === true ? '' : val );
			}
		} );
		( children || [] ).forEach( function ( child ) {
			if ( child === null || child === undefined || child === false ) {
				return;
			}
			node.appendChild( typeof child === 'string' ? document.createTextNode( child ) : child );
		} );
		return node;
	}

	function icon( name, extra ) {
		return el( 'span', { class: 'dashicons dashicons-' + name + ' ' + ( extra || 'cv:text-base' ), 'aria-hidden': 'true' } );
	}

	function post( action, data ) {
		var body = new FormData();
		body.append( 'action', 'cvlms_' + action );
		body.append( 'nonce', cfg.nonce );
		Object.keys( data || {} ).forEach( function ( key ) {
			body.append( key, data[ key ] );
		} );
		return fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( res ) {
				return res.json().catch( function () {
					return { success: false, data: { message: t.error } };
				} );
			} )
			.then( function ( json ) {
				if ( ! json || ! json.success ) {
					throw new Error( ( json && json.data && json.data.message ) || t.error );
				}
				return json.data || {};
			} );
	}

	var toastTimer;
	function toast( message, isError ) {
		var box = document.getElementById( 'cvlms-toast' );
		if ( ! box ) {
			box = el( 'div', { id: 'cvlms-toast', role: 'status', 'aria-live': 'polite', class: 'cvlms-toast cv:fixed cv:bottom-6 cv:right-6 cv:z-[100000] cv:px-4 cv:py-2.5 cv:rounded-lg cv:text-sm cv:font-medium cv:shadow-lg cv:text-white' } );
			document.body.appendChild( box );
		}
		box.textContent = message;
		box.classList.toggle( 'cv:bg-red-600', !! isError );
		box.classList.toggle( 'cv:bg-slate-900', ! isError );
		box.hidden = false;
		clearTimeout( toastTimer );
		toastTimer = setTimeout( function () {
			box.hidden = true;
		}, 3200 );
	}

	function fail( err ) {
		toast( ( err && err.message ) || t.error, true );
	}

	/**
	 * Inline text input with save/cancel; resolves with the new value.
	 */
	function inlineInput( host, value, placeholder, onSave ) {
		var input = el( 'input', { type: 'text', class: 'cv-input cv:flex-1', value: value || '', placeholder: placeholder || '', maxlength: '200' } );
		var save = el( 'button', { type: 'button', class: 'cv-btn cv-btn-primary cv-btn-sm', text: t.save } );
		var cancel = el( 'button', { type: 'button', class: 'cv-btn cv-btn-ghost cv-btn-sm', text: t.cancel } );
		var row = el( 'div', { class: 'cv:flex cv:items-center cv:gap-2 cv:w-full' }, [ input, save, cancel ] );
		var original = Array.prototype.slice.call( host.childNodes );
		host.innerHTML = '';
		host.appendChild( row );
		input.focus();
		input.select();

		function restore() {
			host.innerHTML = '';
			original.forEach( function ( n ) {
				host.appendChild( n );
			} );
		}
		function submit() {
			var val = input.value.trim();
			if ( ! val ) {
				input.focus();
				return;
			}
			save.disabled = true;
			save.textContent = t.saving;
			onSave( val ).catch( function ( err ) {
				save.disabled = false;
				save.textContent = t.save;
				fail( err );
			} );
		}
		save.addEventListener( 'click', submit );
		cancel.addEventListener( 'click', restore );
		input.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Enter' ) {
				e.preventDefault();
				submit();
			} else if ( e.key === 'Escape' ) {
				restore();
			}
		} );
	}

	/**
	 * Generic drag sorting within/among containers.
	 *
	 * @param {Element}  root      Element events are bound to.
	 * @param {string}   itemSel   Draggable item selector.
	 * @param {string}   listSel   Container selector items may be dropped in.
	 * @param {Function} onDone    Called after a drop.
	 */
	function sortable( root, itemSel, listSel, onDone ) {
		var dragging = null;

		root.addEventListener( 'mousedown', function ( e ) {
			var handle = e.target.closest( '[data-cvlms-handle]' );
			var item = handle && handle.closest( itemSel );
			if ( item && root.contains( item ) ) {
				item.setAttribute( 'draggable', 'true' );
			}
		} );
		root.addEventListener( 'dragstart', function ( e ) {
			var item = e.target.closest && e.target.closest( itemSel );
			if ( ! item || item.getAttribute( 'draggable' ) !== 'true' ) {
				return;
			}
			e.stopPropagation();
			dragging = item;
			item.classList.add( 'is-dragging' );
			e.dataTransfer.effectAllowed = 'move';
			try {
				e.dataTransfer.setData( 'text/plain', '' );
			} catch ( err ) {}
		} );
		root.addEventListener( 'dragover', function ( e ) {
			if ( ! dragging ) {
				return;
			}
			var list = e.target.closest( listSel );
			if ( ! list || ! root.contains( list ) ) {
				return;
			}
			e.preventDefault();
			var siblings = Array.prototype.filter.call( list.children, function ( c ) {
				return c !== dragging && c.matches( itemSel );
			} );
			var after = null;
			for ( var i = 0; i < siblings.length; i++ ) {
				var box = siblings[ i ].getBoundingClientRect();
				if ( e.clientY < box.top + box.height / 2 ) {
					after = siblings[ i ];
					break;
				}
			}
			if ( after ) {
				list.insertBefore( dragging, after );
			} else {
				var tail = list.querySelector( ':scope > [data-cvlms-tail]' );
				list.insertBefore( dragging, tail );
			}
		} );
		root.addEventListener( 'drop', function ( e ) {
			if ( dragging ) {
				e.preventDefault();
			}
		} );
		root.addEventListener( 'dragend', function () {
			if ( ! dragging ) {
				return;
			}
			dragging.classList.remove( 'is-dragging' );
			dragging.removeAttribute( 'draggable' );
			dragging = null;
			onDone();
		} );
	}

	/* ------------------------------------------------- curriculum builder */

	function Builder( root ) {
		this.root = root;
		this.courseId = root.getAttribute( 'data-cvlms-builder' );
		this.collapsed = {};
		var self = this;
		post( 'builder_get', { course_id: this.courseId } )
			.then( function ( data ) {
				self.render( data.topics );
			} )
			.catch( function ( err ) {
				root.innerHTML = '';
				root.appendChild( el( 'p', { class: 'cv:text-sm cv:text-red-600 cv:m-0', text: err.message } ) );
			} );
		sortable( root, '[data-cvlms-topic]', '[data-cvlms-topics]', function () {
			self.saveOrder();
		} );
		sortable( root, '[data-cvlms-item]', '[data-cvlms-items]', function () {
			self.saveOrder();
		} );
	}

	Builder.prototype.call = function ( action, data ) {
		var self = this;
		data.course_id = this.courseId;
		return post( action, data ).then( function ( res ) {
			if ( res.topics ) {
				self.render( res.topics );
			}
			return res;
		} );
	};

	Builder.prototype.saveOrder = function () {
		var order = Array.prototype.map.call( this.root.querySelectorAll( '[data-cvlms-topic]' ), function ( topic ) {
			return {
				id: parseInt( topic.getAttribute( 'data-cvlms-topic' ), 10 ),
				items: Array.prototype.map.call( topic.querySelectorAll( '[data-cvlms-item]' ), function ( item ) {
					return parseInt( item.getAttribute( 'data-cvlms-item' ), 10 );
				} ),
			};
		} );
		this.call( 'builder_reorder', { order: JSON.stringify( order ) } )
			.then( function () {
				toast( t.saved );
			} )
			.catch( fail );
	};

	Builder.prototype.render = function ( topics ) {
		var self = this;
		var root = this.root;
		var itemCount = topics.reduce( function ( n, tp ) {
			return n + tp.items.length;
		}, 0 );
		root.innerHTML = '';

		var addTopicSlot = el( 'div', { class: 'cv:flex cv:items-center cv:gap-2' } );
		var addTopicBtn = el( 'button', { type: 'button', class: 'cv-btn cv-btn-primary cv-btn-sm' }, [ icon( 'plus-alt2', 'cv:text-sm' ), t.newTopic ] );
		addTopicSlot.appendChild( addTopicBtn );
		addTopicBtn.addEventListener( 'click', function () {
			inlineInput( addTopicSlot, '', t.topicTitle, function ( val ) {
				return self.call( 'builder_add_topic', { title: val } );
			} );
		} );

		root.appendChild(
			el( 'div', { class: 'cv:flex cv:flex-wrap cv:items-center cv:justify-between cv:gap-3 cv:mb-3' }, [
				el( 'p', { class: 'cv:text-xs cv:text-slate-500 cv:m-0' }, [
					el( 'strong', { class: 'cv:text-slate-800', text: String( topics.length ) } ),
					' ' + ( t.topics || 'topics' ) + ' · ',
					el( 'strong', { class: 'cv:text-slate-800', text: String( itemCount ) } ),
					' ' + ( t.items || 'items' ) + ' · ' + t.dragHint,
				] ),
				addTopicSlot,
			] )
		);

		var list = el( 'div', { class: 'cv:space-y-3', 'data-cvlms-topics': '' } );
		if ( ! topics.length ) {
			list.appendChild(
				el( 'div', { class: 'cv:flex cv:flex-col cv:items-center cv:gap-2 cv:py-10 cv:rounded-xl cv:border-2 cv:border-dashed cv:border-slate-200 cv:text-center' }, [
					icon( 'welcome-learn-more', 'cv:text-3xl! cv:w-8! cv:h-8! cv:text-slate-300' ),
					el( 'p', { class: 'cv:text-sm cv:text-slate-500 cv:m-0', text: t.emptyCurriculum } ),
				] )
			);
		}
		topics.forEach( function ( topic, index ) {
			list.appendChild( self.renderTopic( topic, index ) );
		} );
		root.appendChild( list );
	};

	Builder.prototype.renderTopic = function ( topic, index ) {
		var self = this;
		var collapsed = !! this.collapsed[ topic.id ];
		var titleSlot = el( 'div', { class: 'cv:flex cv:items-center cv:gap-2 cv:flex-1 cv:min-w-0' }, [
			el( 'span', { class: 'cv:text-[11px] cv:font-bold cv:uppercase cv:tracking-wider cv:text-slate-400 cv:shrink-0', text: ( t.topic || 'Topic' ) + ' ' + ( index + 1 ) } ),
			el( 'span', { class: 'cv:text-sm cv:font-semibold cv:text-slate-900 cv:truncate', text: topic.title } ),
			el( 'span', { class: 'cv-badge cv-badge-neutral', text: String( topic.items.length ) } ),
		] );

		var toggle = el( 'button', { type: 'button', class: 'cv-btn cv-btn-ghost cv-btn-xs', 'aria-expanded': collapsed ? 'false' : 'true', 'aria-label': topic.title }, [ icon( collapsed ? 'arrow-down-alt2' : 'arrow-up-alt2', 'cv:text-sm' ) ] );
		var rename = el( 'button', { type: 'button', class: 'cv-btn cv-btn-ghost cv-btn-xs', title: t.rename, 'aria-label': t.rename }, [ icon( 'edit', 'cv:text-sm' ) ] );
		var del = el( 'button', { type: 'button', class: 'cv-btn cv-btn-ghost cv-btn-xs cv:text-red-600!', title: t.delete, 'aria-label': t.delete }, [ icon( 'trash', 'cv:text-sm' ) ] );

		var header = el( 'div', { class: 'cv:flex cv:items-center cv:gap-2 cv:px-3 cv:py-2.5 cv:bg-slate-50 cv:rounded-t-xl cv:border-b cv:border-slate-200' }, [
			el( 'span', { class: 'cvlms-handle cv:cursor-grab cv:text-slate-400', 'data-cvlms-handle': '', title: t.dragHint }, [ icon( 'menu', 'cv:text-base' ) ] ),
			titleSlot,
			el( 'div', { class: 'cv:flex cv:items-center cv:gap-0.5 cv:shrink-0' }, [ rename, del, toggle ] ),
		] );

		var items = el( 'div', { class: 'cvlms-items cv:p-2 cv:space-y-1.5 cv:min-h-10', 'data-cvlms-items': '' } );
		if ( ! topic.items.length ) {
			items.appendChild( el( 'p', { class: 'cv:text-xs cv:text-slate-400 cv:m-0 cv:px-2 cv:py-2', 'data-cvlms-tail': '', text: t.emptyTopic } ) );
		}
		topic.items.forEach( function ( item ) {
			items.insertBefore( self.renderItem( item ), items.querySelector( '[data-cvlms-tail]' ) );
		} );

		var addSlot = el( 'div', { class: 'cv:flex cv:items-center cv:gap-2 cv:px-3 cv:py-2 cv:border-t cv:border-slate-100' } );
		[ 'lesson', 'quiz' ].forEach( function ( type ) {
			var btn = el( 'button', { type: 'button', class: 'cv-btn cv-btn-secondary cv-btn-xs' }, [ icon( type === 'quiz' ? 'editor-help' : 'video-alt3', 'cv:text-sm' ), ( type === 'quiz' ? t.addQuiz : t.addLesson ) ] );
			btn.addEventListener( 'click', function () {
				inlineInput( addSlot, '', type === 'quiz' ? t.quizTitle : t.lessonTitle, function ( val ) {
					return self.call( 'builder_add_item', { topic_id: topic.id, type: type, title: val } ).then( function () {
						toast( t.saved );
					} );
				} );
			} );
			addSlot.appendChild( btn );
		} );

		var body = el( 'div', { hidden: collapsed }, [ items, addSlot ] );
		var card = el( 'div', { class: 'cvlms-topic cv:rounded-xl cv:border cv:border-slate-200 cv:bg-white', 'data-cvlms-topic': String( topic.id ) }, [ header, body ] );

		toggle.addEventListener( 'click', function () {
			self.collapsed[ topic.id ] = ! self.collapsed[ topic.id ];
			body.hidden = !! self.collapsed[ topic.id ];
			toggle.setAttribute( 'aria-expanded', body.hidden ? 'false' : 'true' );
			toggle.innerHTML = '';
			toggle.appendChild( icon( body.hidden ? 'arrow-down-alt2' : 'arrow-up-alt2', 'cv:text-sm' ) );
		} );
		rename.addEventListener( 'click', function () {
			inlineInput( titleSlot, topic.title, t.topicTitle, function ( val ) {
				return self.call( 'builder_rename', { id: topic.id, title: val } );
			} );
		} );
		del.addEventListener( 'click', function () {
			if ( window.confirm( t.confirmTopic || t.confirmDelete ) ) {
				self.call( 'builder_delete', { id: topic.id } ).catch( fail );
			}
		} );
		return card;
	};

	Builder.prototype.renderItem = function ( item ) {
		var self = this;
		var isQuiz = item.type === 'quiz';
		var titleSlot = el( 'div', { class: 'cv:flex cv:items-center cv:gap-2 cv:flex-1 cv:min-w-0' }, [
			el( 'span', { class: 'cv:w-7 cv:h-7 cv:rounded-lg cv:flex cv:items-center cv:justify-center cv:shrink-0 ' + ( isQuiz ? 'cv:bg-amber-50 cv:text-amber-600' : 'cv:bg-blue-50 cv:text-blue-600' ) }, [ icon( isQuiz ? 'editor-help' : 'video-alt3', 'cv:text-sm' ) ] ),
			el( 'a', { href: item.editUrl, class: 'cv:text-sm cv:font-medium cv:text-slate-800 cv:truncate cv:no-underline cv:hover:text-cartvai-primary', text: item.title } ),
			item.status !== 'publish' ? el( 'span', { class: 'cv-badge cv-badge-warning', text: t.draft } ) : null,
			item.preview ? el( 'span', { class: 'cv-badge cv-badge-success', text: t.preview } ) : null,
			item.dripDays ? el( 'span', { class: 'cv-badge cv-badge-info', text: '+' + item.dripDays + 'd' } ) : null,
		] );
		var rename = el( 'button', { type: 'button', class: 'cv-btn cv-btn-ghost cv-btn-xs', title: t.rename, 'aria-label': t.rename }, [ icon( 'edit', 'cv:text-sm' ) ] );
		var del = el( 'button', { type: 'button', class: 'cv-btn cv-btn-ghost cv-btn-xs cv:text-red-600!', title: t.delete, 'aria-label': t.delete }, [ icon( 'trash', 'cv:text-sm' ) ] );

		rename.addEventListener( 'click', function () {
			inlineInput( titleSlot, item.title, isQuiz ? t.quizTitle : t.lessonTitle, function ( val ) {
				return self.call( 'builder_rename', { id: item.id, title: val } );
			} );
		} );
		del.addEventListener( 'click', function () {
			if ( window.confirm( t.confirmTrash ) ) {
				self.call( 'builder_delete', { id: item.id } ).catch( fail );
			}
		} );

		return el( 'div', { class: 'cvlms-item cv:flex cv:items-center cv:gap-2 cv:px-2 cv:py-1.5 cv:rounded-lg cv:border cv:border-slate-100 cv:bg-white cv:hover:border-slate-200', 'data-cvlms-item': String( item.id ) }, [
			el( 'span', { class: 'cvlms-handle cv:cursor-grab cv:text-slate-300', 'data-cvlms-handle': '', title: t.dragHint }, [ icon( 'menu', 'cv:text-sm' ) ] ),
			titleSlot,
			item.meta ? el( 'span', { class: 'cv:text-[11px] cv:text-slate-400 cv:shrink-0', text: item.meta } ) : null,
			el( 'div', { class: 'cv:flex cv:items-center cv:gap-0.5 cv:shrink-0' }, [
				el( 'a', { href: item.editUrl, class: 'cv-btn cv-btn-secondary cv-btn-xs', text: t.edit } ),
				rename,
				del,
			] ),
		] );
	};

	/* --------------------------------------------------- question editor */

	function Questions( root ) {
		this.root = root;
		this.quizId = root.getAttribute( 'data-cvlms-questions' );
		this.questions = [];
		var self = this;
		post( 'questions_get', { quiz_id: this.quizId } )
			.then( function ( data ) {
				self.questions = data.questions;
				self.hidden = data.hidden || 0;
				self.render();
			} )
			.catch( function ( err ) {
				root.innerHTML = '';
				root.appendChild( el( 'p', { class: 'cv:text-sm cv:text-red-600 cv:m-0', text: err.message } ) );
			} );
		sortable( root, '[data-cvlms-q]', '[data-cvlms-qlist]', function () {
			var ids = Array.prototype.map.call( root.querySelectorAll( '[data-cvlms-q]' ), function ( n ) {
				return n.getAttribute( 'data-cvlms-q' );
			} );
			post( 'questions_reorder', { quiz_id: self.quizId, ids: ids.join( ',' ) } )
				.then( function () {
					toast( t.saved );
				} )
				.catch( fail );
		} );
	}

	Questions.prototype.update = function ( data ) {
		this.questions = data.questions || [];
		this.render();
	};

	Questions.prototype.render = function () {
		var self = this;
		var root = this.root;
		var total = this.questions.reduce( function ( n, q ) {
			return n + ( parseFloat( q.mark ) || 0 );
		}, 0 );
		root.innerHTML = '';

		var addBtn = el( 'button', { type: 'button', class: 'cv-btn cv-btn-primary cv-btn-sm' }, [ icon( 'plus-alt2', 'cv:text-sm' ), t.addQuestion ] );
		addBtn.addEventListener( 'click', function () {
			self.openEditor( null );
		} );
		root.appendChild(
			el( 'div', { class: 'cv:flex cv:items-center cv:justify-between cv:gap-3 cv:mb-3' }, [
				el( 'p', { class: 'cv:text-xs cv:text-slate-500 cv:m-0' }, [
					el( 'strong', { class: 'cv:text-slate-800', text: String( this.questions.length ) } ),
					' ' + ( t.questions || 'questions' ) + ' · ',
					el( 'strong', { class: 'cv:text-slate-800', text: String( Math.round( total * 100 ) / 100 ) } ),
					' ' + t.marks.toLowerCase(),
				] ),
				addBtn,
			] )
		);

		if ( this.hidden ) {
			root.appendChild(
				el( 'div', { class: 'cv:flex cv:items-center cv:gap-2 cv:mb-3 cv:px-3 cv:py-2 cv:rounded-lg cv:border cv:bg-amber-50 cv:border-amber-200/80 cv:text-amber-900 cv:text-xs' }, [
					icon( 'warning', 'cv:text-sm' ),
					( t.hiddenQuestions || '%d hidden' ).replace( '%d', String( this.hidden ) ),
				] )
			);
		}

		var list = el( 'div', { class: 'cv:space-y-2', 'data-cvlms-qlist': '' } );
		if ( ! this.questions.length ) {
			list.appendChild( el( 'p', { class: 'cv:text-sm cv:text-slate-500 cv:text-center cv:py-8 cv:m-0 cv:rounded-xl cv:border-2 cv:border-dashed cv:border-slate-200', 'data-cvlms-tail': '', text: t.noQuestions } ) );
		}
		this.questions.forEach( function ( q, i ) {
			var edit = el( 'button', { type: 'button', class: 'cv-btn cv-btn-secondary cv-btn-xs', text: t.edit } );
			var del = el( 'button', { type: 'button', class: 'cv-btn cv-btn-ghost cv-btn-xs cv:text-red-600!', 'aria-label': t.delete, title: t.delete }, [ icon( 'trash', 'cv:text-sm' ) ] );
			edit.addEventListener( 'click', function () {
				self.openEditor( q );
			} );
			del.addEventListener( 'click', function () {
				if ( window.confirm( t.confirmDelete ) ) {
					post( 'question_delete', { quiz_id: self.quizId, question_id: q.id } )
						.then( function ( d ) {
							self.update( d );
						} )
						.catch( fail );
				}
			} );
			var correct = q.answers.filter( function ( a ) {
				return a.correct;
			} ).length;
			list.appendChild(
				el( 'div', { class: 'cv:flex cv:items-center cv:gap-3 cv:px-3 cv:py-2.5 cv:rounded-xl cv:border cv:border-slate-200 cv:bg-white', 'data-cvlms-q': String( q.id ) }, [
					el( 'span', { class: 'cvlms-handle cv:cursor-grab cv:text-slate-300', 'data-cvlms-handle': '', title: t.dragHint }, [ icon( 'menu', 'cv:text-sm' ) ] ),
					el( 'span', { class: 'cv:w-7 cv:h-7 cv:rounded-full cv:bg-blue-50 cv:text-blue-700 cv:text-xs cv:font-bold cv:flex cv:items-center cv:justify-center cv:shrink-0', text: String( i + 1 ) } ),
					el( 'div', { class: 'cv:flex-1 cv:min-w-0' }, [
						el( 'p', { class: 'cv:text-sm cv:font-medium cv:text-slate-900 cv:m-0 cv:truncate', text: q.title } ),
						el( 'p', { class: 'cv:text-[11px] cv:text-slate-500 cv:m-0', text: ( t.types[ q.type ] || q.type ) + ' · ' + q.answers.length + ' ' + t.answers.toLowerCase() + ' · ' + correct + ' ' + t.correct.toLowerCase() } ),
					] ),
					el( 'span', { class: 'cv-badge cv-badge-neutral', text: q.mark + ' ' + t.marks.toLowerCase() } ),
					edit,
					del,
				] )
			);
		} );
		root.appendChild( list );
	};

	Questions.prototype.openEditor = function ( q ) {
		var self = this;
		var data = q ? JSON.parse( JSON.stringify( q ) ) : { id: 0, title: '', description: '', explanation: '', type: 'single_choice', mark: 1, answers: [ { title: '', correct: true }, { title: '', correct: false } ] };

		var overlay = el( 'div', { class: 'cvlms-modal cv:fixed cv:inset-0 cv:z-[100000] cv:bg-slate-900/50 cv:flex cv:items-start cv:justify-center cv:p-4 cv:overflow-y-auto', role: 'dialog', 'aria-modal': 'true', 'aria-label': q ? t.editQuestion : t.addQuestion } );
		var panel = el( 'div', { class: 'cartvai-wrap cv:w-full cv:max-w-2xl cv:mt-12 cv:bg-white cv:rounded-2xl cv:shadow-2xl' } );
		overlay.appendChild( panel );

		var title = el( 'textarea', { class: 'cv-textarea', rows: '2', id: 'cvlms-q-title' } );
		title.value = data.title;
		var typeSel = el( 'select', { class: 'cv-select', id: 'cvlms-q-type' } );
		Object.keys( t.types ).forEach( function ( k ) {
			var opt = el( 'option', { value: k, text: t.types[ k ] } );
			if ( k === data.type ) {
				opt.selected = true;
			}
			typeSel.appendChild( opt );
		} );
		var mark = el( 'input', { type: 'number', class: 'cv-input', min: '0.5', step: '0.5', id: 'cvlms-q-mark', value: String( data.mark ) } );
		var desc = el( 'textarea', { class: 'cv-textarea', rows: '2', id: 'cvlms-q-desc' } );
		desc.value = data.description;
		var expl = el( 'textarea', { class: 'cv-textarea', rows: '2', id: 'cvlms-q-expl' } );
		expl.value = data.explanation;
		var answersBox = el( 'div', { class: 'cv:space-y-2' } );
		var addAnswer = el( 'button', { type: 'button', class: 'cv-btn cv-btn-secondary cv-btn-xs' }, [ icon( 'plus-alt2', 'cv:text-sm' ), t.addAnswer ] );
		var errorBox = el( 'p', { class: 'cv:text-xs cv:text-red-600 cv:m-0', role: 'alert' } );

		function field( label, forId, input ) {
			return el( 'div', { class: 'cv-form-group cv:m-0!' }, [ el( 'label', { class: 'cv-label', for: forId, text: label } ), input ] );
		}

		function renderAnswers() {
			var type = typeSel.value;
			var multi = type === 'multiple_choice';
			if ( type === 'true_false' ) {
				var hasCorrect = data.answers.length === 2 ? data.answers.findIndex( function ( a ) {
					return a.correct;
				} ) : 0;
				data.answers = [
					{ title: t.true || 'True', correct: hasCorrect !== 1 },
					{ title: t.false || 'False', correct: hasCorrect === 1 },
				];
			} else if ( ! multi ) {
				var seen = false;
				data.answers.forEach( function ( a ) {
					a.correct = a.correct && ! seen;
					seen = seen || a.correct;
				} );
			}
			answersBox.innerHTML = '';
			data.answers.forEach( function ( a, i ) {
				var mark = el( 'input', { type: multi ? 'checkbox' : 'radio', name: 'cvlms-q-correct', 'aria-label': t.correct } );
				mark.checked = !! a.correct;
				mark.addEventListener( 'change', function () {
					if ( ! multi ) {
						data.answers.forEach( function ( x ) {
							x.correct = false;
						} );
					}
					a.correct = mark.checked;
				} );
				var text = el( 'input', { type: 'text', class: 'cv-input', value: a.title, placeholder: t.answerText, 'aria-label': t.answerText, readonly: type === 'true_false' } );
				text.addEventListener( 'input', function () {
					a.title = text.value;
				} );
				var remove = el( 'button', { type: 'button', class: 'cv-btn cv-btn-ghost cv-btn-xs', 'aria-label': t.remove, title: t.remove, disabled: type === 'true_false' || data.answers.length <= 2 }, [ icon( 'no-alt', 'cv:text-sm' ) ] );
				remove.addEventListener( 'click', function () {
					data.answers.splice( i, 1 );
					renderAnswers();
				} );
				answersBox.appendChild(
					el( 'div', { class: 'cv:flex cv:items-center cv:gap-2 cv:px-2.5 cv:py-1.5 cv:rounded-lg cv:border ' + ( a.correct ? 'cv:border-emerald-200 cv:bg-emerald-50/60' : 'cv:border-slate-200' ) }, [
						el( 'label', { class: 'cv:flex cv:items-center cv:gap-1.5 cv:text-[11px] cv:font-semibold cv:text-slate-500 cv:shrink-0' }, [ mark, t.correct ] ),
						text,
						remove,
					] )
				);
				mark.addEventListener( 'change', renderAnswers );
			} );
			addAnswer.hidden = type === 'true_false';
		}
		typeSel.addEventListener( 'change', function () {
			if ( typeSel.value !== 'true_false' && data.answers.length === 2 && data.answers[ 0 ].title === ( t.true || 'True' ) ) {
				data.answers = [ { title: '', correct: true }, { title: '', correct: false } ];
			}
			renderAnswers();
		} );
		addAnswer.addEventListener( 'click', function () {
			data.answers.push( { title: '', correct: false } );
			renderAnswers();
			var inputs = answersBox.querySelectorAll( 'input[type="text"]' );
			inputs[ inputs.length - 1 ].focus();
		} );
		renderAnswers();

		var saveBtn = el( 'button', { type: 'button', class: 'cv-btn cv-btn-primary', text: t.save } );
		var cancelBtn = el( 'button', { type: 'button', class: 'cv-btn cv-btn-ghost', text: t.cancel } );

		function close() {
			document.removeEventListener( 'keydown', onKey );
			overlay.remove();
		}
		function onKey( e ) {
			if ( e.key === 'Escape' ) {
				close();
			}
		}
		document.addEventListener( 'keydown', onKey );
		cancelBtn.addEventListener( 'click', close );
		overlay.addEventListener( 'mousedown', function ( e ) {
			if ( e.target === overlay ) {
				close();
			}
		} );
		saveBtn.addEventListener( 'click', function () {
			data.title = title.value.trim();
			data.type = typeSel.value;
			data.mark = parseFloat( mark.value ) || 1;
			data.description = desc.value;
			data.explanation = expl.value;
			saveBtn.disabled = true;
			saveBtn.textContent = t.saving;
			errorBox.textContent = '';
			post( 'question_save', { quiz_id: self.quizId, question: JSON.stringify( data ) } )
				.then( function ( d ) {
					close();
					self.update( d );
					toast( t.saved );
				} )
				.catch( function ( err ) {
					saveBtn.disabled = false;
					saveBtn.textContent = t.save;
					errorBox.textContent = err.message;
				} );
		} );

		panel.appendChild(
			el( 'div', { class: 'cv:flex cv:items-center cv:justify-between cv:px-5 cv:py-3.5 cv:border-b cv:border-slate-100' }, [
				el( 'h2', { class: 'cv:text-base cv:font-semibold cv:text-slate-900 cv:m-0', text: q ? t.editQuestion : t.addQuestion } ),
				el( 'button', { type: 'button', class: 'cv-btn cv-btn-ghost cv-btn-xs', 'aria-label': t.cancel, onclick: close }, [ icon( 'no-alt' ) ] ),
			] )
		);
		panel.appendChild(
			el( 'div', { class: 'cv:p-5 cv:space-y-4' }, [
				field( t.questionText, 'cvlms-q-title', title ),
				el( 'div', { class: 'cv:grid cv:grid-cols-3 cv:gap-3' }, [
					el( 'div', { class: 'cv:col-span-2' }, [ field( t.type, 'cvlms-q-type', typeSel ) ] ),
					field( t.marks, 'cvlms-q-mark', mark ),
				] ),
				el( 'div', { class: 'cv:space-y-2' }, [
					el( 'div', { class: 'cv:flex cv:items-center cv:justify-between' }, [ el( 'span', { class: 'cv-label cv:m-0!', text: t.answers } ), addAnswer ] ),
					answersBox,
				] ),
				field( t.description, 'cvlms-q-desc', desc ),
				field( t.explanation, 'cvlms-q-expl', expl ),
				errorBox,
			] )
		);
		panel.appendChild( el( 'div', { class: 'cv:flex cv:justify-end cv:gap-2 cv:px-5 cv:py-3 cv:border-t cv:border-slate-100 cv:bg-slate-50/60 cv:rounded-b-2xl' }, [ cancelBtn, saveBtn ] ) );
		document.body.appendChild( overlay );
		title.focus();
	};

	/* ------------------------------------------------------- media pickers */

	function mediaFrame( opts, onSelect ) {
		if ( ! window.wp || ! window.wp.media ) {
			return;
		}
		var frame = window.wp.media( opts );
		frame.on( 'select', function () {
			onSelect( frame.state().get( 'selection' ).toJSON() );
		} );
		frame.open();
	}

	function initMedia() {
		document.addEventListener( 'click', function ( e ) {
			var pick = e.target.closest( '[data-cvlms-media-pick]' );
			var clear = e.target.closest( '[data-cvlms-media-clear]' );
			var videoPick = e.target.closest( '[data-cvlms-video-pick]' );
			var filesAdd = e.target.closest( '[data-cvlms-files-add]' );
			var fileRemove = e.target.closest( '[data-cvlms-file-remove]' );

			if ( pick || clear ) {
				var box = ( pick || clear ).closest( '[data-cvlms-media]' );
				var input = box.querySelector( '[data-cvlms-media-input]' );
				var preview = box.querySelector( '[data-cvlms-media-preview]' );
				e.preventDefault();
				if ( clear ) {
					input.value = '';
					preview.innerHTML = '';
					return;
				}
				mediaFrame( { title: t.chooseImage, library: { type: 'image' }, multiple: false }, function ( sel ) {
					var img = sel[ 0 ];
					input.value = img.id;
					preview.innerHTML = '';
					var src = ( img.sizes && img.sizes.medium && img.sizes.medium.url ) || img.url;
					preview.appendChild( el( 'img', { src: src, alt: '', class: 'cv:max-h-full cv:max-w-full' } ) );
				} );
			}

			if ( videoPick ) {
				e.preventDefault();
				var wrap = videoPick.closest( '[data-cvlms-video]' );
				mediaFrame( { title: t.chooseVideo, library: { type: 'video' }, multiple: false }, function ( sel ) {
					var vid = sel[ 0 ];
					wrap.querySelector( '[data-cvlms-video-att]' ).value = vid.id;
					wrap.querySelector( 'input[type="url"]' ).value = '';
					wrap.querySelector( '[data-cvlms-video-file]' ).textContent = vid.filename || vid.title;
					var playtime = document.getElementById( 'cvlms-playtime' );
					if ( playtime && ! playtime.value && vid.fileLength ) {
						playtime.value = vid.fileLength;
					}
				} );
			}

			if ( filesAdd ) {
				e.preventDefault();
				var list = filesAdd.closest( '[data-cvlms-files]' ).querySelector( '[data-cvlms-files-list]' );
				mediaFrame( { title: t.chooseFiles, multiple: true }, function ( sel ) {
					sel.forEach( function ( f ) {
						if ( list.querySelector( 'input[value="' + parseInt( f.id, 10 ) + '"]' ) ) {
							return;
						}
						list.appendChild(
							el( 'li', { class: 'cv:flex cv:items-center cv:justify-between cv:gap-2 cv:px-3 cv:py-2 cv:rounded-lg cv:bg-slate-50 cv:text-xs cv:m-0' }, [
								el( 'span', { class: 'cv:flex cv:items-center cv:gap-2' }, [ icon( 'media-default', 'cv:text-sm' ), f.title || f.filename ] ),
								el( 'input', { type: 'hidden', name: 'cvlms_attachments[]', value: String( parseInt( f.id, 10 ) ) } ),
								el( 'button', { type: 'button', class: 'cv-btn cv-btn-ghost cv-btn-xs', 'data-cvlms-file-remove': '', text: t.remove } ),
							] )
						);
					} );
				} );
			}

			if ( fileRemove ) {
				e.preventDefault();
				fileRemove.closest( 'li' ).remove();
			}
		} );

		// Typing a URL clears a previously chosen media-library video.
		document.addEventListener( 'input', function ( e ) {
			if ( e.target.matches( '[data-cvlms-video] input[type="url"]#cvlms-video-url' ) ) {
				var wrap = e.target.closest( '[data-cvlms-video]' );
				wrap.querySelector( '[data-cvlms-video-att]' ).value = '0';
			}
		} );
	}

	/* ------------------------------------------------------- small helpers */

	function initTabs() {
		document.querySelectorAll( '[data-cvlms-tabs]' ).forEach( function ( wrap ) {
			var buttons = wrap.querySelectorAll( '[data-cvlms-tab]' );
			var on = 'is-active cv:bg-white cv:text-cartvai-primary! cv:font-semibold cv:shadow-xs'.split( ' ' );
			var off = 'cv:bg-transparent cv:text-slate-600 cv:font-medium'.split( ' ' );
			buttons.forEach( function ( btn ) {
				btn.addEventListener( 'click', function () {
					var key = btn.getAttribute( 'data-cvlms-tab' );
					buttons.forEach( function ( b ) {
						var active = b === btn;
						b.setAttribute( 'aria-selected', active ? 'true' : 'false' );
						( active ? on : off ).forEach( function ( c ) {
							b.classList.add( c );
						} );
						( active ? off : on ).forEach( function ( c ) {
							b.classList.remove( c );
						} );
					} );
					wrap.querySelectorAll( '[data-cvlms-panel]' ).forEach( function ( p ) {
						p.hidden = p.getAttribute( 'data-cvlms-panel' ) !== key;
					} );
				} );
			} );
		} );
	}

	function initPricing() {
		var paid = document.querySelector( '[data-cvlms-paid]' );
		document.querySelectorAll( '[data-cvlms-choice] input[type="radio"]' ).forEach( function ( radio ) {
			radio.addEventListener( 'change', function () {
				document.querySelectorAll( '[data-cvlms-choice]' ).forEach( function ( label ) {
					var checked = label.querySelector( 'input' ).checked;
					label.classList.toggle( 'cv:border-cartvai-primary', checked );
					label.classList.toggle( 'cv:bg-blue-50/50', checked );
					label.classList.toggle( 'cv:border-slate-200', ! checked );
				} );
				if ( paid ) {
					paid.hidden = radio.value !== 'paid';
				}
			} );
		} );
	}

	function initListHelpers() {
		document.addEventListener( 'click', function ( e ) {
			var confirmEl = e.target.closest( '[data-cvlms-confirm]' );
			if ( confirmEl && ! window.confirm( confirmEl.getAttribute( 'data-cvlms-confirm' ) || t.confirmDelete ) ) {
				e.preventDefault();
				e.stopImmediatePropagation();
			}
		}, true );

		document.querySelectorAll( '[data-cvlms-check-all]' ).forEach( function ( master ) {
			var table = master.closest( 'table' );
			master.addEventListener( 'change', function () {
				table.querySelectorAll( 'tbody input[type="checkbox"]' ).forEach( function ( cb ) {
					cb.checked = master.checked;
				} );
			} );
		} );

		document.querySelectorAll( '[data-cvlms-override]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				btn.disabled = true;
				post( 'review_answer', {
					attempt_id: btn.getAttribute( 'data-attempt' ),
					answer_row_id: btn.getAttribute( 'data-cvlms-override' ),
					mark_correct: btn.getAttribute( 'data-mark' ),
				} )
					.then( function () {
						window.location.reload();
					} )
					.catch( function ( err ) {
						btn.disabled = false;
						fail( err );
					} );
			} );
		} );

		// Certificate template radios: highlight the chosen card.
		document.querySelectorAll( 'input[name="cvlms[cert_template]"]' ).forEach( function ( radio ) {
			radio.addEventListener( 'change', function () {
				document.querySelectorAll( 'input[name="cvlms[cert_template]"]' ).forEach( function ( r ) {
					var label = r.closest( 'label' );
					label.classList.toggle( 'cv:border-cartvai-primary', r.checked );
					label.classList.toggle( 'cv:bg-blue-50/50', r.checked );
					label.classList.toggle( 'cv:border-slate-200', ! r.checked );
				} );
			} );
		} );
	}

	function initUserSearch() {
		document.querySelectorAll( '[data-cvlms-user-search]' ).forEach( function ( input, n ) {
			var listId = 'cvlms-user-list-' + n;
			var datalist = el( 'datalist', { id: listId } );
			var timer;
			input.setAttribute( 'list', listId );
			input.setAttribute( 'autocomplete', 'off' );
			input.parentNode.appendChild( datalist );
			input.addEventListener( 'input', function () {
				clearTimeout( timer );
				var term = input.value.trim();
				if ( term.length < 2 || term.indexOf( '@' ) > 0 && /\.\w+$/.test( term ) ) {
					return;
				}
				timer = setTimeout( function () {
					post( 'user_search', { term: term } )
						.then( function ( d ) {
							datalist.innerHTML = '';
							d.users.forEach( function ( u ) {
								datalist.appendChild( el( 'option', { value: u.email, text: u.name } ) );
							} );
						} )
						.catch( function () {} );
				}, 250 );
			} );
		} );
	}


	/* ------------------------------------------------------ Tutor importer */

	function initImporter() {
		document.querySelectorAll( '[data-cvlms-import]' ).forEach( initImportBox );
	}

	function initImportBox( root ) {
		var action = root.getAttribute( 'data-cvlms-import' ) || 'tutor_import_step';
		var start = root.querySelector( '[data-cvlms-import-start]' );
		var backup = root.querySelector( '[data-cvlms-import-backup]' );
		var resume = root.querySelector( '[data-cvlms-import-resume]' );
		var box = root.querySelector( '[data-cvlms-import-progress]' );
		var bar = root.querySelector( '[data-cvlms-import-bar]' );
		var pct = root.querySelector( '[data-cvlms-import-percent]' );
		var cur = root.querySelector( '[data-cvlms-import-current]' );
		var keep = root.querySelector( '[data-cvlms-import-keepopen]' );
		var statsBox = root.querySelector( '[data-cvlms-import-stats]' );
		var logBox = root.querySelector( '[data-cvlms-import-log]' );
		var labelsEl = root.querySelector( '[data-cvlms-import-labels]' );
		var labels = labelsEl ? JSON.parse( labelsEl.getAttribute( 'data-cvlms-import-labels' ) || '{}' ) : {};
		var running = false;

		if ( backup && start ) {
			backup.addEventListener( 'change', function () {
				start.disabled = ! backup.checked;
			} );
		}

		function render( d ) {
			bar.style.width = d.percent + '%';
			pct.textContent = d.percent + '%';
			cur.textContent = d.status === 'done' ? t.importDone : d.current;
			statsBox.innerHTML = '';
			Object.keys( d.stats || {} ).forEach( function ( k ) {
				statsBox.appendChild(
					el( 'div', { class: 'cv:rounded-lg cv:bg-slate-50 cv:px-3 cv:py-2' }, [
						el( 'p', { class: 'cv:text-[11px] cv:text-slate-500 cv:m-0', text: labels[ k ] || k } ),
						el( 'p', { class: 'cv:text-sm cv:font-bold cv:text-slate-900 cv:m-0', text: Number( d.stats[ k ] ).toLocaleString() } ),
					] )
				);
			} );
			logBox.innerHTML = '';
			( d.log || [] ).forEach( function ( line ) {
				logBox.appendChild( el( 'li', { text: line } ) );
			} );
		}

		function step( payload, retries ) {
			running = true;
			window.onbeforeunload = function () {
				return true;
			};
			post( action, payload || {} )
				.then( function ( d ) {
					render( d );
					if ( d.status === 'running' ) {
						step( {}, 0 );
						return;
					}
					running = false;
					window.onbeforeunload = null;
					keep.hidden = true;
					if ( resume ) {
						resume.hidden = true;
					}
					toast( t.importDone );
				} )
				.catch( function ( err ) {
					if ( retries < 3 ) {
						setTimeout( function () {
							step( {}, retries + 1 );
						}, 3000 );
						return;
					}
					running = false;
					window.onbeforeunload = null;
					cur.textContent = t.importStopped;
					fail( err );
					if ( resume ) {
						resume.hidden = false;
					}
				} );
		}

		if ( start ) {
			start.addEventListener( 'click', function () {
				var payload = {};
				if ( root.querySelector( '[data-cvlms-import-course]' ) ) {
					var courses = Array.prototype.map.call( root.querySelectorAll( '[data-cvlms-import-course]:checked' ), function ( c ) {
						return c.value;
					} );
					if ( ! courses.length ) {
						fail( new Error( t.select ) );
						return;
					}
					payload.courses = courses.join( ',' );
				}
				root.querySelectorAll( '[data-cvlms-import-opt]' ).forEach( function ( o ) {
					payload[ o.getAttribute( 'data-cvlms-import-opt' ) ] = o.checked ? '1' : '';
				} );
				start.disabled = true;
				root.querySelectorAll( 'input' ).forEach( function ( i ) {
					i.disabled = true;
				} );
				box.hidden = false;
				step( payload, 0 );
			} );
		}
		if ( resume ) {
			resume.addEventListener( 'click', function () {
				if ( ! running ) {
					resume.hidden = true;
					step( {}, 0 );
				}
			} );
		}
	}

	/* ---------------------------------------------------------------- boot */

	function boot() {
		document.querySelectorAll( '[data-cvlms-builder]' ).forEach( function ( root ) {
			new Builder( root ); // eslint-disable-line no-new
		} );
		document.querySelectorAll( '[data-cvlms-questions]' ).forEach( function ( root ) {
			new Questions( root ); // eslint-disable-line no-new
		} );
		initTabs();
		initPricing();
		initMedia();
		initListHelpers();
		initUserSearch();
		initImporter();
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
