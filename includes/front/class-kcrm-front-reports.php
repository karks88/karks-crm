<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Per-company Reports tab: Revenue (with a trailing-12-month bar chart),
 * a per-customer revenue report, and an Aging (accounts receivable) report.
 * Read-only -- no handle_actions() override needed, every filter/picker on
 * this screen is a GET form. CSV export is a separate admin-post handler
 * (handle_csv_export()) rather than a POST action, so it can stream a file
 * download instead of rendering HTML.
 */
class KCRM_Front_Reports extends KCRM_Controller_Base {

	use KCRM_Front_Screen_Trait;

	const ENDPOINT = 'reports';

	/** @var array company_id => filtered kcrm_reports_views result; see extra_views(). */
	private $extra_views = array();

	public function render() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view-routing param, no state change.
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'overview';

		echo '<div class="kcrm-front-screen">';
		$this->render_company_header();

		$company_id = $this->current_company_id();
		$this->render_heading( $view, $company_id );

		if ( ! $company_id ) {
			echo '<p>' . esc_html__( 'Create a company first under Companies.', 'karks-crm' ) . '</p></div>';
			return;
		}

		$extra = $this->extra_views( $company_id );

		if ( 'revenue' === $view ) {
			$this->render_revenue_report( $company_id );
		} elseif ( 'customer' === $view ) {
			$this->render_customer_report( $company_id );
		} elseif ( 'aging' === $view ) {
			$this->render_aging_report( $company_id );
		} elseif ( isset( $extra[ $view ] ) ) {
			call_user_func( $extra[ $view ]['render'], $company_id );
		} else {
			$this->render_overview( $company_id );
		}

