import { __ } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import { useSelect } from '@wordpress/data';
import apiFetch from '@wordpress/api-fetch';
import { PluginDocumentSettingPanel } from '@wordpress/editor';
import { CheckIcon, AlertIcon, CrossIcon, MinusIcon } from './icons';

const ICONS = {
	good: CheckIcon,
	ok: AlertIcon,
	poor: CrossIcon,
	skipped: MinusIcon,
};

function Check( { check } ) {
	const labels = {
		good: __( 'Good', 'scanvexa-seo' ),
		ok: __( 'Needs improvement', 'scanvexa-seo' ),
		poor: __( 'Problem', 'scanvexa-seo' ),
		skipped: __( 'Not applicable', 'scanvexa-seo' ),
	};
	const Icon = ICONS[ check.status ] || MinusIcon;
	return (
		<li className={ 'scvx-rdy__item is-' + check.status }>
			<span className="scvx-rdy__icon">
				<Icon size={ 12 } />
			</span>
			<div className="scvx-rdy__body">
				<span className="scvx-rdy__name">
					{ check.label }
					<span className="scvx-rdy__state">
						{ labels[ check.status ] || check.status }
					</span>
				</span>
				<div className="scvx-rdy__msg">{ check.message }</div>
				{ check.detail ? (
					<div className="scvx-rdy__detail">{ check.detail }</div>
				) : null }
			</div>
		</li>
	);
}

export default function ReadabilityPanel() {
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ busy, setBusy ] = useState( false );

	const editor = useSelect( ( select ) => {
		const ed = select( 'core/editor' );
		if ( ! ed || ! ed.getEditedPostContent ) {
			return { content: '', postId: 0, keyword: '' };
		}
		const meta = ed.getEditedPostAttribute( 'meta' ) || {};
		return {
			content: ed.getEditedPostContent() || '',
			postId: ed.getCurrentPostId(),
			keyword:
				typeof meta._scvx_focus_keyword === 'string'
					? meta._scvx_focus_keyword
					: '',
		};
	}, [] );

	useEffect( () => {
		if ( ! editor.postId ) {
			return undefined;
		}
		let cancelled = false;
		const timer = setTimeout( () => {
			setBusy( true );
			const body = { post_id: editor.postId, content: editor.content };
			if ( editor.keyword ) {
				body.keyword = editor.keyword;
			}
			const fail = ( message ) => {
				if ( cancelled ) {
					return;
				}
				setBusy( false );
				setError(
					message || __( 'Readability analysis failed.', 'scanvexa-seo' )
				);
			};
			apiFetch( {
				path: '/scvx/v1/readability',
				method: 'POST',
				data: body,
			} )
				.then( ( json ) => {
					if ( cancelled ) {
						return;
					}
					if ( json && json.success ) {
						setBusy( false );
						setError( '' );
						setData( json.data );
					} else {
						fail( json && json.message );
					}
				} )
				.catch( ( err ) => fail( err && err.message ) );
		}, 1000 );
		return () => {
			cancelled = true;
			clearTimeout( timer );
		};
	}, [ editor.content, editor.postId, editor.keyword ] );

	const tone = data && ICONS[ data.status ] ? data.status : 'poor';
	const score = data ? Math.max( 0, Math.min( 100, Number( data.score ) || 0 ) ) : 0;

	return (
		<PluginDocumentSettingPanel
			name="scvx-readability"
			title={ __( 'Readability', 'scanvexa-seo' ) }
			className="scvx-rd-panel"
		>
			<div className="scvx-readability">
				{ error && (
					<p className="scvx-rdy__error" role="alert">
						<AlertIcon size={ 14 } />
						{ error }
					</p>
				) }
				{ data && (
					<>
						<div className={ 'scvx-rdy__head is-' + tone }>
							<span>{ __( 'Readability score', 'scanvexa-seo' ) }</span>
							<strong>{ score + '/100' }</strong>
						</div>
						<div
							className={ 'scvx-rdy__bar is-' + tone }
							role="progressbar"
							aria-label={ __( 'Readability score', 'scanvexa-seo' ) }
							aria-valuemin={ 0 }
							aria-valuemax={ 100 }
							aria-valuenow={ score }
						>
							<span style={ { width: score + '%' } } />
						</div>
						<p className="scvx-rdy__summary" aria-live="polite">
							{ data.summary }
						</p>
						<ul className="scvx-rdy__list">
							{ ( data.checks || [] ).map( ( c ) => (
								<Check key={ c.id } check={ c } />
							) ) }
						</ul>
					</>
				) }
				{ ! data && ! error && (
					<div className="scvx-skel-lines" role="status">
						<span className="scvx-skel scvx-skel--line" />
						<span className="scvx-skel scvx-skel--line" />
						<span className="scvx-skel scvx-skel--line scvx-skel--short" />
						<span className="screen-reader-text">
							{ __( 'Analysing…', 'scanvexa-seo' ) }
						</span>
					</div>
				) }
				{ busy && data && (
					<p className="scvx-rdy__detail">
						{ __( 'Updating…', 'scanvexa-seo' ) }
					</p>
				) }
			</div>
		</PluginDocumentSettingPanel>
	);
}
