/**
 * Local SEO: business details, address, opening hours, profiles, locations.
 * Talks to scvx/v1/local-seo (option scvx_local_seo, sanitised by
 * LocalSeoOptions::sanitize() exactly like the classic form).
 */
import { __, _n, sprintf } from '@wordpress/i18n';

import { Button, Chip, SelectField, TextArea, TextField } from '../../../components/ui';
import { Icon } from '../../../components/icons';
import { SettingsForm } from '../useSection';
import {
	Advanced,
	FieldGrid,
	KeyValues,
	Rows,
	Section,
	Span,
	StatusBanner,
	TabPage,
	ToggleRow,
	useModuleSection,
} from '../tabkit';
import './local.css';

const LOCATION_FIELDS = () => [
	[ 'name', __( 'Location name', 'scanvexa-seo' ) ],
	[ 'url', __( 'Page URL', 'scanvexa-seo' ) ],
	[ 'street', __( 'Street', 'scanvexa-seo' ) ],
	[ 'city', __( 'City', 'scanvexa-seo' ) ],
	[ 'region', __( 'State or region', 'scanvexa-seo' ) ],
	[ 'postal', __( 'Postal code', 'scanvexa-seo' ) ],
	[ 'country', __( 'Country', 'scanvexa-seo' ) ],
	[ 'phone', __( 'Phone', 'scanvexa-seo' ) ],
	[ 'lat', __( 'Latitude', 'scanvexa-seo' ) ],
	[ 'lng', __( 'Longitude', 'scanvexa-seo' ) ],
];

