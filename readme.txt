=== Korzen Bot Protection ===
Contributors: korzen
Tags: bot protection, anti-spam, fake signups, login protection, woocommerce
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 3.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Stops spam registrations, fake sign-ups and login attacks on WordPress and WooCommerce, at registration, login and checkout, with no CAPTCHA.

== Description ==

Korzen Bot Protection distinguishes people from bots before the actions bots abuse: creating accounts (spam registrations and fake sign-ups), guessing passwords, and buying out stock or testing stolen cards at checkout. This plugin connects your site to it without code:

* It loads Korzen's tag on your pages and the login page, which reads the browser itself.
* Before a login, a registration (WordPress's and WooCommerce's) and a WooCommerce checkout (classic and block), your server asks Bot Protection about the request.
* In **monitor** mode it only asks: everyone goes through, and the decisions show in your Korzen dashboard. In **block** mode it refuses what Bot Protection blocks.
* Optionally, login, registration and checkout **require the tag's token**: a script that never loads your pages is refused. Turn it on in monitor mode first, and watch who would be refused in your dashboard.
* There is **no CAPTCHA** and no puzzle: people register, log in and pay as before, while the tag reads the browser in the background.

You need a Korzen account: https://korzen.dev/bot-protection

The guide: https://korzen.dev/bot-protection/docs/wordpress

== Installation ==

1. Install and activate the plugin.
2. In your Korzen dashboard, open the Set-up page and copy the site key and an API key.
3. In WordPress, open Settings > Korzen Bot Protection, paste both keys, and save. Start in monitor mode.
4. Watch the decisions in your dashboard for a few days, then switch to block mode.

To keep the API key out of the database, add it to wp-config.php instead:

`define( 'KORZEN_API_KEY', 'your API key' );`

Behind a load balancer, a proxy or Cloudflare, set "Visitor's IP" to match, or every visitor looks like your proxy.

Behind Amazon CloudFront, Azure Front Door, Vercel, bunny.net, Google Cloud's load balancer or Fastly, set "CDN" to it, and turn on the header the settings page names: the CDN forwards the visitor's TLS fingerprint (JA4), which Bot Protection reads. Name a CDN only if your server takes traffic from it alone: anyone who reaches the server another way could send that header.

If a custom rule on your Korzen Custom rules page lets your own monitor or script through by a secret header, put that header's name in "Custom rules' headers" (by commas, such as X-Monitor-Key): the plugin then sends it with each decision. A cookie, Authorization and the other headers a rule may not name are never sent.

== Frequently Asked Questions ==

= Is it an anti-spam plugin? =

For spam registrations, yes: it stops the scripts that create accounts on WordPress and WooCommerce, and the logins and checkouts they try next. It does not check comments or contact forms.

= What happens if Korzen is down? =

Everyone goes through. The plugin waits at most 200 ms for an answer, and treats no answer as allow.

= What does a blocked visitor see? =

The form's usual error area says the request could not be completed, without saying why.

= Does it protect XML-RPC or the REST API? =

XML-RPC logins, yes: the oldest way to try passwords in bulk. Each login on `xmlrpc.php` is asked as `/xmlrpc.php`, every one of a `system.multicall` in turn, without requiring the tag's token, since the apps that use XML-RPC never run it. In block mode a block refuses one, and once one is refused the rest of that request are refused too. If nothing on your site uses XML-RPC, turn it off.

REST API logins (application passwords) are not asked: they come from apps you set up, not from a form.

= What does the plugin store? =

Its settings, in one option: the API key (unless wp-config.php holds it), the site key, the mode, where the visitor's IP comes from, the CDN in front, whether the tag's token is required and the names of the custom rules' headers. Deleting the plugin removes them. It stores nothing about visitors.

== Screenshots ==

1. The settings: the two keys from your Korzen dashboard, monitor or block mode, where the visitor's IP comes from, and whether the tag's token is required.
2. In block mode, a checkout Bot Protection blocks: the shopper sees the store's usual error, never the reason.

== External services ==

This plugin connects to Korzen Bot Protection, a service by Korzen (https://korzen.dev), to tell people from bots.

* On every page and the login page, the visitor's browser loads Korzen's tag from korzen.dev, which sends Korzen what it reads of the browser and how the visitor uses the page, and keeps a token in the `_kz` cookie.
* Before a login, a registration or a checkout, your server sends Korzen the visitor's IP address, User-Agent, a few request headers (Accept, Accept-Encoding, Accept-Language, the Sec-CH-UA and Sec-Fetch headers, Upgrade-Insecure-Requests), the names of the request's headers in the order they came (never their values), the `_kz` token, the request's method and which action it is. It never sends the password, the email or the order.

Terms: https://korzen.dev/legal/terms
Privacy policy: https://korzen.dev/legal/privacy

== Changelog ==

= 1.0.0 =
* The first release: the tag on every page and the login page, and Bot Protection asked before a login, a registration (WordPress's and WooCommerce's) and a WooCommerce checkout (classic and block), in monitor or block mode, failing open (a challenge without a challenge page included); optionally, the tag's token required on those actions; a decoyed refusal answered by the theme's `korzen_bot_protection_decoy`, or else by the default decoy, `202` with `{}`.
