/**
 * Site Audit: findings grouped by issue type, with severity chips, status
 * tabs, a category filter and search. Each group explains the problem once,
 * offers "How to fix", and lists the affected pages with their own actions
 * (AI fix with review-before-apply, edit, dismiss/reopen).
 *
 * Reads GET scvx/v1/findings (ordered so a type's findings sit together);
 * writes use the existing /issues/{id}/status and /issues/{id}/fix routes.
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { api, useFetch } from '../../api';
import { adminUrl, navigate, useParams } from '../../app/router';
import { DashIcon } from '../../components/icons';
import { useToast } from '../../components/toasts';
import { Badge, Button, Empty, ErrorBox, Pagination, Skeleton, TextArea } from '../../components/ui';
import './style.css';

const SEVERITIES = () => ( {
	high: __( 'High', 'scanvexa-seo' ),
	medium: __( 'Medium', 'scanvexa-seo' ),
	low: __( 'Low', 'scanvexa-seo' ),
} );
const SEVERITY_PILL = () => ( {
	high: __( 'High priority', 'scanvexa-seo' ),
	medium: __( 'Medium', 'scanvexa-seo' ),
	low: __( 'Low', 'scanvexa-seo' ),
} );
const SEVERITY_ICON = { high: 'alert', medium: 'alert', low: 'info' };
const CATEGORIES = () => ( {
	technical: __( 'Technical SEO', 'scanvexa-seo' ),
	on_page: __( 'On-Page SEO', 'scanvexa-seo' ),
	content: __( 'Content', 'scanvexa-seo' ),
	schema: __( 'Schema', 'scanvexa-seo' ),
	images: __( 'Images', 'scanvexa-seo' ),
	geo: __( 'AI Search Readiness', 'scanvexa-seo' ),
} );
const STATUSES = () => ( {
	open: __( 'Open', 'scanvexa-seo' ),
	resolved: __( 'Resolved', 'scanvexa-seo' ),
	dismissed: __( 'Dismissed', 'scanvexa-seo' ),
	all: __( 'All', 'scanvexa-seo' ),
} );
const CONFIDENCE = () => ( {
	high: __( 'High confidence', 'scanvexa-seo' ),
	medium: __( 'Medium confidence', 'scanvexa-seo' ),
	low: __( 'Low confidence', 'scanvexa-seo' ),
} );
const LIST_LABELS = () => ( {
	images: __( 'Images', 'scanvexa-seo' ),
	links: __( 'Links', 'scanvexa-seo' ),
	headings: __( 'Headings', 'scanvexa-seo' ),
	shared_with: __( 'Also used by', 'scanvexa-seo' ),
} );

const fmt = ( locale ) => {
	const nf = new Intl.NumberFormat( ( locale || 'en' ).replace( '_', '-' ) );
	return ( value ) => nf.format( value || 0 );
};

/** Group the page's findings by severity + issue type, keeping the server's order. */
function groupFindings( issues ) {
	const groups = [];
	const index = {};
	issues.forEach( ( issue ) => {
		const key = `${ issue.severity }|${ issue.type || issue.title }`;
		if ( ! index[ key ] ) {
			index[ key ] = { key, severity: issue.severity, category: issue.category, title: issue.title, issues: [] };
			groups.push( index[ key ] );
		}
		index[ key ].issues.push( issue );
	} );
	groups.forEach( ( group ) => {
		const same = ( pick ) => {
			const first = pick( group.issues[ 0 ] );
			return first && group.issues.every( ( issue ) => pick( issue ) === first ) ? first : '';
		};
		// Text that is identical for every page is said once, in the group header.
		group.description = same( ( issue ) => issue.description );
		group.recommendation = same( ( issue ) => ( issue.details && issue.details.recommendation ) || '' );
		group.pages = new Set( group.issues.map( ( issue ) => issue.object_id || 0 ) ).size;
	} );
	return groups;
}

