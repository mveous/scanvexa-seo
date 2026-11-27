/**
 * Data sharing: where data can go, opt-outs per data type, and the log of
 * outbound requests.
 */
import { __, _n, sprintf } from '@wordpress/i18n';

import { api, useAction, useFetch } from '../../../api';
import { useToast } from '../../../components/toasts';
import { Badge, Chip, ConfirmButton, DataTable, Empty, ErrorBox, Loading } from '../../../components/ui';
import { SettingsForm, useSection } from '../useSection';
import { Rows, Section, StatusBanner, TabPage, ToggleRow } from '../tabkit';

function Destinations( { rows } ) {
	return (
		<Section
			icon="shield"
			title={ __( 'Where your data can go', 'scanvexa-seo' ) }
			help={ __( 'Scans, the sitemap, schema, llms.txt, breadcrumbs and the AI-search readiness checks run entirely on your server. The only requests Scanvexa SEO makes to outside services are to the AI provider you configure, and only when you use an AI feature or save an API key. Nothing is sent to Scanvexa.', 'scanvexa-seo' ) }
		>
			<DataTable
				rows={ rows.map( ( row, index ) => ( { ...row, id: index } ) ) }
				columns={ [
					{ key: 'label', label: __( 'Service', 'scanvexa-seo' ), render: ( row ) => <strong>{ row.label }</strong> },
					{ key: 'endpoint', label: __( 'Endpoint', 'scanvexa-seo' ), render: ( row ) => <code>{ row.endpoint }</code> },
					{ key: 'trigger', label: __( 'When', 'scanvexa-seo' ) },
					{
						key: 'data',
						label: __( 'What can be sent', 'scanvexa-seo' ),
						render: ( row ) => (
							<span className="scvx-tk-chips">
								{ row.data.map( ( item ) => (
									<Chip key={ item } tone="off">{ item }</Chip>
								) ) }
							</span>
						),
					},
					{ key: 'credentials', label: __( 'Credentials', 'scanvexa-seo' ) },
				] }
				empty={
					<Empty icon="shield" title={ __( 'No outside services', 'scanvexa-seo' ) }>
						{ __( 'Nothing can leave your server right now.', 'scanvexa-seo' ) }
					</Empty>
				}
			/>
		</Section>
	);
}

function RequestLog( { entries, total, onCleared } ) {
	const toast = useToast();
	const { run, busy } = useAction( () => api.del( 'privacy/log' ) );

	const clear = async () => {
		const done = await run();
		if ( done ) {
			toast.success( __( 'Log cleared.', 'scanvexa-seo' ) );
			onCleared();
		} else {
			toast.error( __( 'The log could not be cleared.', 'scanvexa-seo' ) );
		}
	};

	return (
		<Section
			icon="list"
			title={ __( 'Recent outbound requests', 'scanvexa-seo' ) }
			help={
				entries.length > 0
					? sprintf(
							/* translators: 1: entries shown, 2: entries kept */
							_n( 'Showing %1$d of %2$d logged request.', 'Showing %1$d of %2$d logged requests.', total, 'scanvexa-seo' ),
							entries.length,
							total
					  )
					: undefined
			}
			actions={
				entries.length > 0 && (
					<ConfirmButton
						label={ __( 'Clear log', 'scanvexa-seo' ) }
						confirmLabel={ __( 'Yes, clear the log', 'scanvexa-seo' ) }
						busy={ busy }
						onConfirm={ clear }
					/>
				)
			}
		>
			{ entries.length === 0 ? (
				<Empty icon="check" title={ __( 'Nothing has been sent yet', 'scanvexa-seo' ) }>
					{ __( 'When Scanvexa SEO contacts an outside service, each request is listed here.', 'scanvexa-seo' ) }
				</Empty>
			) : (
				<DataTable
					rows={ entries.map( ( entry, index ) => ( { ...entry, id: index } ) ) }
					columns={ [
						{ key: 'time', label: __( 'Time', 'scanvexa-seo' ) },
						{ key: 'service', label: __( 'Service', 'scanvexa-seo' ) },
						{ key: 'endpoint', label: __( 'Endpoint', 'scanvexa-seo' ), render: ( row ) => <code>{ row.endpoint }</code> },
						{ key: 'purpose', label: __( 'Purpose', 'scanvexa-seo' ) },
						{
							key: 'sent',
							label: __( 'Data sent (characters)', 'scanvexa-seo' ),
							render: ( row ) => ( row.sent.length ? row.sent.join( ', ' ) : __( 'No site data (credentials only)', 'scanvexa-seo' ) ),
						},
						{
							key: 'omitted',
							label: __( 'Left out (opted out)', 'scanvexa-seo' ),
							render: ( row ) => ( row.omitted.length ? row.omitted.join( ', ' ) : '—' ),
						},
						{
							key: 'ok',
							label: __( 'Result', 'scanvexa-seo' ),
							render: ( row ) =>
								row.ok ? (
									<Badge tone="ok">{ __( 'OK', 'scanvexa-seo' ) }</Badge>
								) : (
									/* translators: %s: error code */
									<Badge tone="warn">{ sprintf( __( 'Error (%s)', 'scanvexa-seo' ), row.error_code ) }</Badge>
								),
						},
					] }
				/>
			) }
		</Section>
	);
}

