/**
 * Schema settings: the organization described in your structured data.
 */
import { __ } from '@wordpress/i18n';

import { SelectField, TextField } from '../../../components/ui';
import { SettingsForm, useSection } from '../useSection';
import { FieldGrid, Section, Span, TabPage } from '../tabkit';

const TYPES = [ 'Organization', 'LocalBusiness', 'Corporation', 'EducationalOrganization', 'NGO' ];

export default function Tab() {
	const s = useSection( 'schema' );
	const logo = s.values?.organization_logo;

	return (
		<TabPage>
			<SettingsForm state={ s }>
				<Section
					icon="code"
					title={ __( 'Organization', 'scanvexa-seo' ) }
					help={ __( 'Used in the structured data (JSON-LD) that tells search engines who runs this site.', 'scanvexa-seo' ) }
				>
					<FieldGrid>
						<TextField label={ __( 'Organization name', 'scanvexa-seo' ) } { ...s.bind( 'organization_name' ) } />
						<SelectField
							label={ __( 'Organization type', 'scanvexa-seo' ) }
							options={ TYPES.map( ( type ) => ( { value: type, label: type } ) ) }
							{ ...s.bind( 'organization_type' ) }
						/>
						<Span>
							<TextField
								type="url"
								label={ __( 'Organization logo URL', 'scanvexa-seo' ) }
								help={ __( 'A square or wide image on your own domain works best.', 'scanvexa-seo' ) }
								placeholder="https://"
								{ ...s.bind( 'organization_logo' ) }
							/>
						</Span>
					</FieldGrid>
					{ logo && /^https?:\/\//i.test( logo ) && <img className="scvx-tk-logo" src={ logo } alt="" /> }
				</Section>
			</SettingsForm>
		</TabPage>
	);
}
