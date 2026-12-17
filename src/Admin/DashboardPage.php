<?php
/**
 * Profit dashboard: reads as a profit statement.
 * Hero = profit bridge (revenue → net profit waterfall); detail = P&L table with comparison.
 *
 * @package Marginly
 */

namespace Marginly\Admin;

use Marginly\Finance\Decimal;
use Marginly\Reports\ReportService;
use Marginly\Security\Capabilities as Caps;

defined( 'ABSPATH' ) || exit;

final class DashboardPage {

	private static function f( ?Decimal $d ): float {
		return null === $d ? 0.0 : (float) $d->round( 2 ); // Chart drawing only.
	}

	public static function render(): void {
		if ( ! current_user_can( Caps::VIEW ) ) {
			wp_die( esc_html__( 'You do not have permission to view profit reports.', 'marginly-profit-analytics' ) );
		}
		$f   = View::filters();
		$cur = $f['currency'];
		$opt = array( 'refund_mode' => $f['refund_mode'], 'complete_only' => $f['complete_only'] );
		$m   = ReportService::summary( $f['after'], $f['before'], $cur, $opt );
		$p   = ReportService::summary( $f['prev_after'], $f['prev_before'], $cur, $opt );

		$m['other_variable'] = $m['variable_business_expenses']->sub( $m['advertising_expenses'] );
		$p['other_variable'] = $p['variable_business_expenses']->sub( $p['advertising_expenses'] );
		$m['ship_other']     = $m['net_shipping_income']->add( $m['other_income'] );

		echo '<div class="wrap marginly-app marginly-dash">';
		self::toolbar( $f );

		if ( 0 === $m['orders'] && $m['net_revenue']->is_zero() ) {
			echo '<div class="marginly-d-empty"><h2>' . esc_html__( 'No eligible orders in this period', 'marginly-profit-analytics' ) . '</h2><p>' . esc_html__( 'Pick a longer period above, or check which order statuses count as sales in Settings.', 'marginly-profit-analytics' ) . '</p></div></div>';
			return;
		}

		self::context_line( $f, $m );
		self::bridge( $m, $p, $cur );

		echo '<div class="marginly-d-row">';
		self::trend( $f, $cur, $opt );
		self::where_it_goes( $m, $cur );
		echo '</div>';

		self::orders_strip( $m, $p, $cur, $f );

		$products = ReportService::products( $f + array( 'group' => 'variation' ) );
		$top      = array_slice( array_values( array_filter( $products, static fn( $r ) => 0 === (int) $r['missing_lines'] && ! $r['m']['gross_profit']->is_negative() ) ), 0, 8 );
		$loss     = array_slice( array_reverse( array_values( array_filter( $products, static fn( $r ) => $r['m']['gross_profit']->is_negative() ) ) ), 0, 8 );
		echo '<div class="marginly-d-row marginly-d-row-even">';
		self::product_list( __( 'Most profitable products', 'marginly-profit-analytics' ), $top, $cur, __( 'No products with complete costs sold in this period.', 'marginly-profit-analytics' ), false );
		self::product_list( __( 'Products losing money', 'marginly-profit-analytics' ), $loss, $cur, __( 'Nothing sold at a loss in this period.', 'marginly-profit-analytics' ), true );
		echo '</div>';

		self::statement( $m, $p, $cur, $f );
		echo '</div>';
	}

	/* -------------------------------------------------------------- Toolbar */

