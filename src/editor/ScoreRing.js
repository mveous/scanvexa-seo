import { __ } from '@wordpress/i18n';
import { Button } from '@wordpress/components';
import { RetryIcon } from './icons';

const RING_RADIUS = 26;
const RING_LENGTH = 2 * Math.PI * RING_RADIUS;

function band( score ) {
	if ( score >= 80 ) {
		return { key: 'good', label: __( 'Good', 'scanvexa-seo' ) };
	}
	if ( score >= 50 ) {
		return { key: 'ok', label: __( 'Needs work', 'scanvexa-seo' ) };
	}
	return { key: 'poor', label: __( 'Poor', 'scanvexa-seo' ) };
}

/**
 * Score header: ring + verdict word, so colour is never the only signal.
 *
 * @param {Object}   props
 * @param {Object}   props.analysis Last analysis or null.
 * @param {boolean}  props.loading  Request in flight.
 * @param {boolean}  props.error    Last request failed.
 * @param {Function} props.onRetry  Retry handler.
 */
export default function ScoreRing( { analysis, loading, error, onRetry } ) {
	if ( ! analysis ) {
		let body;
		if ( error ) {
			body = (
				<div className="scvx-score-head__error">
					<p>
						{ __(
							'The SEO analysis could not run. Your changes are not affected.',
							'scanvexa-seo'
						) }
					</p>
					<Button variant="secondary" size="small" onClick={ onRetry }>
						<RetryIcon size={ 14 } />
						{ __( 'Try again', 'scanvexa-seo' ) }
					</Button>
				</div>
			);
		} else if ( loading ) {
			body = (
				<div className="scvx-score-head__empty">
					<span className="scvx-skel scvx-skel--ring" />
					<span className="scvx-skel-lines">
						<span className="scvx-skel scvx-skel--line" />
						<span className="scvx-skel scvx-skel--line scvx-skel--short" />
					</span>
					<span className="screen-reader-text">
						{ __( 'Analyzing this page…', 'scanvexa-seo' ) }
					</span>
				</div>
			);
		} else {
			body = (
				<p className="scvx-score-head__note">
					{ __( 'The score appears after the first analysis.', 'scanvexa-seo' ) }
				</p>
			);
		}
		return (
			<div className="scvx-score-head is-empty" role="status">
				{ body }
			</div>
		);
	}

	const score = Math.max(
		0,
		Math.min( 100, parseInt( analysis.score, 10 ) || 0 )
	);
	const b = band( score );

	return (
		<div
			className={ 'scvx-score-head scvx-score-head--' + b.key }
			aria-busy={ loading ? 'true' : 'false' }
		>
			<svg
				className="scvx-ring"
				width="64"
				height="64"
				viewBox="0 0 64 64"
				role="img"
				aria-label={ __( 'SEO score', 'scanvexa-seo' ) + ' ' + score + ' / 100' }
				focusable="false"
			>
				<circle
					className="scvx-ring__track"
					cx="32"
					cy="32"
					r={ RING_RADIUS }
					fill="none"
					strokeWidth="6"
				/>
				<circle
					className="scvx-ring__value"
					cx="32"
					cy="32"
					r={ RING_RADIUS }
					fill="none"
					strokeWidth="6"
					strokeLinecap="round"
					strokeDasharray={ ( RING_LENGTH * score ) / 100 + ' ' + RING_LENGTH }
					transform="rotate(-90 32 32)"
				/>
				<text className="scvx-ring__text" x="32" y="37" textAnchor="middle">
					{ score }
				</text>
			</svg>
			<div className="scvx-score-head__text">
				<strong className="scvx-score-head__label">{ b.label }</strong>
				<span className="scvx-score-head__sub">
					{ loading
						? __( 'Updating…', 'scanvexa-seo' )
						: __(
								'SEO score out of 100. A guide, not a ranking promise.',
								'scanvexa-seo'
						  ) }
				</span>
				{ error && (
					<span className="scvx-score-head__warn">
						{ __( 'Could not refresh. Showing the last result.', 'scanvexa-seo' ) }
					</span>
				) }
			</div>
		</div>
	);
}
