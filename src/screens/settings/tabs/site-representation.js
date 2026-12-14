/** Site representation: organization or person, profiles and details. */
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';

import { SelectField, TextArea, TextField } from '../../../components/ui';
import { Segmented } from '../parts';
import { SettingsForm, useMulti } from '../useSection';
import { Block } from '../yoast/blocks';
import ImageField from '../yoast/ImageField';

const TYPES = [ 'Organization', 'LocalBusiness', 'Corporation', 'EducationalOrganization', 'NGO' ];
const EMPLOYEES = [ '', '1-10', '11-50', '51-200', '201-500', '501-1000', '1001-5000', '5001-10000', '10001+' ];

export default function SiteRepresentation() {
	const m = useMulti( [ 'schema', 'social' ] );
	const [ s, social ] = m.states;
	const [ users, setUsers ] = useState( [] );
	const person = s.values?.represents === 'person';

	useEffect( () => {
		apiFetch( { path: '/wp/v2/users?context=edit&per_page=100&_fields=id,name' } ).then( setUsers ).catch( () => setUsers( [] ) );
	}, [] );

	const t = ( key, label, extra = {} ) => <TextField label={ label } { ...extra } { ...s.bind( key ) } />;

	return (
		<SettingsForm state={ m }>
			<Block title={ __( 'Organization/person', 'scanvexa-seo' ) } description={ __( 'Choose whether your site represents an organization or a person. This is used in the structured data (JSON-LD) that tells search engines who runs the site.', 'scanvexa-seo' ) }>
				<Segmented label={ __( 'This site represents', 'scanvexa-seo' ) } options={ [ { value: 'organization', label: __( 'Organization', 'scanvexa-seo' ) }, { value: 'person', label: __( 'Person', 'scanvexa-seo' ) } ] } { ...s.bind( 'represents' ) } />
				{ ! person && t( 'organization_name', __( 'Organization name', 'scanvexa-seo' ) ) }
				{ ! person && <SelectField label={ __( 'Organization type', 'scanvexa-seo' ) } options={ TYPES.map( ( x ) => ( { value: x, label: x } ) ) } { ...s.bind( 'organization_type' ) } /> }
				{ t( 'alt_name', __( 'Alternate organization name', 'scanvexa-seo' ) ) }
				{ ! person && <ImageField label={ __( 'Organization logo', 'scanvexa-seo' ) } value={ s.values?.organization_logo } onChange={ ( v ) => s.setValue( 'organization_logo', v ) } help={ __( 'A square or wide image on your own domain works best.', 'scanvexa-seo' ) } /> }
				{ person && <SelectField label={ __( 'Select a user', 'scanvexa-seo' ) } options={ [ { value: 0, label: __( '— Select —', 'scanvexa-seo' ) }, ...users.map( ( u ) => ( { value: u.id, label: u.name } ) ) ] } value={ s.values?.person_user || 0 } onChange={ ( v ) => s.setValue( 'person_user', Number( v ) ) } /> }
				{ person && <ImageField label={ __( 'Personal logo or avatar', 'scanvexa-seo' ) } value={ s.values?.person_image } onChange={ ( v ) => s.setValue( 'person_image', v ) } /> }
			</Block>

			<Block title={ __( 'Other profiles', 'scanvexa-seo' ) } description={ __( 'Tell us about the other profiles on the web that are related to your site. They are added as sameAs links in your structured data.', 'scanvexa-seo' ) }>
				{ [ [ 'facebook_url', 'Facebook' ], [ 'instagram_url', 'Instagram' ], [ 'linkedin_url', 'LinkedIn' ], [ 'youtube_url', 'YouTube' ], [ 'pinterest_url', 'Pinterest' ], [ 'mastodon_url', 'Mastodon' ] ].map( ( [ key, label ] ) => (
					<TextField key={ key } type="url" label={ label } placeholder="https://" { ...social.bind( key ) } />
				) ) }
				<TextField label={ __( 'X username', 'scanvexa-seo' ) } placeholder="yourhandle" { ...social.bind( 'twitter_username' ) } />
				<TextField label={ __( 'Facebook App ID', 'scanvexa-seo' ) } { ...social.bind( 'facebook_app_id' ) } />
			</Block>

			<Block title={ person ? __( 'About this person', 'scanvexa-seo' ) : __( 'Additional organization info', 'scanvexa-seo' ) } description={ __( 'Optional. Only filled-in fields are added to the structured data.', 'scanvexa-seo' ) }>
				<TextArea label={ __( 'Description', 'scanvexa-seo' ) } rows={ 3 } { ...s.bind( 'description' ) } />
				{ ! person && (
					<>
						{ t( 'email', __( 'Email address', 'scanvexa-seo' ), { type: 'email' } ) }
						{ t( 'phone', __( 'Phone number', 'scanvexa-seo' ), { type: 'tel' } ) }
						{ t( 'legal_name', __( 'Legal name', 'scanvexa-seo' ) ) }
						{ t( 'founding_date', __( 'Founding date', 'scanvexa-seo' ), { type: 'date' } ) }
						<SelectField label={ __( 'Number of employees', 'scanvexa-seo' ) } options={ EMPLOYEES.map( ( e ) => ( { value: e, label: e || __( '— Select —', 'scanvexa-seo' ) } ) ) } { ...s.bind( 'employees' ) } />
					</>
				) }
			</Block>

			{ ! person && (
				<Block title={ __( 'Organization identifiers', 'scanvexa-seo' ) } description={ __( 'Official registration numbers. Add the ones that apply.', 'scanvexa-seo' ) }>
					{ t( 'vat_id', __( 'VAT ID', 'scanvexa-seo' ) ) }
					{ t( 'tax_id', __( 'Tax ID', 'scanvexa-seo' ) ) }
					{ t( 'iso6523', __( 'ISO 6523', 'scanvexa-seo' ) ) }
					{ t( 'duns', __( 'DUNS', 'scanvexa-seo' ) ) }
					{ t( 'lei_code', __( 'LEI code', 'scanvexa-seo' ) ) }
					{ t( 'naics', __( 'NAICS', 'scanvexa-seo' ) ) }
				</Block>
			) }
		</SettingsForm>
	);
}
