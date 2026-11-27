/**
 * AI assistants: expose SEO abilities to AI assistants (WordPress Abilities
 * API). Talks to scvx/v1/abilities (option scvx_abilities).
 */
import { __ } from '@wordpress/i18n';

import { Badge, Chip, DataTable, Empty } from '../../../components/ui';
import { SettingsForm } from '../useSection';
import { Rows, Section, StatusBanner, TabPage, ToggleRow, useModuleSection } from '../tabkit';

export default function Tab() {
	const s = useModuleSection( 'abilities' );
	const v = s.values || {};
	const rows = s.payload?.rows || [];
	const saved = s.payload?.values || {};
	const hasApi = s.payload ? !! s.payload.has_api : true;

	return (
		<TabPage>
			{ s.payload && (
				<StatusBanner
					tone={ ! hasApi ? 'warn' : saved.enabled ? 'ok' : 'off' }
					icon="bolt"
					title={
						! hasApi
							? __( 'Abilities API not available', 'scanvexa-seo' )
							: saved.enabled
							? __( 'AI assistants can read your SEO data', 'scanvexa-seo' )
							: __( 'Not exposed to AI assistants', 'scanvexa-seo' )
					}
					text={
						! hasApi
							? __( 'This version of WordPress does not include the Abilities API, so nothing is exposed. The settings below take effect after you update WordPress.', 'scanvexa-seo' )
							: __( 'Every ability checks the signed-in user’s permissions first.', 'scanvexa-seo' )
					}
				>
					<Chip tone={ hasApi ? 'ok' : 'warn' } icon={ hasApi ? 'check' : 'alert' }>
						{ hasApi ? __( 'API available', 'scanvexa-seo' ) : __( 'API missing', 'scanvexa-seo' ) }
					</Chip>
					<Chip tone={ saved.enabled ? 'ok' : 'off' }>{ saved.enabled ? __( 'Read access on', 'scanvexa-seo' ) : __( 'Read access off', 'scanvexa-seo' ) }</Chip>
					<Chip tone={ saved.allow_writes ? 'warn' : 'off' }>{ saved.allow_writes ? __( 'Writes allowed', 'scanvexa-seo' ) : __( 'Read-only', 'scanvexa-seo' ) }</Chip>
				</StatusBanner>
			) }

			<SettingsForm state={ s }>
				<Section
					icon="bolt"
					title={ __( 'Abilities for AI assistants', 'scanvexa-seo' ) }
					help={ __( 'WordPress can publish a list of things an AI assistant (for example one connected over MCP) is allowed to do on your site. Turning this on lists the Scanvexa SEO abilities below. An assistant can only use them when it is signed in as a WordPress user, and every ability checks that user’s permissions first.', 'scanvexa-seo' ) }
				>
					<Rows>
						<ToggleRow
							label={ __( 'Expose SEO abilities to AI assistants', 'scanvexa-seo' ) }
							help={ __( 'Read-only: health score, issues, post SEO fields, redirects, 404 log and AI-search readiness.', 'scanvexa-seo' ) }
							checked={ !! v.enabled }
							onChange={ ( on ) => {
								s.setValue( 'enabled', on );
								if ( ! on ) {
									s.setValue( 'allow_writes', false );
								}
							} }
						/>
						<ToggleRow
							label={ __( 'Also allow AI assistants to change post SEO fields', 'scanvexa-seo' ) }
							help={ __( 'Lets a signed-in user who can edit a post update its SEO title, description, focus keyword, noindex and canonical URL through an assistant. Off by default. Needs the option above.', 'scanvexa-seo' ) }
							checked={ !! v.allow_writes }
							disabled={ ! v.enabled }
							onChange={ ( on ) => s.setValue( 'allow_writes', on ) }
						/>
					</Rows>
				</Section>
			</SettingsForm>

			{ s.payload && (
				<Section
					icon="list"
					title={ __( 'What is exposed, and to whom', 'scanvexa-seo' ) }
					help={ __( 'API keys, passwords, tokens and Google connection details are never included. Nothing is sent anywhere until an authorised assistant asks for it, and then the data goes to whichever AI service that assistant uses.', 'scanvexa-seo' ) }
				>
					<DataTable
						rows={ rows.map( ( row ) => ( { ...row, id: row.name } ) ) }
						columns={ [
							{ key: 'name', label: __( 'Ability', 'scanvexa-seo' ), render: ( row ) => <code>{ row.name }</code> },
							{ key: 'data', label: __( 'Data', 'scanvexa-seo' ) },
							{ key: 'who', label: __( 'Who can use it', 'scanvexa-seo' ) },
							{
								key: 'status',
								label: __( 'Status', 'scanvexa-seo' ),
								render: ( row ) => {
									const on = !! saved.enabled && ( ! row.write || !! saved.allow_writes );
									return <Badge tone={ on ? 'ok' : 'off' }>{ on ? __( 'Exposed', 'scanvexa-seo' ) : __( 'Not exposed', 'scanvexa-seo' ) }</Badge>;
								},
							},
						] }
						empty={
							<Empty icon="bolt" title={ __( 'No abilities registered', 'scanvexa-seo' ) }>
								{ __( 'Abilities appear here once the feature is available on this site.', 'scanvexa-seo' ) }
							</Empty>
						}
					/>
				</Section>
			) }
		</TabPage>
	);
}
