/** URL field with a media-library picker (when WordPress media is loaded) and a preview. */
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { Button, TextField } from '../../../components/ui';

export default function ImageField( { label, value, onChange, help } ) {
	const [ broken, setBroken ] = useState( false );
	const canPick = !! ( window.wp && window.wp.media );

	const pick = () => {
		const frame = window.wp.media( {
			title: label,
			multiple: false,
			library: { type: 'image' },
		} );
		frame.on( 'select', () => {
			const file = frame.state().get( 'selection' ).first().toJSON();
			setBroken( false );
			onChange( file.url );
		} );
		frame.open();
	};

	return (
		<div className="scvx-yo-image">
			<TextField
				type="url"
				label={ label }
				placeholder="https://"
				value={ value || '' }
				help={ help }
				onChange={ ( v ) => {
					setBroken( false );
					onChange( v );
				} }
			/>
			{ value && /^https?:\/\//i.test( value ) && ! broken && (
				<img
					className="scvx-st-thumb"
					src={ value }
					alt=""
					onError={ () => setBroken( true ) }
				/>
			) }
			<div className="scvx-yo-image__actions">
				{ canPick && (
					<Button onClick={ pick }>
						{ value
							? __( 'Replace image', 'scanvexa-seo' )
							: __( 'Select image', 'scanvexa-seo' ) }
					</Button>
				) }
				{ value && (
					<Button ghost onClick={ () => onChange( '' ) }>
						{ __( 'Remove image', 'scanvexa-seo' ) }
					</Button>
				) }
			</div>
		</div>
	);
}
