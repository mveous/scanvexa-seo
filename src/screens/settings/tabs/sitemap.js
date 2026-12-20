/**
 * XML sitemap settings.
 */
import { __ } from '@wordpress/i18n';

import { useFetch } from '../../../api';
import { Badge, ErrorBox, Loading } from '../../../components/ui';
import { DashIcon } from '../../../components/icons';
import { SettingsForm, useSection } from '../useSection';
import { Hint } from '../parts';
import { Switch } from '../yoast/blocks';
import { HeadSwitch } from '../yoast/appearance';
import { Panel, Tile } from '../yoast/panel';
import { Toggles } from '../yoast/toggles';

export default function Tab() {
	const s = useSection( 'sitemap' );
	const types = useFetch( 'tools/content-types' );
	const v = s.values || {};
	const url = types.data?.sitemap_url;

	return (
		<SettingsForm state={ s }>
			<Panel
				lead
				title={ __( 'XML sitemap', 'scanvexa-seo' ) }
				description={ __(
					'A machine-readable list of your public pages, so search engines can discover all of them, including ones with few links pointing to them.',
					'scanvexa-seo'
				) }
				actions={
					<div className="scvx-gp-headrow">
						<Badge tone={ v.enabled ? 'ok' : 'off' }>
							{ v.enabled
								? __( 'Enabled', 'scanvexa-seo' )
								: __( 'Disabled', 'scanvexa-seo' ) }
						</Badge>
						<HeadSwitch
							label={ __( 'Enable XML sitemap', 'scanvexa-seo' ) }
							checked={ !! v.enabled }
							onChange={ ( on ) => s.setValue( 'enabled', on ) }
						/>
					</div>
				}
			>
				{ ! v.enabled && (
					<Hint>
						{ __(
							'Off: no sitemap is served. Turn it on so search engines can discover all your public pages.',
							'scanvexa-seo'
						) }
					</Hint>
				) }
				{ v.enabled && (
					<Tile className="scvx-gp-state is-on">
						<DashIcon name="admin-links" size={ 20 } />
						<div className="scvx-gp-state__body">
							<p className="scvx-gp-state__title">
								{ __( 'Your sitemap index', 'scanvexa-seo' ) }
							</p>
							{ types.loading && <Loading inline /> }
							{ url && <code className="scvx-gp-state__code">{ url }</code> }
							{ s.dirty && (
								<p className="scvx-gp__desc">
									{ __(
										'Save your changes before opening it, so it reflects them.',
										'scanvexa-seo'
									) }
								</p>
							) }
						</div>
						{ url && (
							<a
								className="scvx-gp-status__link"
								href={ url }
								target="_blank"
								rel="noopener noreferrer"
							>
								{ __( 'Open sitemap', 'scanvexa-seo' ) }
								<span className="screen-reader-text">
									{ __( '(opens in a new tab)', 'scanvexa-seo' ) }
								</span>
							</a>
						) }
					</Tile>
				) }
			</Panel>

			{ v.enabled && (
				<Panel
					title={ __( 'What to include', 'scanvexa-seo' ) }
					description={ __(
						'Pages marked noindex are always left out. Click a content type to switch it.',
						'scanvexa-seo'
					) }
				>
					{ types.loading && <Loading inline /> }
					{ types.error && <ErrorBox message={ types.error } onRetry={ types.reload } /> }
					{ types.data && (
						<>
							<Toggles
								legend={ __( 'Exclude post types', 'scanvexa-seo' ) }
								help={ __(
									'Selected post types are left out of the sitemap.',
									'scanvexa-seo'
								) }
								items={ types.data.post_types.map( ( item ) => ( {
									value: item.name,
									label: item.label,
								} ) ) }
								value={ v.exclude_post_types || [] }
								onChange={ ( list ) => s.setValue( 'exclude_post_types', list ) }
							/>
							<Toggles
								legend={ __( 'Also include taxonomy archives', 'scanvexa-seo' ) }
								help={ __(
									'Selected taxonomies get their archive pages listed.',
									'scanvexa-seo'
								) }
								items={ types.data.taxonomies.map( ( item ) => ( {
									value: item.name,
									label: item.label,
								} ) ) }
								value={ v.include_taxonomies || [] }
								onChange={ ( list ) => s.setValue( 'include_taxonomies', list ) }
							/>
						</>
					) }
					<div className="scvx-gp-section">
						<div className="scvx-gp-switches">
							<Switch
								label={ __( 'Image sitemap', 'scanvexa-seo' ) }
								help={ __(
									'List each page’s images (featured and in-content) in the sitemap.',
									'scanvexa-seo'
								) }
								{ ...s.bindToggle( 'include_images' ) }
							/>
						</div>
					</div>
				</Panel>
			) }
		</SettingsForm>
	);
}
