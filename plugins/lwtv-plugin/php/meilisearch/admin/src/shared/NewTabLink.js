/**
 * A link that opens in a new tab, so the screen it's on keeps its state
 * (range, filters, scroll). Says so the way wp-admin does: a visually hidden
 * "(opens in a new tab)" for screen readers, and the external-link icon.
 */
import { __ } from '@wordpress/i18n';

/**
 * @param {Object}  props             Props.
 * @param {string}  props.href        URL.
 * @param {string}  [props.className] Class names, such as "button".
 * @param {Element} props.children    Link text.
 * @return {Element} Link.
 */
export default function NewTabLink( { href, className, children } ) {
	return (
		<a
			className={ [ 'lwtv-new-tab-link', className ]
				.filter( Boolean )
				.join( ' ' ) }
			href={ href }
			target="_blank"
			rel="noopener noreferrer"
		>
			{ children }
			<span className="screen-reader-text">
				{
					/* translators: Accessibility text for a link that opens in a new tab. */
					__( '(opens in a new tab)', 'lwtv-underscores' )
				}
			</span>
			<span
				aria-hidden="true"
				className="dashicons dashicons-external lwtv-new-tab-link__icon"
			/>
		</a>
	);
}
