/**
 * Advanced: background scan schedule, allowed hours, throttling, cron status
 * and data removal on uninstall.
 */
import { __, _n, sprintf } from '@wordpress/i18n';

import { useFetch } from '../../../api';
import { Chip, Loading, SelectField, TextField } from '../../../components/ui';
import { SettingsForm, useSection } from '../useSection';
import { Advanced, FieldGrid, KeyValues, Rows, Section, TabPage, ToggleRow } from '../tabkit';

function lastRunText( last ) {
	if ( ! last ) {
		return __( 'No background run yet.', 'scanvexa-seo' );
	}
	if ( last.outcome === 'paused' ) {
		const reasons = {
			outside_window: __( 'outside the allowed hours', 'scanvexa-seo' ),
			cron_unreliable: __( 'WP-Cron was running late', 'scanvexa-seo' ),
			server_load: __( 'server load above the limit', 'scanvexa-seo' ),
		};
		/* translators: 1: date/time, 2: pause reason */
		return sprintf( __( '%1$s — paused (%2$s)', 'scanvexa-seo' ), last.at, reasons[ last.reason ] || last.reason );
	}
	if ( last.outcome === 'ran' ) {
		/* translators: 1: date/time, 2: posts scanned, 3: posts remaining */
		return sprintf( __( '%1$s — scanned %2$d posts, %3$d remaining', 'scanvexa-seo' ), last.at, last.processed, last.remaining );
	}
	if ( last.outcome === 'locked' ) {
		/* translators: %s: date/time */
		return sprintf( __( '%s — skipped, another scan batch was already running', 'scanvexa-seo' ), last.at );
	}
	/* translators: %s: date/time */
	return sprintf( __( '%s — nothing to do', 'scanvexa-seo' ), last.at );
}

function windowText( st ) {
	if ( ! st.window_enabled ) {
		return __( 'No time restriction.', 'scanvexa-seo' );
	}
	if ( st.window_open ) {
		/* translators: %s: date/time */
		return sprintf( __( 'Open now, closes %s.', 'scanvexa-seo' ), st.window_closes_at );
	}
	/* translators: %s: date/time */
	return sprintf( __( 'Closed. Next window opens %s.', 'scanvexa-seo' ), st.window_opens_at );
}

function Status() {
	const { data: st, loading, error } = useFetch( 'advanced/status' );

	if ( loading && ! st ) {
		return <Loading inline />;
	}
	if ( error || ! st ) {
		return <p className="scvx-tk-hint">{ error }</p>;
	}

	let load = null;
	if ( st.max_load > 0 ) {
		load =
			st.load === null
				? __( 'Not available on this host (the load limit is ignored).', 'scanvexa-seo' )
				: /* translators: 1: current load, 2: limit */ sprintf( __( '%1$s (limit %2$s)', 'scanvexa-seo' ), st.load.toFixed( 2 ), st.max_load.toFixed( 2 ) );
	}

	const rows = [
		[ __( 'Last run', 'scanvexa-seo' ), lastRunText( st.last_run ) ],
		[ __( 'Allowed hours', 'scanvexa-seo' ), windowText( st ) ],
		[ __( 'Next cron tick', 'scanvexa-seo' ), st.next_tick || '—' ],
	];
	if ( load ) {
		rows.push( [ __( 'Server load', 'scanvexa-seo' ), load ] );
	}

	return (
		<div className="scvx-tk-status">
			<div className="scvx-tk-chips">
				{ st.scan_in_progress ? (
					<Chip tone="warn" icon="refresh">
						{ sprintf(
							/* translators: %d: posts remaining */
							_n( '%d post remaining', '%d posts remaining', st.remaining, 'scanvexa-seo' ),
							st.remaining
						) }
					</Chip>
				) : (
					<Chip tone="off" icon="check">{ __( 'Scan queue idle', 'scanvexa-seo' ) }</Chip>
				) }
				{ st.cron_stalled && <Chip tone="warn" icon="alert">{ __( 'WP-Cron stalled', 'scanvexa-seo' ) }</Chip> }
				{ st.cron_disabled && <Chip tone="warn" icon="info">{ __( 'WP-Cron disabled', 'scanvexa-seo' ) }</Chip> }
			</div>
			<KeyValues rows={ rows } />
			{ st.cron_stalled && (
				<p className="scvx-tk-hint">
					<strong>{ __( 'WP-Cron looks stalled: the scheduled scan tick is overdue. Check that your site receives visits or set up a real cron job.', 'scanvexa-seo' ) }</strong>
				</p>
			) }
			{ st.cron_disabled && <p className="scvx-tk-hint">{ __( 'DISABLE_WP_CRON is set: make sure a server cron job calls wp-cron.php.', 'scanvexa-seo' ) }</p> }
		</div>
	);
}

