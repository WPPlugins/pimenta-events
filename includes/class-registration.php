<?php
/**
 * Öffentliche Anmeldung: Prüfung, Spamschutz ohne Fremddienst, Speicherung, Bestätigungs-Mail.
 *
 * Spamschutz: Nonce, verstecktes Köderfeld, signierte Zeitprüfung, Mengenbegrenzung.
 * Für die Mengenbegrenzung wird die IP-Adresse nur als gesalzener Hash und nur für
 * wenige Minuten verwendet. Sie wird nicht bei der Anmeldung gespeichert.
 *
 * Erweiterungspunkte:
 *  - Filter chili_ev_pre_register  (null oder Ergebnis-Array; übernimmt die Anmeldung vollständig)
 *  - Filter chili_ev_validate      (Fehler ergänzen)
 *  - Filter chili_ev_full_status   (Status bei ausgebuchtem Event, leer = ablehnen)
 *  - Filter chili_ev_closed_reason (Grund, warum keine Anmeldung möglich ist)
 *  - Filter chili_ev_rate_limit    (Versuche je 10 Minuten)
 *  - Filter chili_ev_min_seconds   (Mindestzeit zum Ausfüllen)
 *  - Filter chili_ev_mail          (jede ausgehende Mail)
 *  - Filter chili_ev_confirmation  (Betreff und Text der Bestätigung)
 *  - Action chili_ev_registered    ($teilnehmer_id, $event, $daten)
 */

namespace Chili\Events;

defined( 'ABSPATH' ) || exit;

class Registration {

	/** Ergebnis der Verarbeitung im aktuellen Aufruf, je Event. */
	private static $results = array();

	public static function boot() {
		add_action( 'wp_loaded', array( __CLASS__, 'handle' ) );
	}

	public static function result( $event_id ) {
		return isset( self::$results[ (int) $event_id ] ) ? self::$results[ (int) $event_id ] : null;
	}

	/* ------------------------------------------------------------- Spamschutz */

	public static function sign( $event_id, $ts ) {
		return hash_hmac( 'sha256', (int) $event_id . '|' . (int) $ts, wp_salt( 'nonce' ) );
	}

