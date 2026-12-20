/** Site representation: organization or person, profiles and details (structured data). */
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';

import { ChevronIcon } from '../../../components/icons';
import { SelectField, TextArea, TextField } from '../../../components/ui';
import { Segmented } from '../parts';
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
	const [ showIds, setShowIds ] = useState( null );
	const idsOpen = showIds ?? hasIds;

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
				lead
				title={ __( 'Site representation', 'scanvexa-seo' ) }
				description={ __(
					'Choose whether this site represents an organization or a person. Search engines read this from your structured data (JSON-LD).',
					'scanvexa-seo'
				) }
				actions={
					<Segmented
						label={ __( 'This site represents', 'scanvexa-seo' ) }
						options={ [
							{ value: 'organization', label: __( 'Organization', 'scanvexa-seo' ) },
							{ value: 'person', label: __( 'Person', 'scanvexa-seo' ) },
						] }
						{ ...s.bind( 'represents' ) }
					/>
				}
			>
				<Grid>
					{ ! person &&
						t( 'organization_name', __( 'Organization name', 'scanvexa-seo' ) ) }
					{ ! person && (
						<SelectField
							label={ __( 'Organization type', 'scanvexa-seo' ) }
							options={ TYPES.map( ( x ) => ( { value: x, label: x } ) ) }
							{ ...s.bind( 'organization_type' ) }
						/>
					) }
					{ person && (
						<SelectField
							label={ __( 'Select a user', 'scanvexa-seo' ) }
							options={ [
								{ value: 0, label: __( '— Select —', 'scanvexa-seo' ) },
								...users.map( ( u ) => ( { value: u.id, label: u.name } ) ),
							] }
							value={ s.values?.person_user || 0 }
							onChange={ ( v ) => s.setValue( 'person_user', Number( v ) ) }
						/>
					) }
					{ t(
						'alt_name',
						person
							? __( 'Alternate name (optional)', 'scanvexa-seo' )
							: __( 'Alternate organization name (optional)', 'scanvexa-seo' ),
						{ placeholder: __( 'Short name or trading name', 'scanvexa-seo' ) }
					) }
					{ ! person && (
						<ImageField
							label={ __( 'Organization logo', 'scanvexa-seo' ) }
							value={ s.values?.organization_logo }
							onChange={ ( v ) => s.setValue( 'organization_logo', v ) }
							help={ __(
								'A square or wide image on your own domain works best.',
								'scanvexa-seo'
							) }
						/>
					) }
					{ person && (
						<ImageField
							label={ __( 'Personal logo or avatar', 'scanvexa-seo' ) }
							value={ s.values?.person_image }
							onChange={ ( v ) => s.setValue( 'person_image', v ) }
						/>
					) }
				</Grid>
			</Panel>

			<Panel
				title={ __( 'Social & web profiles', 'scanvexa-seo' ) }
				description={ __(
					'Your other profiles on the web. They are added as sameAs links in your structured data.',
					'scanvexa-seo'
				) }
			>
				<Grid>
					{ [
						[ 'facebook_url', 'Facebook' ],
						[ 'instagram_url', 'Instagram' ],
						[ 'linkedin_url', 'LinkedIn' ],
						[ 'youtube_url', 'YouTube' ],
						[ 'pinterest_url', 'Pinterest' ],
						[ 'mastodon_url', 'Mastodon' ],
					].map( ( [ key, label ] ) => (
						<TextField
							key={ key }
							type="url"
							label={ label }
							placeholder="https://"
							{ ...social.bind( key ) }
						/>
					) ) }
					<TextField
						label={ __( 'X username', 'scanvexa-seo' ) }
						placeholder="yourhandle"
						{ ...social.bind( 'twitter_username' ) }
					/>
					<TextField
						label={ __( 'Facebook App ID', 'scanvexa-seo' ) }
						{ ...social.bind( 'facebook_app_id' ) }
					/>
				</Grid>
			</Panel>

			<Panel
				title={
					person
						? __( 'About this person', 'scanvexa-seo' )
						: __( 'Additional organization info', 'scanvexa-seo' )
				}
				description={ __(
					'Optional. Only filled-in fields are added to your structured data.',
					'scanvexa-seo'
				) }
			>
				<div className="scvx-gp-fields">
					<TextArea
						label={ __( 'Description', 'scanvexa-seo' ) }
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
							{ t( 'email', __( 'Contact email', 'scanvexa-seo' ), {
								type: 'email',
							} ) }
							{ t( 'phone', __( 'Phone number', 'scanvexa-seo' ), { type: 'tel' } ) }
							{ t( 'legal_name', __( 'Legal name', 'scanvexa-seo' ) ) }
							{ t( 'founding_date', __( 'Founding date', 'scanvexa-seo' ), {
								type: 'date',
							} ) }
							<SelectField
								label={ __( 'Number of employees', 'scanvexa-seo' ) }
								options={ EMPLOYEES.map( ( e ) => ( {
									value: e,
									label: e || __( '— Select —', 'scanvexa-seo' ),
								} ) ) }
								{ ...s.bind( 'employees' ) }
							/>
						</Grid>
					) }
				</div>

				{ ! person && (
					<div className="scvx-gp-section">
						<button
							type="button"
							className="scvx-gp-disclose"
							aria-expanded={ idsOpen }
							aria-controls="scvx-gp-ids"
							onClick={ () => setShowIds( ! idsOpen ) }
						>
							<ChevronIcon
								size={ 16 }
								className={ idsOpen ? 'is-open' : undefined }
							/>
							{ idsOpen
								? __( 'Hide official registry IDs', 'scanvexa-seo' )
								: __(
										'Show official registry IDs (VAT, Tax ID, DUNS, LEI, NAICS)',
										'scanvexa-seo'
								  ) }
						</button>
						<div id="scvx-gp-ids" hidden={ ! idsOpen }>
							<Grid cols={ 3 }>
								{ t( 'vat_id', __( 'VAT ID', 'scanvexa-seo' ) ) }
								{ t( 'tax_id', __( 'Tax ID', 'scanvexa-seo' ) ) }
								{ t( 'duns', __( 'DUNS', 'scanvexa-seo' ) ) }
								{ t( 'iso6523', __( 'ISO 6523', 'scanvexa-seo' ) ) }
								{ t( 'lei_code', __( 'LEI code', 'scanvexa-seo' ) ) }
								{ t( 'naics', __( 'NAICS', 'scanvexa-seo' ) ) }
							</Grid>
						</div>
					</div>
				) }
			</Panel>
		</SettingsForm>
	);
}
