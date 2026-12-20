=== Show Pickle — Event Calendars & Scheduling for Venues and Performers ===
Contributors: ylicegolden
Tags: events, live music, venues, performers, schedules
Requires at least: 6.5
Tested up to: 7.2
Stable tag: 0.9.8
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Build a live music calendar for a venue, a tour schedule for a band or a local gig guide. Add each show once and display it wherever it belongs.

== Description ==

**Who’s playing Friday night?**

On a restaurant’s website, that question deserves a spot right on the home page. On a band’s website, fans want to know where to catch the next show. And on a local music guide, they might want to see every gig in town before they decide.

Show Pickle lets you design for all three.

**One booking, three places to see it**

Say a jazz trio plays the first Friday of every month. Give the trio a profile with a photo, a short bio and a link to their music. Add the venue and book the recurring dates.

Now put the next few shows on the home page, the full lineup on the entertainment page and the trio’s upcoming dates on their profile. If next month’s show moves to Saturday, change that one date. Every schedule that includes it picks up the change.

**Choose what fits the page**

* **Cards** give performers room for photos on a full-width lineup.
* **Compact List** fits a few upcoming dates beside a menu or in a sidebar.
* **Agenda** lets visitors browse by date and gives staff a simple schedule to print.

Use the WordPress block editor or Elementor. Build your own reusable profile layouts, then let the person booking the shows handle the dates. Past shows drop off the public schedule automatically.

