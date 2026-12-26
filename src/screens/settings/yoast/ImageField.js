/** Image setting: a small preview with Replace and Remove, or Select image while it is empty. */
import { useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { Button, TextField } from '../../../components/ui';
import { useUid } from '../parts';

export default function ImageField( { label, value, onChange, help } ) {
	const id = useUid( 'scvx-image' );
	const buttons = useRef( null );
	const [ failed, setFailed ] = useState( '' ); // Address of an image that did not load.

	// Without WordPress's media window, typing the address is the only way to set an image.
	if ( ! window.wp?.media ) {
		return (
			<TextField
				type="url"
				label={ label }
				help={ help }
				placeholder="https://"
				value={ value || '' }
				onChange={ onChange }
			/>
		);
	}

	const pick = () => {
		const frame = window.wp.media( {
			title: label,
			multiple: false,
			library: { type: 'image' },
		} );
		frame.on( 'select', () => {
			setFailed( '' );
			onChange( frame.state().get( 'selection' ).first().toJSON().url );
		} );
		frame.open();
	};

	const remove = () => {
		onChange( '' );
		buttons.current.querySelector( 'button' ).focus(); // Move focus before the Remove button disappears.
	};

	const broken = !! value && failed === value;

	return (
		<div
			className="scvx-st-field"
			role="group"
			aria-labelledby={ `${ id }-l` }
			aria-describedby={ `${ id }-h` }
		>
			<span className="scvx-st-field__label" id={ `${ id }-l` }>
				{ label }
			</span>
			<div className="scvx-yo-image">
				{ value && ! broken ? (
					<img
						className="scvx-yo-image__frame"
						src={ value }
						alt={ sprintf(
							/* translators: %s: file name */ __( 'Selected image: %s', 'scanvexa-seo' ),
							value.split( /[?#]/ )[ 0 ].split( '/' ).pop()
						) }
						loading="lazy"
						onError={ () => setFailed( value ) }
					/>
				) : (
					<span className="scvx-yo-image__frame is-empty">
						{ broken ? __( 'Not found', 'scanvexa-seo' ) : __( 'No image', 'scanvexa-seo' ) }
					</span>
				) }
				<div className="scvx-yo-image__actions" ref={ buttons }>
					<Button onClick={ pick }>
						{ value ? __( 'Replace', 'scanvexa-seo' ) : __( 'Select image', 'scanvexa-seo' ) }
					</Button>
					{ value && (
						<Button onClick={ remove }>
							{ __( 'Remove', 'scanvexa-seo' ) }
						</Button>
					) }
				</div>
			</div>
			{ broken && (
				<p className="scvx-st-hint scvx-st-hint--warn" role="status">
					{ __( 'This image could not be loaded. Replace or remove it.', 'scanvexa-seo' ) }
				</p>
			) }
			<p className="scvx-st-hint" id={ `${ id }-h` }>
				{ help }
			</p>
		</div>
	);
}