function Evidence( { details, showRecommendation } ) {
	const lists = Object.entries( details.lists || {} );
	const reco = showRecommendation && details.recommendation;
	if ( ! reco && lists.length === 0 && ! details.limitations ) {
		return null;
	}
	const labels = LIST_LABELS();
	const confidence = CONFIDENCE();
	return (
		<details className="scvx-find__details">
			<summary>{ reco ? __( 'Evidence and recommendation', 'scanvexa-seo' ) : __( 'Evidence', 'scanvexa-seo' ) }</summary>
			<div className="scvx-find__details-body">
				{ reco && (
					<p className="scvx-find__reco">
						<DashIcon name="bulb" size={ 16 } />
						<span><strong>{ __( 'Recommended fix:', 'scanvexa-seo' ) }</strong> { details.recommendation }</span>
					</p>
				) }
				{ lists.map( ( [ key, items ] ) => (
					<div key={ key }>
						<p className="scvx-find__label">{ labels[ key ] || key }</p>
						<ul className="scvx-find__list">
							{ items.map( ( item, i ) => <li key={ i }>{ item }</li> ) }
						</ul>
					</div>
				) ) }
				{ details.confidence && (
					<p className="scvx-find__confidence">
						<strong>{ ( confidence[ details.confidence ] || details.confidence ) + '.' }</strong> { details.limitations }
					</p>
				) }
			</div>
		</details>
	);
}

/** AI fix: ask for a suggestion, let the user edit it, apply only on approval. */
function FixControl( { issue, onApplied } ) {
	const toast = useToast();
	const [ phase, setPhase ] = useState( 'idle' ); // idle | loading | review | applying
	const [ field, setField ] = useState( issue.ai_field );
	const [ value, setValue ] = useState( '' );
	const areaRef = useRef( null );
	const isTitle = field === 'title';

	useEffect( () => {
		if ( phase === 'review' && areaRef.current ) {
			areaRef.current.focus();
		}
	}, [ phase ] );

	const suggest = async () => {
		setPhase( 'loading' );
		try {
			const data = await api.post( `issues/${ issue.id }/fix`, { preview: true } );
			setField( data.field || issue.ai_field );
			setValue( data.value || '' );
			setPhase( 'review' );
		} catch ( error ) {
			toast.error( error.message );
			setPhase( 'idle' );
		}
	};

	const apply = async () => {
		if ( ! value.trim() ) {
			areaRef.current?.focus();
			return;
		}
		setPhase( 'applying' );
		try {
			const data = await api.post( `issues/${ issue.id }/fix`, { value } );
			toast.success( __( 'Fixed. The new value was saved.', 'scanvexa-seo' ) );
			onApplied( { field: data.field || field, value: data.value } );
		} catch ( error ) {
			toast.error( error.message );
			setPhase( 'review' );
		}
	};

	if ( phase === 'idle' || phase === 'loading' ) {
		return (
			<Button loading={ phase === 'loading' } onClick={ suggest }>
				<DashIcon name="sparkles" size={ 16 } />
				{ phase === 'loading' ? __( 'Generating…', 'scanvexa-seo' ) : __( 'Fix with AI', 'scanvexa-seo' ) }
			</Button>
		);
	}

	return (
		<div className="scvx-find__review">
			<p className="scvx-find__review-head">
				<DashIcon name="sparkles" size={ 16 } />
				{ isTitle ? __( 'AI suggestion for the page title', 'scanvexa-seo' ) : __( 'AI suggestion for the meta description', 'scanvexa-seo' ) }
			</p>
			{ issue.description && (
				<div className="scvx-find__before">
					<span className="scvx-find__label">{ __( 'Current problem', 'scanvexa-seo' ) }</span>
					<span>{ issue.description }</span>
				</div>
			) }
			<TextArea
				ref={ areaRef }
				label={ isTitle ? __( 'Review the new title', 'scanvexa-seo' ) : __( 'Review the new meta description', 'scanvexa-seo' ) }
				help={ sprintf( /* translators: 1: characters used, 2: maximum characters */ __( '%1$d / %2$d characters', 'scanvexa-seo' ), value.length, isTitle ? 70 : 320 ) }
				value={ value }
				rows={ isTitle ? 2 : 4 }
				maxLength={ isTitle ? 70 : 320 }
				onChange={ setValue }
				disabled={ phase === 'applying' }
			/>
			<p className="scvx-field__help">{ __( 'Nothing is saved until you press Apply. You can edit the text first.', 'scanvexa-seo' ) }</p>
			<div className="scvx-find__actions">
				<Button primary loading={ phase === 'applying' } onClick={ apply }>{ __( 'Apply', 'scanvexa-seo' ) }</Button>
				<Button ghost disabled={ phase === 'applying' } onClick={ () => setPhase( 'idle' ) }>{ __( 'Discard', 'scanvexa-seo' ) }</Button>
			</div>
		</div>
	);
}

