=== PulseCart Marketing Automator ===
Contributors: excesspronet
Tags: woocommerce, abandoned cart, cart recovery, email, marketing automation
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.3.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Abandoned-cart recovery for WooCommerce. Reminder emails bring the shopper's cart back on any device, sent from your own site.

== Description ==

PulseCart Marketing Automator recovers abandoned WooCommerce carts. It notices when a shopper with a known email address leaves products in the cart, waits as long as you choose, and sends a reminder email. The link in the email refills the cart on whatever phone or computer it is opened on.

Everything runs on your own site. No account, no outside service, no limits on workflows, carts or emails.

**What it does**

* **Tracks carts** of shoppers whose email address the shop knows: logged-in customers, and guests once they have given it at checkout.
* **Marks a cart abandoned** after the time you set (60 minutes by default).
* **Sends reminder emails** through workflows. Each workflow has its own delay, subject and text, and can be kept for carts of at least a total you choose. Send one reminder after an hour and another the next day.
* **Brings the cart back.** `{cart_url}` in a reminder is a signed link that refills the saved cart, with products, quantities and variations. It works for 30 days after the cart was last touched, and never replaces a cart the visitor already has.
* **Stops when it should.** Reminders still waiting are skipped once the shopper has ordered (the cart is counted as recovered), has emptied the cart, or has unsubscribed, and when you pause the workflow.
* **Unsubscribe link in every email**, plus the one-click unsubscribe headers that Gmail and Yahoo expect. Unsubscribed addresses are never emailed again.
* **Safe sending.** Emails go out through a queue (Action Scheduler, which WooCommerce includes) with a send-rate cap, retries, and a 15-minute pause after 5 failed emails in a row.
* **Shows what happened.** Cart Recovery lists tracked carts and their status, Reports shows the recovery rate, and the activity log records every email.
* **Privacy tools.** Suggested text for your privacy policy, and support for WordPress' export and erase personal data requests.

Merge tags for the subject and text: `{site_name}`, `{site_url}`, `{first_name}`, `{customer_email}`, `{cart_url}`, `{shop_url}`, `{unsubscribe_url}`.

**PulseCart Marketing Automator Pro**

Pro is a separate plugin from the same author, sold at excesspronet.com. It also sends emails after the sale (order follow-ups and review requests). This plugin does not need it.

== Installation ==

1. WooCommerce 8.0 or later must be active.
2. In Plugins → Add New, search for "PulseCart Marketing Automator", then install and activate it.
3. Open PulseCart → Settings and check the sender name and address.
4. Open PulseCart → Workflows, create a workflow with the "Cart abandoned" trigger, and tick Active.

== Frequently Asked Questions ==

= Does this need an external service? =

No. The plugin makes no connection to any outside server. Emails are sent by your own WordPress with `wp_mail()`, so they use whatever mail setup your site already has (an SMTP plugin is a good idea for any store).

= Which carts can be recovered? =

Carts where the shop knows the email address: logged-in customers, and guests once they have given their address at checkout. With the block checkout (the WooCommerce default) that is as soon as the guest has typed it. With the classic shortcode checkout it is when the guest presses "Place order" (for example when a payment is then not completed) or applies a coupon there. A guest who never gave an address cannot be emailed.

= When is a cart "abandoned"? =

When nothing has changed in it for the number of minutes set in Settings (60 by default, 5 at least). The check runs every five minutes.

= Can I send more than one reminder? =

Yes. Create one workflow per reminder, each with its own delay: for example 60 minutes, 1,440 minutes (a day) and 4,320 minutes (three days). A reminder is skipped if the shopper has bought or unsubscribed in the meantime.

= Is it compatible with HPOS and the block checkout? =

Yes. Compatibility with High-Performance Order Storage and the Cart and Checkout blocks is declared.

= Emails are not going out. What should I check? =

Open PulseCart → Logs. Then check WooCommerce → Status → Scheduled Actions for the group "pulsecart": the queue runs every minute. If your site cannot send email at all, install an SMTP plugin.

