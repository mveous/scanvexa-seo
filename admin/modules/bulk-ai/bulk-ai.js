( function () {
	'use strict';

	var cfg = window.scvxBulkAi;
	var app = document.getElementById( 'scvx-bulk-ai-app' );
	if ( ! cfg || ! app ) {
		return;
	}

	var t = cfg.i18n;
	var $ = function ( id ) { return document.getElementById( id ); };
	var rows = Array.prototype.slice.call( app.querySelectorAll( 'tbody tr' ) );
	var all = $( 'scvx-bulk-all' );
	var count = $( 'scvx-bulk-count' );
	var genBtn = $( 'scvx-bulk-generate' );
	var stopBtn = $( 'scvx-bulk-stop' );
	var applyBtn = $( 'scvx-bulk-apply' );
	var progress = $( 'scvx-bulk-progress' );
	var bar = $( 'scvx-bulk-bar' );
	var status = $( 'scvx-bulk-status' );
	var msg = $( 'scvx-bulk-message' );
	var stopped = false;
	var busy = false;

	function fmt( s ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return s.replace( /%(\d+\$)?d/g, function ( m, pos ) {
			return pos ? args[ parseInt( pos, 10 ) - 1 ] : args[ i++ ];
		} );
	}

	function rowCheck( row ) { return row.querySelector( '.scvx-bulk-row' ); }
	function selectedRows() { return rows.filter( function ( r ) { return rowCheck( r ).checked; } ); }

	function updateCount() {
		count.textContent = fmt( t.selected, selectedRows().length );
	}

	function showMsg( text, isError ) {
		msg.hidden = ! text;
		msg.textContent = text || '';
		msg.className = 'scvx-notice' + ( isError ? ' scvx-notice--error' : ' scvx-notice--success' );
	}

	function api( path, body ) {
		return fetch( cfg.restUrl + path, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
			body: JSON.stringify( body )
		} ).then( function ( res ) {
			return res.json().catch( function () { return {}; } ).then( function ( json ) {
				if ( ! res.ok || ! json.success ) {
					throw new Error( json && json.message ? json.message : t.error );
				}
				return json.data;
			} );
		} );
	}

	function cell( row, field ) {
		return row.querySelector( '.scvx-bulk-ai__cell[data-field="' + field + '"] .scvx-bulk-ai__suggest' );
	}

	function setError( row, field, text ) {
		var box = cell( row, field );
		box.textContent = '';
		var span = document.createElement( 'span' );
		span.className = 'scvx-bulk-ai__err';
		span.textContent = t.failed + ': ' + text;
		box.appendChild( span );
	}

	function setSuggestion( row, field, value ) {
		var box = cell( row, field );
		box.textContent = '';
		var label = document.createElement( 'label' );
		var cb = document.createElement( 'input' );
		cb.type = 'checkbox';
		cb.checked = true;
		cb.className = 'scvx-bulk-accept';
		var ta = document.createElement( 'textarea' );
		ta.value = value;
		ta.className = 'scvx-bulk-value';
		var len = document.createElement( 'div' );
		len.className = 'scvx-bulk-ai__len';
		var upd = function () { len.textContent = ta.value.length + ' / ' + ( field === 'title' ? 60 : 160 ); };
		ta.addEventListener( 'input', upd );
		upd();
		label.appendChild( cb );
		label.appendChild( ta );
		box.appendChild( label );
		box.appendChild( len );
		applyBtn.hidden = false;
	}

	function setBusy( on ) {
		busy = on;
		genBtn.disabled = on;
		stopBtn.hidden = ! on;
		progress.hidden = ! on && bar.value === 0;
	}

	// Build the work list: one task per (row, field) that needs generating.
	function buildTasks() {
		var overwrite = $( 'scvx-bulk-overwrite' ).checked;
		var tasks = { title: [], description: [] };
		selectedRows().forEach( function ( row ) {
			if ( $( 'scvx-bulk-title' ).checked && ( overwrite || row.dataset.hasTitle !== '1' ) ) {
				tasks.title.push( row );
			}
			if ( $( 'scvx-bulk-desc' ).checked && ( overwrite || row.dataset.hasDesc !== '1' ) ) {
				tasks.description.push( row );
			}
		} );
		return tasks;
	}

	function run() {
		if ( busy ) { return; }
		if ( ! selectedRows().length ) { showMsg( t.none, true ); return; }
		var tasks = buildTasks();
		var queue = [];
		[ 'title', 'description' ].forEach( function ( field ) {
			for ( var i = 0; i < tasks[ field ].length; i += cfg.batchSize ) {
				queue.push( { field: field, rows: tasks[ field ].slice( i, i + cfg.batchSize ) } );
			}
		} );
		var total = tasks.title.length + tasks.description.length;
		if ( ! total ) { showMsg( t.none, true ); return; }

		stopped = false;
		showMsg( '' );
		bar.max = total;
		bar.value = 0;
		progress.hidden = false;
		setBusy( true );
		var doneCount = 0;

		function step() {
			if ( stopped || ! queue.length ) {
				setBusy( false );
				status.textContent = stopped ? t.stopped : t.done;
				return;
			}
			var job = queue.shift();
			status.textContent = fmt( t.generating, Math.min( doneCount + 1, total ), total );
			var byId = {};
			job.rows.forEach( function ( r ) { byId[ r.dataset.id ] = r; } );

			api( '/generate', {
				post_ids: job.rows.map( function ( r ) { return parseInt( r.dataset.id, 10 ); } ),
				fields: [ job.field ]
			} ).then( function ( data ) {
				data.results.forEach( function ( res ) {
					var row = byId[ res.post_id ];
					if ( ! row ) { return; }
					if ( res.error ) {
						setError( row, job.field, res.error );
					} else if ( res[ job.field ] ) {
						setSuggestion( row, job.field, res[ job.field ] );
					}
				} );
				doneCount += job.rows.length;
				bar.value = doneCount;
				if ( data.halted ) { stopped = true; }
				step();
			} ).catch( function ( err ) {
				job.rows.forEach( function ( r ) { setError( r, job.field, err.message ); } );
				showMsg( err.message, true );
				stopped = true;
				step();
			} );
		}
		step();
	}

	function apply() {
		var items = [];
		var touched = [];
		rows.forEach( function ( row ) {
			var item = { post_id: parseInt( row.dataset.id, 10 ) };
			var has = false;
			[ 'title', 'description' ].forEach( function ( field ) {
				var box = cell( row, field );
				var cb = box.querySelector( '.scvx-bulk-accept' );
				var ta = box.querySelector( '.scvx-bulk-value' );
				if ( cb && cb.checked && ta && ta.value.trim() ) {
					item[ field ] = ta.value;
					has = true;
				}
			} );
			if ( has ) { items.push( item ); touched.push( row ); }
		} );
		if ( ! items.length ) { showMsg( t.nothing, true ); return; }

		applyBtn.disabled = true;
		var saved = 0;
		var chunks = [];
		for ( var i = 0; i < items.length; i += 25 ) { chunks.push( items.slice( i, i + 25 ) ); }

		function next() {
			if ( ! chunks.length ) {
				applyBtn.disabled = false;
				showMsg( fmt( t.applied, saved ), false );
				return;
			}
			api( '/apply', { items: chunks.shift() } ).then( function ( data ) {
				data.saved.forEach( function ( id ) {
					saved++;
					var row = app.querySelector( 'tr[data-id="' + id + '"]' );
					if ( ! row ) { return; }
					[ 'title', 'description' ].forEach( function ( field ) {
						var box = cell( row, field );
						var cb = box.querySelector( '.scvx-bulk-accept' );
						var ta = box.querySelector( '.scvx-bulk-value' );
						if ( cb && cb.checked && ta ) {
							row.querySelector( '.scvx-bulk-ai__cell[data-field="' + field + '"] .scvx-bulk-ai__current' ).textContent = ta.value;
							row.dataset[ field === 'title' ? 'hasTitle' : 'hasDesc' ] = '1';
							box.textContent = '';
							var ok = document.createElement( 'span' );
							ok.className = 'scvx-bulk-ai__saved';
							ok.textContent = t.saved;
							box.appendChild( ok );
						}
					} );
				} );
				next();
			} ).catch( function ( err ) {
				applyBtn.disabled = false;
				showMsg( err.message, true );
			} );
		}
		next();
	}

	all.addEventListener( 'change', function () {
		rows.forEach( function ( r ) { rowCheck( r ).checked = all.checked; } );
		updateCount();
	} );
	rows.forEach( function ( r ) { rowCheck( r ).addEventListener( 'change', updateCount ); } );
	genBtn.addEventListener( 'click', run );
	stopBtn.addEventListener( 'click', function () { stopped = true; } );
	applyBtn.addEventListener( 'click', apply );
	updateCount();
}() );
