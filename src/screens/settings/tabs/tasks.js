/** Task list: setup steps, each worked out from real settings and data (GET scvx/v1/tasks). */
import { __, sprintf } from '@wordpress/i18n';

import { useFetch } from '../../../api';
import { Icon } from '../../../components/icons';
import { Badge, ErrorBox, Loading } from '../../../components/ui';
import { Link, adminUrl } from '../../../app/router';
import { Meter, SettingsStack } from '../parts';
import { Advanced } from '../tabkit';
import { Panel } from '../yoast/panel';

function Action( { task, primary } ) {
	const className = `scvx-gp-task__action${ primary ? ' is-primary' : '' }`;
	if ( task.tab ) {
		return (
			<Link params={ { tab: task.tab } } className={ className }>
				{ task.tab === 'ai'
					? __( 'Connect', 'scanvexa-seo' )
					: __( 'Set up', 'scanvexa-seo' ) }
			</Link>
		);
	}
	return (
		<a
			className={ className }
			href={ adminUrl( 'scanvexa-seo', task.id === 'scan' ? {} : { view: 'issues' } ) }
		>
			{ task.id === 'scan'
				? __( 'Go to dashboard', 'scanvexa-seo' )
				: __( 'See issues', 'scanvexa-seo' ) }
		</a>
	);
}

export default function Tasks() {
	const { data, error, reload } = useFetch( 'tasks' );
	if ( error ) {
		return <ErrorBox message={ error } onRetry={ reload } />;
	}
	if ( ! data ) {
		return <Loading />;
	}

	const tasks = data.tasks || [];
	const open = tasks.filter( ( t ) => ! t.done );
	const closed = tasks.filter( ( t ) => t.done );
	const pct = tasks.length ? Math.round( ( closed.length / tasks.length ) * 100 ) : 0;
	const allDone = tasks.length > 0 && open.length === 0;

	return (
		<SettingsStack>
			<Panel
				lead
				title={ __( 'SEO setup checklist', 'scanvexa-seo' ) }
				description={ __(
					'Each task is checked against your real WordPress settings and content, and ticks itself off when it is done.',
					'scanvexa-seo'
				) }
				actions={
					<span className="scvx-gp-task__pct">
						{ sprintf(
							/* translators: %d: percentage of tasks done */ __(
								'%d%% done',
								'scanvexa-seo'
							),
							pct
						) }
					</span>
				}
			>
				<Meter
					value={ closed.length }
					max={ Math.max( 1, tasks.length ) }
					tone={ allDone ? 'ok' : 'warn' }
					label={ sprintf(
						/* translators: 1: done, 2: total */ __(
							'%1$d of %2$d tasks completed',
							'scanvexa-seo'
						),
						closed.length,
						tasks.length
					) }
				/>
			</Panel>

			{ open.length > 0 && (
				<Panel
					title={ sprintf(
						/* translators: %d: number of open tasks */ __(
							'To do (%d remaining)',
							'scanvexa-seo'
						),
						open.length
					) }
					description={ __( 'Steps you have not finished yet. Open one to complete it.', 'scanvexa-seo' ) }
				>
					<ul className="scvx-gp-tasks">
						{ open.map( ( task, i ) => (
							<li key={ task.id } className="scvx-gp-task">
								<span className="scvx-gp-task__mark" aria-hidden="true" />
								<div className="scvx-gp-task__main">
									<p className="scvx-gp-task__title">
										<strong>{ task.title }</strong>
										<span className="scvx-gp-task__time">
											{ sprintf(
												/* translators: %d: minutes */ __(
													'~%d min',
													'scanvexa-seo'
												),
												task.minutes
											) }
										</span>
									</p>
									<p className="scvx-gp-task__why">{ task.why }</p>
									{ task.detail ? (
										<p className="scvx-gp-task__why">{ task.detail }</p>
									) : null }
								</div>
								<Action task={ task } primary={ i === 0 } />
							</li>
						) ) }
					</ul>
				</Panel>
			) }

			{ allDone && (
				<Panel>
					<p className="scvx-gp-task__alldone">
						<Icon name="check" size={ 18 } />
						{ __(
							'Every setup task is done. New ones appear here if something changes.',
							'scanvexa-seo'
						) }
					</p>
				</Panel>
			) }

			{ closed.length > 0 && (
				<Advanced
					title={ sprintf(
						/* translators: %d: number of completed tasks */ __(
							'Completed (%d)',
							'scanvexa-seo'
						),
						closed.length
					) }
					description={ __( 'Steps you have already finished.', 'scanvexa-seo' ) }
				>
					<ul className="scvx-gp-tasks">
						{ closed.map( ( task ) => (
							<li key={ task.id } className="scvx-gp-task is-done">
								<span className="scvx-gp-task__check" aria-hidden="true">
									<Icon name="check" size={ 16 } />
								</span>
								<div className="scvx-gp-task__main">
									<p className="scvx-gp-task__title">
										<span>{ task.title }</span>
									</p>
									<p className="scvx-gp-task__why">{ task.why }</p>
								</div>
								<Badge tone="ok">{ __( 'Done', 'scanvexa-seo' ) }</Badge>
							</li>
						) ) }
					</ul>
				</Advanced>
			) }
		</SettingsStack>
	);
}
