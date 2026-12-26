/**
 * Schema settings: who this site represents (organization or person) and
 * the details added to the structured data (JSON-LD).
 */
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';

import { SelectField, TextArea, TextField } from '../../../components/ui';
import { SettingsForm, useSection } from '../useSection';
import { FieldGrid, Section, Span, TabPage } from '../tabkit';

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

export default function Tab() {
	const s = useSection( 'schema' );
	const [ users, setUsers ] = useState( [] );
	const v = s.values || {};
	const person = v.represents === 'person';
	const logo = person ? v.person_image : v.organization_logo;

	useEffect( () => {
		apiFetch( { path: '/wp/v2/users?context=edit&per_page=100&_fields=id,name' } )
			.then( setUsers )
			.catch( () => setUsers( [] ) );
	}, [] );

	const text = ( key, label, extra = {} ) => (
		<TextField label={ label } { ...extra } { ...s.bind( key ) } />
	);

	return (
		<TabPage>
			<SettingsForm state={ s }>
				<Section
					icon="code"
					title={ __( 'Site representation', 'scanvexa-seo' ) }
					help={ __(
						'Tells search engines whether this site is run by an organization or a person. Used in structured data (JSON-LD).',
						'scanvexa-seo'
					) }
				>
					<FieldGrid>
						<SelectField
							label={ __( 'This site represents', 'scanvexa-seo' ) }
							options={ [
								{
									value: 'organization',
									label: __( 'Organization', 'scanvexa-seo' ),
								},
								{ value: 'person', label: __( 'Person', 'scanvexa-seo' ) },
							] }
							{ ...s.bind( 'represents' ) }
						/>
						{ ! person &&
							text( 'organization_name', __( 'Organization name', 'scanvexa-seo' ), {
								help: __( 'Leave empty to use your site title.', 'scanvexa-seo' ),
							} ) }
						{ ! person && (
							<SelectField
								label={ __( 'Organization type', 'scanvexa-seo' ) }
								options={ TYPES.map( ( type ) => ( {
									value: type,
									label: type,
								} ) ) }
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
								value={ v.person_user || 0 }
								onChange={ ( value ) =>
									s.setValue( 'person_user', Number( value ) )
								}
							/>
						) }
						{ text(
							'alt_name',
							person
								? __( 'Alternate name', 'scanvexa-seo' )
								: __( 'Alternate organization name', 'scanvexa-seo' )
						) }
						<Span>
							{ person
								? text(
										'person_image',
										__( 'Personal logo or avatar URL', 'scanvexa-seo' ),
										{ type: 'url', placeholder: 'https://' }
								  )
								: text(
										'organization_logo',
										__( 'Organization logo URL', 'scanvexa-seo' ),
										{
											type: 'url',
											placeholder: 'https://',
											help: __(
												'A square or wide image on your own domain works best.',
												'scanvexa-seo'
											),
										}
								  ) }
						</Span>
					</FieldGrid>
					{ logo && /^https?:\/\//i.test( logo ) && (
						<img className="scvx-tk-logo" src={ logo } alt="" />
					) }
				</Section>

				<Section
					icon="info"
					title={
						person
							? __( 'About this person', 'scanvexa-seo' )
							: __( 'Additional organization info', 'scanvexa-seo' )
					}
					help={ __(
						'Optional. Only filled-in fields are added to the structured data.',
						'scanvexa-seo'
					) }
				>
					<Span>
						<TextArea
							label={ __( 'Description', 'scanvexa-seo' ) }
							rows={ 3 }
							{ ...s.bind( 'description' ) }
						/>
					</Span>
					{ ! person && (
						<FieldGrid>
							{ text( 'email', __( 'Email address', 'scanvexa-seo' ), {
								type: 'email',
							} ) }
							{ text( 'phone', __( 'Phone number', 'scanvexa-seo' ), {
								type: 'tel',
							} ) }
							{ text( 'legal_name', __( 'Legal name', 'scanvexa-seo' ) ) }
							{ text( 'founding_date', __( 'Founding date', 'scanvexa-seo' ), {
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
						</FieldGrid>
					) }
				</Section>

				{ ! person && (
					<Section
						icon="shield"
						title={ __( 'Organization identifiers', 'scanvexa-seo' ) }
						help={ __(
							'Official registration numbers. Add the ones that apply.',
							'scanvexa-seo'
						) }
					>
						<FieldGrid>
							{ text( 'vat_id', __( 'VAT ID', 'scanvexa-seo' ) ) }
							{ text( 'tax_id', __( 'Tax ID', 'scanvexa-seo' ) ) }
							{ text( 'iso6523', __( 'ISO 6523', 'scanvexa-seo' ) ) }
							{ text( 'duns', __( 'DUNS', 'scanvexa-seo' ) ) }
							{ text( 'lei_code', __( 'LEI code', 'scanvexa-seo' ) ) }
							{ text( 'naics', __( 'NAICS', 'scanvexa-seo' ) ) }
						</FieldGrid>
					</Section>
				) }
			</SettingsForm>
		</TabPage>
	);
}
