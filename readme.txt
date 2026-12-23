=== Karks CRM – Invoicing, Billing & Customer Management ===
Contributors: karks88
Tags: crm, invoicing, customers, invoices, billing
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

A simple customer relationship management and invoicing plugin for tracking customers, services, and invoices across multiple companies.

== Description ==

Karks CRM is an internal customer relationship and invoicing tool for managing multiple companies from a single WordPress install. It tracks customers (including "Jobs" nested under a parent customer), billable services, invoices with line items, and payments, and can generate PDF invoices.

=== Video Tour ===
https://www.youtube.com/watch?v=yVpaxDGSW_8

=== Features ===

* Multi-company support with a company switcher in the admin and on the front end
* A front-end interface (a `/crm/` page) so a dedicated "CRM Manager" role can manage everything without wp-admin access
* Customer records with optional parent/Job relationships
* Hourly and project-based services, optionally marked Taxable
* Invoices with line items, per-line tax, and automatic status tracking (Open/Partially Paid/Paid) based on recorded payments
* Receive Payment: split one payment across several open invoices for a customer and its Jobs in a single entry, from the customer profile
* User-managed invoice types
* CSV import for customers, services, invoices, and payments (e.g. from QuickBooks exports), including automatic service creation from imported invoices
* PDF invoice generation, download, an HTML preview, and emailing, with CC/BCC support and one-click CC suggestions from the customer's other email addresses on file
* Customer Open Balance PDF/CSV export (a customer + its Jobs, oldest open invoice first), plus a company-wide Open Balance total on the Customers list
* Reports (front-end): Revenue with a 12-month chart, per-customer revenue, and an Aging (accounts receivable) report, each with CSV export
* Export/import a full company as a JSON file, for migrating between sites or duplicating a company as a template
* Customizable front-end colors with automatic WCAG 2.1 contrast correction

=== Helpful Links ===

