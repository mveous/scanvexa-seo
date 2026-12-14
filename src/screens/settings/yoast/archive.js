/** Shared page for author / date archives, special pages and media pages. */
import { __ } from '@wordpress/i18n';

import { SettingsForm, useSection } from '../useSection';
import { Block, Switch, TemplateFields, useTemplateTools } from './blocks';

export function ArchivePage( { meta, kind, enableKey, noindexKey, intro, label } ) {
	const s = useSection( 'titles' );
	const tools = useTemplateTools( meta );
	return (
		<SettingsForm state={ s }>
			{ enableKey && (
				<Block title={ label } description={ intro }>
					<Switch
						label={ label }
						help={ __( 'When off, visitors are redirected to the home page (301).', 'scanvexa-seo' ) }
						checked={ ! s.values?.[ enableKey ] }
						onChange={ ( on ) => s.setValue( enableKey, ! on ) }
					/>
				</Block>
			) }
			{ ( ! enableKey || ! s.values?.[ enableKey ] ) && (
				<Block title={ __( 'Search appearance', 'scanvexa-seo' ) } description={ __( 'Determine how these pages should look in search results.', 'scanvexa-seo' ) }>
					{ noindexKey && (
						<Switch
							label={ __( 'Show in search results', 'scanvexa-seo' ) }
							help={ __( 'Turning this off adds noindex.', 'scanvexa-seo' ) }
							checked={ ! s.values?.[ noindexKey ] }
							onChange={ ( on ) => s.setValue( noindexKey, ! on ) }
						/>
					) }
					<TemplateFields tools={ tools } title={ s.values?.[ `${ kind }_title` ] } description={ s.values?.[ `${ kind }_description` ] } onChange={ ( f, v ) => s.setValue( `${ kind }_${ f }`, v ) } />
				</Block>
			) }
		</SettingsForm>
	);
}
