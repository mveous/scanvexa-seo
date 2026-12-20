/**
 * Shared card page for archives that can be switched off (author, date, format):
 * a lead card with the on/off switch, then search appearance when it is on.
 *
 *   enabled / setEnabled   On when the archive exists (off = 301 to the home page).
 *   shown / setShown       On when it may be indexed (off = noindex).
 *   title / description    Current templates; onTemplate( field, value ).
 */
import { __ } from '@wordpress/i18n';

import { SettingsForm, useSection } from '../useSection';
import { Hint } from '../parts';
import { Switch, useTemplateTools } from './blocks';
import { HeadSwitch, Preview, Templates } from './appearance';
import { Panel } from './panel';
import { DEFAULT_TITLE } from '../tabs/titles';

export function ArchiveCard( {
	state,
	meta,
	heading,
	intro,
	enableLabel,
	enabled,
	setEnabled,
	shown,
	setShown,
	showLabel,
	title,
	description,
	placeholder,
	onTemplate,
	url,
	sample,
	featured,
	fallback,
} ) {
	const tools = useTemplateTools( meta );
	return (
		<SettingsForm state={ state }>
			<Panel
				lead
				title={ heading }
				description={ intro }
				actions={
					<HeadSwitch label={ enableLabel } checked={ enabled } onChange={ setEnabled } />
				}
			>
				{ ! enabled && (
					<Hint>
						{ __(
							'Off: these archive URLs redirect (301) to your home page, so search engines drop them over time.',
							'scanvexa-seo'
						) }
					</Hint>
				) }
				{ enabled && (
					<div className="scvx-gp-section scvx-gp-section--flush">
						<div className="scvx-gp-section__head">
							<div>
								<h3 className="scvx-gp__title">
									{ __( 'Search appearance', 'scanvexa-seo' ) }
								</h3>
								<p className="scvx-gp__desc">
									{ __(
										'How these archive pages look in search results.',
										'scanvexa-seo'
									) }
								</p>
							</div>
						</div>
						<div className="scvx-gp-switches">
							<Switch
								label={
									showLabel || __( 'Show in search results', 'scanvexa-seo' )
								}
								help={ __(
									'When off, these pages get a noindex tag and are left out of the sitemap.',
									'scanvexa-seo'
								) }
								checked={ shown }
								onChange={ setShown }
							/>
						</div>
						<Preview
							url={ url }
							title={ title || placeholder }
							description={ description }
							sep={ tools.sep }
							sample={ sample }
							fallback={
								fallback ||
								__(
									'No meta description template: none is added to these pages.',
									'scanvexa-seo'
								)
							}
						/>
						<Templates
							tools={ tools }
							title={ title }
							description={ description }
							placeholder={ placeholder }
							titleLabel={ __( 'SEO title', 'scanvexa-seo' ) }
							descLabel={ __( 'Meta description', 'scanvexa-seo' ) }
							featured={ featured }
							onChange={ onTemplate }
						/>
					</div>
				) }
			</Panel>
		</SettingsForm>
	);
}

/** Author and date archives: stored as disable_*, noindex_* and {kind}_title / {kind}_description. */
export function ArchivePage( {
	meta,
	kind,
	enableKey,
	noindexKey,
	heading,
	intro,
	label,
	url,
	sample,
	featured,
} ) {
	const s = useSection( 'titles' );
	const v = s.values || {};
	return (
		<ArchiveCard
			state={ s }
			meta={ meta }
			heading={ heading }
			intro={ intro }
			enableLabel={ label }
			enabled={ ! v[ enableKey ] }
			setEnabled={ ( on ) => s.setValue( enableKey, ! on ) }
			shown={ ! v[ noindexKey ] }
			setShown={ ( on ) => s.setValue( noindexKey, ! on ) }
			title={ v[ `${ kind }_title` ] || '' }
			description={ v[ `${ kind }_description` ] || '' }
			placeholder={ DEFAULT_TITLE }
			onTemplate={ ( f, x ) => s.setValue( `${ kind }_${ f }`, x ) }
			url={ url }
			sample={ sample }
			featured={ featured }
		/>
	);
}
