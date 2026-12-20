/** Manual scan limits and uninstall settings. */
import { __ } from '@wordpress/i18n';

import { TextField } from '../../../components/ui';
import { SettingsForm, useSection } from '../useSection';
import { FieldGrid, Rows, Section, TabPage, ToggleRow } from '../tabkit';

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

				<Section
					className="scvx-tk-danger"
					icon="trash"
					title={ __( 'Uninstall', 'scanvexa-seo' ) }
					help={ __(
						'What happens to your data when the plugin is deleted.',
						'scanvexa-seo'
					) }
				>
					<Rows>
						<ToggleRow
							label={ __(
								'Remove all plugin data when the plugin is deleted',
								'scanvexa-seo'
							) }
							help={ __(
								'Deletes all scans, issues, activity history, redirects, AI usage records and SEO metadata. This cannot be undone.',
								'scanvexa-seo'
							) }
							{ ...s.bindToggle( 'remove_data_on_uninstall' ) }
						/>
					</Rows>
				</Section>
			</SettingsForm>
		</TabPage>
	);
}
