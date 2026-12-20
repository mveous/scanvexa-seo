/**
 * AI assistants: expose SEO abilities to AI assistants (WordPress Abilities
 * API). Talks to scvx/v1/abilities (option scvx_abilities).
 */
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { Badge, Button, Chip, DataTable, Empty, TextField } from '../../../components/ui';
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

/** Steps and a ready-to-run command for Claude Code. The password is only used in this browser to build the command. */
function ConnectSteps( { mcp, writes } ) {
	const [ user, setUser ] = useState( mcp.username || '' );
	const [ password, setPassword ] = useState( '' );
	const [ copied, setCopied ] = useState( false );
	const token =
		user && password
			? window.btoa(
					unescape(
						encodeURIComponent( `${ user }:${ password.replace( /\s+/g, '' ) }` )
					)
			  )
			: '';
	const command = `claude mcp add --transport http scanvexa ${
		mcp.url
	} --header "Authorization: Basic ${ token || '<paste-your-token-here>' }"`;

	const copy = async () => {
		try {
			await window.navigator.clipboard.writeText( command );
			setCopied( true );
			window.setTimeout( () => setCopied( false ), 2000 );
		} catch ( e ) {
			setCopied( false );
		}
	};

	return (
		<ol className="scvx-tk-steps">
			<li>
				<strong>{ __( 'Create an application password.', 'scanvexa-seo' ) }</strong>{ ' ' }
				{ mcp.passwords_ok ? (
					<a href={ mcp.profile_url }>{ __( 'Open your profile', 'scanvexa-seo' ) }</a>
				) : (
					__(
						'Application passwords are not available on this site (WordPress needs HTTPS for them).',
						'scanvexa-seo'
					)
				) }{ ' ' }
				{ __(
					'Name it "Claude Code" and copy the password WordPress shows once.',
					'scanvexa-seo'
				) }
			</li>
			<li>
				<strong>{ __( 'Build your command.', 'scanvexa-seo' ) }</strong>{ ' ' }
				{ __(
					'Paste the password below. It stays in this page and is never saved or sent anywhere; it is only used to build the command.',
					'scanvexa-seo'
				) }
				<div className="scvx-tk-grid">
					<TextField
						label={ __( 'WordPress username', 'scanvexa-seo' ) }
						value={ user }
						onChange={ setUser }
						autoComplete="off"
					/>
					<TextField
						label={ __( 'Application password', 'scanvexa-seo' ) }
						type="password"
						value={ password }
						onChange={ setPassword }
						autoComplete="new-password"
					/>
				</div>
			</li>
			<li>
				<strong>{ __( 'Run it in your terminal.', 'scanvexa-seo' ) }</strong>
				<CodePanel
					title={ __( 'Terminal', 'scanvexa-seo' ) }
					label={ __( 'Command to connect Claude Code', 'scanvexa-seo' ) }
				>
					{ command }
				</CodePanel>
				<Button onClick={ copy }>
					{ copied
						? __( 'Copied', 'scanvexa-seo' )
						: __( 'Copy command', 'scanvexa-seo' ) }
				</Button>
			</li>
			<li>
				<strong>{ __( 'Ask Claude to fix your SEO.', 'scanvexa-seo' ) }</strong>{ ' ' }
				{ __(
					'In Claude Code type /mcp to check the connection, then for example: "Fix the open SEO issues on my site."',
					'scanvexa-seo'
				) }{ ' ' }
				{ writes
					? __(
							'Claude can apply SEO titles, descriptions, redirects and dismissals because writes are allowed above.',
							'scanvexa-seo'
					  )
					: __(
							'Claude can only read and suggest until you also allow changes above.',
							'scanvexa-seo'
					  ) }
			</li>
		</ol>
	);
}

/** Everything about AI assistants and MCP, driven by a useModuleSection( 'abilities' ) state. Rendered inside a form by the caller. */
export function AssistantSections( { s } ) {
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
							'Read-only: health score, issues, post SEO fields, redirects, 404 log and AI-search readiness.',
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
							'Lets a signed-in user update the SEO title, description, focus keyword, noindex and canonical URL, add redirects and dismiss issues through an assistant. Off by default. Needs the option above.',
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
						'MCP lets Claude Code connect to this site, read your SEO issues and write the fixes with AI. It signs in as you with an application password, so it can only do what your account is allowed to do. Save the toggle first.',
						'scanvexa-seo'
					) }
				>
					<Rows>
						<ToggleRow
							label={ __( 'Turn on the MCP connection', 'scanvexa-seo' ) }
							help={ __(
								'Adds a private endpoint that only signed-in users can use. Off by default. Needs "Expose SEO abilities" above.',
								'scanvexa-seo'
							) }
							checked={ !! v.mcp_enabled }
							disabled={ ! v.enabled }
							onChange={ ( on ) => s.setValue( 'mcp_enabled', on ) }
						/>
					</Rows>
					{ saved.mcp_enabled && s.payload.mcp && (
						<ConnectSteps mcp={ s.payload.mcp } writes={ !! saved.allow_writes } />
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
