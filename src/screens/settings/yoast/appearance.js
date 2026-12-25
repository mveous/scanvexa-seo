/**
 * Search appearance pieces (Homepage, content types, taxonomies, archives).
 *
 *   <Appearance heading description? templates preview />  Template card beside the search preview card.
 *   <Indexing label? help? checked onChange />             "Show in search results" card.
 *   <Preview title description ...>        The sample search result (used alone inside accordions).
 *   <Templates tools ...>                  Title + description template fields and variable buttons.
 */
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { Hint, ToggleRow, useUid } from '../parts';
import { DESC_MAX, TemplateInput, fill } from '../tabs/titles';
import { Panel } from './panel';

export function Preview( { title, description, sep, url, sample, fallback } ) {
	return (
		<div
			className="scvx-gp-serp"
			role="group"
			aria-label={ __( 'Search result preview', 'scanvexa-seo' ) }
		>
			<span className="scvx-gp-serp__url">{ url }</span>
			<span className="scvx-gp-serp__title">{ fill( title, sep, sample ) }</span>
			<p className="scvx-gp-serp__desc">
				{ description ? fill( description, sep, sample ) : fallback }
			</p>
		</div>
	);
}

export function Appearance( { heading, description, templates, preview } ) {
	return (
		<div className="scvx-settings-appearance">
			<Panel title={ heading } description={ description }>
				<Templates { ...templates } />
			</Panel>
			<Panel
				title={ __( 'Search preview', 'scanvexa-seo' ) }
				description={ __(
					'Example of how these settings could appear in search.',
					'scanvexa-seo'
				) }
			>
				<Preview { ...preview } />
			</Panel>
		</div>
	);
}

export function Indexing( { checked, onChange } ) {
	return (
		<Panel
			title={ __( 'Indexing', 'scanvexa-seo' ) }
			description={ __( 'Choose whether search engines can list these pages.', 'scanvexa-seo' ) }
		>
			<ToggleRow
				label={ __( 'Show in search results', 'scanvexa-seo' ) }
				help={ __(
					'Turning this off adds noindex to this type of page and leaves it out of the sitemap. Visitors can still open it.',
					'scanvexa-seo'
				) }
				checked={ checked }
				onChange={ onChange }
			/>
		</Panel>
	);
}

/** Short button names for common variables; the rest show the variable itself. */
const VARIABLE_LABELS = {
	title: __( 'Title', 'scanvexa-seo' ),
	sitename: __( 'Site name', 'scanvexa-seo' ),
	sep: __( 'Separator', 'scanvexa-seo' ),
	page: __( 'Page number', 'scanvexa-seo' ),
	tagline: __( 'Tagline', 'scanvexa-seo' ),
	excerpt: __( 'Excerpt', 'scanvexa-seo' ),
	author: __( 'Author', 'scanvexa-seo' ),
	category: __( 'Category', 'scanvexa-seo' ),
	term: __( 'Term name', 'scanvexa-seo' ),
	term_description: __( 'Term description', 'scanvexa-seo' ),
	search: __( 'Search words', 'scanvexa-seo' ),
	date: __( 'Date', 'scanvexa-seo' ),
};

/** Variable buttons: the featured ones first, the rest behind "Show all". */
function Chips( { tools, featured } ) {
	const [ all, setAll ] = useState( false );
	const listId = useUid( 'scvx-gp-vars' );
	const names = tools.variables.map( ( v ) => v.name );
	const top = featured.filter( ( n ) => names.includes( n ) );
	const first = top.map( ( n ) => tools.variables.find( ( v ) => v.name === n ) );
	const rest = tools.variables.filter( ( v ) => ! top.includes( v.name ) );
	const shown = ! top.length ? tools.variables : [ ...first, ...( all ? rest : [] ) ];
	if ( ! tools.variables.length ) {
		return null;
	}
	return (
		<div className="scvx-gp-vars">
			<div className="scvx-gp-vars__head">
				<span className="scvx-gp-vars__label">
					{ __( 'Insert a variable', 'scanvexa-seo' ) }
				</span>
				{ top.length > 0 && top.length < tools.variables.length && (
					<button
						type="button"
						className="scvx-gp-link"
						aria-expanded={ all }
						aria-controls={ listId }
						onClick={ () => setAll( ( x ) => ! x ) }
					>
						{ all
							? __( 'Show fewer variables', 'scanvexa-seo' )
							: sprintf(
									/* translators: %d: number of template variables */ __(
										'Show all %d variables',
										'scanvexa-seo'
									),
									tools.variables.length
							  ) }
					</button>
				) }
			</div>
			<ul
				id={ listId }
				className="scvx-gp-vars__list"
				aria-label={ __( 'Template variables', 'scanvexa-seo' ) }
			>
				{ shown.map( ( v ) => (
					<li key={ v.name }>
						<button
							type="button"
							className="scvx-gp-chip"
							title={ `%${ v.name }%: ${ v.description }` }
							aria-label={ sprintf(
								/* translators: 1: variable such as %title%, 2: what it inserts */ __(
									'Insert %1$s: %2$s',
									'scanvexa-seo'
								),
								`%${ v.name }%`,
								v.description
							) }
							onMouseDown={ ( event ) => event.preventDefault() }
							onClick={ () => tools.insert( v.name ) }
						>
							{ VARIABLE_LABELS[ v.name ] || `%${ v.name }%` }
						</button>
					</li>
				) ) }
			</ul>
			{ tools.noTarget && (
				<Hint tone="warn">
					{ __( 'Click into the title or description field first.', 'scanvexa-seo' ) }
				</Hint>
			) }
		</div>
	);
}

export function Templates( {
	tools,
	title,
	description,
	placeholder,
	onChange,
	featured = [],
	descPlaceholder,
	titleHelp = __( 'Shown in browser tabs and as the headline in search results.', 'scanvexa-seo' ),
	descHelp = __( 'A short summary that can appear under the title in search results.', 'scanvexa-seo' ),
} ) {
	return (
		<div className="scvx-gp-tpl">
			<TemplateInput
				label={ __( 'SEO title', 'scanvexa-seo' ) }
				help={ titleHelp }
				value={ title || '' }
				placeholder={ placeholder }
				max={ 0 }
				preselect
				onChange={ ( v ) => onChange( 'title', v ) }
				active={ tools.active }
			/>
			<TemplateInput
				label={ __( 'Meta description', 'scanvexa-seo' ) }
				help={ descHelp }
				value={ description || '' }
				placeholder={ descPlaceholder }
				multiline
				max={ DESC_MAX }
				onChange={ ( v ) => onChange( 'description', v ) }
				active={ tools.active }
			/>
			<Chips tools={ tools } featured={ featured } />
		</div>
	);
}