		echo '</div>';
	}

	/** Renders the H2 -- linked back to the Reports overview once off it, with the specific report name appended. */
	private function render_heading( $view, $company_id ) {
		$label = __( 'Reports', 'karks-crm' );

		if ( 'overview' === $view ) {
			echo '<h2>' . esc_html( $label ) . '</h2>';
			return;
		}

		$sub_labels = array(
			'revenue'  => __( 'Revenue', 'karks-crm' ),
			'customer' => __( 'Customer Report', 'karks-crm' ),
			'aging'    => __( 'Aging', 'karks-crm' ),
		);
		foreach ( $this->extra_views( $company_id ) as $slug => $extra_view ) {
			$sub_labels[ $slug ] = $extra_view['label'];
		}

		$link = sprintf( '<a href="%s">%s</a>', esc_url( $this->screen_url() ), esc_html( $label ) );

		if ( isset( $sub_labels[ $view ] ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $link is built from esc_url()/esc_html() above; safe to output as-is.
			echo '<h2>' . $link . ': ' . esc_html( $sub_labels[ $view ] ) . '</h2>';
			return;
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $link is built from esc_url()/esc_html() above; safe to output as-is.
		echo '<h2>' . $link . '</h2>';
	}

	private function render_overview( $company_id ) {
		$current_year      = (int) current_time( 'Y' );
		$revenue_this_year = KCRM_Payment::total_for_company_in_year( $company_id, $current_year );
		$reimbursed_year   = KCRM_Payment::reimbursed_total_for_company( $company_id, $current_year . '-01-01', $current_year . '-12-31' );

		$open_invoices = KCRM_Invoice::for_company_with_statuses( $company_id, array( KCRM_Invoice::STATUS_OPEN, KCRM_Invoice::STATUS_PARTIAL ) );
		$outstanding   = array_sum( KCRM_Invoice::balances_for( $open_invoices ) );

		$customer_count = count( KCRM_Customer::top_level_for_company( $company_id ) );
		?>
		<p class="description"><?php esc_html_e( 'Choose a report below:', 'karks-crm' ); ?></p>
		<div class="kcrm-dashboard-cards">
			<a class="kcrm-card" href="<?php echo esc_url( $this->screen_url( array( 'view' => 'revenue' ) ) ); ?>">
				<h3><?php esc_html_e( 'Revenue', 'karks-crm' ); ?></h3>
				<span class="dashicons dashicons-chart-line kcrm-card-icon"></span>
				<span class="kcrm-card-number"><?php echo esc_html( $this->money( $revenue_this_year ) ); ?></span>
				<span class="kcrm-card-label">
					<?php
					/* translators: %d: calendar year. */
					echo esc_html( sprintf( __( '%d Revenue', 'karks-crm' ), $current_year ) );
					?>
					<span class="dashicons dashicons-arrow-right-alt2 kcrm-card-arrow"></span>
				</span>
				<?php $this->render_reimbursed_note( $reimbursed_year ); ?>
			</a>
			<a class="kcrm-card" href="<?php echo esc_url( $this->screen_url( array( 'view' => 'aging' ) ) ); ?>">
				<h3><?php esc_html_e( 'Aging', 'karks-crm' ); ?></h3>
				<span class="dashicons dashicons-warning kcrm-card-icon"></span>
				<span class="kcrm-card-number"><?php echo esc_html( $this->money( $outstanding ) ); ?></span>
				<span class="kcrm-card-label"><?php esc_html_e( 'Outstanding Balance', 'karks-crm' ); ?> <span class="dashicons dashicons-arrow-right-alt2 kcrm-card-arrow"></span></span>
			</a>
			<a class="kcrm-card" href="<?php echo esc_url( $this->screen_url( array( 'view' => 'customer' ) ) ); ?>">
				<h3><?php esc_html_e( 'Customer Report', 'karks-crm' ); ?></h3>
				<span class="dashicons dashicons-groups kcrm-card-icon"></span>
				<span class="kcrm-card-number"><?php echo esc_html( $customer_count ); ?></span>
				<span class="kcrm-card-label"><?php esc_html_e( 'Run a Customer Report', 'karks-crm' ); ?> <span class="dashicons dashicons-arrow-right-alt2 kcrm-card-arrow"></span></span>
			</a>
			<?php foreach ( $this->extra_views( $company_id ) as $slug => $extra_view ) : ?>
				<a class="kcrm-card" href="<?php echo esc_url( $this->screen_url( array( 'view' => $slug ) ) ); ?>">
					<h3><?php echo esc_html( $extra_view['label'] ); ?></h3>
					<span class="dashicons <?php echo esc_attr( $extra_view['icon'] ?? 'dashicons-chart-bar' ); ?> kcrm-card-icon"></span>
					<span class="kcrm-card-number"><?php echo esc_html( $extra_view['card_number'] ?? '' ); ?></span>
					<span class="kcrm-card-label"><?php echo esc_html( $extra_view['card_label'] ?? $extra_view['label'] ); ?> <span class="dashicons dashicons-arrow-right-alt2 kcrm-card-arrow"></span></span>
				</a>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Add-on report views contributed via the kcrm_reports_views filter,
	 * memoized per company since render() asks for them up to three times
	 * per request (heading, dispatch, overview cards).
	 *
	 * @return array slug => array( 'label', 'icon', 'card_number', 'card_label', 'render' ).
	 */
	private function extra_views( $company_id ) {
		if ( ! $company_id ) {
			return array();
		}
		if ( isset( $this->extra_views[ $company_id ] ) ) {
			return $this->extra_views[ $company_id ];
		}

		/**
		 * Filters the add-on reports shown on the front-end Reports screen --
		 * lets an add-on (e.g. Karks CRM Packages) contribute its own report
		 * card on the overview and its own ?view= page. Built-in report slugs
		 * can't be overridden. See wiki/Hooks-and-Filters.md.
		 *
		 * @param array $views      slug => array( 'label' => string, 'icon' => string (dashicons class), 'card_number' => string, 'card_label' => string, 'render' => callable( int $company_id ): void ).
		 * @param int   $company_id The current company's ID.
		 */
		$views = apply_filters( 'kcrm_reports_views', array(), $company_id );
		$views = is_array( $views ) ? $views : array();
		unset( $views['overview'], $views['revenue'], $views['customer'], $views['aging'] );

		$this->extra_views[ $company_id ] = array_filter(
			$views,
			static function ( $view ) {
				return is_array( $view ) && ! empty( $view['label'] ) && is_callable( $view['render'] ?? null );
			}
		);
		return $this->extra_views[ $company_id ];
	}

	private function render_revenue_report( $company_id ) {
		list( $range, $date_from, $date_to ) = $this->resolve_date_range( 'kcrm_rev', 'this_year' );
		$payments   = KCRM_Payment::for_company( $company_id, $date_from, $date_to );
		$reimbursed = KCRM_Payment::reimbursed_amounts( $payments );
		$total      = array_sum(
			array_map(
				static function ( $payment ) {
					return (float) $payment->amount;
				},
				$payments
			)
		);
		$reimbursed_total = array_sum( $reimbursed );

		$this->render_date_range_filter( 'kcrm_rev', $range, $date_from, $date_to );
		?>
		<div class="kcrm-dashboard-cards">
			<div class="kcrm-card">
				<span class="kcrm-card-number"><?php echo esc_html( $this->money( $total ) ); ?></span>
				<span class="kcrm-card-label"><?php esc_html_e( 'Gross Revenue in Range', 'karks-crm' ); ?></span>
			</div>
			<div class="kcrm-card">
				<span class="kcrm-card-number"><?php echo esc_html( $this->money( $reimbursed_total ) ); ?></span>
				<span class="kcrm-card-label"><?php esc_html_e( 'Reimbursed Expenses', 'karks-crm' ); ?></span>
			</div>
			<div class="kcrm-card">
				<span class="kcrm-card-number"><?php echo esc_html( $this->money( $total - $reimbursed_total ) ); ?></span>
				<span class="kcrm-card-label"><?php esc_html_e( 'Net Service Revenue', 'karks-crm' ); ?></span>
			</div>
		</div>

		<h3><?php esc_html_e( 'Last 12 Months (Net Service Revenue)', 'karks-crm' ); ?></h3>
		<?php $this->render_monthly_bar_chart( KCRM_Payment::monthly_totals_for_company( $company_id, 12 ) ); ?>

		<div class="kcrm-button-group">
			<a class="kcrm-button kcrm-button-primary" href="<?php echo esc_url( $this->export_url( 'revenue', array( 'kcrm_rev_range' => $range, 'kcrm_rev_from' => $date_from, 'kcrm_rev_to' => $date_to ) ) ); ?>">
				<span class="dashicons dashicons-download"></span> <?php esc_html_e( 'Export CSV', 'karks-crm' ); ?>
			</a>
		</div>

		<table class="kcrm-front-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Date', 'karks-crm' ); ?></th>
					<th><?php esc_html_e( 'Customer', 'karks-crm' ); ?></th>
					<th><?php esc_html_e( 'Invoice #', 'karks-crm' ); ?></th>
					<th><?php esc_html_e( 'Amount', 'karks-crm' ); ?></th>
					<th><?php esc_html_e( 'Reimbursed', 'karks-crm' ); ?></th>
					<th><?php esc_html_e( 'Method', 'karks-crm' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $payments ) ) : ?>
					<tr><td colspan="6"><?php esc_html_e( 'No payments found for this range.', 'karks-crm' ); ?></td></tr>
				<?php endif; ?>
				<?php $payment_customers = KCRM_Customer::find_many( wp_list_pluck( $payments, 'customer_id' ) ); ?>
				<?php $payment_invoices  = KCRM_Invoice::find_many( wp_list_pluck( $payments, 'invoice_id' ) ); ?>
				<?php foreach ( $payments as $payment ) : ?>
					<?php
					$customer = $payment_customers[ (int) $payment->customer_id ] ?? null;
					$invoice  = $payment_invoices[ (int) $payment->invoice_id ] ?? null;
					?>
					<tr>
						<td><?php echo esc_html( $payment->payment_date ); ?></td>
						<td><?php echo esc_html( $customer ? KCRM_Customer::display_name( $customer ) : '' ); ?></td>
						<td>
							<?php if ( $invoice ) : ?>
								<a href="<?php echo esc_url( KCRM_Front::endpoint_url( 'invoices', array( 'view' => 'edit', 'id' => $invoice->id ) ) ); ?>"><?php echo esc_html( $invoice->invoice_number ); ?></a>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $this->money( (float) $payment->amount ) ); ?></td>
						<td><?php echo isset( $reimbursed[ (int) $payment->id ] ) ? esc_html( $this->money( $reimbursed[ (int) $payment->id ] ) ) : ''; ?></td>
						<td><?php echo esc_html( $payment->method ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/** "incl. $X reimbursed expenses" under a gross revenue card's number -- only when there are any, so companies that never bill expenses see no change. */
	private function render_reimbursed_note( $reimbursed ) {
		if ( $reimbursed <= 0.004 ) {
			return;
		}
		/* translators: %s: formatted money amount. */
		echo '<span class="kcrm-card-note">' . esc_html( sprintf( __( 'incl. %s reimbursed expenses', 'karks-crm' ), $this->money( $reimbursed ) ) ) . '</span>';
	}

	/**
	 * Bars show net service revenue (gross minus reimbursed expenses), with gross in the tooltip.
	 *
	 * @param array $months List of [ 'label' => 'Jan 2026', 'total' => 1234.56, 'reimbursed' => 14.98 ], oldest first (see KCRM_Payment::monthly_totals_for_company()).
	 */
	private function render_monthly_bar_chart( array $months ) {
		$max = 0.0;
		foreach ( $months as $i => $month ) {
			$months[ $i ]['net'] = $month['total'] - ( $month['reimbursed'] ?? 0.0 );
			$max                 = max( $max, $months[ $i ]['net'] );
		}
		?>
		<div class="kcrm-bar-chart">
			<?php foreach ( $months as $month ) : ?>
				<?php
				$pct   = $max > 0 ? max( 0, round( ( $month['net'] / $max ) * 100 ) ) : 0;
				$title = $month['label'] . ': ' . $this->money( $month['net'] );
				if ( ( $month['reimbursed'] ?? 0.0 ) > 0.004 ) {
					/* translators: 1: gross revenue, 2: reimbursed expenses (both formatted money). */
					$title .= ' ' . sprintf( __( '(gross %1$s, incl. %2$s reimbursed expenses)', 'karks-crm' ), $this->money( $month['total'] ), $this->money( $month['reimbursed'] ) );
				}
				?>
				<div class="kcrm-bar-chart-col">
					<div class="kcrm-bar-chart-bar" style="height: <?php echo esc_attr( $pct ); ?>%;" title="<?php echo esc_attr( $title ); ?>"></div>
					<span class="kcrm-bar-chart-label"><?php echo esc_html( $month['label'] ); ?></span>
					<span class="kcrm-bar-chart-value"><?php echo esc_html( $this->money( $month['net'], 0 ) ); ?></span>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	private function render_customer_report( $company_id ) {
		$customers = KCRM_Customer::top_level_for_company( $company_id );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing param, no state change.
		$customer_id = isset( $_GET['customer_id'] ) ? absint( $_GET['customer_id'] ) : 0;
		$customer    = $customer_id ? KCRM_Customer::find( $customer_id ) : null;

		if ( $customer && (int) $customer->company_id !== (int) $company_id ) {
			$customer = null;
		}

		// Shared by the ranking and the single-customer view, so the chosen range carries over when switching between them.
		list( $range, $date_from, $date_to ) = $this->resolve_date_range( 'kcrm_cust', 'this_year' );
		$range_args = array(
			'kcrm_cust_range' => $range,
			'kcrm_cust_from'  => $date_from,
			'kcrm_cust_to'    => $date_to,
		);
		?>
		<form method="get" action="<?php echo esc_url( $this->screen_url() ); ?>" class="kcrm-front-form">
			<input type="hidden" name="view" value="customer">
			<?php foreach ( $this->nav_nonce_args( array_filter( $range_args ) ) as $key => $value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>">
			<?php endforeach; ?>
			<p>
				<label for="kcrm-report-customer"><?php esc_html_e( 'Customer', 'karks-crm' ); ?></label>
				<select name="customer_id" id="kcrm-report-customer">
					<option value=""><?php esc_html_e( '— Select a customer —', 'karks-crm' ); ?></option>
					<?php foreach ( $customers as $c ) : ?>
						<option value="<?php echo esc_attr( $c->id ); ?>" <?php selected( $customer_id, (int) $c->id ); ?>><?php echo esc_html( $c->company_name ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="kcrm-button"><?php esc_html_e( 'View Report', 'karks-crm' ); ?></button>
			</p>
		</form>
		<?php

		if ( ! $customer ) {
			if ( $customer_id ) {
				echo '<p>' . esc_html__( 'Customer not found.', 'karks-crm' ) . '</p>';
			}
			$this->render_customer_ranking( $company_id, $range, $date_from, $date_to, $range_args );
			return;
		}

		$job_ids  = wp_list_pluck( KCRM_Customer::jobs_for( $customer_id ), 'id' );
		$ids      = array_merge( array( $customer_id ), $job_ids );
		$payments = KCRM_Payment::for_customers( $ids, 0, 0, $date_from, $date_to );
		$total    = array_sum(
			array_map(
				static function ( $payment ) {
					return (float) $payment->amount;
				},
				$payments
			)
		);
		$reimbursed = KCRM_Payment::reimbursed_amounts( $payments );
		$balance    = KCRM_Customer::balance_for_ids( $ids );
		?>
		<p><a href="<?php echo esc_url( $this->screen_url( $this->nav_nonce_args( array_merge( array( 'view' => 'customer' ), array_filter( $range_args ) ) ) ) ); ?>">&larr; <?php esc_html_e( 'All Customers', 'karks-crm' ); ?></a></p>
		<?php
		$this->render_date_range_filter( 'kcrm_cust', $range, $date_from, $date_to );
		?>
		<div class="kcrm-dashboard-cards">
			<div class="kcrm-card">
				<span class="kcrm-card-number"><?php echo esc_html( $this->money( $total ) ); ?></span>
				<span class="kcrm-card-label"><?php esc_html_e( 'Revenue in Range', 'karks-crm' ); ?></span>
				<?php $this->render_reimbursed_note( array_sum( $reimbursed ) ); ?>
			</div>
			<div class="kcrm-card">
				<span class="kcrm-card-number"><?php echo esc_html( $this->money( $balance ) ); ?></span>
				<span class="kcrm-card-label"><?php esc_html_e( 'Outstanding Balance', 'karks-crm' ); ?></span>
			</div>
		</div>

		<div class="kcrm-button-group">
			<a class="kcrm-button kcrm-button-primary" href="<?php echo esc_url( $this->export_url( 'customer', array( 'customer_id' => $customer_id, 'kcrm_cust_range' => $range, 'kcrm_cust_from' => $date_from, 'kcrm_cust_to' => $date_to ) ) ); ?>">
				<span class="dashicons dashicons-download"></span> <?php esc_html_e( 'Export CSV', 'karks-crm' ); ?>
			</a>
			<a class="kcrm-button" href="<?php echo esc_url( $this->open_balance_export_url( $customer_id, 'pdf' ) ); ?>">
				<span class="dashicons dashicons-download"></span> <?php esc_html_e( 'Export Open Balance PDF', 'karks-crm' ); ?>
			</a>
			<a class="kcrm-button" href="<?php echo esc_url( $this->open_balance_export_url( $customer_id, 'csv' ) ); ?>">
				<span class="dashicons dashicons-download"></span> <?php esc_html_e( 'Export Open Balance CSV', 'karks-crm' ); ?>
			</a>
		</div>

		<table class="kcrm-front-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Date', 'karks-crm' ); ?></th>
					<th><?php esc_html_e( 'Invoice #', 'karks-crm' ); ?></th>
					<th><?php esc_html_e( 'Amount', 'karks-crm' ); ?></th>
					<th><?php esc_html_e( 'Reimbursed', 'karks-crm' ); ?></th>
					<th><?php esc_html_e( 'Method', 'karks-crm' ); ?></th>
					<th><?php esc_html_e( 'Note', 'karks-crm' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $payments ) ) : ?>
					<tr><td colspan="6"><?php esc_html_e( 'No payments found for this range.', 'karks-crm' ); ?></td></tr>
				<?php endif; ?>
				<?php $report_invoices = KCRM_Invoice::find_many( wp_list_pluck( $payments, 'invoice_id' ) ); ?>
				<?php foreach ( $payments as $payment ) : ?>
					<?php $invoice = $report_invoices[ (int) $payment->invoice_id ] ?? null; ?>
					<tr>
						<td><?php echo esc_html( $payment->payment_date ); ?></td>
						<td>
							<?php if ( $invoice ) : ?>
								<a href="<?php echo esc_url( KCRM_Front::endpoint_url( 'invoices', array( 'view' => 'edit', 'id' => $invoice->id ) ) ); ?>"><?php echo esc_html( $invoice->invoice_number ); ?></a>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $this->money( (float) $payment->amount ) ); ?></td>
						<td><?php echo isset( $reimbursed[ (int) $payment->id ] ) ? esc_html( $this->money( $reimbursed[ (int) $payment->id ] ) ) : ''; ?></td>
						<td><?php echo esc_html( $payment->method ); ?></td>
						<td><?php echo esc_html( $payment->note ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * The Customer Report's landing view (no single customer picked yet):
	 * every top-level customer with revenue in the selected range, highest
	 * first, with the top 5 also shown as cards.
	 */
	private function render_customer_ranking( $company_id, $range, $date_from, $date_to, array $range_args ) {
		$rows  = $this->customer_ranking_rows( $company_id, $date_from, $date_to );
		$total = array_sum( wp_list_pluck( $rows, 'revenue' ) );

		$this->render_date_range_filter( 'kcrm_cust', $range, $date_from, $date_to );
		?>
		<div class="kcrm-dashboard-cards">
			<div class="kcrm-card">
				<span class="kcrm-card-number"><?php echo esc_html( $this->money( $total ) ); ?></span>
				<span class="kcrm-card-label"><?php esc_html_e( 'Revenue in Range', 'karks-crm' ); ?></span>
			</div>
			<div class="kcrm-card">
				<span class="kcrm-card-number"><?php echo esc_html( number_format_i18n( count( $rows ) ) ); ?></span>
				<span class="kcrm-card-label"><?php esc_html_e( 'Customers with Revenue', 'karks-crm' ); ?></span>
			</div>
		</div>

		<?php if ( $rows ) : ?>
			<h3><?php esc_html_e( 'Top Customers', 'karks-crm' ); ?></h3>
			<?php // One line per customer, font size stepping down by rank (see front.css); each bar's width is that customer's revenue relative to #1. ?>
			<ol class="kcrm-top-customers">
				<?php foreach ( array_slice( $rows, 0, 5 ) as $i => $row ) : ?>
					<?php $bar_pct = max( 2, (int) round( $row['revenue'] / $rows[0]['revenue'] * 100 ) ); ?>
					<li class="kcrm-top-customer">
						<span class="kcrm-top-customer-line">
							<span class="kcrm-top-customer-rank"><?php echo esc_html( $i + 1 ); ?></span>
							<span class="kcrm-top-customer-name"><?php echo esc_html( $row['customer']->company_name ); ?></span>
							<span class="kcrm-top-customer-revenue"><?php echo esc_html( $this->money( $row['revenue'] ) ); ?></span>
						</span>
						<span class="kcrm-top-customer-track" aria-hidden="true"><span class="kcrm-top-customer-bar" style="width: <?php echo esc_attr( $bar_pct ); ?>%;"></span></span>
					</li>
				<?php endforeach; ?>
			</ol>
		<?php endif; ?>

		<h3><?php esc_html_e( 'All Customers by Revenue', 'karks-crm' ); ?></h3>
		<div class="kcrm-button-group">
			<a class="kcrm-button kcrm-button-primary" href="<?php echo esc_url( $this->export_url( 'customer_ranking', $range_args ) ); ?>">
				<span class="dashicons dashicons-download"></span> <?php esc_html_e( 'Export CSV', 'karks-crm' ); ?>
			</a>
		</div>

		<table class="kcrm-front-table">
			<thead>
				<tr>
					<th>#</th>
					<th><?php esc_html_e( 'Customer', 'karks-crm' ); ?></th>
					<th><?php esc_html_e( 'Revenue', 'karks-crm' ); ?></th>
					<th><?php esc_html_e( 'Net Service Revenue', 'karks-crm' ); ?></th>
					<th><?php esc_html_e( '% of Total', 'karks-crm' ); ?></th>
					<th><?php esc_html_e( 'Outstanding', 'karks-crm' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $rows ) ) : ?>
					<tr><td colspan="6"><?php esc_html_e( 'No customer revenue found for this range.', 'karks-crm' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $i => $row ) : ?>
					<tr>
						<td><?php echo esc_html( $i + 1 ); ?></td>
						<td><a href="<?php echo esc_url( $this->customer_report_url( $row['customer']->id, $range_args ) ); ?>"><?php echo esc_html( $row['customer']->company_name ); ?></a></td>
						<td><?php echo esc_html( $this->money( $row['revenue'] ) ); ?></td>
						<td><?php echo esc_html( $this->money( $row['net'] ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $row['share'], 1 ) . '%' ); ?></td>
						<td><?php echo esc_html( $this->money( $row['balance'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/** A single customer's report, keeping the current date range (which needs a nav nonce to be honored -- see resolve_date_range()). */
	private function customer_report_url( $customer_id, array $range_args ) {
		return $this->screen_url( $this->nav_nonce_args( array_merge( array( 'view' => 'customer', 'customer_id' => (int) $customer_id ), array_filter( $range_args ) ) ) );
	}

	/**
	 * Top-level customers ranked by payments received in the date range,
	 * with each Job's payments rolled up into its parent (same as the
	 * single-customer report's total). Customers with no revenue in range
	 * are left out. Shared by render_customer_ranking() and the CSV export
	 * so the two can't drift.
	 *
	 * @return array List of [ 'customer', 'revenue' (gross), 'net' (minus reimbursed expenses), 'share' (% of total), 'balance' (outstanding, incl. Jobs) ], highest revenue first.
	 */
	private function customer_ranking_rows( $company_id, $date_from, $date_to ) {
		$totals = KCRM_Payment::totals_by_customer_for_company( $company_id, $date_from, $date_to );
		if ( empty( $totals ) ) {
			return array();
		}
		$reimbursed_by_customer = KCRM_Payment::reimbursed_by_customer_for_company( $company_id, $date_from, $date_to );

		$customers = array();
		foreach ( KCRM_Customer::for_company( $company_id ) as $customer ) {
			$customers[ (int) $customer->id ] = $customer;
		}

		// Payments on a since-deleted customer (or a Job whose parent is gone) have nowhere to roll up to, so they're skipped.
		$revenue    = array();
		$reimbursed = array();
		foreach ( $totals as $customer_id => $amount ) {
			if ( ! isset( $customers[ $customer_id ] ) ) {
				continue;
			}
			$top_id = $customers[ $customer_id ]->parent_customer_id ? (int) $customers[ $customer_id ]->parent_customer_id : $customer_id;
			if ( ! isset( $customers[ $top_id ] ) ) {
				continue;
			}
			$revenue[ $top_id ]    = ( $revenue[ $top_id ] ?? 0.0 ) + $amount;
			$reimbursed[ $top_id ] = ( $reimbursed[ $top_id ] ?? 0.0 ) + ( $reimbursed_by_customer[ $customer_id ] ?? 0.0 );
		}

		$revenue = array_filter(
			$revenue,
			static function ( $amount ) {
				return $amount > 0.004;
			}
		);
		if ( empty( $revenue ) ) {
			return array();
		}

		$grand_total = array_sum( $revenue );
		$balances    = KCRM_Customer::balances_for_top_level( array_values( array_intersect_key( $customers, $revenue ) ) );

		$rows = array();
		foreach ( $revenue as $customer_id => $amount ) {
			$rows[] = array(
				'customer' => $customers[ $customer_id ],
				'revenue'  => round( $amount, 2 ),
				'net'      => round( $amount - ( $reimbursed[ $customer_id ] ?? 0.0 ), 2 ),
				'share'    => $amount / $grand_total * 100,
				'balance'  => $balances[ $customer_id ] ?? 0.0,
			);
		}

		usort(
			$rows,
			static function ( $a, $b ) {
				return ( $b['revenue'] <=> $a['revenue'] ) ?: strcasecmp( $a['customer']->company_name, $b['customer']->company_name );
			}
		);

		return $rows;
	}

	private function render_aging_report( $company_id ) {
		$rows          = $this->aging_rows( $company_id );
		$bucket_labels = $this->aging_bucket_labels();

		$totals = array_fill_keys( array_keys( $bucket_labels ), 0.0 );
		foreach ( $rows as $row ) {
			$totals[ $row['bucket'] ] += $row['balance'];
		}
		?>
		<div class="kcrm-dashboard-cards">
			<?php foreach ( $bucket_labels as $key => $label ) : ?>
				<div class="kcrm-card">
					<span class="kcrm-card-number"><?php echo esc_html( $this->money( $totals[ $key ] ) ); ?></span>
					<span class="kcrm-card-label"><?php echo esc_html( $label ); ?></span>
				</div>
			<?php endforeach; ?>
		</div>

		<div class="kcrm-button-group">
			<a class="kcrm-button kcrm-button-primary" href="<?php echo esc_url( $this->export_url( 'aging' ) ); ?>">
				<span class="dashicons dashicons-download"></span> <?php esc_html_e( 'Export CSV', 'karks-crm' ); ?>
			</a>
		</div>

		<table class="kcrm-front-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Invoice #', 'karks-crm' ); ?></th>
					<th><?php esc_html_e( 'Customer', 'karks-crm' ); ?></th>
					<th><?php esc_html_e( 'Due Date', 'karks-crm' ); ?></th>
					<th><?php esc_html_e( 'Days Overdue', 'karks-crm' ); ?></th>
					<th><?php esc_html_e( 'Bucket', 'karks-crm' ); ?></th>
					<th><?php esc_html_e( 'Balance Due', 'karks-crm' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $rows ) ) : ?>
					<tr><td colspan="6"><?php esc_html_e( 'No outstanding invoices.', 'karks-crm' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<td><a href="<?php echo esc_url( KCRM_Front::endpoint_url( 'invoices', array( 'view' => 'edit', 'id' => $row['invoice']->id ) ) ); ?>"><?php echo esc_html( $row['invoice']->invoice_number ); ?></a></td>
						<td><?php echo esc_html( $row['customer_name'] ); ?></td>
						<td><?php echo esc_html( $row['invoice']->due_date ); ?></td>
						<td><?php echo esc_html( max( 0, $row['days_overdue'] ) ); ?></td>
						<td><?php echo esc_html( $bucket_labels[ $row['bucket'] ] ); ?></td>
						<td><?php echo esc_html( $this->money( $row['balance'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	private function aging_bucket_labels() {
		return array(
			'current'  => __( 'Current', 'karks-crm' ),
			'b1_30'    => __( '1-30 Days', 'karks-crm' ),
			'b31_60'   => __( '31-60 Days', 'karks-crm' ),
			'b61_90'   => __( '61-90 Days', 'karks-crm' ),
			'b90_plus' => __( '90+ Days', 'karks-crm' ),
		);
	}

	/**
	 * Every open/partially-paid invoice for the company with a balance still
	 * due, bucketed by how many days past its due date it is (no due date
	 * counts as "Current" -- not yet overdue). Shared by render_aging_report()
	 * and the CSV export so the two can't drift.
	 *
	 * @return array List of [ 'invoice', 'customer_name', 'balance', 'days_overdue', 'bucket' ], most overdue first.
	 */
	private function aging_rows( $company_id ) {
		$invoices = KCRM_Invoice::for_company_with_statuses( $company_id, array( KCRM_Invoice::STATUS_OPEN, KCRM_Invoice::STATUS_PARTIAL ), 'due_date ASC, id ASC' );
		$today    = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- only used for a day-granularity diff against due_date, timezone precision doesn't matter here.
		$balances = KCRM_Invoice::balances_for( $invoices );
		$customers = KCRM_Customer::find_many( wp_list_pluck( $invoices, 'customer_id' ) );

		$rows = array();
		foreach ( $invoices as $invoice ) {
			$balance = $balances[ (int) $invoice->id ];
			if ( $balance <= 0.004 ) {
				continue;
			}

			$days_overdue = 0;
			if ( $invoice->due_date ) {
				$days_overdue = (int) floor( ( $today - strtotime( $invoice->due_date ) ) / DAY_IN_SECONDS );
			}

			if ( $days_overdue <= 0 ) {
				$bucket = 'current';
			} elseif ( $days_overdue <= 30 ) {
				$bucket = 'b1_30';
			} elseif ( $days_overdue <= 60 ) {
				$bucket = 'b31_60';
			} elseif ( $days_overdue <= 90 ) {
				$bucket = 'b61_90';
			} else {
				$bucket = 'b90_plus';
			}

			$customer = $customers[ (int) $invoice->customer_id ] ?? null;

			$rows[] = array(
				'invoice'       => $invoice,
				'customer_name' => $customer ? KCRM_Customer::display_name( $customer ) : '',
				'balance'       => $balance,
				'days_overdue'  => $days_overdue,
				'bucket'        => $bucket,
			);
		}

		usort(
			$rows,
			static function ( $a, $b ) {
				return $b['days_overdue'] <=> $a['days_overdue'];
			}
		);

		return $rows;
	}

	/**
	 * Builds a nonce-protected admin-post URL to handle_csv_export(). Also
	 * carries a nav nonce -- the export re-reads its date range through
	 * resolve_date_range(), which ignores range args without one and would
	 * otherwise silently export This Year whatever range was on screen.
	 */
	private function export_url( $report, array $args = array() ) {
		$url = add_query_arg(
			$this->nav_nonce_args(
				array_merge(
					array(
						'action' => 'kcrm_export_report_csv',
						'report' => $report,
					),
					array_filter( $args )
				)
			),
			admin_url( 'admin-post.php' )
		);
		return wp_nonce_url( $url, 'kcrm_export_report_csv' );
	}

	/**
	 * Nonce-protected admin-post URL for the Open Balance PDF/CSV export
	 * buttons -- same target (KCRM_Customers_Controller::handle_open_balance_pdf()/
	 * _csv()) as the Customers screen's own export links, since this screen
	 * isn't part of that class hierarchy and can't call the protected copy there.
	 */
	private function open_balance_export_url( $customer_id, $format ) {
		$url = add_query_arg(
			array(
				'action'      => 'kcrm_export_customer_open_balance_' . $format,
				'customer_id' => $customer_id,
			),
			admin_url( 'admin-post.php' )
		);
		return wp_nonce_url( $url, 'kcrm_export_open_balance_' . $customer_id );
	}

	/**
	 * admin-post handler: streams a CSV download for one of the three
	 * reports. Registered once (in KCRM_Front) regardless of which report
	 * card's export link pointed here.
	 */
	public function handle_csv_export() {
		if ( ! current_user_can( KCRM_CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'karks-crm' ) );
		}
		check_admin_referer( 'kcrm_export_report_csv' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce already verified above via check_admin_referer().
		$report  = isset( $_GET['report'] ) ? sanitize_key( wp_unslash( $_GET['report'] ) ) : '';
		$company = KCRM_Company::find( $this->current_company_id() );

		if ( ! $company || ! in_array( $report, array( 'revenue', 'customer', 'customer_ranking', 'aging' ), true ) ) {
			wp_die( esc_html__( 'Invalid report.', 'karks-crm' ) );
		}

		if ( 'revenue' === $report ) {
			$this->export_revenue_csv( $company );
		} elseif ( 'customer' === $report ) {
			$this->export_customer_csv( $company );
		} elseif ( 'customer_ranking' === $report ) {
			$this->export_customer_ranking_csv( $company );
		} else {
			$this->export_aging_csv( $company );
		}
	}

	private function send_csv_headers( $filename ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename . '-' . gmdate( 'Y-m-d' ) ) . '.csv"' );
	}

	private function export_revenue_csv( $company ) {
		list( , $date_from, $date_to ) = $this->resolve_date_range( 'kcrm_rev', 'this_year' );
		$payments = KCRM_Payment::for_company( $company->id, $date_from, $date_to );

		$this->send_csv_headers( 'revenue-report-' . $company->name );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming a CSV download to php://output, not a real file; WP_Filesystem has no equivalent.
		$out = fopen( 'php://output', 'w' );
		$this->put_csv( $out, array( __( 'Date', 'karks-crm' ), __( 'Customer', 'karks-crm' ), __( 'Invoice #', 'karks-crm' ), __( 'Amount', 'karks-crm' ), __( 'Reimbursed Expenses', 'karks-crm' ), __( 'Net Service Revenue', 'karks-crm' ), __( 'Method', 'karks-crm' ) ) );

		$csv_customers  = KCRM_Customer::find_many( wp_list_pluck( $payments, 'customer_id' ) );
		$csv_invoices   = KCRM_Invoice::find_many( wp_list_pluck( $payments, 'invoice_id' ) );
		$csv_reimbursed = KCRM_Payment::reimbursed_amounts( $payments );

		foreach ( $payments as $payment ) {
			$customer = $csv_customers[ (int) $payment->customer_id ] ?? null;
			$invoice  = $csv_invoices[ (int) $payment->invoice_id ] ?? null;
			$this->put_csv(
				$out,
				array(
					$payment->payment_date,
					$customer ? KCRM_Customer::display_name( $customer ) : '',
					$invoice ? $invoice->invoice_number : '',
					number_format( (float) $payment->amount, 2, '.', '' ),
					number_format( $csv_reimbursed[ (int) $payment->id ] ?? 0.0, 2, '.', '' ),
					number_format( (float) $payment->amount - ( $csv_reimbursed[ (int) $payment->id ] ?? 0.0 ), 2, '.', '' ),
					$payment->method,
				)
			);
		}

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closing the php://output stream handle opened above, not a real file.
		exit;
	}

	private function export_customer_csv( $company ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce already verified in handle_csv_export().
		$customer_id = isset( $_GET['customer_id'] ) ? absint( $_GET['customer_id'] ) : 0;
		$customer    = $customer_id ? KCRM_Customer::find( $customer_id ) : null;

		if ( ! $customer || (int) $customer->company_id !== (int) $company->id ) {
			wp_die( esc_html__( 'Customer not found.', 'karks-crm' ) );
		}

		list( , $date_from, $date_to ) = $this->resolve_date_range( 'kcrm_cust', 'this_year' );
		$job_ids  = wp_list_pluck( KCRM_Customer::jobs_for( $customer_id ), 'id' );
		$ids      = array_merge( array( $customer_id ), $job_ids );
		$payments = KCRM_Payment::for_customers( $ids, 0, 0, $date_from, $date_to );

		$this->send_csv_headers( 'customer-report-' . KCRM_Customer::display_name( $customer ) );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming a CSV download to php://output, not a real file; WP_Filesystem has no equivalent.
		$out = fopen( 'php://output', 'w' );
		$this->put_csv( $out, array( __( 'Date', 'karks-crm' ), __( 'Invoice #', 'karks-crm' ), __( 'Amount', 'karks-crm' ), __( 'Reimbursed Expenses', 'karks-crm' ), __( 'Net Service Revenue', 'karks-crm' ), __( 'Method', 'karks-crm' ), __( 'Note', 'karks-crm' ) ) );

		$csv_invoices   = KCRM_Invoice::find_many( wp_list_pluck( $payments, 'invoice_id' ) );
		$csv_reimbursed = KCRM_Payment::reimbursed_amounts( $payments );

		foreach ( $payments as $payment ) {
			$invoice = $csv_invoices[ (int) $payment->invoice_id ] ?? null;
			$this->put_csv(
				$out,
				array(
					$payment->payment_date,
					$invoice ? $invoice->invoice_number : '',
					number_format( (float) $payment->amount, 2, '.', '' ),
					number_format( $csv_reimbursed[ (int) $payment->id ] ?? 0.0, 2, '.', '' ),
					number_format( (float) $payment->amount - ( $csv_reimbursed[ (int) $payment->id ] ?? 0.0 ), 2, '.', '' ),
					$payment->method,
					$payment->note,
				)
			);
		}

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closing the php://output stream handle opened above, not a real file.
		exit;
	}

	private function export_customer_ranking_csv( $company ) {
		list( , $date_from, $date_to ) = $this->resolve_date_range( 'kcrm_cust', 'this_year' );
		$rows = $this->customer_ranking_rows( $company->id, $date_from, $date_to );

		$this->send_csv_headers( 'customer-revenue-ranking-' . $company->name );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming a CSV download to php://output, not a real file; WP_Filesystem has no equivalent.
		$out = fopen( 'php://output', 'w' );
		$this->put_csv( $out, array( __( 'Rank', 'karks-crm' ), __( 'Customer', 'karks-crm' ), __( 'Revenue', 'karks-crm' ), __( 'Net Service Revenue', 'karks-crm' ), __( '% of Total', 'karks-crm' ), __( 'Outstanding', 'karks-crm' ) ) );

		foreach ( $rows as $i => $row ) {
			$this->put_csv(
				$out,
				array(
					$i + 1,
					$row['customer']->company_name,
					number_format( $row['revenue'], 2, '.', '' ),
					number_format( $row['net'], 2, '.', '' ),
					number_format( $row['share'], 1, '.', '' ),
					number_format( $row['balance'], 2, '.', '' ),
				)
			);
		}

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closing the php://output stream handle opened above, not a real file.
		exit;
	}

	private function export_aging_csv( $company ) {
		$rows = $this->aging_rows( $company->id );
		$bucket_labels = $this->aging_bucket_labels();

		$this->send_csv_headers( 'aging-report-' . $company->name );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming a CSV download to php://output, not a real file; WP_Filesystem has no equivalent.
		$out = fopen( 'php://output', 'w' );
		$this->put_csv( $out, array( __( 'Invoice #', 'karks-crm' ), __( 'Customer', 'karks-crm' ), __( 'Due Date', 'karks-crm' ), __( 'Days Overdue', 'karks-crm' ), __( 'Bucket', 'karks-crm' ), __( 'Balance Due', 'karks-crm' ) ) );

		foreach ( $rows as $row ) {
			$this->put_csv(
				$out,
				array(
					$row['invoice']->invoice_number,
					$row['customer_name'],
					$row['invoice']->due_date,
					max( 0, $row['days_overdue'] ),
					$bucket_labels[ $row['bucket'] ],
					number_format( $row['balance'], 2, '.', '' ),
				)
			);
		}

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closing the php://output stream handle opened above, not a real file.
		exit;
	}
}
