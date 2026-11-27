/**
 * Tiny inline SVG icons (currentColor, decorative). No dependencies.
 */
function Svg( { size = 16, children } ) {
	return (
		<svg
			className="scvx-icon"
			width={ size }
			height={ size }
			viewBox="0 0 24 24"
			fill="none"
			stroke="currentColor"
			strokeWidth="2"
			strokeLinecap="round"
			strokeLinejoin="round"
			aria-hidden="true"
			focusable="false"
		>
			{ children }
		</svg>
	);
}

export const CheckIcon = ( p ) => (
	<Svg { ...p }>
		<path d="M5 12.5l4.5 4.5L19 7.5" />
	</Svg>
);
export const AlertIcon = ( p ) => (
	<Svg { ...p }>
		<path d="M12 4l9 16H3L12 4z" />
		<path d="M12 10v4M12 17.2v.1" />
	</Svg>
);
export const CrossIcon = ( p ) => (
	<Svg { ...p }>
		<path d="M6 6l12 12M18 6L6 18" />
	</Svg>
);
export const InfoIcon = ( p ) => (
	<Svg { ...p }>
		<circle cx="12" cy="12" r="9" />
		<path d="M12 11v5M12 7.8v.1" />
	</Svg>
);
export const SparkleIcon = ( p ) => (
	<Svg { ...p }>
		<path d="M10 4l1.8 4.7L16.5 10.5l-4.7 1.8L10 17l-1.8-4.7L3.5 10.5l4.7-1.8L10 4z" />
		<path d="M18 3v4M16 5h4M18 16v4M16 18h4" />
	</Svg>
);
export const ChevronIcon = ( p ) => (
	<Svg { ...p }>
		<path d="M9 6l6 6-6 6" />
	</Svg>
);
export const RetryIcon = ( p ) => (
	<Svg { ...p }>
		<path d="M20 11a8 8 0 10-2.3 5.7" />
		<path d="M20 4v7h-7" />
	</Svg>
);
export const MinusIcon = ( p ) => (
	<Svg { ...p }>
		<path d="M6 12h12" />
	</Svg>
);