const dayLabel = ( key ) => {
	// 2024-01-01 is a Monday; format in the browser locale.
	const index = [ 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' ].indexOf( key );
	return new Date( Date.UTC( 2024, 0, 1 + index ) ).toLocaleDateString( undefined, {
		weekday: 'long',
		timeZone: 'UTC',
	} );
};

const lines = ( list ) => ( list || [] ).join( '\n' );
const toLines = ( text ) => text.split( /\r?\n/ );

function Checklist( { checks } ) {
	const missing = checks.filter( ( c ) => ! c.ok ).length;
	return (
		<>
			<StatusBanner
				tone={ missing === 0 ? 'ok' : 'warn' }
				icon={ missing === 0 ? 'check' : 'pin' }
				title={
					missing === 0
						? __( 'Local SEO is ready', 'scanvexa-seo' )
						: sprintf(
								/* translators: %d: number of items still missing */
								_n(
									'%d item still needs attention',
									'%d items still need attention',
									missing,
									'scanvexa-seo'
								),
								missing
						  )
				}
				text={
					missing === 0
						? __(
								'Everything search engines look for is filled in. Your business details are added to your home page (and the page you choose below).',
								'scanvexa-seo'
						  )
						: __(
								'Fill in the items below so search engines can show your business correctly.',
								'scanvexa-seo'
						  )
				}
			/>
			<ul
				className="scvx-local__checks"
				aria-label={ __( 'Local SEO checklist', 'scanvexa-seo' ) }
			>
				{ checks.map( ( c ) => (
					<li key={ c.label }>
						<Chip tone={ c.ok ? 'ok' : 'warn' } icon={ c.ok ? 'check' : 'alert' }>
							<strong>{ c.label }:</strong> { c.message }
						</Chip>
					</li>
				) ) }
			</ul>
		</>
	);
}

function LogoField( { values, setValue } ) {
	const canPick = !! window.wp?.media;

	const pick = () => {
		const frame = window.wp.media( {
			title: __( 'Choose a logo or photo', 'scanvexa-seo' ),
			button: { text: __( 'Use this image', 'scanvexa-seo' ) },
			library: { type: 'image' },
			multiple: false,
		} );
		frame.on( 'select', () => {
			const file = frame.state().get( 'selection' ).first().toJSON();
			setValue( 'logo_id', file.id );
			setValue( 'logo', file.url );
		} );
		frame.open();
	};

	return (
		<div className="scvx-local__logo">
			<div className="scvx-local__logo-preview">
				{ values.logo ? (
					<img src={ values.logo } alt="" />
				) : (
					<Icon name="store" size={ 28 } />
				) }
			</div>
			<div className="scvx-local__logo-fields">
				<TextField
					label={ __( 'Logo or storefront photo', 'scanvexa-seo' ) }
					type="url"
					placeholder="https://"
					value={ values.logo || '' }
					onChange={ ( url ) => {
						setValue( 'logo', url );
						setValue( 'logo_id', 0 );
					} }
				/>
				<div className="scvx-local__media">
					{ canPick && (
						<Button onClick={ pick }>{ __( 'Choose image', 'scanvexa-seo' ) }</Button>
					) }
					{ values.logo && (
						<Button
							ghost
							onClick={ () => {
								setValue( 'logo', '' );
								setValue( 'logo_id', 0 );
							} }
						>
							{ __( 'Remove', 'scanvexa-seo' ) }
						</Button>
					) }
				</div>
			</div>
		</div>
	);
}

function Hours( { values, setValue, slots, days } ) {
	const setDay = ( key, patch ) =>
		setValue( 'hours', { ...values.hours, [ key ]: { ...values.hours[ key ], ...patch } } );
	const setRange = ( key, i, pos, time ) => {
		const ranges = values.hours[ key ].ranges.map( ( r ) => [ ...r ] );
		ranges[ i ][ pos ] = time;
		setDay( key, { ranges } );
	};

	return (
		<div className="scvx-local__week">
			{ days.map( ( key ) => {
				const day = values.hours[ key ];
				const label = dayLabel( key );
				return (
					<div
						key={ key }
						className="scvx-local__day"
						role="group"
						aria-labelledby={ `scvx-day-${ key }` }
					>
						<span className="scvx-local__daylabel" id={ `scvx-day-${ key }` }>
							{ label }
						</span>
						<div className="scvx-local__mode">
							<SelectField
								label={ sprintf(
									/* translators: %s: day name */
									__( '%s status', 'scanvexa-seo' ),
									label
								) }
								hideLabelFromVision
								value={ day.mode }
								options={ [
									{ value: 'closed', label: __( 'Closed', 'scanvexa-seo' ) },
									{
										value: 'open',
										label: __( 'Open (set times)', 'scanvexa-seo' ),
									},
									{ value: '24h', label: __( 'Open 24 hours', 'scanvexa-seo' ) },
								] }
								onChange={ ( mode ) =>
									setDay( key, {
										mode,
										ranges:
											mode === 'open' && ! day.ranges.length
												? [ [ '09:00', '17:00' ] ]
												: day.ranges,
									} )
								}
							/>
						</div>
						<div className="scvx-local__ranges">
							{ day.mode === 'open' &&
								day.ranges.map( ( range, i ) => (
									<span className="scvx-local__range" key={ i }>
										<TextField
											type="time"
											label={ sprintf(
												/* translators: 1: day, 2: range number */
												__( '%1$s range %2$d opens', 'scanvexa-seo' ),
												label,
												i + 1
											) }
											hideLabelFromVision
											value={ range[ 0 ] }
											onChange={ ( t ) => setRange( key, i, 0, t ) }
										/>
										<span aria-hidden="true">{ '–' }</span>
										<TextField
											type="time"
											label={ sprintf(
												/* translators: 1: day, 2: range number */
												__( '%1$s range %2$d closes', 'scanvexa-seo' ),
												label,
												i + 1
											) }
											hideLabelFromVision
											value={ range[ 1 ] }
											onChange={ ( t ) => setRange( key, i, 1, t ) }
										/>
										<Button
											ghost
											danger
											onClick={ () =>
												setDay( key, {
													ranges: day.ranges.filter(
														( _, n ) => n !== i
													),
												} )
											}
											aria-label={ sprintf(
												/* translators: 1: day, 2: range number */
												__( 'Remove %1$s range %2$d', 'scanvexa-seo' ),
												label,
												i + 1
											) }
										>
											<Icon name="x" size={ 16 } />
										</Button>
									</span>
								) ) }
							{ day.mode === 'open' && day.ranges.length < slots && (
								<Button
									ghost
									onClick={ () =>
										setDay( key, { ranges: [ ...day.ranges, [ '', '' ] ] } )
									}
								>
									<Icon name="plus" size={ 14 } />{ ' ' }
									{ __( 'Add time range', 'scanvexa-seo' ) }
								</Button>
							) }
							{ day.mode === '24h' && (
								<span className="scvx-tk-hint">
									{ __( 'Open all day', 'scanvexa-seo' ) }
								</span>
							) }
							{ day.mode === 'closed' && (
								<span className="scvx-tk-hint">
									{ __( 'Closed all day', 'scanvexa-seo' ) }
								</span>
							) }
						</div>
					</div>
				);
			} ) }
		</div>
	);
}

function SpecialDays( { values, setValue } ) {
	const rows = values.special || [];
	const update = ( i, patch ) =>
		setValue(
			'special',
			rows.map( ( r, n ) => ( n === i ? { ...r, ...patch } : r ) )
		);

	return (
		<Advanced
			title={ __( 'Holidays and special days', 'scanvexa-seo' ) }
			defaultOpen={ rows.length > 0 }
		>
			<p className="scvx-tk-hint">
				{ __(
					'Dates that differ from the weekly hours. Past dates are ignored automatically.',
					'scanvexa-seo'
				) }
			</p>
			{ rows.map( ( row, i ) => (
				<div className="scvx-local__special" key={ i }>
					<TextField
						type="date"
						label={ __( 'Date', 'scanvexa-seo' ) }
						value={ row.date }
						onChange={ ( date ) => update( i, { date } ) }
					/>
					<TextField
						label={ __( 'Label', 'scanvexa-seo' ) }
						placeholder={ __( 'Public holiday', 'scanvexa-seo' ) }
						value={ row.label }
						onChange={ ( label ) => update( i, { label } ) }
					/>
					<SelectField
						label={ __( 'Status', 'scanvexa-seo' ) }
						value={ row.mode }
						options={ [
							{ value: 'closed', label: __( 'Closed', 'scanvexa-seo' ) },
							{ value: 'open', label: __( 'Open', 'scanvexa-seo' ) },
						] }
						onChange={ ( mode ) => update( i, { mode } ) }
					/>
					{ row.mode === 'open' && (
						<>
							<TextField
								type="time"
								label={ __( 'Opens', 'scanvexa-seo' ) }
								value={ row.open }
								onChange={ ( open ) => update( i, { open } ) }
							/>
							<TextField
								type="time"
								label={ __( 'Closes', 'scanvexa-seo' ) }
								value={ row.close }
								onChange={ ( close ) => update( i, { close } ) }
							/>
						</>
					) }
					<Button
						ghost
						danger
						onClick={ () =>
							setValue(
								'special',
								rows.filter( ( _, n ) => n !== i )
							)
						}
					>
						<Icon name="trash" size={ 16 } /> { __( 'Remove date', 'scanvexa-seo' ) }
					</Button>
				</div>
			) ) }
			<div>
				<Button
					onClick={ () =>
						setValue( 'special', [
							...rows,
							{ date: '', label: '', mode: 'closed', open: '', close: '' },
						] )
					}
				>
					<Icon name="plus" size={ 14 } />{ ' ' }
					{ rows.length
						? __( 'Add another date', 'scanvexa-seo' )
						: __( 'Add a date', 'scanvexa-seo' ) }
				</Button>
			</div>
		</Advanced>
	);
}

function Locations( { values, setValue, max } ) {
	const rows = values.locations || [];
	const update = ( i, key, value ) =>
		setValue(
			'locations',
			rows.map( ( r, n ) => ( n === i ? { ...r, [ key ]: value } : r ) )
		);

	return (
		<Section
			icon="pin"
			title={ __( 'Multiple locations', 'scanvexa-seo' ) }
			help={ sprintf(
				/* translators: %d: maximum number of locations */
				__( 'Add up to %d extra locations. Empty rows are ignored.', 'scanvexa-seo' ),
				max
			) }
		>
			<Rows>
				<ToggleRow
					label={ __( 'This business has more than one location', 'scanvexa-seo' ) }
					checked={ !! values.multi_enabled }
					onChange={ ( on ) => setValue( 'multi_enabled', on ) }
				/>
			</Rows>
			{ rows.map( ( loc, i ) => (
				<details className="scvx-tk-adv" key={ i } open={ ! loc.name || undefined }>
					<summary>
						<span>
							{ loc.name ||
								sprintf(
									/* translators: %d: location number */ __(
										'Location %d',
										'scanvexa-seo'
									),
									i + 1
								) }
						</span>
						<Icon name="chevron" size={ 16 } />
					</summary>
					<div className="scvx-tk-adv__body">
						<FieldGrid>
							{ LOCATION_FIELDS().map( ( [ key, label ] ) => (
								<TextField
									key={ key }
									label={ label }
									type={ key === 'url' ? 'url' : 'text' }
									value={ loc[ key ] || '' }
									onChange={ ( value ) => update( i, key, value ) }
								/>
							) ) }
						</FieldGrid>
						<div>
							<Button
								ghost
								danger
								onClick={ () =>
									setValue(
										'locations',
										rows.filter( ( _, n ) => n !== i )
									)
								}
							>
								<Icon name="trash" size={ 16 } />{ ' ' }
								{ __( 'Remove this location', 'scanvexa-seo' ) }
							</Button>
						</div>
					</div>
				</details>
			) ) }
			{ rows.length < max && (
				<div>
					<Button
						onClick={ () =>
							setValue( 'locations', [
								...rows,
								Object.fromEntries(
									LOCATION_FIELDS().map( ( [ key ] ) => [ key, '' ] )
								),
							] )
						}
					>
						<Icon name="plus" size={ 14 } /> { __( 'Add a location', 'scanvexa-seo' ) }
					</Button>
				</div>
			) }
		</Section>
	);
}

export default function Tab() {
	const s = useModuleSection( 'local-seo' );
	const p = s.payload;
	const v = s.values;
	const set = s.setValue;

	return (
		<TabPage>
			<SettingsForm state={ s }>
				{ p && v && (
					<>
						<Checklist checks={ p.checks } />

						<Section
							icon="store"
							title={ __( 'Business details', 'scanvexa-seo' ) }
							help={ __(
								'Who you are and how customers reach you.',
								'scanvexa-seo'
							) }
						>
							<FieldGrid>
								<TextField
									label={ __( 'Business name', 'scanvexa-seo' ) }
									value={ v.name }
									onChange={ ( x ) => set( 'name', x ) }
								/>
								<SelectField
									label={ __( 'Business type', 'scanvexa-seo' ) }
									value={ v.type }
									options={ Object.entries( p.types ).map(
										( [ value, label ] ) => ( { value, label } )
									) }
									onChange={ ( x ) => set( 'type', x ) }
								/>
								<Span>
									<TextArea
										label={ __(
											'Short description (optional)',
											'scanvexa-seo'
										) }
										rows={ 2 }
										value={ v.description }
										onChange={ ( x ) => set( 'description', x ) }
									/>
								</Span>
								<TextField
									type="tel"
									label={ __( 'Phone', 'scanvexa-seo' ) }
									help={ __(
										'Include the country code, for example +1 555 010 2030.',
										'scanvexa-seo'
									) }
									value={ v.phone }
									onChange={ ( x ) => set( 'phone', x ) }
								/>
								<TextField
									type="email"
									label={ __( 'Email', 'scanvexa-seo' ) }
									value={ v.email }
									onChange={ ( x ) => set( 'email', x ) }
								/>
								<TextField
									label={ __( 'Price range', 'scanvexa-seo' ) }
									help={ __( 'For example $$ or $10-$40.', 'scanvexa-seo' ) }
									value={ v.price_range }
									onChange={ ( x ) => set( 'price_range', x ) }
								/>
								<SelectField
									label={ __( 'Contact or location page', 'scanvexa-seo' ) }
									help={ __(
										'Business details are always added to your home page when it is a static page. Pick a page here to add them there as well.',
										'scanvexa-seo'
									) }
									value={ String( v.location_page || 0 ) }
									options={ [
										{
											value: '0',
											label: __( 'None (home page only)', 'scanvexa-seo' ),
										},
										...p.pages.map( ( page ) => ( {
											value: String( page.id ),
											label: page.title,
										} ) ),
									] }
									onChange={ ( x ) =>
										set( 'location_page', parseInt( x, 10 ) || 0 )
									}
								/>
								<Span>
									<LogoField values={ v } setValue={ set } />
								</Span>
							</FieldGrid>
						</Section>

						<Section
							icon="pin"
							title={ __( 'Address and map', 'scanvexa-seo' ) }
							help={ __(
								'Used for your business schema and the [scvx_business_address] shortcode.',
								'scanvexa-seo'
							) }
						>
							<FieldGrid>
								<Span>
									<TextField
										label={ __( 'Street address', 'scanvexa-seo' ) }
										value={ v.street }
										onChange={ ( x ) => set( 'street', x ) }
									/>
								</Span>
								<TextField
									label={ __( 'City', 'scanvexa-seo' ) }
									value={ v.city }
									onChange={ ( x ) => set( 'city', x ) }
								/>
								<TextField
									label={ __( 'State or region', 'scanvexa-seo' ) }
									value={ v.region }
									onChange={ ( x ) => set( 'region', x ) }
								/>
								<TextField
									label={ __( 'Postal code', 'scanvexa-seo' ) }
									value={ v.postal }
									onChange={ ( x ) => set( 'postal', x ) }
								/>
								<TextField
									label={ __( 'Country', 'scanvexa-seo' ) }
									help={ __(
										'A two-letter code such as US or GB works best.',
										'scanvexa-seo'
									) }
									value={ v.country }
									onChange={ ( x ) => set( 'country', x ) }
								/>
								<TextField
									label={ __( 'Latitude', 'scanvexa-seo' ) }
									help={ __(
										'A number between -90 and 90, for example 40.7128. Both coordinates are needed.',
										'scanvexa-seo'
									) }
									value={ v.lat }
									onChange={ ( x ) => set( 'lat', x ) }
								/>
								<TextField
									label={ __( 'Longitude', 'scanvexa-seo' ) }
									help={ __(
										'A number between -180 and 180, for example -74.0060.',
										'scanvexa-seo'
									) }
									value={ v.lng }
									onChange={ ( x ) => set( 'lng', x ) }
								/>
							</FieldGrid>
						</Section>

						<Section
							icon="clock"
							title={ __( 'Opening hours', 'scanvexa-seo' ) }
							help={ sprintf(
								/* translators: %d: maximum number of time ranges per day */
								__(
									'Choose Open and set up to %d time ranges per day, for example a lunch and an evening shift.',
									'scanvexa-seo'
								),
								p.range_slots
							) }
						>
							<Hours
								values={ v }
								setValue={ set }
								slots={ p.range_slots }
								days={ p.days }
							/>
							<SpecialDays values={ v } setValue={ set } />
						</Section>

						<Section
							icon="share"
							title={ __( 'Profiles and service areas', 'scanvexa-seo' ) }
							help={ __(
								'Links that confirm your business is real, and the places you serve.',
								'scanvexa-seo'
							) }
						>
							<FieldGrid>
								<TextArea
									label={ __(
										'Social profile and listing URLs',
										'scanvexa-seo'
									) }
									help={ __(
										'One full web address per line (Facebook, Instagram, your directory listing and so on).',
										'scanvexa-seo'
									) }
									rows={ 5 }
									value={ lines( v.social ) }
									onChange={ ( x ) => set( 'social', toLines( x ) ) }
								/>
								<TextArea
									label={ __( 'Service areas', 'scanvexa-seo' ) }
									help={ __(
										'One city, region or neighbourhood per line. Leave empty if you only serve customers at your address.',
										'scanvexa-seo'
									) }
									rows={ 5 }
									value={ lines( v.areas ) }
									onChange={ ( x ) => set( 'areas', toLines( x ) ) }
								/>
							</FieldGrid>
						</Section>

						<Locations values={ v } setValue={ set } max={ p.max_locations } />

						<Section
							icon="code"
							title={ __( 'Shortcodes', 'scanvexa-seo' ) }
							help={ __( 'Show your details on any page:', 'scanvexa-seo' ) }
						>
							<KeyValues
								rows={ [
									[
										<code key="a">[scvx_business_address]</code>,
										__(
											'Address and phone. Options: show_name, show_phone, show_email ("yes" or "no").',
											'scanvexa-seo'
										),
									],
									[
										<code key="h">[scvx_business_hours]</code>,
										__(
											'Weekly hours with an "Open now" note in your site timezone. Options: show_open_now, show_special.',
											'scanvexa-seo'
										),
									],
									[
										<code key="m">[scvx_business_map]</code>,
										__(
											'A plain link to the map. Nothing is loaded from other sites. Option: text.',
											'scanvexa-seo'
										),
									],
								] }
							/>
						</Section>
					</>
				) }
			</SettingsForm>
		</TabPage>
	);
}
