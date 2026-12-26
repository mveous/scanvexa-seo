/**
 * Standalone Free vs Pro comparison screen (admin.php?page=scanvexa-seo-free-vs-pro).
 * Shown when Scanvexa SEO Pro is not active to highlight Pro capabilities.
 */
import { __ } from '@wordpress/i18n';

import { Icon } from '../../components/icons';
import { Section, StatusBanner, TabPage } from '../settings/tabkit';

const COMPARISON = () => [
	{
		group: __( 'Core SEO & Content', 'scanvexa-seo' ),
		rows: [
			[ __( 'SEO titles, meta descriptions & social tags', 'scanvexa-seo' ), true, true ],
			[ __( 'Site audit & SEO issues dashboard', 'scanvexa-seo' ), true, true ],
			[ __( 'XML sitemap, robots.txt & breadcrumbs', 'scanvexa-seo' ), true, true ],
			[ __( 'AI search index (llms.txt)', 'scanvexa-seo' ), true, true ],
			[ __( 'Bulk metadata editor', 'scanvexa-seo' ), true, true ],
			[ __( 'Connect your own AI provider key', 'scanvexa-seo' ), true, true ],
			[ __( 'Bulk AI title & description generation', 'scanvexa-seo' ), false, true ],
			[ __( 'Content Refresh (aging & declining traffic alerts)', 'scanvexa-seo' ), false, true ],
			[ __( 'Competitor page analysis', 'scanvexa-seo' ), false, true ],
		],
	},
	{
		group: __( 'AI Agent & Automation', 'scanvexa-seo' ),
		rows: [
			[ __( 'AI writing suggestions per post', 'scanvexa-seo' ), true, true ],
			[ __( 'AI agent with Approval Queue & rollback', 'scanvexa-seo' ), false, true ],
			[ __( 'Scheduled Autopilot for safe fixes', 'scanvexa-seo' ), false, true ],
			[ __( 'Activity Log of all AI actions', 'scanvexa-seo' ), false, true ],
		],
	},
	{
		group: __( 'Search Insights', 'scanvexa-seo' ),
		rows: [
			[ __( 'Google Search Console connection', 'scanvexa-seo' ), true, true ],
			[ __( 'Rank tracking over time', 'scanvexa-seo' ), false, true ],
			[ __( 'Keyword Opportunities (near page one, low CTR)', 'scanvexa-seo' ), false, true ],
		],
	},
	{
		group: __( 'Links, Redirects & Technical SEO', 'scanvexa-seo' ),
		rows: [
			[ __( 'Exact & regex redirects with CSV import/export', 'scanvexa-seo' ), false, true ],
			[ __( 'Automatic redirects on slug changes', 'scanvexa-seo' ), false, true ],
			[ __( '404 error monitor & bot filtering', 'scanvexa-seo' ), false, true ],
			[ __( 'Link Health (broken link checker)', 'scanvexa-seo' ), false, true ],
			[ __( 'Internal link suggestions & orphan pages', 'scanvexa-seo' ), false, true ],
			[ __( 'Duplicate content detector', 'scanvexa-seo' ), false, true ],
			[ __( 'IndexNow & Google Indexing API', 'scanvexa-seo' ), false, true ],
		],
	},
	{
		group: __( 'Schema & Sitemaps', 'scanvexa-seo' ),
		rows: [
			[ __( 'Organization / Person & basic schema', 'scanvexa-seo' ), true, true ],
			[ __( 'FAQ, HowTo, Product, Recipe, Event, Service & Local Business schema', 'scanvexa-seo' ), false, true ],
			[ __( 'Video & News XML sitemaps', 'scanvexa-seo' ), false, true ],
		],
	},
	{
		group: __( 'Local, Store & Multilingual', 'scanvexa-seo' ),
		rows: [
			[ __( 'Local SEO (address, hours, multiple locations & shortcodes)', 'scanvexa-seo' ), false, true ],
			[ __( 'WooCommerce SEO (product schema, templates & indexing rules)', 'scanvexa-seo' ), false, true ],
			[ __( 'Multilingual SEO (hreflang & sitemap alternates for Polylang / WPML)', 'scanvexa-seo' ), false, true ],
		],
	},
	{
		group: __( 'Reports & Developer Tools', 'scanvexa-seo' ),
		rows: [
			[ __( 'White-label monthly client reports', 'scanvexa-seo' ), false, true ],
			[ __( 'Weekly summary email & dashboard widget', 'scanvexa-seo' ), false, true ],
			[ __( 'WP-CLI commands for redirects, ranks & license', 'scanvexa-seo' ), false, true ],
		],
	},
];

function Cell( { included } ) {
	return included ? (
		<span className="scvx-compare__yes" aria-label={ __( 'Included', 'scanvexa-seo' ) }>
			<Icon name="check" size={ 16 } />
		</span>
	) : (
		<span className="scvx-compare__no" aria-label={ __( 'Not included', 'scanvexa-seo' ) }>
			<Icon name="x" size={ 14 } />
		</span>
	);
}

export default function ProScreen( { config } ) {
	const proUrl = config?.proUrl || 'https://mveous.com/products/';

	return (
		<main className="scvx-pro-page">
			<TabPage>
				<StatusBanner
					tone="info"
					icon="sparkles"
					title={ __( 'Scanvexa SEO Free vs Pro', 'scanvexa-seo' ) }
					text={ __(
						'Get rank tracking, redirects, AI fixes, extra schema types, and client reports.',
						'scanvexa-seo'
					) }
				>
					<a
						className="scvx-button scvx-button--primary"
						href={ proUrl }
						target="_blank"
						rel="noopener noreferrer"
					>
						{ __( 'Upgrade to Pro', 'scanvexa-seo' ) }
					</a>
				</StatusBanner>

				<Section
					title={ __( 'Feature comparison', 'scanvexa-seo' ) }
					help={ __( 'See everything included in the free plugin and what Scanvexa SEO Pro adds.', 'scanvexa-seo' ) }
				>
					<div className="scvx-compare-wrap">
						<table className="scvx-compare">
							<thead>
								<tr>
									<th scope="col">{ __( 'Feature', 'scanvexa-seo' ) }</th>
									<th scope="col" className="scvx-compare__col">{ __( 'Free', 'scanvexa-seo' ) }</th>
									<th scope="col" className="scvx-compare__col">
										<span className="scvx-badge scvx-badge--pro scvx-badge--sm">
											{ __( 'PRO', 'scanvexa-seo' ) }
										</span>
									</th>
								</tr>
							</thead>
							{ COMPARISON().map( ( section ) => (
								<tbody key={ section.group }>
									<tr className="scvx-compare__group">
										<th scope="colgroup" colSpan={ 3 }>
											{ section.group }
										</th>
									</tr>
									{ section.rows.map( ( [ label, free, pro ] ) => (
										<tr key={ label }>
											<td>{ label }</td>
											<td className="scvx-compare__col">
												<Cell included={ free } />
											</td>
											<td className="scvx-compare__col">
												<Cell included={ pro } />
											</td>
										</tr>
									) ) }
								</tbody>
							) ) }
						</table>
					</div>

					<div className="scvx-compare__cta">
						<a
							className="scvx-button scvx-button--primary"
							href={ proUrl }
							target="_blank"
							rel="noopener noreferrer"
						>
							{ __( 'Get Scanvexa SEO Pro', 'scanvexa-seo' ) }
							<Icon name="external" size={ 16 } />
						</a>
					</div>
				</Section>
			</TabPage>
		</main>
	);
}
