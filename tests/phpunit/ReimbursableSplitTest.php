<?php
/**
 * Reimbursable expenses (pass-through costs billed back to a client) are
 * flagged per line item, and Reports split each payment between service
 * revenue and reimbursements in the same proportion as its invoice --
 * see KCRM_Invoice_Item::reimbursable_ratios_for_invoices() and
 * KCRM_Payment::reimbursed_amounts(). Gross totals are never changed.
 */
class ReimbursableSplitTest extends WP_UnitTestCase {

	private $company_id;
	private $customer_id;

	public function set_up() {
		parent::set_up();
		$this->company_id  = KCRM_Company::create( array( 'name' => 'Split Co' ) );
		$this->customer_id = KCRM_Customer::create(
			array(
				'company_id'   => $this->company_id,
				'company_name' => 'Client',
			)
		);
	}

	/**
	 * @param array $items    List of [ amount, is_reimbursable, is_taxable ].
	 * @param float $tax_rate Percent.
	 * @return int Invoice id, with totals recalculated.
	 */
	private function make_invoice( array $items, $tax_rate = 0.0 ) {
		$invoice_id = KCRM_Invoice::create(
			array(
				'company_id'  => $this->company_id,
				'customer_id' => $this->customer_id,
				'status'      => KCRM_Invoice::STATUS_OPEN,
				'issue_date'  => '2026-12-01',
				'tax_rate'    => $tax_rate,
			)
		);
		foreach ( $items as $i => $item ) {
			KCRM_Invoice_Item::insert(
				array(
					'invoice_id'      => $invoice_id,
					'description'     => 'Line ' . $i,
					'type'            => KCRM_Service::TYPE_PROJECT,
					'quantity'        => 1,
					'rate'            => $item[0],
					'amount'          => $item[0],
					'is_reimbursable' => $item[1],
					'is_taxable'      => $item[2] ?? 0,
					'sort_order'      => $i,
				)
			);
		}
		KCRM_Invoice::recalculate_totals( $invoice_id );
		return $invoice_id;
	}

	private function pay( $invoice_id, $amount ) {
		KCRM_Payment::create(
			array(
				'invoice_id'   => $invoice_id,
				'customer_id'  => $this->customer_id,
				'company_id'   => $this->company_id,
				'amount'       => $amount,
				'payment_date' => '2026-12-05',
				'method'       => 'Check',
			)
		);
	}

	public function test_fully_reimbursable_invoice_is_all_expense() {
		$invoice_id = $this->make_invoice( array( array( 14.98, 1 ) ) );
		$this->pay( $invoice_id, 14.98 );

		$this->assertEqualsWithDelta( 1.0, KCRM_Invoice_Item::reimbursable_ratios_for_invoices( array( $invoice_id ) )[ $invoice_id ], 0.0001 );
		$this->assertEqualsWithDelta( 14.98, KCRM_Payment::reimbursed_total_for_company( $this->company_id ), 0.001 );
		$this->assertEqualsWithDelta( 14.98, KCRM_Payment::total_for_company( $this->company_id ), 0.001, 'gross revenue must be unchanged' );
	}

	public function test_partial_payment_on_mixed_invoice_is_pro_rated() {
		// $300 labor + $100 software = $400; a $200 payment is 25% software.
		$invoice_id = $this->make_invoice( array( array( 300, 0 ), array( 100, 1 ) ) );
		$this->pay( $invoice_id, 200 );

		$payments = KCRM_Payment::for_invoice( $invoice_id );
		$this->assertEqualsWithDelta( 50.0, array_sum( KCRM_Payment::reimbursed_amounts( $payments ) ), 0.001 );

		$by_customer = KCRM_Payment::reimbursed_by_customer_for_company( $this->company_id );
		$this->assertEqualsWithDelta( 50.0, $by_customer[ $this->customer_id ], 0.001 );
	}

	public function test_tax_on_a_taxable_expense_line_counts_as_expense() {
		// $100 labor (untaxed) + $100 software taxed at 10% = $210; $110 of it is expense.
		$invoice_id = $this->make_invoice( array( array( 100, 0, 0 ), array( 100, 1, 1 ) ), 10 );
		$this->pay( $invoice_id, 210 );

		$this->assertEqualsWithDelta( 110.0, KCRM_Payment::reimbursed_total_for_company( $this->company_id ), 0.001 );
	}

	public function test_invoice_without_expenses_has_no_reimbursed_amount() {
		$invoice_id = $this->make_invoice( array( array( 500, 0 ) ) );
		$this->pay( $invoice_id, 500 );

		$this->assertSame( array(), KCRM_Invoice_Item::reimbursable_ratios_for_invoices( array( $invoice_id ) ) );
		$this->assertSame( array(), KCRM_Payment::reimbursed_amounts( KCRM_Payment::for_invoice( $invoice_id ) ) );
	}

	public function test_zero_total_invoice_does_not_divide_by_zero() {
		// An expense fully offset by a discount line.
		$invoice_id = $this->make_invoice( array( array( 50, 1 ), array( -50, 0 ) ) );

		$this->assertSame( array(), KCRM_Invoice_Item::reimbursable_ratios_for_invoices( array( $invoice_id ) ) );
	}

	public function test_monthly_totals_report_reimbursed_alongside_gross() {
		$invoice_id = $this->make_invoice( array( array( 300, 0 ), array( 100, 1 ) ) );
		KCRM_Payment::create(
			array(
				'invoice_id'   => $invoice_id,
				'customer_id'  => $this->customer_id,
				'company_id'   => $this->company_id,
				'amount'       => 400,
				'payment_date' => current_time( 'Y-m-d' ),
				'method'       => 'Check',
			)
		);

		$months = KCRM_Payment::monthly_totals_for_company( $this->company_id, 1 );
		$this->assertEqualsWithDelta( 400.0, $months[0]['total'], 0.001 );
		$this->assertEqualsWithDelta( 100.0, $months[0]['reimbursed'], 0.001 );
	}

	public function test_company_transfer_round_trips_the_flag() {
		$original_user = get_current_user_id();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		KCRM_Service::create(
			array(
				'company_id'      => $this->company_id,
				'name'            => 'Software Purchase',
				'type'            => KCRM_Service::TYPE_PROJECT,
				'is_reimbursable' => 1,
			)
		);
		$this->make_invoice( array( array( 300, 0 ), array( 100, 1 ) ) );

		$result = KCRM_Company_Transfer::import( KCRM_Company_Transfer::export( $this->company_id ) );
		wp_set_current_user( $original_user );

		$this->assertIsArray( $result );
		$services = KCRM_Service::for_company( $result['company_id'] );
		$this->assertSame( 1, (int) $services[0]->is_reimbursable );

		$invoices = KCRM_Invoice::for_company( $result['company_id'] );
		$flags    = wp_list_pluck( KCRM_Invoice_Item::for_invoice( $invoices[0]->id ), 'is_reimbursable' );
		$this->assertSame( array( 0, 1 ), array_map( 'intval', $flags ) );
	}
}
