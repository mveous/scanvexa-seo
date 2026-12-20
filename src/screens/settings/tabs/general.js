/**
 * General overview: what is switched on right now (from GET scvx/v1/status),
 * the site type, and dashboard notices.
 */
import { __, sprintf } from '@wordpress/i18n';

import { useFetch } from '../../../api';
import { Link } from '../../../app/router';
import { Icon } from '../../../components/icons';
import { Badge, SelectField, Skeleton } from '../../../components/ui';
import { Switch } from '../yoast/blocks';
import { Grid, Panel, Tile } from '../yoast/panel';
import { SettingsForm, useSection } from '../useSection';

/** One status tile: icon, name, one line of state, and an On badge or a link to set it up. */
function StatusTile( { on, icon, title, onText, offText, tab, offAction, warn } ) {
	return (
		<Tile className={ `scvx-gp-status${ on ? ' is-on' : warn ? ' is-warn' : '' }` }>
			<span className="scvx-gp-status__icon">
				<Icon name={ on ? 'check' : icon } size={ 20 } />
			</span>
			<span className="scvx-gp-status__text">
				<span className="scvx-gp-status__title">{ title }</span>
				<span className="scvx-gp-status__state">{ on ? onText : offText }</span>
			</span>
			{ on ? (
				<Link
					params={ { tab } }
					className="scvx-gp-status__on"
					aria-label={ sprintf(
						/* translators: %s: feature name */ __( '%s settings', 'scanvexa-seo' ),
						title
					) }
				>
					<Badge tone="ok">{ __( 'On', 'scanvexa-seo' ) }</Badge>
				</Link>
			) : (
				<Link params={ { tab } } className="scvx-gp-status__link">
					{ offAction }
				</Link>
			) }
		</Tile>
	);
}

function StatusOverview() {
	const { data, loading } = useFetch( 'status' );
	return (
		<Panel
			lead
			title={ __( 'General overview', 'scanvexa-seo' ) }
			description={ __(
				'A quick snapshot of what is active on your site right now.',
				'scanvexa-seo'
			) }
		>
			{ loading || ! data ? (
				<Grid>
					{ [ 0, 1, 2, 3 ].map( ( i ) => (
						<Tile key={ i }>
							<Skeleton />
							<Skeleton className="scvx-skel--short" />
						</Tile>
					) ) }
				</Grid>
			) : (
				<>
					<Grid>
						<StatusTile
							on={ data.sitemap }
							icon="list"
							title={ __( 'XML sitemap', 'scanvexa-seo' ) }
							onText={ __( 'Active and discoverable', 'scanvexa-seo' ) }
							offText={ __( 'Switched off', 'scanvexa-seo' ) }
							tab="sitemap"
							offAction={ __( 'Turn on', 'scanvexa-seo' ) }
						/>
						<StatusTile
							on={ data.schema }
							warn
							icon="alert"
							title={ __( 'Structured data', 'scanvexa-seo' ) }
							onText={ __( 'Schema markup enabled', 'scanvexa-seo' ) }
							offText={ __( 'Handled by another plugin', 'scanvexa-seo' ) }
							tab={ data.schema ? 'site-representation' : 'compatibility' }
							offAction={ __( 'Review', 'scanvexa-seo' ) }
						/>
						<StatusTile
							on={ data.ai }
							icon="sparkles"
							title={ __( 'AI assistant', 'scanvexa-seo' ) }
							onText={ __( 'Provider connected', 'scanvexa-seo' ) }
							offText={ __( 'Not connected yet', 'scanvexa-seo' ) }
							tab="ai"
							offAction={ __( 'Connect', 'scanvexa-seo' ) }
						/>
						<StatusTile
							on={ data.google }
							icon="chart"
							title={ __( 'Google Search Console', 'scanvexa-seo' ) }
							onText={ __( 'Connected', 'scanvexa-seo' ) }
							offText={ __( 'Not connected yet', 'scanvexa-seo' ) }
							tab="google"
							offAction={ __( 'Connect', 'scanvexa-seo' ) }
						/>
					</Grid>
					<p className="scvx-gp-note">
						<Icon name="shield" size={ 14 } />
						{ sprintf(
							/* translators: 1: number of data types switched off for AI, 2: total number of data types */
							__(
								'Data sharing with AI providers: %1$d of %2$d data types switched off.',
								'scanvexa-seo'
							),
							data.sharing_off,
							data.sharing_total
						) }{ ' ' }
						<Link params={ { tab: 'privacy' } }>
							{ __( 'Review data sharing', 'scanvexa-seo' ) }
						</Link>
					</p>
				</>
			) }
		</Panel>
	);
}

export default function GeneralTab() {
	const s = useSection( 'general' );

	return (
		<>
			<StatusOverview />
			<SettingsForm state={ s }>
				<Panel>
					<div className="scvx-gp-split">
						<div className="scvx-gp-split__intro">
							<h3 className="scvx-gp__title">
								{ __( 'Your site type', 'scanvexa-seo' ) }
							</h3>
							<p className="scvx-gp__desc">
								{ __(
									'Helps Scanvexa tailor SEO recommendations and schema markup to your website.',
									'scanvexa-seo'
								) }
							</p>
						</div>
						<div className="scvx-gp-split__control">
							<SelectField
								label={ __( 'What kind of website is this?', 'scanvexa-seo' ) }
								options={ [
									{ value: 'blog', label: __( 'Blog', 'scanvexa-seo' ) },
									{
										value: 'business',
										label: __( 'Business website', 'scanvexa-seo' ),
									},
									{
										value: 'ecommerce',
										label: __( 'Online store', 'scanvexa-seo' ),
									},
									{
										value: 'portfolio',
										label: __( 'Portfolio', 'scanvexa-seo' ),
									},
									{
										value: 'news',
										label: __( 'News / publisher', 'scanvexa-seo' ),
									},
									{
										value: 'local',
										label: __( 'Local business', 'scanvexa-seo' ),
									},
								] }
								{ ...s.bind( 'site_type' ) }
							/>
						</div>
					</div>
					<div className="scvx-gp-split">
						<div className="scvx-gp-split__intro">
							<h3 className="scvx-gp__title">
								{ __( 'Dashboard notices', 'scanvexa-seo' ) }
							</h3>
							<p className="scvx-gp__desc">
								{ __(
									'Keep your WordPress dashboard quiet if you run another SEO plugin on purpose.',
									'scanvexa-seo'
								) }
							</p>
						</div>
						<div className="scvx-gp-split__control">
							<Tile>
								<Switch
									label={ __(
										'Hide notices about other active SEO plugins',
										'scanvexa-seo'
									) }
									help={ __(
										'Stops the conflict warnings shown across wp-admin.',
										'scanvexa-seo'
									) }
									{ ...s.bindToggle( 'disable_seo_plugin_notices' ) }
								/>
							</Tile>
						</div>
					</div>
				</Panel>
			</SettingsForm>
		</>
	);
}