export default function Tab() {
	const s = useSection( 'advanced' );
	const v = s.values || {};

	return (
		<TabPage>
			<SettingsForm state={ s }>
				<Section
					icon="refresh"
					title={ __( 'Background scans', 'scanvexa-seo' ) }
					help={ __( 'Scans run in small batches through WP-Cron, so they depend on your site receiving visits (or a real cron job). A scan in progress always finishes.', 'scanvexa-seo' ) }
				>
					<FieldGrid>
						<SelectField
							label={ __( 'Automatic scan schedule', 'scanvexa-seo' ) }
							help={ __( 'How often a full content scan starts on its own.', 'scanvexa-seo' ) }
							options={ [
								{ value: 'daily', label: __( 'Daily', 'scanvexa-seo' ) },
								{ value: 'weekly', label: __( 'Weekly', 'scanvexa-seo' ) },
								{ value: 'manual', label: __( 'Off (manual scans only)', 'scanvexa-seo' ) },
							] }
							{ ...s.bind( 'scan_frequency' ) }
						/>
						<Status />
					</FieldGrid>
				</Section>

				<Section
					icon="clock"
					title={ __( 'Scan window', 'scanvexa-seo' ) }
					help={ __( 'Keep heavy work away from your busiest hours.', 'scanvexa-seo' ) }
				>
					<Rows>
						<ToggleRow label={ __( 'Only run background scans during set hours', 'scanvexa-seo' ) } { ...s.bindToggle( 'window_enabled' ) } />
					</Rows>
					{ v.window_enabled && (
						<>
							<FieldGrid>
								<TextField type="time" label={ __( 'From', 'scanvexa-seo' ) } { ...s.bind( 'window_start' ) } />
								<TextField type="time" label={ __( 'To', 'scanvexa-seo' ) } { ...s.bind( 'window_end' ) } />
							</FieldGrid>
							<p className="scvx-tk-hint">
								{ __( 'Uses your WordPress timezone (Settings → General). A start later than the end spans midnight, e.g. 22:00–06:00. Manual scans are never restricted.', 'scanvexa-seo' ) }
							</p>
						</>
					) }
				</Section>

				<Section
					icon="bolt"
					title={ __( 'Limits per run', 'scanvexa-seo' ) }
					help={ __( 'A run stops at whichever limit is hit first and the next run continues from where it stopped.', 'scanvexa-seo' ) }
				>
					<FieldGrid>
						<TextField type="number" min={ 1 } max={ 500 } label={ __( 'Maximum posts per run', 'scanvexa-seo' ) } { ...s.bind( 'max_posts_per_run' ) } />
						<TextField type="number" min={ 0 } max={ 300 } label={ __( 'Maximum seconds per run (0 = no limit)', 'scanvexa-seo' ) } { ...s.bind( 'max_seconds_per_run' ) } />
					</FieldGrid>
					<Advanced title={ __( 'Server protection', 'scanvexa-seo' ) } defaultOpen={ !! v.pause_on_stalled_cron || Number( v.max_load ) > 0 }>
						<FieldGrid>
							<TextField
								type="number"
								min={ 0 }
								step={ 0.1 }
								label={ __( 'Pause when server load is above (0 = off)', 'scanvexa-seo' ) }
								help={ __( '1-minute load average. Ignored on hosts that do not report it.', 'scanvexa-seo' ) }
								{ ...s.bind( 'max_load' ) }
							/>
						</FieldGrid>
						<Rows>
							<ToggleRow
								label={ __( 'Pause a run when WP-Cron arrives much later than scheduled', 'scanvexa-seo' ) }
								help={ __( 'On low-traffic sites cron often fires late; enabling this may delay scans until it runs on time again.', 'scanvexa-seo' ) }
								{ ...s.bindToggle( 'pause_on_stalled_cron' ) }
							/>
						</Rows>
					</Advanced>
				</Section>

				<Section
					className="scvx-tk-danger"
					icon="trash"
					title={ __( 'Uninstall', 'scanvexa-seo' ) }
					help={ __( 'What happens to your data when the plugin is deleted.', 'scanvexa-seo' ) }
				>
					<Rows>
						<ToggleRow
							label={ __( 'Remove all plugin data when the plugin is deleted', 'scanvexa-seo' ) }
							help={ __( 'Deletes all scans, issues, activity history, redirects, AI usage records and SEO metadata. This cannot be undone.', 'scanvexa-seo' ) }
							{ ...s.bindToggle( 'remove_data_on_uninstall' ) }
						/>
					</Rows>
				</Section>
			</SettingsForm>
		</TabPage>
	);
}
