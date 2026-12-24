const { __, sprintf } = wp.i18n;

// Human-readable file size.
export default function fileSize( bytes ) {
	if ( bytes >= 1048576 ) {
		return sprintf(
			/* translators: %s: number of megabytes */
			__( '%s MB', 'artificial-image-generator' ),
			( bytes / 1048576 ).toFixed( 1 )
		);
	}

	return sprintf(
		/* translators: %s: number of kilobytes */
		__( '%s KB', 'artificial-image-generator' ),
		Math.max( bytes ? 1 : 0, Math.round( bytes / 1024 ) )
	);
}
