/**
 * Inline SVG line chart of the real stored scan scores (oldest first), with
 * dashed guides at 80 (good) and 50 (needs work).
 */
import { __, _n, sprintf } from '@wordpress/i18n';

import { Card } from '../../components/ui';

const W = 360;
const H = 120;
const LEFT = 28; // Room for the 80 / 50 axis labels.
const RIGHT = 12;
const TOP = 10;
const BOTTOM = 10;

export default function Trend( { trend } ) {
	const count = trend.length;
	let summary = '';
	let body;

	if ( count < 2 ) {
		body = (
			<p className="scvx-field__help">
				{ count === 0
					? __(
							'No completed scans yet. After your second scan, a chart of how your health score changes over time appears here.',
							'scanvexa-seo'
					  )
					: __(
							'One scan is complete. Run another scan after you fix some issues and the chart will show whether your score improved.',
							'scanvexa-seo'
					  ) }
			</p>
		);
	} else {
		const y = ( score ) => TOP + ( ( H - TOP - BOTTOM ) * ( 100 - score ) ) / 100;
		const x = ( i ) => LEFT + ( ( W - LEFT - RIGHT ) * i ) / ( count - 1 );
		const points = trend.map( ( score, i ) => [
			+x( i ).toFixed( 1 ),
			+y( score ).toFixed( 1 ),
		] );
		const last = trend[ count - 1 ];
		const delta = last - trend[ count - 2 ];

		summary =
			delta === 0
				? /* translators: %d: latest score */
				  sprintf( __( '%d · No change since the previous scan', 'scanvexa-seo' ), last )
				: sprintf(
						/* translators: 1: latest score, 2: signed point change, e.g. +4 or −3 */
						_n(
							'%1$d · %2$s point since the previous scan',
							'%1$d · %2$s points since the previous scan',
							Math.abs( delta ),
							'scanvexa-seo'
						),
						last,
						( delta > 0 ? '+' : '−' ) + Math.abs( delta )
				  );

		body = (
			<svg
				className="scvx-trend"
				viewBox={ `0 0 ${ W } ${ H }` }
				role="img"
				aria-label={ sprintf(
					/* translators: %s: comma-separated scores, oldest first */
					__( 'Health score over the last scans, oldest first: %s', 'scanvexa-seo' ),
					trend.join( ', ' )
				) }
				focusable="false"
			>
				{ [
					[ 80, __( 'Good', 'scanvexa-seo' ), 'good' ],
					[ 50, __( 'Needs work', 'scanvexa-seo' ), 'ok' ],
				].map( ( [ value, label, tone ] ) => (
					<g key={ value }>
						<line
							className="scvx-trend__grid"
							x1={ LEFT }
							x2={ W - RIGHT }
							y1={ y( value ) }
							y2={ y( value ) }
						/>
						<text className="scvx-trend__axis" x="0" y={ y( value ) + 4 }>
							{ value }
						</text>
						<text
							className={ `scvx-trend__band scvx-trend__band--${ tone }` }
							x={ W - RIGHT }
							y={ y( value ) - 5 }
							textAnchor="end"
						>
							{ label }
						</text>
					</g>
				) ) }
				<polyline
					className="scvx-trend__line"
					points={ points.map( ( p ) => p.join( ',' ) ).join( ' ' ) }
				/>
				{ points.map( ( [ px, py ], i ) => (
					<circle
						key={ i }
						className="scvx-trend__dot"
						cx={ px }
						cy={ py }
						r={ i === count - 1 ? 5 : 3.5 }
					/>
				) ) }
			</svg>
		);
	}

	return (
		<Card
			title={ __( 'Score trend', 'scanvexa-seo' ) }
			className="scvx-dash__span-5"
			/* translators: %d: number of scans in the chart */
			actions={
				count >= 2 ? (
					<span className="scvx-field__help scvx-dash__push">
						{ sprintf(
							_n( 'Last %d scan', 'Last %d scans', count, 'scanvexa-seo' ),
							count
						) }
					</span>
				) : null
			}
		>
			{ summary && <p className="scvx-field__help scvx-dash__trend-summary">{ summary }</p> }
			{ body }
		</Card>
	);
}
