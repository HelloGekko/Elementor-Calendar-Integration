/**
 * Elementor Calendar Integration — front-end.
 *
 * Bouwt de stap-voor-stap boekingsflow en het beheerscherm
 * (annuleren/verzetten). Vanilla JS, geen afhankelijkheden.
 */
( function () {
	'use strict';

	var CFG = window.eciData || {};
	var I18N = CFG.i18n || {};

	/* ------------------------------------------------------------------ */
	/* Helpers                                                            */
	/* ------------------------------------------------------------------ */

	function el( tag, className, text ) {
		var node = document.createElement( tag );
		if ( className ) {
			node.className = className;
		}
		if ( undefined !== text && null !== text ) {
			node.textContent = text;
		}
		return node;
	}

	function clear( node ) {
		while ( node.firstChild ) {
			node.removeChild( node.firstChild );
		}
	}

	// Zet een breedte-percentage om naar een grid-span (12 kolommen).
	function widthToSpan( w ) {
		switch ( String( w ) ) {
			case '75': return 9;
			case '66': return 8;
			case '50': return 6;
			case '33': return 4;
			case '25': return 3;
			default: return 12;
		}
	}

	function setSpan( node, w ) {
		node.style.gridColumn = 'span ' + widthToSpan( w );
	}

	function toggleError( input, ok ) {
		if ( ! input ) {
			return;
		}
		if ( ok ) {
			input.classList.remove( 'has-error' );
		} else {
			input.classList.add( 'has-error' );
		}
	}

	function request( endpoint, payload ) {
		// Bewust géén X-WP-Nonce: de endpoints zijn publiek (bezoekers boeken
		// anoniem) en een verlopen nonce achter een pagina-cache zou anders
		// een 403 geven. Spambescherming loopt via het honeypot-veld.
		return fetch( CFG.rest + endpoint, {
			method: 'POST',
			credentials: 'omit',
			headers: {
				'Content-Type': 'application/json'
			},
			body: JSON.stringify( payload || {} )
		} ).then( function ( res ) {
			return res.json().catch( function () {
				return { success: false, message: I18N.generic_error };
			} );
		} ).catch( function () {
			return { success: false, message: I18N.generic_error };
		} );
	}

	var MONTHS_NL = [ 'januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december' ];
	var WEEKDAYS_NL = [ 'M', 'D', 'W', 'D', 'V', 'Z', 'Z' ]; // Maandag-eerst.

	function pad2( n ) {
		return ( n < 10 ? '0' : '' ) + n;
	}

	function ymd( y, m, d ) {
		return y + '-' + pad2( m ) + '-' + pad2( d );
	}

	// Weekdag van de 1e (0=maandag .. 6=zondag), via UTC om tijdzone-drift te vermijden.
	function firstWeekdayMondayFirst( y, m ) {
		var wd = new Date( Date.UTC( y, m - 1, 1 ) ).getUTCDay(); // 0=zo..6=za
		return ( wd + 6 ) % 7; // 0=ma..6=zo
	}

	function daysInMonth( y, m ) {
		return new Date( Date.UTC( y, m, 0 ) ).getUTCDate();
	}

	/**
	 * Bouw de Google-achtige planner: maandkalender + tijden van de gekozen dag.
	 *
	 * @param {Array}    days       Beschikbare dagen (met slots).
	 * @param {string}   today      Vandaag (YYYY-MM-DD).
	 * @param {Function} onPick     Callback(slot, day).
	 * @param {string}   emptyText  Tekst als er niets beschikbaar is.
	 * @return {HTMLElement}
	 */
	function buildScheduler( days, today, onPick, emptyText, timesLabel ) {
		var wrap = el( 'div', 'eci-scheduler' );

		if ( ! days.length ) {
			wrap.appendChild( el( 'div', 'eci-empty', emptyText ) );
			return wrap;
		}

		var map = {};
		days.forEach( function ( d ) {
			map[ d.date ] = d;
		} );

		var firstDate = days[ 0 ].date;
		var lastDate = days[ days.length - 1 ].date;
		var minY = parseInt( firstDate.slice( 0, 4 ), 10 );
		var minM = parseInt( firstDate.slice( 5, 7 ), 10 );
		var maxY = parseInt( lastDate.slice( 0, 4 ), 10 );
		var maxM = parseInt( lastDate.slice( 5, 7 ), 10 );

		var view = { y: minY, m: minM };
		var selected = firstDate;

		var cal = el( 'div', 'eci-cal' );
		var times = el( 'div', 'eci-cal-times' );
		wrap.appendChild( cal );
		wrap.appendChild( times );

		function monthValue( y, m ) {
			return y * 12 + m;
		}

		function renderTimes() {
			clear( times );
			var day = map[ selected ];
			if ( ! day ) {
				times.appendChild( el( 'div', 'eci-empty', emptyText ) );
				return;
			}
			if ( timesLabel ) {
				times.appendChild( el( 'div', 'eci-cal-times__label', timesLabel ) );
			}
			times.appendChild( el( 'div', 'eci-cal-times__date', day.label ) );
			var grid = el( 'div', 'eci-times-grid' );
			day.slots.forEach( function ( slot ) {
				var btn = el( 'button', 'eci-slot', slot.label );
				btn.type = 'button';
				btn.addEventListener( 'click', function () {
					grid.querySelectorAll( '.eci-slot' ).forEach( function ( s ) {
						s.classList.remove( 'is-selected' );
					} );
					btn.classList.add( 'is-selected' );
					onPick( slot, day );
				} );
				grid.appendChild( btn );
			} );
			times.appendChild( grid );
		}

		function renderCal() {
			clear( cal );

			// Kop met navigatie.
			var head = el( 'div', 'eci-cal__head' );
			var prev = el( 'button', 'eci-cal__nav', '‹' );
			prev.type = 'button';
			var title = el( 'div', 'eci-cal__title', MONTHS_NL[ view.m - 1 ] + ' ' + view.y );
			var next = el( 'button', 'eci-cal__nav', '›' );
			next.type = 'button';

			if ( monthValue( view.y, view.m ) <= monthValue( minY, minM ) ) {
				prev.disabled = true;
			}
			if ( monthValue( view.y, view.m ) >= monthValue( maxY, maxM ) ) {
				next.disabled = true;
			}
			prev.addEventListener( 'click', function () {
				view.m--; if ( view.m < 1 ) { view.m = 12; view.y--; }
				renderCal();
			} );
			next.addEventListener( 'click', function () {
				view.m++; if ( view.m > 12 ) { view.m = 1; view.y++; }
				renderCal();
			} );
			head.appendChild( prev );
			head.appendChild( title );
			head.appendChild( next );
			cal.appendChild( head );

			// Grid.
			var grid = el( 'div', 'eci-cal__grid' );
			WEEKDAYS_NL.forEach( function ( wd ) {
				grid.appendChild( el( 'span', 'eci-cal__wd', wd ) );
			} );

			var offset = firstWeekdayMondayFirst( view.y, view.m );
			for ( var i = 0; i < offset; i++ ) {
				grid.appendChild( el( 'span', 'eci-cal__blank' ) );
			}

			var total = daysInMonth( view.y, view.m );
			for ( var d = 1; d <= total; d++ ) {
				var date = ymd( view.y, view.m, d );
				var cell = el( 'button', 'eci-cal__day', String( d ) );
				cell.type = 'button';

				if ( date === today ) {
					cell.classList.add( 'is-today' );
				}

				if ( map[ date ] ) {
					cell.classList.add( 'is-available' );
					if ( date === selected ) {
						cell.classList.add( 'is-selected' );
					}
					( function ( dt ) {
						cell.addEventListener( 'click', function () {
							selected = dt;
							renderCal();
							renderTimes();
						} );
					} )( date );
				} else {
					cell.classList.add( 'is-disabled' );
					cell.disabled = true;
				}
				grid.appendChild( cell );
			}
			cal.appendChild( grid );
		}

		renderCal();
		renderTimes();
		return wrap;
	}

	/* ------------------------------------------------------------------ */
	/* Booking flow                                                       */
	/* ------------------------------------------------------------------ */

	function BookingWidget( root, data ) {
		this.root = root;
		this.data = data;
		this.texts = data.texts || {};
		this.selected = null;
		this.render();
	}

	BookingWidget.prototype.t = function ( key, fallback ) {
		return ( this.texts[ key ] !== undefined && this.texts[ key ] !== '' ) ? this.texts[ key ] : ( fallback || '' );
	};

	BookingWidget.prototype.render = function () {
		clear( this.root );

		var showHeading = this.texts.show_heading !== false;
		if ( showHeading && ( this.t( 'heading' ) || this.t( 'intro' ) ) ) {
			var header = el( 'div', 'eci-header' );
			if ( this.t( 'heading' ) ) {
				header.appendChild( el( 'h3', 'eci-title', this.t( 'heading' ) ) );
			}
			if ( this.t( 'intro' ) ) {
				header.appendChild( el( 'p', 'eci-intro', this.t( 'intro' ) ) );
			}
			this.root.appendChild( header );
		}

		this.stage = el( 'div', 'eci-stage' );
		this.root.appendChild( this.stage );
		this.start();
	};

	BookingWidget.prototype.start = function () {
		var types = this.data.types || [];
		if ( types.length > 1 ) {
			this.showTypes();
		} else {
			this.appt = types.length === 1 ? types[ 0 ] : null;
			this.showSlots();
		}
	};

	BookingWidget.prototype.meetEnabled = function () {
		if ( this.appt ) {
			return 'online' === this.appt.mode;
		}
		return !! this.data.meet;
	};

	// Toon een view zonder animatie.
	BookingWidget.prototype.mountView = function ( node ) {
		clear( this.stage );
		node.style.cssText = '';
		this.stage.appendChild( node );
		this.currentView = node;
	};

	// Wissel naar een view met een slide (forward = van rechts, backward = van links).
	BookingWidget.prototype.transitionTo = function ( node, dir ) {
		var self = this;
		var stage = this.stage;
		var oldNode = this.currentView;

		var reduced = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		if ( ! oldNode || reduced ) {
			this.mountView( node );
			return;
		}

		var enterFrom = 'backward' === dir ? '-100%' : '100%';
		var oldExit = 'backward' === dir ? '100%' : '-100%';

		// position:relative + overflow:hidden staan permanent op .eci-stage
		// (zie booking.css), zodat een view nooit buiten de container kan
		// uitbreken. Hier alleen de hoogte animeren.
		var oldH = stage.offsetHeight;

		node.style.cssText = '';
		node.style.position = 'absolute';
		node.style.top = '0';
		node.style.left = '0';
		node.style.right = '0';
		node.style.transform = 'translateX(' + enterFrom + ')';
		node.style.transition = 'none';
		stage.appendChild( node );
		var newH = node.offsetHeight;

		oldNode.style.position = 'absolute';
		oldNode.style.top = '0';
		oldNode.style.left = '0';
		oldNode.style.right = '0';
		oldNode.style.transform = 'translateX(0)';
		oldNode.style.transition = 'none';
		oldNode.style.willChange = 'transform';

		stage.style.height = oldH + 'px';
		void stage.offsetHeight; // reflow

		var dur = '0.32s';
		node.style.transition = 'transform ' + dur + ' ease';
		oldNode.style.transition = 'transform ' + dur + ' ease, opacity ' + dur + ' ease';
		stage.style.transition = 'height ' + dur + ' ease';

		node.style.transform = 'translateX(0)';
		oldNode.style.transform = 'translateX(' + oldExit + ')';
		oldNode.style.opacity = '0';
		stage.style.height = newH + 'px';

		var finished = false;
		var done = function () {
			if ( finished ) {
				return;
			}
			finished = true;
			node.removeEventListener( 'transitionend', onEnd );
			if ( oldNode.parentNode ) {
				oldNode.parentNode.removeChild( oldNode );
			}
			oldNode.style.cssText = '';
			node.style.cssText = '';
			stage.style.height = '';
			stage.style.transition = '';
			self.currentView = node;
		};
		var onEnd = function ( e ) {
			if ( e.target === node && 'transform' === e.propertyName ) {
				done();
			}
		};
		node.addEventListener( 'transitionend', onEnd );
		window.setTimeout( done, 480 );
	};

	BookingWidget.prototype.goForm = function ( slot, day ) {
		this.selected = { start: slot.start, dayLabel: day.label, timeLabel: slot.label };
		this.transitionTo( this.buildForm(), 'forward' );
	};

	BookingWidget.prototype.goBackToPicker = function () {
		if ( this.pickerView ) {
			this.transitionTo( this.pickerView, 'backward' );
		} else {
			this.showSlots();
		}
	};

	BookingWidget.prototype.showTypes = function () {
		var self = this;
		var view = el( 'div', 'eci-view' );
		view.appendChild( el( 'p', 'eci-label', this.data.types_label || 'Kies het type afspraak' ) );

		var list = el( 'div', 'eci-types' );
		var typeCount = ( this.data.types || [] ).length;
		if ( typeCount > 0 ) {
			list.style.gridTemplateColumns = 'repeat(' + typeCount + ', minmax(0, 1fr))';
		}
		( this.data.types || [] ).forEach( function ( t ) {
			var btn = el( 'button', 'eci-type' );
			btn.type = 'button';
			btn.appendChild( el( 'span', 'eci-type__label', t.label ) );
			var sub = 'online' === t.mode ? 'Online' : ( 'phone' === t.mode ? 'Telefonisch' : 'Op locatie' );
			btn.appendChild( el( 'span', 'eci-type__sub', sub ) );
			btn.addEventListener( 'click', function () {
				self.appt = t;
				self.pickerView = null; // Nieuw type = nieuwe beschikbaarheid.
				self.showSlots( 'forward' );
			} );
			list.appendChild( btn );
		} );
		view.appendChild( list );

		if ( this.currentView ) {
			this.transitionTo( view, 'backward' );
		} else {
			this.mountView( view );
		}
	};

	BookingWidget.prototype.showSlots = function ( dir ) {
		var self = this;
		var view = el( 'div', 'eci-view' );

		if ( ( this.data.types || [] ).length > 1 ) {
			var back = el( 'button', 'eci-back' );
			back.type = 'button';
			back.appendChild( el( 'span', 'eci-back__icon', '‹' ) );
			back.appendChild( el( 'span', '', ' ' + this.t( 'back_label', 'Terug' ) ) );
			back.addEventListener( 'click', function () {
				self.showTypes();
			} );
			view.appendChild( back );
		}

		view.appendChild( el( 'p', 'eci-label', this.t( 'step_date_label', 'Kies een dag' ) ) );

		var loading = el( 'div', 'eci-loading' );
		loading.appendChild( el( 'span', 'eci-spinner' ) );
		loading.appendChild( el( 'span', '', this.t( 'loading_text', 'Laden…' ) ) );
		view.appendChild( loading );

		this.pickerView = view;

		if ( this.currentView ) {
			this.transitionTo( view, dir || 'backward' );
		} else {
			this.mountView( view );
		}

		request( '/slots', {
			account_id: this.data.account,
			config: this.data.config
		} ).then( function ( res ) {
			if ( loading.parentNode ) {
				loading.parentNode.removeChild( loading );
			}
			if ( ! res.success ) {
				view.appendChild( el( 'div', 'eci-error', res.message || I18N.generic_error ) );
				return;
			}
			var picker = buildScheduler(
				res.days || [],
				res.today || '',
				function ( slot, day ) {
					self.goForm( slot, day );
				},
				self.t( 'no_slots_text', 'Geen beschikbare tijden.' ),
				self.t( 'step_time_label', 'Kies een tijd' )
			);
			view.appendChild( picker );
		} );
	};

	BookingWidget.prototype.buildForm = function () {
		var self = this;
		var view = el( 'div', 'eci-view' );

		var back = el( 'button', 'eci-back' );
		back.type = 'button';
		back.appendChild( el( 'span', 'eci-back__icon', '‹' ) );
		back.appendChild( el( 'span', '', ' ' + this.t( 'back_label', 'Terug' ) ) );
		back.addEventListener( 'click', function () {
			self.goBackToPicker();
		} );
		view.appendChild( back );

		// Twee kolommen: links de samenvatting (waar de kalender stond),
		// rechts het formulier. Stapelt op smalle schermen.
		var layout = el( 'div', 'eci-form-layout' );
		var aside = el( 'div', 'eci-form-aside' );
		aside.appendChild( this.summaryBox() );
		layout.appendChild( aside );

		var form = el( 'form', 'eci-form' );
		form.noValidate = true;

		( this.data.fields || [] ).forEach( function ( f ) {
			form.appendChild( self.renderField( f ) );
		} );

		// Adresvelden bij "op locatie" met adres-aanvraag.
		if ( this.appt && 'in_person' === this.appt.mode && this.appt.ask_address ) {
			form.appendChild( this.addrField( 'street', this.t( 'addr_street_label', 'Straat en huisnummer' ), true, '100' ) );
			form.appendChild( this.addrField( 'zip', this.t( 'addr_zip_label', 'Postcode' ), true, '50' ) );
			form.appendChild( this.addrField( 'city', this.t( 'addr_city_label', 'Plaats' ), true, '50' ) );
		}

		var hp = el( 'input' );
		hp.type = 'text';
		hp.name = 'website';
		hp.className = 'eci-hp';
		hp.tabIndex = -1;
		hp.setAttribute( 'autocomplete', 'off' );
		hp.setAttribute( 'aria-hidden', 'true' );
		form.appendChild( hp );

		var msg = el( 'div', 'eci-form__msg' );
		msg.style.gridColumn = 'span 12';
		form.appendChild( msg );

		var submit = el( 'button', 'eci-btn eci-btn--primary eci-btn--block' );
		submit.type = 'submit';
		submit.style.gridColumn = 'span 12';
		var txtSpan = el( 'span', 'eci-btn__text', this.t( 'submit_label', 'Bevestigen' ) );
		if ( this.data.btn_icon ) {
			var iconSpan = el( 'span', 'eci-btn__icon' );
			iconSpan.innerHTML = this.data.btn_icon;
			if ( 'before' === this.data.btn_icon_pos ) {
				submit.appendChild( iconSpan );
				submit.appendChild( txtSpan );
			} else {
				submit.appendChild( txtSpan );
				submit.appendChild( iconSpan );
			}
		} else {
			submit.appendChild( txtSpan );
		}
		form.appendChild( submit );

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			self.submit( form, submit, msg, hp );
		} );

		layout.appendChild( form );
		view.appendChild( layout );
		return view;
	};

	BookingWidget.prototype.summaryBox = function () {
		var box = el( 'div', 'eci-summary' );
		if ( this.texts.show_summary_icon ) {
			box.appendChild( el( 'span', 'eci-summary__icon', '🗓' ) );
		}
		var txt = el( 'span', 'eci-summary__text' );
		var title = this.data.service;
		if ( this.appt ) {
			title += ' · ' + this.appt.label;
		}
		txt.appendChild( el( 'strong', '', title ) );
		txt.appendChild( el( 'span', '', this.selected.dayLabel + ' · ' + this.selected.timeLabel ) );
		box.appendChild( txt );
		return box;
	};

	// Render één veld (uniform: naam/e-mail/telefoon/tekst/tekstvak/keuzelijst/checkbox).
	BookingWidget.prototype.renderField = function ( f ) {
		var showLabels = this.texts.show_labels !== false;
		var showReq = this.texts.show_required !== false;
		var reqMark = ( f.required && showReq ) ? ' *' : '';

		var wrap = el( 'div', 'eci-field' );
		// Kolombreedte komt via Elementor's responsive CSS op deze class
		// (desktop/tablet/mobiel), niet via een vaste inline-breedte.
		if ( f.item_id ) {
			wrap.classList.add( 'elementor-repeater-item-' + f.item_id );
		}
		var lab = el( 'label', 'eci-field__label', f.label );
		if ( reqMark ) {
			lab.appendChild( el( 'span', 'eci-req', ' *' ) );
		}
		var control;

		if ( 'textarea' === f.type ) {
			control = el( 'textarea', 'eci-input' );
			if ( f.placeholder ) {
				control.placeholder = f.placeholder;
			}
		} else if ( 'select' === f.type ) {
			control = el( 'select', 'eci-input' );
			control.appendChild( el( 'option', '', f.placeholder || '—' ) );
			( f.options || [] ).forEach( function ( opt ) {
				var o = el( 'option', '', opt );
				o.value = opt;
				control.appendChild( o );
			} );
		} else if ( 'checkbox' === f.type ) {
			wrap.className = 'eci-field eci-field--check';
			control = el( 'input' );
			control.type = 'checkbox';
			control.value = '1';
		} else {
			control = el( 'input', 'eci-input' );
			control.type = ( 'email' === f.type ) ? 'email' : ( 'tel' === f.type ? 'tel' : 'text' );
			if ( f.placeholder ) {
				control.placeholder = f.placeholder;
			}
		}

		control.dataset.eciKey = f.key;
		control.dataset.eciType = f.type;
		if ( f.required ) {
			control.dataset.required = '1';
		}

		if ( 'checkbox' === f.type ) {
			var row = el( 'label', 'eci-check' );
			row.appendChild( control );
			row.appendChild( el( 'span', '', f.label + reqMark ) );
			clear( wrap );
			wrap.appendChild( row );
		} else {
			if ( showLabels ) {
				wrap.appendChild( lab );
			}
			wrap.appendChild( control );
		}
		return wrap;
	};

	BookingWidget.prototype.addrField = function ( key, label, required, width ) {
		var wrap = el( 'div', 'eci-field eci-field--addr' );
		setSpan( wrap, width );
		var lab = el( 'label', 'eci-field__label', label );
		if ( required ) {
			lab.appendChild( el( 'span', 'eci-req', ' *' ) );
		}
		wrap.appendChild( lab );
		var input = el( 'input', 'eci-input' );
		input.type = 'text';
		input.dataset.eciAddr = key;
		if ( required ) {
			input.dataset.required = '1';
		}
		wrap.appendChild( input );
		return wrap;
	};

	BookingWidget.prototype.collect = function ( form ) {
		var fields = {};
		var valid = true;

		form.querySelectorAll( '[data-eci-key]' ).forEach( function ( input ) {
			var val = ( 'checkbox' === input.type ) ? ( input.checked ? '1' : '' ) : input.value.trim();
			fields[ input.dataset.eciKey ] = val;
			var ok = ! ( input.dataset.required && '' === val );
			if ( 'email' === input.dataset.eciType && '' !== val ) {
				ok = ok && /.+@.+\..+/.test( val );
			}
			toggleError( input, ok );
			if ( ! ok ) {
				valid = false;
			}
		} );

		var address = {};
		form.querySelectorAll( '[data-eci-addr]' ).forEach( function ( input ) {
			var val = input.value.trim();
			address[ input.dataset.eciAddr ] = val;
			var ok = ! ( input.dataset.required && '' === val );
			toggleError( input, ok );
			if ( ! ok ) {
				valid = false;
			}
		} );

		return { fields: fields, address: address, valid: valid };
	};

	BookingWidget.prototype.submit = function ( form, submit, msg, hp ) {
		var self = this;
		var collected = this.collect( form );
		msg.textContent = '';
		msg.className = 'eci-form__msg';

		if ( ! collected.valid ) {
			msg.textContent = I18N.required || 'Vul de verplichte velden in.';
			msg.className = 'eci-form__msg eci-error';
			return;
		}

		submit.disabled = true;
		var txtEl = submit.querySelector( '.eci-btn__text' ) || submit;
		var original = txtEl.textContent;
		txtEl.textContent = I18N.sending || 'Versturen…';

		request( '/book', {
			post_id: this.data.post || 0,
			element_id: this.data.el || '',
			account_id: this.data.account,
			start: this.selected.start,
			duration: this.data.duration,
			service_title: this.data.service,
			add_meet: this.meetEnabled(),
			fields: collected.fields,
			field_config: this.data.fields || [],
			config: this.data.config,
			types: this.data.types || [],
			types_sig: this.data.types_sig || '',
			type_key: this.appt ? this.appt.key : '',
			address: collected.address || {},
			email: this.data.email,
			email_sig: this.data.email_sig,
			website: hp.value,
			source_url: window.location.href
		} ).then( function ( res ) {
			if ( ! res.success ) {
				submit.disabled = false;
				txtEl.textContent = original;
				msg.textContent = res.message || I18N.generic_error;
				msg.className = 'eci-form__msg eci-error';
				return;
			}
			self.trackConversion( function () {
				// Redirect indien ingesteld.
				if ( self.data.redirect ) {
					window.location.href = self.data.redirect;
					return;
				}
				self.goSuccess( res.booking );
			} );
		} );
	};

	/**
	 * GA4-conversie: push het geconfigureerde event naar de GTM-dataLayer of
	 * rechtstreeks via gtag.js, op het moment dat de boeking gelukt is.
	 * Roept `then` aan zodra het event onderweg is; bij een redirect wachten
	 * we kort op GTM (eventCallback) zodat de hit de navigatie overleeft.
	 */
	BookingWidget.prototype.trackConversion = function ( then ) {
		var ga4 = this.data.ga4;
		if ( ! ga4 || ! ga4.event ) {
			then();
			return;
		}

		var params = {
			service_title: this.data.service || '',
			booking_widget_id: this.data.el || ''
		};
		if ( this.appt && this.appt.label ) {
			params.appointment_type = this.appt.label;
		}
		if ( this.selected && this.selected.start ) {
			params.booking_start = this.selected.start;
		}
		if ( 'number' === typeof ga4.value && isFinite( ga4.value ) ) {
			params.value = ga4.value;
			params.currency = ga4.currency || 'EUR';
		}
		if ( ga4.params ) {
			for ( var key in ga4.params ) {
				if ( Object.prototype.hasOwnProperty.call( ga4.params, key ) ) {
					params[ key ] = ga4.params[ key ];
				}
			}
		}

		var mode = ga4.mode || 'auto';
		if ( 'auto' === mode ) {
			if ( window.google_tag_manager ) {
				mode = 'datalayer';
			} else if ( 'function' === typeof window.gtag ) {
				mode = 'gtag';
			} else {
				// GTM laadt mogelijk nog; pushes wachten netjes in de array.
				mode = 'datalayer';
			}
		}

		var debug = function () {
			if ( ga4.debug && window.console && window.console.info ) {
				window.console.info( '[ECI GA4] Event "' + ga4.event + '" via ' + mode, params );
			}
		};

		if ( 'gtag' === mode && 'function' === typeof window.gtag ) {
			// Beacon-transport overleeft een directe redirect naar een bedankpagina.
			params.transport_type = 'beacon';
			window.gtag( 'event', ga4.event, params );
			debug();
			then();
			return;
		}

		mode = 'datalayer';
		window.dataLayer = window.dataLayer || [];

		var payload = { event: ga4.event };
		for ( var p in params ) {
			if ( Object.prototype.hasOwnProperty.call( params, p ) ) {
				payload[ p ] = params[ p ];
			}
		}

		if ( this.data.redirect ) {
			// Wacht tot GTM de tags heeft afgevuurd (of de time-out verstrijkt)
			// voordat de redirect de pagina verlaat; anders kan de hit verloren gaan.
			var finished = false;
			var done = function () {
				if ( finished ) {
					return;
				}
				finished = true;
				then();
			};
			payload.eventCallback = done;
			payload.eventTimeout = 800;
			window.dataLayer.push( payload );
			debug();
			window.setTimeout( done, 1000 ); // Vangnet als GTM ontbreekt of traag is.
			return;
		}

		window.dataLayer.push( payload );
		debug();
		then();
	};

	BookingWidget.prototype.goSuccess = function ( booking ) {
		this.transitionTo( this.buildSuccess( booking ), 'forward' );
	};

	BookingWidget.prototype.buildSuccess = function ( booking ) {
		var view = el( 'div', 'eci-view' );
		var box = el( 'div', 'eci-success' );
		box.appendChild( el( 'div', 'eci-success__icon', '✓' ) );
		box.appendChild( el( 'h4', 'eci-success__title', this.t( 'success_title', 'Bevestigd!' ) ) );
		box.appendChild( this.summaryBox() );
		if ( this.t( 'success_message' ) ) {
			box.appendChild( el( 'p', 'eci-success__msg', this.t( 'success_message' ) ) );
		}
		if ( booking && booking.meeting_url ) {
			var link = el( 'a', 'eci-btn eci-btn--primary', I18N.join || 'Online deelnemen' );
			link.href = booking.meeting_url;
			link.target = '_blank';
			link.rel = 'noopener';
			box.appendChild( link );
		}
		view.appendChild( box );
		return view;
	};

	/* ------------------------------------------------------------------ */
	/* Manage flow                                                        */
	/* ------------------------------------------------------------------ */

	function ManageWidget( root, data ) {
		this.root = root;
		this.data = data;
		this.render();
	}

	ManageWidget.prototype.render = function () {
		clear( this.root );

		var box = el( 'div', 'eci-summary' );
		var txt = el( 'span', 'eci-summary__text' );
		txt.appendChild( el( 'strong', '', this.data.service ) );
		txt.appendChild( el( 'span', '', this.data.when ) );
		box.appendChild( txt );
		this.root.appendChild( box );

		this.msg = el( 'div', 'eci-form__msg' );
		this.root.appendChild( this.msg );

		if ( 'cancelled' === this.data.status ) {
			this.root.appendChild( el( 'div', 'eci-empty', I18N.cancelled || 'Deze afspraak is geannuleerd.' ) );
			return;
		}

		if ( this.data.meeting ) {
			var p = el( 'p', 'eci-meeting' );
			p.appendChild( el( 'span', '', ( I18N.join || 'Online deelnemen' ) + ': ' ) );
			var link = el( 'a', 'eci-link', this.data.meeting );
			link.href = this.data.meeting;
			link.target = '_blank';
			link.rel = 'noopener';
			p.appendChild( link );
			this.root.appendChild( p );
		}

		this.actions = el( 'div', 'eci-actions' );
		this.root.appendChild( this.actions );
		this.renderActions();
	};

	ManageWidget.prototype.renderActions = function () {
		var self = this;
		clear( this.actions );

		var resBtn = el( 'button', 'eci-btn eci-btn--primary', I18N.reschedule || 'Verzetten' );
		resBtn.type = 'button';
		resBtn.addEventListener( 'click', function () {
			self.showReschedule();
		} );

		var cancelBtn = el( 'button', 'eci-btn eci-btn--ghost', I18N.cancel || 'Annuleren' );
		cancelBtn.type = 'button';
		cancelBtn.addEventListener( 'click', function () {
			if ( ! window.confirm( I18N.cancel_confirm || 'Weet je het zeker?' ) ) {
				return;
			}
			cancelBtn.disabled = true;
			request( '/cancel', { token: self.data.token } ).then( function ( res ) {
				cancelBtn.disabled = false;
				if ( ! res.success ) {
					self.setMsg( res.message, true );
					return;
				}
				self.data.status = 'cancelled';
				self.render();
			} );
		} );

		this.actions.appendChild( resBtn );
		this.actions.appendChild( cancelBtn );
	};

	ManageWidget.prototype.showReschedule = function () {
		var self = this;
		clear( this.actions );
		this.setMsg( '' );

		var loading = el( 'div', 'eci-loading' );
		loading.appendChild( el( 'span', 'eci-spinner' ) );
		loading.appendChild( el( 'span', '', I18N.loading || 'Laden…' ) );
		this.actions.appendChild( loading );

		request( '/slots', {
			account_id: this.data.account,
			config: this.data.config
		} ).then( function ( res ) {
			if ( loading.parentNode ) {
				self.actions.removeChild( loading );
			}
			if ( ! res.success ) {
				self.setMsg( res.message, true );
				return;
			}
			var picker = buildScheduler(
				res.days || [],
				res.today || '',
				function ( slot ) {
					self.doReschedule( slot.start );
				},
				'Geen beschikbare tijden.',
				I18N.choose_new || 'Kies een nieuw moment'
			);
			self.actions.appendChild( picker );
		} );
	};

	ManageWidget.prototype.doReschedule = function ( start ) {
		var self = this;
		this.setMsg( '' );
		request( '/reschedule', { token: this.data.token, start: start } ).then( function ( res ) {
			if ( ! res.success ) {
				self.setMsg( res.message, true );
				return;
			}
			self.setMsg( res.message, false );
			window.setTimeout( function () {
				window.location.reload();
			}, 1500 );
		} );
	};

	ManageWidget.prototype.setMsg = function ( text, isError ) {
		this.msg.textContent = text || '';
		this.msg.className = 'eci-form__msg' + ( isError ? ' eci-error' : ( text ? ' eci-ok' : '' ) );
	};

	/* ------------------------------------------------------------------ */
	/* Init                                                               */
	/* ------------------------------------------------------------------ */

	function parse( raw ) {
		try {
			return JSON.parse( raw );
		} catch ( e ) {
			return null;
		}
	}

	function isElementorEditMode() {
		return !! ( window.elementorFrontend && window.elementorFrontend.isEditMode && window.elementorFrontend.isEditMode() );
	}

	function initNode( node ) {
		if ( node.dataset.eciInit ) {
			return;
		}
		// In de Elementor-editor tonen we de statische server-preview (het
		// volledige formulier) zodat alles live te stylen is; niet de live flow.
		if ( isElementorEditMode() && node.hasAttribute( 'data-eci' ) ) {
			return;
		}
		node.dataset.eciInit = '1';
		if ( node.hasAttribute( 'data-eci' ) ) {
			var d = parse( node.getAttribute( 'data-eci' ) );
			if ( d ) {
				new BookingWidget( node, d );
			}
		} else if ( node.hasAttribute( 'data-eci-manage' ) ) {
			var m = parse( node.getAttribute( 'data-eci-manage' ) );
			if ( m ) {
				new ManageWidget( node, m );
			}
		}
	}

	function init() {
		document.querySelectorAll( '.eci-booking[data-eci], .eci-booking[data-eci-manage]' ).forEach( initNode );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}

	if ( window.elementorFrontend && window.elementorFrontend.hooks ) {
		window.elementorFrontend.hooks.addAction( 'frontend/element_ready/eci_booking.default', function ( $scope ) {
			var node = $scope && $scope[ 0 ] ? $scope[ 0 ].querySelector( '.eci-booking[data-eci]' ) : null;
			if ( node ) {
				initNode( node );
			}
		} );
	}
} )();
