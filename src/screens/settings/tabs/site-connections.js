/** Site connections: webmaster tool verification codes. */
import { __ } from '@wordpress/i18n';

import { TextField } from '../../../components/ui';
import { SettingsForm, useSection } from '../useSection';
import { Block } from '../yoast/blocks';

const TOOLS = [
	[ 'verify_ahrefs', 'Ahrefs', __( 'Ahrefs Webmaster Tools', 'scanvexa-seo' ) ],
	[ 'verify_baidu', 'Baidu', __( 'Baidu Webmaster Tools', 'scanvexa-seo' ) ],
	[ 'verify_bing', 'Bing', __( 'Bing Webmaster Tools', 'scanvexa-seo' ) ],
	[ 'verify_google', 'Google', __( 'Google Search Console', 'scanvexa-seo' ) ],
	[ 'verify_pinterest', 'Pinterest', __( 'Pinterest', 'scanvexa-seo' ) ],
	[ 'verify_yandex', 'Yandex', __( 'Yandex Webmaster Tools', 'scanvexa-seo' ) ],
];

export default function SiteConnections() {
	const s = useSection( 'output' );
	return (
		<SettingsForm state={ s }>
			<Block title={ __( 'Webmaster tools', 'scanvexa-seo' ) } description={ __( 'Verify your site with these tools. Paste the verification code, or the whole meta tag the service gives you. It is output on the home page only.', 'scanvexa-seo' ) }>
				{ TOOLS.map( ( [ key, label, help ] ) => (
					<TextField key={ key } label={ label } help={ help } { ...s.bind( key ) } />
				) ) }
			</Block>
		</SettingsForm>
	);
}
