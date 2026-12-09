const { __ } = wp.i18n;

import ProTip from '../../components/pro-tip';

export default function ProTeaser() {
	return (
		<ProTip
			id="bulk_schedule"
			url={ ( window.aimgBulk || {} ).proUrl }
			icon="calendar-alt"
			title={ __(
				'Run this on a schedule',
				'artificial-image-generator'
			) }
			text={ __(
				'Image Generator Pro saves these filters as a daily or weekly schedule, with a monthly AI spend cap. Also in the All Access bundle.',
				'artificial-image-generator'
			) }
		/>
	);
}
