/**
 * Content settings: focus keyword, AI-search (GEO) checks, freshness window.
 */
import { __ } from '@wordpress/i18n';

import { TextField } from '../../../components/ui';
import { SettingsForm, useSection } from '../useSection';
import { FieldGrid, Rows, Section, TabPage, ToggleRow } from '../tabkit';

export default function Tab() {
	const s = useSection( 'content' );
	const v = s.values || {};

	return (
		<TabPage>
			<SettingsForm state={ s }>
				<Section
					icon="edit"
					title={ __( 'Editor analysis', 'scanvexa-seo' ) }
					help={ __(
						'Control what the post editor checks while you write.',
						'scanvexa-seo'
					) }
				>
					<Rows>
						<ToggleRow
							label={ __(
								'Focus keyword and keyword-based analysis',
								'scanvexa-seo'
							) }
							help={ __(
								'Shows the focus keyword field and the keyword checks in the post editor.',
								'scanvexa-seo'
							) }
							{ ...s.bindToggle( 'focus_keyword_enabled' ) }
						/>
					</Rows>
				</Section>

				<Section
					icon="bulb"
					title={ __( 'AI-search readiness', 'scanvexa-seo' ) }
					help={ __(
						'Heuristic checks that help AI assistants understand and quote your pages.',
						'scanvexa-seo'
					) }
				>
					<Rows>
						<ToggleRow
							label={ __(
								'Include AI-search (GEO) readiness checks in scans',
								'scanvexa-seo'
							) }
							help={ __(
								'Local heuristics only: robots.txt rules for AI crawlers, direct-answer paragraphs, question headings, lists/tables, content freshness and Article/FAQ/HowTo schema. The score is a readiness heuristic and does not measure or predict citations.',
								'scanvexa-seo'
							) }
							{ ...s.bindToggle( 'geo_enabled' ) }
						/>
					</Rows>
					{ v.geo_enabled && (
						<FieldGrid>
							<TextField
								type="number"
								min={ 1 }
								max={ 60 }
								label={ __(
									'Treat content as fresh for (months)',
									'scanvexa-seo'
								) }
								help={ __( 'Between 1 and 60 months.', 'scanvexa-seo' ) }
								{ ...s.bind( 'geo_fresh_months' ) }
							/>
						</FieldGrid>
					) }
				</Section>
			</SettingsForm>
		</TabPage>
	);
}
