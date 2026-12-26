/**
 * Compatibility: choose which plugin outputs each SEO area when another SEO
 * plugin is active.
 */
import { __ } from '@wordpress/i18n';

import { useFetch } from '../../../api';
import { Chip } from '../../../components/ui';
import { SettingsForm, useMulti } from '../useSection';
import { Advanced, Rows, Section, StatusBanner, TabPage, ToggleRow } from '../tabkit';

export default function Tab() {
	const form = useMulti( [ 'compatibility', 'general' ] );
	const [ s, general ] = form.states;
	const found = useFetch( 'compatibility/conflicts' );
	const conflicts = found.data?.conflicts || [];

	const areas = [
		[
			'titles',
			__( 'SEO titles', 'scanvexa-seo' ),
			__( 'The title shown in browser tabs and search results.', 'scanvexa-seo' ),
		],
		[
			'meta',
			__( 'Meta descriptions', 'scanvexa-seo' ),
			__( 'The summary for search engines, and the noindex rules.', 'scanvexa-seo' ),
		],
		[
			'canonical',
			__( 'Canonical URLs', 'scanvexa-seo' ),
			__( 'The main address of a page when several show the same content.', 'scanvexa-seo' ),
		],
		[
			'opengraph',
			__( 'Open Graph and X cards', 'scanvexa-seo' ),
			__( 'The title, text and image shown when a link is shared.', 'scanvexa-seo' ),
		],
		[
			'schema',
			__( 'Structured data', 'scanvexa-seo' ),
			__( 'Details about your content that search engines can read.', 'scanvexa-seo' ),
		],
		[
			'sitemap',
			__( 'XML sitemap', 'scanvexa-seo' ),
			__( 'The list of your pages at /sitemap.xml.', 'scanvexa-seo' ),
		],
	];

	return (
		<TabPage>
			<SettingsForm
				state={ form }
				onSubmit={ async () => {
					await form.save();
					found.reload();
				} }
			>
				{ found.data && conflicts.length > 0 && (
					<StatusBanner
						tone="warn"
						icon="alert"
						title={ __( 'Another SEO plugin is active', 'scanvexa-seo' ) }
						text={
							found.data.steps_back
								? __(
										'Until you choose, the other plugin handles everything below and Scanvexa adds nothing to your pages, so no tag appears twice. Turn on what Scanvexa should handle, save, then turn the same thing off in the other plugin.',
										'scanvexa-seo'
								  )
								: __(
										'Choose below which plugin should control each area to avoid duplicate tags.',
										'scanvexa-seo'
								  )
						}
					>
						{ conflicts.map( ( name ) => (
							<Chip key={ name } tone="warn" icon="plug">
								{ name }
							</Chip>
						) ) }
					</StatusBanner>
				) }
				<Section
					title={ __( 'SEO output ownership', 'scanvexa-seo' ) }
					help={
						found.data && conflicts.length === 0
							? __(
									'No other SEO plugin is active, so Scanvexa can handle everything below.',
									'scanvexa-seo'
							  )
							: __(
									'If another SEO plugin is active, choose which output Scanvexa handles.',
									'scanvexa-seo'
							  )
					}
				>
					<Rows>
						{ areas.map( ( [ area, label, help ] ) => (
							<ToggleRow
								key={ area }
								label={ label }
								help={ help }
								{ ...s.bindToggle( `control_${ area }` ) }
							/>
						) ) }
					</Rows>
				</Section>
				<Advanced
					title={ __( 'Conflict notices', 'scanvexa-seo' ) }
					description={ __( 'The warning you see when another SEO plugin is active.', 'scanvexa-seo' ) }
				>
					<Rows>
						<ToggleRow
							label={ __( 'Hide notices about other SEO plugins', 'scanvexa-seo' ) }
							help={ __( 'Hides the warning on Scanvexa screens and the Plugins page.', 'scanvexa-seo' ) }
							{ ...general.bindToggle( 'disable_seo_plugin_notices' ) }
						/>
					</Rows>
				</Advanced>
			</SettingsForm>
		</TabPage>
	);
}
