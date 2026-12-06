<?php
/**
 * Plugin Name:       Pimenta Events – Events, speakers, schedule and registration
 * Plugin URI:        https://chili-cooperation.com/wp-apps/#events
 * Description:       Events with speakers, schedule, registration form and attendee list. No limits, no third-party services.
 * Version:           0.1.2
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Chili Cooperation
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       pimenta-events
 *
 * Hinweis: Dieses Plugin ist ein Hilfsmittel und keine Rechts-, Steuer- oder Datenschutzberatung.
 * Für den rechtmäßigen Umgang mit Teilnehmerdaten ist der Betreiber der Website verantwortlich.
 *
 * @package Chili\Events
 */

defined( 'ABSPATH' ) || exit;

define( 'CHILI_EV_VERSION', '0.1.2' );
define( 'CHILI_EV_FILE', __FILE__ );
define( 'CHILI_EV_DIR', plugin_dir_path( __FILE__ ) );
define( 'CHILI_EV_URL', plugin_dir_url( __FILE__ ) );

require_once CHILI_EV_DIR . 'includes/class-store.php';
require_once CHILI_EV_DIR . 'includes/class-attendees.php';
require_once CHILI_EV_DIR . 'includes/class-registration.php';
require_once CHILI_EV_DIR . 'includes/class-render.php';
require_once CHILI_EV_DIR . 'includes/class-admin.php';

register_activation_hook( __FILE__, array( '\Chili\Events\Attendees', 'install' ) );

add_action(
	'plugins_loaded',
	function () {
		\Chili\Events\Store::boot();
		\Chili\Events\Attendees::boot();
		\Chili\Events\Registration::boot();
		\Chili\Events\Render::boot();
		if ( is_admin() ) {
			\Chili\Events\Admin::boot();
		}
		/**
		 * Erweiterungen (zum Beispiel das Pro-Add-on) hängen sich hier ein.
		 */
		do_action( 'chili_ev_loaded' );
	}
);
