/**
 * First-run setup wizard: 5 steps. Each step saves through the existing
 * onboarding/step route; the last step runs the batched scan.
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { api, useFetch } from '../../api';
import { Icon } from '../../components/icons';
import { Button, Card, ErrorBox, Loading, Notice, TextField, Toggle } from '../../components/ui';
import './style.css';

const TOTAL = 5;

function siteTypes() {
	return [
		[ 'blog', __( 'Blog', 'scanvexa-seo' ) ],
		[ 'business', __( 'Business', 'scanvexa-seo' ) ],
		[ 'shop', __( 'Online shop', 'scanvexa-seo' ) ],
		[ 'portfolio', __( 'Portfolio', 'scanvexa-seo' ) ],
		[ 'news', __( 'News or magazine', 'scanvexa-seo' ) ],
		[ 'other', __( 'Something else', 'scanvexa-seo' ) ],
	];
}

function Wizard( { init } ) {
	const [ step, setStep ] = useState( init.step );
	const [ form, setForm ] = useState( {
		siteType: init.siteType,
		orgName: init.orgName,
		logo: init.logo,
		sitemap: init.sitemap,
		schema: init.schema,
		indexnow: init.indexnow,
	} );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ scan, setScan ] = useState( {
		running: false,
		done: false,
		text: '',
		value: 0,
		max: 100,
		score: null,
	} );
	const heading = useRef( null );
	const frame = useRef( null );
	const moved = useRef( false );
	const focusLogo = () => {
		const el = document.getElementById( 'scvx-wiz-logo-pick' );
		if ( el ) {
			el.focus();
		}
	};
	const set = ( patch ) => setForm( ( f ) => ( { ...f, ...patch } ) );

	// Move focus to the new step heading after the user navigates (not on first paint).
	useEffect( () => {
		if ( moved.current && heading.current ) {
			heading.current.focus();
		}
	}, [ step ] );

	const data = ( n ) => {
		if ( n === 2 ) {
			return { site_type: form.siteType, org_name: form.orgName, logo: form.logo };
		}
		if ( n === 4 ) {
			return { sitemap: form.sitemap, schema: form.schema, indexnow: form.indexnow };
		}
		return {};
	};

	const save = ( n, target, skipped, complete ) =>
		api.post( 'onboarding/step', {
			step: n,
			next: target,
			skipped: !! skipped,
			complete: !! complete,
			data: skipped ? {} : data( n ),
		} );

	const go = async ( skipped ) => {
		setSaving( true );
		setError( '' );
		try {
			await save( step, step + 1, skipped, false );
			moved.current = true;
			setStep( step + 1 );
		} catch ( err ) {
			setError( err.message );
		}
		setSaving( false );
	};

	const back = () => {
		moved.current = true;
		setStep( step - 1 );
	};

	const pickLogo = () => {
		const media = window.wp && window.wp.media;
		if ( ! media ) {
			return;
		}
		if ( ! frame.current ) {
			frame.current = media( {
				title: __( 'Choose a logo', 'scanvexa-seo' ),
				button: { text: __( 'Use this logo', 'scanvexa-seo' ) },
				library: { type: 'image' },
				multiple: false,
			} );
			frame.current.on( 'select', () => {
				set( { logo: frame.current.state().get( 'selection' ).first().toJSON().url } );
				focusLogo();
			} );
		}
		frame.current.open();
	};

	const runScan = async () => {
		setError( '' );
		let done = 0;
		setScan( {
			running: true,
			done: false,
			text: __( 'Starting the scan…', 'scanvexa-seo' ),
			value: 0,
			max: 100,
			score: null,
		} );
		try {
			for (;;) {
				const res = await api.post( 'scan', {} );
				if ( res.locked ) {
					throw new Error(
						__(
							'A scan is already running. Please wait for it to finish, then try again.',
							'scanvexa-seo'
						)
					);
				}
				const handled = ( res.processed || 0 ) + ( res.failed || 0 ) + ( res.skipped || 0 );
				done += handled;
				const total = done + ( res.remaining || 0 );
				setScan( {
					running: true,
					done: false,
					value: done,
					max: Math.max( 1, total ),
					score: null,
					/* translators: 1: pages scanned, 2: total pages */
					text: sprintf(
						__( 'Scanning… %1$s of %2$s pages', 'scanvexa-seo' ),
						done,
						total
					),
				} );
				if ( res.finished ) {
					break;
				}
				if ( 0 === handled ) {
					throw new Error(
						__( 'The scan stopped making progress. Please try again.', 'scanvexa-seo' )
					);
				}
			}
			const { score } = await api.get( 'onboarding/summary' );
			await save( TOTAL, TOTAL, false, true );
			setScan( ( s ) => ( {
				...s,
				running: false,
				done: true,
				value: s.max,
				score,
				text:
					null === score
						? __(
								'The scan finished, but there is no score yet (no published content to scan).',
								'scanvexa-seo'
						  )
						: /* translators: %d: health score */ sprintf(
								__(
									'Scan complete. Your health score is %d out of 100.',
									'scanvexa-seo'
								),
								score
						  ),
			} ) );
		} catch ( err ) {
			setError( err.message );
			setScan( ( s ) => ( { ...s, running: false } ) );
		}
	};

	const headingProps = { ref: heading, tabIndex: -1, className: 'scvx-wizard__step' };

	// Enter on the focused step (not on a button, link or textarea) moves on.
	const onEnter = ( event ) => {
		if ( event.key !== 'Enter' || event.defaultPrevented || step >= TOTAL || saving ) {
			return;
		}
		const tag = event.target.tagName;
		if (
			'BUTTON' === tag ||
			'A' === tag ||
			'TEXTAREA' === tag ||
			'INPUT' === tag ||
			'SELECT' === tag
		) {
			return;
		}
		event.preventDefault();
		go( false );
	};

	const submit = ( event ) => {
		event.preventDefault();
		if ( step < TOTAL && ! saving ) {
			go( false );
		}
	};

	const labels = [
		__( 'Welcome', 'scanvexa-seo' ),
		__( 'Your site', 'scanvexa-seo' ),
		__( 'AI', 'scanvexa-seo' ),
		__( 'Essentials', 'scanvexa-seo' ),
		__( 'Scan', 'scanvexa-seo' ),
	];
	const tiles = [ 'sparkles', 'globe', 'key', 'settings', 'chart' ];
	const tile = ( name ) => (
		<span className="scvx-wizard__tile" aria-hidden="true">
			<Icon name={ name } size={ 32 } />
		</span>
	);

	let scoreTone = 'poor';
	if ( null !== scan.score && scan.score >= 80 ) {
		scoreTone = 'good';
	} else if ( null !== scan.score && scan.score >= 50 ) {
		scoreTone = 'ok';
	}

	return (
		<div className="scvx-wizard">
			<p className="scvx-wizard__stepcount" aria-live="polite">
				{
					/* translators: 1: current step, 2: total steps */ sprintf(
						__( 'Step %1$s of %2$s', 'scanvexa-seo' ),
						step,
						TOTAL
					)
				}
			</p>
			<ol
				className="scvx-wizard__stepper"
				aria-label={ __( 'Setup progress', 'scanvexa-seo' ) }
			>
				{ labels.map( ( label, index ) => {
					const n = index + 1;
					let state = 'todo';
					if ( n < step ) {
						state = 'done';
					} else if ( n === step ) {
						state = 'current';
					}
					return (
						<li
							key={ label }
							className={ `scvx-wizard__dot is-${ state }` }
							aria-current={ 'current' === state ? 'step' : undefined }
						>
							<span className="scvx-wizard__num">
								{ 'done' === state ? <Icon name="check" size={ 16 } /> : n }
							</span>
							<span className="scvx-wizard__dotlabel">{ label }</span>
						</li>
					);
				} ) }
			</ol>

			<Card className="scvx-wizard__card">
				{ error && <Notice status="error">{ error }</Notice> }

				<form onSubmit={ submit } onKeyDown={ onEnter }>
					{ step === 1 && (
						<section { ...headingProps }>
							{ tile( tiles[ 0 ] ) }
							<h2>{ __( 'Welcome to Scanvexa SEO', 'scanvexa-seo' ) }</h2>
							<p className="scvx-wizard__lead">
								{ __(
									'Scanvexa SEO scans your pages, gives your site a health score and shows exactly what to fix. Optional AI helpers can suggest titles and descriptions for you to review before anything changes.',
									'scanvexa-seo'
								) }
							</p>
							<p className="scvx-wizard__privacy">
								<Icon name="lock" size={ 18 } />
								<span>
									<strong>
										{ __( 'What leaves your site:', 'scanvexa-seo' ) }
									</strong>{ ' ' }
									{ __(
										'nothing is sent anywhere unless you click an AI button yourself.',
										'scanvexa-seo'
									) }{ ' ' }
									<a href={ init.privacyUrl }>
										{ __(
											'See Settings, Data sharing for details.',
											'scanvexa-seo'
										) }
									</a>
								</span>
							</p>
						</section>
					) }

					{ step === 2 && (
						<section { ...headingProps }>
							{ tile( tiles[ 1 ] ) }
							<h2>{ __( 'About your site', 'scanvexa-seo' ) }</h2>
							{ init.hidden ? (
								<Notice status="warning">
									<strong>{ __( 'Warning:', 'scanvexa-seo' ) }</strong>{ ' ' }
									{ __(
										'Search engines are currently discouraged from indexing this site (Settings, Reading). Your pages will not appear in search results until you turn that off.',
										'scanvexa-seo'
									) }{ ' ' }
									<a href={ init.readingUrl }>
										{ __( 'Open Reading settings', 'scanvexa-seo' ) }
									</a>
								</Notice>
							) : (
								<p className="scvx-wizard__ok">
									<Icon name="check" size={ 16 } />{ ' ' }
									{ __(
										'Search engines are allowed to index this site.',
										'scanvexa-seo'
									) }
								</p>
							) }
							<fieldset className="scvx-wizard__fieldset">
								<legend>
									{ __( 'What kind of site is this?', 'scanvexa-seo' ) }
								</legend>
								<div className="scvx-wizard__choices">
									{ siteTypes().map( ( [ value, label ] ) => (
										<label key={ value } className="scvx-wizard__choice">
											<input
												type="radio"
												name="site_type"
												value={ value }
												checked={ form.siteType === value }
												onChange={ () => set( { siteType: value } ) }
											/>
											<span>{ label }</span>
										</label>
									) ) }
								</div>
							</fieldset>
							<div className="scvx-wizard__field">
								<TextField
									label={ __( 'Site or organisation name', 'scanvexa-seo' ) }
									help={ __(
										'Used in structured data so search engines know who runs the site.',
										'scanvexa-seo'
									) }
									value={ form.orgName }
									maxLength={ 120 }
									onChange={ ( value ) => set( { orgName: value } ) }
								/>
							</div>
							<div className="scvx-wizard__field">
								<span className="scvx-field__label" id="scvx-wiz-logo-label">
									{ __( 'Logo (optional)', 'scanvexa-seo' ) }
								</span>
								<div className="scvx-wizard__logo">
									{ form.logo && <img src={ form.logo } alt="" /> }
									<Button
										id="scvx-wiz-logo-pick"
										onClick={ pickLogo }
										aria-describedby="scvx-wiz-logo-label"
										disabled={ ! ( window.wp && window.wp.media ) }
									>
										<Icon name="upload" size={ 16 } />
										{ __( 'Select logo', 'scanvexa-seo' ) }
									</Button>
									{ form.logo && (
										<Button
											ghost
											onClick={ () => {
												set( { logo: '' } );
												focusLogo();
											} }
										>
											{ __( 'Remove logo', 'scanvexa-seo' ) }
										</Button>
									) }
								</div>
							</div>
						</section>
					) }

					{ step === 3 && (
						<section { ...headingProps }>
							{ tile( tiles[ 2 ] ) }
							<h2>{ __( 'AI provider (optional)', 'scanvexa-seo' ) }</h2>
							<p className="scvx-wizard__lead">
								{ __(
									'AI features use your own API key (bring your own key). You pay your provider directly, and the key is stored on your site. You can skip this and add a key at any time.',
									'scanvexa-seo'
								) }
							</p>
							<p>
								<a
									className="components-button is-secondary scvx-btn"
									href={ init.aiUrl }
									target="_blank"
									rel="noopener noreferrer"
								>
									{ __( 'Open AI Providers settings (new tab)', 'scanvexa-seo' ) }
									<Icon name="external" size={ 14 } />
								</a>
							</p>
						</section>
					) }

					{ step === 4 && (
						<section { ...headingProps }>
							{ tile( tiles[ 3 ] ) }
							<h2>{ __( 'Essentials', 'scanvexa-seo' ) }</h2>
							<p className="scvx-wizard__lead">
								{ __(
									'These map to the same options as Settings. You can change them later.',
									'scanvexa-seo'
								) }
							</p>
							<div className="scvx-wizard__toggles">
								<div className="scvx-wizard__toggle">
									<Toggle
										label={ __( 'XML sitemap', 'scanvexa-seo' ) }
										help={ __(
											'Helps search engines discover your pages.',
											'scanvexa-seo'
										) }
										checked={ form.sitemap }
										onChange={ ( v ) => set( { sitemap: v } ) }
									/>
								</div>
								<div className="scvx-wizard__toggle">
									<Toggle
										label={ __(
											'Schema (structured data) output',
											'scanvexa-seo'
										) }
										help={ __(
											'Lets Scanvexa SEO print structured data. Turn off if another plugin handles it.',
											'scanvexa-seo'
										) }
										checked={ form.schema }
										onChange={ ( v ) => set( { schema: v } ) }
									/>
								</div>
								{ window.scvxApp?.premium && (
									<div className="scvx-wizard__toggle">
										<Toggle
											label={ __( 'IndexNow', 'scanvexa-seo' ) }
											help={ __(
												'Tells participating search engines when you publish or update a page. Sends changed page URLs to them.',
												'scanvexa-seo'
											) }
											checked={ form.indexnow }
											onChange={ ( v ) => set( { indexnow: v } ) }
										/>
									</div>
								) }
							</div>
							{ init.conflicts.length > 0 && (
								<Notice status="info">
									{
										/* translators: %s: list of SEO plugin names */ sprintf(
											__(
												'We found another SEO plugin: %s. You can import its titles and descriptions from Settings, Tools.',
												'scanvexa-seo'
											),
											init.conflicts.join( ', ' )
										)
									}{ ' ' }
									<a
										href={ init.toolsUrl }
										target="_blank"
										rel="noopener noreferrer"
									>
										{ __( 'Open Tools (new tab)', 'scanvexa-seo' ) }
									</a>
								</Notice>
							) }
						</section>
					) }

					{ step === 5 && (
						<section { ...headingProps }>
							{ scan.done ? (
								<span
									className={ `scvx-wizard__ring scvx-wizard__ring--${ scoreTone }` }
									style={ {
										'--scvx-wz-score': null === scan.score ? 0 : scan.score,
									} }
								>
									<span className="scvx-wizard__ring-inner">
										<span className="scvx-wizard__score">
											{ null === scan.score ? '-' : scan.score }
											<small>/100</small>
										</span>
									</span>
								</span>
							) : (
								tile( tiles[ 4 ] )
							) }
							<h2>
								{ scan.done
									? __( 'You are all set', 'scanvexa-seo' )
									: __( 'Run your first scan', 'scanvexa-seo' ) }
							</h2>
							{ ! scan.done && (
								<p className="scvx-wizard__lead">
									{ __(
										'The scan reads your published pages on this server and builds your health score. It can take a few minutes on large sites, so keep this page open.',
										'scanvexa-seo'
									) }
								</p>
							) }
							{ ! scan.done && (
								<p>
									<Button
										primary
										onClick={ runScan }
										disabled={ scan.running }
										loading={ scan.running }
									>
										{ __( 'Start scan', 'scanvexa-seo' ) }
									</Button>
								</p>
							) }
							{ ( scan.running || scan.done ) && (
								<div
									className="scvx-progress scvx-wizard__scanbar"
									role="progressbar"
									aria-valuemin={ 0 }
									aria-valuemax={ scan.max }
									aria-valuenow={ scan.value }
									aria-label={ __( 'Scan progress', 'scanvexa-seo' ) }
								>
									<div
										className="scvx-progress__bar"
										style={ {
											inlineSize: `${ Math.round(
												( scan.value / Math.max( 1, scan.max ) ) * 100
											) }%`,
										} }
									/>
								</div>
							) }
							<p className="scvx-wizard__status" role="status" aria-live="polite">
								{ scan.text }
							</p>
							{ scan.done && (
								<p>
									<a
										className="components-button is-primary scvx-btn"
										href={ init.dashboardUrl }
									>
										{ __( 'Go to dashboard', 'scanvexa-seo' ) }
									</a>
								</p>
							) }
						</section>
					) }

					<div className="scvx-wizard__nav">
						{ step > 1 && (
							<Button ghost onClick={ back } disabled={ saving || scan.running }>
								{ __( 'Back', 'scanvexa-seo' ) }
							</Button>
						) }
						<span className="scvx-wizard__spacer" />
						{ step === 3 && (
							<Button onClick={ () => go( true ) } disabled={ saving }>
								{ __( 'Skip this step', 'scanvexa-seo' ) }
							</Button>
						) }
						{ step < TOTAL && (
							<Button primary type="submit" loading={ saving } disabled={ saving }>
								{ saving
									? __( 'Saving…', 'scanvexa-seo' )
									: __( 'Continue', 'scanvexa-seo' ) }
							</Button>
						) }
					</div>
				</form>
			</Card>
		</div>
	);
}

export default function Setup( { config } ) {
	const { data, loading, error, reload } = useFetch( 'onboarding/state' );

	if ( config.can && config.can.manage_settings === false ) {
		return (
			<Notice status="error">
				{ __( 'You do not have permission to run the setup wizard.', 'scanvexa-seo' ) }
			</Notice>
		);
	}
	if ( error ) {
		return <ErrorBox message={ error } onRetry={ reload } />;
	}
	if ( loading || ! data ) {
		return <Loading />;
	}
	return <Wizard init={ data } />;
}
