/**
 * Reports: admin bar menu, dashboard widget and the weekly email report.
 * Talks to scvx/v1/reports (option scvx_reports, same sanitiser as the classic form).
 */
import { __, sprintf } from '@wordpress/i18n';

import { api, useAction } from '../../../api';
import { useToast } from '../../../components/toasts';
import { Button, Chip, Notice, TextArea } from '../../../components/ui';
import { Icon } from '../../../components/icons';
import { SettingsForm } from '../useSection';
import { Rows, Section, StatusBanner, TabPage, ToggleRow, useModuleSection } from '../tabkit';

export default function Tab() {
	const s = useModuleSection( 'reports' );
	const toast = useToast();
	const test = useAction( () => api.post( 'reports/test' ) );
	const v = s.values || {};
	const saved = s.payload?.values || {};
	const max = s.payload?.max_emails || 5;

	const sendTest = async () => {
		if ( await test.run() ) {
			toast.success( __( 'Test email sent.', 'scanvexa-seo' ) );
		} else {
			toast.error(
				__(
					'The test email could not be sent. Check that WordPress can send email on this site.',
					'scanvexa-seo'
				)
			);
		}
	};

	const chip = ( on, label ) => (
		<Chip tone={ on ? 'ok' : 'off' } icon={ on ? 'check' : 'info' }>
			{ label }
		</Chip>
	);

	return (
		<TabPage>
			{ s.payload && (
				<StatusBanner
					tone="info"
					icon="chart"
					title={ __( 'Where your SEO score shows up', 'scanvexa-seo' ) }
					text={ __(
						'Keep your health score in view without opening the plugin.',
						'scanvexa-seo'
					) }
				>
					{ chip( !! saved.admin_bar, __( 'Admin bar', 'scanvexa-seo' ) ) }
					{ chip( !! saved.widget, __( 'Dashboard widget', 'scanvexa-seo' ) ) }
					{ chip( !! saved.email, __( 'Weekly email', 'scanvexa-seo' ) ) }
				</StatusBanner>
			) }

			<SettingsForm state={ s }>
				<Section
					icon="eye"
					title={ __( 'In WordPress', 'scanvexa-seo' ) }
					help={ __(
						'Quick views of your SEO health inside the admin.',
						'scanvexa-seo'
					) }
				>
					<Rows>
						<ToggleRow
							label={ __( 'Show the SEO menu in the admin bar', 'scanvexa-seo' ) }
							help={ __(
								'Shows your health score and quick links, and on the public site a shortcut to edit the SEO of the page you are viewing. Only people who can see the SEO dashboard get it.',
								'scanvexa-seo'
							) }
							checked={ !! v.admin_bar }
							onChange={ ( on ) => s.setValue( 'admin_bar', on ) }
						/>
						<ToggleRow
							label={ __(
								'Show the “SEO at a glance” widget on the WordPress Dashboard',
								'scanvexa-seo'
							) }
							checked={ !! v.widget }
							onChange={ ( on ) => s.setValue( 'widget', on ) }
						/>
					</Rows>
				</Section>

				<Section
					icon="mail"
					title={ __( 'Weekly email report', 'scanvexa-seo' ) }
					help={ __(
						'Off by default. The email contains your score and how it changed, new high-priority issues, the missing pages visitors hit most, and your most-used redirects. It never contains page content.',
						'scanvexa-seo'
					) }
				>
					<Rows>
						<ToggleRow
							label={ __( 'Send a weekly email report', 'scanvexa-seo' ) }
							checked={ !! v.email }
							onChange={ ( on ) => s.setValue( 'email', on ) }
						/>
					</Rows>
					{ v.email && (
						<TextArea
							label={ __( 'Send the report to', 'scanvexa-seo' ) }
							help={ sprintf(
								/* translators: %d: maximum number of email addresses */
								__(
									'One email address per line, up to %d. If you leave this empty, the site admin email is used.',
									'scanvexa-seo'
								),
								max
							) }
							rows={ 3 }
							value={ ( v.recipients || [] ).join( '\n' ) }
							onChange={ ( text ) =>
								s.setValue( 'recipients', text.split( /\r?\n/ ) )
							}
						/>
					) }
				</Section>
			</SettingsForm>

			{ s.values && (
				<Section
					icon="bolt"
					title={ __( 'Send a test email', 'scanvexa-seo' ) }
					help={ __(
						'Sends the report now to the saved addresses above, so you can see what it looks like. A test does not affect the “change since last report” comparison.',
						'scanvexa-seo'
					) }
				>
					{ s.dirty && (
						<Notice status="warning">
							{ __(
								'Save your changes first. The test goes to the saved addresses.',
								'scanvexa-seo'
							) }
						</Notice>
					) }
					<div>
						<Button
							loading={ test.busy }
							disabled={ s.dirty || test.busy }
							accessibleWhenDisabled
							onClick={ sendTest }
						>
							<Icon name="mail" size={ 16 } />{ ' ' }
							{ __( 'Send a test email now', 'scanvexa-seo' ) }
						</Button>
					</div>
				</Section>
			) }
		</TabPage>
	);
}
