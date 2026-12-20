/**
 * A multi-select shown as pill buttons (aria-pressed), for short lists such as
 * post types. value: array of selected names; onChange( nextArray ).
 */
import { useUid } from '../parts';

export function Toggles( { legend, help, items, value, onChange } ) {
	const id = useUid( 'scvx-gp-tg' );
	const toggle = ( name ) =>
		onChange(
			value.includes( name ) ? value.filter( ( n ) => n !== name ) : [ ...value, name ]
		);
	return (
		<div
			className="scvx-gp-toggles"
			role="group"
			aria-labelledby={ id }
			aria-describedby={ help ? `${ id }-h` : undefined }
		>
			<span className="scvx-gp-toggles__legend" id={ id }>
				{ legend }
			</span>
			{ help && (
				<span className="scvx-gp__desc" id={ `${ id }-h` }>
					{ help }
				</span>
			) }
			<div className="scvx-gp-toggles__list">
				{ items.map( ( item ) => {
					const on = value.includes( item.value );
					return (
						<button
							key={ item.value }
							type="button"
							className={ `scvx-gp-toggle${ on ? ' is-on' : '' }` }
							aria-pressed={ on }
							onClick={ () => toggle( item.value ) }
						>
							<span className="scvx-gp-toggle__mark" aria-hidden="true">
								{ on ? '✓' : '+' }
							</span>
							{ item.label }
						</button>
					);
				} ) }
			</div>
		</div>
	);
}
