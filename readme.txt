=== Easy Form Builder by WhiteStudio - Drag & Drop Form Builder ===
Contributors: hassantafreshi, mostafas1990, 6arshid, aminkhadivar, presskopp, whitestudio
Donate link: https://whitestudio.team/donate-easy-form-builder/
Tags: form builder, contact form, email notification, multi step form, payment form
Requires at least: 6.3
Tested up to: 7.1
Stable tag: 4.3.2
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Drag-and-drop WordPress forms with a built-in email delivery test, a tracking code for every entry, multi-step forms and free CSV export.

== Description ==

Easy Form Builder is a WordPress form plugin with a visual drag-and-drop form builder. Build contact forms, support and feedback forms, surveys and polls, payment forms (with a payment add-on such as Stripe or PayPal), login and registration forms, file upload forms and multi-step forms without writing code, with free custom email notification templates and a built-in visual editor.

[youtube https://www.youtube.com/watch?v=XBVyCFP36OY]

Every entry is stored in your own WordPress database. The plugin does not rely on external form services and does not send form submissions to third-party servers. The few remote services it can use, and when, are listed under External services.

== What Can This Form Plugin Do? ==

- Contact, support and feedback forms with a confirmation code and message tracking
- Survey and poll forms with charts of the results
- Payment, order, donation and booking forms (payment add-ons)
- Login (sign-in) and registration (sign-up) forms for WordPress users
- File upload forms, and audio, video and screen recording forms
- Multi-step forms, private forms and forms open only on a schedule
- Smart forms with conditional logic that show or hide fields based on answers
- Electronic signature forms for contracts and agreements
- Job application and event registration forms, from ready-made templates

== Core Features ==

= Drag & Drop Form Builder =
Add, remove and reorder fields without code, each with its own labels, placeholders, checks and display settings. Undo and Redo, form versions, field search and keyboard shortcuts are built in, and ready-made templates (contact, reservation, job application, event registration, quote request, booking, order and survey forms) get you started.

= Email Notification =
Send an email to the administrator, form managers or the visitor after each submission. Custom email notification templates are free: the built-in visual editor sets the subject, body, layout and submission details without HTML.

The email delivery check ("Check Email Server") sends a real test message the same way a form email is sent, waits for it to arrive and gives a deliverability score out of 100, with a report (spam score, SPF, DKIM, DMARC and advice) emailed to the site admin. The dashboard widget shows page views of form pages, submissions, sent and failed emails, and an **Email Error Log**.
[How to set up form notification emails in Easy Form Builder](https://whitestudio.team/document/how-to-set-up-form-notification-emails-in-easy-form-builder/)

= Confirmation Code (Tracking ID) =
Each submission gets a unique confirmation code that visitors and administrators use to find it, follow it and reply to it.
[How to activate a Confirmation Code in Easy Form Builder](https://whitestudio.team/document/how-to-activate-confirmation-code-in-easy-form-builder/)

= Form Validation and Spam Protection =
Every answer is checked in the browser and again on the server: required fields, formats, unique values, word limits, patterns, allowed e-mail domains, password strength, and one-time codes by e-mail or SMS. Errors are written under each field and read by screen readers.

Spam protection works without a CAPTCHA: a hidden trap field and a minimum time to fill, plus Akismet (when installed) and WordPress's own disallowed words; spam waits in its own tab. Google reCAPTCHA (v2, v2 invisible or v3) can be turned on for the site or per form. Cloudflare Turnstile, hCaptcha, ALTCHA, Question CAPTCHA and Friendly Captcha are add-ons (Free Plus and Pro).

= Form Limits, Scheduling and Save for Later =
Limit how many answers a form takes, open and close it on a schedule, limit answers per user, IP address, browser or e-mail address, and keep private forms for chosen user roles. Visitors can save their answers and continue later from a private link.

== Form Entry & Message Management Dashboard ==

Manage every submission in the WordPress admin: read it, reply from the dashboard with attachments, and keep the conversation with the visitor in one place. Entries load page by page with tabs (All, Unread, Starred, Payment pending, Closed, Spam, Trash) and search. Star an entry, add internal notes, see its history, close or reopen it, move it to the trash with Undo, print it, and export to CSV with the columns you choose. Free Plus adds editing an entry, resending its notification, Excel export, PDF downloads and statistics per form.

== Survey and Poll Forms ==

Rating stars, 5-point scales, Net Promoter Score (NPS) and Yes / No questions, with charts of the results and CSV export, for customer feedback, research and evaluations.

== Conditional Logic - Show or Hide Fields Based on User Answers ==

The visual conditional logic builder turns static forms into smart forms: show or hide fields and steps, make fields required or optional, set or clear values, jump to a step (skip logic), and send conditional email notifications to different recipients. Conditions compare text, choices, numbers and dates and combine with AND/OR. Rules are enforced on the server too, so hidden fields are validated and sanitized correctly.

Conditional logic is free in Free Plus (3 rules per form, 2 conditions per rule, 2 conditional email rules, Test mode). Pro removes the limits and adds nested groups, calculations, rule priority, conditional thank-you messages, redirects and webhooks, rule export and import, and the logic Inspector.

== Payment Forms ==

Payment gateways are add-ons, so your site only loads the gateway you use. Each adds a payment field to the builder:

- Stripe and PayPal (Free Plus and Pro), including recurring billing
- Persia Pay (ZarinPal) (Pro)
- Mollie, Payplug, Tap Payments, Omise, PayTabs, Paymob and Xendit (Free Plus and Pro)

The amount is always computed on the server. The Payments screen lists every payment with its history and refunds it when the gateway supports refunds.
[How to Create a payment form to collect online payments in Easy Form Builder](https://whitestudio.team/document/how-to-create-a-payment-form-in-easy-form-builder/)

== Login and Registration Forms ==

Create custom login and registration forms for WordPress users, with your own layout, checks and extra user fields, in place of the default WordPress login page.

== Advanced Form Fields ==

- Drag-and-drop file upload with several files, camera capture and private storage
- Audio, video and screen recorder fields: visitors record from the browser, and every recording is uploaded to your own site
- Signature (e-signature) fields; typed signatures with the Typed Signature add-on
- Name and address fields in each country's format; a map location picker (OpenStreetMap) with the Address & Postal add-on
- Country, state/province and city lists, bundled with the plugin
- Advanced date field (Gregorian, Persian, Hijri and more) with date limits and time; Jalali and Hijri date pickers
- Repeater groups, ranking, hidden fields with smart tags, collapsible sections and rich text
- Multiple select, range slider, rating, switch, telephone and mobile, color picker, and matrix and table fields
- Calculation fields and number formats (Numbers & Calculations add-on)

== Integrations and Add-ons ==

- Conditional Logic (free with Free Plus; more in Pro)
- Payment add-ons: Stripe, PayPal, Persia Pay (ZarinPal), Mollie, Payplug, Tap Payments, Omise, PayTabs, Paymob and Xendit
- CAPTCHA add-ons: Cloudflare Turnstile, hCaptcha, ALTCHA, Question CAPTCHA and Friendly Captcha
- Numbers & Calculations, Typed Signature, Address & Postal, Booking and Visitor Country
- SMS notifications (through the WP SMS plugin) and Telegram notifications
- Google Sheets: new entries become rows of your spreadsheet, with no Zapier or other connector
- Human Shield: invisible bot protection with signed tokens and rate limits, which keeps bots from using up your email and SMS quota
- Auto-Populate: fill fields from your CSV dataset or an external API
- Offline forms, and Jalali and Hijri date pickers
- Shield Security silentCAPTCHA integration
- Easy Form Builder Data Tools, a free separate plugin: export and import forms, import from Contact Form 7 and other form plugins, and backups

== Premium Features Included Free ==

Entries in your own database with the entries dashboard, email notifications with custom templates, file uploads, confirmation codes, multi-step forms, survey fields, CSV export and the weekly email deliverability test are free. Free Plus, also free of charge, adds conditional logic, the Stripe and PayPal add-ons, advanced fields and PDF downloads; its only difference is a small "Powered by Easy Form Builder" credit on the page that shows the form.

[Easy Form Builder is available in multiple versions](https://whitestudio.team/document/easy-form-builder-free-plus-activation-guide/).

== Frequently Asked Questions ==

= Why is my WordPress contact form not sending emails? =
In most cases the form works and the email is lost after WordPress hands it over: the host's mail server blocks or limits PHP mail, no SMTP service is set up, or the domain has no SPF, DKIM and DMARC records, so receiving mailboxes reject the message or file it as spam. In Easy Form Builder, open Panel > Settings > Email Settings and click "Check Email Server". The result tells you whether the test email arrived and what to fix next.
[Why form emails go to spam: hosting, not the plugin](https://whitestudio.team/document/why-form-emails-go-to-spam-hosting-not-plugin/)

= Why do my WordPress form emails go to spam? =
Receiving mailboxes trust a message when it is sent through an authenticated service and the domain publishes SPF, DKIM and DMARC records. A shared hosting server sending as your domain without these records looks like spoofing. The email delivery check shows your deliverability score, and the emailed report lists which of SPF, DKIM and DMARC are missing.

= How do I test whether my WordPress form emails are delivered? =
Click "Check Email Server" in Easy Form Builder's Email Settings. The plugin sends a real test message, waits until it arrives or the test expires, and shows a score out of 100 with one of four results: "Your email server is healthy", "Delivered, but likely to be filtered as spam", "Delivered, but deliverability is weak", or "No email arrived". A full report follows by email.

= Does Easy Form Builder guarantee that every email arrives? =
No plugin can. Delivery depends on your hosting, your sending service and your domain's DNS records. Easy Form Builder tests delivery, monitors sent and failed emails, logs errors, and tells you what to change. Every submission is also stored in your WordPress database, so no entry is lost when an email is.

= Can visitors check the status of their form submission? =
Yes. Each submission gets a confirmation code. Place the confirmation code finder on a page with the `[Easy_Form_Builder_confirmation_code_finder]` shortcode; the visitor enters the code to see the submission and your replies, and can reply from the same page.

= Does the email delivery check send data to an external service? =
Yes, to the WhiteStudio email testing service at whitestudio.team, which receives the test message and scores it. A check sends your site address, the sender and WordPress admin email addresses, the Easy Form Builder, WordPress and PHP versions, the site language and the plan type. The full report is emailed to the admin address. Checks run when you click "Check Email Server", once after activation if you skip the first-run check, after a plugin update, and once a week for the weekly report. Form submissions are never sent to this service.

= Is there a money-back guarantee on paid plans? =
Yes. Paid plans come with a 14-day money-back guarantee. The Free and Free Plus versions cost nothing.

= What is Easy Form Builder used for? =
It is a WordPress form plugin used to create contact forms, survey forms, payment forms, subscription forms, and login or registration forms using a drag-and-drop form builder, with a built-in check that tests whether the form emails arrive.

= Is Easy Form Builder WCAG (ADA) compliant? =
Form Builder has tried to add necessary standards to the forms, making them accessible to individuals with disabilities during form display.

 = Is my form data sent to external services? =
No. All form submissions and messages are stored locally on your WordPress website. Easy Form Builder does not send form data to external servers by default. The services the plugin can contact, and when, are listed under External services.

= Can I move my forms from Contact Form 7? =

Yes, with Easy Form Builder Data Tools, a free separate plugin (the forms panel offers to install it). Choose the forms and each one becomes a new Easy Form Builder form with its fields, choices, notification addresses and messages. A report lists anything that could not be carried over (for example quiz questions or hidden fields) and what to do instead. Your Contact Form 7 forms stay as they are. Data Tools also exports and imports Easy Form Builder forms and makes backups.

= Is coding knowledge required to build forms? =
No. All forms can be created visually without writing code.

= Does Easy Form Builder support email notifications? =
Yes. Email notifications can be sent automatically after form submission.
[How to set up form notification emails in Easy Form Builder](https://whitestudio.team/document/how-to-set-up-form-notification-emails-in-easy-form-builder/)

= Are custom email notification templates free? =
Yes. Easy Form Builder includes free custom email notification templates with a built-in visual editor. You can create and customize WordPress form email templates for admin notifications, user confirmations, support requests, surveys, registrations, and payment forms without coding or editing HTML manually.

= Does Easy Form Builder include an email log and delivery status check? =
Yes. Easy Form Builder includes a free email delivery status check and email activity log to help you confirm that WordPress form notification emails are being sent successfully. The email test sends a real test message, checks delivery status, gives a clear score and grade, and emails a complete report to the site admin with delivery details, spam score, SPF/DKIM/DMARC checks, and recommendations when improvements are needed. The Easy Form Builder dashboard widget also shows sent emails, failed emails, form submissions, page views for pages containing forms, and an Email Error Log for reviewing email sending errors.

= What is a confirmation code in Easy Form Builder? =
A confirmation code is a unique tracking ID generated for each form submission.
[How to activate a Confirmation Code in Easy Form Builder](https://whitestudio.team/document/how-to-activate-confirmation-code-in-easy-form-builder/)

= Can I manage and reply to form submissions from the dashboard? =
Yes. The plugin includes a message management dashboard with reply and file upload support.

= Can I download form responses as PDF or CSV? =
Yes. Form entries and responses can be downloaded in PDF and CSV formats.

= Does the form plugin support file uploads? =
Yes. Users can upload files through forms, and administrators can attach files in replies.

= Can I create payment forms with Stripe? =
Yes, with the Stripe add-on (Free Plus and Pro). Install it from Easy Form Builder > Add-ons; it adds the Stripe payment field to the builder and its own settings page for your keys.
[How to Create a payment form to collect online payments in Easy Form Builder](https://whitestudio.team/document/how-to-create-a-payment-form-in-easy-form-builder/)

= Does Easy Form Builder support PayPal payments? =
Yes. You can add and set up the PayPal payment field to accept online payments through your WordPress forms. The PayPal add-on supports one-time payments as well as recurring billing options including daily, weekly, monthly, and yearly subscriptions. Payment entries are managed alongside other form submissions in the Form Entry & Message Management Dashboard.

= How do I go back to version 4.3.1? =
Version 4.3.2 moves forms with the older Stripe, PayPal and Persia Pay fields to the add-ons' new payment fields, which 4.3.1 cannot show. Before you install 4.3.1, open Easy Form Builder > Payments > Moved forms and press "Move every form back". Edits made since the move are kept. Then install 4.3.1. Entries and payments stay as they are.

= Does Easy Form Builder support survey forms? =
Yes. The form builder includes survey and poll fields such as rating stars and NPS.

= Does Easy Form Builder include ready-made form templates? =
Yes. The plugin comes with pre-built templates for contact forms, reservation forms, job applications, event registrations, booking forms, quote requests, order forms, and more.


= Does Easy Form Builder support conditional logic? =
Yes. Easy Form Builder includes a visual conditional logic builder. You can show or hide fields and steps, make fields required or optional dynamically, set or clear values, jump to a specific step (skip logic), and send conditional email notifications - all without writing code. Conditional rules are also enforced on the server, so hidden fields are validated and sanitized correctly.

= Is conditional logic free? =
Yes. Conditional logic is available at no cost in the Free Plus version, which includes up to 3 logic rules per form, up to 2 conditions per rule, and up to 2 conditional email notification rules. The Pro version removes these limits and adds nested AND/OR groups, calculations, conditional redirects and thank-you messages, conditional webhooks, and the logic Inspector.

= What does the Free version include? =
The Free version provides the drag-and-drop builder with 20 form fields (including terms and conditions, country list, star rating and heading), multi-step forms, file uploads, email notifications with the visual template editor, the email delivery check, the weekly email health report and Email Error Log, confirmation codes with a public lookup page, entry management in your WordPress database, and CSV export.

This version is suitable for personal websites, blogs, and small business sites.

= What does the Free Plus version include? =
The Free Plus version extends the Free version by enabling advanced form fields and features available in the form builder. It also unlocks conditional logic at no cost - up to 3 logic rules per form, up to 2 conditions per rule, and up to 2 conditional email notification rules - plus payment forms with the Stripe, PayPal and other payment add-ons. CSV export and the weekly email deliverability report are included in every version.

This version is suitable for users who need advanced form layouts, smart conditional forms, and surveys without add-on-based extensions. A small "Powered by Easy Form Builder" credit is displayed on the form output.

= What does the Pro version include? =
The Pro version includes all Free Plus features and adds support for official add-ons and integrations. For conditional logic, Pro removes all rule limits and adds nested AND/OR groups, calculations, rule priority, conditional thank-you messages and redirects, conditional webhooks, rule export/import, and the logic Inspector (debugger).

This version is suitable for professional websites, service platforms, and projects that require extended workflows such as SMS notifications, Persian payment gateways, conditional workflows, and advanced integrations.

= Can I show or hide form fields based on a user's answer? =
Yes. Conditional fields are the core of the conditional logic builder: choose a condition (for example, "Plan is Enterprise") and an action (for example, "show the Budget field"), and the form updates in real time while the visitor fills it in.

= Can I send form notification emails to different recipients based on the answers? =
Yes. Conditional email notifications let you route each submission to the right person or team - for example, sales versus support - based on what the visitor selected in the form.

= Does conditional logic work with multi-step forms? =
Yes. You can show, hide, or skip entire steps and jump directly to a specific step (conditional branching), with correct Back/Next behavior and validation for hidden or skipped steps.

= Can Easy Form Builder auto-populate form fields? =
Yes. The Auto-Populate (Autofill) add-on can fill form fields automatically instead of asking visitors to type information you already have. Fields can be dynamically populated from your own datasets (CSV) with Auto-Populate Dataset, or from an external API with Auto-Populate Integrations. Both are official add-ons available in the Pro version.

= Can I populate form fields from a CSV file or my own dataset? =
Yes. With Auto-Populate Dataset, you upload a CSV file (UTF-8 with column headers in the first row) and connect it to a form. Form elements are mapped to dataset fields as search conditions, and the matching dataset columns automatically populate the target fields. Multiple fields can auto-populate from the same dataset, dataset values can be edited inline, and changes take effect immediately for new submissions.

= Can I auto-fill form fields from an external API? =
Yes. Auto-Populate Integrations connects a form to an external API endpoint and fills fields with real-time data. It supports API Key, Bearer Token, and Basic Auth authentication, lets you map API response fields to your form fields, includes a built-in test tool to verify the connection, and offers caching and timeout settings so forms keep loading fast.

= Does Easy Form Builder support recurring payments? =
Yes. The payment fields support one-time, daily, weekly, monthly, and yearly billing options for subscription and recurring payment forms. You can create payment forms using Stripe or PayPal to accept online payments directly through your WordPress forms. Both payment gateways are available as add-ons and can be configured from the Easy Form Builder settings.
[How to Create a payment form to collect online payments in Easy Form Builder](https://whitestudio.team/document/how-to-create-a-payment-form-in-easy-form-builder/)

= Can I send WordPress form submissions to Google Sheets? =
Yes. Easy Form Builder includes a Google Sheets integration that syncs form entries to a spreadsheet automatically - no Zapier or third-party connector required. You connect your site once with a Google service account, bind each form to a sheet tab with a simple wizard, and new submissions appear as rows, with the header row created automatically on the first submission. A built-in Google Sheet log shows every sync attempt.

= How can I stop WordPress form spam without using CAPTCHA? =
Use the Security & Spam Protection add-on in Easy Form Builder. It works invisibly - no puzzles or checkboxes - by scoring real browser behavior, a hidden honeypot field, signed single-use security tokens, and per-IP rate limits. Suspicious requests are logged, quarantined, or blocked depending on the mode you choose (Monitor only, Soft block, or Strict).

= Does the spam protection send visitor data to an external anti-spam service? =
No. All scoring, tokens, rate limits, and security logs are processed and stored on your own WordPress site. The logs keep hashed identifiers instead of raw IP addresses, and log retention is configurable (30 days by default).

= Can spam protection stop bots from wasting my email and SMS quota? =
Yes. Low-confidence submissions can be saved without triggering email, SMS, Telegram, webhook, or Google Sheets actions. Each channel also has a daily limit and a per-recipient cap, so bot traffic cannot burn through paid SMS credit or flood your inbox - while the entries stay available for review.

= Do the country, state, and city fields load data from an external source? =
No. Since 4.3.2 the country, state/province, and city lists come with the plugin and are served from your own site. They are a pinned copy of this public dataset (MIT license):
https://github.com/hassantafreshi/Json-List-of-countries-states-and-cities-in-the-world

Only a development copy of the plugin built without these files (for example a copy taken straight from GitHub) loads them from a CDN instead; see External services.

If you notice any missing entries, incorrect names, or data issues related to countries, states, or cities, please report the issue by creating a ticket in the GitHub repository above.

= Where can I find documentation and support? =
For full setup instructions and guides, visit [ Easy Form Builder Documentation](https://whitestudio.team/documents)

= What are the different confirmation code styles and how do I customize confirmation code (or tracking code) in my WordPress form submissions? =
Easy Form Builder WordPress plugin includes seven confirmation code (or tracking code) styles with locale-aware character support for submitted forms. Each tracking ID style can use characters from 55+ languages including Chinese, Japanese, Korean, Russian, Hebrew, Hindi, Persian, Arabic, Bengali, Gujarati, Punjabi, Tamil, Telugu, Kannada, Malayalam, Greek, Thai, Khmer, Lao, Myanmar, Georgian, Armenian, and more.

When users submit forms through the Easy Form Builder WordPress plugin, they receive a unique tracking code or confirmation code based on your chosen style. The seven available confirmation code styles for form submissions are:
- Date + Random Number
- Date + National Language Letters & Random Number
- Date + National Language Letters Only
- Date + English Characters
- Date + National Random Numbers
- Unique Number (date-based)
- National Language Letters & Random Number

In the Easy Form Builder plugin settings, you can choose your preferred confirmation code style from the form submission tracking options. The plugin automatically selects characters based on your website's language/locale, making it ideal for multilingual and RTL (right-to-left) language WordPress websites. This feature improves code readability and user experience when users submit forms, displaying confirmation codes and tracking IDs in the visitor's native language and script.

= My site is behind Cloudflare, a CDN or a reverse proxy. Why do all visitors show the same IP address? =
Cloudflare works without any setup. A proxy on the same server or private network (Docker, nginx in front of Apache, a load balancer) is recognized by itself when it writes the visitor's address into the X-Forwarded-For or X-Real-IP header; if the plugin cannot confirm it, its screens show a notice with the proxy's address and a "Tell visitors apart" button. If the button says the server does not pass the address on, ask your host to add it (for nginx: `proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;`).

For any other proxy or CDN the plugin's screens show a notice with its address. Tell the plugin which addresses are yours, in one of these ways:
- Human Shield add-on: turn on "trusted proxy headers" and list the proxy addresses.
- wp-config.php: `define( 'EFB_TRUSTED_PROXIES', array( '127.0.0.1', '203.0.113.0/24' ) );`
- Code: the `efb_trusted_proxies` filter.

List only servers that add the visitor's address themselves. Until a proxy is known, the limits on wrong confirmation codes and passwords count everyone behind it together.

= What happens to my forms and entries if I delete the plugin? =
They are kept. Deactivating or deleting Easy Form Builder leaves your forms, entries and uploaded files in place, so they are all back if you install it again. WordPress asks "Are you sure you want to delete Easy Form Builder and its data?" for every plugin; with the default setting Easy Form Builder still keeps them. To remove everything when the plugin is deleted, turn on Settings > Privacy > "Delete all data when the plugin is deleted" before you delete it. The plugin's row on the Plugins screen and the deactivation dialog say which of the two will happen.

== External services ==

Entries stay in your WordPress database and are never sent to WhiteStudio or another company. The plugin contacts the services below only for the feature named. Form answers are not sent unless stated.

**Google reCAPTCHA** (www.google.com, www.gstatic.com, or www.recaptcha.net if chosen in Settings > Captchas): only where you turn reCAPTCHA on. The visitor's browser loads Google's script, which sends Google data about the visit; on submit your site sends Google your secret key and the visitor's token to verify it (no answers, no IP address). [Terms](https://policies.google.com/terms), [Privacy](https://policies.google.com/privacy).

**Google Fonts** (fonts.googleapis.com, fonts.gstatic.com) and **jsDelivr** (cdn.jsdelivr.net): administrators only. The admin screens load the Roboto font, and Settings > Response box loads the fonts you preview. Visitors' pages never load Google Fonts: the plugin includes the fonts. [Google Privacy](https://policies.google.com/privacy), [jsDelivr Privacy](https://www.jsdelivr.com/terms/privacy-policy).

**Your own font address**: a font stylesheet address you enter in Settings > Response box is loaded by your visitors' browsers from that address.

**Development copies only** (cdn.jsdelivr.net, cdn.easyformbuilder.ir): the WordPress.org release includes the country, state and city lists and Chart.js. A copy built without them (for example straight from GitHub) loads them in the visitor's browser from jsDelivr, or from WhiteStudio's mirror cdn.easyformbuilder.ir on Persian sites. No form data is sent. Persian (fa_IR) sites also check once an hour whether that mirror answers.

**WhiteStudio add-on server** (whitestudio.team; easyformbuilder.ir for Persian sites): when you install or update an add-on, or the plugin reinstalls your add-ons after an update. Sends the add-on's name, your site's domain and the WordPress and plugin versions.

**WhiteStudio license server** (whitestudio.team): when you enter a Pro activation code, and from time to time to check it. Sends the code, your site's domain, the admin e-mail address, the plugin, WordPress and PHP versions, the site language and the active plugins. Persian sites check the code locally and send nothing.

**WhiteStudio e-mail test service** (whitestudio.team, www.whitestudio.team as fallback): tests whether form e-mails arrive; see the FAQ "Does the email delivery check send data to an external service?". Never receives form submissions.

**Language packs** (whitestudio.team, api.wordpress.org, downloads.wordpress.org): when a language the plugin does not include is used (it includes English, Persian, Arabic and German), it downloads that translation. Sends the plugin's name and version and the language codes. Only translation files are downloaded, never code (the .l10n.php file is generated on your site from the downloaded .mo). For a language it installs itself, it removes WordPress.org's translation update offer for this plugin, so the two packs do not replace each other; plugin updates are never touched.

**Feedback and review reward** (whitestudio.team): only when you press Send in the optional deactivation survey (reason, message, e-mail if typed, plugin, WordPress and PHP versions) or ask for the review reward (WordPress.org user name, e-mail, site domain and language, plugin version).

WhiteStudio's terms and privacy policy: [whitestudio.team/privacy-policy-terms](https://whitestudio.team/privacy-policy-terms/). WordPress.org: [Privacy](https://wordpress.org/about/privacy/).

**Akismet** (rest.akismet.com, over HTTPS only, with the Akismet plugin's key when it is active): answers are checked for spam; the visitor's IP address only as your privacy setting allows. [Terms](https://akismet.com/tos/), [Privacy](https://automattic.com/privacy/).

**Webhooks you add**: a webhook rule of the Conditional Logic add-on sends the entry's answers to the address you enter.

**OpenStreetMap Nominatim** (nominatim.openstreetmap.org, or a Nominatim-compatible address the site sets): only with the Address & Postal add-on, in address groups where you turn on "Add an address search button" or "Add a "Use my location" button", and only when the visitor uses them. Search sends the text the visitor typed; "Use my location" sends the visitor's position (rounded to about 11 m) after they click the button and their browser allows it. By default the request goes through your site (the visitor's IP address is not passed on; answers are kept for a week); you can choose the visitor's browser instead. [Usage policy](https://operations.osmfoundation.org/policies/nominatim/), [Privacy](https://osmfoundation.org/wiki/Privacy_Policy), [Terms](https://osmfoundation.org/wiki/Terms_of_Use).

**Add-ons** connect only to their own service, after you set them up: payment gateways (Stripe, PayPal, ZarinPal, Mollie, Payplug, Tap Payments, Omise, PayTabs, Paymob, Xendit), Google Sheets, Telegram, SMS through WP SMS, CAPTCHA providers (Cloudflare Turnstile, hCaptcha, Friendly Captcha), OpenStreetMap for address search (Address & Postal) and the IP location service you choose (Visitor Country).

== Installation ==

**Bootstrap Notice:**
If your theme uses Bootstrap, go to "Easy Form Builder" → "Settings" and enable the Bootstrap option.

1. Download [*Easy Form Builder*](https://downloads.wordpress.org/plugin/easy-form-builder.zip)
2. Navigate to Dashboard → "Plugins" → "Add New" → "Upload Plugin" → select *Easy Form Builder* zip file then "Activate".
3. In the menu bar, navigate to "Easy Form Builder" → "Settings" → "Add Google reCAPTCHA keys"
4. For local testing environments, you may use the key and secret below. For online websites, [click here to obtain the API keys for reCAPTCHA v2](https://www.google.com/recaptcha).


= Development Google reCAPTCHA keys for localhost =

**Site key:** `6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI`
**Secret key:** `6LeIxAcTAAAAAGG-vFI1TnRWxMZNFuojJ4WifJWe`

[youtube https://www.youtube.com/watch?v=JI7RojBgU_o]


== Documentation & Support ==

For setup guides, tutorials, and feature walkthroughs, visit the official documentation:
[Easy Form Builder Documentation](https://whitestudio.team/documents)

For more information, visit the official website:
[WhiteStudio - Easy Form Builder](https://whitestudio.team)

== Screenshots ==

1. Form Builder
2. Create a form
3. Preview a form
4. Panel of Easy Form Builder
5. List of responses
6. Setting of Easy Form Builder
7. Display poll chart
8. Form submitted and Confirmation Code (tracking code)
9. Create a contact us form
10. Translate Easy Form Builder into your language
11. Email template Editor of Easy Form Builder
12. Order payment forms
13. Configuration Response box of Easy Form Builder
14. Email Setting of Easy Form Builder
15. SMS configuration of Easy Form Builder
16. Confirmation Code Search Field
17. WordPress Support Ticket Conversation and Reply Form
18. Easy Form Builder Dashboard Widget with email delivery status, form page views, completed submissions, sent and failed email counts, and Email Error Log
19. Test WordPress form notification emails for free with Easy Form Builder.
20. Customize the response form viewer to match your brand


== Upgrade Notice ==

= 4.3.2 =

Back up first. Requires WordPress 6.3+. Payment gateways (Stripe, PayPal, Persia Pay) are now add-ons: update them right after this release. The database update runs automatically.

= 4.3.1.1 =

Security update, recommended for every site. The limit on confirmation code lookups could be avoided with forged Client-IP / X-Forwarded-For headers. If your site is behind a reverse proxy, load balancer or CDN such as Cloudflare, read the FAQ entry about visitor IP addresses after updating.

= 4.3.1 =

Recommended update. Turns form emails on if they were off (you now receive each submission by email), verifies Stripe payments on the server and keeps form pages out of page caches. Purge your page cache and CDN after updating. Requires WordPress 5.7+ and PHP 7.4+.

= 4.3.0 =

Mandatory update. Improves form builder security and sets up the i18n translation and localization infrastructure. Back up your site before updating.

= 4.2.0 =

Recommended update. Adds an onboarding wizard, weekly email delivery reports and an Email Error Log, and updates the database. Back up your site first, then check email delivery, payment notifications and file uploads.

= 4.0.0 =

Major update: new form engine, Gutenberg block, page builder widgets and email template builder; database v1.1. Back up your site first. Not compatible with v3.x add-ons.

== Changelog ==

= Unreleased =

* Fixed: On phones the signature field could not be signed when a speed plugin delays JavaScript (also in 4.3.1.1): a finger scrolled the page instead of drawing. The pad starts whenever its script loads, holds the finger on the pad only, and no longer changes the page's scrolling style; a Drawing Board waits for its add-on's script.
* Fixed: Easy Form Builder excluded from "Delay JavaScript" while jQuery or inline scripts are still delayed (also in 4.3.1.1): the form no longer turns into "jQuery is not loaded" when the visitor waits more than 10 seconds before the first tap, and a form whose data comes late can be sent.
* Fixed: In the same setup a first stroke on a signature pad on a phone scrolled the page and drew nothing; and with scripts loaded async (Hummingbird Asset Optimization) the form could stay on its loading screen (also in 4.3.1.1).
* Security: The limit on confirmation code lookups could be avoided by sending a new Client-IP header, or an unreadable X-Forwarded-For with a new X-Real-IP, with each request when the site sits behind its own proxy. Client-IP is no longer read, X-Forwarded-For is read from the right as the proxy appends it, and every per-visitor limit (confirmation code lookups, requests per minute, drafts, uploads, payments, verification codes, password recovery, replies and password-locked forms) counts an IPv6 visitor per /64. With the IP setting "Do not store", a password-locked form no longer locks every visitor after one visitor's failed tries. If your proxy passes the visitor's X-Forwarded-For on without appending to it, set it to append or overwrite the header (nginx: $proxy_add_x_forwarded_for). A proxy outside your own network can be declared with the EFB_TRUSTED_PROXIES constant or in Human Shield's "Trusted proxy IPs".
* Hardening: Behind a proxy on the same server or private network, a visitor's address is now read only from a proxy the plugin has confirmed or you have declared. Most sites need nothing: the plugin checks it by itself, and shows a notice with one button when it cannot. See the FAQ about reverse proxies.
* Hardening: New confirmation codes are longer and made with a secure random generator, in the style you chose; codes sent before keep working. The limit on wrong codes now covers replies too, and a visitor's page receives only the text, date and writer of each reply.
* Fixed: Pressing Next or Send while a verification code is being checked now says "Please wait, we are checking your code…" at the field instead of doing nothing.
* Fixed: A value already used (a unique field) on a multi-step form now takes the visitor back to that field with the message under it, keeping everything they typed, instead of an error page.
* Fixed: Saving Settings while the licence server cannot be reached now saves your other settings, keeps your activation code and plan, and tells you the licence could not be checked.
* Fixed: A settings row that says Pro but holds no activation code no longer turns every Pro and Free Plus field into "unavailable" for visitors; the site uses Free Plus until a code is entered.
* Fixed: The later verification-code messages (security check first, verified with your account) now reach translated sites.
* Fixed: After an update, the Stripe, PayPal and ZarinPal secret keys kept in the plugin's settings are encrypted too once their older payment forms have been moved (they stayed in plain text when the move finished after the keys were encrypted).
* Fixed: The Stripe, PayPal and ZarinPal secret keys kept in the plugin's settings are encrypted only after the payment add-on has moved them to its own settings, so an older payment form never ends up with an unusable key.
* Fixed: Copying fields in bulk or adding them from My fields gives each copy of a name or address its own group, and calculations and logic rules point to the copies.
* Fixed: Bulk delete keeps the fixed fields of a login or sign-up form, as the canvas does, and says so.
* Fixed: Bulk "Required" works on Persian and Hijri date fields; bulk width in the Mobile view sets the width on phones.
* Fixed: A floating label no longer covers the error message, help text above the box, or a prefix or suffix; with the label hidden on phones the placeholder shows.
* Fixed: The accessibility check judges button text on its button and the step background as it is drawn, and its one-click fix changes only the colour it reported.
* Fixed: A new step picture starts with a 55% overlay that passes the contrast check; trying "Picture" no longer changes the text colour, and a picture the site would not keep is refused with the reason.
* Changed: With the OceanWP theme, Next, Previous and Send stay link buttons until you change Theme compatibility; a notice explains why.
* My Fields 1.0.1: payment fields of every gateway are left out, names with "<" are kept as typed, and a save the database did not keep is reported.
* Fixed: Admin screens no longer show &#039; or &amp; instead of an apostrophe or an ampersand (Verification settings, versions kept, the upgrade dialog, the dashboard widget, the e-mail template builder, the Sandbox item in the admin bar, the Google Sheets settings page).
* Fixed: The builder's setting panels, Undo / Redo tips, High contrast, Theme compatibility, the Colors & Fonts dialog, the Verification test message and the Google Sheets notices no longer show &#039; or &amp;; in Persian, wp_sms_send() reads left to right.
* Fixed: The confirm dialog, Ranking results, the step background panel, the field rules' error-message boxes and counter, Partial answers, the Localization list and several notices and tooltips no longer show &#039; or &amp;.
* Fixed: The builder preview's inline errors, server messages (Ranking results, stock pools, Reset the counters, Privacy), the entries CSV, the content preview, the Print item, the payment field's See options button, the plan downgrade dialog and the Auto-Populate add-on's sign-in help no longer show &#039;, &amp; or &quot;.
* Fixed: Error messages in the Entries screen (export, notes, resend, edit and upload), the builder's Versions dialog and shortcut setting, and the Auto-Populate add-on's form list no longer show &#039; or &amp;.
* Fixed: The deactivation feedback dialog and the review request dialog no longer show &#039; or &amp; in translated texts and error messages.
* Fixed: Going back to an older version and then updating again no longer turns Pro off; the plugin screens warn before an older version is installed, with a "Prepare to go back" button.
* Fixed: The Telegram bot token, the Google Sheets private key, payment secret keys and settings from older versions are now stored encrypted too.
* Fixed: With WP SMS chosen and no admin phone number set, sending a form no longer fails; the plugin screens say the phone number is missing.
* Fixed: The older Persian and Hijri date pickers work together on one page.
* Fixed: A timed form no longer refuses the answers when its start cookie is missing.
* Fixed: "Same as" another address no longer blocks sending when conditional logic hides the target address.
* Fixed: The e-mail typo hint no longer suggests changing correct addresses such as yahoo.co.in or mail.de.
* Fixed: Deleting a form or an entry gives back exactly the shared stock places its entries took.
* Fixed: A PDF from the site's own media library is shown when the media files are on another host (CDN).
* Fixed: A saved draft brings back fill-in-the-blanks answers; the banner names any answer the visitor has to fill in again.
* Fixed: The entries viewer shows fill-in-the-blanks answers in the right blanks.
* Fixed: A payer coming back to a locked form sees the payment result after unlocking it.
* Fixed: A solved CAPTCHA is kept when a code request fails for another reason; a reused check no longer expires early.
* Fixed: Unique answers with "ignore letter forms" also find older Arabic and Persian answers right after the setting is changed.
* Fixed: An unreadable activation code keeps Pro for 30 days only, with a notice of the days left.
* Fixed: A signature's Clear button always has a label.
* Fixed: A password, age or access-list lock now also applies when the page is opened from a payment return link.
* Fixed: Kiosk mode: when the form starts again for the next person, the age question and the time limit start afresh too.
* Fixed: A timed form keeps its deadline on the server; an answer sent without a recorded start asks the visitor to reload the page.
* Fixed: A redirect delay shorter than 10 seconds no longer shortens the 10 seconds given to visitors who ask for less motion.
* Fixed: "Duplicate" of a password-locked form keeps its password.
* Fixed: Weekly hours no longer announce a next opening after the form's final closing date.
* Fixed: Values locked by an access list cannot be left out of an answer to change them.
* Fixed: Sealed guest drafts are found by WordPress' personal data export and erase tools.
* Fixed: After the site's security keys change, stored keys and the activation code are kept (never wiped) and the Pro plan stays; the Dashboard explains what to re-enter.
* Fixed: A read-only field no longer keeps a value a logic rule stopped writing, so the answer is accepted.
* Fixed: A read-only price inside a section a rule hides is not charged.
* Improved: Settings › Localization can restore the phrases saved before the update moved them.
* Fixed: AutoPilot: adding the first field to a brand-new form through the builder API gives the form its first step, so the field shows on the published form.
* Fixed: Right-to-left screens and forms no longer force every part of the plugin right to left, so parts meant to read left to right (codes, keys, masked numbers) do so without special rules.
* Security: CAPTCHA secret keys, the activation code and the e-mail link key are stored encrypted in the database, and admin pages no longer receive them.
* Fixed: On Persian sites the Pro price reads "۱٫۴ میلیون تومان" when the price from the server is not available.
* New: Smart tags such as {field:id}, {entry:track} and {site:name} work in the global e-mail template (Settings › Email template), filled in for each entry like the form's own e-mail.
* New: E-mail smart tags {access_id} and {access_name}: who opened a form through an Access List (never a password), in the form's e-mails and the global e-mail template.
* Changed: Settings › Localization saves only the phrases you change, so the others follow plugin updates and your site's language. The list marks changed phrases, shows each one's default, and has a search box, "Show changed only", "Reset this phrase" and "Reset all".
* Fixed: Sites that saved the Localization list before keep only the phrases they really changed: reworded and newly translated phrases now show after an update.
* Changed: Conditional Logic: a hidden field offers the conditions that suit its value (number, date or text), is marked "(hidden)" in the field list and is no longer offered as the target of an action. Update the Conditional Logic add-on.
* Fixed: A price field that is read-only (its "disabled" setting) and computed by a Conditional Logic rule is now charged. Update the Conditional Logic add-on.
* New: Discount codes for payment forms (Pro): percent or fixed amounts per currency, a minimum total, use limits and dates, managed under Payments › Discount codes. The visitor applies a code in the payment field and the server checks it again.
* New: Tax and fees on payment forms: a tax rate added to the price or included in it, and a fixed or percent fee, each with its own label, shown in the summary, the entry and the payment details.
* New: Payment receipts: the payer can get an e-mail receipt with the amount, discount, tax and fee once the payment succeeds.
* New: Several payment gateways on one form (Pro): the visitor chooses how to pay; the server accepts only a gateway that can take that form's payment.
* New: Download the Payments list as a CSV file, with the same filters as the screen.
* New: Stripe, PayPal, Mollie, Xendit and Paymob show the visitor each item, the tax and the fee on their payment page where their API allows it. Update these add-ons.
* Fixed: A paySelect answer keeps the price of the chosen option in the entry, the e-mail and the CSV, as a radio-button answer does.
* Fixed: Older Stripe, PayPal and Persia Pay payment forms charge a priced choice even when the browser leaves its price out. Update these add-ons.
* New: Recurring payments (Pro): charge every day, week, month or year, with a number of payments, a free trial and a setup fee. The visitor sees what is paid today and what each renewal costs; renewals, failed renewals and cancellations are listed in Payments, and the owner or the payer can cancel.
* New: Stripe, PayPal and Mollie take recurring payments through their own subscriptions. Update these add-ons.
* New: A payment form locked with an Access List keeps the visitor's access ID in the entry saved before the payment.
* Changed: Older Stripe and PayPal subscription forms move to the new payment fields once the add-on is updated and the site has Pro. Subscriptions they already started keep running and stay on the add-on's Older payments screen.
* Fixed: A percent discount, a tax or a fee is rounded to whole units where the gateway takes no smaller amount (PayPal in HUF and TWD, Xendit in IDR), so the payment is no longer refused. Update these add-ons.
* Fixed: A subscription with a set number of payments now always stops after the last one: Stripe ends it on its own on the right date, and the count no longer stops working after more than 24 payments or after the payer undoes a cancellation. Update the Stripe add-on.
* Changed: A gateway that cannot end a subscription by itself after a set number of payments no longer offers "Number of payments" (the builder says why); such a subscription runs until it is canceled.
* Fixed: Stripe charges Icelandic króna (ISK) and Ugandan shilling (UGX) amounts correctly (they were 100 times too low) and Malagasy ariary (MGA) in whole ariary (it was 100 times too high). Update the Stripe add-on.
* Fixed: PayPal: after a free trial, the first real charge is listed as a payment of the subscription and counted. Update the PayPal add-on.
* Fixed: PayPal: a recurring form whose renewal would have a fraction PayPal cannot take (HUF, TWD) is refused before anything is stored, also with a free trial. Update the PayPal add-on.
* Fixed: Mollie: a recurring form offers the visitor only the payment methods that can start a subscription. Update the Mollie add-on.
* Fixed: When the payment provider cannot be reached right after the first payment, starting the subscription is tried again (after 5 minutes, then up to 2 days); the Payments screen shows it, and only if every try fails are you and the payer told.
* Fixed: A discount code used on a subscription's first payment is counted as used, and a checkout that was not finished gives the code back.
* Fixed: The daily subscription check no longer misses open subscriptions on sites with many ended ones.
* Fixed: Payment forms of 4.3.2 and older that kept a repeat setting from an older payment field keep charging once, as before. The Payments screen lists them with a one-click "Make it a subscription"; the original form is kept in a backup.
* Changed: Before going back to 4.3.2 or older, Easy Form Builder now warns about subscription forms, which would charge their payers only once there, and offers to move the moved forms back first.
* Fixed: A discount code that payments already used or still wait for can no longer be renamed, nor deleted while payments wait, and a code limited to one use per e-mail cannot be used twice by two payments sent at once.
* Fixed: The Payments list's CSV link keeps a search with "+", "&" or "#" in it.
* New: Form access: a form password or access code, a minimum age, opening hours, a time limit to fill the form, a landing page and a timed redirect after sending, different end messages by answer, and a kiosk mode that resets the form. Saved drafts are encrypted.
* New: Access List add-on (Pro): let only the people on your list open a form, checked against a list you upload, a Google Sheet, your own web address, or a one-time code by e-mail or SMS (SMS through the WP SMS plugin).
* New: "Only once" values can compare exactly, ignoring case, or also ignoring Arabic and Persian letter forms (ي/ی, ك/ک). A repeated e-mail address now reads "This email address has already been used.", and you can change that text.
* New: E-mail fields suggest a fix for common typos ("Did you mean name@gmail.com?") with a one-click "Use this" button. It never blocks sending and is on for new e-mail fields.
* New: A custom HTML name attribute for text fields (for browser autofill and developers), checked to be safe and unique in the form.
* New: "Do not accept an empty form": a form setting that refuses a submission with nothing but empty answers or untouched default values, with your own message. The server checks it too.
* New: Suggestions while typing for text fields (a list the visitor can pick from or ignore).
* Fixed: A help text shown "while the field has focus" no longer moves the Send button away from a click.
* New: Choice groups: a line "## Group name" in "Add in bulk" (or the Group box of a choice) groups choices under a heading in drop-downs, multi-select lists, radio buttons and checkboxes. Shuffled choices stay in their group.
* New: Shared stock (Pro): one number of places shared by choices in several forms, for example the seats of one hall sold by two forms. The last place goes to exactly one visitor.
* New: Ranking results: the average rank and the points of each choice of a ranking question, as a table on the Responses screen with a CSV download, and in the public results of a survey.
* Changed: The ready-made list of Arab states is now called "Arab League member states" (the same 22 members).
* New: Verification codes: a form with any CAPTCHA (including a visible box, ALTCHA or the question CAPTCHA) asks for it before it sends a code by SMS or e-mail; the visitor solves it once for the code and the submit.
* New: Verification codes: the entry viewer and the CSV/Excel export show whether a mobile number or e-mail was verified, and when; e-mail tag {verified:field id}.
* New: Verification codes: an option per field to skip the code for signed-in users whose account e-mail (or the phone number saved in their profile) matches.
* New: Human Shield add-on: also guards the request for a verification code.
* New: Address & Postal add-on: a "Use my location" button fills an address group from the visitor's position (on a click, on secure pages only).
* New: Address & Postal add-on: "Same as" another address above (for example shipping same as billing), kept in step until unticked.
* New: E-mail smart tag {name:group} with the whole name in its format's order, or one part such as {name:group:first}.
* New: Saudi national address: an optional unit number and a 5-digit postcode format for new address groups.
* Fixed: Arabic names of Abu Dhabi, Dubai, Beni Suef and Matrouh in the province lists; saved answers keep what was typed.
* Changed: Address search and "Use my location" identify the plugin, not your site, to OpenStreetMap, as its usage policy asks.
* New: PDF viewer: show a PDF from your media library inside the form, with an "Open the PDF" button on phones and an optional download link. Free.
* New: Fill in the Blanks add-on (Free Plus): a sentence with small answer boxes, such as "The capital of France is [[capital]]". Each box is named for screen readers; the entry, the e-mail and the CSV show the answers in the sentence's order.
* New: Drawing Board add-on (Pro): turns a signature field into a drawing board with a pen, an eraser, six colours, three line widths and Undo. It works with a mouse, a pen or a finger, and the drawing is kept with the entry like a signature.
* Changed: A drawn signature or drawing can now be up to 1.5 MB; a larger one is refused with a message.
* New: Builder: select several fields at once (Shift-click, Ctrl/Cmd-click, Ctrl/Cmd+A for the step) and change the width, make them required, duplicate, move to another step or delete them in one go. Each action is one undo step; deleting warns when a Conditional Logic rule uses the fields.
* New: Builder: on a phone or tablet, "Select fields" lets you pick fields with a tap.
* New: Builder: a short note (up to 190 characters) can be saved with a version of the form and is shown in Versions.
* New: Builder: compact view shows every field as one line, for long forms.
* New: My fields (Pro add-on): save a group of fields, with their choices and rules, and add it to any form. Payment fields and secret keys are never saved.
* Changed: The Next, Previous and Send buttons of forms are now real buttons (better for keyboards and screen readers). They look and work the same. If a theme shows them differently, turn on Settings > General > Theme compatibility > "Use links for the Next, Previous and Send buttons (older themes)", or use the filter efb_legacy_link_buttons (value, form id).
* New: Builder: an Accessibility check lists problems in plain words (missing labels, low contrast, unclear link text and more), with "Go to field" and one-click fixes. It never blocks saving.
* New: A high contrast mode for the plugin's admin pages, per user (the half-circle button at the top).
* New: Labels "Inside the box" (floating labels) for one-line text boxes.
* New: Step backgrounds can be a picture from the Media Library, with a focus point, cover or fit, a colour overlay and a smaller picture on phones (Free Plus). The builder warns when the text would be hard to read and offers a one-click fix.

= 4.3.2 =

Requires WordPress 6.3 or later. The full list of changes, with the notes for developers, is in CHANGELOG.md in the plugin folder.

* New: Spam protection without a CAPTCHA (a hidden trap field and a minimum time to fill), Akismet and WordPress's disallowed words, and a Spam tab in the entries. Google reCAPTCHA v2, v2 invisible or v3 for the site or per form.
* New: Entries screen with tabs, search, stars, internal notes, history, trash with Undo, print, CSV export with the columns you choose, and per-form statistics. Edit an entry, resend its notification and export to Excel (Free Plus).
* New: Form limits and schedules, limits per user, IP address, browser or e-mail, private forms for chosen roles, "Save and continue later", custom CSS per form and popup forms.
* New: Field checks: unique values, word limits with a counter, patterns, allowed or blocked e-mail domains, read-only fields, prefix and suffix, password strength, "Confirm email", your own error messages, and one-time codes by e-mail or SMS.
* New fields and options: advanced date field (Gregorian, Persian, Hijri and more), several files per upload field with camera capture and private storage, hidden fields with smart tags and prefill from the page address, option values, bulk options, "Other", stock per option, ranking, repeater groups, review before submit, collapsible sections, rich text, and name and address fields in each country's format.
* New: Accessible forms: each error is written under its field and read by screen readers, an error summary, checks when a visitor leaves a field, browser autofill for every field and focus that follows the steps.
* New: In the form builder: Undo and Redo, form versions, field search and keyboard shortcuts; the field settings panel no longer covers the toolbar and its Save button.
* New: A Payments screen with every payment, its history and refunds, and new payment add-ons: Mollie, Payplug, Tap Payments, Omise, PayTabs, Paymob and Xendit.
* New: Privacy settings: store visitors' IP addresses anonymized or not at all, delete entries after a number of days, notification-only forms, and WordPress's personal data export and erase tools include entries.
* New: A form made by an assistant (AutoPilot) or an import can stay a draft, hidden from visitors, until you publish it.
* Changed: Stripe, PayPal and Persia Pay are add-ons now. Forms with their older payment fields move to the new fields automatically (subscription forms keep the older field). Update these add-ons right after this release.
* Changed: Numbers and calculations, typed signatures, postal-code formats and the map, booking editing, and the visitor's country are add-ons. Contact Form 7 import moved to the free Easy Form Builder Data Tools plugin.
* Changed: Fonts, the country, state and city lists and the poll and entry charts come from the plugin, not from Google Fonts, Google Charts or a CDN. See External services for what the plugin still contacts.
* Changed: {field_id} of a radio button or checkbox in an e-mail subject or redirect address now gives the option's label, not its ID ({field:id.value} gives its value).
* Fixed: Settings has one Save for every tab, refuses numbers out of range with the reason, and reaches its controls and help links with the keyboard; the builder and its dialogs work with the keyboard; a builder Save no longer overwrites a change saved elsewhere; the block editor speaks your language.
* Changed: One notice at a time on the plugin's screens; the others wait behind a "Notices" bell. Help buttons open each add-on's own guide. The admin screens meet WCAG 2.1 AA contrast.
* Changed: Add-on settings screens share the plugin's look. The Security & Spam Protection add-on is now named "Human Shield". Paymob asks the visitor for a name and mobile number when the form has none.
* New: "Delete all data when the plugin is deleted" in Settings › Privacy (off by default: deleting the plugin keeps your forms and entries; when on, visitors' uploaded files go too). The Plugins screen says which. Deactivating the plugin removes its scheduled tasks.
* Security: Answers to password fields are never stored, e-mailed or exported; those saved by earlier versions are replaced by •••• after the update. Uploaded files are tied to the visitor and the field. Secret keys are write-only and no longer copied into an option WordPress loads on every page. The e-mail debug log moved to a private folder, and Tools › Site Health warns when that folder can be downloaded (nginx). Site-wide settings, add-ons and the Telegram and Google Sheets settings need an administrator.
* Faster form pages: about a third as many database queries, minified scripts and styles, and the response viewer loads only where it is needed.
* Fixed: Payments: back from a failed payment a form with steps opens the payment step with "Try again" (the same entry), the Payments screen stays readable without a payment add-on and fits a phone, and a moved payment form can be moved back without losing your edits.
* Fixed: An outdated add-on can be updated from the Add-ons page, which shows the add-ons within seconds when the add-on server cannot be reached. The rating invitation waits for real use and never interrupts an update.
* Fixed: Forms for visitors: the multiselect, stars and Yes/No work by keyboard; a mobile number without a country, Persian digits, a wrong file type, an unloadable CAPTCHA and sending offline (Try again) are handled; Previous/Next follow right-to-left order.
* Fixed: Many fixes across forms, e-mails, entries, payments, booking forms, CAPTCHA, right-to-left screens and phones. See CHANGELOG.md.
* Developers: database version 1.13 (the update runs automatically); form package, builder (efbBuilderApi), payment, CAPTCHA and notices contracts. See CHANGELOG.md and the docs folder on GitHub.

= 4.3.1.1 =

* Security: The limit on confirmation code lookups, and the other per-visitor limits, believed the Client-IP and X-Forwarded-For headers, which any visitor can send. Sending a different value with each request avoided the limit. X-Forwarded-For is now only believed when the connection comes from a proxy you declared, and it is read from the right. Client-IP is no longer used. IPv6 visitors are limited per /64 (except Teredo and NAT64 addresses, which stand for many people).
* Changed: If your site is behind a reverse proxy, load balancer or CDN (Cloudflare and others) and the web server does not already restore the visitor's address, declare the proxy (see the FAQ), otherwise all visitors share the proxy's address. Human Shield's "Trusted proxy IPs" list is used for this too.
* Fixed: The Shield Security silentCAPTCHA option now asks Shield about the visitor as Shield identifies it. A forged X-Forwarded-For can no longer pass it, and visitors behind a proxy that only Shield knows about are no longer refused.
* Fixed: On phones the signature field could not be signed when a speed plugin (Hummingbird, WP Rocket, LiteSpeed Cache and others) delays or defers JavaScript: a finger scrolled the page instead of drawing. The pad now starts whenever its script loads, a finger on it draws and does not move the page, a signature drawn with a finger is saved, and two signature fields no longer draw on each other. The pad no longer changes the page's scrolling style.
* Fixed: With Easy Form Builder excluded from a speed plugin's "Delay JavaScript" while jQuery or the page's inline scripts are still delayed, a visitor who read the page for more than 10 seconds before touching it saw "jQuery is not loaded" instead of the form, and a form whose data came late could not be sent. The form now waits for jQuery and its data and starts as soon as they arrive.
* Fixed: In the same setup, a first stroke on a signature pad on a phone scrolled the page and drew nothing. The pad is now ready before the first touch, and it keeps the finger from scrolling the page even before any script runs.
* Fixed: With a speed plugin that loads the scripts asynchronously (such as Hummingbird's Asset Optimization), the form could stay on its loading screen.

= 4.3.1 =

* Improved: Forms use your theme's font; typed Jalali and Hijri dates are checked; offline answers come back after a reload; fixes for Stripe, PayPal, ZarinPal, SMS, Telegram, Google Sheets, Conditional Logic, Auto-Populate and the date pickers.
* Security: Stripe one-time payments are verified on the server, the Signature field's stored cross-site scripting issue is fixed, and every path that stores or shows visitor data is hardened.
* Changed: Form emails are on by default, and the owner's notification email includes the answers with Reply-To set to the visitor.
* New: The Free plan has 20 form fields; CSV export is free in every version; Stripe and PayPal payments are included in Free Plus; import from Contact Form 7.
* New: Pages with a form are kept out of page caches, and form scripts are excluded from script optimizers.
* Fixed: Network activation on Multisite, the confirmation code page on WordPress before 6.5 with PHP 8, and many smaller issues.

= 4.3.0 =

* Security: Improved form builder security and set up the i18n translation and localization infrastructure.

= 4.2.0 =

* New: Onboarding wizard, weekly email deliverability report and an Email Error Log in the dashboard widget.
* Improved: Email delivery handling, add-on installation, and form submission on cached pages.
* Security: Hardened upload, recorder, login, registration, and tracking-code handling.

Older versions: see CHANGELOG.md in the plugin folder, or the [full changelog archive](https://plugins.svn.wordpress.org/easy-form-builder/assets/changelog_old.txt).
