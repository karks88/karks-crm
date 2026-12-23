# CSS Reference

Every CSS class the plugin defines. The front end (`assets/css/front.css`, loaded on `/crm/`) is themeable via [Appearance](User-Guide#appearance) and can be turned off entirely; wp-admin (`assets/css/admin.css`) is fixed and always loads on Karks CRM's own wp-admin pages.

## Front end (`assets/css/front.css`)

### Color variables

Four CSS custom properties, set as a `:root` fallback in `front.css` and overridden by an inline `<style>` block from the saved [Appearance](User-Guide#appearance) settings:

| Variable | Purpose |
|---|---|
| `--kcrm-color-primary` | Buttons, active nav tab, links, card hover border. |
| `--kcrm-color-secondary` | Table heading background. |
| `--kcrm-color-accent` | Stat-card numbers/icons, heading top-border, link underline color. |
| `--kcrm-color-highlight` | Table row hover background. |

Plus five computed pairings (see `KCRM_Colors::inline_css()`) that keep text readable no matter which of the four colors above is picked, without needing you to check contrast yourself:

| Variable | Purpose |
|---|---|
| `--kcrm-color-primary-text` | Black or white (whichever contrasts better) — text color for anything using Primary as a *background* (e.g. `.kcrm-button-primary`). |
| `--kcrm-color-secondary-text` | Same, for Secondary as a background (table headings). |
| `--kcrm-color-highlight-text` | Same, for Highlight as a background (table row hover). |
| `--kcrm-color-primary-readable` | Primary itself, darkened just enough to hit 4.5:1 against white if it doesn't already — used where Primary is the *text* color on the page's white background (active nav tab, outline buttons, card arrows). |
| `--kcrm-color-accent-readable` | Same idea, for Accent used as text (stat-card numbers/icons). |

### Layout & navigation

| Class | Purpose |
|---|---|
| `.kcrm-front` | Outer wrapper for the whole `/crm/` page — max-width (1200px, widening to 1440px at 1600px+ and 1680px at 1920px+ viewports), base font size/line-height. |
| `.kcrm-front-screen` | Wrapper for a single screen's content within `.kcrm-front`. |
| `.kcrm-front-nav` | The tab bar (Company Profile/Customers/Services/Invoices/Reports/Tools/Log Out). Collapses to a dropdown (`.is-open` toggles visibility) on screens 768px and below. |
| `.kcrm-front-nav a.is-active` | The current tab. |
| `.kcrm-front-nav-logout` | The "Log Out" link, right-aligned in the tab bar. |
| `.kcrm-front-nav-toggle` | The hamburger button shown on screens 768px and below to open/close the collapsed nav. |
| `.kcrm-company-header` | Two-column header (logo left, company switcher right) shown above the heading on every screen except Tools. |
| `.kcrm-current-company-logo` | Wraps the company logo image inside `.kcrm-company-header`. |
| `.kcrm-company-switcher` | Wraps the company `<select>` dropdown. |

### Buttons & cards

| Class | Purpose |
|---|---|
| `.kcrm-button` | Base button/link style (outline). |
| `.kcrm-button-primary` | Filled/primary variant. |
| `.kcrm-button-danger` | Red outline variant for destructive actions (e.g. Delete Customer); fills red on hover/focus. Fixed color, not tied to the color scheme. |
| `.kcrm-button-group` | Spacing wrapper around one or more buttons. |
| `.kcrm-delete-section` / `.kcrm-delete-warning` | The Delete Customer/Job section at the bottom of a customer profile, and its warning paragraph (red `dashicons-warning` icon). |
| `.kcrm-dashboard-cards` | Flex row wrapping a set of `.kcrm-card` stat tiles. |
| `.kcrm-card` | A single stat tile (Company Overview, Reports overview, customer revenue summary). An `<h3>` as its first child is optional -- styled as a small uppercase title instead of inheriting the page's full-width `h3` section-divider look (see the Reports overview's Revenue/Aging/Customer Report cards). |
| `.kcrm-card-icon` | Dashicon inside a card. |
| `.kcrm-card-number` | The large number/value in a card. |
| `.kcrm-card-label` | The small caption under a card's number. |
| `.kcrm-card-note` | Optional secondary line under a revenue card's caption, e.g. "incl. $14.98 reimbursed expenses". Only rendered when there is something to note. |
| `.kcrm-card-arrow` | The small "→" affordance icon on clickable overview cards, animates on hover. |

### Tables, forms & pagination

| Class | Purpose |
|---|---|
| `.kcrm-front-table` | Base table style used for every list (customers, services, invoices, payments). The Invoices, Customers, and Services browse tables (`#kcrm-front-invoices-table`, `#kcrm-front-invoice-groups-table`, `#kcrm-front-customers-table`, `#kcrm-front-services-table`) progressively hide their less-essential columns and stack `.kcrm-actions` one link per line as the viewport narrows -- Invoices (8 columns) starts dropping Issue Date at 1600px and Issue Date + Total at 1024px; Customers/Services drop their secondary columns at 1024px. |
| `.kcrm-actions` | Wraps a row's action links (Edit/PDF/Record Payment, Edit/Invoices & Payments, etc.) in a list table's Actions column. Inline, divided by a thin left-border rule, above the relevant breakpoint above; stacks one link per line, full width, below it. |
| `.kcrm-front-form` | Wraps a form for consistent label/input spacing. |
| `.kcrm-pagination` / `.kcrm-pagination-status` | Prev/Next controls and the "Page X of Y" text. |
| `.kcrm-date-range-filter` | The This Year/Last Year/All/Custom Range filter form (Invoices, Reports). |
| `.kcrm-date-range-custom` | The From/To date inputs, shown only when "Custom Range" is selected. |
| `.kcrm-job-row` | Indents/shades a Job's invoice row within a "Customers with Multiple Jobs" group on the Invoices list (see [User Guide](User-Guide#invoices-line-items--payments)). |
| `.kcrm-invoice-group-header` | The customer/subtotal header row above each "Customers with Multiple Jobs" group. |
| `.kcrm-invoice-group-toggle` | The collapse/expand link inside a `.kcrm-invoice-group-header` row. |

### Activity log

| Class | Purpose |
|---|---|
| `.kcrm-recent-actions` | The icon / label / time list used by Recent Actions on the Company Profile, the Activity Log screen, and the customer profile's Activity tab. `.kcrm-recent-actions-time` is the right-aligned timestamp; `.kcrm-recent-actions-extra` rows are hidden until "Show N more" is clicked. |
| `.kcrm-activity-log-link` | The "View full activity log" / "View in the activity log" link paragraph. |
| `.kcrm-activity-screen` | Wrapper for the Activity Log screen. |
| `.kcrm-activity-chips` / `.kcrm-activity-chip` | The type filter buttons; `.is-active` marks the current one (filled with the Primary color). |
| `.kcrm-activity-filters` | Row holding the customer filter (`.kcrm-activity-customer-filter`) and the date range filter. |
| `.kcrm-activity-day` | The Today / Yesterday / date heading above each day's entries. |
| `.kcrm-activity-empty` | The "no activity" message. |
| `.kcrm-activity-retention-note` | The read-only "Activity is kept for…" note at the bottom of the front-end log. |

The wp-admin Activity Log screen reuses the chip, filter, day-heading and list classes, scoped under `.kcrm-activity-screen` in `admin.css` with wp-admin colors instead of the color variables.

### Status badges

| Class | Purpose |
|---|---|
| `.kcrm-status` | Base pill/badge style. |
| `.kcrm-status-paid` / `-partial` / `-open` / `-void` / `-draft` | Invoice status colors. |
| `.kcrm-status-active` / `-inactive` | Customer status colors. |
| `.kcrm-emailed-indicator` | Envelope icon (Dashicon) after an invoice's status badge in the invoices list when it has been emailed; its `title` tooltip shows the most recent send date. Colored with `--kcrm-color-primary-readable` on the front end. |

### Reports bar chart

| Class | Purpose |
|---|---|
| `.kcrm-bar-chart` | Container for the Revenue report's trailing-12-month chart. |
| `.kcrm-bar-chart-col` | One month's column (bar + label). |
| `.kcrm-bar-chart-bar` | The bar itself, height set inline per month's value. |
| `.kcrm-bar-chart-label` | The month label under a bar. |
| `.kcrm-bar-chart-value` | The month's total (with currency symbol), under its label. |
| `.kcrm-top-customers` | The Customer Report's "Top Customers" `<ol>` (top 5 by revenue). |
| `.kcrm-top-customer` | One customer's `<li>`. Font size steps down by rank via `:nth-child()` (28px for #1 down to 16px for #5; smaller on phones). |
| `.kcrm-top-customer-line` | Wraps rank, name and revenue on one line (flex row). |
| `.kcrm-top-customer-rank` | The rank number. |
| `.kcrm-top-customer-name` | The customer name, truncated with an ellipsis if too long. |
| `.kcrm-top-customer-revenue` | The revenue amount (with currency symbol). |
| `.kcrm-top-customer-track` | Indented container for the bar, lined up under the name. |
| `.kcrm-top-customer-bar` | The bar, width set inline as a % of the #1 customer's revenue. |

### Login form

| Class | Purpose |
|---|---|
| `.kcrm-front-login` | Card wrapper around WordPress's own `wp_login_form()` output, shown to logged-out visitors on the CRM page. Styles the form's own markup (`#loginform`, `.login-username`/`-password`/`-remember`/`-submit`, `input.input`) rather than reusing `.kcrm-front-form`, since that markup isn't rendered by this plugin. |

### Modal

| Class | Purpose |
|---|---|
| `.kcrm-modal-overlay` | Full-screen dimmed backdrop (Email Invoice modal). |
| `.kcrm-email-attachments` | The Attachments fieldset in the Email Invoice modal (invoice PDF, add-on checkboxes, file upload). |
| `.kcrm-modal` | The modal panel itself. |

## wp-admin (`assets/css/admin.css`)

Scoped under `.kcrm-wrap` (the outer wrapper on every Karks CRM wp-admin screen). Reuses `.kcrm-dashboard-cards`/`.kcrm-card`/`.kcrm-card-number`/`.kcrm-card-label` and the `.kcrm-status*` badges from above (same names, plain colors — no CSS variables/Appearance theming in wp-admin). Admin-only classes:

| Class | Purpose |
|---|---|
| `.kcrm-job-row` | Indents and shades a Job's row under its parent customer in the Customers list, and a Job's invoice row within a "Customers with Multiple Jobs" group on the Invoices list. |
| `.kcrm-customer-filter` | Wraps the Customer filter dropdown on the Invoices list. |
| `.kcrm-invoice-group-header` | The customer/subtotal header row above each "Customers with Multiple Jobs" group. |
| `.kcrm-invoice-group-toggle` | The collapse/expand link inside a `.kcrm-invoice-group-header` row. |
