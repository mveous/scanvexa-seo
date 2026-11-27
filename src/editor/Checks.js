import { __ } from '@wordpress/i18n';
import { CheckIcon, AlertIcon, CrossIcon } from './icons';

const ICON = { good: CheckIcon, bad: CrossIcon, warn: AlertIcon };
const RANK = { bad: 0, warn: 1, good: 2 };

/**
 * Checks list: problems first, each row has an icon and a text status.
 *
 * @param {Object} props
 * @param {Array}  props.checks Checks from the analyze endpoint.
 */
export default function Checks( { checks } ) {
	const sorted = checks
		.map( ( check, order ) => ( {
			status:
				check.status === 'good' || check.status === 'bad'
					? check.status
					: 'warn',
			message: check.message,
			order,
		} ) )
		.sort(
			( a, b ) => RANK[ a.status ] - RANK[ b.status ] || a.order - b.order
		);
	const names = {
		good: __( 'Passed', 'scanvexa-seo' ),
		bad: __( 'Problem', 'scanvexa-seo' ),
		warn: __( 'Improve', 'scanvexa-seo' ),
	};
	const problems = sorted.filter( ( c ) => c.status !== 'good' ).length;
	const passed = sorted.length - problems;

	return (
		<>
			<p className="scvx-checks__summary">
				{ ( problems > 0
					? problems + ' ' + __( 'to improve', 'scanvexa-seo' ) + ' · '
					: '' ) +
					passed +
					' ' +
					__( 'passed', 'scanvexa-seo' ) }
			</p>
			<ul className="scvx-checks">
				{ sorted.map( ( check ) => {
					const Icon = ICON[ check.status ];
					return (
						<li
							key={ check.order }
							className={
								'scvx-checks__item scvx-checks__item--' + check.status
							}
						>
							<span className="scvx-checks__icon">
								<Icon size={ 12 } />
							</span>
							<span className="screen-reader-text">
								{ names[ check.status ] + ': ' }
							</span>
							<span className="scvx-checks__text">{ check.message }</span>
						</li>
					);
				} ) }
			</ul>
		</>
	);
}
