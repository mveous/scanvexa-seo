/**
 * XML sitemap settings.
 */
import { __, sprintf } from '@wordpress/i18n';

import { useFetch } from '../../../api';
import { Button, ErrorBox, Loading } from '../../../components/ui';
import { SettingsForm, useSection } from '../useSection';
import { Hint } from '../parts';
import { Advanced } from '../tabkit';
import { taxonomyHelp, typeHelp } from '../typeHelp';
import { Switch } from '../yoast/blocks';
import { Panel, Switches } from '../yoast/panel';

const withItem = ( list, name, on ) => {
	const rest = list.filter( ( item ) => item !== name );
	return on ? [ ...rest, name ] : rest;
};

export default function Tab() {
	const s = useSection( 'sitemap' );
	const types = useFetch( 'tools/content-types' );
	const v = s.values || {};
	const url = types.data?.sitemap_url;
	const excluded = v.exclude_post_types || [];
	const included = v.include_taxonomies || [];

	return (
		<SettingsForm state={ s }>
			<Panel
				title={ __( 'XML sitemap', 'scanvexa-seo' ) }
				description={ __( 'A file that lists your pages so search engines can find them.', 'scanvexa-seo' ) }
			>
				<Switch
					label={ __( 'Enable XML sitemap', 'scanvexa-seo' ) }
					help={ __( 'Publish the sitemap for search engines.', 'scanvexa-seo' ) }
					{ ...s.bindToggle( 'enabled' ) }
				/>
				{ v.enabled && url && (
					<div className="scvx-tk-actions">
						<Button href={ url } target="_blank" rel="noopener noreferrer">
							{ __( 'Open sitemap', 'scanvexa-seo' ) }
							<span className="screen-reader-text">
								{ __( '(opens in a new tab)', 'scanvexa-seo' ) }
							</span>
						</Button>
						{ s.dirty && (
							<Hint>
								{ __( 'Save your changes before opening it.', 'scanvexa-seo' ) }
							</Hint>
						) }
					</div>
				) }
			</Panel>

			<Panel
				title={ __( 'Included content', 'scanvexa-seo' ) }
				description={ __( 'Pages marked noindex are always left out.', 'scanvexa-seo' ) }
			>
				{ types.loading && <Loading inline /> }
				{ types.error && <ErrorBox message={ types.error } onRetry={ types.reload } /> }
				{ types.data && (
					<Switches>
						{ types.data.post_types.map( ( item ) => (
							<Switch
								key={ item.name }
								label={ sprintf(
									/* translators: %s: content type name, such as Posts */ __(
										'Include %s',
										'scanvexa-seo'
									),
									item.label
								) }
								help={ typeHelp( item.name ) }
								checked={ ! excluded.includes( item.name ) }
								onChange={ ( on ) =>
									s.setValue(
										'exclude_post_types',
										withItem( excluded, item.name, ! on )
									)
								}
							/>
						) ) }
						{ types.data.taxonomies.map( ( item ) => (
							<Switch
								key={ item.name }
								label={ sprintf(
									/* translators: %s: taxonomy name, such as Categories */ __(
										'Include %s archives',
										'scanvexa-seo'
									),
									item.label
								) }
								help={ taxonomyHelp( item.name ) }
								checked={ included.includes( item.name ) }
								onChange={ ( on ) =>
									s.setValue(
										'include_taxonomies',
										withItem( included, item.name, on )
									)
								}
							/>
						) ) }
					</Switches>
				) }
			</Panel>

			<Advanced
				title={ __( 'Image sitemap', 'scanvexa-seo' ) }
				description={ __( 'Helps search engines find the images on your pages.', 'scanvexa-seo' ) }
			>
				<Switch
					label={ __( 'Include images', 'scanvexa-seo' ) }
					help={ __(
						'List each page’s featured and in-content images.',
						'scanvexa-seo'
					) }
					{ ...s.bindToggle( 'include_images' ) }
				/>
			</Advanced>
		</SettingsForm>
	);
}
