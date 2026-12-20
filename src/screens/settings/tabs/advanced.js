/** Manual scan batch limits. */
import { __ } from '@wordpress/i18n';

import { TextField } from '../../../components/ui';
import { SettingsForm, useSection } from '../useSection';
import { FieldGrid, Section, TabPage } from '../tabkit';

export default function Tab() {
	const s = useSection( 'advanced' );

	return (
		<TabPage>
			<SettingsForm state={ s }>
				<Section
					icon="bolt"
					title={ __( 'Manual scan batch limits', 'scanvexa-seo' ) }
					help={ __(
						'Each batch stops at the first limit and the next batch picks up where it stopped.',
						'scanvexa-seo'
					) }
				>
					<FieldGrid>
						<TextField
							type="number"
							min={ 1 }
							max={ 500 }
							label={ __( 'Maximum posts per batch', 'scanvexa-seo' ) }
							{ ...s.bind( 'max_posts_per_run' ) }
						/>
						<TextField
							type="number"
							min={ 0 }
							max={ 300 }
							label={ __(
								'Maximum seconds per batch (0 = default)',
								'scanvexa-seo'
							) }
							{ ...s.bind( 'max_seconds_per_run' ) }
						/>
					</FieldGrid>
				</Section>
			</SettingsForm>
		</TabPage>
	);
}