= I used the earlier PulseCart zip from excesspronet.com. What happens to my data? =

Install this plugin, then deactivate the earlier copy (its folder is "marketing-automator-woo"). Your cart reminders, carts, unsubscribes and settings are copied across once, and unsubscribe links in emails already sent keep working. Only cart reminders are copied: this plugin has the "Cart abandoned" trigger. The earlier copy's tables are not removed by this plugin: delete that copy with its "remove data" setting on to remove them. Until then the same clean-up rules apply to what they hold: carts, log entries and finished emails older than your retention settings are deleted there too, and so is a person you erase with the WordPress privacy tools. Deleting this plugin removes only this plugin's own data.

= What data does it store? =

Email addresses and cart contents of tracked carts, a list of unsubscribed addresses, queued emails, and an activity log. Carts are deleted 90 days after their last change; log entries and finished queue entries after the number of days you set (7 by default). The plugin adds suggested text to Settings → Privacy, and answers WordPress' export and erase requests.

== External services ==

This plugin does not connect to any external service.

== Security ==

If you find a vulnerability in this plugin, please do not post it publicly. Report it privately to **security@excesspronet.com** with the plugin version and the steps to reproduce it. We answer within 72 hours. If you cannot reach us, the WordPress.org Plugin Security team takes reports at **plugins@wordpress.org**.

== Screenshots ==

1. Dashboard with cart and workflow numbers.
2. Workflows list.
3. Workflow editor with the reminder email.
4. Cart Recovery: tracked carts and their status.
5. Activity log.

== Changelog ==

= 1.3.2 =
* First version on WordPress.org. Tested with WooCommerce 11.4.
* Fixed: the installation is recorded as complete only when all five database tables exist. If the database refuses one, the plugin stays idle, says so on the Plugins screen and the Dashboard, and tries again every hour.
* Deleting the plugin removes only this plugin's own data; an earlier copy's data is removed by deleting that copy.
* A database table that is lost later (for example in a partial restore) is noticed and created again.
* No recurring job is scheduled while WooCommerce is missing or older than 8.0.
* A cart reminder's text is cleaned again when the email is built.

= 1.3.1 =
* Tested with WordPress 7.2 and WooCommerce 11.3.
* Fixed: the thank-you page of an order whose payment failed closed the cart, so its reminder was never sent.

= 1.3.0 =
* The folder and text domain are now "pulsecart-marketing-automator". Data from the earlier zip is imported once.
* New: a cart reminder can be kept for carts of at least a total you choose.
* New: pausing a workflow also stops its emails that are already waiting.
* New: privacy policy text, and support for exporting and erasing personal data. Carts are deleted after 90 days.
* Fixed: two queue runs at the same moment could send the same email twice, and two cart scans could queue the same reminder twice.
* Fixed: a cart was only closed when the shopper saw the thank-you page, so a reminder could follow a paid order. A customer who paid with another billing address than the account's was reminded too.
* Fixed: a cart the shopper had emptied was still reminded.
* Fixed: a shopper who abandoned a cart once and never bought could not be reminded again, and an order placed months later was counted as a recovery.
* Fixed: an empty "From email" setting made every email fail.
* Fixed: a site name with "&" or an apostrophe showed "&amp;" in the email subject, and a guest was greeted with "Hi ,".
* Fixed: the scheduled jobs were not restored if they were lost.
* The circuit breaker now works: sending pauses for 15 minutes after 5 failed emails in a row.
* The cart link in a reminder stops working once the cart is bought, emptied or untouched for 30 days, and never replaces a cart the visitor already has.
* Works on multisite: every site of a network gets its own tables and jobs.

== Upgrade Notice ==

= 1.3.2 =
First version on WordPress.org. Safer installation: every database table is checked before the plugin starts.

= 1.3.1 =
Tested with WordPress 7.2 and WooCommerce 11.3.

= 1.3.0 =
Fixes duplicate emails and reminders sent after a paid order.
