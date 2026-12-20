/** Site connections: webmaster tool verification codes (output on the home page only). */
import { __ } from '@wordpress/i18n';

import { TextField } from '../../../components/ui';
import { SettingsForm, useSection } from '../useSection';
import { Grid, Panel, Tile } from '../yoast/panel';

const MAIN = [
	[ 'verify_google', __( 'Google Search Console', 'scanvexa-seo' ) ],
	[ 'verify_bing', __( 'Bing Webmaster Tools', 'scanvexa-seo' ) ],
];
const OTHER = [
	[ 'verify_ahrefs', __( 'Ahrefs Webmaster Tools', 'scanvexa-seo' ) ],
	[ 'verify_pinterest', __( 'Pinterest', 'scanvexa-seo' ) ],
	[ 'verify_baidu', __( 'Baidu Webmaster Tools', 'scanvexa-seo' ) ],
	[ 'verify_yandex', __( 'Yandex Webmaster Tools', 'scanvexa-seo' ) ],
];

export default function SiteConnections() {
	const s = useSection( 'output' );
	const placeholder = __( 'Verification code or <meta> tag', 'scanvexa-seo' );

	return (
		<SettingsForm state={ s }>
			<Panel
				lead
				title={ __( 'Site connections', 'scanvexa-seo' ) }
				description={ __(
					'Paste the verification code, or the whole <meta> tag, that each service gives you. Scanvexa adds it to your home page only.',
					'scanvexa-seo'
				) }
			>
				<Grid>
					{ MAIN.map( ( [ key, label ] ) => (
						<Tile key={ key } className="scvx-gp-verify">
							<span className="scvx-gp-verify__tag">
								{ __( 'Recommended', 'scanvexa-seo' ) }
							</span>
							<TextField
								label={ label }
								placeholder={ placeholder }
								{ ...s.bind( key ) }
							/>
						</Tile>
					) ) }
				</Grid>
			</Panel>

			<Panel
				title={ __( 'Other webmaster & social verifications', 'scanvexa-seo' ) }
				description={ __(
					'Optional codes for other search engines and tools.',
					'scanvexa-seo'
				) }
			>
				<Grid>
					{ OTHER.map( ( [ key, label ] ) => (
						<TextField
							key={ key }
							label={ label }
							placeholder={ placeholder }
							{ ...s.bind( key ) }
						/>
					) ) }
				</Grid>
			</Panel>
		</SettingsForm>
	);
}
