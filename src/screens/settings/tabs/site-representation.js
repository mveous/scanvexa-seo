/** Site representation: organization or person, profiles and details (structured data). */
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';

import { SelectField, TextArea, TextField } from '../../../components/ui';
import { Advanced } from '../tabkit';
import { SettingsForm, useMulti } from '../useSection';
import ImageField from '../yoast/ImageField';
import { Grid, Panel } from '../yoast/panel';

const TYPES = [ 'Organization', 'LocalBusiness', 'Corporation', 'EducationalOrganization', 'NGO' ];
const EMPLOYEES = [
	'',
	'1-10',
	'11-50',
	'51-200',
	'201-500',
	'501-1000',
	'1001-5000',
	'5001-10000',
	'10001+',
];
const IDENTIFIERS = [ 'vat_id', 'tax_id', 'iso6523', 'duns', 'lei_code', 'naics' ];

export default function SiteRepresentation() {
	const m = useMulti( [ 'schema', 'social' ] );
	const [ s, social ] = m.states;
	const [ users, setUsers ] = useState( [] );
	const person = s.values?.represents === 'person';
	// Registry IDs start collapsed unless one is already filled in.
	const hasIds = IDENTIFIERS.some( ( key ) => ( s.values?.[ key ] || '' ) !== '' );

	useEffect( () => {
		apiFetch( { path: '/wp/v2/users?context=edit&per_page=100&_fields=id,name' } )
			.then( setUsers )
			.catch( () => setUsers( [] ) );
	}, [] );

	const t = ( key, label, extra = {} ) => (
		<TextField label={ label } { ...extra } { ...s.bind( key ) } />
	);

	return (
		<SettingsForm state={ m }>
			<Panel
				title={ __( 'Site representation', 'scanvexa-seo' ) }
				description={ __(
					'Tells search engines who is behind this site. Added as structured data to your posts and pages.',
					'scanvexa-seo'
				) }
			>
				<Grid>
					<SelectField
						label={ __( 'This site represents', 'scanvexa-seo' ) }
						help={ __( 'Choose Person for a personal site or portfolio.', 'scanvexa-seo' ) }
						options={ [
							{ value: 'organization', label: __( 'Organization', 'scanvexa-seo' ) },
							{ value: 'person', label: __( 'Person', 'scanvexa-seo' ) },
						] }
						{ ...s.bind( 'represents' ) }
					/>
					{ ! person &&
						t( 'organization_name', __( 'Organization name', 'scanvexa-seo' ), {
							help: __( 'The public name of your business or group. Leave empty to use your site title.', 'scanvexa-seo' ),
						} ) }
					{ ! person && (
						<SelectField
							label={ __( 'Organization type', 'scanvexa-seo' ) }
							help={ __( 'Pick the closest match, or Organization if unsure.', 'scanvexa-seo' ) }
							options={ TYPES.map( ( x ) => ( { value: x, label: x } ) ) }
							{ ...s.bind( 'organization_type' ) }
						/>
					) }
					{ person && (
						<SelectField
							label={ __( 'WordPress user', 'scanvexa-seo' ) }
							help={ __( 'The person behind this site. Their display name is used.', 'scanvexa-seo' ) }
							options={ [
								{ value: 0, label: __( '— Select —', 'scanvexa-seo' ) },
								...users.map( ( u ) => ( { value: u.id, label: u.name } ) ),
							] }
							value={ s.values?.person_user || 0 }
							onChange={ ( v ) => s.setValue( 'person_user', Number( v ) ) }
						/>
					) }
					{ t( 'alt_name', __( 'Alternate name', 'scanvexa-seo' ), {
						placeholder: __( 'Short name or trading name', 'scanvexa-seo' ),
						help: __( 'Another name people know you by.', 'scanvexa-seo' ),
					} ) }
				</Grid>
				<ImageField
					key={ person ? 'person' : 'organization' }
					label={
						person
							? __( 'Personal image', 'scanvexa-seo' )
							: __( 'Organization logo', 'scanvexa-seo' )
					}
					help={ __( 'Used in structured data.', 'scanvexa-seo' ) }
					value={ person ? s.values?.person_image : s.values?.organization_logo }
					onChange={ ( v ) =>
						s.setValue( person ? 'person_image' : 'organization_logo', v )
					}
				/>
			</Panel>

			<Advanced
				title={ __( 'Social profiles', 'scanvexa-seo' ) }
				description={ __( 'Links your official accounts to this site in your structured data.', 'scanvexa-seo' ) }
			>
				<Grid>
					{ [
						[ 'facebook_url', 'Facebook', 'https://facebook.com/yourpage' ],
						[ 'instagram_url', 'Instagram', 'https://instagram.com/yourname' ],
						[ 'linkedin_url', 'LinkedIn', 'https://linkedin.com/company/yourname' ],
						[ 'youtube_url', 'YouTube', 'https://youtube.com/@yourname' ],
						[ 'pinterest_url', 'Pinterest', 'https://pinterest.com/yourname' ],
						[ 'mastodon_url', 'Mastodon', 'https://mastodon.social/@yourname' ],
					].map( ( [ key, label, example ] ) => (
						<TextField
							key={ key }
							type="url"
							label={ sprintf(
								/* translators: %s: social network name */ __(
									'%s profile URL',
									'scanvexa-seo'
								),
								label
							) }
							help={ sprintf(
								/* translators: %s: example profile address */ __(
									'For example, %s',
									'scanvexa-seo'
								),
								example
							) }
							placeholder="https://"
							{ ...social.bind( key ) }
						/>
					) ) }
					<TextField
						label={ __( 'X username', 'scanvexa-seo' ) }
						help={ __( 'Added to X link previews and your structured data.', 'scanvexa-seo' ) }
						placeholder="yourhandle"
						{ ...social.bind( 'twitter_username' ) }
					/>
				</Grid>
			</Advanced>

			<Advanced
				title={ __( 'Additional details', 'scanvexa-seo' ) }
				description={ __( 'Optional facts for your structured data, which search engines can read.', 'scanvexa-seo' ) }
			>
				<div className="scvx-gp-fields">
					<TextArea
						label={ __( 'Description', 'scanvexa-seo' ) }
						help={ __( 'One or two sentences about who you are and what you do.', 'scanvexa-seo' ) }
						rows={ 2 }
						placeholder={
							person
								? ''
								: __(
										'A short summary of what your organization does',
										'scanvexa-seo'
								  )
						}
						{ ...s.bind( 'description' ) }
					/>
					{ ! person && (
						<Grid>
							{ t( 'email', __( 'Public contact email', 'scanvexa-seo' ), {
								type: 'email',
								help: __( 'Visible in your page source, so use a public address.', 'scanvexa-seo' ),
							} ) }
							{ t( 'phone', __( 'Public phone number', 'scanvexa-seo' ), {
								type: 'tel',
								help: __( 'Visible in your page source. Include the country code.', 'scanvexa-seo' ),
							} ) }
							{ t( 'legal_name', __( 'Legal name', 'scanvexa-seo' ), {
								help: __( 'Your registered business name, if it is different.', 'scanvexa-seo' ),
							} ) }
							{ t( 'founding_date', __( 'Founding date', 'scanvexa-seo' ), {
								type: 'date',
								help: __( 'The date your organization started.', 'scanvexa-seo' ),
							} ) }
							<SelectField
								label={ __( 'Number of employees', 'scanvexa-seo' ) }
								help={ __( 'The range that fits your organization.', 'scanvexa-seo' ) }
								options={ EMPLOYEES.map( ( e ) => ( {
									value: e,
									label: e || __( '— Select —', 'scanvexa-seo' ),
								} ) ) }
								{ ...s.bind( 'employees' ) }
							/>
						</Grid>
					) }
				</div>
			</Advanced>

			{ ! person && (
				<Advanced
					title={ __( 'Organization registry IDs', 'scanvexa-seo' ) }
					description={ __(
						'Official numbers that identify your business in structured data. Fill in only the ones you have.',
						'scanvexa-seo'
					) }
					defaultOpen={ hasIds }
				>
					<Grid>
						{ t( 'vat_id', __( 'VAT ID', 'scanvexa-seo' ), {
							help: __( 'Your value added tax number.', 'scanvexa-seo' ),
						} ) }
						{ t( 'tax_id', __( 'Tax ID', 'scanvexa-seo' ), {
							help: __( 'Your business tax number, such as an EIN in the US.', 'scanvexa-seo' ),
						} ) }
						{ t( 'duns', __( 'DUNS', 'scanvexa-seo' ), {
							help: __( 'The nine-digit number from Dun & Bradstreet.', 'scanvexa-seo' ),
						} ) }
						{ t( 'iso6523', __( 'ISO 6523', 'scanvexa-seo' ), {
							help: __( 'Starts with a four-digit code, such as 0060:123456789.', 'scanvexa-seo' ),
						} ) }
						{ t( 'lei_code', __( 'LEI code', 'scanvexa-seo' ), {
							help: __( 'Your 20-character Legal Entity Identifier.', 'scanvexa-seo' ),
						} ) }
						{ t( 'naics', __( 'NAICS', 'scanvexa-seo' ), {
							help: __( 'The code for your industry in North America.', 'scanvexa-seo' ),
						} ) }
					</Grid>
				</Advanced>
			) }
		</SettingsForm>
	);
}
