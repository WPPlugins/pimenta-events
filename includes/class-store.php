<?php
/**
 * Speicherung: Beitragstypen für Events und Speaker, Einstellungen, Datumshelfer.
 *
 * Zeiten werden als Ortszeit der Website im Format „Y-m-d H:i“ gespeichert.
 *
 * Erweiterungspunkte:
 *  - Filter chili_ev_event        (Event-Daten nach dem Laden)
 *  - Action chili_ev_event_stored (nach dem Speichern eines Events)
 *  - Action chili_ev_before_delete_event
 */

namespace Chili\Events;

defined( 'ABSPATH' ) || exit;

class Store {

	const PT_EVENT   = 'chili_event';
	const PT_SPEAKER = 'chili_speaker';
	const SETTINGS   = 'chili_ev_settings';

	public static function boot() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	public static function register() {
		foreach ( array( self::PT_EVENT => 'Events', self::PT_SPEAKER => 'Speaker' ) as $type => $label ) {
			register_post_type(
				$type,
				array(
					'labels'       => array( 'name' => $label ),
					'public'       => false,
					'show_ui'      => false,
					'supports'     => array( 'title', 'editor' ),
					'rewrite'      => false,
					'query_var'    => false,
					'can_export'   => true,
					'show_in_rest' => false,
				)
			);
		}
	}

	/* ------------------------------------------------------------- Einstellungen */

	public static function defaults() {
		return array(
			'organizer'           => '',
			'from_name'           => '',
			'from_email'          => '',
			'notify_email'        => '',
			'mail_subject'        => 'Ihre Anmeldung: {event}',
			'mail_intro'          => "Guten Tag {name},\n\nvielen Dank für Ihre Anmeldung. Wir haben Sie für folgende Veranstaltung vorgemerkt:",
			'mail_outro'          => 'Wenn Sie nicht teilnehmen können, geben Sie uns bitte kurz Bescheid.',
			'consent_text'        => 'Ich bin damit einverstanden, dass meine Angaben zur Durchführung der Veranstaltung verarbeitet werden.',
			'privacy_url'         => '',
			'show_seats'          => 1,
			'delete_on_uninstall' => 0,
		);
	}

	public static function settings() {
		$s = get_option( self::SETTINGS, array() );
		return array_merge( self::defaults(), is_array( $s ) ? $s : array() );
	}

	/* ------------------------------------------------------------------- Datum */

	public static function tz() {
		return wp_timezone();
	}

