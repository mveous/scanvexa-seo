/** Special pages: internal search results, post type archives and the 404 page. */
import { __ } from '@wordpress/i18n';

import { SettingsForm, useSection } from '../useSection';
import { useTemplateTools } from '../yoast/blocks';
import { Panel } from '../yoast/panel';
import { Preview, Templates } from '../yoast/appearance';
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
	tools,
	fallback,
} ) {
	const title = values[ `${ kind }_title` ] || '';
	const description = values[ `${ kind }_description` ] || '';
	return (
		<div className={ first ? 'scvx-gp-fields' : 'scvx-gp-section' }>
			<div>
				<h3 className="scvx-gp__title">{ heading }</h3>
				<p className="scvx-gp__desc">{ intro }</p>
			</div>
			<Preview
				url={ url }
				title={ title || DEFAULT_TITLE }
				description={ description }
				sep={ tools.sep }
				sample={ sample }
				fallback={ fallback }
			/>
			<Templates
				tools={ tools }
				title={ title }
				description={ description }
				placeholder={ DEFAULT_TITLE }
				titleLabel={ __( 'SEO title', 'scanvexa-seo' ) }
				descLabel={ __( 'Meta description', 'scanvexa-seo' ) }
				featured={ featured }
				onChange={ ( f, x ) => setValue( `${ kind }_${ f }`, x ) }
			/>
		</div>
	);
}

export default function SpecialPages( { meta } ) {
	const s = useSection( 'titles' );
	const tools = useTemplateTools( meta );
	const v = s.values || {};
	const host = window.location.host;
	const none = __(
		'No meta description template: none is added to these pages.',
		'scanvexa-seo'
	);
	const words = __( 'search words', 'scanvexa-seo' );
	const shared = { values: v, setValue: s.setValue, tools, fallback: none };
	return (
		<SettingsForm state={ s }>
			<Panel
				lead
				title={ __( 'Special pages', 'scanvexa-seo' ) }
				description={ __(
					'Search results, post type archives and the 404 page have no editor of their own. These templates set their title and description. Leave a field empty to keep the automatic value.',
					'scanvexa-seo'
				) }
			>
				<Part
					first
					{ ...shared }
					kind="search"
					heading={ __( 'Internal search pages', 'scanvexa-seo' ) }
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
					heading={ __( 'Post type archives', 'scanvexa-seo' ) }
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
					kind="not_found"
					heading={ __( '404 error pages', 'scanvexa-seo' ) }
					intro={ __(
						'Shown when a URL does not exist. Search engines do not index these pages, but the title appears in the browser tab.',
						'scanvexa-seo'
					) }
					url={ `${ host }/…` }
					sample={ { title: __( 'Page not found', 'scanvexa-seo' ) } }
					featured={ [ 'title', 'sep', 'sitename' ] }
				/>
			</Panel>
		</SettingsForm>
	);
}
