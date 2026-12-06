<?php
/**
 * Backend-Oberfläche.
 *
 * Erweiterungspunkte für das Pro-Add-on:
 *  - Filter chili_ev_tabs              (Reiter ergänzen; Inhalt über Action chili_ev_tab_{slug})
 *  - Action chili_ev_event_form        (zusätzliche Abschnitte im Event-Formular)
 *  - Action chili_ev_event_saved       (nach dem Speichern, mit den Formulardaten)
 *  - Filter chili_ev_event_row_actions (Aktionen in der Event-Liste)
 *  - Filter chili_ev_attendee_actions  (Aktionen in der Teilnehmerliste)
 *  - Filter chili_ev_csv_head / chili_ev_csv_row (Spalten des CSV-Exports)
 *  - Filter chili_ev_has_pro           (blendet den Pro-Hinweis aus)
 */

namespace Chili\Events;

defined( 'ABSPATH' ) || exit;

class Admin {

	const SLUG = 'chili-events';

	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		foreach ( array( 'save_event', 'delete_event', 'save_speaker', 'delete_speaker', 'att_status', 'att_delete', 'att_add', 'export', 'settings' ) as $action ) {
			add_action( 'admin_post_chili_ev_' . $action, array( __CLASS__, 'handle_' . $action ) );
		}
	}

	public static function menu() {
		add_menu_page( 'Pimenta Events', 'Pimenta Events', 'manage_options', self::SLUG, array( __CLASS__, 'page' ), 'dashicons-calendar-alt', 57 );
	}

	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'chili-events-admin', CHILI_EV_URL . 'assets/admin.css', array(), CHILI_EV_VERSION );
		wp_enqueue_script( 'chili-events-admin', CHILI_EV_URL . 'assets/admin.js', array( 'jquery' ), CHILI_EV_VERSION, true );
	}

	/* ---------------------------------------------------------------- Hilfsfunktionen */

	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	public static function guard( $nonce_action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Keine Berechtigung.', 403 );
		}
		check_admin_referer( $nonce_action );
	}

	public static function flash( $ok, $msg ) {
		set_transient( 'chili_ev_msg_' . get_current_user_id(), array( 'ok' => (bool) $ok, 'msg' => (string) $msg ), 120 );
	}

	private static function back( $url ) {
		wp_safe_redirect( $url );
		exit;
	}

	private static function notices() {
		$key = 'chili_ev_msg_' . get_current_user_id();
		$m   = get_transient( $key );
		if ( is_array( $m ) ) {
			delete_transient( $key );
			echo '<div class="notice ' . ( $m['ok'] ? 'notice-success' : 'notice-error' ) . ' is-dismissible"><p>' . esc_html( $m['msg'] ) . '</p></div>';
		}
	}

	public static function tabs() {
		$tabs = array(
			'events'        => 'Events',
			'speaker'       => 'Speaker',
			'teilnehmer'    => 'Teilnehmer',
			'einstellungen' => 'Einstellungen',
			'info'          => 'Hinweise',
		);
		return (array) apply_filters( 'chili_ev_tabs', $tabs );
	}

	/** Auswahlfeld für ein Bild aus der Mediathek. */
	public static function media_field( $name, $image_id, $label = 'Bild wählen' ) {
		$image_id = (int) $image_id;
		$src      = $image_id ? wp_get_attachment_image_url( $image_id, 'thumbnail' ) : '';
		echo '<span class="chili-ev-media"><input type="hidden" name="' . esc_attr( $name ) . '" value="' . (int) $image_id . '">';
		echo '<img class="chili-ev-media-img" src="' . esc_url( (string) $src ) . '" alt=""' . ( $src ? '' : ' hidden' ) . '> ';
		echo '<button type="button" class="button chili-ev-media-pick">' . esc_html( $label ) . '</button> ';
		echo '<button type="button" class="button-link chili-ev-media-clear"' . ( $image_id ? '' : ' hidden' ) . '>Entfernen</button></span>';
	}

	/** Auswahlliste der Events. */
	public static function event_select( $name, $selected, array $events, $empty = '' ) {
		echo '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( 'cev-' . $name ) . '">';
		if ( '' !== $empty ) {
			echo '<option value="0">' . esc_html( $empty ) . '</option>';
		}
		foreach ( $events as $e ) {
			echo '<option value="' . (int) $e['id'] . '"' . selected( (int) $selected, (int) $e['id'], false ) . '>' . esc_html( $e['title'] . ' (' . wp_date( 'd.m.Y', Store::ts( $e['start'] ), Store::tz() ) . ')' ) . '</option>';
		}
		echo '</select>';
	}

	/* ------------------------------------------------------------------------ Seite */

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Keine Berechtigung.', 403 );
		}
		$tabs = self::tabs();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'events'; // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'edit' !== $tab && ! isset( $tabs[ $tab ] ) ) {
			$tab = 'events';
		}

		echo '<div class="wrap chili-admin chili-ev-admin"><h1>Pimenta Events <span class="chili-ver">' . esc_html( CHILI_EV_VERSION ) . '</span></h1>';
		self::notices();
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $slug => $label ) {
			$active = ( $tab === $slug || ( 'edit' === $tab && 'events' === $slug ) ) ? ' nav-tab-active' : '';
			echo '<a class="nav-tab' . esc_attr( $active ) . '" href="' . esc_url( self::url( array( 'tab' => $slug ) ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';

		switch ( $tab ) {
			case 'edit':
				self::view_edit();
				break;
			case 'speaker':
				self::view_speakers();
				break;
			case 'teilnehmer':
				self::view_attendees();
				break;
			case 'einstellungen':
				self::view_settings();
				break;
			case 'info':
				self::view_info();
				break;
			case 'events':
				self::view_list();
				break;
			default:
				/** Inhalt eines von einer Erweiterung ergänzten Reiters. */
				do_action( 'chili_ev_tab_' . $tab );
		}
		echo '</div>';
	}

	/* ------------------------------------------------------------------------- Liste */

	private static function view_list() {
		$events = array_merge( Store::events( 'upcoming' ), Store::events( 'past' ) );
		echo '<p class="chili-actions"><a class="button button-primary" href="' . esc_url( self::url( array( 'tab' => 'edit' ) ) ) . '">+ Neues Event</a></p>';
		if ( ! $events ) {
			echo '<div class="chili-empty"><h2>Noch kein Event</h2><p>Legen Sie Ihr erstes Event an. Speaker-Profile erstellen Sie im Reiter „Speaker“ und ordnen sie dann im Programm zu. Mit „WordPress-Seite anlegen“ entsteht automatisch eine Seite mit Programm und Anmeldeformular.</p><p>Liste aller kommenden Events: <code>[chili_events]</code></p></div>';
			return;
		}
		echo '<table class="widefat striped chili-table"><thead><tr><th>Event</th><th>Termin</th><th>Ort</th><th>Plätze</th><th>Status</th><th>Shortcodes</th><th></th></tr></thead><tbody>';
		$now = time();
		foreach ( $events as $e ) {
			$id    = (int) $e['id'];
			$taken = Attendees::seats_taken( $id );
			$past  = Store::ts( $e['end'] ) < $now;
			$page  = $e['page_id'] ? get_post( $e['page_id'] ) : null;
			if ( $page && 'trash' === $page->post_status ) {
				$page = null;
			}
			echo '<tr' . ( $past ? ' class="chili-ev-past"' : '' ) . '><td><strong><a href="' . esc_url( self::url( array( 'tab' => 'edit', 'id' => $id ) ) ) . '">' . esc_html( $e['title'] ) . '</a></strong>';
			if ( $page ) {
				echo '<br><span class="chili-muted">Seite (' . ( 'publish' === $page->post_status ? 'veröffentlicht' : 'Entwurf' ) . '): <a href="' . esc_url( get_permalink( $page->ID ) ) . '" target="_blank" rel="noopener">ansehen</a> · <a href="' . esc_url( (string) get_edit_post_link( $page->ID ) ) . '">bearbeiten</a></span>';
			}
			echo '</td><td>' . esc_html( Store::fmt_range( $e['start'], $e['end'] ) ) . ( $past ? '<br><span class="chili-muted">vorbei</span>' : '' ) . '</td>';
			echo '<td>' . esc_html( Render::where( $e ) ) . '</td>';
			echo '<td><a href="' . esc_url( self::url( array( 'tab' => 'teilnehmer', 'event' => $id ) ) ) . '">' . (int) $taken . ( $e['capacity'] > 0 ? ' von ' . (int) $e['capacity'] : '' ) . '</a></td>';
			echo '<td>' . ( 'publish' === $e['status'] ? 'Veröffentlicht' : 'Entwurf' ) . ( $e['reg_open'] ? '' : '<br><span class="chili-muted">Anmeldung geschlossen</span>' ) . '</td>';
			echo '<td><code>[chili_event id="' . (int) $id . '"]</code><br><code>[chili_event_anmeldung id="' . (int) $id . '"]</code></td><td class="chili-row-actions">';
			$actions = array(
				'edit'      => '<a href="' . esc_url( self::url( array( 'tab' => 'edit', 'id' => $id ) ) ) . '">Bearbeiten</a>',
				'attendees' => '<a href="' . esc_url( self::url( array( 'tab' => 'teilnehmer', 'event' => $id ) ) ) . '">Teilnehmer</a>',
			);
			$actions = array_map( 'wp_kses_post', array_map( 'strval', (array) apply_filters( 'chili_ev_event_row_actions', $actions, $e ) ) );
			$del     = wp_nonce_url( admin_url( 'admin-post.php?action=chili_ev_delete_event&id=' . $id ), 'chili_ev_delete_event_' . $id );
			echo implode( ' · ', $actions ); // phpcs:ignore WordPress.Security.EscapeOutput -- jeder Teil wurde mit wp_kses_post bereinigt.
			echo ' · <a class="chili-del" href="' . esc_url( $del ) . '" onclick="return confirm(\'Dieses Event mit allen Anmeldungen endgültig löschen?\');">Löschen</a>';
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="description">Liste aller kommenden Events auf einer Seite: <code>[chili_events]</code> · nur die nächsten drei: <code>[chili_events anzahl="3"]</code> · vergangene: <code>[chili_events vergangene="1"]</code></p>';
	}

	/* ------------------------------------------------------------------ Bearbeiten */

	private static function program_row( $i, array $item, array $speakers ) {
		$n = 'prog[' . $i . ']';
		echo '<tr class="chili-ev-prog-row">';
		echo '<td><input type="date" name="' . esc_attr( $n ) . '[date]" value="' . esc_attr( $item['date'] ) . '" aria-label="Tag"></td>';
		echo '<td><input type="time" name="' . esc_attr( $n ) . '[start]" value="' . esc_attr( $item['start'] ) . '" aria-label="Beginn"> – <input type="time" name="' . esc_attr( $n ) . '[end]" value="' . esc_attr( $item['end'] ) . '" aria-label="Ende"></td>';
		echo '<td><input type="text" class="chili-ev-wide" name="' . esc_attr( $n ) . '[title]" value="' . esc_attr( $item['title'] ) . '" placeholder="Titel des Programmpunkts" aria-label="Titel"><br>';
		echo '<textarea class="chili-ev-wide" rows="2" name="' . esc_attr( $n ) . '[desc]" placeholder="Kurzbeschreibung (optional)" aria-label="Beschreibung">' . esc_textarea( $item['desc'] ) . '</textarea></td>';
		echo '<td><input type="text" name="' . esc_attr( $n ) . '[room]" value="' . esc_attr( $item['room'] ) . '" placeholder="Raum oder Track" aria-label="Raum oder Track"><br>';
		echo '<label><input type="checkbox" name="' . esc_attr( $n ) . '[type]" value="pause"' . checked( 'pause', $item['type'], false ) . '> Pause</label></td>';
		echo '<td><select multiple size="3" name="' . esc_attr( $n ) . '[speakers][]" aria-label="Speaker">';
		foreach ( $speakers as $sp ) {
			echo '<option value="' . (int) $sp['id'] . '"' . selected( in_array( (int) $sp['id'], array_map( 'intval', $item['speakers'] ), true ), true, false ) . '>' . esc_html( $sp['name'] ) . '</option>';
		}
		echo '</select></td>';
		echo '<td><button type="button" class="button-link chili-del chili-ev-prog-del" aria-label="Programmpunkt entfernen">Entfernen</button></td></tr>';
	}

	private static function view_edit() {
		$id    = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$event = $id ? Store::event( $id ) : null;
		if ( $id && ! $event ) {
			echo '<div class="notice notice-error"><p>Das Event wurde nicht gefunden.</p></div>';
			return;
		}
		$e = $event ? $event : array(
			'id'       => 0,
			'title'    => '',
			'status'   => 'publish',
			'desc'     => '',
			'start'    => '',
			'end'      => '',
			'online'   => false,
			'location' => '',
			'capacity' => 0,
			'image_id' => 0,
			'reg_open' => true,
			'page_id'  => 0,
			'program'  => array(),
		);
		$page = $e['page_id'] ? get_post( $e['page_id'] ) : null;
		if ( $page && 'trash' === $page->post_status ) {
			$page = null;
		}
		$speakers = Store::speakers();
		$empty    = array( 'date' => substr( $e['start'], 0, 10 ), 'start' => '', 'end' => '', 'title' => '', 'desc' => '', 'room' => '', 'type' => 'talk', 'speakers' => array() );

		echo '<h2>' . ( $event ? 'Event bearbeiten' : 'Neues Event' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'chili_ev_save_event' );
		echo '<input type="hidden" name="action" value="chili_ev_save_event"><input type="hidden" name="id" value="' . (int) $id . '">';
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th><label for="cev-title">Titel</label></th><td><input class="regular-text" id="cev-title" name="title" value="' . esc_attr( $e['title'] ) . '" required></td></tr>';
		echo '<tr><th>Beginn</th><td><input type="date" name="start_date" value="' . esc_attr( substr( $e['start'], 0, 10 ) ) . '" required aria-label="Datum Beginn"> <input type="time" name="start_time" value="' . esc_attr( substr( $e['start'], 11 ) ) . '" required aria-label="Uhrzeit Beginn"> Uhr</td></tr>';
		echo '<tr><th>Ende</th><td><input type="date" name="end_date" value="' . esc_attr( substr( $e['end'], 0, 10 ) ) . '" aria-label="Datum Ende"> <input type="time" name="end_time" value="' . esc_attr( substr( $e['end'], 11 ) ) . '" aria-label="Uhrzeit Ende"> Uhr<p class="description">Zeiten gelten in der Zeitzone der Website (' . esc_html( wp_timezone_string() ) . ').</p></td></tr>';
		echo '<tr><th><label for="cev-location">Ort</label></th><td><input class="regular-text" id="cev-location" name="location" value="' . esc_attr( $e['location'] ) . '" placeholder="zum Beispiel Kongresshalle, Musterstraße 1, 12345 Musterstadt"><br><label><input type="checkbox" name="online" value="1"' . checked( $e['online'], true, false ) . '> Online-Veranstaltung (das Feld „Ort“ kann dann zum Beispiel „Videokonferenz“ enthalten)</label></td></tr>';
		echo '<tr><th><label for="cev-desc">Beschreibung</label></th><td><textarea class="large-text" id="cev-desc" name="desc" rows="8">' . esc_textarea( $e['desc'] ) . '</textarea><p class="description">Absätze durch Leerzeilen trennen. Einfache Formatierung mit HTML ist möglich (zum Beispiel &lt;strong&gt;, &lt;a&gt;, &lt;ul&gt;).</p></td></tr>';
		echo '<tr><th>Bild</th><td>';
		self::media_field( 'image_id', $e['image_id'] );
		echo '</td></tr>';
		echo '<tr><th><label for="cev-capacity">Kapazität</label></th><td><input type="number" min="0" step="1" class="small-text" id="cev-capacity" name="capacity" value="' . (int) $e['capacity'] . '"> Plätze <span class="chili-muted">(0 = unbegrenzt)</span></td></tr>';
		echo '<tr><th>Anmeldung</th><td><label><input type="checkbox" name="reg_open" value="1"' . checked( $e['reg_open'], true, false ) . '> Anmeldung geöffnet</label><p class="description">Die Anmeldung schließt automatisch, wenn das Event beginnt oder ausgebucht ist.</p></td></tr>';
		echo '<tr><th>Sichtbarkeit</th><td><select name="status"><option value="publish"' . selected( 'publish', $e['status'], false ) . '>Veröffentlicht</option><option value="draft"' . selected( 'draft', $e['status'], false ) . '>Entwurf (nur für Administratoren sichtbar)</option></select></td></tr>';
		echo '<tr><th>WordPress-Seite</th><td><label><input type="checkbox" name="make_page" value="1"' . checked( ! $event || (bool) $page, true, false ) . '> Seite mit Details und Anmeldeformular anlegen</label><br>Status der Seite: <select name="page_status"><option value="draft"' . selected( ! $page || 'publish' !== $page->post_status, true, false ) . '>Entwurf</option><option value="publish"' . selected( $page && 'publish' === $page->post_status, true, false ) . '>Veröffentlicht</option></select>';
		if ( $page ) {
			echo ' · <a href="' . esc_url( get_permalink( $page->ID ) ) . '" target="_blank" rel="noopener">ansehen</a> · <a href="' . esc_url( (string) get_edit_post_link( $page->ID ) ) . '">bearbeiten</a>';
		}
		echo '<p class="description">Die Event-Liste <code>[chili_events]</code> verlinkt auf diese Seite, sobald sie veröffentlicht ist. Der Inhalt einer bestehenden Seite wird nicht überschrieben.</p></td></tr>';
		echo '</table>';

		echo '<h2>Programm</h2>';
		if ( ! $speakers ) {
			echo '<p class="description">Noch keine Speaker angelegt. Profile erstellen Sie im Reiter <a href="' . esc_url( self::url( array( 'tab' => 'speaker' ) ) ) . '">Speaker</a>.</p>';
		}
		echo '<table class="widefat chili-ev-prog"><thead><tr><th>Tag</th><th>Zeit</th><th>Programmpunkt</th><th>Raum / Track</th><th>Speaker</th><th></th></tr></thead><tbody id="chili-ev-prog-body">';
		$i = 0;
		foreach ( $e['program'] as $item ) {
			self::program_row( $i++, array_merge( $empty, $item ), $speakers );
		}
		for ( $k = 0; $k < ( $e['program'] ? 1 : 3 ); $k++ ) {
			self::program_row( $i++, $empty, $speakers );
		}
		echo '</tbody></table>';
		echo '<template id="chili-ev-prog-tpl">';
		self::program_row( '__i__', $empty, $speakers );
		echo '</template>';
		echo '<p><button type="button" class="button" id="chili-ev-prog-add" data-next="' . (int) $i . '">+ Programmpunkt</button> <span class="description">Zeilen ohne Titel werden nicht gespeichert. Das Programm wird nach Tag und Uhrzeit sortiert. Mehrere Speaker wählen Sie mit gedrückter Strg- oder Befehlstaste.</span></p>';

		/** Zusätzliche Abschnitte (Pro-Add-on). */
		do_action( 'chili_ev_event_form', $event );

		echo '<p class="submit"><button class="button button-primary button-large" type="submit">Event speichern</button> <a class="button" href="' . esc_url( self::url() ) . '">Zurück zur Liste</a></p></form>';

		if ( $event ) {
			echo '<div class="chili-box" style="max-width:760px"><h3>Einbinden</h3><p>Detail mit Programm und Speakern: <code>[chili_event id="' . (int) $id . '"]</code></p><p>Anmeldeformular: <code>[chili_event_anmeldung id="' . (int) $id . '"]</code></p><p>Kalenderdatei: <a href="' . esc_url( Render::ical_url( $id ) ) . '">' . esc_html( Render::ical_url( $id ) ) . '</a></p><p class="description">Die Shortcodes funktionieren im Block-Editor und im Shortcode-Widget von Elementor.</p></div>';
		}
	}

	/* --------------------------------------------------------------------- Speaker */

	private static function view_speakers() {
		$id      = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$is_new  = isset( $_GET['neu'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$speaker = $id ? Store::speaker( $id ) : null;

		if ( $speaker || $is_new ) {
			$sp = $speaker ? $speaker : array( 'id' => 0, 'name' => '', 'bio' => '', 'role' => '', 'link' => '', 'image_id' => 0 );
			echo '<h2>' . ( $speaker ? 'Speaker bearbeiten' : 'Neuer Speaker' ) . '</h2>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'chili_ev_save_speaker' );
			echo '<input type="hidden" name="action" value="chili_ev_save_speaker"><input type="hidden" name="id" value="' . (int) $sp['id'] . '">';
			echo '<table class="form-table" role="presentation">';
			echo '<tr><th><label for="cev-sp-name">Name</label></th><td><input class="regular-text" id="cev-sp-name" name="name" value="' . esc_attr( $sp['name'] ) . '" required></td></tr>';
			echo '<tr><th><label for="cev-sp-role">Funktion</label></th><td><input class="regular-text" id="cev-sp-role" name="role" value="' . esc_attr( $sp['role'] ) . '" placeholder="zum Beispiel Leiterin Export, Muster GmbH"></td></tr>';
			echo '<tr><th>Foto</th><td>';
			self::media_field( 'image_id', $sp['image_id'], 'Foto wählen' );
			echo '</td></tr>';
			echo '<tr><th><label for="cev-sp-bio">Kurzbiografie</label></th><td><textarea class="large-text" id="cev-sp-bio" name="bio" rows="5">' . esc_textarea( $sp['bio'] ) . '</textarea></td></tr>';
			echo '<tr><th><label for="cev-sp-link">Link</label></th><td><input type="url" class="regular-text" id="cev-sp-link" name="link" value="' . esc_attr( $sp['link'] ) . '" placeholder="https://"></td></tr>';
			echo '</table><p class="submit"><button class="button button-primary" type="submit">Speaker speichern</button> <a class="button" href="' . esc_url( self::url( array( 'tab' => 'speaker' ) ) ) . '">Zurück zur Liste</a></p></form>';
			echo '<p class="description">Bitte veröffentlichen Sie Fotos und Angaben zu Personen nur mit deren Einverständnis.</p>';
			return;
		}

		$speakers = Store::speakers();
		echo '<p class="chili-actions"><a class="button button-primary" href="' . esc_url( self::url( array( 'tab' => 'speaker', 'neu' => 1 ) ) ) . '">+ Neuer Speaker</a></p>';
		if ( ! $speakers ) {
			echo '<div class="chili-empty"><h2>Noch kein Speaker</h2><p>Legen Sie Profile mit Foto, Funktion, Kurzbiografie und Link an. Im Programm eines Events ordnen Sie die Speaker den Programmpunkten zu. Auf der Event-Seite erscheinen alle Speaker, die im Programm vorkommen.</p></div>';
			return;
		}
		echo '<table class="widefat striped chili-table"><thead><tr><th style="width:60px">Foto</th><th>Name</th><th>Funktion</th><th>Link</th><th></th></tr></thead><tbody>';
		foreach ( $speakers as $sp ) {
			$sid = (int) $sp['id'];
			$img = $sp['image_id'] ? wp_get_attachment_image( $sp['image_id'], array( 44, 44 ), false, array( 'class' => 'chili-ev-avatar' ) ) : '';
			$del = wp_nonce_url( admin_url( 'admin-post.php?action=chili_ev_delete_speaker&id=' . $sid ), 'chili_ev_delete_speaker_' . $sid );
			echo '<tr><td>' . wp_kses_post( $img ) . '</td><td><strong><a href="' . esc_url( self::url( array( 'tab' => 'speaker', 'id' => $sid ) ) ) . '">' . esc_html( $sp['name'] ) . '</a></strong></td><td>' . esc_html( $sp['role'] ) . '</td>';
			echo '<td>' . ( '' !== $sp['link'] ? '<a href="' . esc_url( $sp['link'] ) . '" target="_blank" rel="noopener">' . esc_html( $sp['link'] ) . '</a>' : '' ) . '</td>';
			echo '<td><a href="' . esc_url( self::url( array( 'tab' => 'speaker', 'id' => $sid ) ) ) . '">Bearbeiten</a> · <a class="chili-del" href="' . esc_url( $del ) . '" onclick="return confirm(\'Dieses Speaker-Profil löschen?\');">Löschen</a></td></tr>';
		}
		echo '</tbody></table>';
	}

	/* ------------------------------------------------------------------ Teilnehmer */

	private static function view_attendees() {
		$events = array_merge( Store::events( 'upcoming' ), Store::events( 'past' ) );
		if ( ! $events ) {
			echo '<div class="chili-empty"><h2>Noch kein Event</h2><p>Sobald Sie ein Event angelegt haben, sehen Sie hier die Anmeldungen.</p></div>';
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification -- reine Filter der Ansicht.
		$event_id = isset( $_GET['event'] ) ? (int) $_GET['event'] : (int) $events[0]['id'];
		$status   = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$search   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable
		$event = Store::event( $event_id );
		if ( ! $event ) {
			$event    = $events[0];
			$event_id = (int) $event['id'];
		}
		$statuses = Attendees::statuses();
		if ( ! isset( $statuses[ $status ] ) ) {
			$status = '';
		}

		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="chili-ev-filter"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '"><input type="hidden" name="tab" value="teilnehmer">';
		echo '<label for="cev-event">Event</label> ';
		self::event_select( 'event', $event_id, $events );
		echo ' <label for="cev-status">Status</label> <select name="status" id="cev-status"><option value="">Alle</option>';
		foreach ( $statuses as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $status, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> <label for="cev-s" class="screen-reader-text">Suche</label><input type="search" id="cev-s" name="s" value="' . esc_attr( $search ) . '" placeholder="Name, Firma, E-Mail, Nummer"> <button class="button" type="submit">Anzeigen</button></form>';

		$counts = Attendees::counts( $event_id );
		$taken  = Attendees::seats_taken( $event_id );
		echo '<p class="chili-ev-counts"><strong>' . esc_html( $event['title'] ) . '</strong> · ' . esc_html( Store::fmt_range( $event['start'], $event['end'] ) ) . '<br>Belegte Plätze: <strong>' . (int) $taken . ( $event['capacity'] > 0 ? ' von ' . (int) $event['capacity'] : ' (unbegrenzt)' ) . '</strong>';
		foreach ( $statuses as $key => $label ) {
			echo ' · ' . esc_html( $label ) . ': ' . (int) ( isset( $counts[ $key ] ) ? $counts[ $key ] : 0 );
		}
		$export = wp_nonce_url( admin_url( 'admin-post.php?action=chili_ev_export&event=' . $event_id ), 'chili_ev_export_' . $event_id );
		echo '</p><p class="chili-actions"><a class="button" href="' . esc_url( $export ) . '">CSV-Export</a></p>';

		$rows = Attendees::for_event( $event_id, $status, $search );
		if ( ! $rows ) {
			echo '<p class="chili-muted">Keine Einträge für diese Auswahl.</p>';
		} else {
			echo '<table class="widefat striped chili-table"><thead><tr><th>Name</th><th>Firma</th><th>E-Mail</th><th>Status</th><th>Nummer</th><th>Angemeldet am</th><th>Aktionen</th></tr></thead><tbody>';
			foreach ( $rows as $r ) {
				$rid = (int) $r->id;
				echo '<tr><td><strong>' . esc_html( $r->name ) . '</strong>' . ( '' !== $r->ticket ? '<br><span class="chili-muted">' . esc_html( $r->ticket ) . '</span>' : '' ) . '</td><td>' . esc_html( $r->company ) . '</td><td><a href="mailto:' . esc_attr( $r->email ) . '">' . esc_html( $r->email ) . '</a></td>';
				echo '<td><span class="chili-ev-status chili-ev-status-' . esc_attr( $r->status ) . '">' . esc_html( Attendees::status_label( $r->status ) ) . '</span></td><td><code>' . esc_html( $r->code ) . '</code></td>';
				echo '<td>' . esc_html( wp_date( 'd.m.Y H:i', strtotime( $r->created_at . ' UTC' ) ) ) . '</td><td>';
				$actions = array();
				foreach ( array( 'angemeldet' => 'Angemeldet', 'anwesend' => 'Anwesend', 'storniert' => 'Stornieren' ) as $to => $label ) {
					if ( $to === $r->status ) {
						continue;
					}
					$url            = wp_nonce_url( admin_url( 'admin-post.php?action=chili_ev_att_status&id=' . $rid . '&to=' . $to ), 'chili_ev_att_status_' . $rid );
					$actions[ $to ] = '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
				}
				$actions = (array) apply_filters( 'chili_ev_attendee_actions', $actions, $r, $event );
				$del     = wp_nonce_url( admin_url( 'admin-post.php?action=chili_ev_att_delete&id=' . $rid ), 'chili_ev_att_delete_' . $rid );
				echo wp_kses_post( implode( ' · ', $actions ) );
				echo ' · <a class="chili-del" href="' . esc_url( $del ) . '" onclick="return confirm(\'Diesen Eintrag endgültig löschen?\');">Löschen</a>';
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}

		echo '<div class="chili-box" style="max-width:760px"><h3>Teilnehmer von Hand eintragen</h3><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'chili_ev_att_add' );
		echo '<input type="hidden" name="action" value="chili_ev_att_add"><input type="hidden" name="event" value="' . (int) $event_id . '">';
		echo '<p><label for="cev-add-name">Name</label><br><input class="regular-text" id="cev-add-name" name="name" required></p>';
		echo '<p><label for="cev-add-company">Firma</label><br><input class="regular-text" id="cev-add-company" name="company"></p>';
		echo '<p><label for="cev-add-email">E-Mail</label><br><input type="email" class="regular-text" id="cev-add-email" name="email"></p>';
		echo '<p><label><input type="checkbox" name="send" value="1"> Bestätigungs-Mail senden</label></p>';
		echo '<p><button class="button" type="submit">Eintragen</button> <span class="description">Die Kapazität wird hier nicht geprüft. Tragen Sie nur Personen ein, die der Anmeldung zugestimmt haben.</span></p></form></div>';
	}

	/* ---------------------------------------------------------------- Einstellungen */

	private static function view_settings() {
		$s = Store::settings();
		echo '<h2>Einstellungen</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'chili_ev_settings' );
		echo '<input type="hidden" name="action" value="chili_ev_settings"><table class="form-table" role="presentation">';
		echo '<tr><th><label for="cev-s-organizer">Veranstalter</label></th><td><input class="regular-text" id="cev-s-organizer" name="s[organizer]" value="' . esc_attr( $s['organizer'] ) . '"><p class="description">Steht am Ende der Bestätigungs-Mail.</p></td></tr>';
		echo '<tr><th><label for="cev-s-from-name">Absendername</label></th><td><input class="regular-text" id="cev-s-from-name" name="s[from_name]" value="' . esc_attr( $s['from_name'] ) . '"></td></tr>';
		echo '<tr><th><label for="cev-s-from-email">Absender-E-Mail</label></th><td><input type="email" class="regular-text" id="cev-s-from-email" name="s[from_email]" value="' . esc_attr( $s['from_email'] ) . '"><p class="description">Leer = Standard von WordPress. Die Adresse sollte zur Domain der Website gehören, sonst landen Mails leichter im Spam.</p></td></tr>';
		echo '<tr><th><label for="cev-s-notify">Benachrichtigung an</label></th><td><input type="email" class="regular-text" id="cev-s-notify" name="s[notify_email]" value="' . esc_attr( $s['notify_email'] ) . '"><p class="description">An diese Adresse geht bei jeder neuen Anmeldung ein Hinweis. Leer = kein Hinweis.</p></td></tr>';
		echo '<tr><th><label for="cev-s-subject">Betreff der Bestätigung</label></th><td><input class="large-text" id="cev-s-subject" name="s[mail_subject]" value="' . esc_attr( $s['mail_subject'] ) . '"></td></tr>';
		echo '<tr><th><label for="cev-s-intro">Text vor den Eckdaten</label></th><td><textarea class="large-text" id="cev-s-intro" name="s[mail_intro]" rows="4">' . esc_textarea( $s['mail_intro'] ) . '</textarea></td></tr>';
		echo '<tr><th><label for="cev-s-outro">Text nach den Eckdaten</label></th><td><textarea class="large-text" id="cev-s-outro" name="s[mail_outro]" rows="3">' . esc_textarea( $s['mail_outro'] ) . '</textarea><p class="description">Platzhalter: <code>{name}</code>, <code>{firma}</code>, <code>{event}</code>, <code>{datum}</code>, <code>{ort}</code>, <code>{code}</code></p></td></tr>';
		echo '<tr><th><label for="cev-s-consent">Text der Einwilligung</label></th><td><textarea class="large-text" id="cev-s-consent" name="s[consent_text]" rows="3">' . esc_textarea( $s['consent_text'] ) . '</textarea><p class="description">Dieser Text ist nur ein Vorschlag. Lassen Sie ihn vor der Veröffentlichung prüfen.</p></td></tr>';
		echo '<tr><th><label for="cev-s-privacy">Adresse der Datenschutzhinweise</label></th><td><input type="url" class="regular-text" id="cev-s-privacy" name="s[privacy_url]" value="' . esc_attr( $s['privacy_url'] ) . '" placeholder="https://"><p class="description">Wird neben der Einwilligung verlinkt.</p></td></tr>';
		echo '<tr><th>Freie Plätze</th><td><label><input type="checkbox" name="s[show_seats]" value="1"' . checked( ! empty( $s['show_seats'] ), true, false ) . '> Anzahl freier Plätze auf der Event-Seite anzeigen (nur bei begrenzter Kapazität)</label></td></tr>';
		echo '<tr><th>Beim Löschen des Plugins</th><td><label><input type="checkbox" name="s[delete_on_uninstall]" value="1"' . checked( ! empty( $s['delete_on_uninstall'] ), true, false ) . '> Alle Events, Speaker, Teilnehmerdaten und Einstellungen dieses Plugins entfernen</label></td></tr>';
		echo '</table><p class="submit"><button class="button button-primary" type="submit">Speichern</button></p></form>';
	}

	/* ---------------------------------------------------------------------- Hinweise */

	private static function view_info() {
		echo '<h2>Hinweise</h2><div class="chili-box chili-legal"><p><strong>Hilfsmittel, keine Beratung.</strong> Dieses Plugin ist ein technisches Hilfsmittel. Es ersetzt keine Rechts-, Steuer- oder Datenschutzberatung.</p>';
		echo '<p><strong>Verantwortung.</strong> Für die Veranstaltung, die Inhalte, die Bildrechte (zum Beispiel Fotos der Speaker) und den rechtmäßigen Umgang mit Teilnehmerdaten ist der Betreiber der Website verantwortlich. Dazu gehören Einwilligungstext, Datenschutzhinweise, Aufbewahrung und Löschung der Daten sowie Regeln für Absage und Stornierung.</p>';
		echo '<p><strong>Welche Daten das Plugin speichert.</strong> Je Anmeldung: Name, Firma, E-Mail-Adresse, Status, Anmeldenummer sowie Zeitpunkt der Anmeldung und der Einwilligung. IP-Adressen werden nicht gespeichert. Für den Spamschutz wird die IP-Adresse nur als verschlüsselter Kurzwert für wenige Minuten zwischengespeichert, um zu viele Versuche zu bremsen. Das Plugin setzt keine Cookies und sendet keine Daten an fremde Server. E-Mails versendet Ihre WordPress-Installation.</p>';
		echo '<p><strong>Löschen.</strong> Einzelne Einträge löschen Sie in der Teilnehmerliste. Wenn Sie ein Event löschen, werden auch seine Anmeldungen gelöscht. Eine automatische Löschfrist gibt es in dieser Version nicht.</p>';
		echo '<p><strong>Spamschutz.</strong> Das Formular nutzt ein verstecktes Köderfeld, eine Zeitprüfung und eine Mengenbegrenzung. Das hält viele automatische Einträge ab, aber nicht alle. Bei stark zwischengespeicherten Seiten (Cache länger als 12 Stunden) kann das Formular eine erneute Eingabe verlangen.</p>';
		echo '<p><strong>Haftung.</strong> Die Nutzung erfolgt auf eigene Verantwortung. Das Plugin steht unter der GPL und wird ohne Gewähr bereitgestellt. Es gelten im Übrigen die gesetzlichen Haftungsregeln.</p></div>';

		echo '<div class="chili-box chili-legal"><h3>Gliederung für Ihre Datenschutzhinweise zur Anmeldung</h3><p><em>Muster, vor Veröffentlichung prüfen lassen.</em> Die Gliederung nennt nur die Punkte, die üblicherweise zu klären sind. Die Texte müssen Sie selbst erstellen oder erstellen lassen.</p><ol>';
		foreach ( array(
			'Verantwortliche Stelle: [Name, Anschrift, Kontakt]',
			'Zweck der Verarbeitung: [Anmeldung und Durchführung der Veranstaltung „…“]',
			'Verarbeitete Daten: [Name, Firma, E-Mail-Adresse, Zeitpunkt der Anmeldung, …]',
			'Rechtsgrundlage: [bitte mit Ihrer Beratung festlegen]',
			'Empfänger: [zum Beispiel Hosting-Anbieter, Mail-Dienst, Mitveranstalter]',
			'Speicherdauer: [Frist nach der Veranstaltung]',
			'Fotos und Aufzeichnungen während der Veranstaltung: [Hinweis, falls zutreffend]',
			'Rechte der betroffenen Personen und Widerruf der Einwilligung: [Kontaktweg]',
		) as $point ) {
			echo '<li>' . esc_html( $point ) . '</li>';
		}
		echo '</ol></div>';

		if ( ! apply_filters( 'chili_ev_has_pro', false ) ) {
			$url = apply_filters( 'chili_ev_pro_url', 'https://chili-cooperation.com/wp-apps/#events' );
			echo '<div class="chili-box"><h3>Mehr Möglichkeiten mit dem Pro-Add-on</h3><p>Optional gibt es ein Zusatz-Plugin mit Ticket-Kategorien, Team-Tickets, Rabattcodes, Buchung auf Rechnung, Warteliste, Zugangslink für Online-Events, Check-in am Handy, Team-Rollen, Teilnahmebestätigung, Sponsoren und Mails an alle Teilnehmer. Es wird an Unternehmen verkauft: <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">Mehr erfahren</a>. Alle Funktionen dieses Plugins bleiben dauerhaft kostenlos und ohne Mengenbegrenzung.</p></div>';
		}
	}

	/* ------------------------------------------------------------------- Handler */

	private static function post_text( $key ) {
		return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- Aufrufer prüft per check_admin_referer().
	}

	public static function handle_save_event() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Keine Berechtigung.', 403 );
		}
		check_admin_referer( 'chili_ev_save_event' );
		$id    = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
		$sd    = Store::clean_date( self::post_text( 'start_date' ) );
		$st    = Store::clean_time( self::post_text( 'start_time' ) );
		$ed    = Store::clean_date( self::post_text( 'end_date' ) );
		$et    = Store::clean_time( self::post_text( 'end_time' ) );
		$start = ( '' !== $sd && '' !== $st ) ? $sd . ' ' . $st : '';
		$end   = '';
		if ( '' !== $et ) {
			$end = ( '' !== $ed ? $ed : $sd ) . ' ' . $et;
		} elseif ( '' !== $ed ) {
			$end = $ed . ' 23:59';
		}
		$program = isset( $_POST['prog'] ) && is_array( $_POST['prog'] ) ? wp_unslash( $_POST['prog'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- wird in Store::clean_program() bereinigt.

		$res = Store::save_event(
			$id,
			array(
				'title'    => self::post_text( 'title' ),
				'desc'     => isset( $_POST['desc'] ) ? wp_kses_post( wp_unslash( $_POST['desc'] ) ) : '',
				'start'    => $start,
				'end'      => $end,
				'online'   => ! empty( $_POST['online'] ),
				'location' => self::post_text( 'location' ),
				'capacity' => isset( $_POST['capacity'] ) ? (int) $_POST['capacity'] : 0,
				'image_id' => isset( $_POST['image_id'] ) ? (int) $_POST['image_id'] : 0,
				'reg_open' => ! empty( $_POST['reg_open'] ),
				'status'   => 'draft' === self::post_text( 'status' ) ? 'draft' : 'publish',
				'program'  => $program,
			)
		);
		if ( is_wp_error( $res ) ) {
			self::flash( false, $res->get_error_message() );
			self::back( self::url( $id ? array( 'tab' => 'edit', 'id' => $id ) : array( 'tab' => 'edit' ) ) );
		}
		$id  = (int) $res;
		$msg = 'Event gespeichert.';
		if ( ! empty( $_POST['make_page'] ) ) {
			$status = 'publish' === self::post_text( 'page_status' ) ? 'publish' : 'draft';
			$page   = Store::ensure_page( $id, $status );
			if ( is_wp_error( $page ) ) {
				self::flash( false, 'Das Event wurde gespeichert, die WordPress-Seite konnte aber nicht angelegt werden: ' . $page->get_error_message() );
				self::back( self::url( array( 'tab' => 'edit', 'id' => $id ) ) );
			}
			$msg .= ' Die WordPress-Seite ist ' . ( 'publish' === $status ? 'veröffentlicht' : 'ein Entwurf' ) . '.';
		}
		/**
		 * Nach dem Speichern (Pro-Add-on speichert hier seine Felder).
		 */
		do_action( 'chili_ev_event_saved', $id, self::post_clean() );
		self::flash( true, $msg );
		self::back( self::url( array( 'tab' => 'edit', 'id' => $id ) ) );
	}

	public static function handle_delete_event() {
		$id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification -- Die Nonce-Aktion enthält die ID und wird direkt darunter geprüft.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Keine Berechtigung.', 403 );
		}
		check_admin_referer( 'chili_ev_delete_event_' . $id );
		Store::delete_event( $id );
		self::flash( true, 'Das Event und seine Anmeldungen wurden gelöscht. Eine zugehörige WordPress-Seite bleibt bestehen und kann im Seiten-Bereich entfernt werden.' );
		self::back( self::url() );
	}

	public static function handle_save_speaker() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Keine Berechtigung.', 403 );
		}
		check_admin_referer( 'chili_ev_save_speaker' );
		$id  = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
		$res = Store::save_speaker(
			$id,
			array(
				'name'     => self::post_text( 'name' ),
				'role'     => self::post_text( 'role' ),
				'bio'      => isset( $_POST['bio'] ) ? sanitize_textarea_field( wp_unslash( $_POST['bio'] ) ) : '',
				'link'     => isset( $_POST['link'] ) ? esc_url_raw( wp_unslash( $_POST['link'] ) ) : '',
				'image_id' => isset( $_POST['image_id'] ) ? (int) $_POST['image_id'] : 0,
			)
		);
		if ( is_wp_error( $res ) ) {
			self::flash( false, $res->get_error_message() );
			self::back( self::url( $id ? array( 'tab' => 'speaker', 'id' => $id ) : array( 'tab' => 'speaker', 'neu' => 1 ) ) );
		}
		self::flash( true, 'Speaker gespeichert.' );
		self::back( self::url( array( 'tab' => 'speaker' ) ) );
	}

	public static function handle_delete_speaker() {
		$id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification -- Die Nonce-Aktion enthält die ID und wird direkt darunter geprüft.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Keine Berechtigung.', 403 );
		}
		check_admin_referer( 'chili_ev_delete_speaker_' . $id );
		Store::delete_speaker( $id );
		self::flash( true, 'Das Speaker-Profil wurde gelöscht.' );
		self::back( self::url( array( 'tab' => 'speaker' ) ) );
	}

	public static function handle_att_status() {
		$id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification -- Die Nonce-Aktion enthält die ID und wird direkt darunter geprüft.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Keine Berechtigung.', 403 );
		}
		check_admin_referer( 'chili_ev_att_status_' . $id );
		$to  = isset( $_GET['to'] ) ? sanitize_key( wp_unslash( $_GET['to'] ) ) : '';
		$row = Attendees::get( $id );
		if ( $row && Attendees::set_status( $id, $to ) ) {
			self::flash( true, $row->name . ': Status „' . Attendees::status_label( $to ) . '“.' );
		} else {
			self::flash( false, 'Der Status konnte nicht geändert werden.' );
		}
		self::back( self::url( array( 'tab' => 'teilnehmer', 'event' => $row ? (int) $row->event_id : 0 ) ) );
	}

	public static function handle_att_delete() {
		$id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification -- Die Nonce-Aktion enthält die ID und wird direkt darunter geprüft.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Keine Berechtigung.', 403 );
		}
		check_admin_referer( 'chili_ev_att_delete_' . $id );
		$row = Attendees::get( $id );
		Attendees::delete( $id );
		self::flash( true, 'Der Eintrag wurde gelöscht.' );
		self::back( self::url( array( 'tab' => 'teilnehmer', 'event' => $row ? (int) $row->event_id : 0 ) ) );
	}

	public static function handle_att_add() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Keine Berechtigung.', 403 );
		}
		check_admin_referer( 'chili_ev_att_add' );
		$event_id = isset( $_POST['event'] ) ? (int) $_POST['event'] : 0;
		$back     = self::url( array( 'tab' => 'teilnehmer', 'event' => $event_id ) );
		$name     = self::post_text( 'name' );
		$email    = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		if ( ! Store::event( $event_id ) || '' === $name ) {
			self::flash( false, 'Bitte geben Sie einen Namen an.' );
			self::back( $back );
		}
		$id = Attendees::insert(
			array(
				'event_id' => $event_id,
				'name'     => $name,
				'company'  => self::post_text( 'company' ),
				'email'    => $email,
			)
		);
		if ( $id && ! empty( $_POST['send'] ) && is_email( $email ) ) {
			Registration::send_confirmation( $id );
		}
		self::flash( (bool) $id, $id ? 'Der Teilnehmer wurde eingetragen.' : 'Der Eintrag konnte nicht gespeichert werden.' );
		self::back( $back );
	}

	/** Zelle gegen Formel-Auswertung in Tabellenprogrammen absichern. */
	public static function csv_cell( $value ) {
		$value = (string) $value;
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			$value = "'" . $value;
		}
		return '"' . str_replace( '"', '""', $value ) . '"';
	}

	/** Teilnehmerliste als CSV-Text (Semikolon, UTF-8 mit BOM, für Excel). */
	public static function csv( $event_id ) {
		$head  = (array) apply_filters( 'chili_ev_csv_head', array( 'Name', 'Firma', 'E-Mail', 'Status', 'Anmeldenummer', 'Ticket', 'Angemeldet am', 'Einwilligung am' ), $event_id );
		$lines = array( implode( ';', array_map( array( __CLASS__, 'csv_cell' ), $head ) ) );
		foreach ( Attendees::for_event( $event_id ) as $r ) {
			$row = array(
				$r->name,
				$r->company,
				$r->email,
				Attendees::status_label( $r->status ),
				$r->code,
				$r->ticket,
				wp_date( 'd.m.Y H:i', strtotime( $r->created_at . ' UTC' ) ),
				$r->consent_at ? wp_date( 'd.m.Y H:i', strtotime( $r->consent_at . ' UTC' ) ) : '',
			);
			$row     = (array) apply_filters( 'chili_ev_csv_row', $row, $r, $event_id );
			$lines[] = implode( ';', array_map( array( __CLASS__, 'csv_cell' ), $row ) );
		}
		return "\xEF\xBB\xBF" . implode( "\r\n", $lines ) . "\r\n";
	}

	public static function handle_export() {
		$event_id = isset( $_GET['event'] ) ? (int) $_GET['event'] : 0; // phpcs:ignore WordPress.Security.NonceVerification -- Die Nonce-Aktion enthält die ID und wird direkt darunter geprüft.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Keine Berechtigung.', 403 );
		}
		check_admin_referer( 'chili_ev_export_' . $event_id );
		$event = Store::event( $event_id );
		if ( ! $event ) {
			wp_die( 'Das Event wurde nicht gefunden.', 404 );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="teilnehmer-' . sanitize_file_name( $event['slug'] ? $event['slug'] : (string) $event_id ) . '-' . gmdate( 'Y-m-d' ) . '.csv"' );
		echo self::csv( $event_id ); // phpcs:ignore WordPress.Security.EscapeOutput -- CSV-Datei, Zellen sind maskiert.
		exit;
	}

	public static function handle_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Keine Berechtigung.', 403 );
		}
		check_admin_referer( 'chili_ev_settings' );
		$in  = isset( $_POST['s'] ) && is_array( $_POST['s'] ) ? wp_unslash( $_POST['s'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Felder werden einzeln bereinigt.
		$get = function ( $key ) use ( $in ) {
			return isset( $in[ $key ] ) && is_string( $in[ $key ] ) ? $in[ $key ] : '';
		};
		$out = array(
			'organizer'           => sanitize_text_field( $get( 'organizer' ) ),
			'from_name'           => sanitize_text_field( $get( 'from_name' ) ),
			'from_email'          => sanitize_email( $get( 'from_email' ) ),
			'notify_email'        => sanitize_email( $get( 'notify_email' ) ),
			'mail_subject'        => sanitize_text_field( $get( 'mail_subject' ) ),
			'mail_intro'          => sanitize_textarea_field( $get( 'mail_intro' ) ),
			'mail_outro'          => sanitize_textarea_field( $get( 'mail_outro' ) ),
			'consent_text'        => sanitize_textarea_field( $get( 'consent_text' ) ),
			'privacy_url'         => esc_url_raw( $get( 'privacy_url' ), array( 'http', 'https' ) ),
			'show_seats'          => empty( $in['show_seats'] ) ? 0 : 1,
			'delete_on_uninstall' => empty( $in['delete_on_uninstall'] ) ? 0 : 1,
		);
		$defaults = Store::defaults();
		foreach ( array( 'mail_subject', 'consent_text' ) as $key ) {
			if ( '' === $out[ $key ] ) {
				$out[ $key ] = $defaults[ $key ];
			}
		}
		update_option( Store::SETTINGS, $out, false );
		self::flash( true, 'Einstellungen gespeichert.' );
		self::back( self::url( array( 'tab' => 'einstellungen' ) ) );
	}

	/**
	 * Bereinigte Kopie von $_POST für die Hooks der Pro-Add-ons (Nonce wurde vorher geprüft).
	 *
	 * @return array<string,mixed>
	 */
	private static function post_clean() {
		$walk = static function ( $value ) use ( &$walk ) {
			if ( is_array( $value ) ) {
				return array_map( $walk, $value );
			}
			return is_scalar( $value ) ? sanitize_textarea_field( (string) $value ) : '';
		};
		return (array) $walk( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce vorher geprüft; Werte werden rekursiv bereinigt.
	}
}
