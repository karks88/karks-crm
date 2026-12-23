<?php
/**
 * Extra attachments on the invoice email (KCRM_Invoices_Controller): the
 * kcrm_invoice_email_attachments filter's entries are validated, only slugs
 * it actually offers for this invoice are ever generated, a failed generate
 * stops the send, and duplicate filenames can't overwrite each other.
 */
class InvoiceEmailAttachmentsTest extends WP_UnitTestCase {

	private $screen;
	private $invoice;

	public function set_up() {
		parent::set_up();
		$this->screen = new KCRM_Front_Invoices();

		$company_id  = KCRM_Company::create( array( 'name' => 'Attachments Test Co' ) );
		$customer_id = KCRM_Customer::create( array( 'company_id' => $company_id, 'company_name' => 'Attachments Customer' ) );
		$invoice_id  = KCRM_Invoice::create(
			array(
				'company_id'     => $company_id,
				'customer_id'    => $customer_id,
				'invoice_number' => 'ATT-1',
				'issue_date'     => '2026-12-01',
			)
		);
		$this->invoice = KCRM_Invoice::find( $invoice_id );
	}

	public function tear_down() {
		remove_all_filters( 'kcrm_invoice_email_attachments' );
		unset( $_POST['email_attachments'] );
		parent::tear_down();
	}

	private function call( $method, ...$args ) {
		$ref = new ReflectionMethod( KCRM_Invoices_Controller::class, $method );
		$ref->setAccessible( true );
		return $ref->invoke( $ref->isStatic() ? null : $this->screen, ...$args );
	}

	private function offer( array $options ) {
		add_filter(
			'kcrm_invoice_email_attachments',
			function ( $existing ) use ( $options ) {
				return array_merge( $existing, $options );
			}
		);
	}

	public function test_invoice_emails_table_has_attachments_column() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- test-only schema introspection, not request-time data access.
		$columns = $wpdb->get_col( $wpdb->prepare( 'DESCRIBE %i', KCRM_DB::invoice_emails() ), 0 );
		$this->assertContains( 'attachments', $columns );
	}

	public function test_malformed_options_are_dropped() {
		$this->offer(
			array(
				'good'        => array( 'label' => 'Good', 'generate' => '__return_null' ),
				'no_label'    => array( 'generate' => '__return_null' ),
				'no_generate' => array( 'label' => 'No generate' ),
				'bad_generate' => array( 'label' => 'Bad', 'generate' => 'not_a_real_function_kcrm' ),
				'not_array'   => 'Nope',
			)
		);

		$options = $this->call( 'email_attachment_options', $this->invoice, null );
		$this->assertSame( array( 'good' ), array_keys( $options ) );
		$this->assertFalse( $options['good']['checked'] );
	}

	public function test_only_ticked_and_offered_slugs_are_generated() {
		$this->offer(
			array(
				'ticked'   => array( 'label' => 'Ticked', 'generate' => function () { return array( 'filename' => 'ticked.pdf', 'bytes' => 'PDF1' ); } ),
				'unticked' => array( 'label' => 'Unticked', 'generate' => function () { return array( 'filename' => 'unticked.pdf', 'bytes' => 'PDF2' ); } ),
			)
		);
		// "forged" was never offered by the filter for this invoice.
		$_POST['email_attachments'] = array( 'ticked', 'forged' );

		$files = $this->call( 'generated_email_attachments', $this->invoice, null );
		$this->assertSame( array( 'ticked.pdf' ), wp_list_pluck( $files, 'filename' ) );
		$this->assertSame( 4, $files[0]['size'] );
	}

	public function test_failed_generate_aborts() {
		$this->offer( array( 'broken' => array( 'label' => 'Broken', 'generate' => '__return_null' ) ) );
		$_POST['email_attachments'] = array( 'broken' );

		$this->assertNull( $this->call( 'generated_email_attachments', $this->invoice, null ) );
	}

	public function test_nothing_ticked_generates_nothing() {
		$this->offer( array( 'never' => array( 'label' => 'Never', 'generate' => function () { throw new Exception( 'should not run' ); } ) ) );

		$this->assertSame( array(), $this->call( 'generated_email_attachments', $this->invoice, null ) );
	}

	public function test_duplicate_filenames_get_numbered_suffixes() {
		$written = array( '/tmp/x/INV-1.pdf', '/tmp/x/report.pdf' );

		$this->assertSame( 'report-2.pdf', $this->call( 'unique_attachment_filename', 'report.pdf', $written ) );
		$this->assertSame( 'REPORT-2.pdf', $this->call( 'unique_attachment_filename', 'REPORT.pdf', $written ), 'clashes are case-insensitive; the original casing is kept' );
		$this->assertSame( 'report-3.pdf', $this->call( 'unique_attachment_filename', 'report.pdf', array_merge( $written, array( '/tmp/x/report-2.pdf' ) ) ) );
		$this->assertSame( 'notes.txt', $this->call( 'unique_attachment_filename', 'notes.txt', $written ) );
		$this->assertSame( 'attachment', $this->call( 'unique_attachment_filename', '', $written ) );
	}
}
