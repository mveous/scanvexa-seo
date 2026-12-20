/**
 * WooCommerce: product schema, store titles, indexing rules and sitemap
 * choices. Talks to scvx/v1/woocommerce (option scvx_woocommerce). The tab is
 * only registered while WooCommerce is active; the route answers 404 otherwise.
 */
import { __ } from '@wordpress/i18n';

import { Chip, Empty, SelectField, TextField } from '../../../components/ui';
import { SettingsForm } from '../useSection';
import {
	Advanced,
	FieldGrid,
	Rows,
	Section,
	StatusBanner,
	TabPage,
	ToggleRow,
	useModuleSection,
} from '../tabkit';

const templates = () => [
	[ 'product_title', __( 'Product title', 'scanvexa-seo' ) ],
	[ 'product_description', __( 'Product description', 'scanvexa-seo' ) ],
	[ 'category_title', __( 'Product category title', 'scanvexa-seo' ) ],
	[ 'category_description', __( 'Product category description', 'scanvexa-seo' ) ],
	[ 'shop_title', __( 'Shop page title', 'scanvexa-seo' ) ],
	[ 'shop_description', __( 'Shop page description', 'scanvexa-seo' ) ],
];

export default function Tab() {
	const s = useModuleSection( 'woocommerce' );
	const v = s.values || {};
	const saved = s.payload?.values || {};
	const toggle = ( key, label, help, disabled ) => (
		<ToggleRow
			label={ label }
			help={ help }
			checked={ !! v[ key ] }
			disabled={ disabled }
			onChange={ ( on ) => s.setValue( key, on ) }
		/>
	);

	if ( s.error && ! s.values ) {
		return (
			<TabPage>
				<StatusBanner
					tone="off"
					icon="cart"
					title={ __( 'WooCommerce not detected', 'scanvexa-seo' ) }
				>
					<Chip tone="off">{ __( 'Not detected', 'scanvexa-seo' ) }</Chip>
				</StatusBanner>
				<Empty icon="cart" title={ __( 'Nothing to set up yet', 'scanvexa-seo' ) }>
					{ __(
						'WooCommerce is not active on this site, so there is nothing to set up here yet. Activate WooCommerce and these store options will appear.',
						'scanvexa-seo'
					) }
				</Empty>
			</TabPage>
		);
	}

	return (
		<TabPage>
			{ s.payload && (
				<StatusBanner
					tone="ok"
					icon="cart"
					title={ __( 'WooCommerce detected', 'scanvexa-seo' ) }
					text={ __(
						'Product data, store titles and indexing rules can be tuned below.',
						'scanvexa-seo'
					) }
				>
					<Chip tone="ok" icon="check">
						{ __( 'Active', 'scanvexa-seo' ) }
					</Chip>
					<Chip tone={ saved.schema_enabled ? 'ok' : 'off' }>
						{ saved.schema_enabled
							? __( 'Product schema on', 'scanvexa-seo' )
							: __( 'Product schema off', 'scanvexa-seo' ) }
					</Chip>
				</StatusBanner>
			) }

			<SettingsForm state={ s }>
				<Section
					icon="code"
					title={ __( 'Product structured data', 'scanvexa-seo' ) }
					help={ __(
						'Rich product details for search results: price, stock, ratings and images.',
						'scanvexa-seo'
					) }
				>
					<Rows>
						{ toggle(
							'schema_enabled',
							__(
								'Add product schema (name, price, stock, brand, GTIN, images) to product pages',
								'scanvexa-seo'
							)
						) }
						{ toggle(
							'replace_woo_schema',
							__(
								'Turn off WooCommerce’s own product markup so it is not repeated',
								'scanvexa-seo'
							),
							__(
								'Recommended. Only applies while product schema above is on.',
								'scanvexa-seo'
							)
						) }
						{ toggle(
							'reviews_in_schema',
							__(
								'Include real customer reviews and the average rating',
								'scanvexa-seo'
							),
							__(
								'Ratings are only ever taken from approved WooCommerce reviews; nothing is made up.',
								'scanvexa-seo'
							)
						) }
						{ toggle(
							'og_enabled',
							__(
								'Add price and availability tags for social sharing',
								'scanvexa-seo'
							)
						) }
					</Rows>
				</Section>

				<Section
					icon="edit"
					title={ __( 'Titles and descriptions', 'scanvexa-seo' ) }
					help={ __(
						'Leave a field empty to keep the default. A title or description written on a product itself always wins. The usual %title%, %sitename%, %sep% and %term% variables also work.',
						'scanvexa-seo'
					) }
				>
					{ s.payload && Object.keys( s.payload.variables || {} ).length > 0 && (
						<Advanced title={ __( 'Available variables', 'scanvexa-seo' ) }>
							<ul className="scvx-vars">
								{ Object.entries( s.payload.variables || {} ).map(
									( [ name, desc ] ) => (
										<li key={ name }>
											<code>{ `%${ name }%` }</code> { desc }
										</li>
									)
								) }
							</ul>
						</Advanced>
					) }
					<FieldGrid>
						{ templates().map( ( [ key, label ] ) => (
							<TextField
								key={ key }
								label={ label }
								value={ v[ key ] || '' }
								onChange={ ( value ) => s.setValue( key, value ) }
							/>
						) ) }
					</FieldGrid>
				</Section>

				<Section
					icon="search"
					title={ __( 'Indexing and sitemap', 'scanvexa-seo' ) }
					help={ __( 'Keep thin utility pages out of search results.', 'scanvexa-seo' ) }
				>
					<Rows>
						{ toggle(
							'noindex_utility',
							__(
								'Hide the cart, checkout and account pages from search engines',
								'scanvexa-seo'
							),
							__( 'They are also left out of the page sitemap.', 'scanvexa-seo' )
						) }
						{ toggle(
							'noindex_tags',
							__( 'Hide product tag archives from search engines', 'scanvexa-seo' )
						) }
						{ toggle(
							'sitemap_hide_catalog_hidden',
							__(
								'Leave products hidden from the catalog out of the sitemap',
								'scanvexa-seo'
							)
						) }
					</Rows>
					<FieldGrid>
						<SelectField
							label={ __( 'Out-of-stock products', 'scanvexa-seo' ) }
							help={ __(
								'Individual products can also be kept out of the sitemap from the product edit screen.',
								'scanvexa-seo'
							) }
							value={ v.stock_policy || 'keep' }
							options={ [
								{
									value: 'keep',
									label: __( 'Keep indexed and in the sitemap', 'scanvexa-seo' ),
								},
								{
									value: 'sitemap',
									label: __(
										'Keep indexed, but remove from the sitemap',
										'scanvexa-seo'
									),
								},
								{
									value: 'noindex',
									label: __(
										'Hide from search engines and the sitemap',
										'scanvexa-seo'
									),
								},
							] }
							onChange={ ( value ) => s.setValue( 'stock_policy', value ) }
						/>
					</FieldGrid>
				</Section>
			</SettingsForm>
		</TabPage>
	);
}
