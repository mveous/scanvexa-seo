/**
 * General tab: status strip + site type + notices.
 */
import { __, sprintf } from '@wordpress/i18n';

import { useFetch } from '../../../api';
import { adminUrl } from '../../../app/router';
import { Icon } from '../../../components/icons';
import { SelectField } from '../../../components/ui';
import { SettingsCard, ToggleRow } from '../parts';
import { SettingsForm, useSection } from '../useSection';

const tabUrl = ( tab ) => adminUrl( 'scanvexa-seo-settings', { tab } );

function StatusPill( { state, icon, text, tab } ) {
	return (
		<li>
			<a className={ `scvx-st-pill scvx-st-pill--${ state }` } href={ tabUrl( tab ) }>
				<Icon name={ icon } size={ 14 } />
				{ text }
			</a>
		</li>
	);
}

function StatusStrip() {
	const { data, loading } = useFetch( 'status' );
	if ( loading || ! data ) {
		return null;
	}
	const on = ( flag, yes, no ) => ( flag ? yes : no );
	return (
		<SettingsCard icon="bolt" title={ __( 'Status overview', 'scanvexa-seo' ) } description={ __( 'What is switched on right now. Select a chip to change it.', 'scanvexa-seo' ) }>
			<ul className="scvx-st-status" aria-label={ __( 'Status overview', 'scanvexa-seo' ) }>
				<StatusPill tab="ai" state={ on( data.ai, 'ok', 'off' ) } icon={ on( data.ai, 'check', 'sparkles' ) } text={ on( data.ai, __( 'AI provider connected', 'scanvexa-seo' ), __( 'AI not connected', 'scanvexa-seo' ) ) } />
				<StatusPill tab="google" state={ on( data.google, 'ok', 'off' ) } icon={ on( data.google, 'check', 'globe' ) } text={ on( data.google, __( 'Google connected', 'scanvexa-seo' ), __( 'Google not connected', 'scanvexa-seo' ) ) } />
				<StatusPill tab="sitemap" state={ on( data.sitemap, 'ok', 'off' ) } icon={ on( data.sitemap, 'check', 'list' ) } text={ on( data.sitemap, __( 'Sitemap on', 'scanvexa-seo' ), __( 'Sitemap off', 'scanvexa-seo' ) ) } />
				<StatusPill
					tab={ data.schema ? 'schema' : 'compatibility' }
					state={ on( data.schema, 'ok', 'warn' ) }
					icon={ on( data.schema, 'check', 'alert' ) }
					text={ on( data.schema, __( 'Schema on', 'scanvexa-seo' ), __( 'Schema handled by another plugin', 'scanvexa-seo' ) ) }
				/>
				<StatusPill
					tab="privacy"
					state={ data.sharing_off > 0 ? 'ok' : 'off' }
					icon="shield"
					text={ sprintf(
						/* translators: 1: number of data types switched off for AI, 2: total number of data types */
						__( 'Data sharing: %1$d of %2$d types switched off', 'scanvexa-seo' ),
						data.sharing_off,
						data.sharing_total
					) }
				/>
			</ul>
		</SettingsCard>
	);
}

export default function GeneralTab() {
	const s = useSection( 'general' );

	return (
		<>
			<div className="scvx-st-stack scvx-st-lead">
				<StatusStrip />
			</div>
			<SettingsForm state={ s }>
				<SettingsCard icon="globe" title={ __( 'Your site', 'scanvexa-seo' ) } description={ __( 'Helps AI tailor recommendations and schema types to your site.', 'scanvexa-seo' ) }>
					<SelectField
						label={ __( 'What kind of website is this?', 'scanvexa-seo' ) }
						options={ [
							{ value: 'blog', label: __( 'Blog', 'scanvexa-seo' ) },
							{ value: 'business', label: __( 'Business website', 'scanvexa-seo' ) },
							{ value: 'ecommerce', label: __( 'Online store', 'scanvexa-seo' ) },
							{ value: 'portfolio', label: __( 'Portfolio', 'scanvexa-seo' ) },
							{ value: 'news', label: __( 'News / publisher', 'scanvexa-seo' ) },
							{ value: 'local', label: __( 'Local business', 'scanvexa-seo' ) },
						] }
						{ ...s.bind( 'site_type' ) }
					/>
				</SettingsCard>
				<SettingsCard icon="info" title={ __( 'Notices', 'scanvexa-seo' ) } description={ __( 'Keep the dashboard quiet.', 'scanvexa-seo' ) }>
					<ToggleRow
						label={ __( 'Hide notices about other active SEO plugins', 'scanvexa-seo' ) }
						help={ __( 'Turn this on if you run another SEO plugin on purpose.', 'scanvexa-seo' ) }
						{ ...s.bindToggle( 'disable_seo_plugin_notices' ) }
					/>
				</SettingsCard>
			</SettingsForm>
		</>
	);
}
