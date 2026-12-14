/** Task list: setup steps still open, each worked out from real settings and data. */
import { __, sprintf } from '@wordpress/i18n';

import { useFetch } from '../../../api';
import { Badge, ErrorBox, Loading } from '../../../components/ui';
import { Link, adminUrl } from '../../../app/router';
import { Meter } from '../parts';
import { Block } from '../yoast/blocks';

export default function Tasks() {
	const { data, error, reload } = useFetch( 'tasks' );
	if ( error ) {
		return <ErrorBox message={ error } onRetry={ reload } />;
	}
	if ( ! data ) {
		return <Loading />;
	}

	const tasks = data.tasks || [];
	const done = tasks.filter( ( t ) => t.done ).length;
	const open = tasks.filter( ( t ) => ! t.done );
	const closed = tasks.filter( ( t ) => t.done );

	const action = ( task ) =>
		task.tab ? (
			<Link params={ { tab: task.tab } } className="scvx-tk-link">{ __( 'Open', 'scanvexa-seo' ) }</Link>
		) : (
			<a className="scvx-tk-link" href={ adminUrl( 'scanvexa-seo', task.id === 'scan' ? {} : { view: 'issues' } ) }>
				{ task.id === 'scan' ? __( 'Go to dashboard', 'scanvexa-seo' ) : __( 'See issues', 'scanvexa-seo' ) }
			</a>
		);

	const row = ( task ) => (
		<li key={ task.id } className="scvx-yo-task">
			<div className="scvx-yo-task__main">
				<strong>{ task.title }</strong>
				<span>{ task.why }</span>
				{ task.detail ? <span>{ task.detail }</span> : null }
			</div>
			<div className="scvx-yo-task__side">
				{ task.done ? <Badge tone="ok">{ __( 'Done', 'scanvexa-seo' ) }</Badge> : <span className="scvx-yo-task__time">{ sprintf( /* translators: %d: minutes */ __( '~%d min', 'scanvexa-seo' ), task.minutes ) }</span> }
				{ ! task.done && action( task ) }
			</div>
		</li>
	);

	return (
		<>
			<Block title={ __( 'Task list', 'scanvexa-seo' ) } description={ __( 'Steps that make your SEO setup complete. Each one is checked against your real settings and content, so it ticks itself off when you are done.', 'scanvexa-seo' ) }>
				<div>
					<p className="scvx-yo-task__progress">{ sprintf( /* translators: 1: done, 2: total */ __( '%1$d of %2$d done', 'scanvexa-seo' ), done, tasks.length ) }</p>
					<Meter value={ done } max={ Math.max( 1, tasks.length ) } tone={ done === tasks.length ? 'ok' : 'warn' } label={ __( 'Tasks completed', 'scanvexa-seo' ) } />
				</div>
			</Block>
			{ open.length > 0 && (
				<Block title={ __( 'To do', 'scanvexa-seo' ) }>
					<ul className="scvx-yo-tasks">{ open.map( row ) }</ul>
				</Block>
			) }
			{ closed.length > 0 && (
				<Block title={ __( 'Completed', 'scanvexa-seo' ) }>
					<ul className="scvx-yo-tasks">{ closed.map( row ) }</ul>
				</Block>
			) }
		</>
	);
}
