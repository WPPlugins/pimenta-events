<?php
/**
 * Teilnehmer: eigene Tabelle, Status, Zählung, Ticket-Code.
 *
 * Es werden keine IP-Adressen gespeichert. Zeiten liegen in UTC.
 * Die Spalten booking_id, ticket und meta sind Erweiterungsfelder (zum Beispiel für das Pro-Add-on).
 *
 * Erweiterungspunkte:
 *  - Filter chili_ev_statuses        (Status-Liste: Schlüssel => Bezeichnung)
 *  - Filter chili_ev_seat_statuses   (Status, die einen Platz belegen)
 *  - Action chili_ev_status_changed  ($id, $alt, $neu)
 *  - Action chili_ev_attendee_deleted ($id, $row)
 */

namespace Chili\Events;

defined( 'ABSPATH' ) || exit;

class Attendees {

	const DB_VERSION = '1';

	public static function boot() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_install' ) );
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'chili_ev_attendees';
	}

	public static function maybe_install() {
		if ( self::DB_VERSION !== get_option( 'chili_ev_db' ) ) {
			self::install();
		}
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id bigint(20) unsigned NOT NULL DEFAULT 0,
			booking_id bigint(20) unsigned NOT NULL DEFAULT 0,
			name varchar(190) NOT NULL DEFAULT '',
			company varchar(190) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'angemeldet',
			code varchar(20) NOT NULL DEFAULT '',
			ticket varchar(190) NOT NULL DEFAULT '',
			consent_at datetime DEFAULT NULL,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			meta longtext,
			PRIMARY KEY  (id),
			KEY event_id (event_id),
			KEY code (code)
			) {$charset};"
		);
		update_option( 'chili_ev_db', self::DB_VERSION, false );
	}

	/** @return array<string,string> */
	public static function statuses() {
		return (array) apply_filters(
			'chili_ev_statuses',
			array(
				'angemeldet' => 'Angemeldet',
				'anwesend'   => 'Anwesend',
				'storniert'  => 'Storniert',
			)
		);
	}

	public static function status_label( $status ) {
		$all = self::statuses();
		return isset( $all[ $status ] ) ? $all[ $status ] : $status;
	}

	/** @return string[] */
	public static function seat_statuses() {
		return (array) apply_filters( 'chili_ev_seat_statuses', array( 'angemeldet', 'anwesend' ) );
	}

	/** Zufälliger Code ohne leicht verwechselbare Zeichen. */
	public static function new_code() {
		$chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		do {
			$code = '';
			for ( $i = 0; $i < 10; $i++ ) {
				$code .= $chars[ wp_rand( 0, strlen( $chars ) - 1 ) ];
			}
		} while ( self::by_code( $code ) );
		return $code;
	}

	/**
	 * Teilnehmer anlegen.
	 *
	 * @param array $data event_id, name, company, email, status, booking_id, ticket, consent, meta.
	 * @return int 0 bei Fehler.
	 */
	public static function insert( array $data ) {
		global $wpdb;
		$status = isset( $data['status'] ) ? sanitize_key( $data['status'] ) : 'angemeldet';
		if ( ! isset( self::statuses()[ $status ] ) ) {
			$status = 'angemeldet';
		}
		$row = array(
			'event_id'   => isset( $data['event_id'] ) ? (int) $data['event_id'] : 0,
			'booking_id' => isset( $data['booking_id'] ) ? (int) $data['booking_id'] : 0,
			'name'       => isset( $data['name'] ) ? mb_substr( sanitize_text_field( $data['name'] ), 0, 190 ) : '',
			'company'    => isset( $data['company'] ) ? mb_substr( sanitize_text_field( $data['company'] ), 0, 190 ) : '',
			'email'      => isset( $data['email'] ) ? mb_substr( sanitize_email( $data['email'] ), 0, 190 ) : '',
			'status'     => $status,
			'code'       => self::new_code(),
			'ticket'     => isset( $data['ticket'] ) ? mb_substr( sanitize_text_field( $data['ticket'] ), 0, 190 ) : '',
			'consent_at' => ! empty( $data['consent'] ) ? gmdate( 'Y-m-d H:i:s' ) : null,
			'created_at' => gmdate( 'Y-m-d H:i:s' ),
			'meta'       => wp_json_encode( isset( $data['meta'] ) && is_array( $data['meta'] ) ? $data['meta'] : array() ),
		);
		$ok = $wpdb->insert( self::table(), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/** @return object|null */
	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', (int) $id ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tabellenname stammt aus $wpdb->prefix, alle Werte laufen über prepare().
		return $row ? $row : null;
	}

	/** @return object|null */
	public static function by_code( $code ) {
		global $wpdb;
		$code = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $code ) );
		if ( '' === $code ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE code = %s', $code ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tabellenname stammt aus $wpdb->prefix, alle Werte laufen über prepare().
		return $row ? $row : null;
	}

	/**
	 * Teilnehmer eines Events.
	 *
	 * @return object[]
	 */
	public static function for_event( $event_id, $status = '', $search = '' ) {
		global $wpdb;
		$sql  = 'SELECT * FROM ' . self::table() . ' WHERE event_id = %d';
		$args = array( (int) $event_id );
		if ( '' !== $status ) {
			$sql   .= ' AND status = %s';
			$args[] = $status;
		}
		if ( '' !== $search ) {
			$like   = '%' . $wpdb->esc_like( $search ) . '%';
			$sql   .= ' AND (name LIKE %s OR company LIKE %s OR email LIKE %s OR code LIKE %s)';
			$args[] = $like;
			$args[] = $like;
			$args[] = $like;
			$args[] = $like;
		}
		$sql .= ' ORDER BY created_at ASC, id ASC';
		return (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tabellenname stammt aus $wpdb->prefix, alle Werte laufen über prepare().
	}

	/** @return object[] */
	public static function for_booking( $booking_id ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE booking_id = %d ORDER BY id ASC', (int) $booking_id ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tabellenname stammt aus $wpdb->prefix, alle Werte laufen über prepare().
	}

	/** Anzahl je Status. @return array<string,int> */
	public static function counts( $event_id ) {
		global $wpdb;
		$out = array_fill_keys( array_keys( self::statuses() ), 0 );
		$res = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS n FROM ' . self::table() . ' WHERE event_id = %d GROUP BY status', (int) $event_id ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tabellenname stammt aus $wpdb->prefix, alle Werte laufen über prepare().
		foreach ( (array) $res as $r ) {
			$out[ $r->status ] = (int) $r->n;
		}
		return $out;
	}

	/** Belegte Plätze. */
	public static function seats_taken( $event_id ) {
		$counts = self::counts( $event_id );
		$n      = 0;
		foreach ( self::seat_statuses() as $s ) {
			$n += isset( $counts[ $s ] ) ? $counts[ $s ] : 0;
		}
		return $n;
	}

	/** Freie Plätze; -1 = unbegrenzt. */
	public static function seats_free( array $event ) {
		if ( $event['capacity'] <= 0 ) {
			return -1;
		}
		return max( 0, $event['capacity'] - self::seats_taken( $event['id'] ) );
	}

	/** Gibt es zu dieser E-Mail schon eine nicht stornierte Anmeldung? */
	public static function email_registered( $event_id, $email ) {
		global $wpdb;
		$n = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table() . " WHERE event_id = %d AND email = %s AND status <> 'storniert'", (int) $event_id, $email ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tabellenname stammt aus $wpdb->prefix, alle Werte laufen über prepare().
		return (int) $n > 0;
	}

	public static function set_status( $id, $status ) {
		global $wpdb;
		$row = self::get( $id );
		if ( ! $row || ! isset( self::statuses()[ $status ] ) ) {
			return false;
		}
		if ( $row->status === $status ) {
			return true;
		}
		$wpdb->update( self::table(), array( 'status' => $status ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB
		do_action( 'chili_ev_status_changed', (int) $id, $row->status, $status );
		return true;
	}

	/** @return array */
	public static function meta( $row ) {
		$m = is_object( $row ) && isset( $row->meta ) ? json_decode( (string) $row->meta, true ) : array();
		return is_array( $m ) ? $m : array();
	}

	public static function set_meta( $id, $key, $value ) {
		global $wpdb;
		$row = self::get( $id );
		if ( ! $row ) {
			return;
		}
		$m         = self::meta( $row );
		$m[ $key ] = $value;
		$wpdb->update( self::table(), array( 'meta' => wp_json_encode( $m ) ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB
	}

	public static function delete( $id ) {
		global $wpdb;
		$row = self::get( $id );
		if ( ! $row ) {
			return false;
		}
		$wpdb->delete( self::table(), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB
		do_action( 'chili_ev_attendee_deleted', (int) $id, $row );
		return true;
	}

	public static function delete_for_event( $event_id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'event_id' => (int) $event_id ) ); // phpcs:ignore WordPress.DB
	}
}
