/**
 * Card-style building blocks for the General settings pages.
 *
 *   <Panel title description actions?>        A white card: heading (and optional
 *                                             control on the right), then its fields.
 *   <Grid cols?>                              Fields side by side; one column when narrow.
 *   <Switches>                                Switch rows separated by hairlines.
 *   <Tile>                                    A tinted inner box (status item, highlighted field).
 */
export function Panel( { title, description, actions, className, children } ) {
	return (
		<section className={ `scvx-gp${ className ? ` ${ className }` : '' }` }>
			{ ( title || description || actions ) && (
				<header className="scvx-gp__head">
					<div className="scvx-gp__titles">
						{ title && <h2 className="scvx-gp__title">{ title }</h2> }
						{ description && <p className="scvx-gp__desc">{ description }</p> }
					</div>
					{ actions && <div className="scvx-gp__actions">{ actions }</div> }
				</header>
			) }
			{ children }
		</section>
	);
}

export function Grid( { cols = 2, children } ) {
	return <div className={ `scvx-gp-grid scvx-gp-grid--${ cols }` }>{ children }</div>;
}

export function Switches( { children } ) {
	return <div className="scvx-gp-switches">{ children }</div>;
}

export function Tile( { className, children } ) {
	return <div className={ `scvx-gp-tile${ className ? ` ${ className }` : '' }` }>{ children }</div>;
}