* [Official Website - karks-crm.com](https://karks-crm.com/)
* [GitHub Wiki](https://github.com/karks88/karks-crm/wiki) - Contains a complete user and developer guide.

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/karks-crm` directory, or install the plugin through the WordPress plugins screen.
2. Activate the plugin. The Dompdf library used for PDF invoice generation ships bundled in `vendor/` -- no `composer install` step needed.
3. Go to Karks CRM → Companies and add your first company.

== Frequently Asked Questions ==

= Who is Karks CRM for? =

Karks CRM is a great fit for any small business looking for a simple way to manage customers and send invoices.

= How do email invoices work? =

With Karks CRM, you can email customer invoices directly within WordPress. You can customize the email to meet your needs, and there are merge tags for further personalization. Your message and a copy of the PDF will be sent to your customer. The plugin also uses the contact information already in a customer’s profile, saving you from repeatedly filling out the same address.

The plugin uses the built-in WordPress email functionality. However, we recommend using a mail delivery service or sending via a separate SMTP server to avoid spam issues. 

= What customer data does Karks CRM store? =

The plugin stores any customer contact and invoice data you input. That could include (but is not limited to) physical addresses, email addresses, contact names, phone numbers, and invoice details (pricing, services rendered, etc.)

Karks CRM **DOES NOT** collect payment information by default. It doesn’t connect to any third-party payment gateways. Please do not use this plugin to store sensitive data!

= Who can access the CRM? =

By default, only site Administrators and users with the included custom **CRM Manager** roles can access customer data. Other users won’t be able to access the CRM.

= What are the server requirements for Karks CRM? =

You can use Karks CRM on any WordPress installation, whether locally or through a traditional web host. The plugin will work on any existing site. However, you could create a separate site just for your invoicing needs.

As Karks CRM stores customer data, we recommend using the most secure hosting environment possible.

= Why doesn’t the plugin work with payment gateways or other third-party services? =

It’s all about security and ease of maintenance. Building connections to payment gateways or other services requires constant vigilance. That clashes with the simple approach of this plugin.

**Note:** The plugin allows you to add [custom payment links](https://github.com/karks88/karks-crm/wiki/User-Guide#companies), which will appear as buttons on your invoices. You can also add payment instructions to your emails.

== Screenshots ==

1. The front-end company dashboard provides quick access to common tasks.
2. Use the Customers screen to find and manage your customers.
3. Create a custom invoice for your customers with hourly or project-based line items.
4. Keep track of invoices via a searchable listing.
5. Customer profiles let you view invoice status, payments received, and more.
6. Download your invoice as a custom PDF or email it directly within WordPress.
7. Custom reports let you know where you stand.
8. Your company profile includes your contact info, a custom logo, invoice footer, email message, and more. You can manage most aspects of your company on the front or back end.
9. Edit your color scheme or disable all CSS styles for total control of the CRM’s look.
10. Custom Invoice Types add flexibility to invoicing.
11. Add your services and choose from hourly or project-based billing. Services can be imported as a CSV file.
12. Custom PDF invoices include your logo, a custom accent color, and custom payment links.


== Changelog ==

= 1.2.0 =
* The Email Invoice form has a new Attachments section. The invoice PDF is still always attached. You can now also attach your own files (PDF, images, Word, Excel, CSV or text) with "Add files". Uploaded files are attached to that one email and then deleted, and are not added to the Media Library. All attachments together can total up to 15 MB.
* Add-ons can offer extra documents as checkboxes in the Attachments section through the new `kcrm_invoice_email_attachments` filter. Karks CRM Packages 1.3.0 uses it to offer package usage reports.
* If an upload is rejected or a ticked attachment can't be built, the email is not sent and an error explains why.
* "Last emailed to..." on the invoice now lists the attachments that were sent. Emails sent before this version don't show a list.
* Sending an invoice email now checks the user's Karks CRM permission, like every other action.
* The built-in Email Invoice template, used by a company that hasn't saved its own, is now plain text instead of showing `<p>` tags in the Email Invoice form and the company's template field. The sent email looks the same.

= 1.1.0 =
* Added reimbursable expenses, for pass-through costs you buy on a client's behalf and bill back to them (software, stock photos, domains and similar). Services have a new "Reimbursable Expense" checkbox, and invoice line items have a matching "Expense" checkbox that defaults from the selected service. The invoice, its totals and the PDF are unchanged.
* The front-end Revenue report now shows Gross Revenue, Reimbursed Expenses and Net Service Revenue. Each payment is split in the same proportion as its invoice, so partial payments on mixed invoices are pro-rated. The 12-month chart shows net service revenue, with gross in the tooltip. The payments table and CSV export have Reimbursed and Net columns.
* The Customer Report ranking and its CSV have a Net Service Revenue column, and a single customer's report shows the reimbursed portion of each payment. Revenue cards on the Reports overview and company overview still show gross revenue, with an "incl. $X reimbursed expenses" note when there are any.
* The flag is included in Services CSV export, invoice CSV import (taken from the matched service) and Company Export/Import.
* Fixed removing the only line item on an invoice leaving its checkboxes ticked while saving them as unticked.

= 1.0.1 =
* Tested with WordPress 7.2.
* Renamed the plugin to "Karks CRM – Invoicing, Billing & Customer Management" so the WordPress.org listing describes what it does. The plugin slug, the Karks CRM admin menu and add-ons are unchanged.

= 1.0.0 =
* The front-end Customer Report now opens on a revenue ranking for the selected date range: total revenue, the number of customers with revenue, the top 5 customers (one per line, largest text for #1, with a bar showing each one's revenue relative to #1), and a table of every customer with revenue ranked highest first, showing % of total and outstanding balance. Jobs are rolled into their parent customer, and customers with no revenue in the range are left out. Click a customer in the table for their own report, which keeps the date range; an "All Customers" link goes back. The ranking has its own CSV export.
* Amounts on the front end now show the company's Currency Symbol (e.g. "$1,234.00", or "USD 1,234.00" for a symbol ending in a letter), with negatives in parentheses. This covers Reports, invoices, customers, payments, services, Tools and the company overview, including the live totals on the invoice editor and Receive Payment form. CSV exports and wp-admin still show plain numbers.
* Added a default invoice type. On Karks CRM → Invoice Types, the current default is marked "Default" and any other type can be chosen with "Set as Default". New invoices start on the default type, which is Month/Year until changed (previously new invoices always started on Other).
* New Month/Year invoices now start on the current month and year instead of blank Month and Year fields. Existing invoices keep their saved values.
* The {{first_name}} and {{last_name}} merge tags in the Email Invoice template now use the customer's "Send Invoices To" name when one is set, matching the email's To field. Otherwise they still use the primary contact.
* Fixed the Revenue and Customer Report CSV exports ignoring the selected date range and always exporting This Year.
* Fixed the line-item Taxable checkbox on the invoice edit screen being stretched into a wide empty box (wp-admin and front end).
* Reworded the help text under the Email Invoice Template field, which said the template was shown "below" it.


= 0.9.10.18 =
* Updated the bundled HTML parser used for PDF generation (masterminds/html5) from 2.10.1 to 2.12.0. No change to how PDFs look. PHP 7.4 remains supported.

= 0.9.10.17 =
* Added an Activity Log for each company. The new `/crm/activity/` screen, linked from under Recent Actions on the Company Profile, lists everything done in the CRM: invoices created, edited, deleted, emailed or changing status; payments recorded or deleted; customers, Jobs and services added, edited or deleted; CSV imports; and company profile edits, imports and exports. It can be filtered by type, customer and date range, and entries are grouped by day. Entries for deleted records stay readable but no longer link anywhere. The log does not record which user performed an action, and it does not keep email addresses.
* Added an Activity tab to the front-end customer profile, showing the customer's (and its Jobs') most recent entries with a link to the full log filtered to that customer.
* Recent Actions on the Company Profile now reads from the activity log, so it also shows edits, deletions and status changes. It starts empty after upgrading and fills as new activity happens.
* Added Karks CRM → Activity Log in wp-admin. It shows the same log with the same filters, and links point to the wp-admin edit screens. Anyone with CRM access can view it.
* Added a site-wide switch to turn activity logging off, on the wp-admin Activity Log screen. While it's off, nothing new is recorded and the front-end activity UI is hidden, but existing entries are kept.
* The log settings (the on/off switch, the retention period, and clearing the current company's log) live only on the wp-admin screen, and only administrators can see or save them. Retention can be 6, 12 or 24 months, or forever; the default is 24 months, and a daily scheduled job removes older entries.

= 0.9.10.16 =
* Added the `kcrm_reports_views` filter so add-ons can add their own report to the front-end Reports screen, with an overview card and a `?view=<slug>` page. See wiki/Hooks-and-Filters.md.
* Fixed "fputcsv(): the $escape parameter must be provided" deprecation notices under PHP 8.4+, which could end up inside downloaded CSV files. This affected the Revenue, Customer and Aging report exports and the customer, invoice, service and open-balance CSV exports. The same fix applies to the matching `fgetcsv()` notice in the customer CSV importer. CSVs now use standard quote-doubling (RFC 4180) with no backslash escaping.

= 0.9.10.15 =
* Fixed "Implicitly marking parameter as nullable is deprecated" notices on every page load under PHP 8.4+. The bundled PDF library's CSS parser is now pinned to a release that no longer pulls in the dependency responsible (thecodingmachine/safe). PHP 7.4 remains supported.

= 0.9.10.14 =
* Added an "emailed" indicator to the invoices list (wp-admin and front end): an envelope icon next to the status badge on any invoice that has been emailed, with the most recent send date and time shown on hover.

= 0.9.10.13 =
* Fixed the currency symbol wrapping onto its own line above the amount in narrow PDF columns (e.g. the invoice Rate column). Amounts on the invoice and open-balance PDFs now use a non-breaking space between the currency and the number.
* Fixed the Qty/Hours, Rate, and Amount columns (and their headers) on the invoice and open-balance PDFs rendering left-aligned instead of right-aligned.

= 0.9.10.12 =
* Changed the customer list's Actions column to Edit | Invoices & Payments (which opens the customer profile's Invoices & Payments tab). Removed the New Invoice and Delete links from the list.
* Moved Delete Customer/Job to a button at the bottom of the customer profile. It warns that the deletion cannot be undone, notes how many Jobs will be deleted along with the customer, and suggests setting the Status to Inactive instead.

= 0.9.10.11 =
* Fixed the interactive preview still not seeding demo data on WordPress.org's live "Preview" button (no error, just an empty CRM): WordPress.org's blueprint merger appends its own implicit `installPlugin` step to the *end* of a plugin's custom steps, after `login`/`runPHP` rather than before -- so the plugin (and the `kcrm_run_demo_seeder` action) didn't exist yet when the seeding step ran. Added our own explicit `installPlugin` step first in the blueprint so the plugin is guaranteed active before login/seeding run, regardless of WP.org's (now redundant, harmless) trailing one.

= 0.9.10.10 =
* Fixed the interactive preview's `runPHP` step still failing intermittently on the live WordPress.org preview (exit code 255) even after the `wp-load.php` path fix: it separately `require_once`'d the demo seeder class by a guessed filesystem path, which could race ahead of the preview's own plugin-install step. Now the seeder is loaded as part of the plugin's normal bootstrap (harmless -- it does nothing unless triggered) and fired via a dedicated `kcrm_run_demo_seeder` action, removing the second path lookup entirely.

= 0.9.10.9 =
* Fixed the interactive preview's `runPHP` step failing with "Could not run custom PHP code" (exit code 255): it required `wp-load.php` via a relative path (`wordpress/wp-load.php`), which depends on that step's working directory; switched to the absolute path (`/wordpress/wp-load.php`) that WordPress Playground's own runPHP examples use.

= 0.9.10.8 =
* Fixed the interactive preview blueprint's location: `blueprint.json` was committed inside the plugin's own `assets/` folder (deployed as part of `trunk/`), but WordPress.org requires it in the SVN repo's top-level `assets/blueprints/blueprint.json` (the shared assets folder, alongside the banner/icon/screenshots) for the "Preview" button to find it. Now sourced from `.wordpress-org/blueprints/blueprint.json` so the deploy workflow places it correctly.

= 0.9.10.7 =
* Added a WordPress.org interactive preview: `assets/blueprints/blueprint.json` boots a WordPress Playground instance with a demo company, customers, services, and invoices (paid/partial/unpaid) already seeded, so the "Preview" button on the plugin page shows a populated CRM instead of an empty one.

= 0.9.10.6 =
* Added two new extension points for add-ons: `kcrm_company_export_data` (filter) and `kcrm_company_import_data` (action), fired from `KCRM_Company_Transfer::export()`/`import()`. Lets an add-on with its own per-customer/per-company data (e.g. Karks CRM Customer Notes) include it in Karks CRM's own company export/import, and transitively in backups made by Karks CRM Backups, without either of those needing to know the add-on exists. See the wiki's Hooks and Filters page.

= 0.9.10.5 =
* Improved the front-end Invoices, Customers, and Services lists on tablet and smaller screens: secondary columns (Issue Date/Total on Invoices, Contact Person/Email on Customers, Type/Taxable on Services) now hide progressively as the screen narrows instead of forcing horizontal scrolling, and the Actions column now wraps its links in a proper container that stacks one link per line with real tap targets instead of wrapping awkwardly mid-row.
* The Invoices list's Actions column now shows a "Record Payment" link (jumping straight to that invoice's Record a Payment section) in place of Delete, which is still available from the invoice's own Actions area. Also added a matching "Record a Payment" quick link under Due Date on the invoice edit screen (wp-admin and front end).
* The front-end page now uses more of the available width on large screens (1600px and 1920px breakpoints) instead of staying capped at 1200px wide.

= 0.9.10.4 =
* The Customers screen's "Company Name" field now reads "Company/Job Name" when the record is a Job (i.e. "This is a Job of" has a parent selected), on the front end and in wp-admin, since that field holds the Job's own name rather than a separate company.
* Added a video tour and Helpful Links (official website, GitHub wiki) to this file's description, and added "billing" to the plugin's Tags.

= 0.9.10.3 =
* Fixed: saving a customer, receiving a payment, or any other action that redirects back to a front-end record-edit screen (`KCRM_Controller_Base::redirect()`, used by every controller's save/delete/payment/import handler) could land on "This link has expired" -- the redirect itself never carried the nav nonce that 0.9.10.2 started requiring. `redirect()` now always includes it.
* Hardening: `KCRM_Company_Transfer::import()` now runs every imported customer, service, invoice, line-item, and payment field through the same sanitizers as the normal save screens (previously only the company profile was sanitized) -- so a hand-edited export file can't store unescaped markup, an invalid country, or a malformed date. Imported line-item amounts are recomputed from quantity x rate rather than trusted from the file. Per WordPress.org Plugin Review Team feedback.
* Hardening: `GET` parameters read through `sanitize_key()` are now unslashed first, and three admin-post download handlers gained the standard nonce-verification comment, for Plugin Check compliance. No behavior change.

= 0.9.10.2 =
* Fixed: the front-end customer profile's `id` query arg now fails closed instead of open when its nav nonce is missing or invalid -- previously it silently fell back to "Customer not found," which is what add-ons linking into that screen without the nonce (e.g. Karks CRM Packages' "Log Usage" flow) hit after this plugin's nonce hardening. Now shows an explicit "link has expired" message instead, and `KCRM_Front::nav_nonce()`/`nav_nonce_args()` are available for add-ons to build valid links.
* Corrected "Tested up to" (7.0 -> 7.1).

= 0.9.10.1 =
* Hardening: replaced inline `<script>` blocks in the Company Profile, Invoice, and Appearance screens (wp-admin and front end) with properly enqueued/inlined scripts via `wp_enqueue_script()`/`wp_add_inline_script()`, per WordPress.org Plugin Review Team feedback.
* Corrected the Contributors field in this file (karkovack -> karks88).

= 0.9.10.0 =
* Added an extension point for add-ons: a new `kcrm_front_tools_after_sections` action fires at the end of the front-end Tools screen (see the wiki's Hooks and Filters page).
* `KCRM_Company_Transfer::import()` gained an optional second parameter to restore a company's data in place (for the upcoming Karks CRM Backups add-on); the existing Import feature's behavior (always creates a new company) is unchanged.
* Fixed: the front end's h3 subheading spacing (added so a section's own subheading has visible separation from unrelated content above it) was being applied even when an h3 immediately follows its own h2 -- e.g. "Companies" under the Tools screen's "Tools" heading -- pushing it down and adding an unwanted divider line right below the section title it belongs to.

= Older versions =

See changelog.txt for the complete version history.