function RowActions( { issue, data, primaryEdit, onChanged } ) {
	const toast = useToast();
	const [ busy, setBusy ] = useState( false );
	const [ fixed, setFixed ] = useState( null );
	const isOpen = issue.status === 'open';

	if ( fixed ) {
		return (
			<div className="scvx-find__fixed" role="status">
				<span className="scvx-find__fixed-title"><DashIcon name="check" size={ 16 } />{ __( 'Fixed', 'scanvexa-seo' ) }</span>
				<span className="scvx-field__help">
					{ ( fixed.field === 'title' ? __( 'New title:', 'scanvexa-seo' ) : __( 'New description:', 'scanvexa-seo' ) ) + ' ' + ( fixed.value || '' ) }
				</span>
			</div>
		);
	}

	const setStatus = async ( status ) => {
		setBusy( true );
		try {
			await api.post( `issues/${ issue.id }/status`, { status } );
			toast.success( status === 'dismissed' ? __( 'Issue dismissed.', 'scanvexa-seo' ) : __( 'Issue reopened.', 'scanvexa-seo' ) );
			onChanged();
		} catch ( error ) {
			toast.error( error.message );
		}
		setBusy( false );
	};

	// "Fix with AI" only when a provider is connected; otherwise the group header offers to connect one.
	const canFix = isOpen && issue.ai_field && issue.object_id && data.can_use_ai && issue.can_edit && data.ai_configured;

	return (
		<>
			{ canFix && <FixControl issue={ issue } onApplied={ setFixed } /> }
			{ isOpen && issue.edit_link && (
				<a className={ `scvx-find__btn${ primaryEdit ? ' scvx-find__btn--primary' : '' }` } href={ issue.edit_link }>
					<DashIcon name="edit" size={ 16 } />{ __( 'Edit page', 'scanvexa-seo' ) }
				</a>
			) }
			{ isOpen && issue.can_edit && (
				<Button ghost disabled={ busy } onClick={ () => setStatus( 'dismissed' ) }>{ __( 'Dismiss', 'scanvexa-seo' ) }</Button>
			) }
			{ issue.status === 'dismissed' && issue.can_edit && (
				<Button ghost disabled={ busy } onClick={ () => setStatus( 'open' ) }>{ __( 'Reopen', 'scanvexa-seo' ) }</Button>
			) }
		</>
	);
}

function FindingRow( { issue, group, data, onChanged } ) {
	const statuses = STATUSES();
	const pageTitle = issue.object_id ? issue.page_title || `#${ issue.object_id }` : __( 'Whole site', 'scanvexa-seo' );
	const ownDescription = ! group.description && issue.description;
	return (
		<li className="scvx-group__row">
			<div className="scvx-group__page">
				<p className="scvx-group__page-line">
					<DashIcon name={ issue.object_id ? 'file' : 'globe' } size={ 16 } />
					{ issue.edit_link ? <a href={ issue.edit_link } className="scvx-group__page-title">{ pageTitle }</a> : <span className="scvx-group__page-title">{ pageTitle }</span> }
					{ issue.status !== 'open' && <Badge>{ statuses[ issue.status ] || issue.status }</Badge> }
					<span className="scvx-group__when" title={ issue.detected }>
						{ sprintf( /* translators: %s: human-readable time difference */ __( 'Detected %s ago', 'scanvexa-seo' ), issue.ago ) }
					</span>
				</p>
				{ ownDescription && <p className="scvx-group__row-desc">{ issue.description }</p> }
				{ issue.details && <Evidence details={ issue.details } showRecommendation={ ! group.recommendation } /> }
			</div>
			<div className="scvx-group__actions">
				<RowActions issue={ issue } data={ data } primaryEdit={ group.severity === 'high' } onChanged={ onChanged } />
			</div>
		</li>
	);
}

