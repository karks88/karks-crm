<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class KCRM_Invoice_Item extends KCRM_Model_Base {

	public static function table() {
		return KCRM_DB::invoice_items();
	}

	protected static function columns() {
		return array(
			'invoice_id'  => '%d',
			'service_id'  => '%d',
			'description' => '%s',
			'type'        => '%s',
			'quantity'    => '%f',
			'rate'        => '%f',
			'amount'      => '%f',
			'is_taxable'  => '%d',
			'is_reimbursable' => '%d',
			'sort_order'  => '%d',
		);
	}

	public static function for_invoice( $invoice_id ) {
		return self::where( array( 'invoice_id' => $invoice_id ), 'sort_order ASC, id ASC' );
	}

	/**
	 * Share of each invoice's total that is reimbursable expenses (pass-through
	 * costs billed back to the client), for splitting payments into service
	 * revenue vs. reimbursements -- see KCRM_Payment::reimbursed_amounts().
	 * Computed against the invoice total, so tax on a taxable expense line
	 * counts as part of the expense, the same way recalculate_totals() taxes it.
	 * One grouped query for any number of invoices.
	 *
	 * @return array<int,float> invoice_id => ratio in 0..1. Invoices with no reimbursable items are simply absent (treat as 0.0).
	 */
	public static function reimbursable_ratios_for_invoices( array $invoice_ids ) {
		global $wpdb;

		$invoice_ids = array_unique( array_filter( array_map( 'absint', $invoice_ids ) ) );
		if ( empty( $invoice_ids ) ) {
			return array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $invoice_ids ), '%d' ) );
		$sql          = 'SELECT it.invoice_id, inv.total, inv.tax_rate, SUM(it.amount) AS expense, SUM(CASE WHEN it.is_taxable = 1 THEN it.amount ELSE 0 END) AS taxable_expense'
			. ' FROM %i it INNER JOIN %i inv ON inv.id = it.invoice_id'
			. ' WHERE it.is_reimbursable = 1 AND it.invoice_id IN (' . $placeholders . ')'
			. ' GROUP BY it.invoice_id, inv.total, inv.tax_rate';

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql is a %i/%d placeholder template ($placeholders is only repeated %d syntax, its count matches count( $invoice_ids )); query text and args are passed to $wpdb->prepare() on this line.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( array( self::table(), KCRM_DB::invoices() ), $invoice_ids ) ) );

		$ratios = array();
		foreach ( $rows as $row ) {
			$total = (float) $row->total;
			if ( $total <= 0 ) {
				continue;
			}
			$expense = (float) $row->expense + round( (float) $row->taxable_expense * ( (float) $row->tax_rate / 100 ), 2 );
			$ratio   = max( 0.0, min( 1.0, $expense / $total ) );
			if ( $ratio > 0 ) {
				$ratios[ (int) $row->invoice_id ] = $ratio;
			}
		}
		return $ratios;
	}

	public static function delete_for_invoice( $invoice_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table CRUD helper; $wpdb->delete() already escapes values.
		return $wpdb->delete( self::table(), array( 'invoice_id' => $invoice_id ), array( '%d' ) );
	}
}
