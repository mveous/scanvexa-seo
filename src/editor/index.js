/**
 * Scanvexa SEO block editor sidebar: SEO panel and Readability panel.
 */
import { registerPlugin } from '@wordpress/plugins';
import Panel from './Panel';
import ReadabilityPanel from './ReadabilityPanel';
import InsightsPanel from './InsightsPanel';

registerPlugin( 'scanvexa-seo', {
	render: Panel,
	icon: 'superhero-alt',
} );

if ( ! window.scvxEditor || ! window.scvxEditor.features || window.scvxEditor.features.readability !== false ) {
	registerPlugin( 'scanvexa-seo-readability', {
		render: ReadabilityPanel,
	} );
}

if ( ! window.scvxEditor || ! window.scvxEditor.features || window.scvxEditor.features.insights !== false ) {
	registerPlugin( 'scanvexa-seo-insights', {
		render: InsightsPanel,
	} );
}
