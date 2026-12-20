/** Media pages: attachment pages. */
import { __ } from '@wordpress/i18n';

import { Badge } from '../../../components/ui';
import { DashIcon } from '../../../components/icons';
import { SettingsForm, useSection } from '../useSection';
import { Panel, Tile } from '../yoast/panel';
import { HeadSwitch } from '../yoast/appearance';

export default function MediaPages() {
	const s = useSection( 'titles' );
	const redirect = !! s.values?.redirect_attachments;
	return (
		<SettingsForm state={ s }>
			<Panel
				lead
				title={ __( 'Media pages', 'scanvexa-seo' ) }
				description={ __(
					'When you upload media, WordPress creates a page for each file. Most sites do not need these pages: they hold little more than the file and compete with your real content.',
					'scanvexa-seo'
				) }
				actions={
					<HeadSwitch
						label={ __( 'Enable media pages', 'scanvexa-seo' ) }
						checked={ ! redirect }
						onChange={ ( on ) => s.setValue( 'redirect_attachments', ! on ) }
					/>
				}
			>
				<div className="scvx-gp-badges">
					<Badge tone="off">{ __( 'Recommended: off', 'scanvexa-seo' ) }</Badge>
				</div>
				<Tile className={ `scvx-gp-state${ redirect ? ' is-on' : '' }` }>
					<DashIcon name={ redirect ? 'yes-alt' : 'info-outline' } size={ 20 } />
					<div>
						<p className="scvx-gp-state__title">
							{ redirect
								? __( '301 redirect is active', 'scanvexa-seo' )
								: __( 'Media pages are public', 'scanvexa-seo' ) }
						</p>
						<p className="scvx-gp__desc">
							{ redirect
								? __(
										'Each attachment page redirects to the post it was uploaded to. Files that were not uploaded to a post keep their page.',
										'scanvexa-seo'
								  )
								: __(
										'Every uploaded file has its own page that search engines can find and index.',
										'scanvexa-seo'
								  ) }
						</p>
					</div>
				</Tile>
			</Panel>
		</SettingsForm>
	);
}
