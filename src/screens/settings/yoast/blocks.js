/**
 * Shared settings controls and template helpers.
 *
 *   <Block title description?>   One settings section: title + help on the left,
 *                                the fields on the right, a hairline between blocks.
 *   <Switch label help checked onChange>   Label + help with the switch on the right.
 *   <TemplateFields tools ... >  Title/description templates with a live preview.
 *   useTemplateTools()           Variable chips that insert into the last focused field.
 */
import { useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { Hint, ToggleRow } from '../parts';
import { DEFAULT_TITLE, DESC_MAX, Serp, TemplateInput } from '../tabs/titles';

export function Block( { title, description, children, className } ) {
	return (
		<section className={ `scvx-yo-block ${ className || '' }` }>
			<div className="scvx-yo-block__intro">
				{ title && <h2 className="scvx-yo-block__title">{ title }</h2> }
				{ description && <p className="scvx-yo-block__desc">{ description }</p> }
			</div>
			<div className="scvx-yo-block__fields">{ children }</div>
		</section>
	);
}

export const Switch = ToggleRow;

export function useTemplateTools( meta ) {
	const active = useRef( null );
	const [ noTarget, setNoTarget ] = useState( false );
	const variables = meta?.variables || [];

	const insert = ( name ) => {
		const target = active.current;
		if ( ! target || ! target.el || ! target.el.isConnected ) {
			setNoTarget( true );
			return;
		}
		setNoTarget( false );
		const { el } = target;
		const token = `%${ name }%`;
		const start = target.untouched ? el.value.length : el.selectionStart ?? el.value.length;
		const end = target.untouched ? start : el.selectionEnd ?? start;
		target.onChange( el.value.slice( 0, start ) + token + el.value.slice( end ) );
		window.requestAnimationFrame( () => {
			el.focus();
			el.setSelectionRange( start + token.length, start + token.length );
		} );
	};

	const bar = () =>
		variables.length ? (
			<div className="scvx-yo-vars">
				<p className="scvx-yo-vars__label">
					{ __( 'Insert a replacement variable:', 'scanvexa-seo' ) }
				</p>
				<ul
					className="scvx-st-varlist"
					aria-label={ __( 'Template variables', 'scanvexa-seo' ) }
				>
					{ variables.map( ( variable ) => (
						<li key={ variable.name }>
							<button
								type="button"
								className="scvx-st-var"
								title={ variable.description }
								onMouseDown={ ( event ) => event.preventDefault() }
								onClick={ () => insert( variable.name ) }
							>
								{ `%${ variable.name }%` }
							</button>
						</li>
					) ) }
				</ul>
				{ noTarget && (
					<Hint tone="warn">
						{ __( 'Click into a title or description field first.', 'scanvexa-seo' ) }
					</Hint>
				) }
			</div>
		) : null;

	return {
		active,
		bar,
		insert,
		variables,
		noTarget,
		sep: meta?.separator || '-',
		postTypes: meta?.post_types || [],
		taxonomies: meta?.taxonomies || [],
	};
}

export function TemplateFields( {
	tools,
	title,
	description,
	placeholder = DEFAULT_TITLE,
	onChange,
} ) {
	return (
		<>
			<Serp title={ title || placeholder } description={ description } sep={ tools.sep } />
			<TemplateInput
				label={ __( 'SEO title', 'scanvexa-seo' ) }
				value={ title || '' }
				placeholder={ placeholder }
				max={ 0 }
				onChange={ ( v ) => onChange( 'title', v ) }
				active={ tools.active }
			/>
			<TemplateInput
				label={ __( 'Meta description', 'scanvexa-seo' ) }
				value={ description || '' }
				multiline
				max={ DESC_MAX }
				onChange={ ( v ) => onChange( 'description', v ) }
				active={ tools.active }
			/>
			{ tools.bar() }
		</>
	);
}
