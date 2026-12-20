/** Site basics: names, tagline, separator (with a live preview), fallback image and preferences. */
import { __, sprintf } from '@wordpress/i18n';

import { TextField } from '../../../components/ui';
import { Segmented } from '../parts';
import { SettingsForm, useMulti } from '../useSection';
import { Switch } from '../yoast/blocks';
import ImageField from '../yoast/ImageField';
import { Grid, Panel, Switches } from '../yoast/panel';

const SEPARATORS = [ '-', '–', '—', ':', '·', '•', '*', '⋆', '|', '~', '«', '»', '>', '<' ];

export default function SiteBasics() {
	const m = useMulti( [ 'seo', 'social' ] );
	const [ seo, social ] = m.states;
	const siteName = ( seo.values?.site_name || '' ).trim() || window.location.hostname;
	const sep = seo.values?.title_separator || '-';

	return (
		<SettingsForm state={ m }>
			<Panel
				lead
				title={ __( 'Site basics', 'scanvexa-seo' ) }
				description={ __(
					'The names and defaults used in your title templates and social previews. Tagline and separator can be used as replacement variables.',
					'scanvexa-seo'
				) }
			>
				<div className="scvx-gp-fields">
					<Grid>
						<TextField
							label={ __( 'Website name', 'scanvexa-seo' ) }
							placeholder={ window.location.hostname }
							{ ...seo.bind( 'site_name' ) }
						/>
						<TextField
							label={ __( 'Alternate website name (optional)', 'scanvexa-seo' ) }
							placeholder={ __( 'Short name or acronym', 'scanvexa-seo' ) }
							{ ...seo.bind( 'alt_site_name' ) }
						/>
					</Grid>
					<TextField
						label={ __( 'Tagline', 'scanvexa-seo' ) }
						placeholder={ __(
							'A short sentence describing what your site is about',
							'scanvexa-seo'
						) }
						help={ __(
							'This updates the tagline in your WordPress General Settings.',
							'scanvexa-seo'
						) }
						{ ...seo.bind( 'tagline' ) }
					/>
				</div>

				<div className="scvx-gp-section">
					<div className="scvx-gp-section__head">
						<div>
							<p className="scvx-yo-label">
								{ __( 'Title separator', 'scanvexa-seo' ) }
							</p>
							<p className="scvx-gp__desc">
								{ __(
									'Placed between the page title and your site name in browser tabs and search results.',
									'scanvexa-seo'
								) }
							</p>
						</div>
						<p className="scvx-gp-preview" aria-live="polite">
							{ __( 'Preview:', 'scanvexa-seo' ) }{ ' ' }
							<strong>
								{ sprintf(
									/* translators: 1: separator character, 2: site name */ __(
										'Sample Page %1$s %2$s',
										'scanvexa-seo'
									),
									sep,
									siteName
								) }
							</strong>
						</p>
					</div>
					<Segmented
						label={ __( 'Title separator', 'scanvexa-seo' ) }
						options={ SEPARATORS.map( ( v ) => ( { value: v, label: v } ) ) }
						{ ...seo.bind( 'title_separator' ) }
					/>
				</div>

				<div className="scvx-gp-section">
					<ImageField
						label={ __( 'Default social & site image', 'scanvexa-seo' ) }
						help={ __(
							'Used for posts and pages that have no image of their own. Recommended size: 1200 × 675px.',
							'scanvexa-seo'
						) }
						value={ social.values?.default_og_image }
						onChange={ ( v ) => social.setValue( 'default_og_image', v ) }
					/>
				</div>
			</Panel>

			<Panel>
				<Switches>
					<Switch
						label={ __( 'Restrict advanced settings for authors', 'scanvexa-seo' ) }
						help={ __(
							'Only editors and administrators can open the Advanced section of the editor sidebar (recommended). Turn off to allow every user.',
							'scanvexa-seo'
						) }
						{ ...seo.bindToggle( 'restrict_advanced' ) }
					/>
				</Switches>
			</Panel>
		</SettingsForm>
	);
}
