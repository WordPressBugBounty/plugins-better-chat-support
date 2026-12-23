=== Better Chat Support – Live Chat, Inbox & Messenger ===
Contributors: themeatelier, faysal61, shshakib2001, tamimaziz
Tags: live chat, chat, customer support, messenger, whatsapp
Donate Link: https://betterchatsupport.com/
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 3.1.2
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Free live chat for WordPress. Visitors chat on your site, you reply from an inbox in wp-admin. No monthly fees, no outside service.

== Description ==

Better Chat Support adds **live chat to your WordPress site** without a SaaS account. Visitors type a question in a small chat window; you answer from an inbox inside wp-admin. When you're busy or offline, the message reaches you by email, and your reply reaches the visitor by email with a link back to the conversation.

Everything runs on your own site. Conversations are stored in your WordPress database, not on someone else's servers, and there are no per-seat or monthly fees.

**👁️[Demo](https://betterchatsupport.com/) | 🚀[Pro](https://betterchatsupport.com/pricing/) | 👩🏼‍💻[Support](https://wordpress.org/support/plugin/better-chat-support/) | 🌟[Rate this plugin](https://wordpress.org/plugins/better-chat-support/reviews/#new-post)**

### Why Better Chat Support

- **Your data stays yours.** Chats live in your database. No third-party chat service, no tracking cookies.
- **No monthly fees.** Unlimited conversations in the free version.
- **Fast.** The chat button adds under 4 KB to your pages. The chat window loads only when a visitor opens it.
- **Works with page caching.** No nonces in the page, so cached pages keep working. Tested with LiteSpeed Cache, Autoptimize, Breeze and Cloudflare.
- **Messenger, WhatsApp and Telegram too.** Visitors who prefer those apps get one-tap buttons in the chat window.

== Features ==

**Live chat**

* **Chat window** – A clean, mobile-friendly chat that opens from a floating button, with a greeting and your team name and photo.
* **Before the chat starts** – Ask for name and email as optional or required, and add a consent checkbox with your own text.
* **Business hours** – Outside your hours the chat says you're away and asks for an email so you can reply later.
* **Unread badge** – Visitors see when you've replied, even after they close the window or reload the page.
* **Files** – Optionally let visitors send images and PDFs. Files are stored privately, and photos are saved again without hidden data such as GPS location.
* **Departments** – With two or more, visitors pick one before chatting and the right team is emailed.
* **Rating and transcripts** – Ask "How was this chat?" when you resolve it, and let visitors email themselves a copy of the conversation.
* **For developers** – A JavaScript API (`BetterChatSupport.open()`, `prefill()`, `on()`), browser events and Google Tag Manager events.
* **Accessible** – Keyboard friendly, screen-reader announcements for new messages, reduced-motion support, right-to-left languages.

**Inbox in wp-admin**

* **All conversations in one place** – Filter by Open, Mine, Unassigned, Resolved and Spam, and search by name, email or message.
* **Reply and add internal notes** – Notes are only visible to your team.
* **Assign, resolve and mark as spam** – A visitor writing again reopens a resolved chat.
* **Tags and departments** – Tag conversations, filter by tag or department, and move a chat to another department.
* **Send files** – Share images and PDFs from the Inbox, also in internal notes.
* **Block visitors** – Stop abusive visitors from starting new chats.
* **Contact details** – Email, first and last visit, the page the chat started on, and earlier conversations.
* **Stay notified** – Unread count in the menu, admin bar and browser tab, a sound, and optional desktop notifications.
* **Team access** – Administrators answer chats by default; give other roles access with a filter.

**Email notifications**

* **For your team** – When a visitor message is still unread after a few minutes, the assigned agent (or everyone) gets an email. Messages are batched, never duplicated.
* **For visitors** – Replies the visitor hasn't seen are emailed to them with a "Continue the chat" link that reopens the conversation on any device.
* **Works with your mail setup** – Sent through WordPress, so FluentSMTP, WP Mail SMTP and other SMTP plugins are used automatically.

**Messenger and other channels**

* **Messenger, WhatsApp and Telegram buttons** in the chat window.
* **Classic Messenger bubble** – Prefer the original link-to-Messenger bubble? Keep live chat off and everything works as before.
* **Buttons anywhere** – Shortcode `[better_chat_support]`, a Gutenberg block and an Elementor widget for Messenger buttons in posts and pages.
* **Built-in analytics** – Visitors, views and clicks by device, country and browser, without a third-party service.

== Pro ==

Pro adds an AI assistant that answers from your own pages, posts, products and FAQs (using your own OpenAI, Anthropic or Gemini key), WooCommerce order lookup in the chat, saved replies, and multi-agent layouts for the classic bubble. [Learn more](https://betterchatsupport.com/pricing/).

== Privacy ==

When live chat is on, the plugin stores in your WordPress database:

* the visitor's name and email, if they enter them;
* their messages and your replies;
* the page the chat started on, and the browser's user-agent string;
* when they were first and last seen;
* files they send in the chat, if you let visitors send files.

IP addresses are not stored. Each chat keeps a code made from the visitor's network address with a secret key of your site, not the address itself, used only to block abusive visitors. The visitor's browser keeps a random key in local storage so they can come back to the same conversation; it is not a tracking cookie.

Visitor data can be exported and erased with WordPress's own tools (**Tools → Export Personal Data** and **Erase Personal Data**), and the plugin adds suggested text to your privacy policy page guide.

== External services ==

Live chat and email notifications use only your own site. The plugin connects to outside services only in these cases:

* **Google Fonts** (fonts.googleapis.com): if you choose a Google font for the classic Messenger bubble, visitors' browsers load that font from Google. [Google privacy policy](https://policies.google.com/privacy)
* **WordPress.org Plugin API** (api.wordpress.org): the Help page loads the list of recommended ThemeAtelier plugins. [WordPress.org privacy policy](https://wordpress.org/about/privacy/)
* **Better Chat Support emails** (betterchatsupport.com, run by ThemeAtelier): only if you enter your email in the setup wizard, accept the terms and click "OK, keep me posted". It sends that email address and your consent, nothing else. [ThemeAtelier terms](https://themeatelier.net/terms-conditions/), [privacy policy](https://themeatelier.net/privacy-policy/)
* **Messenger, WhatsApp and Telegram**: only when a visitor clicks one of those buttons, which opens that app's website (m.me, wa.me, t.me).

== OTHER AMAZING PRODUCTS FROM ThemeAtelier ==
➡️ **[Better WhatsApp Chat Support](https://wordpress.org/plugins/chat-help/)** -  A WordPress plugin that allows website owners to easily add a WhatsApp chat bubble to their website and comes with Gutenberg, Elementor and Shortcode options.

➡️ **[Eventful – Events Showcase For The Events Calendar](https://wordpress.org/plugins/eventful/)** -  Elevate your event management with this dynamic addon, enhancing ‘The Events Calendar’ with versatile layouts, advanced filtering, and user-friendly features for superior event showcasing.

➡️ **[Darkify Dark Mode](https://wordpress.org/plugins/darkify/)** -  Lightweight, customizable WordPress dark mode plugin for a sleek, accessible, and eye-friendly experience on both frontend and admin dashboard.

➡️ **[Eventful for Elementor – Events Showcase For The Events Calendar and Elementor](https://wordpress.org/plugins/eventful-for-elementor/)** -  Elevate your event management with this dynamic addon, enhancing ‘The Events Calendar’ with versatile layouts, advanced filtering, and user-friendly features for superior event showcasing.

➡️ **[Greet – Video Bubble Warm Welcome Plugin](https://wordpress.org/plugins/greet-bubble/)** - A powerful and user-friendly video bubble plugin for WordPress that provides website owners with the opportunity to create a dynamic and engaging welcome experience for their visitors.
	
➡️ **[Domain For Sale](https://wordpress.org/plugins/domain-for-sale/)** - Transform your unused domain names into cash with this easy-to-use plugin that provides a professional template, customizable options, and a contact form for effortless selling.

== Frequently Asked Questions ==

= Do I need an account with another service? =

No. Live chat, the inbox and email notifications all run inside your WordPress site.

= How do I turn on live chat? =

Go to **Better Chat Support → Live Chat**, switch **Live chat** on and save. New installs start with it on. Sites updating from version 2.x keep their Messenger bubble until you turn live chat on.

= Where do I answer chats? =

In **Better Chat Support → Inbox**, or click **Chats** in the admin bar. Keep the Inbox open in a tab to get sounds and desktop notifications.

= I'm not getting the notification emails. =

Emails are sent through WordPress (`wp_mail`). If other WordPress emails also don't arrive, install an SMTP plugin such as FluentSMTP. Emails are sent by WP-Cron, which runs when your site gets visits; on very quiet sites, set up a real cron job (your host's control panel usually has one) to call `wp-cron.php` every minute or two.

= Does it work with caching plugins and Cloudflare? =

Yes. Pages contain no per-user data, and the chat's own requests are never cached.

If your optimization plugin has a "delay JavaScript" option (LiteSpeed Cache, WP Rocket, Breeze and others), the chat button appears after the visitor first scrolls, taps or moves the mouse, like other delayed scripts. To show it right away, add `better-chat-support` to that option's exclusion list (in LiteSpeed Cache: **Page Optimization → JS Settings → JS Deferred / Delayed Excludes**).

= Can people other than administrators answer chats? =

Yes. Add roles with the `better_chat_support_agent_roles` filter. Those users see only the Inbox, not the plugin settings.

= Can I still use the classic Messenger bubble? =

Yes. Keep live chat off and the Messenger bubble works as before. With live chat on, Messenger is offered as a button inside the chat window, and shortcode, block and Elementor buttons keep working.

= Is it GDPR friendly? =

Data stays in your database, IP addresses aren't stored, you can require a consent checkbox, and visitor data works with WordPress's export and erase tools. You decide what to ask for before the chat starts.

= Is it translation ready? =

Yes, including right-to-left languages.

= Will my data be deleted if I uninstall the plugin? =

Only if **Clean-up Data on Deletion** is on in **Better Chat Support → Settings**. Then all settings, analytics and chats are removed.

== Installation ==

1. In wp-admin go to **Plugins → Add New**, search for **Better Chat Support** and click **Install Now**, then **Activate**.
2. Go to **Better Chat Support → Live Chat** to set your chat title, greeting, colors, position, business hours, where the chat shows, the questions asked before a chat and who gets email notifications.
3. Answer chats in **Better Chat Support → Inbox**.
4. Optional: if you keep live chat off, set up the classic Messenger bubble under **Better Chat Support → Messenger**.

== Screenshots ==

1. The chat window on a site: greeting, the visitor's message and a reply, with Messenger and WhatsApp buttons.
2. Before the chat starts: name, email and message, with an optional consent checkbox.
3. The Inbox: conversation list, the thread with a reply and an internal note, and the contact panel.
4. The Inbox on a phone.
5. Live Chat settings: chat title, greeting, pre-chat questions, email notifications and other channels.
6. Email to your team about a new chat, with a button to reply in the Inbox.
7. The classic Messenger bubble and its settings with the live preview.
8. The built-in analytics dashboard.

== Changelog ==
= 3.1.2 – 23 December, 2026 =
* Improved: The setup wizard asks where visitors should chat with you, on your site (live chat) or in Messenger, and sets up the one you choose.
* Improved: You can paste your m.me or facebook.com link as the Facebook ID. It is saved as your page username or ID.
* Improved: The admin screens use WordPress's own React and load about 190 KB less.
* Improved: The optional email sign-up in the setup wizard now goes to betterchatsupport.com and sends only your email address and consent.
* Fixed: After finishing the setup wizard on a new site, the Messenger link was missing from the chat.

= 3.1.1 – 22 December, 2026 =
* Improved: **Live Chat → Departments** shows each saved department's number, for site code such as `BetterChatSupport.open({ department: 2 })`.
* Fixed: The help text of **Block visitor** in the Inbox now says what it blocks: the visitor's email address, and their network address for 7 days.
* Fixed: The holiday sale notice showed the old plugin name and logo.

= 3.1.0 – 22 December, 2026 =
* New: JavaScript API for site code: `BetterChatSupport.open()`, `close()`, `prefill()` and `on()`, plus `bcs:*` browser events.
* New: Google Tag Manager events (`bcs_open`, `bcs_chat_started`, `bcs_message_sent`, `bcs_reply` …) with no visitor data in them. Turn them off with the `better_chat_support_datalayer` filter.
* New: Any link to `#bcs-open` opens the chat.
* New: Satisfaction rating. When you resolve a chat, the visitor is asked "How was this chat?" (good or bad, with an optional comment). Ratings show in the Inbox, and the Dashboard shows chats, resolved chats and the satisfaction rate. Turn it off under **Live Chat → Notifications**.
* New: Chat transcripts. Visitors can tap "Email me this chat" to get a copy by email (they are asked for an email if they did not give one), agents can send one from the Inbox, and you can send one automatically when a chat is resolved (**Live Chat → Notifications**, off by default).
* New: Tags on conversations. Add tags in the Inbox (with suggestions from tags you used before), see them in the list, and click a tag to show only those chats.
* New: Block visitor. Blocking a chat in the Inbox moves it to Spam and stops new chats from that visitor's email address, and from their network (IP) address for 7 days. Only codes made with a secret key of your site are stored, not the email or IP address itself. Unblock any time.
* New: Files in chat. Turn on **Live Chat → Pre-chat → Let visitors send files** and visitors can send images (JPG, PNG, GIF, WebP) and PDFs up to 5 MB. Agents can send files from the Inbox at any time, also in internal notes. Files are checked by their contents, stored privately and only open for the visitor and your team; photos are saved again without hidden data such as GPS location. Privacy erase deletes them.
* New: Departments (**Live Chat → Departments**). With two or more, visitors choose one in the pre-chat form, and a new message emails that department's agents (and its own address) instead of everyone. In the Inbox, agents start on "My departments", can filter by department and move a chat to another one. Site code can preselect one with `BetterChatSupport.open({ department: 2 })`.
* Improved: Saving the live chat settings clears the page cache of Breeze (including Varnish), WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache, SiteGround Speed Optimizer, WP Fastest Cache, Cache Enabler, Hummingbird and Nginx Helper, so changes show on cached pages right away. Turn it off with the `better_chat_support_clear_page_cache` filter.
* New: The pre-chat form must be open for at least 2 seconds before it is sent, which stops most form-filling bots. Change it with the `better_chat_support_min_fill_time` filter (milliseconds, 0 turns it off).

= 3.0.0 – 21 December, 2026 =
* New: Live chat. Visitors chat on your site; replies come from an inbox in wp-admin. Conversations are stored in your own database.
* New: Inbox with filters, search, replies, internal notes, assign, resolve and spam, contact details, unread counts, sounds and desktop notifications.
* New: Email notifications for your team and for visitors, with a "Continue the chat" link that reopens the conversation.
* New: Live Chat settings: title, subtitle, photo, greeting, colors, position, business hours, devices and page rules, name and email questions, consent text, Messenger, WhatsApp and Telegram buttons, and notification options. They are separate from the Messenger bubble's settings; when you update, the bubble's current colors, position, agent, hours and visibility rules are copied over once, so the chat looks the same.
* New: The Live Chat page has the same layout as the Messenger page: sections down the side, Save and Reset in the toolbar, and a live preview of the real chat window (desktop and mobile) that updates as you type. Messages typed in the preview are not sent.
* Fixed: With no time zone picked, live chat business hours now follow the site's time zone instead of the visitor's clock.
* Improved: The admin menu is now "Better Chat Support". "Floating Chat" is renamed "Messenger" (the classic bubble), the shortcode builder is a Shortcodes section of the Messenger page, and the Pro license page is part of the plugin's admin screens.
* New: Personal data export and erase support for chat visitors.
* Improved: The front end is about 950 KB lighter. Business hours no longer load moment-timezone, and the new chat button is 3 KB.
* Improved: Pro is now an add-on to this plugin. Pro 2.x keeps working on its own until you update it.
* Fixed: Requirements now match the code: WordPress 6.2 and PHP 7.4.
* Fixed: Updating from version 1.3.x no longer turns the Messenger bubble off. If your Messenger bubble disappeared after an earlier update, go to **Better Chat Support → Messenger** and pick a layout under **Choose Your Chat Experience**.
* Removed: The 2.6.4 survey notice.

= 2.6.5 – 9 December, 2026 =
* Tested: WordPress 7.2 compatibility.
* Improved: Updating deletes the settings and the weekly scheduled task that the Appsero code removed in 2.6.4 left in your database.

= 2.6.4 – 2 December, 2026 =
* Removed: The leftover Appsero telemetry code. The plugin no longer includes it, and the readme now lists the outside services the plugin can contact.
* New: A one-question survey notice about free live chat with AI answers inside WordPress. Each answer opens a page on themeatelier.net; nothing is sent unless you click.

= 2.6.3 – 7 November, 2026 =
* Fixed: The current time in the chat box now always shows two digits for minutes and seconds (16:02:05 instead of 16:2:5).
* Fixed: The "Agent Photo Type" help text now says that Default shows initials from the agent name, not a built-in photo.
* Improved: New screenshots of the chat box, the admin panel with Live Preview, and the admin dark mode.

= 2.6.2 – 7 November, 2026 =
* Improved: Analytics tracking is much lighter. The browser now collects a page's events and sends them together a few seconds after the page loads, instead of one request per event; a click through to Messenger is sent straight away. The server stores each batch with a single database query.
* Improved: The analytics dashboard loads in one request instead of four and reads daily totals instead of every individual event. New visits from today appear as soon as you reload the dashboard, and it shows when the numbers were last updated.
* Improved: Daily totals are built in the background. After updating, earlier analytics are rolled up automatically, and the dashboard shows a notice until that finishes.
* Improved: Removed four database indexes on the analytics table that no report used, and added one on the event date. Saving events is faster and the table is smaller.
* New: "Analytics Data Retention" setting (Settings → Advanced). Individual events older than the chosen period (default 90 days) are deleted in small batches in the background. Daily totals are kept, so reports for older dates keep working.
* New: "Track Logged-in Editors" setting, off by default. Visits from admins, editors and authors are no longer counted unless you turn it on.
* New: Search engine crawlers, uptime monitors and automated browsers are no longer counted.
* Security: The tracking endpoint now only accepts requests from your own site with a valid site token, limits each visitor to 60 requests a minute, and caps the events per request.
* Developer: New WP-CLI command `wp bcs-analytics` (status, migrate, aggregate, cleanup). New filters: `better_chat_support_analytics_rate_limit`, `better_chat_support_analytics_global_rate_limit`, `better_chat_support_analytics_client_key`, `better_chat_support_analytics_allowed_hosts`, `better_chat_support_analytics_is_bot`.

= 2.6.1 – 30 October, 2026 =
* New: Message variables for the Message From Agent field. An "Insert variable" picker adds dynamic values with a searchable list that explains each one.
* Improved: Updated frontend asset versioning for stylesheets and scripts to ensure proper cache invalidation.

= 2.6.0 – 14 October, 2026 =
* Improved: The plugin now passes the WordPress.org Plugin Check with no errors or code warnings. Output is escaped throughout, request values are sanitized, and database queries are prepared.
* Improved: The Help page shows plugin icons provided by the WordPress.org API instead of loading hard-coded remote images.
* Improved: The review notice now links to the WordPress.org reviews page without pre-selecting a rating.
* Improved: Translations are loaded by WordPress itself, as they are for every plugin hosted on WordPress.org.
* Fixed: Analytics date ranges no longer shift if another plugin changes PHP's default time zone.
* Fixed: The Messenger Button block now declares block API version 3, as WordPress 7.0's iframed editor expects.
* Fixed: The default shortcode labels were registered under the wrong text domain, so they could not be translated.
* Update: Minimum WordPress version is now 5.7, which the plugin already needed.

= 2.5.0 – 29 September, 2026 =
* Update: Admin redesigned to match the ThemeAtelier plugin family (Chat Help, Domain For Sale, Darkify) — neutral colour palette, pill-style top navigation with version shown under the logo, and Settings moved to a gear icon.
* Update: Floating Chat and Settings pages now use a full-width layout with a sticky section sidebar (with a Get Help link) and a sticky toolbar holding Live Preview, Save and a menu for Reset.
* Update: Settings are grouped into titled cards, with each field's help text shown directly under its title instead of in a hover tooltip.
* Update: Modern controls throughout — toggle switches, segmented option buttons, visual bubble-position picker, card-style layout presets, checkboxes and inputs.
* Update: Pro features are now marked with a clear "PRO" badge and shown as read-only previews.
* Update: Redesigned Dashboard stat cards and Shortcodes page.
* Improved: A confirmation message now appears after settings are saved.
* Improved: Dashboard charts and tables reflow properly on tablet and mobile screens.
* Fixed: Button Size, Notification Number and Open/Close Transition Effect options now appear in the correct order.
* Fixed: Preview images for a few field help hints (agent photo, close icon, button border) were not loading.
* Fixed: Availability time picker and the Quick Setup wizard are now readable in dark mode.
* Removed: WordPress admin footer text and the Live Demo / Open Docs links from field descriptions on the plugin's admin screens.

= 2.4.0 – 24 August, 2026 =
* Added: Default agent avatar now shows the agent's initials instead of the plugin's built-in placeholder photo when the Agent Photo Type is set to "Default". "Custom" and "None" work as before.
* Added: Show Close Icon option for the chat box header — adds a small × button so visitors can close the popup without clicking the floating bubble again.
* Fixed: When Better Chat Support for Messenger and ChatHelp were both active with their bubbles set to the same side, the two floating bubbles sat on top of each other and both chat boxes could be open at once. The bubbles now stack automatically, and opening one chat box closes and hides the other so the popups no longer overlap.
* Fixed: PHP 8.1+ deprecation notice ("Automatic conversion of false to array") raised by the database upgrade routine on sites where the settings option had never been saved.

= 2.3.2 – 29 July, 2026 =
* New: Admin live preview on the Floating Chat page — see your unsaved settings rendered by the real frontend code, with Desktop and Mobile viewports, a full-screen view and one-click refresh.
* Update: Complete admin UI/UX refresh — the settings pages now use a sectioned card layout with a collapsible section rail, a sticky top bar, and consistent spacing throughout.
* Update: Rebuilt colour fields — every colour control now opens a full picker (saturation area, hue and opacity sliders, preset swatches, eyedropper) and accepts HEX, RGB(A) and HSL(A) values.
* Improved: Dropdowns no longer lock the page while open, open above or below depending on available space, and stay scrollable with long option lists.
* Fixed: Dark mode is now applied across every admin screen, including the dashboard charts, availability schedule and all form fields.
* Fixed: The admin no longer flashes light for a moment before dark mode is applied on page load.

= 2.3.1 – 2 July, 2026 =
* New: Finishing the setup wizard now auto-selects the "Single Agent" chat experience so your floating chat is ready to show right away.
* Improved: The onboarding newsletter opt-in now prefills your admin email, making it easier to subscribe.

= 2.3.0 – 27 June, 2026 =
* New: First-run setup wizard on the Floating Chat page — an animated, chat-style onboarding that collects your Facebook ID, agent name, and agent message to get the Messenger chat live in under a minute.

= 2.2.1 – 11 June, 2026 =
* Fixed: PHP warning "preg_match_all(): Unknown modifier 'b'" triggered by the Help page reviews on some servers.

= 2.2.0 – 11 June, 2026 =
* Update: Complete admin panel redesign — migrated from Codestar Framework to React-based architecture
* Update: Improved overall user experience and performance of admin dashboard
* Update: Removed full-page reload issue — admin navigation now works with React Router (no reload on menu click)
* Update: Enhanced UI responsiveness and smoother navigation between Dashboard, Settings, Floating Chat, Shortcode, and Help pages
* Improved: All previously unstable or partially working options are now fully functional
* Improved: Better state management across admin settings
* Improved: Faster and more stable admin interactions
* Improved: Overall plugin UX consistency across all settings pages
* Fixed: Admin menu navigation reload issue (now fully SPA-based using React Router)
* Fixed: Several settings/options not working properly in previous Codestar version
* Fixed: UI inconsistency and broken behavior in older admin components
* Fixed: Improved handling of configuration changes without page reload
* Fixed: Stability issues in multiple admin settings fields

= 2.1.1 – 22 May, 2026 =
* Fixed: Conversion tracking for Gutenberg block, shortcode, and Elementor widget button clicks.

= 2.1.0 – 14 May, 2026 =
* Added: React-powered admin Dashboard as the new main plugin page.
* Added: Analytics system to track visitors, widget views, and conversions with date range filtering.
* Added: Analytics trend line chart showing visitors, views, and conversions over time.
* Added: Country and browser detection for analytics tracking.
* Added: Frontend tracking script injected automatically to capture widget interactions.
* Updated: Plugin main menu page now renders via React for a modern SPA experience.
* Updated: Plugin admin menu renamed to "Messenger".
* Updated: Floating Chat settings moved to a dedicated submenu page.

= 2.0.1 – 01 May, 2026 =
* Added: Theme Style option to choose different chat bubble designs (e.g., Flat and Custom styles).
* Added: Display Notification Icon option to show or hide the notification icon in the interface.

= 2.0.0 – 22 April, 2026 =
* Added: New “Simple Button” floating layout.
* Updated: Completely redesigned admin panel for improved usability.
* Updated: Refined option titles and descriptions for better clarity.
* Updated: Enhanced Gutenberg block settings and controls.
* Updated: Improved Elementor widget options and customization.

= 1.3.2 – 01 April, 2026 =
* Added: Floating Chat Layout field.
* Improved: Option dependency logic.
* Tested up to: WordPress 7.0.

= 1.3.1 – 11 March, 2026 =
* Added: Custom CSS and JavaScrip option under setting to the Advance tag.
* Added: More bubble position.
* Added: Visibility option for bubble.
* Fixed: Agent availability issue.
* Fixed: Device visibility issue.
* Update: Moved Clean-up Data on Deletion setting to the Advance tab. 

= 1.2.22 – January 27, 2026 =
* Removed: Appsero integration.
* Update: Some codebase.

= 1.2.21 – December 31, 2025 =
* Added: Data clean-up option on deletion.
* Added: Enable/disable option for the floating chat feature.
* Added: New shortcode attributes: background, visibility, size, and rounded corners.
* Fixed: Codebase refactored for improved stability and maintainability.
* Updated: Verified compatibility with the latest WordPress release.
* Updated: Verified compatibility with the latest PHP version.

= 1.2.20 December 21 2025 =
* Tested: WordPress 6.9 compatibility.

= 1.2.19 November 12 2025 =
* Updated: Ensured all data is properly sanitized, validated, and escaped.

= 1.2.18 October 25 2025 =
* Tested: WordPress 6.8.3 compatibility.
* Update: Improved some codebase

= 1.2.17 - July 29, 2025 =
* Added: Conditional check for photo display — if no photo is set, it won’t show a blank image.
* Fixed: Button CSS issues when using various animation styles.
* Updated: Plugin markup across different scenarios to ensure better compatibility with all types of themes.

= 1.2.16 - June 26, 2025 =
* Update: Plugin menu name to 'Messenger' for better useablity.
* Update: Recommanded plugins.
* Update: Upgrade to pro plugin menu.

= 1.2.15 - May 12, 2025 =
* Fixed: Timezone issues.
* Added: Position control option.

= 1.2.14 - April 22, 2025 =
* Tested: WordPress 6.8 compatibility.
* Fix: The translation-related warning with WP 6.8.

= 1.2.13 - April 09, 2025 =
* Updted: Some codebase.

= 1.2.12 - April 08, 2025 =
* Tested: WordPress 6.8 compatibility.
* Added: Plugin help page.
* Updated: Plugin readme content.

1.2.11
* TESTED: WordPress 6.7.1 compatibility.

1.2.10
* TESTED: WordPress 6.7 compatibility.

=1.2.9=
* Added: Some translation strings.
* Fixed: Some eccaping issues.

=1.2.8=
* Fixed: Preview issue for agent photo
* Tested: WordPress 6.6.2

=1.2.7=
* Submenu hidden from admin side menu.
* Admin top bar menu hidden
* Nav style added as Inline.

=1.1.4=
* Change plugin display name
* Added compatibility with latest WordPress 6.3

=1.0.0=
* Initial release

== Upgrade Notice ==
= 3.1.2 =
A better setup wizard for new sites, Facebook links accepted as the Facebook ID, and lighter admin screens. Your settings stay as they are.

= 3.1.1 =
Small fixes: department numbers in Live Chat → Departments, clearer Block visitor help text, and the right name on the holiday sale notice.

= 3.1.0 =
Adds files in chat, departments, tags, ratings, transcripts, visitor blocking and a JavaScript API. File sharing stays off until you turn it on; visitors are asked to rate a chat when you resolve it (turn off under Live Chat → Notifications). Pro users: update Better Chat Support Pro to 3.0.1.

= 3.0.0 =
Adds free live chat with an inbox and email notifications. Your Messenger bubble keeps working until you turn live chat on. Requires WordPress 6.2 and PHP 7.4. Pro users: update Better Chat Support Pro to 3.0 too.

= 2.6.2 =
Makes analytics far lighter on your server and adds a data retention setting. Existing analytics are kept and rolled up automatically in the background. Recommended for all users.

= 2.6.1 =
Adds message variables ({siteTitle}, {currentTitle}, {date}, {time}) to the agent greeting. Recommended for all users.

= 2.6.0 =
Passes the WordPress.org Plugin Check, fixes analytics date ranges and block editor compatibility with WordPress 7.0. Minimum WordPress version is now 5.7.

= 2.5.0 =
A fully redesigned, cleaner admin that matches the rest of the ThemeAtelier plugin family, with help text shown inline and a confirmation after saving. No settings change. Recommended for all users.

= 2.4.0 =
Adds initials-based default agent avatars and a header close button, and fixes overlapping chat bubbles when Better Chat Support and ChatHelp are both active on the same side of the screen.

= 2.3.1 =
Finishing setup now auto-selects the Single Agent layout and prefills your admin email in the onboarding opt-in. Recommended for all users.

= 2.3.0 =
New animated first-run setup wizard makes getting your Messenger chat live faster than ever. Recommended for all users.

= 2.2.1 =
Redesigned Help page with genuine 5-star reviews and a video popup, plus a fix for a PHP warning from the Help reviews. Recommended for all users.
