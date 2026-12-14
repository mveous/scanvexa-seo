<?php
/** Editor insights: reading time, prominent words, link counts, inclusive language. */

use Scvx\Modules\Insights\InsightsAnalyzer;

scvx_test( 'insights: reading time rounds up and is 0 for no words', function () {
	assert_same( 0, InsightsAnalyzer::reading_minutes( 0 ) );
	assert_same( 1, InsightsAnalyzer::reading_minutes( 1 ) );
	assert_same( 1, InsightsAnalyzer::reading_minutes( 200 ) );
	assert_same( 2, InsightsAnalyzer::reading_minutes( 201 ) );
} );

scvx_test( 'insights: prominent words skip stop words, short words and single uses', function () {
	$text  = 'Coffee beans make great coffee. Roasting coffee takes patience, and roasting beans takes time with this and that.';
	$words = InsightsAnalyzer::prominent_words( $text, 5 );
	assert_same( 'coffee', $words[0]['word'] );
	assert_same( 3, $words[0]['count'] );
	$list = array_column( $words, 'word' );
	assert_true( in_array( 'roasting', $list, true ) );
	assert_true( in_array( 'beans', $list, true ) );
	assert_true( ! in_array( 'with', $list, true ), 'stop word' );
	assert_true( ! in_array( 'time', $list, true ), 'used once' );
} );

scvx_test( 'insights: links are split into internal and external', function () {
	$html  = '<a href="/about/">About</a> <a href="https://www.example.test/x">Home</a> <a href="https://other.test/" rel="nofollow noopener">Other</a>';
	$html .= ' <a href="#top">Top</a> <a href="mailto:a@b.test">Mail</a> <a href="/empty/"></a>';
	$c     = InsightsAnalyzer::count_links( $html, 'example.test' );
	assert_same( 3, $c['internal'] );
	assert_same( 1, $c['external'] );
	assert_same( 1, $c['nofollow'] );
	assert_same( 1, $c['no_text'] );
} );

scvx_test( 'insights: inclusive language finds whole words only and suggests a replacement', function () {
	$found = InsightsAnalyzer::inclusive_language( 'Add the IP to the whitelist. Our chairman agreed. A blacklistings word is not a match.' );
	$terms = array_column( $found, 'term' );
	assert_true( in_array( 'whitelist', $terms, true ) );
	assert_true( in_array( 'chairman', $terms, true ) );
	assert_true( ! in_array( 'blacklist', $terms, true ), 'part of a longer word' );
	assert_same( 'allowlist', $found[0]['suggestion'] );
	assert_same( array(), InsightsAnalyzer::inclusive_language( 'Nothing to flag here.' ) );
} );
