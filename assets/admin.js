/* Marginly admin charts. No external requests. */
( function () {
	'use strict';
	function toggleCustom() {
		document.querySelectorAll( '.marginly-toolbar' ).forEach( function ( form ) {
			var sel = form.querySelector( '.marginly-range' );
			var custom = form.querySelector( '.marginly-custom' );
			if ( ! sel || ! custom ) {
				return;
			}
			var update = function () {
				custom.style.display = sel.value === 'custom' ? '' : 'none';
			};
			sel.addEventListener( 'change', update );
			update();
		} );
	}

	function money( d, opts ) {
		try {
			return new Intl.NumberFormat( d.locale, Object.assign( { style: 'currency', currency: d.currency, maximumFractionDigits: 0 }, opts || {} ) );
		} catch ( e ) {
			return { format: function ( v ) { return Math.round( v ); } };
		}
	}

	function charts() {
		var d = window.marginlyDashboard;
		if ( ! d || typeof window.Chart === 'undefined' ) {
			return;
		}
		var C = window.Chart;
		var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		C.defaults.font.family = '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif';
		C.defaults.color = '#6b7584';
		C.defaults.animation = reduce ? false : { duration: 500 };
		var fmt = money( d );
		var compact = money( d, { notation: 'compact', maximumFractionDigits: 1 } );
		var grid = { color: '#eef1f4', drawTicks: false };

		var trend = document.getElementById( 'marginly-trend' );
		if ( trend ) {
			new C( trend, {
				type: 'line',
				data: {
					labels: d.series.map( function ( r ) { return r.date; } ),
					datasets: [
						{ label: d.labels.net_revenue, data: d.series.map( function ( r ) { return Number( r.net_revenue ); } ), borderColor: '#8fb3d9', backgroundColor: 'rgba(143,179,217,.22)', fill: 'origin', borderWidth: 1.5, cubicInterpolationMode: 'monotone', pointRadius: 0, order: 3 },
						{ label: d.labels.gross_profit, data: d.series.map( function ( r ) { return Number( r.gross_profit ); } ), borderColor: '#0f766e', borderWidth: 2, cubicInterpolationMode: 'monotone', pointRadius: 0, order: 2 },
						{ label: d.labels.contribution, data: d.series.map( function ( r ) { return Number( r.contribution ); } ), borderColor: '#17212f', borderWidth: 2, borderDash: [ 5, 4 ], cubicInterpolationMode: 'monotone', pointRadius: 0, order: 1 }
					]
				},
				options: {
					maintainAspectRatio: false,
					interaction: { mode: 'index', intersect: false },
					plugins: { legend: { display: false }, tooltip: { callbacks: { label: function ( c ) { return ' ' + c.dataset.label + ': ' + fmt.format( c.parsed.y ); } } } },
					scales: {
						x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkipPadding: 18, callback: function ( v ) { var s = this.getLabelForValue( v ); return s.slice( 8 ) + '/' + s.slice( 5, 7 ); } } },
						y: { grid: grid, border: { display: false }, ticks: { padding: 8, callback: function ( v ) { return compact.format( v ); } } }
					}
				}
			} );
		}

		var wfEl = document.getElementById( 'marginly-waterfall' );
		if ( wfEl && Array.isArray( window.marginlyWaterfall ) ) {
			var bars = window.marginlyWaterfall;
			var colors = { 'in': '#0f766e', out: '#c2473a', total: '#17212f', 'total-neg': '#8f1c13' };
			var valueLabels = {
				id: 'marginlyValueLabels',
				afterDatasetsDraw: function ( chart ) {
					var ctx = chart.ctx;
					var meta = chart.getDatasetMeta( 0 );
					ctx.save();
					ctx.font = '600 11px -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif';
					ctx.textAlign = 'center';
					meta.data.forEach( function ( el, i ) {
						var b = bars[ i ];
						var top = Math.min( el.y, el.base );
						ctx.fillStyle = b.kind.indexOf( 'total' ) === 0 ? '#17212f' : ( b.value < 0 ? '#8f1c13' : '#0b5a54' );
						ctx.fillText( ( b.value > 0 && b.kind === 'in' ? '+' : '' ) + compact.format( b.value ), el.x, top - 6 );
					} );
					ctx.restore();
				}
			};
			new C( wfEl, {
				type: 'bar',
				data: {
					labels: bars.map( function ( b ) { return b.label; } ),
					datasets: [ {
						data: bars.map( function ( b ) { return [ b.from, b.to ]; } ),
						backgroundColor: bars.map( function ( b ) { return colors[ b.kind ]; } ),
						borderRadius: 3,
						borderSkipped: false,
						maxBarThickness: 46,
						categoryPercentage: .72
					} ]
				},
				options: {
					maintainAspectRatio: false,
					layout: { padding: { top: 22 } },
					plugins: {
						legend: { display: false },
						tooltip: { callbacks: { label: function ( c ) { var b = bars[ c.dataIndex ]; return ' ' + fmt.format( b.value ); } } }
					},
					scales: {
						x: { grid: { display: false }, ticks: { color: '#4a5565', maxRotation: 0, autoSkip: false, font: { size: 11 }, callback: function ( v ) { var s = this.getLabelForValue( v ); var i = s.indexOf( ' ' ); return ( s.length > 11 && i > 0 ) ? [ s.slice( 0, i ), s.slice( i + 1 ) ] : s; } } },
						y: { grid: grid, border: { display: false }, ticks: { padding: 8, callback: function ( v ) { return compact.format( v ); } } }
					}
				},
				plugins: [ valueLabels ]
			} );
		}
	}

	function costEditor() {
		var count = document.querySelector( '.marginly-savebar-count' );
		var inputs = document.querySelectorAll( '.marginly-cost-input' );
		var update = function () {
			var n = 0;
			inputs.forEach( function ( el ) {
				var changed = el.value !== el.dataset.original;
				el.classList.toggle( 'marginly-changed', changed );
				n += changed ? 1 : 0;
			} );
			if ( count ) {
				count.textContent = n ? count.dataset.some.replace( '%d', n ) : count.dataset.none;
				count.classList.toggle( 'has-changes', n > 0 );
			}
		};
		inputs.forEach( function ( el ) { el.addEventListener( 'input', update ); } );
	}

	function expenseForm() {
		var form = document.querySelector( '.marginly-expense-form' );
		if ( ! form ) {
			return;
		}
		var orderField = form.querySelector( '[data-show-when-scope="order"]' );
		var callout = form.querySelector( '[data-show-when-overlap]' );
		var cat = form.querySelector( 'select[name="category_id"]' );
		var sync = function () {
			var scope = form.querySelector( 'input[name="scope"]:checked' );
			var isOrder = scope && scope.value === 'order';
			orderField.hidden = ! isOrder;
			var opt = cat.options[ cat.selectedIndex ];
			callout.hidden = isOrder || ! opt || opt.dataset.overlap !== '1';
		};
		form.addEventListener( 'change', sync );
		sync();
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		toggleCustom();
		charts();
		costEditor();
		expenseForm();
	} );
}() );