	/** Ortszeit „Y-m-d H:i“ in Unix-Zeit. 0 bei ungültiger Angabe. */
	public static function ts( $local ) {
		if ( ! is_string( $local ) || ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $local ) ) {
			return 0;
		}
		$d = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $local, self::tz() );
		return $d ? (int) $d->getTimestamp() : 0;
	}

	/** Aktuelle Ortszeit als „Y-m-d H:i“. */
	public static function now_local() {
		return wp_date( 'Y-m-d H:i', time(), self::tz() );
	}

	public static function clean_date( $v ) {
		$v = is_string( $v ) ? trim( $v ) : '';
		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return $v;
		}
		return '';
	}

	public static function clean_time( $v ) {
		$v = is_string( $v ) ? trim( $v ) : '';
		if ( preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', $v ) ) {
			return $v;
		}
		return '';
	}

	/** Deutsches Datum mit Wochentag, unabhängig von der Sprache der Website. */
	public static function fmt_date( $date ) {
		$ts = self::ts( $date . ' 12:00' );
		if ( ! $ts ) {
			return '';
		}
		$days = array( 'So.', 'Mo.', 'Di.', 'Mi.', 'Do.', 'Fr.', 'Sa.' );
		return $days[ (int) wp_date( 'w', $ts, self::tz() ) ] . ', ' . wp_date( 'd.m.Y', $ts, self::tz() );
	}

	/** Zeitraum eines Events in lesbarer Form. */
	public static function fmt_range( $start, $end ) {
		if ( ! self::ts( $start ) ) {
			return '';
		}
		$sd  = substr( $start, 0, 10 );
		$st  = substr( $start, 11 );
		$out = self::fmt_date( $sd ) . ', ' . $st;
		if ( self::ts( $end ) ) {
			$ed = substr( $end, 0, 10 );
			$et = substr( $end, 11 );
			if ( $ed === $sd ) {
				$out .= '–' . $et . ' Uhr';
			} else {
				$out .= ' Uhr bis ' . self::fmt_date( $ed ) . ', ' . $et . ' Uhr';
			}
		} else {
			$out .= ' Uhr';
		}
		return $out;
	}

	/* ------------------------------------------------------------------ Events */

	/**
	 * Event als Array oder null.
	 *
	 * @return array|null
	 */
	public static function event( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || self::PT_EVENT !== $post->post_type || 'trash' === $post->post_status ) {
			return null;
		}
		$id      = (int) $post->ID;
		$program = get_post_meta( $id, '_cev_program', true );
		$event   = array(
			'id'       => $id,
			'title'    => $post->post_title,
			'slug'     => $post->post_name,
			'status'   => 'publish' === $post->post_status ? 'publish' : 'draft',
			'desc'     => $post->post_content,
			'start'    => (string) get_post_meta( $id, '_cev_start', true ),
			'end'      => (string) get_post_meta( $id, '_cev_end', true ),
			'online'   => (bool) get_post_meta( $id, '_cev_online', true ),
			'location' => (string) get_post_meta( $id, '_cev_location', true ),
			'capacity' => (int) get_post_meta( $id, '_cev_capacity', true ),
			'image_id' => (int) get_post_meta( $id, '_cev_image_id', true ),
			'reg_open' => '0' !== (string) get_post_meta( $id, '_cev_reg_open', true ),
			'page_id'  => (int) get_post_meta( $id, '_cev_page_id', true ),
			'program'  => is_array( $program ) ? $program : array(),
		);
		return (array) apply_filters( 'chili_ev_event', $event );
	}

	/**
	 * Events, sortiert nach Beginn.
	 *
	 * @param string $which all | upcoming | past
	 * @param bool   $only_published Nur veröffentlichte.
	 * @param int    $limit Anzahl, -1 = alle.
	 * @return array[]
	 */
	public static function events( $which = 'all', $only_published = false, $limit = -1 ) {
		$args = array(
			'post_type'      => self::PT_EVENT,
			'post_status'    => $only_published ? 'publish' : array( 'publish', 'draft' ),
			'posts_per_page' => (int) $limit,
			'meta_key'       => '_cev_start', // phpcs:ignore WordPress.DB.SlowDBQuery
			'orderby'        => 'meta_value',
			'order'          => 'past' === $which ? 'DESC' : 'ASC',
			'fields'         => 'ids',
		);
		if ( 'upcoming' === $which || 'past' === $which ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'key'     => '_cev_end',
					'value'   => self::now_local(),
					'compare' => 'upcoming' === $which ? '>=' : '<',
					'type'    => 'CHAR',
				),
			);
		}
		$out = array();
		foreach ( get_posts( $args ) as $id ) {
			$e = self::event( $id );
			if ( $e ) {
				$out[] = $e;
			}
		}
		return $out;
	}

	/**
	 * Event speichern.
	 *
	 * @param int   $id   0 = neu.
	 * @param array $data title, desc, start, end, online, location, capacity, image_id, reg_open, status, program.
	 * @return int|\WP_Error
	 */
	public static function save_event( $id, array $data ) {
		$id    = (int) $id;
		$title = isset( $data['title'] ) ? sanitize_text_field( $data['title'] ) : '';
		if ( '' === $title ) {
			return new \WP_Error( 'chili_ev_title', 'Bitte geben Sie einen Titel ein.' );
		}
		$start = isset( $data['start'] ) ? (string) $data['start'] : '';
		$end   = isset( $data['end'] ) ? (string) $data['end'] : '';
		if ( ! self::ts( $start ) ) {
			return new \WP_Error( 'chili_ev_start', 'Bitte geben Sie Datum und Uhrzeit für den Beginn an.' );
		}
		if ( ! self::ts( $end ) ) {
			$end = $start;
		}
		if ( self::ts( $end ) < self::ts( $start ) ) {
			return new \WP_Error( 'chili_ev_end', 'Das Ende liegt vor dem Beginn.' );
		}
		if ( $id && ! self::event( $id ) ) {
			return new \WP_Error( 'chili_ev_missing', 'Das Event wurde nicht gefunden.' );
		}

		$args = array(
			'post_type'    => self::PT_EVENT,
			'post_title'   => $title,
			'post_content' => isset( $data['desc'] ) ? wp_kses_post( $data['desc'] ) : '',
			'post_status'  => isset( $data['status'] ) && 'draft' === $data['status'] ? 'draft' : 'publish',
		);
		if ( $id ) {
			$args['ID'] = $id;
			$res        = wp_update_post( wp_slash( $args ), true );
		} else {
			$res = wp_insert_post( wp_slash( $args ), true );
		}
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$id = (int) $res;

		update_post_meta( $id, '_cev_start', $start );
		update_post_meta( $id, '_cev_end', $end );
		update_post_meta( $id, '_cev_online', empty( $data['online'] ) ? 0 : 1 );
		update_post_meta( $id, '_cev_location', isset( $data['location'] ) ? sanitize_text_field( $data['location'] ) : '' );
		update_post_meta( $id, '_cev_capacity', isset( $data['capacity'] ) ? max( 0, (int) $data['capacity'] ) : 0 );
		update_post_meta( $id, '_cev_image_id', isset( $data['image_id'] ) ? max( 0, (int) $data['image_id'] ) : 0 );
		update_post_meta( $id, '_cev_reg_open', isset( $data['reg_open'] ) && ! $data['reg_open'] ? '0' : '1' );
		if ( isset( $data['program'] ) && is_array( $data['program'] ) ) {
			update_post_meta( $id, '_cev_program', wp_slash( self::clean_program( $data['program'], substr( $start, 0, 10 ) ) ) );
		}
		do_action( 'chili_ev_event_stored', $id );
		return $id;
	}

	/**
	 * Programmpunkte bereinigen und nach Tag und Uhrzeit sortieren.
	 */
	public static function clean_program( array $rows, $default_date = '' ) {
		$out = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$title = isset( $row['title'] ) ? sanitize_text_field( $row['title'] ) : '';
			if ( '' === $title ) {
				continue;
			}
			$date = self::clean_date( isset( $row['date'] ) ? $row['date'] : '' );
			$item = array(
				'date'     => '' !== $date ? $date : $default_date,
				'start'    => self::clean_time( isset( $row['start'] ) ? $row['start'] : '' ),
				'end'      => self::clean_time( isset( $row['end'] ) ? $row['end'] : '' ),
				'title'    => $title,
				'desc'     => isset( $row['desc'] ) ? sanitize_textarea_field( $row['desc'] ) : '',
				'room'     => isset( $row['room'] ) ? sanitize_text_field( $row['room'] ) : '',
				'type'     => isset( $row['type'] ) && 'pause' === $row['type'] ? 'pause' : 'talk',
				'speakers' => array(),
			);
			if ( isset( $row['speakers'] ) && is_array( $row['speakers'] ) ) {
				foreach ( $row['speakers'] as $sid ) {
					$sid = (int) $sid;
					if ( $sid > 0 && self::speaker( $sid ) ) {
						$item['speakers'][] = $sid;
					}
				}
				$item['speakers'] = array_values( array_unique( $item['speakers'] ) );
			}
			$out[] = $item;
		}
		usort(
			$out,
			function ( $a, $b ) {
				return strcmp( $a['date'] . ' ' . $a['start'] . ' ' . $a['room'], $b['date'] . ' ' . $b['start'] . ' ' . $b['room'] );
			}
		);
		return $out;
	}

	public static function delete_event( $id ) {
		if ( ! self::event( $id ) ) {
			return false;
		}
		do_action( 'chili_ev_before_delete_event', (int) $id );
		Attendees::delete_for_event( (int) $id );
		wp_delete_post( (int) $id, true );
		return true;
	}

	/**
	 * WordPress-Seite mit Detail- und Anmelde-Shortcode anlegen oder im Status ändern.
	 *
	 * @return int|\WP_Error
	 */
	public static function ensure_page( $id, $status = 'draft' ) {
		$event = self::event( $id );
		if ( ! $event ) {
			return new \WP_Error( 'chili_ev_missing', 'Das Event wurde nicht gefunden.' );
		}
		$status  = 'publish' === $status ? 'publish' : 'draft';
		$page_id = $event['page_id'];
		if ( $page_id && ( ! get_post( $page_id ) || 'trash' === get_post_status( $page_id ) ) ) {
			$page_id = 0;
		}
		if ( $page_id ) {
			// Inhalt der Seite nicht überschreiben: Sie kann von Hand angepasst worden sein.
			$res = wp_update_post( array( 'ID' => $page_id, 'post_status' => $status ), true );
		} else {
			$res = wp_insert_post(
				wp_slash(
					array(
						'post_type'    => 'page',
						'post_title'   => $event['title'],
						'post_status'  => $status,
						'post_content' => '[chili_event id="' . (int) $id . '"]' . "\n\n" . '[chili_event_anmeldung id="' . (int) $id . '"]',
					)
				),
				true
			);
		}
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		update_post_meta( $id, '_cev_page_id', (int) $res );
		return (int) $res;
	}

	/** Adresse der veröffentlichten Detailseite oder leer. */
	public static function page_url( array $event ) {
		$page_id = (int) $event['page_id'];
		if ( $page_id && 'publish' === get_post_status( $page_id ) ) {
			return (string) get_permalink( $page_id );
		}
		return '';
	}

	/* ----------------------------------------------------------------- Speaker */

	/** @return array|null */
	public static function speaker( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || self::PT_SPEAKER !== $post->post_type || 'trash' === $post->post_status ) {
			return null;
		}
		$id = (int) $post->ID;
		return array(
			'id'       => $id,
			'name'     => $post->post_title,
			'bio'      => $post->post_content,
			'role'     => (string) get_post_meta( $id, '_cev_role', true ),
			'link'     => (string) get_post_meta( $id, '_cev_link', true ),
			'image_id' => (int) get_post_meta( $id, '_cev_image_id', true ),
		);
	}

	/** @return array[] */
	public static function speakers() {
		$ids = get_posts(
			array(
				'post_type'      => self::PT_SPEAKER,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'fields'         => 'ids',
			)
		);
		$out = array();
		foreach ( $ids as $id ) {
			$s = self::speaker( $id );
			if ( $s ) {
				$out[] = $s;
			}
		}
		return $out;
	}

	/** @return int|\WP_Error */
	public static function save_speaker( $id, array $data ) {
		$id   = (int) $id;
		$name = isset( $data['name'] ) ? sanitize_text_field( $data['name'] ) : '';
		if ( '' === $name ) {
			return new \WP_Error( 'chili_ev_name', 'Bitte geben Sie einen Namen ein.' );
		}
		if ( $id && ! self::speaker( $id ) ) {
			return new \WP_Error( 'chili_ev_missing', 'Das Profil wurde nicht gefunden.' );
		}
		$args = array(
			'post_type'    => self::PT_SPEAKER,
			'post_title'   => $name,
			'post_content' => isset( $data['bio'] ) ? sanitize_textarea_field( $data['bio'] ) : '',
			'post_status'  => 'publish',
		);
		if ( $id ) {
			$args['ID'] = $id;
			$res        = wp_update_post( wp_slash( $args ), true );
		} else {
			$res = wp_insert_post( wp_slash( $args ), true );
		}
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$id = (int) $res;
		update_post_meta( $id, '_cev_role', isset( $data['role'] ) ? sanitize_text_field( $data['role'] ) : '' );
		update_post_meta( $id, '_cev_link', isset( $data['link'] ) ? esc_url_raw( $data['link'], array( 'http', 'https' ) ) : '' );
		update_post_meta( $id, '_cev_image_id', isset( $data['image_id'] ) ? max( 0, (int) $data['image_id'] ) : 0 );
		return $id;
	}

	public static function delete_speaker( $id ) {
		if ( ! self::speaker( $id ) ) {
			return false;
		}
		wp_delete_post( (int) $id, true );
		return true;
	}

	/** Speaker-IDs, die im Programm eines Events vorkommen (in Reihenfolge des Programms). */
	public static function event_speaker_ids( array $event ) {
		$ids = array();
		foreach ( $event['program'] as $item ) {
			foreach ( (array) $item['speakers'] as $sid ) {
				$ids[ (int) $sid ] = true;
			}
		}
		return array_keys( $ids );
	}
}
