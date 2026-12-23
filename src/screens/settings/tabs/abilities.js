/**
 * AI assistants: expose SEO abilities to AI assistants (WordPress Abilities
 * API). Talks to scvx/v1/abilities (option scvx_abilities).
 */
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { Badge, Button, Chip, DataTable, Empty } from '../../../components/ui';
import { api } from '../../../api';
import { SettingsForm } from '../useSection';
import {
	CodePanel,
	Rows,
	Section,
	StatusBanner,
	TabPage,
	ToggleRow,
	useModuleSection,
} from '../tabkit';

/** Issue, copy and revoke the site's scoped MCP credential. */
function ConnectSteps( { mcp, enabled, writes } ) {
	const [ credential, setCredential ] = useState( null );
	const [ allowWrite, setAllowWrite ] = useState( false );
	const [ token, setToken ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ copied, setCopied ] = useState( false );
	const [ error, setError ] = useState( '' );
	const current = credential ?? mcp.credential;
	const expires = current.expires_at ? new Date( current.expires_at * 1000 ) : null;
	const active = expires && expires.getTime() > Date.now();
	const example = JSON.stringify(
		{
			mcpServers: {
				scanvexa: {
					type: 'http',
					url: mcp.url,
					headers: { Authorization: 'Bearer ' + ( token || 'YOUR_SCANVEXA_TOKEN' ) },
				},
			},
		},
		null,
		2
	);

	const changeCredential = async ( revoke ) => {
		setBusy( true );
		setError( '' );
		setCopied( false );
		try {
			if ( revoke ) {
				setCredential( await api.del( 'abilities/mcp-credential' ) );
				setToken( '' );
			} else {
				const result = await api.post( 'abilities/mcp-credential', {
					allow_write: writes && allowWrite,
				} );
				setCredential( result.credential );
				setToken( result.token );
			}
		} catch ( err ) {
			setError( err.message );
		} finally {
			setBusy( false );
		}
	};

	const copy = async () => {
		setError( '' );
		try {
			await window.navigator.clipboard.writeText( example );
			setCopied( true );
		} catch {
			setError( __( 'Could not copy the configuration. Select and copy it below.', 'scanvexa-seo' ) );
		}
	};

	return (
		<>
			{ ! mcp.secure && <p>{ __( 'HTTPS is required for MCP connections on this site.', 'scanvexa-seo' ) }</p> }
			{ expires && (
				<p role="status">
					{ active
						? sprintf(
								/* translators: %s: expiration date and time. */
								__( 'Connection expires %s.', 'scanvexa-seo' ),
								expires.toLocaleString()
						  )
						: __( 'The connection has expired.', 'scanvexa-seo' ) }{ ' ' }
					{ current.allow_write && writes
						? __( 'Read and write.', 'scanvexa-seo' )
						: __( 'Read-only.', 'scanvexa-seo' ) }
				</p>
			) }
			{ enabled && mcp.secure && writes && (
				<Rows>
					<ToggleRow
						label={ __( 'Allow SEO changes with the new token', 'scanvexa-seo' ) }
						checked={ allowWrite }
						disabled={ busy }
						onChange={ setAllowWrite }
					/>
				</Rows>
			) }
			{ ( ( enabled && mcp.secure ) || expires ) && (
				<div className="scvx-tk-actions">
					{ enabled && mcp.secure && (
						<Button type="button" disabled={ busy } onClick={ () => changeCredential( false ) }>
							{ active ? __( 'Rotate token', 'scanvexa-seo' ) : __( 'Create token', 'scanvexa-seo' ) }
						</Button>
					) }
					{ expires && (
						<Button type="button" danger disabled={ busy } onClick={ () => changeCredential( true ) }>
							{ __( 'Revoke token', 'scanvexa-seo' ) }
						</Button>
					) }
				</div>
			) }
			{ error && <p role="alert">{ error }</p> }
			{ enabled && ( token || active ) && (
				<>
					{ token && <p>{ __( 'Copy this token now. It is shown once and expires after 30 days.', 'scanvexa-seo' ) }</p> }
					<p>{ __( 'Add this server entry to the mcpServers section of your Claude Code .mcp.json file. Keep the token out of shared files and version control.', 'scanvexa-seo' ) }</p>
					<CodePanel title={ __( 'Claude Code configuration', 'scanvexa-seo' ) }>
						{ example }
					</CodePanel>
					<Button type="button" onClick={ copy }>
						{ copied ? __( 'Copied', 'scanvexa-seo' ) : __( 'Copy configuration', 'scanvexa-seo' ) }
					</Button>
				</>
			) }
		</>
	);
}
/** Everything about AI assistants and MCP, driven by a useModuleSection( 'abilities' ) state. Rendered inside a form by the caller. */
function AssistantSections( { s } ) {
	const v = s.values || {};
	const rows = s.payload?.rows || [];
	const saved = s.payload?.values || {};
	const hasApi = s.payload ? !! s.payload.has_api : true;

	return (
		<>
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
							? __(
									'This version of WordPress does not include the Abilities API, so nothing is exposed. The settings below take effect after you update WordPress.',
									'scanvexa-seo'
							  )
							: __(
									'Every ability checks the signed-in user’s permissions first.',
									'scanvexa-seo'
							  )
					}
				>
					<Chip tone={ hasApi ? 'ok' : 'warn' } icon={ hasApi ? 'check' : 'alert' }>
						{ hasApi
							? __( 'API available', 'scanvexa-seo' )
							: __( 'API missing', 'scanvexa-seo' ) }
					</Chip>
					<Chip tone={ saved.enabled ? 'ok' : 'off' }>
						{ saved.enabled
							? __( 'Read access on', 'scanvexa-seo' )
							: __( 'Read access off', 'scanvexa-seo' ) }
					</Chip>
					<Chip tone={ saved.allow_writes ? 'warn' : 'off' }>
						{ saved.allow_writes
							? __( 'Writes allowed', 'scanvexa-seo' )
							: __( 'Read-only', 'scanvexa-seo' ) }
					</Chip>
				</StatusBanner>
			) }

			<Section
				icon="bolt"
				title={ __( 'Abilities for AI assistants', 'scanvexa-seo' ) }
				help={ __(
					'WordPress can publish a list of things an AI assistant (for example one connected over MCP) is allowed to do on your site. Turning this on lists the Scanvexa SEO abilities below. An assistant can only use them when it is signed in as a WordPress user, and every ability checks that user’s permissions first.',
					'scanvexa-seo'
				) }
			>
				<Rows>
					<ToggleRow
						label={ __( 'Expose SEO abilities to AI assistants', 'scanvexa-seo' ) }
						help={ __(
							'Read-only: health score, issues, post SEO fields and post text.',
							'scanvexa-seo'
						) }
						checked={ !! v.enabled }
						onChange={ ( on ) => {
							s.setValue( 'enabled', on );
							if ( ! on ) {
								s.setValue( 'allow_writes', false );
							}
						} }
					/>
					<ToggleRow
						label={ __(
							'Also allow AI assistants to make SEO changes',
							'scanvexa-seo'
						) }
						help={ __(
							'Lets a signed-in user update the SEO title, description, focus keyword, noindex and canonical URL and dismiss issues through an assistant. Off by default. Needs the option above.',
							'scanvexa-seo'
						) }
						checked={ !! v.allow_writes }
						disabled={ ! v.enabled }
						onChange={ ( on ) => s.setValue( 'allow_writes', on ) }
					/>
				</Rows>
			</Section>

			{ s.payload && (
				<Section
					icon="bolt"
					title={ __( 'Connect Claude Code (MCP)', 'scanvexa-seo' ) }
					help={ __(
						'Save the MCP setting, then create a token scoped to this connection. Creating a new token revokes the previous one. If you connected with a WordPress application password, update your client to use this token.',
						'scanvexa-seo'
					) }
				>
					<Rows>
						<ToggleRow
							label={ __( 'Turn on the MCP connection', 'scanvexa-seo' ) }
							help={ __(
								'Enables the endpoint for clients with a Scanvexa MCP token. Save this setting before creating a token.',
								'scanvexa-seo'
							) }
							checked={ !! v.mcp_enabled }
							disabled={ ! v.enabled }
							onChange={ ( on ) => s.setValue( 'mcp_enabled', on ) }
						/>
					</Rows>
					{ s.payload.mcp && (
						<ConnectSteps
							mcp={ s.payload.mcp }
							enabled={ !! saved.mcp_enabled }
							writes={ !! saved.allow_writes }
						/>
					) }
				</Section>
			) }

			{ s.payload && (
				<Section
					icon="list"
					title={ __( 'What is exposed, and to whom', 'scanvexa-seo' ) }
					help={ __(
						'API keys, passwords, tokens and Google connection details are never included. Nothing is sent anywhere until an authorised assistant asks for it, and then the data goes to whichever AI service that assistant uses.',
						'scanvexa-seo'
					) }
				>
					<DataTable
						rows={ rows.map( ( row ) => ( { ...row, id: row.name } ) ) }
						columns={ [
							{
								key: 'name',
								label: __( 'Ability', 'scanvexa-seo' ),
								render: ( row ) => <code>{ row.name }</code>,
							},
							{ key: 'data', label: __( 'Data', 'scanvexa-seo' ) },
							{ key: 'who', label: __( 'Who can use it', 'scanvexa-seo' ) },
							{
								key: 'status',
								label: __( 'Status', 'scanvexa-seo' ),
								render: ( row ) => {
									const on =
										!! saved.enabled &&
										( ! row.write || !! saved.allow_writes );
									return (
										<Badge tone={ on ? 'ok' : 'off' }>
											{ on
												? __( 'Exposed', 'scanvexa-seo' )
												: __( 'Not exposed', 'scanvexa-seo' ) }
										</Badge>
									);
								},
							},
						] }
						empty={
							<Empty
								icon="bolt"
								title={ __( 'No abilities registered', 'scanvexa-seo' ) }
							>
								{ __(
									'Abilities appear here once the feature is available on this site.',
									'scanvexa-seo'
								) }
							</Empty>
						}
					/>
				</Section>
			) }
		</>
	);
}

export default function Tab() {
	const s = useModuleSection( 'abilities' );
	return (
		<TabPage>
			<SettingsForm state={ s }>
				<AssistantSections s={ s } />
			</SettingsForm>
		</TabPage>
	);
}