	private static function toolbar( array $f ): void {
		$base    = array(
			'page'          => 'marginly',
			'currency'      => $f['currency'],
			'refund_mode'   => $f['refund_mode'],
			'complete_only' => $f['complete_only'] ? 1 : null,
		);
		$presets = array(
			'last_7_days'  => __( '7 days', 'marginly-profit-analytics' ),
			'last_30_days' => __( '30 days', 'marginly-profit-analytics' ),
			'this_month'   => __( 'This month', 'marginly-profit-analytics' ),
			'last_month'   => __( 'Last month', 'marginly-profit-analytics' ),
			'this_year'    => __( 'This year', 'marginly-profit-analytics' ),
		);
		echo '<header class="marginly-d-head"><h1>' . esc_html__( 'Profit', 'marginly-profit-analytics' ) . '</h1><nav class="marginly-d-periods" aria-label="' . esc_attr__( 'Reporting period', 'marginly-profit-analytics' ) . '">';
		foreach ( $presets as $k => $label ) {
			$url = add_query_arg( array_filter( $base + array( 'range' => $k ), static fn( $v ) => null !== $v ), admin_url( 'admin.php' ) );
			echo '<a href="' . esc_url( $url ) . '"' . ( $f['preset'] === $k ? ' aria-current="true"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';

		// Options popover: custom dates, currency, refund dating, completeness.
		echo '<details class="marginly-d-options"' . ( 'custom' === $f['preset'] ? ' open' : '' ) . '><summary>' . esc_html( 'custom' === $f['preset'] ? __( 'Custom dates', 'marginly-profit-analytics' ) : __( 'More options', 'marginly-profit-analytics' ) ) . '</summary><form method="get"><input type="hidden" name="page" value="marginly"><input type="hidden" name="range" value="custom">';
		echo '<label>' . esc_html__( 'From', 'marginly-profit-analytics' ) . '<input type="date" name="after" value="' . esc_attr( $f['after'] ) . '"></label><label>' . esc_html__( 'To', 'marginly-profit-analytics' ) . '<input type="date" name="before" value="' . esc_attr( $f['before'] ) . '"></label>';
		$currencies = ReportService::currencies();
		echo '<label>' . esc_html__( 'Currency', 'marginly-profit-analytics' ) . '<select name="currency">';
		foreach ( $currencies as $c ) {
			echo '<option' . selected( $f['currency'], $c, false ) . '>' . esc_html( $c ) . '</option>';
		}
		echo '</select></label>';
		echo '<label>' . esc_html__( 'Count refunds on', 'marginly-profit-analytics' ) . '<select name="refund_mode"><option value="refund"' . selected( $f['refund_mode'], 'refund', false ) . '>' . esc_html__( 'the day they were refunded', 'marginly-profit-analytics' ) . '</option><option value="order"' . selected( $f['refund_mode'], 'order', false ) . '>' . esc_html__( 'the original order date', 'marginly-profit-analytics' ) . '</option></select></label>';
		echo '<label class="marginly-d-check"><input type="checkbox" name="complete_only" value="1"' . checked( $f['complete_only'], true, false ) . '> ' . esc_html__( 'Only orders where every product has a cost', 'marginly-profit-analytics' ) . '</label>';
		echo '<button type="submit" class="button button-primary">' . esc_html__( 'Show results', 'marginly-profit-analytics' ) . '</button></form></details>';
		if ( count( $currencies ) > 1 ) {
			echo '<span class="marginly-d-cur" title="' . esc_attr__( 'Each currency is reported separately; totals are never mixed.', 'marginly-profit-analytics' ) . '">' . esc_html( $f['currency'] ) . '</span>';
		}
		echo '</header>';
	}

	private static function context_line( array $f, array $m ): void {
		$fmt   = get_option( 'date_format', 'd M Y' );
		$a     = wp_date( $fmt, ( new \DateTimeImmutable( $f['after'], wp_timezone() ) )->getTimestamp() );
		$b     = wp_date( $fmt, ( new \DateTimeImmutable( $f['before'], wp_timezone() ) )->getTimestamp() );
		$pa    = wp_date( $fmt, ( new \DateTimeImmutable( $f['prev_after'], wp_timezone() ) )->getTimestamp() );
		$pb    = wp_date( $fmt, ( new \DateTimeImmutable( $f['prev_before'], wp_timezone() ) )->getTimestamp() );
		/* translators: 1: start, 2: end, 3: order count, 4: prev start, 5: prev end */
		echo '<p class="marginly-d-context">' . esc_html( sprintf( _n( '%1$s to %2$s, %3$d order. Compared with %4$s to %5$s. All amounts exclude tax.', '%1$s to %2$s, %3$d orders. Compared with %4$s to %5$s. All amounts exclude tax.', $m['orders'], 'marginly-profit-analytics' ), $a, $b, $m['orders'], $pa, $pb ) ) . '</p>';

		$notes = array();
		if ( $m['orders_missing_costs'] > 0 ) {
			$link    = add_query_arg( array( 'page' => 'marginly-products', 'tab' => 'missing', 'range' => $f['preset'], 'after' => $f['after'], 'before' => $f['before'], 'currency' => $f['currency'] ), admin_url( 'admin.php' ) );
			/* translators: 1: line items, 2: orders */
			$notes[] = '<div class="marginly-d-note marginly-d-note-warn"><strong>' . esc_html( sprintf( __( '%1$d products in %2$d orders have no cost.', 'marginly-profit-analytics' ), $m['items_missing_costs'], $m['orders_missing_costs'] ) ) . '</strong> ' . esc_html__( 'Profit is overstated until you add them.', 'marginly-profit-analytics' ) . ' <a href="' . esc_url( $link ) . '">' . esc_html__( 'Add missing costs', 'marginly-profit-analytics' ) . '</a></div>';
		}
		if ( $m['has_estimated'] ) {
			$notes[] = '<div class="marginly-d-note marginly-d-note-est"><span class="marginly-d-est-swatch" aria-hidden="true"></span>' . esc_html__( 'Some payment fees and shipping costs are estimated from your rules. Enter actual amounts on an order to replace them.', 'marginly-profit-analytics' ) . '</div>';
		}
		if ( $notes ) {
			echo '<div class="marginly-d-notes">' . implode( '', $notes ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
		}
	}

	/* -------------------------------------------------------------- Profit bridge (hero) */

	private static function bridge( array $m, array $p, string $cur ): void {
		$stops = array(
			array( __( 'Net revenue', 'marginly-profit-analytics' ), 'net_revenue', null, __( 'Sales after discounts and refunds, plus shipping charged', 'marginly-profit-analytics' ) ),
			array( __( 'Gross profit', 'marginly-profit-analytics' ), 'gross_profit', 'gross_margin_pct', __( 'Product sales minus what the products cost you', 'marginly-profit-analytics' ) ),
			array( __( 'Contribution', 'marginly-profit-analytics' ), 'contribution_profit', 'contribution_margin_pct', __( 'After payment fees, shipping costs and ads', 'marginly-profit-analytics' ) ),
			array( __( 'Net profit', 'marginly-profit-analytics' ), 'net_profit', 'net_margin_pct', __( 'After salaries, rent and other running costs (estimated)', 'marginly-profit-analytics' ) ),
		);
		echo '<section class="marginly-d-bridge" aria-labelledby="marginly-bridge-h"><h2 id="marginly-bridge-h" class="screen-reader-text">' . esc_html__( 'From revenue to profit', 'marginly-profit-analytics' ) . '</h2><ol class="marginly-d-stops">';
		foreach ( $stops as $i => $s ) {
			$v   = $m[ $s[1] ];
			$neg = $v->is_negative();
			echo '<li class="marginly-d-stop' . ( 3 === $i ? ' marginly-d-stop-final' : '' ) . ( $neg ? ' is-neg' : '' ) . '"><span class="marginly-d-stop-label">' . esc_html( $s[0] ) . '</span><span class="marginly-d-stop-value">' . View::money( $v, $cur ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<span class="marginly-d-stop-meta">';
			if ( $s[2] ) {
				echo '<span class="marginly-d-margin">' . View::pct( $m[ $s[2] ] ) . ' ' . esc_html__( 'margin', 'marginly-profit-analytics' ) . '</span> '; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo View::change( $v, $p[ $s[1] ] ) . '</span><span class="marginly-d-stop-help">' . esc_html( $s[3] ) . '</span></li>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</ol>';

		// Waterfall steps: [label, value, kind(in|out|total)].
		$steps = array(
			array( __( 'Product sales', 'marginly-profit-analytics' ), self::f( $m['gross_product_sales'] ), 'in' ),
			array( __( 'Discounts', 'marginly-profit-analytics' ), -self::f( $m['discounts'] ), 'out' ),
			array( __( 'Refunds', 'marginly-profit-analytics' ), -self::f( $m['product_refunds'] ), 'out' ),
			array( __( 'Shipping charged', 'marginly-profit-analytics' ), self::f( $m['ship_other'] ), 'in' ),
			array( __( 'Net revenue', 'marginly-profit-analytics' ), self::f( $m['net_revenue'] ), 'total' ),
			array( __( 'Product cost', 'marginly-profit-analytics' ), -self::f( $m['cogs'] ), 'out' ),
			array( __( 'Payment fees', 'marginly-profit-analytics' ), -self::f( $m['gateway_fees'] ), 'out' ),
			array( __( 'Shipping costs', 'marginly-profit-analytics' ), -self::f( $m['shipping_costs']->add( $m['order_expenses'] ) ), 'out' ),
			array( __( 'Advertising', 'marginly-profit-analytics' ), -self::f( $m['advertising_expenses'] ), 'out' ),
			array( __( 'Other variable', 'marginly-profit-analytics' ), -self::f( $m['other_variable'] ), 'out' ),
			array( __( 'Contribution', 'marginly-profit-analytics' ), self::f( $m['contribution_profit'] ), 'total' ),
			array( __( 'Running costs', 'marginly-profit-analytics' ), -self::f( $m['operational_expenses'] ), 'out' ),
			array( __( 'Net profit', 'marginly-profit-analytics' ), self::f( $m['net_profit'] ), 'total' ),
		);
		$bars = array();
		$run  = 0.0;
		foreach ( $steps as $s ) {
			if ( 'total' === $s[2] ) {
				$bars[] = array( 'label' => $s[0], 'from' => 0, 'to' => $s[1], 'value' => $s[1], 'kind' => $s[1] < 0 ? 'total-neg' : 'total' );
				$run    = $s[1];
				continue;
			}
			if ( 0.0 === $s[1] ) {
				continue;
			}
			$bars[] = array( 'label' => $s[0], 'from' => $run, 'to' => $run + $s[1], 'value' => $s[1], 'kind' => $s[2] );
			$run   += $s[1];
		}
		echo '<div class="marginly-d-waterfall"><canvas id="marginly-waterfall" role="img" aria-label="' . esc_attr__( 'Waterfall chart from product sales to net profit', 'marginly-profit-analytics' ) . '"></canvas></div>';
		wp_add_inline_script( 'marginly-admin', 'window.marginlyWaterfall = ' . wp_json_encode( $bars ) . ';', 'before' );
		echo '</section>';
	}

	/* -------------------------------------------------------------- Trend + cost share */

	private static function trend( array $f, string $cur, array $opt ): void {
		$series = ReportService::timeseries( $f['after'], $f['before'], $cur, $opt );
		echo '<section class="marginly-d-panel marginly-d-panel-wide"><div class="marginly-d-panel-head"><h2>' . esc_html__( 'Daily revenue and profit', 'marginly-profit-analytics' ) . '</h2><span class="marginly-d-legend"><i class="k-rev"></i>' . esc_html__( 'Net revenue', 'marginly-profit-analytics' ) . '<i class="k-gp"></i>' . esc_html__( 'Gross profit', 'marginly-profit-analytics' ) . '<i class="k-cp"></i>' . esc_html__( 'Order contribution', 'marginly-profit-analytics' ) . '</span></div>';
		echo '<div class="marginly-d-trend"><canvas id="marginly-trend" role="img" aria-label="' . esc_attr__( 'Daily net revenue, gross profit and order contribution', 'marginly-profit-analytics' ) . '"></canvas></div>';
		echo '<details class="marginly-d-table-toggle"><summary>' . esc_html__( 'Show daily figures', 'marginly-profit-analytics' ) . '</summary><table class="marginly-d-table"><thead><tr><th>' . esc_html__( 'Date', 'marginly-profit-analytics' ) . '</th><th class="num">' . esc_html__( 'Net revenue', 'marginly-profit-analytics' ) . '</th><th class="num">' . esc_html__( 'Gross profit', 'marginly-profit-analytics' ) . '</th><th class="num">' . esc_html__( 'Order contribution', 'marginly-profit-analytics' ) . '</th></tr></thead><tbody>';
		foreach ( $series as $s ) {
			echo '<tr><td>' . esc_html( $s['date'] ) . '</td><td class="num">' . esc_html( $s['net_revenue'] ) . '</td><td class="num">' . esc_html( $s['gross_profit'] ) . '</td><td class="num">' . esc_html( $s['contribution'] ) . '</td></tr>';
		}
		echo '</tbody></table></details></section>';
		$data = array(
			'currency' => $cur,
			'locale'   => str_replace( '_', '-', get_user_locale() ),
			'series'   => $series,
			'labels'   => array(
				'net_revenue'  => __( 'Net revenue', 'marginly-profit-analytics' ),
				'gross_profit' => __( 'Gross profit', 'marginly-profit-analytics' ),
				'contribution' => __( 'Order contribution', 'marginly-profit-analytics' ),
			),
		);
		wp_add_inline_script( 'marginly-admin', 'window.marginlyDashboard = ' . wp_json_encode( $data ) . ';', 'before' );
	}

	private static function where_it_goes( array $m, string $cur ): void {
		$rows = array(
			array( __( 'Product cost', 'marginly-profit-analytics' ), $m['cogs'], false ),
			array( __( 'Payment fees', 'marginly-profit-analytics' ), $m['gateway_fees'], true ),
			array( __( 'Shipping costs', 'marginly-profit-analytics' ), $m['shipping_costs']->add( $m['order_expenses'] ), true ),
		);
		foreach ( $m['expense_rows'] as $e ) {
			$rows[] = array( $e['name'], Decimal::of( $e['total'] ), false );
		}
		usort( $rows, static fn( $a, $b ) => $b[1]->cmp( $a[1] ) );
		if ( count( $rows ) > 7 ) {
			$rest = Decimal::zero();
			foreach ( array_slice( $rows, 6 ) as $r ) {
				$rest = $rest->add( $r[1] );
			}
			$rows   = array_slice( $rows, 0, 6 );
			$rows[] = array( __( 'Everything else', 'marginly-profit-analytics' ), $rest, false );
		}
		$base = $m['net_revenue'];
		$heading = 'INR' === $cur ? __( 'Where each rupee of revenue goes', 'marginly-profit-analytics' ) : __( 'Where your revenue goes', 'marginly-profit-analytics' );
		echo '<section class="marginly-d-panel"><div class="marginly-d-panel-head"><h2>' . esc_html( $heading ) . '</h2></div>';
		echo '<ul class="marginly-d-share">';
		foreach ( $rows as $r ) {
			if ( $r[1]->is_zero() ) {
				continue;
			}
			$pct   = $base->is_positive() ? $r[1]->mul( 100 )->div( $base ) : null;
			$width = null === $pct ? 0 : max( 1, min( 100, (float) $pct->round( 1 ) ) );
			echo '<li><span class="marginly-d-share-label">' . esc_html( $r[0] ) . ( $r[2] && $m['has_estimated'] ? ' <span class="marginly-d-est" title="' . esc_attr__( 'Includes estimates', 'marginly-profit-analytics' ) . '">' . esc_html__( 'est.', 'marginly-profit-analytics' ) . '</span>' : '' ) . '</span><span class="marginly-d-share-amt">' . View::money( $r[1], $cur ) . '</span><span class="marginly-d-share-pct">' . ( null === $pct ? esc_html__( 'n/a', 'marginly-profit-analytics' ) : esc_html( number_format_i18n( (float) $pct->round( 1 ), 1 ) . '%' ) ) . '</span><span class="marginly-d-share-bar" aria-hidden="true"><span style="width:' . esc_attr( $width ) . '%"></span></span></li>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</ul>';
		$kept = $m['net_profit'];
		$kpct = $base->is_positive() ? $kept->mul( 100 )->div( $base ) : null;
		echo '<p class="marginly-d-share-total' . ( $kept->is_negative() ? ' is-neg' : '' ) . '">' . ( $kept->is_negative() ? esc_html__( 'Shortfall', 'marginly-profit-analytics' ) : esc_html__( 'You keep', 'marginly-profit-analytics' ) ) . ' <strong>' . View::money( $kept->abs(), $cur ) . '</strong>' . ( null !== $kpct ? ' <span>(' . esc_html( number_format_i18n( abs( (float) $kpct->round( 1 ) ), 1 ) ) . '% ' . esc_html__( 'of revenue', 'marginly-profit-analytics' ) . ')</span>' : '' ) . '</p></section>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/* -------------------------------------------------------------- Orders strip */

	private static function orders_strip( array $m, array $p, string $cur, array $f ): void {
		$items = array(
			array( __( 'Orders', 'marginly-profit-analytics' ), esc_html( number_format_i18n( $m['orders'] ) ), View::change( Decimal::of( $m['orders'] ), Decimal::of( $p['orders'] ) ) ),
			array( __( 'Average order value', 'marginly-profit-analytics' ), View::money( $m['average_order_value'], $cur ), View::change( $m['average_order_value'], $p['average_order_value'] ) ),
			array( __( 'Profit per order', 'marginly-profit-analytics' ), View::money( $m['profit_per_order'], $cur ), View::change( $m['profit_per_order'], $p['profit_per_order'] ) ),
			array( __( 'Orders missing a cost', 'marginly-profit-analytics' ), esc_html( number_format_i18n( $m['orders_missing_costs'] ) ), View::change( Decimal::of( $m['orders_missing_costs'] ), Decimal::of( $p['orders_missing_costs'] ), false, true ) ),
		);
		echo '<section class="marginly-d-strip" aria-label="' . esc_attr__( 'Order figures', 'marginly-profit-analytics' ) . '">';
		foreach ( $items as $it ) {
			echo '<div><span class="marginly-d-strip-label">' . esc_html( $it[0] ) . '</span><span class="marginly-d-strip-value">' . $it[1] . '</span>' . $it[2] . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '<a class="marginly-d-strip-link" href="' . esc_url( add_query_arg( array( 'page' => 'marginly-orders', 'range' => $f['preset'], 'after' => $f['after'], 'before' => $f['before'], 'currency' => $f['currency'] ), admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'See profit per order', 'marginly-profit-analytics' ) . '</a></section>';
	}

	/* -------------------------------------------------------------- Products */

	private static function product_list( string $title, array $rows, string $cur, string $empty, bool $loss ): void {
		echo '<section class="marginly-d-panel"><div class="marginly-d-panel-head"><h2>' . esc_html( $title ) . '</h2></div>';
		if ( ! $rows ) {
			echo '<p class="marginly-d-sub">' . esc_html( $empty ) . '</p></section>';
			return;
		}
		$max = 0.0;
		foreach ( $rows as $r ) {
			$max = max( $max, abs( self::f( $r['m']['gross_profit'] ) ) );
		}
		echo '<table class="marginly-d-table marginly-d-products"><thead><tr><th>' . esc_html__( 'Product', 'marginly-profit-analytics' ) . '</th><th class="num">' . esc_html__( 'Sold', 'marginly-profit-analytics' ) . '</th><th class="num">' . esc_html__( 'Gross profit', 'marginly-profit-analytics' ) . '</th><th class="num">' . esc_html__( 'Margin', 'marginly-profit-analytics' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$gp = self::f( $r['m']['gross_profit'] );
			$w  = $max > 0 ? max( 2, abs( $gp ) / $max * 100 ) : 0;
			echo '<tr><td><span class="marginly-d-pname">' . esc_html( $r['product_name'] ) . '</span><span class="marginly-d-pbar' . ( $loss ? ' is-neg' : '' ) . '" aria-hidden="true"><span style="width:' . esc_attr( round( $w, 1 ) ) . '%"></span></span></td><td class="num">' . esc_html( wc_stock_amount( $r['qty'] ) ) . '</td><td class="num">' . View::money( $r['m']['gross_profit'], $cur ) . '</td><td class="num">' . View::pct( $r['m']['gross_margin_pct'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</tbody></table></section>';
	}

	/* -------------------------------------------------------------- P&L statement */

	private static function statement( array $m, array $p, string $cur, array $f ): void {
		// [label, key, type: line|less|sub|total, lower_is_better, margin_key].
		$rows = array(
			array( __( 'Product sales', 'marginly-profit-analytics' ), 'gross_product_sales', 'line' ),
			array( __( 'Discounts', 'marginly-profit-analytics' ), 'discounts', 'less', true ),
			array( __( 'Product refunds', 'marginly-profit-analytics' ), 'product_refunds', 'less', true ),
			array( __( 'Net product sales', 'marginly-profit-analytics' ), 'net_product_sales', 'sub' ),
			array( __( 'Shipping charged to customers', 'marginly-profit-analytics' ), 'net_shipping_income', 'line' ),
			array( __( 'Other charges (e.g. gift wrap)', 'marginly-profit-analytics' ), 'other_income', 'line' ),
			array( __( 'Net revenue', 'marginly-profit-analytics' ), 'net_revenue', 'sub' ),
			array( __( 'Cost of goods sold', 'marginly-profit-analytics' ), 'cogs', 'less', true ),
			array( __( 'Gross profit', 'marginly-profit-analytics' ), 'gross_profit', 'sub', false, 'gross_margin_pct' ),
			array( __( 'Payment gateway fees', 'marginly-profit-analytics' ), 'gateway_fees', 'less', true ),
			array( __( 'Shipping costs', 'marginly-profit-analytics' ), 'shipping_costs', 'less', true ),
			array( __( 'Costs linked to orders', 'marginly-profit-analytics' ), 'order_expenses', 'less', true ),
			array( __( 'Advertising', 'marginly-profit-analytics' ), 'advertising_expenses', 'less', true ),
			array( __( 'Other variable expenses', 'marginly-profit-analytics' ), 'other_variable', 'less', true ),
			array( __( 'Contribution profit', 'marginly-profit-analytics' ), 'contribution_profit', 'sub', false, 'contribution_margin_pct' ),
			array( __( 'Running costs (salaries, rent, software…)', 'marginly-profit-analytics' ), 'operational_expenses', 'less', true ),
			array( __( 'Estimated net profit', 'marginly-profit-analytics' ), 'net_profit', 'total', false, 'net_margin_pct' ),
		);
		$base = $m['net_revenue'];
		echo '<section class="marginly-d-panel marginly-d-statement"><div class="marginly-d-panel-head"><h2>' . esc_html__( 'Profit statement', 'marginly-profit-analytics' ) . '</h2><a class="button" href="' . esc_url( View::export_url( 'summary', $f ) ) . '">' . esc_html__( 'Download CSV', 'marginly-profit-analytics' ) . '</a></div>';
		echo '<table class="marginly-d-table marginly-d-pl"><thead><tr><th>' . esc_html__( 'Line', 'marginly-profit-analytics' ) . '</th><th class="num">' . esc_html__( 'This period', 'marginly-profit-analytics' ) . '</th><th class="num">' . esc_html__( '% of revenue', 'marginly-profit-analytics' ) . '</th><th class="num">' . esc_html__( 'Previous period', 'marginly-profit-analytics' ) . '</th><th class="num">' . esc_html__( 'Change', 'marginly-profit-analytics' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$v = $m[ $r[1] ];
			if ( 'less' === $r[2] && $v->is_zero() && $p[ $r[1] ]->is_zero() ) {
				continue;
			}
			$shown  = 'less' === $r[2] ? $v->neg() : $v;
			$pshown = 'less' === $r[2] ? $p[ $r[1] ]->neg() : $p[ $r[1] ];
			$share  = $base->is_positive() ? $v->mul( 100 )->div( $base ) : null;
			echo '<tr class="is-' . esc_attr( $r[2] ) . '"><th scope="row">' . esc_html( $r[0] );
			if ( ! empty( $r[4] ) ) {
				echo ' <span class="marginly-d-pl-margin">' . View::pct( $m[ $r[4] ] ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</th><td class="num">' . View::money( $shown, $cur ) . '</td><td class="num marginly-d-muted">' . ( null === $share ? esc_html__( 'n/a', 'marginly-profit-analytics' ) : esc_html( number_format_i18n( (float) $share->round( 1 ), 1 ) . '%' ) ) . '</td><td class="num marginly-d-muted">' . View::money( $pshown, $cur ) . '</td><td class="num">' . View::change( $v, $p[ $r[1] ], false, ! empty( $r[3] ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</tbody></table><p class="marginly-d-foot">' . esc_html__( 'Gross profit is product sales minus product cost. Contribution also subtracts payment fees, shipping costs and variable expenses such as ads. Net profit subtracts running costs too. Average order value and profit per order count refunds against the original order.', 'marginly-profit-analytics' ) . '</p></section>';
	}
}
