<?php
/**
 * Ausgabe im Frontend: Shortcodes, Anmeldeformular, Kalenderdatei (iCal).
 *
 * Shortcodes:
 *  [chili_events]                    Liste kommender Events (anzahl="", vergangene="1")
 *  [chili_event id=""]               Detail mit Programm und Speakern
 *  [chili_event_anmeldung id=""]     Anmeldeformular
 *
 * Erweiterungspunkte:
 *  - Filter chili_ev_detail_after   (HTML nach Programm und Speakern, zum Beispiel Sponsoren)
 *  - Filter chili_ev_form_fields    (HTML zusätzlicher Formularfelder)
 *  - Filter chili_ev_form_notice    (Hinweis über dem Formular)
 *  - Filter chili_ev_success_html   (Meldung nach erfolgreicher Anmeldung)
 *  - Filter chili_ev_list_item_meta (Zusatzzeile in der Liste)
 */

namespace Chili\Events;

defined( 'ABSPATH' ) || exit;

class Render {

	public static function boot() {
		add_shortcode( 'chili_events', array( __CLASS__, 'sc_list' ) );
		add_shortcode( 'chili_event', array( __CLASS__, 'sc_event' ) );
		add_shortcode( 'chili_event_anmeldung', array( __CLASS__, 'sc_form' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_ical' ) );
	}

	public static function register_assets() {
		wp_register_style( 'chili-events', CHILI_EV_URL . 'assets/events.css', array(), CHILI_EV_VERSION );
	}

	public static function enqueue_styles() {
		if ( ! wp_style_is( 'chili-events', 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( 'chili-events' );
	}

	private static function note( $text ) {
		return '<p class="chili-ev-note">' . esc_html( $text ) . '</p>';
	}

	/** Event für einen Shortcode laden. Entwürfe sehen nur Administratoren. */
	private static function load( $atts ) {
		$id    = isset( $atts['id'] ) ? (int) $atts['id'] : 0;
		$event = $id ? Store::event( $id ) : null;
		if ( ! $event ) {
			return current_user_can( 'manage_options' ) ? self::note( 'Pimenta Events: Das Event wurde nicht gefunden. Bitte prüfen Sie die Nummer im Shortcode.' ) : '';
		}
		if ( 'publish' !== $event['status'] && ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		return $event;
	}

	public static function where( array $event ) {
		if ( $event['online'] ) {
			return 'Online' . ( '' !== $event['location'] ? ' · ' . $event['location'] : '' );
		}
		return $event['location'];
	}

	/* -------------------------------------------------------------------- Liste */

	public static function sc_list( $atts ) {
		$atts = shortcode_atts(
			array(
				'anzahl'     => 0,
				'vergangene' => '',
			),
			$atts,
			'chili_events'
		);
		self::enqueue_styles();
		$limit  = (int) $atts['anzahl'] > 0 ? (int) $atts['anzahl'] : -1;
		$events = Store::events( '1' === (string) $atts['vergangene'] ? 'past' : 'upcoming', true, $limit );
		if ( ! $events ) {
			return '<div class="chili-ev chili-ev-list">' . self::note( '1' === (string) $atts['vergangene'] ? 'Keine vergangenen Veranstaltungen.' : 'Zurzeit sind keine Veranstaltungen geplant.' ) . '</div>';
		}
		$html = '<div class="chili-ev chili-ev-list"><ul class="chili-ev-cards">';
		foreach ( $events as $e ) {
			$url   = Store::page_url( $e );
			$title = esc_html( $e['title'] );
			$html .= '<li class="chili-ev-card">';
			if ( $e['image_id'] ) {
				$img = wp_get_attachment_image( $e['image_id'], 'medium_large', false, array( 'class' => 'chili-ev-card-img', 'loading' => 'lazy' ) );
				if ( $img ) {
					$html .= '<div class="chili-ev-card-media">' . $img . '</div>';
				}
			}
			$html .= '<div class="chili-ev-card-body"><p class="chili-ev-date">' . esc_html( Store::fmt_range( $e['start'], $e['end'] ) ) . '</p>';
			$html .= '<h3 class="chili-ev-card-title">' . ( '' !== $url ? '<a href="' . esc_url( $url ) . '">' . $title . '</a>' : $title ) . '</h3>';
			$where = self::where( $e );
			if ( '' !== $where ) {
				$html .= '<p class="chili-ev-where">' . esc_html( $where ) . '</p>';
			}
			$excerpt = wp_trim_words( wp_strip_all_tags( $e['desc'] ), 28, ' …' );
			if ( '' !== $excerpt ) {
				$html .= '<p class="chili-ev-excerpt">' . esc_html( $excerpt ) . '</p>';
			}
			$html .= self::kses( (string) apply_filters( 'chili_ev_list_item_meta', '', $e ) );
			if ( '' !== $url ) {
				$html .= '<p class="chili-ev-more"><a class="chili-ev-btn" href="' . esc_url( $url ) . '">Details und Anmeldung<span class="chili-ev-sr"> zu ' . $title . '</span></a></p>';
			}
			$html .= '</div></li>';
		}
		return $html . '</ul></div>';
	}

	/* ------------------------------------------------------------------- Detail */

	public static function sc_event( $atts ) {
		$atts  = shortcode_atts( array( 'id' => 0 ), $atts, 'chili_event' );
		$event = self::load( $atts );
		if ( ! is_array( $event ) ) {
			return (string) $event;
		}
		self::enqueue_styles();
		$html = '<div class="chili-ev chili-ev-detail">';
		if ( 'publish' !== $event['status'] ) {
			$html .= self::note( 'Entwurf: Dieses Event sehen zurzeit nur Administratoren.' );
		}
		if ( $event['image_id'] ) {
			$img = wp_get_attachment_image( $event['image_id'], 'large', false, array( 'class' => 'chili-ev-hero' ) );
			if ( $img ) {
				$html .= '<div class="chili-ev-hero-wrap">' . $img . '</div>';
			}
		}
		$html .= '<h2 class="chili-ev-title">' . esc_html( $event['title'] ) . '</h2>';
		$html .= '<dl class="chili-ev-facts"><div><dt>Termin</dt><dd>' . esc_html( Store::fmt_range( $event['start'], $event['end'] ) ) . '</dd></div>';
		$where = self::where( $event );
		if ( '' !== $where ) {
			$html .= '<div><dt>Ort</dt><dd>' . esc_html( $where ) . '</dd></div>';
		}
		$settings = Store::settings();
		$free     = Attendees::seats_free( $event );
		if ( $free >= 0 && ! empty( $settings['show_seats'] ) && Store::ts( $event['start'] ) > time() ) {
			$html .= '<div><dt>Plätze</dt><dd>' . ( $free > 0 ? 'Noch ' . (int) $free . ( 1 === $free ? ' Platz frei' : ' Plätze frei' ) : 'Ausgebucht' ) . '</dd></div>';
		}
		$html .= '</dl>';
		$html .= '<p class="chili-ev-ical"><a href="' . esc_url( self::ical_url( $event['id'] ) ) . '" rel="nofollow">Termin in den Kalender übernehmen (Kalenderdatei)</a></p>';
		if ( '' !== trim( $event['desc'] ) ) {
			$html .= '<div class="chili-ev-desc">' . wp_kses_post( wpautop( $event['desc'] ) ) . '</div>';
		}
		$html .= self::program_html( $event );
		$html .= self::speakers_html( $event );
		$html .= self::kses( (string) apply_filters( 'chili_ev_detail_after', '', $event ) );
		return $html . '</div>';
	}

	public static function program_html( array $event ) {
		if ( ! $event['program'] ) {
			return '';
		}
		$days = array();
		foreach ( $event['program'] as $item ) {
			$days[ $item['date'] ][] = $item;
		}
		$html = '<section class="chili-ev-program" aria-label="Programm"><h3>Programm</h3>';
		foreach ( $days as $date => $items ) {
			if ( count( $days ) > 1 && '' !== $date ) {
				$html .= '<h4 class="chili-ev-day">' . esc_html( Store::fmt_date( $date ) ) . '</h4>';
			}
			$html .= '<ol class="chili-ev-slots">';
			foreach ( $items as $item ) {
				$time = $item['start'];
				if ( '' !== $item['start'] && '' !== $item['end'] ) {
					$time .= '–' . $item['end'];
				}
				$html .= '<li class="chili-ev-slot' . ( 'pause' === $item['type'] ? ' chili-ev-slot-pause' : '' ) . '">';
				$html .= '<div class="chili-ev-slot-time">' . esc_html( $time ) . ( '' !== $time ? '<span class="chili-ev-sr"> Uhr</span>' : '' ) . '</div><div class="chili-ev-slot-body">';
				$html .= '<p class="chili-ev-slot-title">' . esc_html( $item['title'] ) . '</p>';
				if ( '' !== $item['room'] ) {
					$html .= '<p class="chili-ev-slot-room">' . esc_html( $item['room'] ) . '</p>';
				}
				if ( '' !== $item['desc'] ) {
					$html .= '<p class="chili-ev-slot-desc">' . nl2br( esc_html( $item['desc'] ) ) . '</p>';
				}
				$names = array();
				foreach ( $item['speakers'] as $sid ) {
					$sp = Store::speaker( $sid );
					if ( $sp ) {
						$names[] = '<a href="#chili-ev-sp-' . (int) $event['id'] . '-' . (int) $sid . '">' . esc_html( $sp['name'] ) . '</a>';
					}
				}
				if ( $names ) {
					$html .= '<p class="chili-ev-slot-speakers">Mit ' . implode( ', ', $names ) . '</p>';
				}
				$html .= '</div></li>';
			}
			$html .= '</ol>';
		}
		return $html . '</section>';
	}

	public static function speakers_html( array $event ) {
		$ids = Store::event_speaker_ids( $event );
		if ( ! $ids ) {
			return '';
		}
		$html = '<section class="chili-ev-speakers" aria-label="Speaker"><h3>Speaker</h3><ul class="chili-ev-speaker-grid">';
		foreach ( $ids as $sid ) {
			$sp = Store::speaker( $sid );
			if ( ! $sp ) {
				continue;
			}
			$html .= '<li class="chili-ev-speaker" id="chili-ev-sp-' . (int) $event['id'] . '-' . (int) $sid . '">';
			$img   = $sp['image_id'] ? wp_get_attachment_image( $sp['image_id'], 'medium', false, array( 'class' => 'chili-ev-speaker-img', 'loading' => 'lazy' ) ) : '';
			$html .= $img ? $img : '<span class="chili-ev-speaker-img chili-ev-speaker-ph" aria-hidden="true">' . esc_html( mb_strtoupper( mb_substr( $sp['name'], 0, 1 ) ) ) . '</span>';
			$html .= '<div><p class="chili-ev-speaker-name">' . esc_html( $sp['name'] ) . '</p>';
			if ( '' !== $sp['role'] ) {
				$html .= '<p class="chili-ev-speaker-role">' . esc_html( $sp['role'] ) . '</p>';
			}
			if ( '' !== $sp['bio'] ) {
				$html .= '<p class="chili-ev-speaker-bio">' . nl2br( esc_html( $sp['bio'] ) ) . '</p>';
			}
			if ( '' !== $sp['link'] ) {
				$html .= '<p class="chili-ev-speaker-link"><a href="' . esc_url( $sp['link'] ) . '" rel="noopener">Mehr über ' . esc_html( $sp['name'] ) . '</a></p>';
			}
			$html .= '</div></li>';
		}
		return $html . '</ul></section>';
	}

	/* ----------------------------------------------------------------- Formular */

	public static function sc_form( $atts ) {
		$atts  = shortcode_atts( array( 'id' => 0 ), $atts, 'chili_event_anmeldung' );
		$event = self::load( $atts );
		if ( ! is_array( $event ) ) {
			return (string) $event;
		}
		self::enqueue_styles();
		$id   = (int) $event['id'];
		$html = '<div class="chili-ev chili-ev-form-wrap" id="chili-ev-form-' . $id . '"><h3 class="chili-ev-form-title">Anmeldung</h3>';

		// phpcs:ignore WordPress.Security.NonceVerification -- reine Anzeige nach Weiterleitung.
		if ( isset( $_GET['cev_ok'] ) && (int) $_GET['cev_ok'] === $id ) {
			$ok = '<div class="chili-ev-msg chili-ev-msg-ok" role="status"><p><strong>Vielen Dank, Ihre Anmeldung ist eingegangen.</strong></p><p>Sie erhalten in Kürze eine Bestätigung per E-Mail.</p></div>';
			// phpcs:ignore WordPress.Security.NonceVerification
			return $html . self::kses( (string) apply_filters( 'chili_ev_success_html', $ok, $event, self::get_clean() ) ) . '</div>';
		}

		$closed = Registration::closed_reason( $event );
		if ( '' !== $closed ) {
			return $html . '<div class="chili-ev-msg chili-ev-msg-info"><p>' . esc_html( $closed ) . '</p></div></div>';
		}

		$result = Registration::result( $id );
		$old    = array( 'name' => '', 'company' => '', 'email' => '', 'consent' => false );
		$bad    = array();
		if ( is_array( $result ) && empty( $result['ok'] ) ) {
			$old   = array_merge( $old, isset( $result['old'] ) ? (array) $result['old'] : array() );
			$bad   = isset( $result['fields'] ) ? (array) $result['fields'] : array();
			$html .= '<div class="chili-ev-msg chili-ev-msg-error" role="alert"><p><strong>Bitte prüfen Sie Ihre Angaben:</strong></p><ul>';
			foreach ( (array) $result['errors'] as $err ) {
				$html .= '<li>' . esc_html( $err ) . '</li>';
			}
			$html .= '</ul></div>';
		}
		$html .= self::kses( (string) apply_filters( 'chili_ev_form_notice', '', $event ) );

		$s   = Store::settings();
		$ts  = time();
		$inv = function ( $field ) use ( $bad ) {
			return in_array( $field, $bad, true ) ? ' aria-invalid="true"' : '';
		};
		$html .= '<form class="chili-ev-form" method="post" action="#chili-ev-form-' . $id . '" novalidate>';
		$html .= '<input type="hidden" name="chili_ev_form" value="1"><input type="hidden" name="cev_event" value="' . $id . '">';
		$html .= '<input type="hidden" name="cev_nonce" value="' . esc_attr( wp_create_nonce( 'chili_ev_register_' . $id ) ) . '">';
		$html .= '<input type="hidden" name="cev_ts" value="' . (int) $ts . '"><input type="hidden" name="cev_sig" value="' . esc_attr( Registration::sign( $id, $ts ) ) . '">';
		$html .= '<p class="chili-ev-hp" aria-hidden="true"><label for="cev-website-' . $id . '">Bitte dieses Feld leer lassen</label><input type="text" id="cev-website-' . $id . '" name="cev_website" value="" tabindex="-1" autocomplete="off"></p>';
		$html .= '<p class="chili-ev-req-note">Felder mit * sind Pflichtfelder.</p>';
		$html .= '<p class="chili-ev-field"><label for="cev-name-' . $id . '">Vor- und Nachname *</label><input type="text" id="cev-name-' . $id . '" name="cev_name" value="' . esc_attr( $old['name'] ) . '" required maxlength="190" autocomplete="name"' . $inv( 'name' ) . '></p>';
		$html .= '<p class="chili-ev-field"><label for="cev-company-' . $id . '">Firma</label><input type="text" id="cev-company-' . $id . '" name="cev_company" value="' . esc_attr( $old['company'] ) . '" maxlength="190" autocomplete="organization"' . $inv( 'company' ) . '></p>';
		$html .= '<p class="chili-ev-field"><label for="cev-email-' . $id . '">E-Mail *</label><input type="email" id="cev-email-' . $id . '" name="cev_email" value="' . esc_attr( $old['email'] ) . '" required maxlength="190" autocomplete="email"' . $inv( 'email' ) . '></p>';

		$html .= self::kses( (string) apply_filters( 'chili_ev_form_fields', '', $event, is_array( $result ) ? $result : array() ) );

		$consent = esc_html( $s['consent_text'] );
		if ( '' !== $s['privacy_url'] ) {
			$consent .= ' <a href="' . esc_url( $s['privacy_url'] ) . '" target="_blank" rel="noopener">Datenschutzhinweise</a>';
		}
		$html .= '<p class="chili-ev-field chili-ev-check"><input type="checkbox" id="cev-consent-' . $id . '" name="cev_consent" value="1" required' . checked( ! empty( $old['consent'] ), true, false ) . $inv( 'consent' ) . '> <label for="cev-consent-' . $id . '">' . $consent . ' *</label></p>';
		$html .= '<p class="chili-ev-submit"><button type="submit" class="chili-ev-btn">' . esc_html( (string) apply_filters( 'chili_ev_submit_label', 'Verbindlich anmelden', $event ) ) . '</button></p>';
		return $html . '</form></div>';
	}

	/* --------------------------------------------------------------------- iCal */

	public static function ical_url( $event_id ) {
		return add_query_arg( 'chili_ev_ical', (int) $event_id, home_url( '/' ) );
	}

	private static function ical_text( $text ) {
		$text = str_replace( array( "\r\n", "\r" ), "\n", (string) $text );
		$text = str_replace( array( '\\', ';', ',', "\n" ), array( '\\\\', '\;', '\,', '\n' ), $text );
		return $text;
	}

	/** Zeile nach 73 Bytes umbrechen, ohne Mehrbyte-Zeichen zu zerteilen. */
	private static function ical_fold( $line ) {
		$out = '';
		$cur = '';
		foreach ( (array) preg_split( '//u', (string) $line, -1, PREG_SPLIT_NO_EMPTY ) as $ch ) {
			if ( strlen( $cur ) + strlen( $ch ) > 73 ) {
				$out .= $cur . "\r\n ";
				$cur  = '';
			}
			$cur .= $ch;
		}
		return $out . $cur;
	}

	/** Kalenderdatei als Text oder leer, wenn das Event nicht öffentlich ist. */
	public static function ical( $event_id ) {
		$event = Store::event( $event_id );
		if ( ! $event || 'publish' !== $event['status'] ) {
			return '';
		}
		$start = Store::ts( $event['start'] );
		$end   = max( $start, Store::ts( $event['end'] ) );
		$host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$desc  = mb_substr( trim( wp_strip_all_tags( $event['desc'] ) ), 0, 2000 );
		$url   = Store::page_url( $event );
		if ( '' !== $url ) {
			$desc = trim( $desc . "\n\n" . $url );
		}
		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//Pimenta Events//DE',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'BEGIN:VEVENT',
			'UID:chili-event-' . (int) $event['id'] . '@' . $host,
			'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
			'DTSTART:' . gmdate( 'Ymd\THis\Z', $start ),
			'DTEND:' . gmdate( 'Ymd\THis\Z', $end ),
			'SUMMARY:' . self::ical_text( $event['title'] ),
		);
		$where = self::where( $event );
		if ( '' !== $where ) {
			$lines[] = 'LOCATION:' . self::ical_text( $where );
		}
		if ( '' !== $desc ) {
			$lines[] = 'DESCRIPTION:' . self::ical_text( $desc );
		}
		if ( '' !== $url ) {
			$lines[] = 'URL:' . $url;
		}
		$lines[] = 'END:VEVENT';
		$lines[] = 'END:VCALENDAR';
		return implode( "\r\n", array_map( array( __CLASS__, 'ical_fold' ), $lines ) ) . "\r\n";
	}

	public static function maybe_ical() {
		if ( empty( $_GET['chili_ev_ical'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- öffentliche, lesende Ausgabe.
			return;
		}
		$id  = (int) $_GET['chili_ev_ical']; // phpcs:ignore WordPress.Security.NonceVerification
		$ics = self::ical( $id );
		if ( '' === $ics ) {
			status_header( 404 );
			nocache_headers();
			wp_die( 'Diese Veranstaltung wurde nicht gefunden.', 'Nicht gefunden', array( 'response' => 404 ) );
		}
		$event = Store::event( $id );
		nocache_headers();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $event['slug'] ? $event['slug'] : 'event-' . $id ) . '.ics"' );
		header( 'X-Robots-Tag: noindex' );
		echo $ics; // phpcs:ignore WordPress.Security.EscapeOutput -- iCal-Text, Werte sind maskiert.
		exit;
	}

	/**
	 * Erlaubte Tags für HTML, das Erweiterungen per Filter liefern (Beitrags-HTML plus Formularfelder).
	 *
	 * @param string $html HTML aus einem Filter.
	 * @return string
	 */
	private static function kses( $html ) {
		$tags = wp_kses_allowed_html( 'post' );
		$attr = array( 'id' => true, 'class' => true, 'name' => true, 'value' => true, 'type' => true, 'for' => true, 'required' => true, 'checked' => true, 'selected' => true, 'disabled' => true, 'placeholder' => true, 'maxlength' => true, 'min' => true, 'max' => true, 'step' => true, 'rows' => true, 'cols' => true, 'autocomplete' => true, 'aria-invalid' => true, 'aria-describedby' => true, 'aria-hidden' => true, 'tabindex' => true, 'multiple' => true );
		foreach ( array( 'input', 'select', 'option', 'optgroup', 'textarea', 'label', 'fieldset', 'legend', 'button' ) as $tag ) {
			$tags[ $tag ] = isset( $tags[ $tag ] ) ? array_merge( $tags[ $tag ], $attr ) : $attr;
		}
		return wp_kses( $html, $tags );
	}

	/**
	 * Bereinigte Kopie von $_GET für Filter (reine Anzeige).
	 *
	 * @return array<string,mixed>
	 */
	private static function get_clean() {
		$walk = static function ( $value ) use ( &$walk ) {
			if ( is_array( $value ) ) {
				return array_map( $walk, $value );
			}
			return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
		};
		return (array) $walk( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Anzeige; Werte werden rekursiv bereinigt.
	}
}
