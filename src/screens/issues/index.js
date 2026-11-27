/**
 * Site Audit: findings list with a filter toolbar, severity chips, collapsible
 * evidence, dismiss/reopen and AI fix with review-before-apply. Reads GET
 * scvx/v1/findings; writes use the existing /issues/{id}/status and
 * /issues/{id}/fix routes.
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { api, useFetch } from '../../api';
import { adminUrl, navigate, useParams } from '../../app/router';
import { DashIcon } from '../../components/icons';
import { useToast } from '../../components/toasts';
import { Badge, Button, Card, Empty, ErrorBox, Pagination, SelectField, Skeleton, SubTabs, TextArea } from '../../components/ui';
import './style.css';

const SEVERITIES = () => ( {
	high: __( 'High', 'scanvexa-seo' ),
	medium: __( 'Medium', 'scanvexa-seo' ),
	low: __( 'Low', 'scanvexa-seo' ),
} );
const SEVERITY_TONE = { high: 'danger', medium: 'warn', low: 'info' };
const CATEGORIES = () => ( {
	technical: __( 'Technical SEO', 'scanvexa-seo' ),
	on_page: __( 'On-Page SEO', 'scanvexa-seo' ),
	content: __( 'Content', 'scanvexa-seo' ),
	schema: __( 'Schema', 'scanvexa-seo' ),
	images: __( 'Images', 'scanvexa-seo' ),
	geo: __( 'AI-search readiness', 'scanvexa-seo' ),
} );
const STATUSES = () => ( {
	open: __( 'Open', 'scanvexa-seo' ),
	dismissed: __( 'Dismissed', 'scanvexa-seo' ),
	resolved: __( 'Resolved', 'scanvexa-seo' ),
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

const options = ( map, anyLabel ) => [
	...( anyLabel ? [ { value: '', label: anyLabel } ] : [] ),
	...Object.entries( map ).map( ( [ value, label ] ) => ( { value, label } ) ),
];

function Details( { details } ) {
	const lists = Object.entries( details.lists || {} );
	if ( ! details.recommendation && lists.length === 0 ) {
		return null;
	}
	const labels = LIST_LABELS();
	const confidence = CONFIDENCE();
	return (
		<details className="scvx-find__details">
			<summary>{ __( 'Evidence and recommendation', 'scanvexa-seo' ) }</summary>
			<div className="scvx-find__details-body">
				{ details.recommendation && (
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

function Actions( { issue, data, settingsUrl, onChanged } ) {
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

	const canFix = isOpen && issue.ai_field && issue.object_id && data.can_use_ai && issue.can_edit;

	return (
		<>
			{ canFix && ( data.ai_configured ? (
				<FixControl issue={ issue } onApplied={ setFixed } />
			) : (
				<a className="scvx-find__btn" href={ settingsUrl }><DashIcon name="key" size={ 16 } />{ __( 'Connect AI to fix', 'scanvexa-seo' ) }</a>
			) ) }
			{ isOpen && issue.edit_link && (
				<a className="scvx-find__btn" href={ issue.edit_link }><DashIcon name="edit" size={ 16 } />{ __( 'Edit page', 'scanvexa-seo' ) }</a>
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

function Finding( { issue, data, settingsUrl, onChanged } ) {
	const severities = SEVERITIES();
	const categories = CATEGORIES();
	const statuses = STATUSES();
	const pageTitle = issue.object_id ? issue.page_title || `#${ issue.object_id }` : '';
	return (
		<li className={ `scvx-find scvx-find--${ issue.severity }` }>
			<div className="scvx-find__main">
				<div className="scvx-find__head">
					<Badge tone={ SEVERITY_TONE[ issue.severity ] || 'off' }>{ severities[ issue.severity ] || issue.severity }</Badge>
					<h4 className="scvx-find__title">{ issue.title }</h4>
					{ issue.status !== 'open' && <Badge>{ statuses[ issue.status ] || issue.status }</Badge> }
				</div>
				{ issue.description && <p className="scvx-find__desc">{ issue.description }</p> }
				<p className="scvx-find__meta">
					{ pageTitle && (
						<span className="scvx-find__page">
							<DashIcon name="file" size={ 14 } />
							{ issue.edit_link ? <a href={ issue.edit_link }>{ pageTitle }</a> : pageTitle }
						</span>
					) }
					<span>{ categories[ issue.category ] || issue.category }</span>
					<span title={ issue.detected }>{ sprintf( /* translators: %s: human-readable time difference */ __( 'Detected %s ago', 'scanvexa-seo' ), issue.ago ) }</span>
					{ issue.details && issue.details.confidence && <span>{ CONFIDENCE()[ issue.details.confidence ] || issue.details.confidence }</span> }
				</p>
				{ issue.details && <Details details={ issue.details } /> }
			</div>
			<div className="scvx-find__side">
				<Actions issue={ issue } data={ data } settingsUrl={ settingsUrl } onChanged={ onChanged } />
			</div>
		</li>
	);
}