function IssueGroup( { group, data, aiSettingsUrl, onChanged } ) {
	const [ open, setOpen ] = useState( group.severity === 'high' );
	const categories = CATEGORIES();
	const panelId = `scvx-fix-${ group.key.replace( /[^a-z0-9]+/gi, '-' ) }`;
	const aiEligible = group.issues.filter( ( issue ) => issue.status === 'open' && issue.ai_field && issue.object_id && issue.can_edit ).length;
	const offerConnect = aiEligible > 0 && data.can_use_ai && ! data.ai_configured;

	return (
		<article className={ `scvx-group scvx-group--${ group.severity }` }>
			<header className="scvx-group__head">
				<div className="scvx-group__intro">
					<div className="scvx-group__title-line">
						<span className={ `scvx-sev-pill scvx-sev-pill--${ group.severity }` }>
							<DashIcon name={ SEVERITY_ICON[ group.severity ] || 'info' } size={ 14 } />
							{ SEVERITY_PILL()[ group.severity ] || group.severity }
						</span>
						<h3 className="scvx-group__title">{ group.title }</h3>
						<span className="scvx-group__tag">
							{ categories[ group.category ] || group.category }
							{ ' · ' }
							{ sprintf( /* translators: %d: number of pages */ _n( '%d page', '%d pages', group.pages, 'scanvexa-seo' ), group.pages ) }
						</span>
					</div>
					{ group.description && <p className="scvx-group__desc">{ group.description }</p> }
				</div>
				<div className="scvx-group__head-actions">
					{ offerConnect && (
						<a className="scvx-find__btn scvx-find__btn--soft" href={ aiSettingsUrl }>
							<DashIcon name="sparkles" size={ 16 } />
							{ sprintf( /* translators: %d: number of findings AI could fix */ __( 'Connect AI to auto-generate (%d)', 'scanvexa-seo' ), aiEligible ) }
						</a>
					) }
					{ group.recommendation && (
						<button type="button" className="scvx-group__how" aria-expanded={ open } aria-controls={ panelId } onClick={ () => setOpen( ! open ) }>
							<DashIcon name="help" size={ 16 } />
							{ __( 'How to fix', 'scanvexa-seo' ) }
						</button>
					) }
				</div>
			</header>

			{ group.recommendation && (
				<div id={ panelId } className="scvx-group__fix" hidden={ ! open }>
					<span className="scvx-group__fix-label">{ __( 'Recommendation', 'scanvexa-seo' ) }</span>
					<p>{ group.recommendation }</p>
				</div>
			) }

			<ul className="scvx-group__rows">
				{ group.issues.map( ( issue ) => (
					<FindingRow key={ issue.id } issue={ issue } group={ group } data={ data } onChanged={ onChanged } />
				) ) }
			</ul>
		</article>
	);
}

function ListSkeleton() {
	return (
		<div className="scvx-groups" aria-hidden="true">
			{ [ 0, 1, 2 ].map( ( i ) => (
				<div key={ i } className="scvx-group scvx-group--skel">
					<Skeleton className="scvx-skel--title" />
					<Skeleton />
					<Skeleton className="scvx-skel--short" />
				</div>
			) ) }
		</div>
	);
}

