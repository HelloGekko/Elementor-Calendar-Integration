/**
 * Elementor Calendar Integration — front-end.
 *
 * Bouwt de stap-voor-stap boekingsflow en het beheerscherm
 * (annuleren/verzetten) op basis van de data-attributen die de widget
 * en de shortcode meegeven.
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

	function request( endpoint, payload ) {
		return fetch( CFG.rest + endpoint, {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': CFG.nonce || ''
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

	function fmtSummary( service, dayLabel, timeLabel ) {
		return service + ' — ' + dayLabel + ', ' + timeLabel;
	}

	/* ------------------------------------------------------------------ */
	/* Booking flow                                                       */
	/* ------------------------------------------------------------------ */

	function BookingWidget( root, data ) {
		this.root = root;
		this.data = data;
		this.texts = data.texts || {};
		this.selected = null; // { start, dayLabel, timeLabel }
		this.render();
	}

	BookingWidget.prototype.t = function ( key, fallback ) {
		return ( this.texts[ key ] !== undefined && this.texts[ key ] !== '' ) ? this.texts[ key ] : ( fallback || '' );
	};

	BookingWidget.prototype.render = function () {
		clear( this.root );

		if ( this.t( 'heading' ) ) {
			this.root.appendChild( el( 'h3', 'eci-title', this.t( 'heading' ) ) );
		}
		if ( this.t( 'intro' ) ) {
			this.root.appendChild( el( 'p', 'eci-intro', this.t( 'intro' ) ) );
		}

		this.stage = el( 'div', 'eci-stage' );
		this.root.appendChild( this.stage );

		this.showSlots();
	};

	BookingWidget.prototype.showSlots = function () {
		var self = this;
		clear( this.stage );
		this.stage.appendChild( el( 'p', 'eci-label', this.t( 'step_date_label', 'Kies een dag' ) ) );

		var loading = el( 'div', 'eci-loading', this.t( 'loading_text', 'Laden…' ) );
		this.stage.appendChild( loading );

		request( '/slots', {
			account_id: this.data.account,
			config: this.data.config
		} ).then( function ( res ) {
			self.stage.removeChild( loading );
			if ( ! res.success ) {
				self.stage.appendChild( el( 'div', 'eci-error', res.message || I18N.generic_error ) );
				return;
			}
			self.renderDays( res.days || [] );
		} );
	};

	BookingWidget.prototype.renderDays = function ( days ) {
		var self = this;
		if ( ! days.length ) {
			this.stage.appendChild( el( 'div', 'eci-empty', this.t( 'no_slots_text', 'Geen beschikbare tijden.' ) ) );
			return;
		}

		var wrap = el( 'div', 'eci-days' );

		days.forEach( function ( day, index ) {
			var dayEl = el( 'div', 'eci-day' );
			var head = el( 'button', 'eci-day__toggle' );
			head.type = 'button';
			head.appendChild( el( 'span', 'eci-day__label', day.label ) );
			head.appendChild( el( 'span', 'eci-day__count', String( day.slots.length ) ) );

			var slotsWrap = el( 'div', 'eci-slots' );
			if ( 0 !== index ) {
				slotsWrap.style.display = 'none';
			}

			head.addEventListener( 'click', function () {
				var open = 'none' !== slotsWrap.style.display;
				slotsWrap.style.display = open ? 'none' : '';
				dayEl.classList.toggle( 'is-open', ! open );
			} );

			day.slots.forEach( function ( slot ) {
				var btn = el( 'button', 'eci-slot', slot.label );
				btn.type = 'button';
				btn.addEventListener( 'click', function () {
					self.selected = {
						start: slot.start,
						dayLabel: day.label,
						timeLabel: slot.label
					};
					self.showForm();
				} );
				slotsWrap.appendChild( btn );
			} );

			dayEl.appendChild( head );
			dayEl.appendChild( slotsWrap );
			if ( 0 === index ) {
				dayEl.classList.add( 'is-open' );
			}
			wrap.appendChild( dayEl );
		} );

		this.stage.appendChild( wrap );
	};

	BookingWidget.prototype.showForm = function () {
		var self = this;
		clear( this.stage );

		var back = el( 'button', 'eci-back', '‹ ' + this.t( 'back_label', 'Terug' ) );
		back.type = 'button';
		back.addEventListener( 'click', function () {
			self.showSlots();
		} );
		this.stage.appendChild( back );

		this.stage.appendChild( el( 'div', 'eci-summary', fmtSummary( this.data.service, this.selected.dayLabel, this.selected.timeLabel ) ) );

		var form = el( 'form', 'eci-form' );
		form.noValidate = true;

		// Kernvelden.
		form.appendChild( this.field( 'name', this.t( 'name_label', 'Naam' ), 'text', true ) );
		form.appendChild( this.field( 'email', this.t( 'email_label', 'E-mailadres' ), 'email', true ) );
		if ( this.texts.show_phone ) {
			form.appendChild( this.field( 'phone', this.t( 'phone_label', 'Telefoon' ), 'tel', !! this.texts.require_phone ) );
		}

		// Extra velden.
		( this.data.fields || [] ).forEach( function ( f ) {
			form.appendChild( self.customField( f ) );
		} );

		// Honeypot.
		var hp = el( 'input' );
		hp.type = 'text';
		hp.name = 'website';
		hp.className = 'eci-hp';
		hp.tabIndex = -1;
		hp.setAttribute( 'autocomplete', 'off' );
		hp.setAttribute( 'aria-hidden', 'true' );
		form.appendChild( hp );

		var msg = el( 'div', 'eci-form__msg' );
		form.appendChild( msg );

		var submit = el( 'button', 'eci-btn eci-btn--primary', this.t( 'submit_label', 'Bevestigen' ) );
		submit.type = 'submit';
		form.appendChild( submit );

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			self.submit( form, submit, msg, hp );
		} );

		this.stage.appendChild( form );
	};

	BookingWidget.prototype.field = function ( name, label, type, required ) {
		var wrap = el( 'label', 'eci-field' );
		var span = el( 'span', 'eci-field__label', label );
		if ( required ) {
			span.appendChild( el( 'span', 'eci-req', ' *' ) );
		}
		wrap.appendChild( span );
		var input = el( 'input', 'eci-input' );
		input.type = type;
		input.name = name;
		input.dataset.eciField = name;
		if ( required ) {
			input.dataset.required = '1';
		}
		wrap.appendChild( input );
		return wrap;
	};

	BookingWidget.prototype.customField = function ( f ) {
		var wrap = el( 'label', 'eci-field' );
		var span = el( 'span', 'eci-field__label', f.label );
		if ( f.required ) {
			span.appendChild( el( 'span', 'eci-req', ' *' ) );
		}
		var control;

		if ( 'textarea' === f.type ) {
			control = el( 'textarea', 'eci-input' );
		} else if ( 'select' === f.type ) {
			control = el( 'select', 'eci-input' );
			control.appendChild( el( 'option', '', '—' ) );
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
			control.type = ( 'email' === f.type || 'tel' === f.type ) ? f.type : 'text';
		}

		control.dataset.eciCustom = f.key;
		if ( f.required ) {
			control.dataset.required = '1';
		}

		if ( 'checkbox' === f.type ) {
			wrap.appendChild( control );
			wrap.appendChild( span );
		} else {
			wrap.appendChild( span );
			wrap.appendChild( control );
		}
		return wrap;
	};

	BookingWidget.prototype.collect = function ( form ) {
		var core = {};
		var fields = {};
		var valid = true;

		form.querySelectorAll( '[data-eci-field]' ).forEach( function ( input ) {
			var val = input.value.trim();
			core[ input.dataset.eciField ] = val;
			toggleError( input, ! ( input.dataset.required && '' === val ) );
			if ( input.dataset.required && '' === val ) {
				valid = false;
			}
		} );

		form.querySelectorAll( '[data-eci-custom]' ).forEach( function ( input ) {
			var val;
			if ( 'checkbox' === input.type ) {
				val = input.checked ? '1' : '';
			} else {
				val = input.value.trim();
			}
			fields[ input.dataset.eciCustom ] = val;
			var ok = ! ( input.dataset.required && ( '' === val ) );
			toggleError( input, ok );
			if ( ! ok ) {
				valid = false;
			}
		} );

		return { core: core, fields: fields, valid: valid };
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
		var original = submit.textContent;
		submit.textContent = I18N.sending || 'Versturen…';

		request( '/book', {
			account_id: this.data.account,
			start: this.selected.start,
			duration: this.data.duration,
			service_title: this.data.service,
			add_meet: !! this.data.meet,
			name: collected.core.name || '',
			email: collected.core.email || '',
			phone: collected.core.phone || '',
			fields: collected.fields,
			field_config: this.data.fields || [],
			config: this.data.config,
			website: hp.value,
			source_url: window.location.href
		} ).then( function ( res ) {
			submit.disabled = false;
			submit.textContent = original;
			if ( ! res.success ) {
				msg.textContent = res.message || I18N.generic_error;
				msg.className = 'eci-form__msg eci-error';
				return;
			}
			self.showSuccess( res.booking );
		} );
	};

	BookingWidget.prototype.showSuccess = function ( booking ) {
		clear( this.stage );
		var box = el( 'div', 'eci-success' );
		box.appendChild( el( 'div', 'eci-success__icon', '✓' ) );
		box.appendChild( el( 'h4', 'eci-success__title', this.t( 'success_title', 'Bevestigd!' ) ) );
		box.appendChild( el( 'div', 'eci-summary', fmtSummary( this.data.service, this.selected.dayLabel, this.selected.timeLabel ) ) );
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
		this.stage.appendChild( box );
	};

	/* ------------------------------------------------------------------ */
	/* Manage flow (cancel / reschedule)                                  */
	/* ------------------------------------------------------------------ */

	function ManageWidget( root, data ) {
		this.root = root;
		this.data = data;
		this.render();
	}

	ManageWidget.prototype.render = function () {
		clear( this.root );
		this.root.appendChild( el( 'div', 'eci-summary', this.data.service + ' — ' + this.data.when ) );

		this.msg = el( 'div', 'eci-form__msg' );
		this.root.appendChild( this.msg );

		this.actions = el( 'div', 'eci-actions' );
		this.root.appendChild( this.actions );

		if ( 'cancelled' === this.data.status ) {
			this.root.appendChild( el( 'div', 'eci-empty', I18N.cancelled || 'Deze afspraak is geannuleerd.' ) );
			return;
		}

		if ( this.data.meeting ) {
			var link = el( 'a', 'eci-link', this.data.meeting );
			link.href = this.data.meeting;
			link.target = '_blank';
			link.rel = 'noopener';
			var p = el( 'p', 'eci-meeting' );
			p.appendChild( el( 'span', '', ( I18N.join || 'Online deelnemen' ) + ': ' ) );
			p.appendChild( link );
			this.root.appendChild( p );
		}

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

		var picker = el( 'div', 'eci-reschedule' );
		picker.appendChild( el( 'p', 'eci-label', I18N.choose_new || 'Kies een nieuw moment' ) );
		var loading = el( 'div', 'eci-loading', ( I18N.sending && '' ) || 'Laden…' );
		picker.appendChild( loading );
		this.actions.appendChild( picker );

		request( '/slots', {
			account_id: this.data.account,
			config: this.data.config
		} ).then( function ( res ) {
			picker.removeChild( loading );
			if ( ! res.success || ! ( res.days || [] ).length ) {
				picker.appendChild( el( 'div', 'eci-empty', res.message || 'Geen beschikbare tijden.' ) );
				return;
			}
			res.days.forEach( function ( day ) {
				var dayEl = el( 'div', 'eci-day is-open' );
				dayEl.appendChild( el( 'div', 'eci-day__label', day.label ) );
				var slotsWrap = el( 'div', 'eci-slots' );
				day.slots.forEach( function ( slot ) {
					var btn = el( 'button', 'eci-slot', slot.label );
					btn.type = 'button';
					btn.addEventListener( 'click', function () {
						self.doReschedule( slot.start );
					} );
					slotsWrap.appendChild( btn );
				} );
				dayEl.appendChild( slotsWrap );
				picker.appendChild( dayEl );
			} );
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
			if ( res.booking ) {
				self.data.meeting = res.booking.meeting_url;
			}
			// Werk de weergegeven tijd bij via een herlaad van het scherm.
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

	function init() {
		document.querySelectorAll( '.eci-booking[data-eci]' ).forEach( function ( node ) {
			if ( node.dataset.eciInit ) {
				return;
			}
			node.dataset.eciInit = '1';
			var data = parse( node.getAttribute( 'data-eci' ) );
			if ( data ) {
				new BookingWidget( node, data );
			}
		} );

		document.querySelectorAll( '.eci-booking[data-eci-manage]' ).forEach( function ( node ) {
			if ( node.dataset.eciInit ) {
				return;
			}
			node.dataset.eciInit = '1';
			var data = parse( node.getAttribute( 'data-eci-manage' ) );
			if ( data ) {
				new ManageWidget( node, data );
			}
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}

	// Re-init in de Elementor-editor preview.
	if ( window.elementorFrontend && window.elementorFrontend.hooks ) {
		window.elementorFrontend.hooks.addAction( 'frontend/element_ready/eci_booking.default', function ( $scope ) {
			var node = $scope[ 0 ] ? $scope[ 0 ].querySelector( '.eci-booking[data-eci]' ) : null;
			if ( node && ! node.dataset.eciInit ) {
				node.dataset.eciInit = '1';
				var data = parse( node.getAttribute( 'data-eci' ) );
				if ( data ) {
					new BookingWidget( node, data );
				}
			}
		} );
	}
} )();
