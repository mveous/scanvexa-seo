/**
 * First-run setup wizard. Save each step before continuing to Settings.
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { api, useFetch } from '../../api';
import { Icon } from '../../components/icons';
import { Button, Card, ErrorBox, Loading, Notice, TextField, Toggle } from '../../components/ui';
import './style.css';

const TOTAL = 4;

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
	const [ step, setStep ] = useState( Math.min( init.step, TOTAL ) );
	const [ form, setForm ] = useState( {
		siteType: init.siteType,
		orgName: init.orgName,
		sitemap: init.sitemap,
		schema: init.schema,
	} );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( '' );
	const heading = useRef( null );
	const moved = useRef( false );
	const set = ( patch ) => setForm( ( f ) => ( { ...f, ...patch } ) );

	// Move focus to the new step heading after the user navigates (not on first paint).
	useEffect( () => {
		if ( moved.current && heading.current ) {
			heading.current.focus();
		}
	}, [ step ] );

	const data = ( n ) => {
		if ( n === 2 ) {
			return { site_type: form.siteType, org_name: form.orgName };
		}
		if ( n === 4 ) {
			return { sitemap: form.sitemap, schema: form.schema };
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
		const finishing = step === TOTAL;
		const next = finishing ? step : step + 1;
		try {
			await save( step, next, skipped, finishing );
			if ( finishing ) {
				window.location.replace( init.settingsUrl );
				return;
			}
			moved.current = true;
			setStep( next );
		} catch ( err ) {
			setError( err.message );
		}
		setSaving( false );
	};

	const back = () => {
		setError( '' );
		moved.current = true;
		setStep( step - 1 );
	};

	const headingProps = { ref: heading, tabIndex: -1, id: 'scvx-wizard-heading' };

	// Enter on the focused step (not on a button, link or textarea) moves on.
	const onEnter = ( event ) => {
		if ( event.key !== 'Enter' || event.defaultPrevented || saving ) {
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

	let continueLabel = __( 'Continue', 'scanvexa-seo' );
	if ( step === 1 ) {
		continueLabel = __( 'Get started', 'scanvexa-seo' );
	} else if ( step === TOTAL ) {
		continueLabel = __( 'Finish setup', 'scanvexa-seo' );
	}
	const submit = ( event ) => {
		event.preventDefault();
		if ( ! saving ) {
			go( false );
		}
	};

	const labels = [
		__( 'Welcome', 'scanvexa-seo' ),
		__( 'Your site', 'scanvexa-seo' ),
		__( 'AI', 'scanvexa-seo' ),
		__( 'Essentials', 'scanvexa-seo' ),
	];
	return (
		<div className="scvx-wizard">
			<Card className="scvx-wizard__card">
				<div className="scvx-wizard__progress">
					<p className="scvx-wizard__stepcount">
						{ /* translators: 1: current step, 2: total steps */ sprintf(
							__( 'Step %1$s of %2$s', 'scanvexa-seo' ),
							step,
							TOTAL
						) }
					</p>
					<ol className="scvx-wizard__stepper" aria-label={ __( 'Setup progress', 'scanvexa-seo' ) }>
						{ labels.map( ( label, index ) => (
							<li
								key={ label }
								className={ index < step - 1 ? 'is-complete' : undefined }
								aria-current={ index === step - 1 ? 'step' : undefined }
							>
								<span>{ label }</span>
							</li>
						) ) }
					</ol>
				</div>
				{ error && <Notice status="error">{ error }</Notice> }

				<form onSubmit={ submit } onKeyDown={ onEnter }>
					{ step === 1 && (
						<section className="scvx-wizard__step scvx-wizard__step--centered" aria-labelledby="scvx-wizard-heading">
							<h1 { ...headingProps }>{ __( 'Welcome to Scanvexa SEO', 'scanvexa-seo' ) }</h1>
							<p className="scvx-wizard__lead">
								{ __(
									'Set up your site details and SEO essentials before heading to Settings.',
									'scanvexa-seo'
								) }
							</p>
						</section>
					) }

					{ step === 2 && (
						<section className="scvx-wizard__step" aria-labelledby="scvx-wizard-heading">
							<h1 { ...headingProps }>{ __( 'About your site', 'scanvexa-seo' ) }</h1>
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
						</section>
					) }

					{ step === 3 && (
						<section className="scvx-wizard__step scvx-wizard__step--centered" aria-labelledby="scvx-wizard-heading">
							<h1 { ...headingProps }>{ __( 'AI provider', 'scanvexa-seo' ) }</h1>
							<p className="scvx-wizard__lead">
								{ __(
									'Connect a provider to generate SEO suggestions. Your API key is stored on your site, and your provider bills you directly. You can add a key later.',
									'scanvexa-seo'
								) }
							</p>
							<p>
								<a
									className="components-button is-secondary scvx-btn scvx-wizard__settings-link"
									href={ init.aiUrl }
									target="_blank"
									rel="noopener noreferrer"
									aria-label={ __( 'AI settings (opens in a new tab)', 'scanvexa-seo' ) }
								>
									<span>{ __( 'AI settings', 'scanvexa-seo' ) }</span>
									<Icon name="external" size={ 16 } />
								</a>
							</p>
						</section>
					) }

					{ step === 4 && (
						<section className="scvx-wizard__step" aria-labelledby="scvx-wizard-heading">
							<h1 { ...headingProps }>{ __( 'Essentials', 'scanvexa-seo' ) }</h1>
							<p className="scvx-wizard__lead">
								{ __(
									'Choose which SEO features to enable. You can change these in Settings later.',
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

					<div className="scvx-wizard__nav">
						{ step > 1 && (
							<Button ghost onClick={ back } disabled={ saving }>
								{ __( 'Back', 'scanvexa-seo' ) }
							</Button>
						) }
						<div className="scvx-wizard__actions">
							{ step === 3 && (
								<Button onClick={ () => go( true ) } disabled={ saving }>
									{ __( 'Skip for now', 'scanvexa-seo' ) }
								</Button>
							) }
							<Button primary type="submit" disabled={ saving }>
								{ saving ? __( 'Saving…', 'scanvexa-seo' ) : continueLabel }
							</Button>
						</div>
					</div>
				</form>
			</Card>
			<p className="scvx-wizard__exit">
				<a href={ init.dashboardUrl }>{ __( 'Exit setup', 'scanvexa-seo' ) }</a>
			</p>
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
