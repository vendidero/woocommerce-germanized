<?php
namespace Vendidero\Germanized\Utilities;

defined( 'ABSPATH' ) || exit;

/**
 * Locates elements within (third-party) HTML to insert markup at certain byte offsets
 * without parsing and re-serializing the whole document. Re-serializing (e.g. via DOMDocument::saveHTML())
 * may alter markup which has already been sanitized (e.g. by wp_kses) in an unsafe way.
 *
 * Only available in case WP_HTML_Tag_Processor exists (WP 6.2+).
 */
class HtmlTagProcessor extends \WP_HTML_Tag_Processor {

	/**
	 * Void elements do not have a closing tag.
	 *
	 * @var string[]
	 */
	protected static $void_elements = array( 'AREA', 'BASE', 'BR', 'COL', 'EMBED', 'HR', 'IMG', 'INPUT', 'LINK', 'META', 'SOURCE', 'TRACK', 'WBR' );

	/**
	 * Returns the byte offset right after the end of the n-th (zero-based) element
	 * matching the tag name and the (exact) class attribute value or false in case it could not be located.
	 *
	 * @param string $html
	 * @param string $tag_name
	 * @param string|null $class_attr The exact class attribute value, null to match elements without class attribute.
	 * @param int $occurrence
	 *
	 * @return int|false
	 */
	public static function get_element_end_offset( $html, $tag_name, $class_attr, $occurrence = 0 ) {
		$tag_name  = strtoupper( $tag_name );
		$processor = new self( $html );
		$count     = 0;
		$found     = false;

		while ( $processor->next_tag( array( 'tag_name' => $tag_name ) ) ) {
			$current_class = $processor->get_attribute( 'class' );
			$current_class = is_string( $current_class ) ? $current_class : null;

			if ( $current_class === $class_attr ) {
				if ( $count === $occurrence ) {
					$found = true;
					break;
				}

				++$count;
			}
		}

		if ( ! $found ) {
			return false;
		}

		if ( in_array( $tag_name, self::$void_elements, true ) ) {
			return $processor->get_current_tag_end_offset( $html );
		}

		$depth = 1;

		while ( $processor->next_tag(
			array(
				'tag_name'    => $tag_name,
				'tag_closers' => 'visit',
			)
		) ) {
			if ( $processor->is_tag_closer() ) {
				--$depth;
			} else {
				++$depth;
			}

			if ( 0 === $depth ) {
				return $processor->get_current_tag_end_offset( $html );
			}
		}

		return false;
	}

	/**
	 * Inserts markup at certain byte offsets. Insertions sharing the same offset are inserted in the order passed.
	 *
	 * @param string $html
	 * @param array $insertions Array of array( 'offset' => int, 'html' => string ).
	 *
	 * @return string
	 */
	public static function insert_at_offsets( $html, $insertions ) {
		$grouped = array();

		foreach ( $insertions as $insertion ) {
			$offset = (int) $insertion['offset'];

			if ( $offset < 0 || $offset > strlen( $html ) ) {
				continue;
			}

			if ( ! isset( $grouped[ $offset ] ) ) {
				$grouped[ $offset ] = '';
			}

			$grouped[ $offset ] .= $insertion['html'];
		}

		krsort( $grouped );

		foreach ( $grouped as $offset => $insert ) {
			$html = substr( $html, 0, $offset ) . $insert . substr( $html, $offset );
		}

		return $html;
	}

	/**
	 * Returns the byte offset right after the tag the processor currently points to.
	 *
	 * @param string $html
	 *
	 * @return int|false
	 */
	protected function get_current_tag_end_offset( $html ) {
		$bookmark = 'wc_gzd_tag_end';

		if ( ! $this->set_bookmark( $bookmark ) || ! isset( $this->bookmarks[ $bookmark ] ) ) {
			return false;
		}

		$span  = $this->bookmarks[ $bookmark ];
		$start = isset( $span->start ) ? (int) $span->start : -1;
		$end   = false;

		$this->release_bookmark( $bookmark );

		if ( $start < 0 ) {
			return false;
		}

		if ( isset( $span->length ) ) {
			// WP 6.5+: The span covers the whole tag.
			$end = $start + (int) $span->length;
		} elseif ( isset( $span->end ) ) {
			// WP 6.2 - 6.4: The end may either point to the closing > or right after it.
			$end = (int) $span->end;

			if ( '>' === substr( $html, $end, 1 ) ) {
				++$end;
			}
		}

		// Make sure the offset actually points to the end of a tag.
		if ( false === $end || '>' !== substr( $html, $end - 1, 1 ) ) {
			$end = strpos( $html, '>', $start );
			$end = false !== $end ? $end + 1 : false;
		}

		return $end;
	}
}
