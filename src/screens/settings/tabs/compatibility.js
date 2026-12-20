/**
 * Compatibility: choose which plugin outputs each SEO area when another SEO
 * plugin is active.
 */
import { __, sprintf } from '@wordpress/i18n';

import { useFetch } from '../../../api';
import { Chip } from '../../../components/ui';
import { SettingsForm, useSection } from '../useSection';
import { Rows, Section, StatusBanner, TabPage, ToggleRow } from '../tabkit';

export default function Tab() {
	const s = useSection( 'compatibility' );
	const found = useFetch( 'compatibility/conflicts' );
	const conflicts = found.data?.conflicts || [];

	const areas = [
		[ 'titles', __( 'SEO titles', 'scanvexa-seo' ) ],
		[ 'meta', __( 'Meta descriptions', 'scanvexa-seo' ) ],
		[ 'canonical', __( 'Canonical URLs', 'scanvexa-seo' ) ],
		[ 'opengraph', __( 'Open Graph / Twitter cards', 'scanvexa-seo' ) ],
		[ 'schema', __( 'Schema (JSON-LD)', 'scanvexa-seo' ) ],
		[ 'sitemap', __( 'XML sitemap', 'scanvexa-seo' ) ],
	];

	return (
		<TabPage>
			<SettingsForm state={ s }>
				{ found.data && conflicts.length > 0 && (
					<StatusBanner
						tone="warn"
						icon="alert"
						title={ __( 'Another SEO plugin is active', 'scanvexa-seo' ) }
						text={ __(
							'Choose below which plugin should control each area to avoid duplicate tags.',
							'scanvexa-seo'
						) }
					>
						{ conflicts.map( ( name ) => (
							<Chip key={ name } tone="warn" icon="plug">
								{ name }
							</Chip>
						) ) }
					</StatusBanner>
				) }
				{ found.data && conflicts.length === 0 && (
					<StatusBanner
						tone="ok"
						title={ __( 'No conflicts detected', 'scanvexa-seo' ) }
						text={ __(
							'No other active SEO plugin detected. Scanvexa SEO controls all areas below by default.',
							'scanvexa-seo'
						) }
					/>
				) }

				<Section
					icon="plug"
					title={ __( 'Who controls what', 'scanvexa-seo' ) }
					help={ __(
						'Turn an area off to let another active SEO plugin output it instead.',
						'scanvexa-seo'
					) }
				>
					<Rows>
						{ areas.map( ( [ area, label ] ) => (
							<ToggleRow
								key={ area }
								label={ sprintf(
									/* translators: %s: output area, e.g. "SEO titles" */
									__( 'Scanvexa SEO controls %s', 'scanvexa-seo' ),
									label
								) }
								{ ...s.bindToggle( `control_${ area }` ) }
							/>
						) ) }
					</Rows>
				</Section>
			</SettingsForm>
		</TabPage>
	);
}
