=== Pimenta Events – Events, speakers, schedule and registration ===
Contributors: chilicooperation
Tags: events, speakers, registration, schedule, shortcode
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Events with speakers, schedule, registration form and attendee list. No limits, no third-party services.

== Description ==

With **Pimenta Events** you create events, show the schedule and speakers on your website and accept registrations. Everything stays in your own WordPress installation. The admin interface and the registration form are currently in German.

**Features (all free, no limits)**

* Events with title, date and time from–to, location or "online", description, image and capacity
* Speaker profiles with photo, role, short biography and link
* Schedule per event: time grid with sessions, room or track, speaker assignment and breaks, also across several days
* List of upcoming events: `[chili_events]`
* Detail view with schedule and speakers: `[chili_event id="1"]`
* Registration form with name, company, email and consent: `[chili_event_anmeldung id="1"]`
* Confirmation email to the attendee, optionally a notice to the organizer
* Attendee list in the admin area with status (registered, cancelled, attended), search and manual entry
* Capacity check: registration closes when an event is fully booked
* CSV export of the attendee list
* Calendar file (iCal) per event
* Spam protection without third-party services: hidden field, time check, rate limit
* The shortcodes work in the block editor and in the shortcode widget of Elementor (this plugin is an independent add-on, not affiliated with Elementor)

**Privacy and technology**

* The plugin sets no cookies and sends no data to external servers.
* IP addresses are not stored. For the rate limit, only a short-lived, encrypted short value is used.
* No external fonts, no CDNs.
* When the plugin is deleted, data is removed only if you explicitly choose that in the settings.

**Optional Pro add-on (separate, for businesses only)**

A separate add-on offers ticket categories with prices, team tickets, discount codes, booking by invoice, a waiting list, an access link for online events, check-in on a phone, team roles with a task list, a printable attendance certificate, sponsor logos, a thank-you email and emails to all attendees. It is obtained separately from chili-cooperation.com and sold to businesses only. This plugin does not lock anything, and all features described here stay free permanently. More information: https://chili-cooperation.com/wp-apps/#events

**Important notes**

This plugin is a technical tool and not legal, tax or data protection advice. The site operator is responsible for the event, the content, image rights and the lawful handling of attendee data (consent text, privacy notices, retention and deletion). Use is at your own risk, and the plugin is provided without warranty.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/` or search for it under "Plugins > Add New".
2. Activate the plugin.
3. In the "Events" menu, first create the profiles under "Speaker", then click "+ Neues Event" under "Events".
4. When saving, choose "Create a page with details and registration form", or place the shortcodes on a page yourself.

== Frequently Asked Questions ==

= Is there a limit on events or registrations? =
No.

= Where do the confirmation emails come from? =
Your WordPress installation sends them. If emails do not arrive, set up sending through your domain's mailbox (SMTP).

= Can attendees cancel themselves? =
Not in this version. You set the status to "cancelled" in the attendee list. The seat is then free again.

= The form says "Bitte laden Sie die Seite neu" (please reload the page). =
This happens when the page was open for a very long time or a cache serves the page for longer than about 12 hours. Exclude the page with the form from the cache or shorten the cache duration.

= Can I sell tickets with this plugin? =
The free plugin accepts registrations without a price. Prices and booking by invoice are offered by the separate Pro add-on.

= Does the plugin set cookies or connect to external servers? =
No.

== Changelog ==

= 0.1.2 =
* Renamed the plugin to Pimenta Events (new slug pimenta-events).

= 0.1.1 =
* HTML added by extensions through filters is now passed through wp_kses before output.
* Query values handed to the success filter are now sanitized.

= 0.1.0 =
* Initial release.

== Screenshots ==

1. Event page with image, date and location
2. List of upcoming events with image, date, location and a registration button
3. All events in the admin area with dates, places, status and shortcodes
4. Edit an event: title, start and end, location, description, image and capacity
5. Attendee list with status, registration number and CSV export
