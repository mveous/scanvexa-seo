import { __ } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Button, Spinner, Notice } from '@wordpress/components';
import { SparkleIcon } from './icons';

/**
 * "Generate with AI" ghost button for a single meta field.
 *
 * @param {Object}   props
 * @param {string}   props.label       Button text.
 * @param {Object}   props.requestData POST body.
 * @param {Function} props.onResult    Receives the generated string.
 */
export default function GenerateButton( { label, requestData, onResult } ) {
	const [ loading, setLoading ] = useState( false );
	const [ error, setError ] = useState( '' );

	function handleClick() {
		setLoading( true );
		setError( '' );

		apiFetch( {
			path: '/scvx/v1/ai/generate',
			method: 'POST',
			data: requestData,
		} )
			.then( ( response ) => {
				setLoading( false );
				onResult( response.data.result );
			} )
			.catch( ( err ) => {
				setLoading( false );
				setError(
					( err && err.message ) ||
						__( 'AI generation failed.', 'scanvexa-seo' )
				);
			} );
	}

	return (
		<div className="scvx-generate">
			<Button
				variant="tertiary"
				className="scvx-generate__btn"
				onClick={ handleClick }
				disabled={ loading }
				size="small"
				aria-busy={ loading ? 'true' : 'false' }
			>
				{ loading ? (
					<>
						<Spinner />
						{ __( 'Generating…', 'scanvexa-seo' ) }
					</>
				) : (
					<>
						<SparkleIcon size={ 14 } />
						{ label }
					</>
				) }
			</Button>
			{ error && (
				<Notice
					status="error"
					isDismissible={ false }
					className="scvx-generate__error"
				>
					{ error }
				</Notice>
			) }
		</div>
	);
}
