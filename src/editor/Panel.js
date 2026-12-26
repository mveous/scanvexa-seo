import { __ } from '@wordpress/i18n';
import { useState, useEffect } from '@wordpress/element';
import { useSelect } from '@wordpress/data';
import { useEntityProp } from '@wordpress/core-data';
import apiFetch from '@wordpress/api-fetch';
import { PluginDocumentSettingPanel, PluginSidebar } from '@wordpress/editor';
import {
	Button,
	PanelBody,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';
import config from './config';
import ScoreRing from './ScoreRing';
import Snippet, { LengthMeter, usePreview } from './Snippet';
import Checks from './Checks';
import GenerateButton from './GenerateButton';
import PrimaryCategory from './PrimaryCategory';
import SmartFixes from './SmartFixes';
import { RetryIcon } from './icons';

export default function Panel() {
	const postId = useSelect(
		( select ) => select( 'core/editor' ).getCurrentPostId(),
		[]
	);
	const postType = useSelect(
		( select ) => select( 'core/editor' ).getCurrentPostType(),
		[]
	);

	const [ meta, setMeta ] = useEntityProp( 'postType', postType, 'meta' );
	const [ categories ] = useEntityProp( 'postType', postType, 'categories' );
	const [ analysis, setAnalysis ] = useState( null );
	const [ analyzing, setAnalyzing ] = useState( false );
	const [ analysisError, setAnalysisError ] = useState( false );

	const prefix = config.metaPrefix;
	const title = meta ? meta[ prefix + 'title' ] || '' : '';
	const description = meta ? meta[ prefix + 'description' ] || '' : '';
	const keyword = meta ? meta[ prefix + 'focus_keyword' ] || '' : '';
	const canonical = meta ? meta[ prefix + 'canonical' ] || '' : '';
	const noindex = meta ? !! meta[ prefix + 'robots_noindex' ] : false;
	const preview = usePreview( title, description );
	const canUseAi = config.canUseAi !== false;

	function updateMeta( key, value ) {
		setMeta( { ...meta, [ prefix + key ]: value } );
	}

	function runAnalysis() {
		if ( ! postId ) {
			return;
		}
		setAnalyzing( true );
		apiFetch( {
			path: '/scvx/v1/analyze',
			method: 'POST',
			data: { post_id: postId },
		} )
			.then( ( response ) => {
				setAnalyzing( false );
				setAnalysisError( false );
				setAnalysis( response.data );
			} )
			.catch( () => {
				setAnalyzing( false );
				setAnalysisError( true );
			} );
	}

	useEffect( () => {
		const timer = setTimeout( runAnalysis, 800 );
		return () => clearTimeout( timer );
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ postId, title, description ] );

	const features = config.features || {};
	const checks = analysis && analysis.checks ? analysis.checks : [];
	let checksBody;
	if ( checks.length > 0 ) {
		checksBody = <Checks checks={ checks } />;
	} else if ( analyzing ) {
		checksBody = (
			<div className="scvx-skel-lines" role="status">
				<span className="scvx-skel scvx-skel--line" />
				<span className="scvx-skel scvx-skel--line" />
				<span className="scvx-skel scvx-skel--line scvx-skel--short" />
				<span className="screen-reader-text">
					{ __( 'Analyzing…', 'scanvexa-seo' ) }
				</span>
			</div>
		);
	} else if ( analysisError ) {
		checksBody = (
			<div className="scvx-fix-section__empty" role="alert">
				<p>{ __( 'Checks are unavailable right now.', 'scanvexa-seo' ) }</p>
				<Button variant="secondary" size="small" onClick={ runAnalysis }>
					<RetryIcon size={ 14 } />
					{ __( 'Try again', 'scanvexa-seo' ) }
				</Button>
			</div>
		);
	} else {
		checksBody = (
			<p className="scvx-fix-section__empty">
				{ __( 'Checks appear after the first analysis.', 'scanvexa-seo' ) }
			</p>
		);
	}

	const panelTitle = __( 'Scanvexa SEO', 'scanvexa-seo' );
	const fields = (
		<>
			<div className="scvx-meta-fields">
				<TextControl
					label={ __( 'SEO Title', 'scanvexa-seo' ) }
					value={ title }
					maxLength={ config.titleLimit }
					onChange={ ( value ) => updateMeta( 'title', value ) }
				/>
				<LengthMeter
					value={ title && preview.title }
					limit={ config.titleLimit || 60 }
					min={ 30 }
					extra={ 20 }
					label={ __( 'SEO title length', 'scanvexa-seo' ) }
				/>

				<TextareaControl
					label={ __( 'Meta Description', 'scanvexa-seo' ) }
					rows={ 3 }
					value={ description }
					onChange={ ( value ) => updateMeta( 'description', value ) }
				/>
				<LengthMeter
					value={ description && preview.description }
					limit={ config.descriptionLimit || 160 }
					min={ 70 }
					extra={ 40 }
					label={ __( 'Meta description length', 'scanvexa-seo' ) }
				/>
			</div>

			<PanelBody title={ __( 'Search preview', 'scanvexa-seo' ) } initialOpen={ false } className="scvx-section">
				<Snippet { ...preview } isAutomatic={ ! title } />
			</PanelBody>

			{ canUseAi && (
			<PanelBody title={ __( 'AI suggestions', 'scanvexa-seo' ) } initialOpen={ false } className="scvx-section">
				<GenerateButton
					label={ __( 'Generate SEO title', 'scanvexa-seo' ) }
					requestData={ { feature: 'title', post_id: postId } }
					onResult={ ( result ) => updateMeta( 'title', result ) }
				/>
				<GenerateButton
					label={ __( 'Generate meta description', 'scanvexa-seo' ) }
					requestData={ {
						feature: 'meta_description',
						post_id: postId,
					} }
					onResult={ ( result ) => updateMeta( 'description', result ) }
				/>
			</PanelBody>
			) }

			<PanelBody title={ __( 'Focus keyword', 'scanvexa-seo' ) } initialOpen={ false } className="scvx-section">
				<TextControl
					label={ __( 'Focus Keyword', 'scanvexa-seo' ) }
					value={ keyword }
					help={ __(
						'The main phrase this page should be found for.',
						'scanvexa-seo'
					) }
					onChange={ ( value ) => updateMeta( 'focus_keyword', value ) }
				/>
			</PanelBody>

			{ features.advanced !== false && (
			<PanelBody
				title={ __( 'Advanced', 'scanvexa-seo' ) }
				initialOpen={ false }
				className="scvx-section"
			>
				{ postType === 'post' && (
					<PrimaryCategory
						selected={ categories }
						value={ meta ? meta[ prefix + 'primary_category' ] : 0 }
						onChange={ ( value ) =>
							updateMeta( 'primary_category', value )
						}
					/>
				) }

				<TextControl
					label={ __( 'Canonical URL', 'scanvexa-seo' ) }
					value={ canonical }
					placeholder="https://"
					help={ __(
						"Leave empty to use this page's own address.",
						'scanvexa-seo'
					) }
					onChange={ ( value ) => updateMeta( 'canonical', value ) }
				/>

				<ToggleControl
					label={ __( 'Discourage search engines (noindex)', 'scanvexa-seo' ) }
					help={
						noindex
							? __(
									'This page asks search engines not to list it.',
									'scanvexa-seo'
							  )
							: __(
									'This page can appear in search results.',
									'scanvexa-seo'
							  )
					}
					checked={ noindex }
					onChange={ ( value ) => updateMeta( 'robots_noindex', value ) }
				/>

				{ features.cornerstone !== false && (
					<ToggleControl
						label={ __( 'Cornerstone content', 'scanvexa-seo' ) }
						help={ __( 'Mark this as one of your most important pages.', 'scanvexa-seo' ) }
						checked={ !! ( meta && meta[ prefix + 'cornerstone' ] ) }
						onChange={ ( value ) => updateMeta( 'cornerstone', value ) }
					/>
				) }
			</PanelBody>
			) }

			{ canUseAi && features.seoAnalysis !== false && (
			<PanelBody
				title={ __( 'Smart fixes', 'scanvexa-seo' ) }
				initialOpen={ false }
				className="scvx-section"
			>
				<SmartFixes postId={ postId } />
			</PanelBody>
			) }

			{ features.seoAnalysis !== false && (
			<PanelBody
				title={
					checks.length
						? __( 'SEO score and checks', 'scanvexa-seo' ) + ' (' + checks.length + ')'
						: __( 'SEO score and checks', 'scanvexa-seo' )
				}
				initialOpen={ false }
				className="scvx-section"
			>
				<ScoreRing
					analysis={ analysis }
					loading={ analyzing }
					error={ analysisError }
					onRetry={ runAnalysis }
				/>
				{ checksBody }
			</PanelBody>
			) }
		</>
	);

	return (
		<>
			<PluginSidebar name="seo-sidebar" title={ panelTitle }>
				<div className="scvx-editor-panel scvx-editor-sidebar">{ fields }</div>
			</PluginSidebar>
			<PluginDocumentSettingPanel name="scanvexa-seo-panel" title={ panelTitle } className="scvx-editor-panel">
				{ fields }
			</PluginDocumentSettingPanel>
		</>
	);
}
