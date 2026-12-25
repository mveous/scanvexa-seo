/** Special pages: internal search results, post type archives and the 404 page. */
import { __ } from '@wordpress/i18n';

import { SettingsForm, useMulti } from '../useSection';
import { Advanced } from '../tabkit';
import { Switch, useTemplateTools } from '../yoast/blocks';
import { Preview, Templates } from '../yoast/appearance';
import { Panel } from '../yoast/panel';
import { DEFAULT_TITLE } from './titles';

function Part( {
	first,
	heading,
	intro,
	kind,
	url,
	sample,
	featured,
	values,
	setValue,
	meta,
	fallback,
	titleHelp,
	descHelp,
} ) {
	// Each part keeps its own insert target, so a variable never lands in another part.
	const tools = useTemplateTools( meta );
	const title = values[ `${ kind }_title` ] || '';
	const description = values[ `${ kind }_description` ] || '';
	return (
		<Advanced title={ heading } description={ intro } defaultOpen={ first }>
			<div className="scvx-settings-appearance">
				<Templates
					tools={ tools }
					title={ title }
					description={ description }
					placeholder={ DEFAULT_TITLE }
					featured={ featured }
					titleHelp={ titleHelp }
					descHelp={ descHelp }
					onChange={ ( f, x ) => setValue( `${ kind }_${ f }`, x ) }
				/>
				<Preview
					url={ url }
					title={ title || DEFAULT_TITLE }
					description={ description }
					sep={ tools.sep }
					sample={ sample }
					fallback={ fallback }
				/>
			</div>
		</Advanced>
	);
}

export default function SpecialPages( { meta } ) {
	const form = useMulti( [ 'titles', 'seo' ] );
	const [ s, seo ] = form.states;
	const v = s.values || {};
	const host = window.location.host;
	const none = __(
		'No meta description template: none is added to these pages.',
		'scanvexa-seo'
	);
	const words = __( 'search words', 'scanvexa-seo' );
	const shared = { values: v, setValue: s.setValue, meta, fallback: none };
	// Search engines do not list search results or missing pages.
	const unlisted = {
		titleHelp: __( 'Shown in the browser tab.', 'scanvexa-seo' ),
		descHelp: __( 'Added to the page source. Leave blank to add none.', 'scanvexa-seo' ),
	};
	return (
		<SettingsForm state={ form }>
			<Part
				first
				{ ...shared }
				{ ...unlisted }
				kind="search"
				heading={ __( 'Internal search', 'scanvexa-seo' ) }
				intro={ __(
					'The results page visitors see after searching your site.',
					'scanvexa-seo'
				) }
				url={ `${ host }/?s=…` }
				sample={ { title: words, search: words } }
				featured={ [ 'search', 'title', 'sep', 'sitename', 'page' ] }
			/>
			<Part
				{ ...shared }
				kind="pt_archive"
				heading={ __( 'Post type archive', 'scanvexa-seo' ) }
				intro={ __(
					'The archive pages of custom content types, such as a products or portfolio listing.',
					'scanvexa-seo'
				) }
				url={ `${ host }/…/` }
				sample={ { title: __( 'Archives: Products', 'scanvexa-seo' ) } }
				featured={ [ 'title', 'sep', 'sitename', 'page' ] }
			/>
			<Part
				{ ...shared }
				{ ...unlisted }
				kind="not_found"
				heading={ __( '404 page', 'scanvexa-seo' ) }
				intro={ __(
					'Shown when a URL does not exist. Search engines do not index these pages, but the title appears in the browser tab.',
					'scanvexa-seo'
				) }
				url={ `${ host }/…` }
				sample={ { title: __( 'Page not found', 'scanvexa-seo' ) } }
				featured={ [ 'title', 'sep', 'sitename' ] }
			/>
			<Panel
				title={ __( 'Paginated archives', 'scanvexa-seo' ) }
				description={ __( 'Page 2 and later of long lists, such as your blog or a category.', 'scanvexa-seo' ) }
			>
				<Switch
					label={ __( 'Keep pages 2 and onward out of search results', 'scanvexa-seo' ) }
					help={ __( 'Adds noindex to every archive page after the first.', 'scanvexa-seo' ) }
					{ ...seo.bindToggle( 'noindex_paginated' ) }
				/>
			</Panel>
		</SettingsForm>
	);
}
