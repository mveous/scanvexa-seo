/**
 * Shared page for archives that can be switched off (author, date, format).
 *
 *   heading / intro        Name of the template card, and which pages it applies to.
 *   enabled / setEnabled   On when the archive exists (off = 301 to the home page).
 *   shown / setShown       On when it may be indexed (off = noindex).
 *   title / description    Current templates; onTemplate( field, value ).
 */
import { __ } from '@wordpress/i18n';

import { SettingsForm, useSection } from '../useSection';
import { Advanced } from '../tabkit';
import { Switch, useTemplateTools } from './blocks';
import { Appearance, Indexing } from './appearance';
import { DEFAULT_TITLE } from '../tabs/titles';

export function ArchiveCard( {
	state,
	meta,
	heading,
	intro,
	enabled,
	setEnabled,
	shown,
	setShown,
	title,
	description,
	placeholder,
	onTemplate,
	url,
	sample,
	featured,
} ) {
	const tools = useTemplateTools( meta );
	return (
		<SettingsForm state={ state }>
			<Appearance
				heading={ heading }
				description={ intro }
				templates={ {
					tools,
					title,
					description,
					placeholder,
					featured,
					onChange: onTemplate,
				} }
				preview={ {
					url,
					title: title || placeholder,
					description,
					sep: tools.sep,
					sample,
					fallback: __(
						'No meta description template: none is added to these pages.',
						'scanvexa-seo'
					),
				} }
			/>
			<Indexing checked={ shown } onChange={ setShown } />
			<Advanced
				title={ __( 'Archive availability', 'scanvexa-seo' ) }
				description={ __(
					'Keep these pages, or send visitors to your homepage instead.',
					'scanvexa-seo'
				) }
				defaultOpen={ ! enabled }
			>
				<Switch
					label={ __( 'Show this archive', 'scanvexa-seo' ) }
					help={ __(
						'When off, these archive URLs redirect (301) to your home page and the settings above have no effect.',
						'scanvexa-seo'
					) }
					checked={ enabled }
					onChange={ setEnabled }
				/>
			</Advanced>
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
