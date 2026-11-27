/**
 * Tiny inline SVG sparkline of the real stored scan scores (oldest first).
 */
import { __, _n, sprintf } from '@wordpress/i18n';

import { Card } from '../../components/ui';

const W = 320;
const H = 96;
const PAD = 8;

export default function Trend( { trend } ) {
	const count = trend.length;
	let body;

	if ( count < 2 ) {
		body = (
			<p className="scvx-field__help">
				{ count === 0
					? __( 'No completed scans yet. After your second scan, a chart of how your health score changes over time appears here.', 'scanvexa-seo' )
					: __( 'One scan is complete. Run another scan after you fix some issues and the chart will show whether your score improved.', 'scanvexa-seo' ) }
			</p>
		);
	} else {
		const y = ( score ) => PAD + ( ( H - 2 * PAD ) * ( 100 - score ) ) / 100;
		const points = trend.map( ( score, i ) => [ +( PAD + ( ( W - 2 * PAD ) * i ) / ( count - 1 ) ).toFixed( 1 ), +y( score ).toFixed( 1 ) ] );
		const last = points[ count - 1 ];
		const delta = trend[ count - 1 ] - trend[ count - 2 ];
		const grid = [ PAD + ( H - 2 * PAD ) * 0.2, PAD + ( H - 2 * PAD ) * 0.5 ];

		body = (
			<>
				<p className="scvx-metric">
					{ trend[ count - 1 ] }{ ' ' }
					<small>
						{ delta === 0
							? __( 'no change since the previous scan', 'scanvexa-seo' )
							: sprintf(
								/* translators: %s: signed point change, e.g. +4 or −3 */
								_n( '%s point since the previous scan', '%s points since the previous scan', Math.abs( delta ), 'scanvexa-seo' ),
								( delta > 0 ? '+' : '−' ) + Math.abs( delta )
							) }
					</small>
				</p>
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
					{ grid.map( ( gy ) => (
						<line key={ gy } className="scvx-trend__grid" x1={ PAD } x2={ W - PAD } y1={ gy } y2={ gy } />
					) ) }
					<polyline className="scvx-trend__line" points={ points.map( ( p ) => p.join( ',' ) ).join( ' ' ) } />
					<circle className="scvx-trend__dot" cx={ last[ 0 ] } cy={ last[ 1 ] } r="4" />
				</svg>
				<p className="scvx-field__help">
					{ sprintf(
						/* translators: %d: number of scans in the chart */
						_n(
							'Last %d completed scan. Dashed lines mark 80 (good) and 50 (needs work).',
							'Last %d completed scans. Dashed lines mark 80 (good) and 50 (needs work).',
							count,
							'scanvexa-seo'
						),
						count
					) }
				</p>
			</>
		);
	}

	return <Card title={ __( 'Score trend', 'scanvexa-seo' ) }>{ body }</Card>;
}
