# Beepo for MainWP

Phone alerts from your MainWP Dashboard. When a client site goes down, a sync or an update fails, or updates pile up, you get a card in a [Beepo](https://beepo.dev) chat on your phone. One tap on **Update all plugins** runs the updates from MainWP.

An add-on for the [Beepo WordPress plugin](https://github.com/adam-computer/beepo-wp). It runs on the dashboard site only, so you don't need to install anything on your client sites.

[Download the latest release](https://github.com/adam-computer/beepo-for-mainwp/releases/latest) · [Setup guide](https://beepo.dev/recipes/mainwp) · [Docs](https://docs.beepo.dev/guides/wordpress)

![MainWP sends a card to your phone, and a tap on Update all plugins updates every client site from MainWP](.github/use-case.png)

## Install

On the WordPress site that runs your MainWP Dashboard:

1. Install and activate [Beepo](https://github.com/adam-computer/beepo-wp/releases/latest) (0.4.1 or later) and this add-on: **Plugins › Add New › Upload Plugin**, one zip at a time.
2. Open **Settings › Beepo** and press **Connect to Beepo**. Sign in or make a free account, then make or pick the chat for your client sites, for example "Client sites".
3. In MainWP, turn on uptime monitoring (**MainWP › Monitoring**) to get down and back-up cards.
4. Pick which cards you get in **Settings › Beepo › Client sites**.

Needs WordPress 6.5 or later, PHP 7.4 or later, MainWP Dashboard and Beepo. The **Update all plugins** button needs the dashboard on a public `https` address, because Beepo calls the dashboard when you press it.

## What you get

Each card has its own switch and priority (Low, Normal or High).

| Card | When | Default |
| --- | --- | --- |
| A client site is down | MainWP's uptime check fails. Once per outage, as a loud push | On, High |
| A client site is back up | With how long it was down. Lands in the same thread as the down card | On, Normal |
| Sync failed | MainWP can't reach a client site. Once, until a sync works again | On, Normal |
| Update failed | A plugin, theme or WordPress update from MainWP failed, with MainWP's reason | On, High |
| Updates waiting | Once a day, when the list changed: which sites have updates, with an **Update all plugins** button. Ignored updates and suspended sites are left out | On, Low |
| Update all finished | What Update all did, site by site | On, Normal |
| Client site added | A new site was added to MainWP | On, Low |

When many sites go down at once (a host outage), Beepo rolls them into one outage card instead of a push per site.

## Cards from inside each client site

The add-on only sees what MainWP sees. For crashes, failed logins, WooCommerce orders and form entries from the client sites themselves, put Beepo on them too. You don't have to connect them one by one: after you connect the dashboard, **Settings › Beepo › Connection** walks you through it:

1. **Download Beepo with your key.** This is the Beepo plugin with your agency key inside.
2. In **MainWP › Plugins › Install**, upload that zip, pick your client sites, tick **Activate** and install.
3. Each site joins your Beepo chat as soon as it's activated (Beepo 0.4.7 or later), and the Connection tab counts them as they join.

## Install with Composer

For Bedrock or other Composer-managed dashboards:

```sh
composer require beepo/beepo-for-mainwp
```

This also installs [beepo/beepo-wp](https://packagist.org/packages/beepo/beepo-wp). Both go to `wp-content/plugins` (or `web/app/plugins` on Bedrock).

## How it works

The add-on registers with MainWP as an extension (**MainWP › Add-ons › Beepo**) and plugs its cards into Beepo with the `beepo_integrations` filter. It listens to MainWP's own hooks: uptime results, sync results and update results. Cards go out through Beepo's queue, so a slow or offline Beepo never slows down MainWP. Button taps come back signed by Beepo, and the dashboard checks the signature before it runs anything.

## License

GPLv2 or later.
