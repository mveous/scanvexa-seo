/**
 * XML sitemap settings.
 */
import { __ } from '@wordpress/i18n';

import { useFetch } from '../../../api';
import { Chip, ErrorBox, Loading } from '../../../components/ui';
import { SettingsForm, useSection } from '../useSection';
import { PillGroup, Rows, Section, StatusBanner, TabPage, ToggleRow } from '../tabkit';

export default function Tab() {
	const s = useSection( 'sitemap' );
	const types = useFetch( 'tools/content-types' );
	const v = s.values || {};

	return (
		<TabPage>
			<SettingsForm state={ s }>
				<StatusBanner
					tone={ v.enabled ? 'ok' : 'off' }
					icon="list"
					title={ v.enabled ? __( 'Sitemap is on', 'scanvexa-seo' ) : __( 'Sitemap is off', 'scanvexa-seo' ) }
					text={
						v.enabled && types.data?.sitemap_url ? (
							<>
								{ __( 'Your sitemap index:', 'scanvexa-seo' ) } <code>{ types.data.sitemap_url }</code>
							</>
						) : (
							__( 'Turn it on so search engines can discover all your public pages.', 'scanvexa-seo' )
						)
					}
				>
					<Chip tone={ v.enabled ? 'ok' : 'off' } icon={ v.enabled ? 'check' : 'info' }>
						{ v.enabled ? __( 'Enabled', 'scanvexa-seo' ) : __( 'Disabled', 'scanvexa-seo' ) }
					</Chip>
				</StatusBanner>

				<Section
					icon="list"
					title={ __( 'XML sitemap', 'scanvexa-seo' ) }
					help={ __( 'A machine-readable list of your pages for search engines.', 'scanvexa-seo' ) }
				>
					<Rows>
						<ToggleRow label={ __( 'Enable XML sitemap', 'scanvexa-seo' ) } { ...s.bindToggle( 'enabled' ) } />
					</Rows>
				</Section>

				{ v.enabled && (
					<Section
						icon="layers"
						title={ __( 'What to include', 'scanvexa-seo' ) }
						help={ __( 'Click a chip to switch it on or off.', 'scanvexa-seo' ) }
					>
						{ types.loading && <Loading inline /> }
						{ types.error && <ErrorBox message={ types.error } onRetry={ types.reload } /> }
						{ types.data && (
							<>
								<PillGroup
									legend={ __( 'Exclude post types', 'scanvexa-seo' ) }
									help={ __( 'Selected post types are left out of the sitemap.', 'scanvexa-seo' ) }
									items={ types.data.post_types.map( ( item ) => ( { value: item.name, label: item.label } ) ) }
									value={ v.exclude_post_types || [] }
									onChange={ ( list ) => s.setValue( 'exclude_post_types', list ) }
								/>
								<PillGroup
									legend={ __( 'Also include taxonomy archives', 'scanvexa-seo' ) }
									items={ types.data.taxonomies.map( ( item ) => ( { value: item.name, label: item.label } ) ) }
									value={ v.include_taxonomies || [] }
									onChange={ ( list ) => s.setValue( 'include_taxonomies', list ) }
								/>
							</>
						) }
						<Rows>
							<ToggleRow
								label={ __( 'Image sitemap', 'scanvexa-seo' ) }
								help={ __( 'List each page’s images (featured and in-content) in the sitemap.', 'scanvexa-seo' ) }
								{ ...s.bindToggle( 'include_images' ) }
							/>
						</Rows>
					</Section>
				) }
			</SettingsForm>
		</TabPage>
	);
}
