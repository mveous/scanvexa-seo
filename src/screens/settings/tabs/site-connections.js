/** Site connections: webmaster tool verification codes (output on the home page only). */
import { __, sprintf } from '@wordpress/i18n';

import { TextField } from '../../../components/ui';
import { Link } from '../../../app/router';
import { Advanced } from '../tabkit';
import { SettingsForm, useSection } from '../useSection';
import { Grid, Panel } from '../yoast/panel';

const MAIN = [
	[ 'verify_google', __( 'Google verification', 'scanvexa-seo' ), 'Google Search Console' ],
	[ 'verify_bing', __( 'Bing verification', 'scanvexa-seo' ), 'Bing Webmaster Tools' ],
];
const OTHER = [
	[ 'verify_ahrefs', __( 'Ahrefs verification', 'scanvexa-seo' ), 'Ahrefs Webmaster Tools' ],
	[ 'verify_pinterest', __( 'Pinterest verification', 'scanvexa-seo' ), 'Pinterest' ],
	[ 'verify_baidu', __( 'Baidu verification', 'scanvexa-seo' ), 'Baidu' ],
	[ 'verify_yandex', __( 'Yandex verification', 'scanvexa-seo' ), 'Yandex Webmaster' ],
];
const proves = ( service ) =>
	/* translators: %s: name of a webmaster service, such as Google Search Console */
	sprintf( __( 'Proves to %s that you own this site.', 'scanvexa-seo' ), service );

export default function SiteConnections() {
	const s = useSection( 'output' );
	const placeholder = __( 'Verification code or <meta> tag', 'scanvexa-seo' );

	return (
		<SettingsForm state={ s }>
			<Panel
				title={ __( 'Webmaster verification', 'scanvexa-seo' ) }
				description={ __(
					'Paste the verification code or the HTML meta tag supplied by the service.',
					'scanvexa-seo'
				) }
			>
				<Grid>
					{ MAIN.map( ( [ key, label, service ] ) => (
						<TextField
							key={ key }
							label={ label }
							help={ proves( service ) }
							placeholder={ placeholder }
							{ ...s.bind( key ) }
						/>
					) ) }
				</Grid>
				<p className="scvx-st-hint">
					{ __( 'Already verified?', 'scanvexa-seo' ) }{ ' ' }
					<Link params={ { tab: 'google' } }>
						{ __( 'Connect Google to see performance data', 'scanvexa-seo' ) }
					</Link>
				</p>
			</Panel>

			<Advanced
				title={ __( 'Other services', 'scanvexa-seo' ) }
				description={ __( 'Verification codes for Ahrefs, Pinterest, Baidu and Yandex.', 'scanvexa-seo' ) }
			>
				<Grid>
					{ OTHER.map( ( [ key, label, service ] ) => (
						<TextField
							key={ key }
							label={ label }
							help={ proves( service ) }
							placeholder={ placeholder }
							{ ...s.bind( key ) }
						/>
					) ) }
				</Grid>
			</Advanced>
		</SettingsForm>
	);
}
