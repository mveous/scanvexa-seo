/**
 * Multilingual: detected plugin and languages, hreflang, sitemap alternates
 * and language-aware AI. Talks to scvx/v1/multilingual (option scvx_multilingual).
 */
import { __, sprintf } from '@wordpress/i18n';

import { Chip, SelectField } from '../../../components/ui';
import { SettingsForm } from '../useSection';
import {
	FieldGrid,
	KeyValues,
	Rows,
	Section,
	StatusBanner,
	TabPage,
	ToggleRow,
	useModuleSection,
} from '../tabkit';

export default function Tab() {
	const s = useModuleSection( 'multilingual' );
	const v = s.values || {};
	const st = s.payload?.status || {};
	const languages = st.languages || [];

	return (
		<TabPage>
			{ s.payload && ! st.active && (
				<StatusBanner
					tone="off"
					icon="language"
					title={ __( 'No multilingual plugin detected', 'scanvexa-seo' ) }
					text={ __(
						'Install and activate Polylang or WPML and these options will apply automatically. Until then this module does nothing.',
						'scanvexa-seo'
					) }
				>
					<Chip tone="off">{ __( 'Not detected', 'scanvexa-seo' ) }</Chip>
				</StatusBanner>
			) }
			{ st.active && (
				<>
					<StatusBanner
						tone="ok"
						icon="language"
						title={ sprintf(
							/* translators: %s: name of the multilingual plugin */
							__( '%s detected', 'scanvexa-seo' ),
							st.plugin
						) }
						text={ __( 'Language alternates are handled for you.', 'scanvexa-seo' ) }
					>
						<Chip tone="ok" icon="check">
							{ __( 'Active', 'scanvexa-seo' ) }
						</Chip>
						<Chip tone={ st.hreflang_active ? 'ok' : 'off' }>
							{ st.hreflang_active
								? __( 'hreflang by Scanvexa SEO', 'scanvexa-seo' )
								: __( 'hreflang by the other plugin or off', 'scanvexa-seo' ) }
						</Chip>
					</StatusBanner>
					<Section
						icon="globe"
						title={ __( 'Detected setup', 'scanvexa-seo' ) }
						help={ __( 'What we found on this site.', 'scanvexa-seo' ) }
					>
						<KeyValues
							rows={ [
								[ __( 'Detected plugin', 'scanvexa-seo' ), st.plugin ],
								[
									__( 'Languages', 'scanvexa-seo' ),
									languages.length ? (
										<span className="scvx-tk-chips">
											{ languages.map( ( l ) => (
												<Chip
													key={ l.code || l.hreflang }
													tone="off"
												>{ `${ l.name } (${ l.hreflang })` }</Chip>
											) ) }
										</span>
									) : (
										'-'
									),
								],
								[
									__( 'Default language', 'scanvexa-seo' ),
									st.default_language || '-',
								],
								[
									__( 'Posts with translations', 'scanvexa-seo' ),
									sprintf(
										/* translators: 1: translated count, 2: checked count */
										__(
											'%1$d of the %2$d most recent published items',
											'scanvexa-seo'
										),
										st.translated,
										st.checked
									),
								],
							] }
						/>
					</Section>
				</>
			) }

			<SettingsForm state={ s }>
				<Section
					icon="language"
					title={ __( 'Settings', 'scanvexa-seo' ) }
					help={ __(
						'Control how language versions of your pages are described to search engines and AI.',
						'scanvexa-seo'
					) }
				>
					<FieldGrid>
						<SelectField
							label={ __( 'Output hreflang tags', 'scanvexa-seo' ) }
							help={ __(
								'Only published, indexable translations are listed. When on, the other plugin’s tags are switched off so they are never duplicated.',
								'scanvexa-seo'
							) }
							value={ v.output_hreflang ?? 'auto' }
							options={ [
								{
									value: 'auto',
									label: __(
										'Automatic (only if the multilingual plugin does not print them)',
										'scanvexa-seo'
									),
								},
								{
									value: '1',
									label: __(
										'On (replace the multilingual plugin’s own tags)',
										'scanvexa-seo'
									),
								},
								{ value: '0', label: __( 'Off', 'scanvexa-seo' ) },
							] }
							onChange={ ( value ) => s.setValue( 'output_hreflang', value ) }
						/>
						<SelectField
							label={ __( 'x-default language', 'scanvexa-seo' ) }
							value={ v.x_default || '' }
							options={ [
								{
									value: '',
									label: __(
										'Use the default language of the multilingual plugin',
										'scanvexa-seo'
									),
								},
								...languages.map( ( l ) => ( { value: l.code, label: l.name } ) ),
							] }
							onChange={ ( value ) => s.setValue( 'x_default', value ) }
						/>
					</FieldGrid>
					<Rows>
						<ToggleRow
							label={ __(
								'Add language alternates to the XML sitemap',
								'scanvexa-seo'
							) }
							checked={ !! v.sitemap }
							onChange={ ( on ) => s.setValue( 'sitemap', on ) }
						/>
						<ToggleRow
							label={ __( 'Language-aware AI', 'scanvexa-seo' ) }
							help={ __(
								'Answer in the language of the post being worked on.',
								'scanvexa-seo'
							) }
							checked={ !! v.ai }
							onChange={ ( on ) => s.setValue( 'ai', on ) }
						/>
					</Rows>
				</Section>
			</SettingsForm>
		</TabPage>
	);
}