function ListSkeleton() {
	return (
		<ul className="scvx-finds" aria-hidden="true">
			{ [ 0, 1, 2, 3 ].map( ( i ) => (
				<li key={ i } className="scvx-find scvx-find--skel">
					<Skeleton className="scvx-skel--title" />
					<Skeleton />
					<Skeleton className="scvx-skel--short" />
				</li>
			) ) }
		</ul>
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
	useEffect( () => {
		setTerm( search );
	}, [ search ] );

	const severities = SEVERITIES();
	const categories = CATEGORIES();
	const statuses = STATUSES();
	const dashboardPage = ( config.pages || {} ).dashboard || 'scanvexa-seo';
	const settingsPage = ( config.pages || {} ).settings || 'scanvexa-seo-settings';
	const filtered = severity || category || search || status !== 'open';

	const setFilter = ( key, value ) => navigate( { [ key ]: key === 'status' && value === 'open' ? '' : value, paged: '' } );
	const total = data ? new Intl.NumberFormat( ( config.locale || 'en' ).replace( '_', '-' ) ).format( data.total ) : null;

	return (
		<div className="scvx-audit">
			<p className="scvx-audit__back">
				<a href={ adminUrl( dashboardPage ) } className="scvx-link">← { __( 'Back to dashboard', 'scanvexa-seo' ) }</a>
			</p>

			<Card
				title={ __( 'Site audit', 'scanvexa-seo' ) }
				description={ data
					? sprintf(
						/* translators: 1: number of matching findings, 2: status label */
						__( '%1$s findings, filtered by status: %2$s', 'scanvexa-seo' ),
						total,
						statuses[ status ]
					)
					: undefined }
			>
				<SubTabs
					label={ __( 'Filter by status', 'scanvexa-seo' ) }
					value={ status }
					tabs={ Object.entries( statuses ).map( ( [ key, label ] ) => ( { key, label } ) ) }
					onChange={ ( key ) => setFilter( 'status', key ) }
				/>
				<form
					className="scvx-audit__toolbar"
					role="search"
					onSubmit={ ( event ) => {
						event.preventDefault();
						navigate( { s: term.trim(), paged: '' } );
					} }
				>
					<div className="scvx-audit__select">
						<SelectField hideLabelFromVision label={ __( 'Severity', 'scanvexa-seo' ) } value={ severity } options={ options( severities, __( 'Any severity', 'scanvexa-seo' ) ) } onChange={ ( value ) => setFilter( 'severity', value ) } />
					</div>
					<div className="scvx-audit__select">
						<SelectField hideLabelFromVision label={ __( 'Category', 'scanvexa-seo' ) } value={ category } options={ options( categories, __( 'Any category', 'scanvexa-seo' ) ) } onChange={ ( value ) => setFilter( 'category', value ) } />
					</div>
					<div className="scvx-audit__search">
						<DashIcon name="search" size={ 16 } />
						<input
							type="search"
							className="scvx-audit__search-input"
							aria-label={ __( 'Search issues', 'scanvexa-seo' ) }
							placeholder={ __( 'Search issue or page title', 'scanvexa-seo' ) }
							value={ term }
							onChange={ ( event ) => setTerm( event.target.value ) }
						/>
					</div>
					<Button type="submit">{ __( 'Search', 'scanvexa-seo' ) }</Button>
					{ filtered && (
						<Button ghost onClick={ () => navigate( { status: '', severity: '', category: '', s: '', paged: '' } ) }>{ __( 'Reset', 'scanvexa-seo' ) }</Button>
					) }
				</form>

				{ error && <ErrorBox message={ error } onRetry={ reload } /> }
				{ loading && <ListSkeleton /> }
				{ data && ! loading && (
					<div aria-busy={ loading }>
						{ data.issues && data.issues.length > 0 ? (
							<ul className="scvx-finds">
								{ data.issues.map( ( issue ) => (
									<Finding
										key={ issue.id }
										issue={ issue }
										data={ data }
										settingsUrl={ adminUrl( settingsPage, { tab: 'ai' } ) }
										onChanged={ reload }
									/>
								) ) }
							</ul>
						) : (
							<Empty
								icon={ filtered ? 'search' : 'check' }
								title={ filtered ? __( 'No findings match these filters', 'scanvexa-seo' ) : __( 'No open issues', 'scanvexa-seo' ) }
								action={ filtered
									? <Button onClick={ () => navigate( { status: '', severity: '', category: '', s: '', paged: '' } ) }>{ __( 'Clear filters', 'scanvexa-seo' ) }</Button>
									: <a className="scvx-button scvx-button--primary" href={ adminUrl( dashboardPage ) }>{ __( 'Go to dashboard to scan', 'scanvexa-seo' ) }</a> }
							>
								{ filtered
									? __( 'Try a different status, severity or search term.', 'scanvexa-seo' )
									: __( 'Run an SEO scan from the dashboard to check your site.', 'scanvexa-seo' ) }
							</Empty>
						) }
						<Pagination page={ data.page } total={ data.total } perPage={ data.per_page } onChange={ ( page ) => navigate( { paged: page > 1 ? page : '' } ) } />
					</div>
				) }
			</Card>
		</div>
	);
}
