=== Beepo for MainWP ===
Contributors: getbeepo
Tags: mainwp, notifications, uptime, alerts, push notifications
Requires at least: 6.5
Tested up to: 6.9
Requires PHP: 7.4
Requires Plugins: beepo, mainwp
Stable tag: 0.1.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Phone alerts from your MainWP Dashboard: client sites down and back up, failed syncs and updates, and an Update all button.

== Description ==

Beepo for MainWP adds MainWP cards to the [Beepo plugin](https://wordpress.org/plugins/beepo/). Install both on the WordPress site that runs your MainWP Dashboard, connect Beepo, and you hear on your phone when a client site needs you:

* **A client site is down**, from MainWP's own uptime checks, once per outage, as a loud push.
* **A client site is back up**, with how long it was down.
* **Sync failed**: MainWP can't reach a client site. Once, until a sync works again.
* **Update failed**: a plugin, theme or WordPress update from MainWP failed, with MainWP's reason.
* **Updates waiting**: once a day, which client sites have updates, with an **Update all plugins** button. A second card says what worked. Updates you told MainWP to ignore, and suspended sites, are left out.
* **Client site added**.

Everything comes from MainWP on the dashboard, so nothing extra is needed on the client sites. For cards from inside each client site (crashes, failed logins, orders, forms), install Beepo on them too with one agency key: each site joins Beepo by itself, in one chat or a chat per site.

Pick which cards you get in Settings › Beepo. The add-on also has a page under MainWP › Add-ons › Beepo.

== Installation ==

1. Install and activate [Beepo](https://wordpress.org/plugins/beepo/) and MainWP Dashboard on your dashboard site.
2. Install and activate Beepo for MainWP.
3. In Settings › Beepo, press **Connect to Beepo** and pick a chat.
4. For down and back-up cards, turn on uptime monitoring in MainWP › Monitoring.

== External services ==

This add-on sends nothing by itself. Its cards go out through the Beepo plugin, to the Beepo API at api.beepo.dev, only after you connect Beepo. Each card has the client site's name and address and what happened (for example "Studio Kade is down" or the names of plugins with updates). Buttons on the cards come back to this site as signed requests. See the Beepo plugin's readme for details, Beepo's [terms](https://beepo.dev/terms) and [privacy policy](https://beepo.dev/privacy).

== Frequently Asked Questions ==

= Do I need a Beepo account? =

Yes. Beepo is free for 5,000 cards a month. Get the app from the App Store or Google Play, or use it on the web at app.beepo.dev.

= Who can press Update all? =

Anyone with access to the chat who can press buttons. The update runs as the WordPress user set under Settings › Beepo › Buttons act as, and only if that user is an administrator.

= Does it work with ManageWP or WP Umbrella? =

No. They don't send events out. You can still put Beepo on every client site with an agency key.

== Changelog ==

= 0.1.2 =
* "Client site added" is on by default.

= 0.1.1 =
* Client sites with a chat of their own: when you move a client site to its own chat in Beepo (to share it with that client), it gets its own updates card there with an Update button for that site. The dashboard's card still lists every site with Update all, and after Update all the site's card gets a done step. Down, back up and sync cards about that site go to its chat too (Beepo does that).
* Fixed: the Update all result card now says who pressed the button.

= 0.1.0 =
* First version: down and back-up, sync failed, update failed, daily updates waiting with Update all, Update all result, client site added. Moved out of the Beepo plugin (0.4.0) into its own add-on.
