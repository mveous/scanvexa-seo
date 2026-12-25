/** Global search and sharing defaults. */
import { useEffect } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { Button, TextField } from '../../../components/ui';
import { SettingsForm, useMulti } from '../useSection';
import ImageField from '../yoast/ImageField';
import { Grid, Panel } from '../yoast/panel';

export default function SiteBasics( { meta, onSeparator } ) {
	const form = useMulti( [ 'seo', 'social' ] );
	const [ seo, social ] = form.states;
	const siteName = meta?.site_name || window.location.hostname;
	const separator = ( seo.values?.title_separator || '' ).trim() || '-';

	// The search previews on the other pages use the separator as it was saved.
	const saved = seo.values && ! seo.dirty ? seo.values.title_separator : '';
	useEffect( () => {
		if ( saved ) {
			onSeparator( saved );
		}
	}, [ saved, onSeparator ] );

	return (
		<SettingsForm state={ form }>
			<Panel
				title={ __( 'Site defaults', 'scanvexa-seo' ) }
				description={ __( 'Used across your site in page titles, link previews and structured data.', 'scanvexa-seo' ) }
			>
				<Grid>
					<TextField
						label={ __( 'Alternate site name', 'scanvexa-seo' ) }
						help={ __( 'An acronym or shorter name search engines can use.', 'scanvexa-seo' ) }
						{ ...seo.bind( 'alt_site_name' ) }
					/>
					<TextField
						label={ __( 'Title separator', 'scanvexa-seo' ) }
						help={ sprintf( /* translators: 1: separator, 2: site name. */ __( 'Goes between the page title and site name. Example: Sample page %1$s %2$s', 'scanvexa-seo' ), separator, siteName ) }
						placeholder="-"
						maxLength={ 10 }
						{ ...seo.bind( 'title_separator' ) }
					/>
				</Grid>
				<ImageField
					label={ __( 'Default social image', 'scanvexa-seo' ) }
					help={ __( 'The picture shown when someone shares a page that has no image of its own, for example on Facebook or WhatsApp.', 'scanvexa-seo' ) }
					value={ social.values?.default_og_image }
					onChange={ ( value ) => social.setValue( 'default_og_image', value ) }
				/>
			</Panel>
			<Panel
				title={ __( 'WordPress site information', 'scanvexa-seo' ) }
				description={ __( 'Your site title and tagline are managed in WordPress General Settings.', 'scanvexa-seo' ) }
			>
				<ul className="scvx-settings-site-information">
					<li>{ sprintf( /* translators: %s: site title. */ __( 'Site title: %s', 'scanvexa-seo' ), siteName ) }</li>
					{ seo.values?.tagline && <li>{ sprintf( /* translators: %s: site tagline. */ __( 'Tagline: %s', 'scanvexa-seo' ), seo.values.tagline ) }</li> }
				</ul>
				<Button href={ new URL( 'options-general.php', window.scvxApp.adminUrl ).href }>
					{ __( 'WordPress General Settings', 'scanvexa-seo' ) }
				</Button>
			</Panel>
		</SettingsForm>
	);
}