export default function Issues( { config } ) {
	const params = useParams();
	const status = STATUSES()[ params.status ] ? params.status : 'open';
	const severity = SEVERITIES()[ params.severity ] ? params.severity : '';
	const category = CATEGORIES()[ params.category ] ? params.category : '';
	const search = params.s || '';
	const paged = Math.max( 1, parseInt( params.paged, 10 ) || 1 );

	const { data, loading, error, reload } = useFetch( 'findings', { status, severity, category, s: search, paged } );
	const [ term, setTerm ] = useState( search );
	const timer = useRef( null );
	useEffect( () => {
		setTerm( search );
	}, [ search ] );
	useEffect( () => () => clearTimeout( timer.current ), [] );

	const severities = SEVERITIES();
	const categories = CATEGORIES();
	const statuses = STATUSES();
	const n = fmt( config.locale );
	const dashboardPage = ( config.pages || {} ).dashboard || 'scanvexa-seo';
	const settingsPage = ( config.pages || {} ).settings || 'scanvexa-seo-settings';
	const filtered = severity || category || search || status !== 'open';

	const setFilter = ( key, value ) => navigate( { [ key ]: key === 'status' && value === 'open' ? '' : value, paged: '' } );
	const clearAll = () => navigate( { status: '', severity: '', category: '', s: '', paged: '' } );
	const onSearch = ( value ) => {
		setTerm( value );
		clearTimeout( timer.current );
		timer.current = setTimeout( () => navigate( { s: value.trim(), paged: '' } ), 450 );
	};

	const bySeverity = ( data && data.by_severity ) || null;
	const byStatus = ( data && data.by_status ) || null;
	const severityTotal = bySeverity ? bySeverity.high + bySeverity.medium + bySeverity.low : null;
	const groups = data && data.issues ? groupFindings( data.issues ) : [];

	let intro = __( 'Every finding from your last scan, grouped by issue type.', 'scanvexa-seo' );
	if ( data && status === 'open' ) {
		intro = data.total === 0
			? __( 'No open findings. Run a new scan after you change your content.', 'scanvexa-seo' )
			: sprintf(
				/* translators: %s: number of open findings */
				_n(
					'%s open finding, grouped by issue type. Fix high-priority items first for the biggest impact.',
					'%s open findings, grouped by issue type. Fix high-priority items first for the biggest impact.',
					data.total,
					'scanvexa-seo'
				),
				n( data.total )
			);
	}

	const chips = [
		[ '', sprintf( /* translators: %s: number of findings */ __( 'All (%s)', 'scanvexa-seo' ), severityTotal === null ? '…' : n( severityTotal ) ), null ],
		...Object.entries( severities ).map( ( [ key, label ] ) => [
			key,
			bySeverity ? `${ n( bySeverity[ key ] ) } ${ label }` : label,
			SEVERITY_ICON[ key ],
		] ),
	];

	return (
		<div className="scvx-audit">
			<div className="scvx-audit__head">
				<div className="scvx-audit__intro">
					<a href={ adminUrl( dashboardPage ) } className="scvx-audit__back">
						<span aria-hidden="true">←</span> { __( 'Back to dashboard', 'scanvexa-seo' ) }
					</a>
					<h1 className="scvx-audit__title">{ __( 'Site audit', 'scanvexa-seo' ) }</h1>
					<p className="scvx-audit__lead">{ intro }</p>
				</div>
				<div className="scvx-audit__chips" role="group" aria-label={ __( 'Filter by severity', 'scanvexa-seo' ) }>
					{ chips.map( ( [ key, label, icon ] ) => (
						<button
							key={ key || 'all' }
							type="button"
							className={ `scvx-sev-chip scvx-sev-chip--${ key || 'all' }${ severity === key ? ' is-active' : '' }` }
							aria-pressed={ severity === key }
							onClick={ () => setFilter( 'severity', key ) }
						>
							{ icon && <DashIcon name={ icon } size={ 14 } /> }
							{ label }
						</button>
					) ) }
				</div>
			</div>

			<div className="scvx-card scvx-audit__toolbar">
				<div className="scvx-segmented" role="group" aria-label={ __( 'Filter by status', 'scanvexa-seo' ) }>
					{ Object.entries( statuses ).map( ( [ key, label ] ) => (
						<button
							key={ key }
							type="button"
							className={ `scvx-segmented__item${ status === key ? ' is-active' : '' }` }
							aria-pressed={ status === key }
							onClick={ () => setFilter( 'status', key ) }
						>
							{ byStatus && key !== 'all' ? `${ label } (${ n( byStatus[ key ] ) })` : label }
						</button>
					) ) }
				</div>
				<form
					className="scvx-audit__filters"
					role="search"
					onSubmit={ ( event ) => {
						event.preventDefault();
						clearTimeout( timer.current );
						navigate( { s: term.trim(), paged: '' } );
					} }
				>
					<label className="screen-reader-text" htmlFor="scvx-audit-category">{ __( 'Category', 'scanvexa-seo' ) }</label>
					<select id="scvx-audit-category" className="scvx-audit__select" value={ category } onChange={ ( event ) => setFilter( 'category', event.target.value ) }>
						<option value="">{ __( 'All categories', 'scanvexa-seo' ) }</option>
						{ Object.entries( categories ).map( ( [ key, label ] ) => <option key={ key } value={ key }>{ label }</option> ) }
					</select>
					<div className="scvx-audit__search">
						<DashIcon name="search" size={ 16 } />
						<input
							type="search"
							className="scvx-audit__search-input"
							aria-label={ __( 'Filter by issue or page', 'scanvexa-seo' ) }
							placeholder={ __( 'Filter by issue or page…', 'scanvexa-seo' ) }
							value={ term }
							onChange={ ( event ) => onSearch( event.target.value ) }
						/>
					</div>
					{ filtered && <Button ghost onClick={ clearAll }>{ __( 'Reset', 'scanvexa-seo' ) }</Button> }
				</form>
			</div>

			{ error && <ErrorBox message={ error } onRetry={ reload } /> }
			{ loading && ! data && <ListSkeleton /> }
			{ data && (
				<div aria-busy={ loading } className={ loading ? 'scvx-audit__results is-loading' : 'scvx-audit__results' }>
					{ groups.length > 0 ? (
						<div className="scvx-groups">
							{ groups.map( ( group ) => (
								<IssueGroup
									key={ group.key }
									group={ group }
									data={ data }
									aiSettingsUrl={ adminUrl( settingsPage, { tab: 'ai' } ) }
									onChanged={ reload }
								/>
							) ) }
						</div>
					) : (
						<div className="scvx-card">
							<Empty
								icon={ filtered ? 'search' : 'check' }
								title={ filtered
									? ( status === 'resolved' && ! severity && ! category && ! search ? __( 'No resolved issues yet', 'scanvexa-seo' )
										: status === 'dismissed' && ! severity && ! category && ! search ? __( 'No dismissed issues', 'scanvexa-seo' )
											: __( 'No findings match these filters', 'scanvexa-seo' ) )
									: __( 'No open issues', 'scanvexa-seo' ) }
								action={ filtered
									? <Button onClick={ clearAll }>{ __( 'Show open issues', 'scanvexa-seo' ) }</Button>
									: <a className="scvx-button scvx-button--primary" href={ adminUrl( dashboardPage ) }>{ __( 'Go to dashboard to scan', 'scanvexa-seo' ) }</a> }
							>
								{ filtered
									? __( 'Try clearing your filters or switching back to open issues.', 'scanvexa-seo' )
									: __( 'Run an SEO scan from the dashboard to check your site.', 'scanvexa-seo' ) }
							</Empty>
						</div>
					) }
					<Pagination page={ data.page } total={ data.total } perPage={ data.per_page } onChange={ ( page ) => navigate( { paged: page > 1 ? page : '' } ) } />
				</div>
			) }
		</div>
	);
}
