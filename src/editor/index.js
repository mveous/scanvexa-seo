/**
 * Scanvexa SEO block editor sidebar: SEO panel and Readability panel.
 */
import { registerPlugin } from '@wordpress/plugins';
import Panel from './Panel';
import ReadabilityPanel from './ReadabilityPanel';

registerPlugin( 'scanvexa-seo', {
	render: Panel,
	icon: 'superhero-alt',
} );

registerPlugin( 'scanvexa-seo-readability', {
	render: ReadabilityPanel,
} );
