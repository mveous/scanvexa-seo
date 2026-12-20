/**
 * SEO tab: title separator and archive handling.
 */
import { __ } from '@wordpress/i18n';

import { TextField } from '../../../components/ui';
import { FieldRow, FieldGrid, Segmented, SettingsCard, ToggleRow } from '../parts';
import { SettingsForm, useSection } from '../useSection';

const SEPARATORS = [ '-', '–', '—', ':', '·', '•', '*', '⋆', '|', '~', '«', '»', '>', '<' ];

export default function SeoTab() {
	const s = useSection( 'seo' );
	const sep = s.values?.title_separator || '-';

	return (
		<SettingsForm state={ s }>
			<SettingsCard
				icon="edit"
				title={ __( 'Titles', 'scanvexa-seo' ) }
				description={ __(
					'Shown between the page title and the site name, and available as %sep% in title templates.',
					'scanvexa-seo'
				) }
			>
				<FieldRow
					label={ __( 'Title separator', 'scanvexa-seo' ) }
					help={ `${ __( 'Preview:', 'scanvexa-seo' ) } Page title ${ sep } Site name` }
				>
					<Segmented
						label={ __( 'Title separator', 'scanvexa-seo' ) }
						options={ SEPARATORS.map( ( v ) => ( { value: v, label: v } ) ) }
						{ ...s.bind( 'title_separator' ) }
					/>
				</FieldRow>
			</SettingsCard>
			<SettingsCard
				icon="globe"
				title={ __( 'Site basics', 'scanvexa-seo' ) }
				description={ __(
					'Names and image used in schema and as a social fallback.',
					'scanvexa-seo'
				) }
			>
				<FieldGrid>
					<TextField
						label={ __( 'Alternate website name', 'scanvexa-seo' ) }
						help={ __(
							'An acronym or shorter version of your site name. Added to WebSite schema.',
							'scanvexa-seo'
						) }
						{ ...s.bind( 'alt_site_name' ) }
					/>
					<TextField
						type="url"
						label={ __( 'Site image URL', 'scanvexa-seo' ) }
						placeholder="https://"
						help={ __(
							'Fallback share image for pages that have none. Recommended 1200x675px.',
							'scanvexa-seo'
						) }
						{ ...s.bind( 'site_image' ) }
					/>
				</FieldGrid>
				<ToggleRow
					label={ __( 'Restrict advanced settings for authors', 'scanvexa-seo' ) }
					help={ __(
						'Only editors and administrators see the Advanced section of the editor sidebar. Turn off to allow every user.',
						'scanvexa-seo'
					) }
					{ ...s.bindToggle( 'restrict_advanced' ) }
				/>
			</SettingsCard>
			<SettingsCard
				icon="layers"
				title={ __( 'Archives', 'scanvexa-seo' ) }
				description={ __(
					'Keep thin listing pages out of search results.',
					'scanvexa-seo'
				) }
			>
				<ToggleRow
					label={ __( 'Noindex paginated archives', 'scanvexa-seo' ) }
					help={ __(
						'Page 2, 3 and beyond of lists are marked noindex.',
						'scanvexa-seo'
					) }
					{ ...s.bindToggle( 'noindex_paginated' ) }
				/>
				<ToggleRow
					label={ __( 'Noindex date and author archives', 'scanvexa-seo' ) }
					{ ...s.bindToggle( 'noindex_archives' ) }
				/>
			</SettingsCard>
			<SettingsCard
				icon="link"
				title={ __( 'URLs', 'scanvexa-seo' ) }
				description={ __( 'Cleaner permalinks.', 'scanvexa-seo' ) }
			>
				<ToggleRow
					label={ __( 'Remove /category/ base from category URLs', 'scanvexa-seo' ) }
					help={ __( 'Example: /news/ instead of /category/news/.', 'scanvexa-seo' ) }
					{ ...s.bindToggle( 'strip_category_base' ) }
				/>
			</SettingsCard>
		</SettingsForm>
	);
}
