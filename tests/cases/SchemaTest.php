<?php
/**
 * Schema graph: referential integrity and the extension filter.
 */

use Scvx\Schema\SchemaGenerator;
use Scvx\SEO\Metadata\MetaRepository;

function scvx_graph_ids( array $graph ): array {
	$ids = array();
	foreach ( $graph as $node ) {
		if ( isset( $node['@id'] ) ) {
			$ids[] = $node['@id'];
		}
	}
	return $ids;
}

/** Every {"@id": X} reference inside the graph must point at a node that exists. */
function scvx_dangling_refs( array $graph ): array {
	$defined  = scvx_graph_ids( $graph );
	$dangling = array();
	$walk     = function ( $value, bool $is_node_root ) use ( &$walk, $defined, &$dangling ) {
		if ( is_array( $value ) ) {
			if ( ! $is_node_root && 1 === count( $value ) && isset( $value['@id'] ) && ! in_array( $value['@id'], $defined, true ) ) {
				$dangling[] = $value['@id'];
			}
			foreach ( $value as $child ) {
				$walk( $child, false );
			}
		}
	};
	foreach ( $graph as $node ) {
		$walk( $node, true );
	}
	return $dangling;
}

scvx_test(
	'Schema: default graph includes a WebSite node and has no dangling @id references',
	function () {
		scvx_reset_options();
		scvx_make_post( 5 );
		$graph = ( new SchemaGenerator( new MetaRepository() ) )->preview( 5 );
		$types = array_column( $graph, '@type' );
		assert_true( in_array( 'WebSite', $types, true ), 'WebSite node present' );
		assert_same( array(), scvx_dangling_refs( $graph ), 'every referenced @id is defined' );
	}
);

scvx_test(
	'Schema: scvx/schema_graph filter applies to the default graph exactly once',
	function () {
		scvx_reset_options();
		scvx_make_post( 6 );
		$calls = 0;
		add_filter(
			'scvx/schema_graph',
			function ( $graph ) use ( &$calls ) {
				++$calls;
				$graph[] = array( '@type' => 'Product' );
				return $graph;
			}
		);
		$graph = ( new SchemaGenerator( new MetaRepository() ) )->preview( 6 );
		assert_same( 1, $calls );
		assert_true( in_array( 'Product', array_column( $graph, '@type' ), true ) );
	}
);

scvx_test(
	'Schema: scvx/schema_graph filter also applies to a per-post override',
	function () {
		scvx_reset_options();
		scvx_make_post( 7 );
		update_post_meta( 7, '_scvx_schema_json', '{"@type":"Article","headline":"X"}' );
		add_filter(
			'scvx/schema_graph',
			function ( $graph ) {
				$graph[] = array( '@type' => 'FAQPage' );
				return $graph;
			}
		);
		$graph = ( new SchemaGenerator( new MetaRepository() ) )->preview( 7 );
		assert_same( array( 'Article', 'FAQPage' ), array_column( $graph, '@type' ) );
	}
);