export default function Tab() {
	const s = useSection( 'privacy' );
	const info = useFetch( 'privacy' );
	const excluded = s.values?.ai_exclude || [];
	const dataTypes = info.data?.data_types || [];

	const toggleType = ( id, on ) => s.setValue( 'ai_exclude', on ? [ ...excluded, id ] : excluded.filter( ( x ) => x !== id ) );

	return (
		<TabPage>
			<StatusBanner
				tone="ok"
				icon="lock"
				title={ __( 'Nothing is sent to Scanvexa', 'scanvexa-seo' ) }
				text={ __( 'Only the AI provider you configure can receive data, and only when you use an AI feature or save an API key.', 'scanvexa-seo' ) }
			/>

			{ info.loading && ! info.data && <Loading /> }
			{ info.error && <ErrorBox message={ info.error } onRetry={ info.reload } /> }
			{ info.data && <Destinations rows={ info.data.destinations } /> }

			<SettingsForm state={ s }>
				<Section
					icon="eye"
					title={ __( 'Opt out of sending', 'scanvexa-seo' ) }
					help={ __( 'Switch a data type on to stop it being included in requests to AI providers. Nothing is switched on by default, so existing behavior is unchanged. AI results may be less accurate without the data.', 'scanvexa-seo' ) }
				>
					{ dataTypes.length === 0 && info.loading && <Loading inline /> }
					<div className="scvx-tk-rows scvx-tk-rows--grid">
						{ dataTypes.map( ( type ) => (
							<ToggleRow
								key={ type.id }
								label={
									<>
										{ type.label }
										{ type.personal && (
											<>
												{ ' ' }
												<Badge tone="warn">{ __( 'Personal data', 'scanvexa-seo' ) }</Badge>
											</>
										) }
									</>
								}
								help={ type.description }
								checked={ excluded.includes( type.id ) }
								onChange={ ( on ) => toggleType( type.id, on ) }
							/>
						) ) }
					</div>
					<p className="scvx-tk-hint">
						{ __( 'Prompts written by add-ons rather than by Scanvexa SEO itself cannot be filtered field by field; they are logged as “unclassified”.', 'scanvexa-seo' ) }
					</p>
				</Section>

				<Section
					icon="clock"
					title={ __( 'Request log', 'scanvexa-seo' ) }
					help={ __( 'A local record of what was sent, so you can check it at any time.', 'scanvexa-seo' ) }
				>
					<Rows>
						<ToggleRow
							label={ __( 'Keep a log of outbound requests', 'scanvexa-seo' ) }
							help={ __( 'The log records the time, endpoint, purpose, outcome and the size of each data type sent. It never stores page content, prompts, API keys, URLs, author names or user IDs. The latest 200 entries from the last 30 days are kept.', 'scanvexa-seo' ) }
							{ ...s.bindToggle( 'log_enabled' ) }
						/>
					</Rows>
				</Section>
			</SettingsForm>

			{ info.data && <RequestLog entries={ info.data.entries } total={ info.data.total } onCleared={ info.reload } /> }
		</TabPage>
	);
}
