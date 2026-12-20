/**
 * Social tab: default share image, app ids and social profile links.
 */
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { TextField } from '../../../components/ui';
import { FieldGrid, Hint, SettingsCard } from '../parts';
import { SettingsForm, useSection } from '../useSection';

const isUrl = ( value ) => /^https?:\/\/[^\s/$.?#][^\s]*$/i.test( value );

/** URL input with an inline hint when the value does not look like http(s)://... */
function UrlField( { label, value, onChange, help } ) {
	const bad = value !== '' && ! isUrl( value );
	return (
		<div className={ `scvx-st-field ${ bad ? 'is-invalid' : '' }` }>
			<TextField
				type="url"
				label={ label }
				placeholder="https://"
				value={ value }
				onChange={ onChange }
				help={ help }
			/>
			{ bad && (
				<Hint tone="danger">
					{ __( 'Enter a full address that starts with https://', 'scanvexa-seo' ) }
				</Hint>
			) }
		</div>
	);
}

export default function SocialTab() {
	const s = useSection( 'social' );
	const [ broken, setBroken ] = useState( '' );
	const profiles = {
		facebook_url: __( 'Facebook', 'scanvexa-seo' ),
		instagram_url: __( 'Instagram', 'scanvexa-seo' ),
		linkedin_url: __( 'LinkedIn', 'scanvexa-seo' ),
		youtube_url: __( 'YouTube', 'scanvexa-seo' ),
		pinterest_url: __( 'Pinterest', 'scanvexa-seo' ),
		mastodon_url: __( 'Mastodon', 'scanvexa-seo' ),
	};
	const image = s.values?.default_og_image || '';

	return (
		<SettingsForm state={ s }>
			<SettingsCard
				icon="share"
				title={ __( 'Sharing defaults', 'scanvexa-seo' ) }
				description={ __(
					'How your pages look when shared on social networks.',
					'scanvexa-seo'
				) }
			>
				<UrlField
					label={ __( 'Default social share image URL', 'scanvexa-seo' ) }
					help={ __( 'Used when a page has no featured image.', 'scanvexa-seo' ) }
					value={ image }
					onChange={ ( v ) => {
						setBroken( '' );
						s.setValue( 'default_og_image', v );
					} }
				/>
				{ image && isUrl( image ) && broken !== image && (
					<img
						className="scvx-st-thumb"
						src={ image }
						alt=""
						onError={ () => setBroken( image ) }
					/>
				) }
				{ broken === image && image && (
					<Hint tone="warn">
						{ __(
							'This image could not be loaded. Check the address.',
							'scanvexa-seo'
						) }
					</Hint>
				) }
				<FieldGrid>
					<TextField
						label={ __( 'Facebook App ID', 'scanvexa-seo' ) }
						{ ...s.bind( 'facebook_app_id' ) }
					/>
					<TextField
						label={ __( 'X (Twitter) username', 'scanvexa-seo' ) }
						placeholder="yourhandle"
						{ ...s.bind( 'twitter_username' ) }
					/>
				</FieldGrid>
			</SettingsCard>

			<SettingsCard
				icon="globe"
				title={ __( 'Social profiles', 'scanvexa-seo' ) }
				description={ __(
					'Added to your Organization schema as sameAs links so search engines can connect your site to your profiles.',
					'scanvexa-seo'
				) }
			>
				<FieldGrid>
					{ Object.entries( profiles ).map( ( [ key, label ] ) => (
						<UrlField key={ key } label={ label } { ...s.bind( key ) } />
					) ) }
				</FieldGrid>
			</SettingsCard>
		</SettingsForm>
	);
}