	private static function client_hash() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return substr( hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) ), 0, 32 );
	}

	/** Zählt einen Versuch und meldet, ob das Limit überschritten ist. */
	private static function rate_limited() {
		$limit = (int) apply_filters( 'chili_ev_rate_limit', 8 );
		if ( $limit <= 0 ) {
			return false;
		}
		$key = 'chili_ev_rl_' . self::client_hash();
		$n   = (int) get_transient( $key );
		if ( $n >= $limit ) {
			return true;
		}
		set_transient( $key, $n + 1, 10 * MINUTE_IN_SECONDS );
		return false;
	}

	/**
	 * Grund, warum für ein Event keine Anmeldung möglich ist, oder leer.
	 */
	public static function closed_reason( array $event ) {
		$reason = '';
		if ( 'publish' !== $event['status'] ) {
			$reason = 'Dieses Event ist noch nicht veröffentlicht.';
		} elseif ( ! $event['reg_open'] ) {
			$reason = 'Die Anmeldung ist geschlossen.';
		} elseif ( Store::ts( $event['start'] ) <= time() ) {
			$reason = 'Die Anmeldung ist beendet, weil die Veranstaltung bereits begonnen hat.';
		} elseif ( 0 === Attendees::seats_free( $event ) && '' === (string) apply_filters( 'chili_ev_full_status', '', $event, 1 ) ) {
			$reason = 'Diese Veranstaltung ist ausgebucht.';
		}
		return (string) apply_filters( 'chili_ev_closed_reason', $reason, $event );
	}

	/**
	 * Bereinigte Kopie der Formulardaten: Slashes entfernt, jeder Wert als Text bereinigt (Zeilenumbrüche bleiben).
	 *
	 * @param mixed $data Rohdaten aus $_POST.
	 * @return array<string,mixed>
	 */
	private static function clean_request( $data ) {
		$walk = static function ( $value ) use ( &$walk ) {
			if ( is_array( $value ) ) {
				return array_map( $walk, $value );
			}
			return is_scalar( $value ) ? sanitize_textarea_field( wp_unslash( (string) $value ) ) : '';
		};
		return (array) $walk( (array) $data );
	}

	/* ------------------------------------------------------------ Verarbeitung */

	public static function handle() {
		if ( empty( $_POST['chili_ev_form'] ) || 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) ) { // phpcs:ignore WordPress.Security
			return;
		}
		$raw      = self::clean_request( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce wird in process() geprüft, die Werte werden rekursiv bereinigt.
		$event_id = isset( $raw['cev_event'] ) ? (int) $raw['cev_event'] : 0;
		$result   = self::process( $raw );
		self::$results[ $event_id ] = $result;
		if ( ! empty( $result['ok'] ) ) {
			// Zurück auf dieselbe Seite (das Formular sendet an die eigene Adresse), unabhängig vom Referer.
			$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
			$args = array_merge( array( 'cev_ok' => $event_id ), isset( $result['args'] ) && is_array( $result['args'] ) ? $result['args'] : array() );
			$back = add_query_arg( $args, remove_query_arg( array( 'cev_ok', 'cev_b' ), $uri ) );
			wp_safe_redirect( $back . '#chili-ev-form-' . $event_id );
			exit;
		}
	}

	private static function fail( $msg, array $old = array(), array $fields = array() ) {
		return array(
			'ok'     => false,
			'errors' => (array) $msg,
			'fields' => $fields,
			'old'    => $old,
		);
	}

	/**
	 * Anmeldung verarbeiten.
	 *
	 * @param array $raw Formulardaten ohne Slashes.
	 * @return array ok, errors[], fields[] (fehlerhafte Felder), old[], args[]
	 */
	public static function process( array $raw ) {
		$event_id = isset( $raw['cev_event'] ) ? (int) $raw['cev_event'] : 0;
		$event    = Store::event( $event_id );
		$generic  = 'Die Anmeldung konnte nicht verarbeitet werden. Bitte laden Sie die Seite neu und versuchen Sie es erneut.';

		$old = array(
			'name'    => isset( $raw['cev_name'] ) && is_string( $raw['cev_name'] ) ? sanitize_text_field( $raw['cev_name'] ) : '',
			'company' => isset( $raw['cev_company'] ) && is_string( $raw['cev_company'] ) ? sanitize_text_field( $raw['cev_company'] ) : '',
			'email'   => isset( $raw['cev_email'] ) && is_string( $raw['cev_email'] ) ? sanitize_text_field( $raw['cev_email'] ) : '',
			'consent' => ! empty( $raw['cev_consent'] ),
		);

		if ( ! $event ) {
			return self::fail( $generic, $old );
		}
		$nonce = isset( $raw['cev_nonce'] ) && is_string( $raw['cev_nonce'] ) ? $raw['cev_nonce'] : '';
		if ( ! wp_verify_nonce( $nonce, 'chili_ev_register_' . $event_id ) ) {
			return self::fail( $generic, $old );
		}
		// Köderfeld: Menschen sehen es nicht und lassen es leer.
		if ( isset( $raw['cev_website'] ) && '' !== $raw['cev_website'] ) {
			return self::fail( $generic, $old );
		}
		// Zeitprüfung: signierter Zeitstempel, Mindest- und Höchstdauer.
		$ts  = isset( $raw['cev_ts'] ) ? (int) $raw['cev_ts'] : 0;
		$sig = isset( $raw['cev_sig'] ) && is_string( $raw['cev_sig'] ) ? $raw['cev_sig'] : '';
		if ( ! $ts || ! hash_equals( self::sign( $event_id, $ts ), $sig ) || time() - $ts > DAY_IN_SECONDS ) {
			return self::fail( $generic, $old );
		}
		if ( time() - $ts < (int) apply_filters( 'chili_ev_min_seconds', 3 ) ) {
			return self::fail( 'Das ging sehr schnell. Bitte warten Sie einen Moment und senden Sie das Formular noch einmal ab.', $old );
		}
		if ( self::rate_limited() ) {
			return self::fail( 'Zu viele Versuche in kurzer Zeit. Bitte versuchen Sie es in einigen Minuten erneut.', $old );
		}
		$closed = self::closed_reason( $event );
		if ( '' !== $closed ) {
			return self::fail( $closed, $old );
		}

		$errors = array();
		$fields = array();
		if ( '' === $old['name'] || mb_strlen( $old['name'] ) > 190 ) {
			$errors[] = 'Bitte geben Sie Ihren Namen an.';
			$fields[] = 'name';
		}
		if ( mb_strlen( $old['company'] ) > 190 ) {
			$errors[] = 'Der Firmenname ist zu lang.';
			$fields[] = 'company';
		}
		$email = sanitize_email( $old['email'] );
		if ( '' === $email || ! is_email( $email ) || mb_strlen( $email ) > 190 ) {
			$errors[] = 'Bitte geben Sie eine gültige E-Mail-Adresse an.';
			$fields[] = 'email';
		}
		if ( ! $old['consent'] ) {
			$errors[] = 'Bitte bestätigen Sie die Einwilligung.';
			$fields[] = 'consent';
		}
		$clean = array(
			'name'    => $old['name'],
			'company' => $old['company'],
			'email'   => $email,
			'consent' => $old['consent'],
		);
		if ( ! $errors && Attendees::email_registered( $event_id, $email ) ) {
			$errors[] = 'Mit dieser E-Mail-Adresse besteht bereits eine Anmeldung für diese Veranstaltung.';
			$fields[] = 'email';
		}

		/**
		 * Eine Erweiterung kann die Anmeldung vollständig übernehmen (zum Beispiel Ticket-Buchung).
		 * Rückgabe: null (nicht zuständig) oder Ergebnis-Array wie bei process().
		 */
		$handled = apply_filters( 'chili_ev_pre_register', null, $event, $clean, $raw, $errors, $fields );
		if ( is_array( $handled ) ) {
			if ( empty( $handled['ok'] ) && ! isset( $handled['old'] ) ) {
				$handled['old'] = $old;
			}
			return $handled;
		}

		$errors = (array) apply_filters( 'chili_ev_validate', $errors, $event, $clean, $raw );
		if ( $errors ) {
			return self::fail( $errors, $old, $fields );
		}

		$status = 'angemeldet';
		$free   = Attendees::seats_free( $event );
		if ( 0 === $free ) {
			$status = (string) apply_filters( 'chili_ev_full_status', '', $event, 1 );
			if ( '' === $status ) {
				return self::fail( 'Diese Veranstaltung ist leider ausgebucht.', $old );
			}
		}

		$id = Attendees::insert(
			array(
				'event_id' => $event_id,
				'name'     => $clean['name'],
				'company'  => $clean['company'],
				'email'    => $clean['email'],
				'status'   => $status,
				'consent'  => true,
			)
		);
		if ( ! $id ) {
			return self::fail( 'Die Anmeldung konnte nicht gespeichert werden. Bitte versuchen Sie es später erneut.', $old );
		}
		do_action( 'chili_ev_registered', $id, $event, $clean );
		self::send_confirmation( $id );
		self::notify_organizer( $id );

		return array(
			'ok'       => true,
			'errors'   => array(),
			'attendee' => $id,
			'status'   => $status,
			'args'     => array(),
		);
	}

	/* -------------------------------------------------------------------- Mail */

	/**
	 * Text-Mail senden. Absender aus den Einstellungen.
	 *
	 * @return bool
	 */
	public static function mail( $to, $subject, $body, $context = '' ) {
		$s       = Store::settings();
		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
		if ( is_email( $s['from_email'] ) ) {
			$name      = '' !== $s['from_name'] ? $s['from_name'] : get_bloginfo( 'name' );
			$name      = trim( preg_replace( '/[\r\n<>"]+/', ' ', $name ) );
			$headers[] = 'From: ' . $name . ' <' . $s['from_email'] . '>';
		}
		$mail = apply_filters(
			'chili_ev_mail',
			array(
				'to'      => $to,
				'subject' => $subject,
				'body'    => $body,
				'headers' => $headers,
			),
			$context
		);
		if ( ! is_array( $mail ) || empty( $mail['to'] ) || ! is_email( $mail['to'] ) ) {
			return false;
		}
		$subject = trim( preg_replace( '/[\r\n]+/', ' ', (string) $mail['subject'] ) );
		return (bool) wp_mail( $mail['to'], $subject, (string) $mail['body'], $mail['headers'] );
	}

	/** Platzhalter für Mail-Texte. @return array<string,string> */
	public static function placeholders( $attendee, array $event ) {
		$where = $event['online'] ? 'Online' . ( '' !== $event['location'] ? ' (' . $event['location'] . ')' : '' ) : $event['location'];
		return array(
			'{name}'   => $attendee->name,
			'{firma}'  => $attendee->company,
			'{event}'  => $event['title'],
			'{datum}'  => Store::fmt_range( $event['start'], $event['end'] ),
			'{ort}'    => $where,
			'{code}'   => $attendee->code,
			'{status}' => Attendees::status_label( $attendee->status ),
		);
	}

	/** Eckdaten eines Events als Textblock für Mails. */
	public static function event_block( array $event ) {
		$ph    = self::placeholders( (object) array( 'name' => '', 'company' => '', 'code' => '', 'status' => '' ), $event );
		$lines = array( $event['title'], 'Termin: ' . $ph['{datum}'] );
		if ( '' !== $ph['{ort}'] ) {
			$lines[] = 'Ort: ' . $ph['{ort}'];
		}
		return implode( "\n", $lines );
	}

	/** Bestätigung an den Teilnehmer. */
	public static function send_confirmation( $attendee_id ) {
		$a = Attendees::get( $attendee_id );
		if ( ! $a || ! is_email( $a->email ) ) {
			return false;
		}
		$event = Store::event( $a->event_id );
		if ( ! $event ) {
			return false;
		}
		$s  = Store::settings();
		$ph = self::placeholders( $a, $event );

		$body  = strtr( $s['mail_intro'], $ph ) . "\n\n" . self::event_block( $event ) . "\n";
		$body .= 'Status: ' . $ph['{status}'] . "\n";
		$body .= 'Ihre Anmeldenummer: ' . $a->code . "\n";
		$body .= 'Termin für Ihren Kalender: ' . Render::ical_url( $event['id'] ) . "\n";
		$url   = Store::page_url( $event );
		if ( '' !== $url ) {
			$body .= 'Alle Informationen: ' . $url . "\n";
		}
		if ( '' !== trim( $s['mail_outro'] ) ) {
			$body .= "\n" . strtr( $s['mail_outro'], $ph ) . "\n";
		}
		if ( '' !== $s['organizer'] ) {
			$body .= "\n" . $s['organizer'] . "\n";
		}
		$mail = (array) apply_filters(
			'chili_ev_confirmation',
			array(
				'subject' => strtr( $s['mail_subject'], $ph ),
				'body'    => $body,
			),
			$a,
			$event
		);
		return self::mail( $a->email, $mail['subject'], $mail['body'], 'confirmation' );
	}

	/** Hinweis an den Veranstalter, falls eine Adresse hinterlegt ist. */
	public static function notify_organizer( $attendee_id ) {
		$s = Store::settings();
		$a = Attendees::get( $attendee_id );
		if ( ! $a || ! is_email( $s['notify_email'] ) ) {
			return false;
		}
		$event = Store::event( $a->event_id );
		if ( ! $event ) {
			return false;
		}
		$body = "Neue Anmeldung\n\n" . self::event_block( $event ) . "\n\nName: " . $a->name . "\nFirma: " . $a->company . "\nE-Mail: " . $a->email . "\nStatus: " . Attendees::status_label( $a->status ) . "\n\nTeilnehmerliste: " . admin_url( 'admin.php?page=chili-events&tab=teilnehmer&event=' . (int) $event['id'] ) . "\n";
		return self::mail( $s['notify_email'], 'Neue Anmeldung: ' . $event['title'], $body, 'notify' );
	}
}
