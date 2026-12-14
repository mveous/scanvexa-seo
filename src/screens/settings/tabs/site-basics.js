/** Site basics: names, tagline, separator, fallback image and preferences. */
import { __ } from '@wordpress/i18n';

import { TextField } from '../../../components/ui';
import { Segmented } from '../parts';
import { SettingsForm, useMulti } from '../useSection';
import { Block, Switch } from '../yoast/blocks';
import ImageField from '../yoast/ImageField';

const SEPARATORS = [ '-', '–', '—', ':', '·', '•', '*', '⋆', '|', '~', '«', '»', '>', '<' ];

export default function SiteBasics() {
	const m = useMulti( [ 'seo', 'social' ] );
	const [ seo, social ] = m.states;

	return (
		<SettingsForm state={ m }>
			<Block title={ __( 'Site info', 'scanvexa-seo' ) } description={ __( 'Set the basic info for your website. You can use tagline and separator as replacement variables when configuring the search appearance of your content.', 'scanvexa-seo' ) }>
				<TextField label={ __( 'Website name', 'scanvexa-seo' ) } placeholder={ window.location.hostname } { ...seo.bind( 'site_name' ) } />
				<TextField label={ __( 'Alternate website name', 'scanvexa-seo' ) } help={ __( 'Use the alternate website name for acronyms, or a shorter version of your website\'s name.', 'scanvexa-seo' ) } { ...seo.bind( 'alt_site_name' ) } />
				<TextField label={ __( 'Tagline', 'scanvexa-seo' ) } help={ __( 'This field updates the tagline in your WordPress settings.', 'scanvexa-seo' ) } { ...seo.bind( 'tagline' ) } />
				<div>
					<p className="scvx-yo-label">{ __( 'Title separator', 'scanvexa-seo' ) }</p>
					<Segmented label={ __( 'Title separator', 'scanvexa-seo' ) } options={ SEPARATORS.map( ( v ) => ( { value: v, label: v } ) ) } { ...seo.bind( 'title_separator' ) } />
				</div>
				<ImageField label={ __( 'Site image', 'scanvexa-seo' ) } help={ __( 'This image is used as a fallback for posts/pages that don\'t have any images set. Recommended size: 1200x675px.', 'scanvexa-seo' ) } value={ social.values?.default_og_image } onChange={ ( v ) => social.setValue( 'default_og_image', v ) } />
			</Block>
			<Block title={ __( 'Site preferences', 'scanvexa-seo' ) }>
				<Switch label={ __( 'Restrict advanced settings for authors', 'scanvexa-seo' ) } help={ __( 'By default only editors and administrators can access the Advanced section of the editor sidebar. Disabling this allows access to all users.', 'scanvexa-seo' ) } { ...seo.bindToggle( 'restrict_advanced' ) } />
			</Block>
		</SettingsForm>
	);
}
