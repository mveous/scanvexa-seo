/** Manual scan batch limits, shown on the Site tools page. `s` is the "advanced" section state. */
import { __ } from '@wordpress/i18n';

import { TextField } from '../../../components/ui';
import { FieldGrid } from '../tabkit';

export function ScanLimits( { s } ) {
	return (
		<>
			<p className="scvx-tk-hint">
				{ __( 'Each batch stops when it reaches either limit.', 'scanvexa-seo' ) }
			</p>
			<FieldGrid>
				<TextField
					type="number"
					min={ 1 }
					max={ 500 }
					label={ __( 'Maximum posts per batch', 'scanvexa-seo' ) }
					help={ __(
						'How many posts one batch checks. Numbers above 50 make no difference.',
						'scanvexa-seo'
					) }
					{ ...s.bind( 'max_posts_per_run' ) }
				/>
				<TextField
					type="number"
					min={ 0 }
					max={ 300 }
					label={ __( 'Maximum seconds per batch', 'scanvexa-seo' ) }
					help={ __(
						'How long one batch may run. 0 means about 10 seconds.',
						'scanvexa-seo'
					) }
					{ ...s.bind( 'max_seconds_per_run' ) }
				/>
			</FieldGrid>
		</>
	);
}