[Explore the live demo](https://pickleplugins.com/show-pickle/demo/) | [See Show Pickle in use](https://pickleplugins.com/show-pickle/#in-the-wild) | [Read the setup guide](https://pickleplugins.com/show-pickle/documentation/)

**What’s included?**

Show Pickle Free includes unlimited shows, recurring bookings, performer and venue directories, all three layouts above and printable agendas.

The optional Show Pickle Pro add-on includes a monthly calendar, a monthly agenda, scrolling entertainment tickers, branded print layouts, calendar downloads and live calendar subscriptions.

== Installation ==

1. In WordPress, go to Plugins > Add Plugin, search for Show Pickle, then install and activate it.
2. Open Show Pickle > Overview and choose whether you manage a performer, a venue or an event guide.
3. Create your first profile and add a show.
4. Add `[show_pickle]` to a Shortcode block or an Elementor Shortcode widget on the page where you want the schedule to appear.

== Frequently Asked Questions ==

= Can I change one date in a recurring series? =

Yes. Edit the individual show to move or cancel that date. Use the series controls when the change applies to multiple shows.

= Can I use different layouts on different pages? =

Yes. Choose a default in Settings > Display. To show cards on a particular page, use `[show_pickle layout="cards"]` there.

= Can I list performers who don’t have an upcoming show? =

Yes. Open Show Pickle > Settings > Archives to publish a directory. It includes public, password-free profiles even when they have no bookings. For an existing page, use `[show_pickle_performer_archive]` or `[show_pickle_venue_archive]`.

= What happens after the show? =

The show leaves the public schedule when it ends. For a late set, enter the end time so the listing stays up past midnight. Without an end time, it drops off at local midnight. Scheduled cleanup removes completed records after at least 48 hours. Profiles and future dates stay in place.

= Do I need Pro to schedule recurring shows? =

No. Both editions use the same scheduling tools. If you install Pro, keep the free plugin active too.

= Which external services does Show Pickle use? =

A map is optional. Type coordinates or save a street address without contacting a provider. Only enable map requests for a public venue. Opening the pin controls alone sends nothing. After you allow requests, a saved pin, map movement or zoom can load tiles from tile.openstreetmap.org. The tile coordinates indicate the area and zoom level. Find entered address sends your search text to nominatim.openstreetmap.org for coordinates. Both receive the browser IP, browser information and site origin. Do not send confidential or personal addresses. Searches are manual, cached on the page and limited to one per second. For heavy use configure your own compatible providers with show_pickle_address_search and show_pickle_tile_server. Site operators must follow the usage policies and update disclosures for alternative providers.

* OpenStreetMap data © OpenStreetMap contributors, ODbL https://www.openstreetmap.org/copyright
* Search https://operations.osmfoundation.org/policies/nominatim/
* Maps https://operations.osmfoundation.org/policies/tiles/
* Terms https://osmfoundation.org/wiki/Terms_of_Use
* Privacy https://osmfoundation.org/wiki/Privacy_Policy

Selecting Directions opens Google Maps with the destination in the URL. Google receives the destination, browser information and IP address when the visitor follows that link. Terms https://www.google.com/help/terms_maps/ and privacy https://policies.google.com/privacy

== Screenshots ==

1. Give visitors a visual lineup. Each show card pairs the performer’s artwork with the date, time and venue.
2. Set the start and end times for Mariachi Night, choose the venue’s time zone and mark the booking confirmed.
3. Select Los Pepinillos and Juan in a Million from saved profiles. There’s no need to retype the band’s bio or the venue’s address.
4. Show the same lineup as a compact list so visitors can compare dates, times and venues at a glance.
5. Let visitors browse performers by photo and genre, then open a profile to see where the act is playing next.
6. Help visitors choose a night out with a directory of venues, each linked to its own profile and lineup.

== Changelog ==
= 0.9.8 =
* Choose photos, logos or no artwork for the performer directory in Archives. Venue directories keep their own logo settings.

= 0.9.7 =
* Avoid repeating the performer name when the theme already displays the page title.

= 0.9.6 =
* Updated the default performer layout with responsive photos, a readable biography and a full-width schedule. Fixed missing preview styles and repeated print controls.

= 0.9.5 =
* Fixed performer and venue links in the dashboard so authorized editors can preview unpublished profiles. Published profiles keep their public links.

= 0.9.4 =
* Use Edit with Elementor in the performer or venue list to convert a linked profile design.
* Strengthen request verification and permission checks for show and profile edits.

= 0.9.3 =
External website, social, media, directions and ticket links open in a new tab. Profile, show and schedule navigation stays in the current tab.

= 0.9.2 =
Free includes responsive Venue and Performer archives, public profile links, independent layout settings and WordPress menu support. Updated editor assets, profile output handling and page publication permissions.

= 0.9.1 =
Venue links open standalone pages by default. Choose General settings to open them within a schedule. Show pages use the active theme. For all-day events, choose the last day the event takes place.

= 0.9.0 =
* Added Cards to Free and removed the paid recurrence boundary.
* Separated promotional features into Pro and retained basic agenda printing and the administrative calendar.
* Added explicit authorization for external venue map requests.

= 0.8.15 =
* Updated schedule publishing and printable presentation.
= 0.8.7 =
Reorganized profile template guidance and exposed the editor buttons directly. Each editor retains its native design. The last explicitly saved design supplies the preview and new profile pages.

= 0.8.6 =
* New profiles receive independent WordPress pages copied from the accepted base design. Dynamic fields retain their record and schedule connections.
* Profile widgets and blocks group editable headings with dynamic content and support Media Library alt text and separately styled captions. Directory actions distinguish profile information from page design.

= 0.8.5 =
Target visible profile content in the live Elementor editor, show label styles when the label is visible, and honor the selected Elementor page layout on standalone profiles.

= 0.8.4 =
Customize individual profile field labels, content styles, heading levels and image proportions in Elementor and WordPress. Field-specific Elementor widgets and compact placeholders support native layouts.

= 0.8.3 =
Refresh profile-derived show titles when a performer or venue is renamed or deleted. Preserve independently titled shows.

= 0.8.2 =
Replaced fictional template preview data with descriptive dynamic field placeholders. Enlarged the theme preview, removed its toolbar and aligned the setup actions. Empty profile fields and empty profile schedules are omitted.

= 0.8.1 =
Introduced selectable setup cards for Performer, Venue and Event Guide, and shared accessible administration styling across Free and Pro.

= 0.8.0 =
Set up reusable performer and venue templates with preview, acceptance, WordPress blocks and optional Elementor design. Both editions use the Free 0.8.0 profile engine.

= 0.7.2 =
* Simplified performer and venue profile entry, opened public profiles from directory names and added optional address lookup and map pin adjustment.

= 0.7.1 =
* Improved printed agenda alignment, row separation and date legibility.

= 0.7.0 =
* Each upcoming public show has a stable performance page with event, performer, venue and scheduling status information for search engines. Private records stay private.
= 0.6.1 =
* Reduced the space used by monthly grid print headings and cells. The month appears once above the grid.

= 0.6.0 =
* Added support for separate extensions.
* Completed shows leave public displays. Daily housekeeping removes expired records and keeps cancellation information for subscribed calendars.
* Compacted schedule spacing and print layouts, added date ranges to print headings and optional public attribution.
* Added a dismissible review invitation for use after the directory listing opens.
