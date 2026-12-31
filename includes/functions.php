<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if (is_readable(__DIR__ . '/json-efb.php')) {
    require_once __DIR__ . '/json-efb.php';
}
if (is_readable(__DIR__ . '/email-next-steps-efb.php')) {
    require_once __DIR__ . '/email-next-steps-efb.php';
}
if (is_readable(__DIR__ . '/step-bg-functions-efb.php')) {
    require_once __DIR__ . '/step-bg-functions-efb.php';
}
// F16 phase 2: the navigation buttons' markup choice and the admin's high-contrast mode.
if (is_readable(__DIR__ . '/a11y-functions-efb.php')) {
    require_once __DIR__ . '/a11y-functions-efb.php';
}
// PAY00: the payment field's keys (pf_*, pay_act_*) are sanitized by Payments\Field.
if (is_readable(__DIR__ . '/payments/payment-field-functions-efb.php') && is_readable(__DIR__ . '/payments/class-Emsfb-payment-money.php')) {
    require_once __DIR__ . '/payments/class-Emsfb-payment-money.php';
    require_once __DIR__ . '/payments/payment-field-functions-efb.php';
}
// QA r20 M1: the paid amount and currency of a stored payment row (e-mail, entry, exports, portal).
if (is_readable(__DIR__ . '/payments/class-Emsfb-payment-row.php')) {
    require_once __DIR__ . '/payments/class-Emsfb-payment-row.php';
}

/**
 * Return whether a genuinely new installation should show first-run setup.
 *
 * The installation marker is intentionally required. An unselected package
 * alone is not enough: existing sites and plugin updates can also use package
 * type 0 and must never be shown the first-run email guide.
 */
if ( ! function_exists( 'emsfb_onboarding_pending_efb' ) ) {
	function emsfb_onboarding_pending_efb() {
		return (bool) get_option( 'emsfb_onboarding_initial_install', false )
			&& (bool) get_option( 'emsfb_onboarding_pending', false );
	}
}

/**
 * Record that first-run setup is over, and return whether this call ended it.
 *
 * Finishing is an event, not a confirmation: running the email delivery test is
 * the whole point of the guide, so whatever performs one closes the guide. The
 * pending flag is the only thing consulted here - a site that has already
 * finished keeps its original completion date rather than being restamped by
 * every later test.
 */
if ( ! function_exists( 'emsfb_complete_onboarding_efb' ) ) {
	function emsfb_complete_onboarding_efb() {
		if ( ! (bool) get_option( 'emsfb_onboarding_pending', false ) ) {
			return false;
		}

		update_option( 'emsfb_onboarding_pending', 0, false );
		update_option( 'emsfb_onboarding_completed_at', current_time( 'mysql' ), false );

		return true;
	}
}

/**
 * Return markup that wpautop() cannot damage.
 *
 * WordPress runs wpautop() on the_content at priority 10 and do_shortcode() at
 * 11, so shortcode output normally escapes it. A fair number of themes and page
 * builders break that order: they re-register wpautop after priority 11, or
 * they call wpautop( do_shortcode( $text ) ) themselves on module content. When
 * that happens every blank line in the form markup turns into a paragraph and
 * every remaining newline into a <br>, which is why a form that looks right in
 * the admin preview - where the_content filters never run - comes apart on the
 * frontend, with stray paragraphs sitting between the fields.
 *
 * Rather than fight each theme for filter position, the markup is made
 * uninteresting to wpautop: with no newline left for it to act on there is
 * nothing to convert. Newlines between tags mean nothing to the browser, so the
 * rendered result is unchanged on sites that were never affected.
 */
if ( ! function_exists( 'emsfb_autop_safe_markup_efb' ) ) {
	function emsfb_autop_safe_markup_efb( $html ) {
		if ( ! is_string( $html ) || '' === trim( $html ) ) {
			return $html;
		}

		/* Four elements whose content is not ordinary markup, held aside under a
		 * token so none of the passes below can reach into them, and each given
		 * only the treatment its own content can take. */
		$protected = array();
		$stashed   = preg_replace_callback(
			// The lookbehind makes the wrapping below safe to run twice: a block
			// already carrying its hidden parent is left as it is.
			'#(?<!<div class="efb d-none">)<(script|style|pre|textarea)\b([^>]*)>(.*?)</\1\s*>#is',
			static function ( $match ) use ( &$protected ) {
				$tag  = strtolower( $match[1] );
				$body = $match[3];

				if ( 'textarea' === $tag ) {
					/* Rendered verbatim, so its line breaks have to survive as
					 * line breaks. A character reference reads back as one when
					 * the browser parses the control's value and gives wpautop
					 * nothing to act on. Only the content is rewritten - doing
					 * this to the open tag would glue its attributes together. */
					$body = str_replace( array( "\r\n", "\r", "\n" ), '&#10;', $body );
				} elseif ( 'pre' !== $tag ) {
					/* Blank lines are the only thing wpautop reacts to, and in
					 * CSS or JavaScript they carry no meaning. A single newline
					 * stays: dropping the break after a // comment would comment
					 * out the rest of the block. <pre> is excluded because its
					 * whitespace is content, and wpautop protects it already. */
					$collapsed = preg_replace( '/(?:\r\n|\r|\n)[ \t]*(?:(?:\r\n|\r|\n)[ \t]*)+/', "\n", $body );
					if ( null !== $collapsed ) {
						$body = $collapsed;
					}
				}

				if ( 'script' === $tag ) {
					/* wpautop reads the whole document as text, script bodies
					 * included, so a </div> inside a template literal is a place
					 * it will cut - which is how paragraph tags ended up spliced
					 * into the middle of the panel markup this JS builds. In
					 * JavaScript "<\/div>" and "</div>" are the same string, and
					 * the escaped form is invisible to that search. */
					$body = str_replace( '</', '<\\/', $body );
				}

				$block = '<' . $match[1] . $match[2] . '>' . $body . '</' . $match[1] . '>';

				if ( 'script' === $tag ) {
					/* wpautop does not count script as a block tag, so a piece of
					 * content starting with one keeps the paragraph wrapped
					 * around it - an empty paragraph with a margin, on the page.
					 * A hidden block-level parent gives that piece a block tag to
					 * start with. d-none draws no box at all, so it cannot reach
					 * the layout, and the rule ships in bootstrap.min-efb.css. */
					$block = '<div class="efb d-none">' . $block . '</div>';
				}

				$token = '<!--emsfb-autop-' . count( $protected ) . '-->';

				$protected[ $token ] = $block;

				return $token;
			},
			$html
		);
		if ( null === $stashed ) {
			// PCRE gave up (backtrack limit on a very large form). Untouched
			// markup is still the markup that worked before this guard existed.
			return $html;
		}

		/* A hidden input renders nothing at all, whatever the stylesheet says,
		 * so a block-level parent around one cannot move anything on the page -
		 * and it gives wpautop the block tag it needs to leave the piece of
		 * content alone. Two guards: [^<>] keeps the match from running past a
		 * malformed input into the next element, and the lookbehind leaves an
		 * input that already has its parent alone. */
		$stashed = preg_replace(
			'#(?<!<div class="efb d-none">)(<input\b[^<>]*\btype=(["\'])hidden\2[^<>]*>)#i',
			'<div class="efb d-none">$1</div>',
			$stashed
		);
		if ( null === $stashed ) {
			return $html;
		}

		/* The build markers - <!--startTag file-->, <!-- end body_efb--> and the
		 * rest - are read by nobody, and they are what wpautop trips over worst:
		 * a chunk that opens with a comment instead of a block tag keeps the
		 * paragraph wpautop puts around it, and the browser closing that
		 * paragraph before the field's own <div> is the empty <p></p> that
		 * shows up between the fields. Held-aside script and style blocks are
		 * already tokens by now, so their contents are out of reach. */
		$uncommented = preg_replace( '/<!--(?!emsfb-autop-)(?:(?!-->).)*-->/s', '', $stashed );
		if ( null === $uncommented ) {
			$uncommented = $stashed;
		}

		$flattened = preg_replace( '/[ \t]*(?:\r\n|\r|\n)+[ \t]*/', ' ', $uncommented );
		if ( null === $flattened ) {
			return $html;
		}

		return trim( $protected ? strtr( $flattened, $protected ) : $flattened );
	}
}

/* ==========================================================================
 * Steps process + progress bar - server side of the shared markup
 * --------------------------------------------------------------------------
 * The front end builds the same tree the builder canvas and the preview build
 * in JavaScript; the JS half lives in
 * includes/admin/assets/js/steps-progress-builder-efb.js and the markup
 * contract is documented at the top of
 * includes/admin/assets/css/steps-progress-efb.css. Anything changed in one
 * half has to be changed in the other, which is why both halves are
 * deliberately shaped the same way and named after each other.
 *
 * The default for both settings is 'classic' - the shape the plugin has always
 * drawn. A form that never picked a style therefore renders exactly what it
 * rendered before these existed, and inlines none of the new CSS or JS.
 * ========================================================================== */

/**
 * Resolve one of the plugin's stored colour classes to the hex it paints with.
 *
 * A colour is stored as a class and never as a value: "btn-colorDEfb-4636f1"
 * for anything picked from the colour wheel, "text-pinkEfb" for one of the
 * presets. Both shapes have to resolve to the colour the form is actually
 * drawn in, so the steps and the progress indicator can be tinted with it.
 */
if ( ! function_exists( 'efb_steps_color_hex_efb' ) ) {
	function efb_steps_color_hex_efb( $class, $fallback = '#202a8d' ) {
		$named = array(
			'primary'   => '#0d6efd', 'success' => '#198754', 'secondary' => '#6c757d',
			'danger'    => '#ff455f', 'warning' => '#e9c31a', 'info'      => '#31d2f2',
			'light'     => '#fbfbfb', 'darkb'   => '#202a8d', 'labelEfb'  => '#898aa9',
			'd'         => '#83859f', 'pinkEfb' => '#ff4b93', 'white'     => '#ffffff',
			'dark'      => '#212529', 'muted'   => '#777777',
		);

		$class = is_string( $class ) ? trim( $class ) : '';
		if ( $class === '' ) {
			return $fallback;
		}
		if ( strpos( $class, '#' ) === 0 ) {
			return preg_match( '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $class ) ? $class : $fallback;
		}

		$at = strpos( $class, 'colorDEfb-' );
		if ( $at !== false ) {
			$hex = preg_replace( '/[^0-9a-fA-F]/', '', substr( $class, $at + strlen( 'colorDEfb-' ) ) );
			if ( strlen( $hex ) >= 6 ) {
				return '#' . substr( $hex, 0, 6 );
			}
			if ( strlen( $hex ) === 3 ) {
				return '#' . $hex;
			}
			return $fallback;
		}

		$name = preg_replace( '/^(btn-outline-|btn-|text-|bg-|border-)/', '', $class );
		return isset( $named[ $name ] ) ? $named[ $name ] : $fallback;
	}
}

if ( ! function_exists( 'efb_steps_rgb_efb' ) ) {
	function efb_steps_rgb_efb( $hex ) {
		$h = ltrim( (string) $hex, '#' );
		if ( strlen( $h ) === 3 ) {
			$h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
		}
		if ( strlen( $h ) < 6 ) {
			return array( 32, 42, 141 );
		}
		return array(
			hexdec( substr( $h, 0, 2 ) ),
			hexdec( substr( $h, 2, 2 ) ),
			hexdec( substr( $h, 4, 2 ) ),
		);
	}
}

/** ratio < 0 darkens towards black, ratio > 0 washes out towards white. */
if ( ! function_exists( 'efb_steps_shade_efb' ) ) {
	function efb_steps_shade_efb( $hex, $ratio ) {
		$c      = efb_steps_rgb_efb( $hex );
		$target = $ratio < 0 ? 0 : 255;
		$k      = abs( $ratio );
		$out    = '#';
		foreach ( $c as $channel ) {
			$v    = (int) round( $channel + ( $target - $channel ) * $k );
			$v    = max( 0, min( 255, $v ) );
			$out .= str_pad( dechex( $v ), 2, '0', STR_PAD_LEFT );
		}
		return $out;
	}
}

/**
 * Pick a readable colour for text that sits on top of a filled shape.
 *
 * Only used where a caption or a glyph really is drawn over the fill - on a
 * filled pill or chevron, or inside a filled circle. Everywhere else the step's
 * own icon_color and label_text_color stay in charge, which is the whole point
 * of keeping those classes on the markup.
 */
if ( ! function_exists( 'efb_steps_on_accent_efb' ) ) {
	function efb_steps_on_accent_efb( $hex ) {
		$c   = efb_steps_rgb_efb( $hex );
		$lum = ( $c[0] * 0.299 + $c[1] * 0.587 + $c[2] * 0.114 ) / 255;
		return $lum > 0.62 ? '#1b1f3b' : '#ffffff';
	}
}

/**
 * Every shade one colour needs, derived from that colour alone.
 *
 * The track and the hairlines are the author's colour washed out rather than a
 * grey picked here, so a blue form gets a blue-grey track and a pink one a
 * pink-grey track without either having to be configured.
 */
if ( ! function_exists( 'efb_steps_palette_efb' ) ) {
	function efb_steps_palette_efb( $class, $fallback = '#202a8d' ) {
		$accent = efb_steps_color_hex_efb( $class, $fallback );
		$c      = efb_steps_rgb_efb( $accent );
		return array(
			'accent'      => $accent,
			'accent_dark' => efb_steps_shade_efb( $accent, -0.28 ),
			'soft'        => 'rgba(' . $c[0] . ',' . $c[1] . ',' . $c[2] . ',.16)',
			'on_accent'   => efb_steps_on_accent_efb( $accent ),
			'track'       => efb_steps_shade_efb( $accent, 0.88 ),
			'line'        => efb_steps_shade_efb( $accent, 0.78 ),
			'bg'          => efb_steps_shade_efb( $accent, 0.92 ),
		);
	}
}

/**
 * The custom properties the wrapper carries.
 *
 * Inline rather than in the stylesheet because several forms can share a page
 * and each one is tinted with its own progress colour, while they all answer to
 * the same .efb-sp class.
 */
if ( ! function_exists( 'efb_steps_style_vars_efb' ) ) {
	function efb_steps_style_vars_efb( $class, $fallback = '#202a8d' ) {
		$p = efb_steps_palette_efb( $class, $fallback );
		return '--efb-sp-accent:' . $p['accent']
			. ';--efb-sp-accent-dark:' . $p['accent_dark']
			. ';--efb-sp-soft:' . $p['soft']
			. ';--efb-sp-on-accent:' . $p['on_accent']
			. ';--efb-sp-track:' . $p['track']
			. ';--efb-sp-line:' . $p['line'];
	}
}

/**
 * The class that carries one step's own palette.
 *
 * One class per distinct colour, the way the plugin already handles every other
 * per-field colour. A form whose steps all share one icon colour - which is the
 * default - prints a single rule, instead of repeating five custom properties
 * on every one of twenty <li>.
 */
if ( ! function_exists( 'efb_steps_color_class_efb' ) ) {
	function efb_steps_color_class_efb( $icon_color_class ) {
		return 'efb-sp-c-' . strtolower( ltrim( efb_steps_color_hex_efb( $icon_color_class ), '#' ) );
	}
}

if ( ! function_exists( 'efb_steps_color_rules_efb' ) ) {
	function efb_steps_color_rules_efb( array $icon_color_classes ) {
		$seen = array();
		$css  = '';
		foreach ( $icon_color_classes as $class ) {
			$hex = efb_steps_color_hex_efb( $class );
			$key = strtolower( ltrim( $hex, '#' ) );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$p            = efb_steps_palette_efb( $hex );
			$css         .= '.efb-sp .efb-sp-c-' . $key . '{'
				. '--efb-sp-dot:' . $p['accent']
				. ';--efb-sp-dot-on:' . $p['on_accent']
				. ';--efb-sp-dot-soft:' . $p['soft']
				. ';--efb-sp-dot-line:' . $p['line']
				. ';--efb-sp-dot-bg:' . $p['bg'] . '}';
		}
		return $css;
	}
}

if ( ! function_exists( 'efb_steps_style_name_efb' ) ) {
	function efb_steps_style_name_efb( $value ) {
		$allowed = array( 'classic', 'circles', 'pills', 'chevrons' );
		$value   = is_string( $value ) ? $value : '';
		return in_array( $value, $allowed, true ) ? $value : 'classic';
	}
}

if ( ! function_exists( 'efb_progress_style_name_efb' ) ) {
	function efb_progress_style_name_efb( $value ) {
		$allowed = array( 'classic', 'bar', 'segments', 'ring' );
		$value   = is_string( $value ) ? $value : '';
		return in_array( $value, $allowed, true ) ? $value : 'classic';
	}
}

/**
 * Ten is where step captions stop fitting on a desktop row, twenty is where the
 * dots themselves start to touch. Both tiers are handled entirely in CSS; this
 * only decides which of them applies.
 */
if ( ! function_exists( 'efb_steps_density_class_efb' ) ) {
	function efb_steps_density_class_efb( $total ) {
		$cls = '';
		if ( $total > 10 ) {
			$cls .= ' efb-sp--compact';
		}
		if ( $total > 20 ) {
			$cls .= ' efb-sp--dense';
		}
		return $cls;
	}
}

/**
 * Whether this form needs the wrapper at all.
 *
 * The wrapper exists only to carry the shared colours and the compact
 * threshold, so a form on the classic styles throughout does not get one -
 * which is also what keeps efbStepsSyncEfb() from claiming a classic row, and
 * what lets the front end skip the whole stylesheet and runtime.
 */
if ( ! function_exists( 'efb_steps_needs_shell_efb' ) ) {
	function efb_steps_needs_shell_efb( $args ) {
		$show_steps    = ! isset( $args['show_steps'] ) || $args['show_steps'];
		$show_progress = ! isset( $args['show_progress'] ) || $args['show_progress'];
		$steps_style   = efb_steps_style_name_efb( isset( $args['steps_style'] ) ? $args['steps_style'] : '' );
		$prog_style    = efb_progress_style_name_efb( isset( $args['progress_style'] ) ? $args['progress_style'] : '' );

		return ( $show_steps && 'classic' !== $steps_style ) || ( $show_progress && 'classic' !== $prog_style );
	}
}

/**
 * Whether the caption above the row is worth printing.
 *
 * Two things make it redundant. A ring names the step itself, so printing the
 * caption as well says the same thing twice. A classic steps row keeps all of
 * its captions at every width, and the form's own heading names the current one
 * above it, so there too the caption adds nothing. What is left is the case the
 * caption exists for: one of the new rows, where the captions are dropped once
 * they stop fitting, and a form with no row at all, where CSS shows it at every
 * width rather than only on a phone.
 */
if ( ! function_exists( 'efb_steps_wants_header_efb' ) ) {
	function efb_steps_wants_header_efb( $args ) {
		$show_progress  = ! isset( $args['show_progress'] ) || $args['show_progress'];
		$show_steps     = ! isset( $args['show_steps'] ) || $args['show_steps'];
		$progress_style = efb_progress_style_name_efb( isset( $args['progress_style'] ) ? $args['progress_style'] : '' );
		$steps_style    = efb_steps_style_name_efb( isset( $args['steps_style'] ) ? $args['steps_style'] : '' );

		if ( $show_progress && 'ring' === $progress_style ) {
			return false;
		}
		return ! ( $show_steps && 'classic' === $steps_style );
	}
}

if ( ! function_exists( 'efb_steps_counter_text_efb' ) ) {
	function efb_steps_counter_text_efb( $current, $total, $lan_text = array() ) {
		$tpl = isset( $lan_text['stepXofY'] ) && $lan_text['stepXofY'] !== ''
			? $lan_text['stepXofY']
			/* translators: 1: current step number, 2: total number of steps */
			: esc_html__( 'Step %1$s of %2$s', 'easy-form-builder' );
		return str_replace( array( '%1$s', '%2$s' ), array( $current, $total ), $tpl );
	}
}

if ( ! function_exists( 'efb_steps_complete_text_efb' ) ) {
	function efb_steps_complete_text_efb( $percent, $lan_text = array() ) {
		$tpl = isset( $lan_text['percentComplete'] ) && $lan_text['percentComplete'] !== ''
			? $lan_text['percentComplete']
			/* translators: %s: completion percentage, already formatted with a percent sign */
			: esc_html__( '%s complete', 'easy-form-builder' );
		return str_replace( '%s', $percent . '%', $tpl );
	}
}

/**
 * The state class one step carries.
 *
 * Recomputed from the current step rather than toggled, so a step that has been
 * left behind can be drawn as done - the classic markup only ever knew which
 * step was current. `active` is kept alongside `is-active` because the plugin's
 * older selectors, and third-party CSS in the wild, still look for it.
 */
if ( ! function_exists( 'efb_steps_item_class_efb' ) ) {
	function efb_steps_item_class_efb( $num, $current, $icon_color = '', $icon = '', $steps_style = 'circles' ) {
		$num     = (int) $num;
		$current = (int) $current;

		/* The classic row keeps the class list it has always had, so the rules
		 * in style-efb.css - which are scoped to a <ul> without efb-sp__steps -
		 * still match it and nothing about it moves. */
		if ( 'classic' === efb_steps_style_name_efb( $steps_style ) ) {
			return trim( 'efb ' . $icon_color . ' ' . $icon . ( $num === $current ? ' active' : '' ) );
		}

		$state = $num < $current ? 'is-done' : ( $num === $current ? 'is-active' : 'is-todo' );
		return trim(
			'efb efb-sp__item ' . $state . ' ' . efb_steps_color_class_efb( $icon_color )
			. ' ' . $icon_color . ' ' . $icon . ( $num === $current ? ' active' : '' )
		);
	}
}

if ( ! function_exists( 'efb_steps_wrap_open_efb' ) ) {
	function efb_steps_wrap_open_efb( $args ) {
		$steps_style    = efb_steps_style_name_efb( isset( $args['steps_style'] ) ? $args['steps_style'] : '' );
		$progress_style = efb_progress_style_name_efb( isset( $args['progress_style'] ) ? $args['progress_style'] : '' );
		$total          = isset( $args['total'] ) ? (int) $args['total'] : 1;
		$form_id        = isset( $args['form_id'] ) ? $args['form_id'] : '';
		$accent_class   = isset( $args['accent_class'] ) ? $args['accent_class'] : '';
		$rtl            = ! empty( $args['rtl'] );
		$show_steps     = ! isset( $args['show_steps'] ) || $args['show_steps'];

		$cls = 'efb efb-sp efb-sp--' . $steps_style . ' efb-sp--prog-' . $progress_style . efb_steps_density_class_efb( $total );
		/* Only a form with no row at all - not one with a classic row, which
		 * carries its own captions - needs the caption forced on at every
		 * width. */
		if ( ! $show_steps ) {
			$cls .= ' efb-sp--norow';
		}
		if ( $rtl ) {
			$cls .= ' efb-sp--rtl';
		}

		return sprintf(
			'<div class="%1$s" data-formid="%2$s" data-steps-style="%3$s" data-progress-style="%4$s" style="%5$s">',
			esc_attr( $cls ),
			esc_attr( $form_id ),
			esc_attr( $steps_style ),
			esc_attr( $progress_style ),
			esc_attr( efb_steps_style_vars_efb( $accent_class ) )
		);
	}
}

/**
 * The caption that stands in for the step titles once they no longer fit - on a
 * long form, on every phone, and whenever the steps row is not drawn. It is
 * always printed and CSS decides whether it is shown, so the runtime never has
 * to insert it later.
 */
if ( ! function_exists( 'efb_steps_header_efb' ) ) {
	function efb_steps_header_efb( $args ) {
		$current  = isset( $args['current'] ) ? (int) $args['current'] : 1;
		$total    = isset( $args['total'] ) ? (int) $args['total'] : 1;
		$name     = isset( $args['current_name'] ) ? $args['current_name'] : '';
		$form_id  = isset( $args['form_id'] ) ? $args['form_id'] : '';
		$lan_text = isset( $args['lan_text'] ) ? $args['lan_text'] : array();

		return sprintf(
			'<div class="efb efb-sp__current" data-formid="%1$s"><span class="efb efb-sp__counter">%2$s</span><span class="efb efb-sp__curname">%3$s</span></div>',
			esc_attr( $form_id ),
			esc_html( efb_steps_counter_text_efb( $current, $total, $lan_text ) ),
			esc_html( $name )
		);
	}
}

/**
 * The classic progress bar, unchanged.
 *
 * The author's colour on the track and a striped animated fill over it - kept
 * exactly as it was so a form that never picked a style renders what it always
 * rendered, down to the class list.
 */
if ( ! function_exists( 'efb_steps_classic_progress_efb' ) ) {
	function efb_steps_classic_progress_efb( $args ) {
		$current = isset( $args['current'] ) ? (int) $args['current'] : 1;
		$total   = isset( $args['total'] ) ? (int) $args['total'] : 1;
		$form_id = isset( $args['form_id'] ) ? $args['form_id'] : '';
		$accent  = isset( $args['accent_class'] ) ? $args['accent_class'] : '';
		$total   = $total > 0 ? $total : 1;
		$percent = round( ( $current / $total ) * 100, 2 );

		/* The gap under the bar is a margin rather than the <br> that used to
		 * sit here: a bare <br> between two blocks is one of the pieces wpautop
		 * wraps in a paragraph of its own. The class carries the same 32px the
		 * line break produced. */
		return '<div class="efb d-flex justify-content-center efb-progress-gap" id="f-progress-efb" data-formid="' . esc_attr( $form_id ) . '">'
			. '<div class="efb progress mx-3 w-100 ' . esc_attr( $accent ) . '">'
			. '<div class="efb progress-bar-efb progress-bar-striped progress-bar-animated" role="progressbar" aria-label="' . esc_attr( efb_progress_name_efb() ) . '"'
			. ' aria-valuemin="0" aria-valuemax="100" style="width: ' . esc_attr( $percent ) . '%;"'
			. ' data-formid="' . esc_attr( $form_id ) . '"></div>'
			. '</div></div>';
	}
}

/**
 * The progress block, in whichever of the four shapes the form asked for.
 *
 * In the three new shapes the author's colour class moves onto the fill. It
 * used to sit on the track, which painted the whole strip and left the fill
 * showing nothing but a stripe pattern - the bar never actually read as
 * progress. The classic shape keeps that behaviour on purpose.
 */
if ( ! function_exists( 'efb_progress_name_efb' ) ) {
	/** F16: the progress bar's accessible name (WCAG 4.1.2; axe aria-progressbar-name). */
	function efb_progress_name_efb() {
		/* translators: F16 the name a screen reader gives the form's step progress bar */
		return function_exists( '__' ) ? __( 'Form progress', 'easy-form-builder' ) : 'Form progress';
	}
}
if ( ! function_exists( 'efb_steps_progress_efb' ) ) {
	function efb_steps_progress_efb( $args ) {
		$style = efb_progress_style_name_efb( isset( $args['progress_style'] ) ? $args['progress_style'] : '' );
		if ( 'classic' === $style ) {
			return efb_steps_classic_progress_efb( $args );
		}

		$current  = isset( $args['current'] ) ? (int) $args['current'] : 1;
		$total    = isset( $args['total'] ) ? (int) $args['total'] : 1;
		$form_id  = isset( $args['form_id'] ) ? $args['form_id'] : '';
		$name     = isset( $args['current_name'] ) ? $args['current_name'] : '';
		$accent   = isset( $args['accent_class'] ) ? $args['accent_class'] : '';
		$lan_text = isset( $args['lan_text'] ) ? $args['lan_text'] : array();

		$total = $total > 0 ? $total : 1;
		/* Two numbers on purpose: the width and the arc want the exact fraction,
		 * the caption wants something a person can read. "66.67%" beside "Step 2
		 * of 3" is noise. */
		$percent  = round( ( $current / $total ) * 100, 2 );
		$readable = (int) round( $percent );
		$counter  = efb_steps_counter_text_efb( $current, $total, $lan_text );
		$attrs    = ' id="f-progress-efb" data-formid="' . esc_attr( $form_id ) . '"';

		$meta = sprintf(
			'<div class="efb efb-sp__meta"><span class="efb efb-sp__metaname">%1$s</span><span class="efb efb-sp__pct">%2$s%%</span></div>',
			esc_html( $counter ),
			esc_html( $readable )
		);

		if ( $style === 'segments' ) {
			$segs = '';
			for ( $i = 1; $i <= $total; $i++ ) {
				$state = $i < $current ? 'is-done' : ( $i === $current ? 'is-active' : 'is-todo' );
				$segs .= '<span class="efb efb-sp__seg ' . $state . '"></span>';
			}
			return '<div class="efb efb-sp__prog efb-progress-gap"' . $attrs . '><div class="efb efb-sp__segs">' . $segs . '</div>' . $meta . '</div>';
		}

		if ( $style === 'ring' ) {
			return '<div class="efb efb-sp__prog efb-progress-gap"' . $attrs . '>'
				. '<div class="efb efb-sp__ringwrap">'
				. '<div class="efb efb-sp__ring" style="--efb-sp-pct:' . esc_attr( $percent ) . '">'
				. '<span class="efb efb-sp__ring-in">' . esc_html( $current . '/' . $total ) . '</span>'
				. '</div>'
				. '<div class="efb efb-sp__ringtext">'
				. '<span class="efb efb-sp__curname">' . esc_html( $name ) . '</span>'
				. '<span class="efb efb-sp__ringsub">' . esc_html( $counter ) . ' &middot; ' . esc_html( efb_steps_complete_text_efb( $readable, $lan_text ) ) . '</span>'
				. '</div></div></div>';
		}

		return '<div class="efb efb-sp__prog efb-progress-gap"' . $attrs . '>' . $meta
			. '<div class="efb progress efb-sp__track">'
			. '<div class="efb progress-bar-efb efb-sp__fill ' . esc_attr( $accent ) . '" role="progressbar" aria-label="' . esc_attr( efb_progress_name_efb() ) . '"'
			. ' aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . esc_attr( $percent ) . '"'
			. ' style="width:' . esc_attr( $percent ) . '%;" data-formid="' . esc_attr( $form_id ) . '"></div>'
			. '</div></div>';
	}
}

/* --------------------------------------------------------------------------
 * Assets. Nothing below is enqueued on the front end: the chunks a form needs
 * are printed inside the form's own <style> and <script>, so a page with a
 * classic form makes no extra request and downloads no rule it cannot use.
 * ----------------------------------------------------------------------- */

/**
 * Read one asset file once per request.
 *
 * Several forms can share a page and each of them asks for its chunks, so the
 * file is memoised rather than re-read. Missing file returns '' - a form that
 * renders without its stylesheet is wrong, but it is not worth a fatal.
 */
if ( ! function_exists( 'efb_steps_asset_source_efb' ) ) {
	function efb_steps_asset_source_efb( $relative ) {
		static $cache = array();
		if ( isset( $cache[ $relative ] ) ) {
			return $cache[ $relative ];
		}
		/* Resolved from the constant when it exists and from this file's own
		 * location otherwise, so a standalone harness that never boots the
		 * plugin can still read the chunks. The constant carries a trailing
		 * slash of its own. */
		$root = defined( 'EMSFB_PLUGIN_DIRECTORY' ) ? EMSFB_PLUGIN_DIRECTORY : dirname( __DIR__ );
		$path = rtrim( $root, "/\\" ) . '/' . ltrim( $relative, '/' );
		$src  = is_readable( $path ) ? file_get_contents( $path ) : '';
		$cache[ $relative ] = is_string( $src ) ? $src : '';
		return $cache[ $relative ];
	}
}

/**
 * Split steps-progress-efb.css on its `== efb-sp:<name> ==` markers.
 *
 * Returns name => css. Anything before the first marker is the file's own
 * header comment and is dropped.
 */
if ( ! function_exists( 'efb_steps_css_chunks_efb' ) ) {
	function efb_steps_css_chunks_efb() {
		static $chunks = null;
		if ( null !== $chunks ) {
			return $chunks;
		}

		$chunks = array();
		$src    = efb_steps_asset_source_efb( 'includes/admin/assets/css/steps-progress-efb.css' );
		if ( '' === $src ) {
			return $chunks;
		}

		$parts = preg_split( '/\/\*\s*==\s*efb-sp:([a-z0-9\-]+)\s*==\s*\*\//', $src, -1, PREG_SPLIT_DELIM_CAPTURE );
		for ( $i = 1; $i < count( $parts ); $i += 2 ) {
			$name = $parts[ $i ];
			$body = isset( $parts[ $i + 1 ] ) ? $parts[ $i + 1 ] : '';
			$chunks[ $name ] = isset( $chunks[ $name ] ) ? $chunks[ $name ] . $body : $body;
		}
		return $chunks;
	}
}

/**
 * Squeeze a stylesheet for inlining.
 *
 * Comments and the indentation they are wrapped in are what make this file
 * readable, and none of it means anything to a browser. Deliberately
 * conservative: it drops comments and collapses runs of whitespace, and does
 * not try to rewrite selectors or values.
 */
if ( ! function_exists( 'efb_steps_squeeze_css_efb' ) ) {
	function efb_steps_squeeze_css_efb( $css ) {
		$css = preg_replace( '#/\*.*?\*/#s', '', $css );
		$css = preg_replace( '/\s+/', ' ', $css );
		/* Only the spaces that can never be part of a value or a selector: a
		 * declaration's colon is always followed by one, a comma in a selector
		 * list or an rgba() never needs one, and no selector in this file ends
		 * in a descendant combinator before a brace. */
		$css = str_replace(
			array( ' {', '{ ', ' }', '} ', '; ', ': ', ', ', ' >', '> ' ),
			array( '{', '{', '}', '}', ';', ':', ',', '>', '>' ),
			$css
		);
		return trim( str_replace( ';}', '}', $css ) );
	}
}

/**
 * Squeeze the runtime for inlining.
 *
 * Comments and indentation are two thirds of that file and none of it means
 * anything to a browser. Deliberately the least a minifier can do: block
 * comments out, indentation and blank lines out, every newline and every token
 * left exactly where it was, so no statement can be joined to the next one.
 * Only ever applied to the plugin's own runtime file, which is written with
 * semicolons and without line comments precisely so this stays safe.
 */
if ( ! function_exists( 'efb_steps_squeeze_js_efb' ) ) {
	function efb_steps_squeeze_js_efb( $js ) {
		$js = preg_replace( '#/\*.*?\*/#s', '', $js );
		$js = preg_replace( '/^[ \t]+/m', '', $js );
		$js = preg_replace( '/(?:\r?\n){2,}/', "\n", $js );
		return trim( $js );
	}
}

/**
 * The stylesheet this form needs, and nothing else.
 *
 * base plus one steps chunk plus one progress chunk - a form on the classic
 * styles throughout gets an empty string and no <style> is printed at all.
 */
if ( ! function_exists( 'efb_steps_inline_css_efb' ) ) {
	function efb_steps_inline_css_efb( $args ) {
		if ( ! efb_steps_needs_shell_efb( $args ) ) {
			return '';
		}

		$show_steps    = ! isset( $args['show_steps'] ) || $args['show_steps'];
		$show_progress = ! isset( $args['show_progress'] ) || $args['show_progress'];
		$steps_style   = efb_steps_style_name_efb( isset( $args['steps_style'] ) ? $args['steps_style'] : '' );
		$prog_style    = efb_progress_style_name_efb( isset( $args['progress_style'] ) ? $args['progress_style'] : '' );

		$wanted = array( 'base' );
		if ( $show_steps && 'classic' !== $steps_style ) {
			$wanted[] = 'steps-' . $steps_style;
		}
		if ( $show_progress && 'classic' !== $prog_style ) {
			$wanted[] = 'prog-' . $prog_style;
		}

		/* Two styled forms on one page would otherwise print the same chunks
		 * twice, so each chunk is claimed by the first form that needs it.
		 *
		 * Keyed by form rather than a plain "already sent" flag: a page builder
		 * that runs do_shortcode() over the same content twice - for an excerpt
		 * and then for the body - would otherwise hand the second, kept render a
		 * form with no stylesheet at all. A form that asks again is re-rendering
		 * and gets its chunks back; only a different form is told they have
		 * already been brought to this page. */
		static $claimed = array();

		$owner  = isset( $args['form_id'] ) ? (string) $args['form_id'] : '';
		$chunks = efb_steps_css_chunks_efb();
		$css    = '';
		foreach ( $wanted as $name ) {
			if ( ! isset( $chunks[ $name ] ) ) {
				continue;
			}
			if ( isset( $claimed[ $name ] ) && $claimed[ $name ] !== $owner ) {
				continue;
			}
			$claimed[ $name ] = $owner;
			$css             .= $chunks[ $name ];
		}

		return efb_steps_squeeze_css_efb( $css );
	}
}

/**
 * The runtime this form needs, or nothing.
 *
 * Only a form using one of the new styles has an .efb-sp wrapper for the
 * runtime to move, and every caller of efbStepsSyncEfb() guards on its
 * existence, so a classic form simply keeps the older code path.
 */
if ( ! function_exists( 'efb_steps_inline_runtime_efb' ) ) {
	function efb_steps_inline_runtime_efb( $args ) {
		if ( ! efb_steps_needs_shell_efb( $args ) ) {
			return '';
		}
		/* Printed once per page however many styled forms are on it: the file
		 * defines one guarded global, so a second copy would be several
		 * kilobytes that do nothing. Claimed by form for the same reason the
		 * chunks are - a second do_shortcode() pass over the same content has to
		 * get its runtime back. */
		static $claimed_by = null;

		$owner = isset( $args['form_id'] ) ? (string) $args['form_id'] : '';
		if ( null !== $claimed_by && $claimed_by !== $owner ) {
			return '';
		}
		$claimed_by = $owner;

		return efb_steps_squeeze_js_efb(
			efb_steps_asset_source_efb( 'includes/admin/assets/js/steps-progress-runtime-efb.js' )
		);
	}
}

/*
 * Add-on translations.
 *
 * A migrated add-on ships its dashboard phrases in its own text domain,
 * efb-<slug>, as vendor/<slug>/languages/efb-<slug>-<locale>.po|.mo|.l10n.php,
 * next to a locales.json that lists every locale the package contains. The
 * loader reads those files, the pruner keeps only the locales this site uses,
 * and a locale found missing later is downloaded again from an EFB admin
 * screen by efbFunction::process_addon_i18n_refetch_efb().
 */

if ( ! function_exists( 'emsfb_addon_i18n_can_efb' ) ) {
	/**
	 * Whether an optional PHP function may be called (php.ini disable_functions).
	 *
	 * @param string $function_name PHP function name.
	 * @return bool
	 */
	function emsfb_addon_i18n_can_efb( $function_name ) {
		return function_exists( 'emsfb_is_php_function_available_efb' )
			? (bool) emsfb_is_php_function_available_efb( $function_name )
			: function_exists( $function_name );
	}
}

if ( ! function_exists( 'emsfb_addon_i18n_slug_efb' ) ) {
	/**
	 * Normalise an add-on folder name so it can never leave vendor/.
	 *
	 * @param string $slug vendor/<slug> folder name.
	 * @return string
	 */
	function emsfb_addon_i18n_slug_efb( $slug ) {
		return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $slug ) );
	}
}

if ( ! function_exists( 'emsfb_addon_languages_dir_efb' ) ) {
	/**
	 * vendor/<slug>/languages/ with a trailing slash.
	 *
	 * @param string $slug Add-on folder name.
	 * @return string '' when the plugin directory is unknown.
	 */
	function emsfb_addon_languages_dir_efb( $slug ) {
		$slug = emsfb_addon_i18n_slug_efb( $slug );
		$dir  = ( '' !== $slug && defined( 'EMSFB_PLUGIN_DIRECTORY' ) ) ? EMSFB_PLUGIN_DIRECTORY . 'vendor/' . $slug . '/languages/' : '';
		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filters where an add-on's language files are read from. The pruner
			 * still refuses to delete anything outside the plugin's vendor/ folder.
			 *
			 * @param string $dir  Directory with a trailing slash.
			 * @param string $slug Add-on folder name.
			 */
			$dir = (string) apply_filters( 'emsfb_addon_languages_dir_efb', $dir, $slug );
		}
		return '' === $dir ? '' : rtrim( str_replace( '\\', '/', $dir ), '/' ) . '/';
	}
}

if ( ! function_exists( 'emsfb_get_addon_i18n_manifest_efb' ) ) {
	/**
	 * The add-on's languages/locales.json.
	 *
	 * @param string $slug    Add-on folder name.
	 * @param bool   $refresh Re-read the file instead of the per-request copy.
	 * @return array{domain: string, locales: string[]}|null Null for a package without translations.
	 */
	function emsfb_get_addon_i18n_manifest_efb( $slug, $refresh = false ) {
		static $cache = array();
		$slug = emsfb_addon_i18n_slug_efb( $slug );
		$dir  = emsfb_addon_languages_dir_efb( $slug );
		if ( ! $refresh && array_key_exists( $dir, $cache ) ) {
			return $cache[ $dir ];
		}
		$manifest = null;
		$file     = $dir . 'locales.json';
		if ( '' !== $dir && is_file( $file ) ) {
			$raw  = function_exists( 'emsfb_read_file_efb' ) ? emsfb_read_file_efb( $file ) : ( emsfb_addon_i18n_can_efb( 'file_get_contents' ) ? @file_get_contents( $file ) : false );
			$data = is_string( $raw ) ? json_decode( $raw, true ) : null;
			if ( is_array( $data ) && isset( $data['locales'] ) && is_array( $data['locales'] ) ) {
				$manifest = array(
					'domain'  => ! empty( $data['domain'] ) ? (string) $data['domain'] : 'efb-' . $slug,
					'locales' => array_values( array_filter( array_map( 'strval', $data['locales'] ) ) ),
				);
			}
		}
		$cache[ $dir ] = $manifest;
		return $manifest;
	}
}

if ( ! function_exists( 'emsfb_get_addon_i18n_providers_efb' ) ) {
	/**
	 * Add-ons registered in EfbAddonPhrases as shipping their own phrases.
	 *
	 * @return array<string, array{group: string|null, slug: string, file: string, class: string}>
	 */
	function emsfb_get_addon_i18n_providers_efb() {
		if ( ! class_exists( 'EfbAddonPhrases' ) ) {
			if ( ! defined( 'EMSFB_PLUGIN_DIRECTORY' ) || ! file_exists( EMSFB_PLUGIN_DIRECTORY . 'includes/phrases.php' ) ) {
				return array();
			}
			require_once EMSFB_PLUGIN_DIRECTORY . 'includes/phrases.php';
		}
		EfbAddonPhrases::get_instance();
		return EfbAddonPhrases::get_addon_providers_efb();
	}
}

if ( ! function_exists( 'emsfb_track_addon_textdomain_efb' ) ) {
	/**
	 * Remember a loaded add-on domain so a locale switch can unload it.
	 *
	 * @param string|null $domain Domain to add, or null to only read the list.
	 * @return array<string, bool>
	 */
	function emsfb_track_addon_textdomain_efb( $domain = null ) {
		static $domains = array();
		static $hooked  = false;
		if ( null !== $domain ) {
			$domains[ (string) $domain ] = true;
			if ( ! $hooked && function_exists( 'add_action' ) ) {
				add_action( 'change_locale', 'emsfb_unload_addon_textdomains_efb', 1 );
				$hooked = true;
			}
		}
		return $domains;
	}
}

if ( ! function_exists( 'emsfb_unload_addon_textdomains_efb' ) ) {
	/**
	 * change_locale: drop loaded add-on domains; the next provider call loads
	 * the new locale's file.
	 *
	 * @return void
	 */
	function emsfb_unload_addon_textdomains_efb() {
		if ( ! function_exists( 'unload_textdomain' ) ) {
			return;
		}
		foreach ( array_keys( emsfb_track_addon_textdomain_efb() ) as $domain ) {
			unload_textdomain( $domain, true );
		}
	}
}

if ( ! function_exists( 'emsfb_load_addon_textdomain_efb' ) ) {
	/**
	 * Load efb-<slug> for the current locale from vendor/<slug>/languages/.
	 *
	 * Works on every kind of request (admin, admin-ajax, REST, cron, front end):
	 * providers call it lazily, only when their phrases are actually built.
	 * Only this locale's own file is used. With no file English shows,
	 * and when locales.json says the package contains that locale the add-on
	 * is queued to be downloaded again.
	 *
	 * @param string $slug Add-on folder name.
	 * @return bool True when a translation file is loaded.
	 */
	function emsfb_load_addon_textdomain_efb( $slug ) {
		static $misses = array();
		$slug = emsfb_addon_i18n_slug_efb( $slug );
		if ( '' === $slug || ! function_exists( 'load_textdomain' ) ) {
			return false;
		}
		$domain = 'efb-' . $slug;
		if ( function_exists( 'is_textdomain_loaded' ) && is_textdomain_loaded( $domain ) ) {
			return true;
		}
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : ( function_exists( 'get_locale' ) ? get_locale() : 'en_US' );
		if ( function_exists( 'apply_filters' ) ) {
			$locale = (string) apply_filters( 'plugin_locale', $locale, $domain );
		}
		$miss_key = $domain . '|' . $locale;
		if ( isset( $misses[ $miss_key ] ) ) {
			return false;
		}
		$dir = emsfb_addon_languages_dir_efb( $slug );
		if ( '' !== $dir ) {
			// Only this locale's own file. Every WordPress locale is an independent
			// language, so a variant never loads another locale's translation.
			$mofile = $dir . $domain . '-' . $locale . '.mo';
			if ( file_exists( $mofile ) || file_exists( $dir . $domain . '-' . $locale . '.l10n.php' ) ) {
				if ( load_textdomain( $domain, $mofile, $locale ) ) {
					emsfb_track_addon_textdomain_efb( $domain );
					return true;
				}
			}
		}
		$misses[ $miss_key ] = true;
		if ( 'en_US' !== $locale ) {
			$manifest = emsfb_get_addon_i18n_manifest_efb( $slug );
			if ( is_array( $manifest ) && in_array( $locale, $manifest['locales'], true ) ) {
				emsfb_flag_addon_i18n_refetch_efb( $slug, $locale );
			}
		}
		return false;
	}
}

if ( ! function_exists( 'emsfb_flag_addon_i18n_refetch_efb' ) ) {
	/**
	 * Queue add-ons whose package contains $locale but whose
	 * file for it is gone, usually pruned before the site started using that
	 * language. The next Add-ons, Create or Panel screen downloads them again.
	 *
	 * Stored in option emsfb_addon_i18n_refetch as slug => locales. A slug and
	 * locale already refetched in the last 7 days is not queued again, so a
	 * package that lacks the file cannot cause a download on every screen.
	 *
	 * @param string|null $slug   One add-on, or null for every registered add-on.
	 * @param string      $locale Locale that needs a file.
	 * @return string[] Slugs now queued.
	 */
	function emsfb_flag_addon_i18n_refetch_efb( $slug, $locale ) {
		$locale = (string) $locale;
		if ( '' === $locale || 'en_US' === $locale || ! function_exists( 'get_option' ) || ! function_exists( 'update_option' ) ) {
			return array();
		}
		$slugs   = null === $slug ? array_keys( emsfb_get_addon_i18n_providers_efb() ) : array( $slug );
		$pending = get_option( 'emsfb_addon_i18n_refetch', array() );
		$pending = is_array( $pending ) ? $pending : array();
		$log     = get_option( 'emsfb_addon_i18n_refetch_log', array() );
		$log     = is_array( $log ) ? $log : array();
		$changed = false;
		foreach ( $slugs as $candidate ) {
			$candidate = emsfb_addon_i18n_slug_efb( $candidate );
			$manifest  = '' === $candidate ? null : emsfb_get_addon_i18n_manifest_efb( $candidate );
			if ( ! is_array( $manifest ) ) {
				// Not installed, or a package without translations: recovery owns that case.
				continue;
			}
			if ( ! in_array( $locale, $manifest['locales'], true ) ) {
				continue;
			}
			$wanted = $locale;
			$base = emsfb_addon_languages_dir_efb( $candidate ) . $manifest['domain'] . '-' . $wanted;
			if ( file_exists( $base . '.mo' ) || file_exists( $base . '.l10n.php' ) ) {
				continue;
			}
			$log_key = $candidate . '|' . $wanted;
			if ( isset( $log[ $log_key ] ) && ( time() - (int) $log[ $log_key ] ) < 604800 ) {
				continue;
			}
			$queued = isset( $pending[ $candidate ] ) ? (array) $pending[ $candidate ] : array();
			if ( ! in_array( $wanted, $queued, true ) ) {
				$queued[]               = $wanted;
				$pending[ $candidate ] = $queued;
				$changed                = true;
			}
		}
		if ( $changed ) {
			update_option( 'emsfb_addon_i18n_refetch', $pending, false );
		}
		return array_keys( $pending );
	}
}

if ( ! function_exists( 'emsfb_get_active_locales_efb' ) ) {
	/**
	 * Locales whose add-on language files must stay on disk: the site, network
	 * and user languages, installed language packs, Polylang and WPML languages,
	 * and locales recently downloaded again. Exact locales only.
	 *
	 * @return string[]
	 */
	function emsfb_get_active_locales_efb() {
		global $wpdb;
		$locales = array();
		if ( function_exists( 'get_locale' ) ) {
			$locales[] = get_locale();
		}
		if ( function_exists( 'get_option' ) ) {
			$locales[] = (string) get_option( 'WPLANG', '' );
		}
		if ( function_exists( 'get_available_languages' ) ) {
			$locales = array_merge( $locales, (array) get_available_languages() );
		}
		if ( isset( $wpdb ) && is_object( $wpdb ) && ! empty( $wpdb->usermeta ) && method_exists( $wpdb, 'get_col' ) ) {
			$user_locales = $wpdb->get_col( "SELECT DISTINCT meta_value FROM {$wpdb->usermeta} WHERE meta_key = 'locale' AND meta_value <> ''" );
			if ( is_array( $user_locales ) ) {
				$locales = array_merge( $locales, $user_locales );
			}
		}
		if ( function_exists( 'is_multisite' ) && is_multisite() ) {
			if ( function_exists( 'get_site_option' ) ) {
				$locales[] = (string) get_site_option( 'WPLANG', '' );
			}
			if ( function_exists( 'get_sites' ) && function_exists( 'get_blog_option' ) ) {
				foreach ( (array) get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
					$locales[] = (string) get_blog_option( $site_id, 'WPLANG', '' );
				}
			}
		}
		if ( function_exists( 'pll_languages_list' ) ) {
			$pll = pll_languages_list( array( 'fields' => 'locale' ) );
			if ( is_array( $pll ) ) {
				$locales = array_merge( $locales, $pll );
			}
		}
		if ( function_exists( 'apply_filters' ) && ( defined( 'ICL_SITEPRESS_VERSION' ) || ( function_exists( 'has_filter' ) && has_filter( 'wpml_active_languages' ) ) ) ) {
			$wpml = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
			if ( is_array( $wpml ) ) {
				foreach ( $wpml as $language ) {
					if ( is_array( $language ) && ! empty( $language['default_locale'] ) ) {
						$locales[] = (string) $language['default_locale'];
					}
				}
			}
		}
		if ( function_exists( 'get_option' ) ) {
			$pending = get_option( 'emsfb_addon_i18n_refetch', array() );
			foreach ( is_array( $pending ) ? $pending : array() as $queued ) {
				$locales = array_merge( $locales, (array) $queued );
			}
			$log = get_option( 'emsfb_addon_i18n_refetch_log', array() );
			foreach ( is_array( $log ) ? $log : array() as $log_key => $time ) {
				if ( ( time() - (int) $time ) < 2592000 && false !== strpos( (string) $log_key, '|' ) ) {
					$locales[] = substr( (string) $log_key, strpos( (string) $log_key, '|' ) + 1 );
				}
			}
		}

		$kept = array();
		foreach ( $locales as $locale ) {
			$locale = trim( (string) $locale );
			if ( '' === $locale || ! preg_match( '/^[A-Za-z]{2,3}(_[A-Za-z0-9]+)*$/', $locale ) ) {
				continue;
			}
			$kept[ $locale ] = true;
		}
		$kept = array_keys( $kept );
		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filters the locales whose add-on language files are kept.
			 *
			 * @param string[] $kept Locales in use.
			 */
			$kept = (array) apply_filters( 'emsfb_addon_kept_locales_efb', $kept );
		}
		return array_values( array_unique( array_filter( array_map( 'strval', $kept ) ) ) );
	}
}

if ( ! function_exists( 'emsfb_is_local_site_efb' ) ) {
	/**
	 * Whether home_url() or site_url() points at this machine.
	 *
	 * @return bool
	 */
	function emsfb_is_local_site_efb() {
		foreach ( array( 'home_url', 'site_url' ) as $url_function ) {
			if ( ! function_exists( $url_function ) ) {
				continue;
			}
			$url  = (string) call_user_func( $url_function );
			$host = wp_parse_url( $url, PHP_URL_HOST );
			if ( is_string( $host ) && in_array( strtolower( trim( $host, '[]' ) ), array( 'localhost', '127.0.0.1', '::1' ), true ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'emsfb_prune_addon_languages_efb' ) ) {
	/**
	 * Delete the add-on language files of locales this site does not use.
	 *
	 * Runs after an add-on is unzipped and after a plugin update. Only files
	 * named efb-<slug>-<locale>[-<md5>].po|mo|l10n.php|json inside
	 * vendor/<slug>/languages/ are candidates; the .pot, locales.json and
	 * index.php always stay. Never throws and never affects an install result.
	 *
	 * Does nothing on a local site (localhost, 127.0.0.1, ::1) unless the
	 * emsfb_prune_addon_languages_on_local_efb filter says otherwise, in a git
	 * checkout of vendor/, when no locale is known, for a directory outside
	 * vendor/, or when EMSFB_KEEP_ALL_ADDON_LOCALES is true.
	 *
	 * @param string|null $slug One add-on, or null for every registered add-on present.
	 * @return array{deleted: string[], kept: string[], skipped: string}
	 */
	function emsfb_prune_addon_languages_efb( $slug = null ) {
		$result = array( 'deleted' => array(), 'kept' => array(), 'skipped' => '' );
		try {
			if ( defined( 'EMSFB_KEEP_ALL_ADDON_LOCALES' ) && EMSFB_KEEP_ALL_ADDON_LOCALES ) {
				$result['skipped'] = 'keep_all_constant';
				return $result;
			}
			if ( ! defined( 'EMSFB_PLUGIN_DIRECTORY' ) ) {
				$result['skipped'] = 'no_plugin_directory';
				return $result;
			}
			$prune_on_local = function_exists( 'apply_filters' ) && (bool) apply_filters( 'emsfb_prune_addon_languages_on_local_efb', false );
			if ( ! $prune_on_local && emsfb_is_local_site_efb() ) {
				$result['skipped'] = 'local_site';
				return $result;
			}
			if ( file_exists( EMSFB_PLUGIN_DIRECTORY . 'vendor/.git' ) ) {
				$result['skipped'] = 'git_checkout';
				return $result;
			}
			$kept = emsfb_get_active_locales_efb();
			if ( empty( $kept ) ) {
				$result['skipped'] = 'no_kept_locales';
				return $result;
			}
			$result['kept'] = $kept;
			if ( ! emsfb_addon_i18n_can_efb( 'realpath' ) ) {
				$result['skipped'] = 'realpath_unavailable';
				return $result;
			}
			$vendor = realpath( EMSFB_PLUGIN_DIRECTORY . 'vendor' );
			if ( false === $vendor ) {
				$result['skipped'] = 'no_vendor';
				return $result;
			}
			$case_insensitive = '\\' === DIRECTORY_SEPARATOR;
			$vendor           = rtrim( str_replace( '\\', '/', $vendor ), '/' ) . '/';
			$slugs            = null === $slug ? array_keys( emsfb_get_addon_i18n_providers_efb() ) : array( $slug );
			foreach ( $slugs as $candidate ) {
				$candidate = emsfb_addon_i18n_slug_efb( $candidate );
				$dir       = '' === $candidate ? '' : emsfb_addon_languages_dir_efb( $candidate );
				$real      = '' === $dir ? false : realpath( $dir );
				if ( false === $real || ! is_dir( $real ) ) {
					continue;
				}
				$real   = rtrim( str_replace( '\\', '/', $real ), '/' ) . '/';
				$inside = $case_insensitive ? 0 === strpos( strtolower( $real ), strtolower( $vendor ) ) : 0 === strpos( $real, $vendor );
				if ( ! $inside || $real === $vendor ) {
					$result['skipped'] = 'outside_vendor';
					continue;
				}
				$pattern = '/^efb-' . preg_quote( $candidate, '/' ) . '-([A-Za-z]{2,3}(?:_[A-Za-z0-9]+)*)(-[a-f0-9]{32})?\.(po|mo|l10n\.php|json)$/';
				foreach ( emsfb_list_addon_language_files_efb( $real ) as $name ) {
					if ( ! preg_match( $pattern, $name, $match ) || in_array( $match[1], $kept, true ) || ! is_file( $real . $name ) ) {
						continue;
					}
					if ( emsfb_delete_addon_language_file_efb( $real . $name ) ) {
						$result['deleted'][] = 'vendor/' . $candidate . '/languages/' . $name;
					}
				}
			}
		} catch ( Exception $e ) {
			$result['skipped'] = 'error';
		} catch ( Throwable $e ) {
			$result['skipped'] = 'error';
		}
		return $result;
	}
}

if ( ! function_exists( 'emsfb_list_addon_language_files_efb' ) ) {
	/**
	 * File names in a languages directory.
	 *
	 * @param string $dir Directory with a trailing slash.
	 * @return string[]
	 */
	function emsfb_list_addon_language_files_efb( $dir ) {
		if ( emsfb_addon_i18n_can_efb( 'scandir' ) ) {
			$names = @scandir( $dir );
			return is_array( $names ) ? array_values( array_diff( $names, array( '.', '..' ) ) ) : array();
		}
		global $wp_filesystem;
		if ( is_object( $wp_filesystem ) && method_exists( $wp_filesystem, 'dirlist' ) ) {
			$list = $wp_filesystem->dirlist( $dir, false, false );
			return is_array( $list ) ? array_map( 'strval', array_keys( $list ) ) : array();
		}
		return array();
	}
}

if ( ! function_exists( 'emsfb_delete_addon_language_file_efb' ) ) {
	/**
	 * Delete one file through WP_Filesystem, else unlink() when it is allowed.
	 *
	 * @param string $path Absolute file path.
	 * @return bool
	 */
	function emsfb_delete_addon_language_file_efb( $path ) {
		global $wp_filesystem;
		if ( is_object( $wp_filesystem ) && method_exists( $wp_filesystem, 'delete' ) ) {
			return (bool) $wp_filesystem->delete( $path, false, 'f' );
		}
		if ( emsfb_addon_i18n_can_efb( 'unlink' ) ) {
			wp_delete_file( $path );
			return ! file_exists( $path );
		}
		return false;
	}
}

if ( ! function_exists( 'emsfb_phrase_or_existing_efb' ) ) {
	/**
	 * QA r17 V3 (decision 22): a newer phrase that the language pack of this screen does not translate yet comes back
	 * in English. On a screen that is not in English, an existing phrase that is already translated and says the same
	 * is used instead, until the pack has the newer one. Text the owner changed, an English screen, or a fallback that
	 * is not translated either: the phrase as it came.
	 *
	 * @param string $text  The phrase as the phrase system gave it (translated or not).
	 * @param string $en    Its English source.
	 * @param array  $parts Existing phrases as array( translated, English source ); the fallback is $format filled with
	 *                      them, only when every one of them is translated.
	 * @param string $format sprintf() format of the fallback ('%1$s %2$s', ...); remaining placeholders are kept.
	 * @return string
	 */
	function emsfb_phrase_or_existing_efb( $text, $en, array $parts, $format ) {
		$loc = function_exists( 'determine_locale' ) ? (string) determine_locale() : ( function_exists( 'get_locale' ) ? (string) get_locale() : 'en_US' );
		if ( (string) $text !== (string) $en || '' === $loc || 0 === strpos( $loc, 'en' ) || ! $parts ) {
			return $text;
		}
		$args = array();
		foreach ( $parts as $part ) {
			if ( ! is_array( $part ) || 2 !== count( $part ) ) {
				$args[] = (string) $part; // a number or a name, not a phrase
				continue;
			}
			if ( (string) $part[0] === (string) $part[1] || '' === (string) $part[0] ) {
				return $text; // that one is not translated either: keep the English sentence whole
			}
			$args[] = html_entity_decode( (string) $part[0], ENT_QUOTES, 'UTF-8' );
		}
		return vsprintf( $format, $args );
	}
}

if ( ! function_exists( 'emsfb_vrf_phrase_efb' ) ) {
	/**
	 * QA r18 U2 (decision 22): visitor and owner phrases newer than the language pack, said with existing translated
	 * phrases (emsfb_phrase_or_existing_efb()) until the pack has them: the verification code's "not correct" and
	 * "too many codes" lines and their waits ("4 min", "22 h 39 min", with WordPress' own units), the "Possible spam"
	 * badge. A wait's units are only used where the plugin itself is translated, so an English sentence never gets
	 * an Arabic unit inside it (QA r20 U1: in the form of the real count, emsfb_wait_units_efb()). The owner's own
	 * wording and English screens are unchanged.
	 *
	 * @param string $key  The phrase key (text_efb()).
	 * @param string $text The phrase as the phrase system gave it (esc_html__() output).
	 * @return string
	 */
	function emsfb_vrf_phrase_efb( $key, $text ) {
		switch ( $key ) {
			case 'vrfWrong':
				// "کد تأیید نامعتبر است. تلاش دوباره (حداکثر ۲)": QA r19 U4, the number is said to be the most tries left.
				$parts = array( array( __( 'Invalid Confirmation Code.', 'easy-form-builder' ), 'Invalid Confirmation Code.' ), array( __( 'Try again', 'easy-form-builder' ), 'Try again' ) );
				$full  = emsfb_phrase_or_existing_efb( $text, 'That code is not correct. %s attempts left.', array_merge( $parts, array( array( __( 'Max', 'easy-form-builder' ), 'Max' ) ) ), '%1$s %2$s (%3$s %%s)' );
				// a pack without "Max": the round-18 line ("… (۲)")
				return $full !== $text ? $full : emsfb_phrase_or_existing_efb( $text, 'That code is not correct. %s attempts left.', $parts, '%1$s %2$s (%%s)' );
			// QA r19 U2: the code's buttons and lines ("ارسال کد", "تأیید", "ارسال کد (۰:۴۵)").
			case 'vrfSend':
				return emsfb_phrase_or_existing_efb( $text, 'Send code', array( array( __( 'Send', 'easy-form-builder' ), 'Send' ), array( __( 'Code', 'easy-form-builder' ), 'Code' ) ), '%1$s %2$s' );
			// QA r20 U3: "again" is said ("ارسال کد (تلاش دوباره)"), and the countdown reads as a wait, not as "Send code
			// (0:58)": "ارسال کد (تلاش دوباره) — لطفاً صبر کنید: ۰:۵۸". A pack without one of the words: the English line.
			case 'vrfResend':
			case 'vrfResendIn':
				$again = array( array( __( 'Send', 'easy-form-builder' ), 'Send' ), array( __( 'Code', 'easy-form-builder' ), 'Code' ), array( __( 'Try again', 'easy-form-builder' ), 'Try again' ) );
				if ( 'vrfResendIn' === $key ) return emsfb_phrase_or_existing_efb( $text, 'Resend in %s', array_merge( $again, array( array( __( 'Please Wait', 'easy-form-builder' ), 'Please Wait' ) ) ), '%1$s %2$s (%3$s) — %4$s: %%s' );
				$full = emsfb_phrase_or_existing_efb( $text, 'Resend code', $again, '%1$s %2$s (%3$s)' );
				return $full !== $text ? $full : emsfb_phrase_or_existing_efb( $text, 'Resend code', array_slice( $again, 0, 2 ), '%1$s %2$s' );
			case 'vrfCodeLabel':
				// QA r20 U3: the code field's label in the words of its error line ("کد تأیید نامعتبر است").
				return emsfb_phrase_or_existing_efb( $text, 'Verification code', array( array( __( 'Confirmation Code', 'easy-form-builder' ), 'Confirmation Code' ) ), '%1$s' );
			case 'vrfVerify':
				return emsfb_phrase_or_existing_efb( $text, 'Verify', array( array( __( 'verify', 'easy-form-builder' ), 'verify' ) ), '%1$s' );
			case 'vrfSentEmail':
				// "The email has just been sent. If it is not in your inbox, check the spam folder. (Email: a***@example.com)"
				return emsfb_phrase_or_existing_efb( $text, 'We emailed a %1$s-digit code to %2$s. Check your spam folder too.', array( array( __( 'The email has just been sent. If it is not in your inbox, check the spam folder.', 'easy-form-builder' ), 'The email has just been sent. If it is not in your inbox, check the spam folder.' ), array( __( 'Email', 'easy-form-builder' ), 'Email' ) ), '%1$s (%2$s: %%2$s)' );
			case 'entShowingXY':
				// The entries list's pager: "نمایش ۱–۲۰ (جمع: ۲۵)".
				return emsfb_phrase_or_existing_efb( $text, 'Showing %1$s–%2$s of %3$s', array( array( __( 'View', 'easy-form-builder' ), 'View' ), array( __( 'Total', 'easy-form-builder' ), 'Total' ) ), '%1$s %%1$s–%%2$s (%2$s: %%3$s)' );
			case 'vrfLimitDay':
				return emsfb_phrase_or_existing_efb( $text, 'You have received the most codes allowed for today. Please try again tomorrow, in %s.', array( array( __( 'Rate limit exceeded. Please try again later.', 'easy-form-builder' ), 'Rate limit exceeded. Please try again later.' ) ), '%1$s (%%s)' );
			case 'vrfLimit':
				return emsfb_phrase_or_existing_efb( $text, 'Too many code requests. Please try again in %s.', array( array( __( 'Too many requests. Please try again shortly.', 'easy-form-builder' ), 'Too many requests. Please try again shortly.' ) ), '%1$s (%%s)' );
			case 'vrfMin':
			case 'vrfHMin':
				// QA r20 U1: WordPress' units with the number in them ("%s ساعة"), never the form of one count (Arabic's
				// dual "ساعتين" for every count dropped the number); the wait itself takes the form of its real count.
				$u = emsfb_wait_units_efb();
				if ( ! $u || (string) $text !== ( 'vrfMin' === $key ? '%s min' : '%1$s h %2$s min' ) ) return $text;
				return 'vrfMin' === $key ? $u['m'] : $u['hm'];
			case 'entPossSpam':
				return emsfb_phrase_or_existing_efb( $text, 'Possible spam', array( array( __( 'Spam risk', 'easy-form-builder' ), 'Spam risk' ) ), '%1$s' );
		}
		return $text;
	}
}

if ( ! function_exists( 'emsfb_wait_units_efb' ) ) {
	/**
	 * QA r20 U1 (decision 22; round-20 default): the hours and minutes of a wait the visitor reads ("try again tomorrow,
	 * in 21 h 30 min", the resend countdown) on a screen whose pack has the plugin but not these phrases, in WordPress'
	 * own units ("%s hour" / "%s minute", those of human_time_diff()) and in the form of the REAL count, as
	 * human_time_diff() says it: "٢١ ساعة ٣٠ دقيقة", "٤ دقائق", "ساعتين". Round 18 used the form of 2 for every count;
	 * Arabic's dual has no number in it, so 21 h 30 min read "ساعتين دقيقتان" (two hours two minutes).
	 *  h, m   the unit with its number in the form most counts take ("%s ساعة"); the phrases vrfHMin (hm) and vrfMin (m)
	 *         are made of them, so the number stays even where only the phrase is known (the count outside the plural);
	 *  hx, mx the counts 0-99 whose own form differs ("%s ساعات" for 3-10, "ساعتين" for 2). A form without a number is
	 *         kept only for the one count it names (Arabic 1 and 2); a pack that uses one for several counts gets the
	 *         form with the number for them.
	 * Twins: Verification::duration() and EFBVerify.fmtWait() (window.efb_vrf_units, Verification::page_texts()). Null
	 * on an English screen, where the plugin's pack is not loaded (an English sentence never gets an Arabic unit inside
	 * it) or where WordPress has no units in this language.
	 *
	 * @return array|null
	 */
	function emsfb_wait_units_efb() {
		static $cache = array();
		$loc = function_exists( 'determine_locale' ) ? (string) determine_locale() : ( function_exists( 'get_locale' ) ? (string) get_locale() : 'en_US' );
		if ( array_key_exists( $loc, $cache ) ) return $cache[ $loc ];
		$cache[ $loc ] = null;
		$tr = function_exists( 'get_translations_for_domain' ) ? get_translations_for_domain( 'default' ) : null;
		if ( '' === $loc || 0 === strpos( $loc, 'en' ) || ! is_object( $tr ) || ! method_exists( $tr, 'translate_plural' ) || 'Confirmation Code' === __( 'Confirmation Code', 'easy-form-builder' ) ) return null;
		$out = array();
		foreach ( array( 'h' => array( '%s hour', '%s hours' ), 'm' => array( '%s minute', '%s minutes' ) ) as $u => $en ) {
			$form = array();
			$uses = array();
			for ( $n = 0; $n < 200; $n++ ) {
				// "דקה%s": the number apart from the word
				$f = preg_replace( array( '/(?<=\pL)%s/u', '/%s(?=\pL)/u' ), array( ' %s', '%s ' ), (string) $tr->translate_plural( $en[0], $en[1], $n ) );
				$form[ $n ] = $f;
				$uses[ $f ] = isset( $uses[ $f ] ) ? $uses[ $f ] + 1 : 1;
			}
			$most = '';
			foreach ( $uses as $f => $c ) {
				if ( 1 === substr_count( $f, '%s' ) && ! in_array( $f, $en, true ) && ( '' === $most || $c > $uses[ $most ] ) ) $most = $f;
			}
			if ( '' === $most ) return null;
			$x = array();
			for ( $n = 0; $n < 100; $n++ ) {
				$f = $form[ $n ];
				if ( $f !== $most && ! in_array( $f, $en, true ) && ( 1 === substr_count( $f, '%s' ) || ( false === strpos( $f, '%' ) && 1 === $uses[ $f ] ) ) ) $x[ $n ] = $f;
			}
			$out[ $u ] = $most;
			$out[ $u . 'x' ] = $x;
		}
		$out['hm'] = str_replace( '%s', '%1$s', $out['h'] ) . ' ' . str_replace( '%s', '%2$s', $out['m'] );
		return $cache[ $loc ] = $out;
	}
}

if ( ! function_exists( 'emsfb_wp_phrase_efb' ) ) {
	/**
	 * QA r19 U1: a phrase of WordPress itself ("default" domain, as this screen loaded it), as array( translated,
	 * English ) for emsfb_phrase_or_existing_efb(): the translation WordPress' own screens use (Site Health's "A
	 * scheduled event is late"). Read from the loaded translations, so nothing is added to any text domain.
	 *
	 * @param string $en The English phrase.
	 * @return array
	 */
	function emsfb_wp_phrase_efb( $en ) {
		$tr = function_exists( 'get_translations_for_domain' ) ? get_translations_for_domain( 'default' ) : null;
		return array( is_object( $tr ) && method_exists( $tr, 'translate' ) ? (string) $tr->translate( $en ) : $en, $en );
	}
}

if ( ! function_exists( 'emsfb_plural_or_existing_efb' ) ) {
	/**
	 * QA r19 U2 (decision 22): a counted phrase of the admin scripts (efbFunction::plural_efb()) that the language pack
	 * does not translate yet ('en' => 1), said with existing translated phrases on a screen in another language, the
	 * same for every count. Others as they are.
	 * QA r20 U3: "Done: 1" did not say what was done. "1 entry moved back from spam." -> "پاسخ‌ها: ۱ — منتقل شد («Spam» ›
	 * «همه»)" (moved, from this tab to that one, as the tabs are named on the screen); a pack without "Carried over"
	 * names the button that did it: "انجام شد: «Not spam» — پاسخ‌ها: ۱".
	 *
	 * @param string $key Its key.
	 * @param array  $o   Its forms (other, one, …, en), HTML-escaped.
	 * @return array
	 */
	function emsfb_plural_or_existing_efb( $key, array $o ) {
		if ( empty( $o['en'] ) || ! isset( $o['other'] ) ) {
			return $o;
		}
		if ( 'entMarkedNotSpam' !== $key ) {
			return $o;
		}
		$fn = function_exists( 'get_efbFunction' ) ? get_efbFunction() : null;
		$t = $fn && method_exists( $fn, 'text_efb' ) ? (array) $fn->text_efb( array( 'entSpam', 'entAll', 'entNotSpam' ) ) : array();
		// a % in an owner's wording is not a placeholder of the counted phrase
		$own = function ( $k, $d ) use ( $t ) { return ! empty( $t[ $k ] ) && is_string( $t[ $k ] ) ? html_entity_decode( str_replace( '%', '', $t[ $k ] ), ENT_QUOTES, 'UTF-8' ) : $d; };
		$n = array( __( 'Responses', 'easy-form-builder' ), 'Responses' );
		$en = html_entity_decode( (string) $o['other'], ENT_QUOTES, 'UTF-8' );
		$got = emsfb_phrase_or_existing_efb( $en, $en, array( $n, array( __( 'Carried over', 'easy-form-builder' ), 'Carried over' ), $own( 'entSpam', __( 'Spam', 'easy-form-builder' ) ), array( $own( 'entAll', __( 'All', 'easy-form-builder' ) ), 'All' ) ), '%1$s: %%s — %2$s («%3$s» › «%4$s»)' );
		if ( $got === $en ) $got = emsfb_phrase_or_existing_efb( $en, $en, array( array( __( 'Done', 'easy-form-builder' ), 'Done' ), $own( 'entNotSpam', __( 'Not spam', 'easy-form-builder' ) ), $n ), '%1$s: «%2$s» — %3$s: %%s' );
		return $got === $en ? $o : array( 'other' => esc_html( $got ) );
	}
}

if ( ! function_exists( 'emsfb_notice_text_efb' ) ) {
	/**
	 * QA r20 U3 (decision 22): the text of an admin notice, escaped, with each label it quotes («Not spam») isolated from
	 * the direction around it (<bdi>) and kept on one line with its quotes: on a phone, in a right-to-left sentence, an
	 * English label broke into "Not / spam" on two lines in the wrong order. A long label (an owner's own wording) may
	 * wrap, so it never widens a small screen. The same rule in the entries' toast (entries-efb.js).
	 *
	 * @param string $text Plain text.
	 * @return string HTML.
	 */
	function emsfb_notice_text_efb( $text ) {
		$h = esc_html( $text );
		$out = preg_replace_callback( '/«([^«»]+)»/u', function ( $m ) {
			$short = preg_match_all( '/./us', html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) ) <= 24;
			return ( $short ? '<span style="white-space:nowrap">' : '<span>' ) . '«<bdi>' . $m[1] . '</bdi>»</span>';
		}, $h );
		return is_string( $out ) ? $out : $h;
	}
}

if ( ! function_exists( 'emsfb_notice_count_efb' ) ) {
	/**
	 * QA r20 U3 (decision 22): a count in an admin notice. WordPress writes 0-9 in every language; a sentence said in
	 * Persian or Arabic has the digits of the page around it ("پاسخ‌ها: ۱"). An English sentence keeps 0-9.
	 *
	 * @param int  $n  The count.
	 * @param bool $tr Whether the sentence it goes into is translated.
	 * @return string
	 */
	function emsfb_notice_count_efb( $n, $tr = true ) {
		return $tr && class_exists( '\\Emsfb\\Form_Gate' ) ? \Emsfb\Form_Gate::fmt_number( $n ) : number_format_i18n( (int) $n );
	}
}

if ( ! function_exists( 'emsfb_toman_phrase_efb' ) ) {
	/**
	 * QA r19 U2 (decision 22): "%s Toman" that the language pack does not translate yet, said with the existing "Amount
	 * in Toman" on a screen in another language: "مبلغ (تومان): ۴۵۰٬۰۰۰". A translated phrase (the pack's "%s تومان")
	 * and English screens are unchanged.
	 *
	 * @param string $p The phrase as __( '%s Toman' ) gave it.
	 * @return string
	 */
	function emsfb_toman_phrase_efb( $p ) {
		return emsfb_phrase_or_existing_efb( (string) $p, '%s Toman', array( array( __( 'Amount in Toman', 'easy-form-builder' ), 'Amount in Toman' ) ), '%1$s: %%s' );
	}
}

if ( ! function_exists( 'emsfb_pay_unconfirmed_text_efb' ) ) {
	/**
	 * QA r21 (decisions 22, 23): the visitor has paid, but the check of the payment gave no clear answer. An older payment
	 * field says so with this; a language pack that lacks it says it with phrases it has.
	 *
	 * @return string HTML-escaped.
	 */
	function emsfb_pay_unconfirmed_text_efb() {
		$x   = 'easy-form-builder';
		$en  = 'Your payment is not confirmed yet. Nothing is lost, please do not pay again. Go back with the button below and send the form again.';
		$old = 'Your card may have been charged, but the payment status could not be confirmed. Do not pay again. Keep this page open and contact the site administrator.';
		return esc_html( emsfb_phrase_or_existing_efb(
			__( 'Your payment is not confirmed yet. Nothing is lost, please do not pay again. Go back with the button below and send the form again.', 'easy-form-builder' ),
			$en,
			array( array( __( $old, $x ), $old ), array( __( 'What you can do now', $x ), 'What you can do now' ), array( __( 'Previous', $x ), 'Previous' ), function_exists( 'wp_get_list_item_separator' ) ? wp_get_list_item_separator() : ', ', array( __( 'Send', $x ), 'Send' ) ), // phpcs:ignore WordPress.WP.I18n -- phrases core has
			'%1$s %2$s: «%3$s»%4$s«%5$s».'
		) );
	}
}

if ( ! function_exists( 'emsfb_tnx_defaults_efb' ) ) {
	/**
	 * QA r18 U2 (decision 22): a form keeps the thank-you texts it was built with ("Done", "Thank you", "Confirmation
	 * Code": the builder's defaults, in the language of the screen it was built on). On a page in another language the
	 * visitor read them in English. This is the page's list of those English defaults with their translations (as the
	 * builder stores them, HTML-escaped); the confirmation shows the translation instead (funTnxEfb). The form itself
	 * is not changed, and a text the owner wrote is shown as written. Empty on English pages and where the plugin has
	 * no translation.
	 *
	 * @return array English default => translated, HTML-escaped.
	 */
	function emsfb_tnx_defaults_efb() {
		$loc = function_exists( 'determine_locale' ) ? (string) determine_locale() : '';
		if ( '' === $loc || 0 === strpos( $loc, 'en' ) ) {
			return array();
		}
		$out = array();
		$tr_all = array(
			'Done'                            => __( 'Done', 'easy-form-builder' ),
			"You're all done"                 => __( 'You\'re all done', 'easy-form-builder' ),
			'Thank you'                       => __( 'Thank you', 'easy-form-builder' ),
			'Thank you!'                      => __( 'Thank you!', 'easy-form-builder' ),
			'Thanks for filling out the form.' => __( 'Thanks for filling out the form.', 'easy-form-builder' ),
			'Confirmation Code'               => __( 'Confirmation Code', 'easy-form-builder' ),
		);
		foreach ( $tr_all as $s => $tr ) {
			if ( '' === (string) $tr || $tr === $s ) {
				continue;
			}
			$out[ $s ] = esc_html( $tr );
			$out[ esc_html( $s ) ] = esc_html( $tr ); // as the builder stores it ("You&#039;re all done")
		}
		return $out;
	}
}

if ( ! function_exists( 'emsfb_addon_i18n_signature_efb' ) ) {
	/**
	 * Cache signature of the registered add-on phrase files for the current
	 * locale: provider mtime plus the loaded .mo's mtime. text_efb() puts it in
	 * its cache key so an add-on install or update never serves stale phrases.
	 *
	 * @return string
	 */
	function emsfb_addon_i18n_signature_efb() {
		static $memo = array();
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : '';
		if ( isset( $memo[ $locale ] ) ) {
			return $memo[ $locale ];
		}
		$can_stat = emsfb_addon_i18n_can_efb( 'filemtime' );
		$parts    = array();
		foreach ( emsfb_get_addon_i18n_providers_efb() as $slug => $provider ) {
			$mtime = $can_stat ? @filemtime( EMSFB_PLUGIN_DIRECTORY . $provider['file'] ) : false;
			if ( false === $mtime ) {
				$parts[] = $slug . ':0';
				continue;
			}
			$mo_mtime = 0;
			$dir      = emsfb_addon_languages_dir_efb( $slug );
			$found = ( '' === $dir || '' === $locale ) ? false : @filemtime( $dir . 'efb-' . emsfb_addon_i18n_slug_efb( $slug ) . '-' . $locale . '.mo' );
			if ( false !== $found ) {
				$mo_mtime = $found;
			}
			$parts[] = $slug . ':' . $mtime . ':' . $mo_mtime;
		}
		$memo[ $locale ] = empty( $parts ) ? '0' : substr( md5( implode( '|', $parts ) ), 0, 12 );
		return $memo[ $locale ];
	}
}

class efbFunction {

    protected static $req_cache = [];
    /** LOAD-01: the plugin's own phrases by language, each a function until somebody asks for it: a page translates the ones it shows. */
    private static $req_lang = [];

    /** Why the last sms_ready_for_send_efb() call sent nothing (gateway text), for the trace. */
    public $last_sms_error_efb = '';

    /** P2 close-ux: true when the last update_pro_status_efb() got no verdict from the licence server (unreachable, garbled). */
    public $license_no_verdict_efb = false;

    protected static $cached_settings = null;
    protected static $cached_lang = null;
    /** L10N-1: set (to the language) while \Emsfb\L10n_Overrides::defaults() builds the default phrases, without the site's changes. */
    public static $l10n_defaults_efb = false;

    public function invalidate_settings_cache($old, $new, $option = '') {
        self::$req_cache = [];
        self::$req_lang = [];
        self::$lang_cache = [];
        self::$cached_settings = null;
        self::$cached_lang = null;
        wp_cache_delete('settings:decoded', 'emsfb');
        wp_cache_delete('settings:pub', 'emsfb');
        wp_cache_delete('settings:raw', 'emsfb');
        wp_cache_delete('emsfb_settings', 'emsfb');
        delete_transient('emsfb_settings_transient');
        if (function_exists('get_setting_Emsfb')) {
            get_setting_Emsfb('_clear_cache');
        }
        update_option('emsfb_text_version', time());
    }

    private function detect_current_lang_slug() {
        if (function_exists('icl_object_id') && defined('ICL_LANGUAGE_CODE')) {
            return ICL_LANGUAGE_CODE;
        }
        if (function_exists('pll_current_language')) {
            $pll = pll_current_language('slug');
            if (!empty($pll)) return $pll;
        }
        return function_exists('get_locale') ? get_locale() : 'en_US';
    }

    private function get_text_version($settingsObj) {
        $v = get_option('emsfb_text_version', 0);
        if (!empty($v)) return (string)$v;
        $raw = '';
        if (is_object($settingsObj) && isset($settingsObj->text) && is_object($settingsObj->text)) {
            $raw = json_encode($settingsObj->text);
        }
        return substr(md5((string)$raw), 0, 12);
    }

		private function normalize_text_settings_compat($settingsObj) {
			if (!is_object($settingsObj) || !isset($settingsObj->text) || !is_object($settingsObj->text)) {
				return $settingsObj;
			}

			$reset_to_defaults = [
				'copyAndPasteBelowShortCodeTrackingCodeFinder' => esc_html__('Copy and paste this shortcode to add the confirmation code finder to any page or post.','easy-form-builder'),
				'checkedBoxIANotRobot' => esc_html__('Please tick the box to confirm you are not a robot.','easy-form-builder'),
				'proUnlockMsg' => esc_html__('Activate Pro version for more features and unlimited access to all plugin services.','easy-form-builder'),
				'beforeUsingYourEmailServers' => esc_html__('Use this test to check if your server can send emails properly.','easy-form-builder'),
				'pcPreview' => esc_html__('Desktop Preview','easy-form-builder'),
				'activateProVersion' => esc_html__('Upgrade to Pro','easy-form-builder'),
				'fieldAvailableInProversion' => esc_html__('This feature is only available in the Pro version of Easy Form Builder.','easy-form-builder'),
				'enterAdminEmailReceiveNoti' => esc_html__('Enter email address to receive notifications.','easy-form-builder'),
				'howToAddGoogleMap' => esc_html__('How to Add Location Picker(maps) to Easy form Builder WordPress Plugin','easy-form-builder'),
				'browseFile' => esc_html__('Browse the file','easy-form-builder'),
				'freefeatureNotiEmail' => esc_html__('Email notifications are available in all versions, including Free, Free Plus, and Pro.','easy-form-builder'),
			];

			$fill_missing_defaults = [
				'videoOrAudio' => esc_html__('(Video or Audio)','easy-form-builder'),
				'localization' => esc_html__('Localization','easy-form-builder'),
				'translateContrib' => /* translators: 1: the opening link tag, 2: the closing link tag */ esc_html__('Help us speak your language! Translate Easy Form Builder on the %1$sWordPress.org translation portal%2$s and make it accessible to your community.','easy-form-builder'),
				'translateLocal' => esc_html__('You can translate Easy Form Builder into your preferred language by translating the following sentences. WARNING: If your WordPress site is multilingual, do not change the values below.','easy-form-builder'),
			];

			foreach ($reset_to_defaults as $key => $default) {
				if (!isset($settingsObj->text->$key) || $settingsObj->text->$key !== $default) {
					$settingsObj->text->$key = $default;
				}
			}

			foreach ($fill_missing_defaults as $key => $default) {
				if (!isset($settingsObj->text->$key) || $settingsObj->text->$key === null || $settingsObj->text->$key === 'null') {
					$settingsObj->text->$key = $default;
				}
			}

			return $settingsObj;
		}

	protected static $lang_cache = [];
	private const EFB_LANG_CACHE_TTL = 21600;

	protected $db;

	/**
	 * Set by the background recovery runner while it still has retries left, so
	 * the site owner receives one precise report after the final attempt rather
	 * than one email per attempt.
	 *
	 * @var bool
	 */
	public $suppress_addon_report_efb = false;

	public function __construct() {

		if (function_exists('add_action')) {
			add_action('update_option_emsfb_settings', [ $this, 'invalidate_settings_cache' ], 10, 3);
		}

		/* The ADDON_RECOVERY_EVENT_EFB listener is deliberately NOT bound here.
		 * This class is instantiated lazily, so on a wp-cron.php request nothing
		 * would have created it and the scheduled event would fire with no
		 * listener at all. Emsfb::__construct() binds it instead, next to the
		 * plugin's other cron handlers, and delegates back to this class. */

		global $wpdb;
		$this->db = $wpdb;

		register_activation_hook( __FILE__, [$this ,'download_all_addons_efb'] );
		$this->clear_legacy_addon_recovery_cron_efb();
    }

	/**
	 * Remove events left behind by the former background recovery flow. This runs
	 * once per plugin version and prevents a stale WP-Cron event from unexpectedly
	 * downloading add-ons after recovery became request-driven.
	 */
	public function clear_legacy_addon_recovery_cron_efb() {
		if ( get_option( 'emsfb_addon_recovery_cron_cleanup', '' ) === EMSFB_PLUGIN_VERSION ) {
			return;
		}

		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( 'emsfb_download_addons_cron' );
		}
		update_option( 'emsfb_addon_recovery_cron_cleanup', EMSFB_PLUGIN_VERSION, false );
	}

	/** r7 B4: counted admin phrases; plural_efb() gives each plural category's form, efb_n_efb() / n_efb() pick one. */
	public static function plural_defs_efb() {
		static $d = null;
		if ($d === null) $d = array(
			/* translators: builder bulk edit. %s: number of fields */
			'msCount' => _n_noop('%s field selected', '%s fields selected', 'easy-form-builder'),
			/* translators: builder bulk edit. %s: number of fields */
			'msDeleteQ' => _n_noop('Delete %s field? You can undo it.', 'Delete %s fields? You can undo it.', 'easy-form-builder'),
			/* translators: builder bulk edit. %s: number of fields */
			'msDeleted' => _n_noop('%s field deleted.', '%s fields deleted.', 'easy-form-builder'),
			/* translators: builder bulk edit. %s: number of fields */
			'msDuplicated' => _n_noop('%s field duplicated.', '%s fields duplicated.', 'easy-form-builder'),
			/* translators: builder bulk edit. %1$s: number of fields, %2$s: step number */
			'msMoved' => _n_noop('%1$s field moved to step %2$s.', '%1$s fields moved to step %2$s.', 'easy-form-builder'),
			/* translators: builder bulk edit. %s: number of fields */
			'msRequired' => _n_noop('%s field is now required.', '%s fields are now required.', 'easy-form-builder'),
			/* translators: builder bulk edit. %s: number of fields */
			'msOptional' => _n_noop('%s field is now optional.', '%s fields are now optional.', 'easy-form-builder'),
			/* translators: builder bulk edit. %s: number of fields */
			'msKeptAuth' => _n_noop('%s field stays: a login or sign-up form needs it.', '%s fields stay: a login or sign-up form needs them.', 'easy-form-builder'),
			/* translators: builder bulk edit. %s: number of fields */
			'msSkipped' => _n_noop('%s had nothing to fill in and was left as it was.', '%s had nothing to fill in and were left as they were.', 'easy-form-builder'),
			/* translators: builder undo history. %s: number of fields */
			'hBulkDel' => _n_noop('Delete %s field', 'Delete %s fields', 'easy-form-builder'),
			/* translators: builder undo history. %s: number of fields */
			'hBulkDup' => _n_noop('Duplicate %s field', 'Duplicate %s fields', 'easy-form-builder'),
			/* translators: builder undo history. %1$s: number of fields, %2$s: step number */
			'hBulkMove' => _n_noop('Move %1$s field to step %2$s', 'Move %1$s fields to step %2$s', 'easy-form-builder'),
			/* translators: builder undo history. %s: number of fields */
			'hBulkReq' => _n_noop('Make %s field required', 'Make %s fields required', 'easy-form-builder'),
			/* translators: builder undo history. %s: number of fields */
			'hBulkOpt' => _n_noop('Make %s field optional', 'Make %s fields optional', 'easy-form-builder'),
			/* translators: builder undo history. %1$s: number of fields, %2$s: a width */
			'hBulkWidth' => _n_noop('Set the width of %1$s field to %2$s', 'Set the width of %1$s fields to %2$s', 'easy-form-builder'),
			/* translators: builder delete question. %s: number of rules */
			'delRefsWarn' => _n_noop('Careful: %s rule or calculation uses these fields. It stops working until you change it.', 'Careful: %s rules or calculations use these fields. They stop working until you change them.', 'easy-form-builder'),
			/* translators: builder note. %s: number of CSS rules */
			'customCssDropped' => _n_noop('%s rule was removed because it could load content from outside the page.', '%s rules were removed because they could load content from outside the page.', 'easy-form-builder'),
			/* translators: builder search. %s: number of fields */
			'nFieldsFound' => _n_noop('%s field found', '%s fields found', 'easy-form-builder'),
			/* translators: form versions. %1$s: number of versions, %2$s: the most kept */
			'revCount' => _n_noop('%1$s version kept (up to %2$s earlier ones with this plan and setting).', '%1$s versions kept (up to %2$s earlier ones with this plan and setting).', 'easy-form-builder'),
			/* translators: repeater group. %s: number of fields */
			'rptDeleteConfirm' => _n_noop('Delete the group and the %s field inside it?', 'Delete the group and the %s fields inside it?', 'easy-form-builder'),
			/* translators: entries list. %s: number of entries */
			'entExported' => _n_noop('%s entry exported.', '%s entries exported.', 'easy-form-builder'),
			/* translators: entries list. %s: number of entries */
			'entMovedTrash' => _n_noop('%s entry moved to trash.', '%s entries moved to trash.', 'easy-form-builder'),
			/* translators: entries list. %s: number of entries */
			'entRestored' => _n_noop('%s entry restored.', '%s entries restored.', 'easy-form-builder'),
			/* translators: entries list. %s: number of entries */
			'entDeleted' => _n_noop('%s entry deleted permanently.', '%s entries deleted permanently.', 'easy-form-builder'),
			/* translators: entries list. %s: number of entries */
			'entMarkedSpam' => _n_noop('%s entry marked as spam.', '%s entries marked as spam.', 'easy-form-builder'),
			/* translators: entries list. %s: number of entries */
			'entMarkedNotSpam' => _n_noop('%s entry moved back from spam.', '%s entries moved back from spam.', 'easy-form-builder'),
			/* translators: entries list. %s: number of entries */
			'entMarkedRead' => _n_noop('%s entry marked as read.', '%s entries marked as read.', 'easy-form-builder'),
			/* translators: entries list. %s: number of entries */
			'entMarkedUnread' => _n_noop('%s entry marked as unread.', '%s entries marked as unread.', 'easy-form-builder'),
			/* translators: entries list. %s: number of entries */
			'entStarredN' => _n_noop('%s entry starred.', '%s entries starred.', 'easy-form-builder'),
			/* translators: entries list. %s: number of entries */
			'entPageSelected' => _n_noop('%s entry on this page is selected.', 'All %s entries on this page are selected.', 'easy-form-builder'),
			/* translators: entries list. %s: number of entries */
			'entUnstarredN' => _n_noop('%s star removed.', '%s stars removed.', 'easy-form-builder'),
			/* translators: entries list. %s: number of results */
			'entAllSelectedN' => _n_noop('%s result is selected.', 'All %s results are selected.', 'easy-form-builder'),
			/* translators: entries list, a button. %s: number of results */
			'entSelectAllN' => _n_noop('Select %s result', 'Select all %s results', 'easy-form-builder'),
			/* translators: entries list. %s: number of results */
			'entNResults' => _n_noop('%s result', '%s results', 'easy-form-builder'),
			/* translators: entries, resend. %s: number of entries */
			'entResendBulk' => _n_noop('The %s selected entry is sent to its own recipients.', 'Each of the %s selected entries is sent to its own recipients.', 'easy-form-builder'),
			/* translators: entries statistics. %s: number of days */
			'entDays' => _n_noop('Last %s day', 'Last %s days', 'easy-form-builder'),
			/* translators: entry history. %1$s: a user, %2$s: number of recipients */
			'entHistResend' => _n_noop('%1$s resent the notification to %2$s recipient', '%1$s resent the notification to %2$s recipients', 'easy-form-builder'),
			/* translators: entries settings. %s: number of days */
			'entTrashAuto' => _n_noop('Entries in the trash are deleted after %s day.', 'Entries in the trash are deleted after %s days.', 'easy-form-builder'),
			/* translators: entries. %s: number of recipients */
			'entResent' => _n_noop('Notification sent to %s recipient.', 'Notification sent to %s recipients.', 'easy-form-builder'),
			/* translators: privacy settings. %s: number of entries */
			'prvPreview' => _n_noop('%s entry will be removed on the next run.', '%s entries will be removed on the next run.', 'easy-form-builder'),
			/* translators: privacy settings. %1$s: number of days */
			'prvConfirm' => _n_noop('Entries older than %1$s day will be removed. This cannot be undone. Continue?', 'Entries older than %1$s days will be removed. This cannot be undone. Continue?', 'easy-form-builder'),
			/* translators: privacy settings. %1$s: a date, %2$s: number of entries */
			'prvLastRun' => _n_noop('Last run: %1$s, %2$s entry removed', 'Last run: %1$s, %2$s entries removed', 'easy-form-builder'),
			/* translators: form privacy. %s: number of days */
			'prvNoStoreFiles' => _n_noop('Links to uploaded files in the email work for %s day; then the files are deleted.', 'Links to uploaded files in the email work for %s days; then the files are deleted.', 'easy-form-builder'),
			/* translators: privacy clean-up. %s: number of entries */
			'prvRetainedPay' => _n_noop('%s payment entry was anonymized and kept for financial records.', '%s payment entries were anonymized and kept for financial records.', 'easy-form-builder'),
			/* translators: response colours. %s: number of changes */
			'respClrDirtyMany' => _n_noop('%s unsaved change', '%s unsaved changes', 'easy-form-builder'),
			/* translators: builder, unique answers. %s: number of entries */
			'tvBackfill' => _n_noop('Checking %s earlier entry for duplicates…', 'Checking %s earlier entries for duplicates…', 'easy-form-builder'),
			/* translators: admin notice. %s: number of forms */
			'unavTitle' => _n_noop('%s of your published forms uses a feature this site cannot run now.', '%s of your published forms use a feature this site cannot run now.', 'easy-form-builder'),
			/* translators: ranking results. %s: number of answers */
			'rnkAnswers' => _n_noop('%s answer', '%s answers', 'easy-form-builder'),
			/* translators: entry viewer. %s: number of files */
			'filesOfField' => _n_noop('%s file', '%s files', 'easy-form-builder'),
			/* translators: entry viewer. %s: number of rows */
			'rptRowsCount' => _n_noop('%s row', '%s rows', 'easy-form-builder'),
			/* translators: auto-populate, the word after a number of fields */
			'atfllField' => _n_noop('field', 'fields', 'easy-form-builder'),
			/* translators: builder accessibility check. %s: number of things found */
			'a11yFound' => _n_noop('Found %s thing to look at. Nothing is blocked: the form still saves.', 'Found %s things to look at. Nothing is blocked: the form still saves.', 'easy-form-builder'),
			/* translators: builder, suggestions of a field. %s: number of suggestions */
			'tvDatalistCount' => _n_noop('%s suggestion', '%s suggestions', 'easy-form-builder'),
			/* translators: privacy settings. %s: number of stored addresses */
			'prvPurgeIpDone' => _n_noop('%s stored address was updated.', '%s stored addresses were updated.', 'easy-form-builder'),
			/* translators: form versions, the end of a list of changed settings. %s: number of other settings */
			'revOtherKeys' => _n_noop('%s other setting', '%s other settings', 'easy-form-builder'),
			/* translators: builder, choices added in bulk. %s: number of choices */
			'bulkChoices' => _n_noop('%s choice', '%s choices', 'easy-form-builder'),
			/* translators: builder, choices added in bulk. %s: number of repeated labels */
			'bulkDupLabels' => _n_noop('%s repeated label', '%s repeated labels', 'easy-form-builder'),
		);
		return $d;
	}

	/** QA r8 B2: the older phrase (key, English) whose site text stands for a plural entry (one old phrase, now two counts). */
	const PLURAL_LEGACY_EFB = array('bulkChoices' => array('bulkCount', '%1$s choices, %2$s repeated labels'));

	public static function plural_efb() {
		$out = array();
		$defs = self::plural_defs_efb();
		$keys = array();
		foreach ($defs as $k => $p) $keys[] = isset(self::PLURAL_LEGACY_EFB[$k]) ? self::PLURAL_LEGACY_EFB[$k][0] : $k;
		list($site, $dflt) = self::plural_texts_efb($keys);
		foreach ($defs as $k => $p) {
			$o = array('other' => esc_html(translate_nooped_plural($p, 100, 'easy-form-builder')));
			foreach (array('one' => 1, 'two' => 2, 'few' => 3, 'many' => 11, 'zero' => 0) as $c => $n) {
				$v = esc_html(translate_nooped_plural($p, $n, 'easy-form-builder'));
				if ($v !== $o['other']) $o[$c] = $v;
			}
			$lg = isset(self::PLURAL_LEGACY_EFB[$k]) ? self::PLURAL_LEGACY_EFB[$k] : array($k, null);
			$own = isset($site[$lg[0]]) ? self::plural_own_efb($p, $site[$lg[0]], isset($dflt[$lg[0]]) ? $dflt[$lg[0]] : '', $lg[1]) : null;
			if ($own !== null) $o['own'] = $own;
			// Not translated yet: the English forms, picked by the English rule (Persian "one" for 0 read "0 label").
			if ($o['other'] === esc_html($p['plural']) && (!isset($o['one']) || $o['one'] === esc_html($p['singular']))) $o['en'] = 1;
			$out[$k] = emsfb_plural_or_existing_efb($k, $o); // QA r19 U2
		}
		return $out;
	}

	/** QA r8 B2: [the site's text (an owner's wording or the default), the default] of these phrase keys. */
	private static function plural_texts_efb(array $keys) {
		if (!function_exists('get_efbFunction')) return array(array(), array());
		$fn = get_efbFunction();
		$site = $fn->text_efb($keys);
		$prev = self::$l10n_defaults_efb;
		self::$l10n_defaults_efb = function_exists('determine_locale') ? determine_locale() : 'en_US';
		try { $dflt = $fn->text_efb($keys); } finally { self::$l10n_defaults_efb = $prev; }
		return array(is_array($site) ? $site : array(), is_array($dflt) ? $dflt : array());
	}

	/**
	 * QA r8 B2: the text that stays instead of plural entry $p, or null (the plural entry is used): an owner's wording
	 * ($site differs from the default and from every form of the phrase); else, while the plural entry has no
	 * translation, the older translation of the phrase ($dflt, not English): never English instead of a translation.
	 */
	public static function plural_own_efb($p, $site, $dflt, $old_en = null) {
		$n = function ($s) { return class_exists('\\Emsfb\\L10n_Overrides') ? \Emsfb\L10n_Overrides::norm($s) : trim(html_entity_decode((string) $s, ENT_QUOTES, 'UTF-8')); };
		$en = array($n($p['singular']), $n($p['plural']), $n((string) $old_en));
		$tr = array();
		foreach (array(1, 2, 3, 11, 100, 0) as $c) $tr[] = $n(translate_nooped_plural($p, $c, 'easy-form-builder'));
		$tr = array_values(array_unique($tr));
		if (is_string($site) && $n($site) !== '' && $n($site) !== $n($dflt) && !in_array($n($site), array_merge($en, $tr), true)) return $site;
		if (!array_diff($tr, $en) && is_string($dflt) && $n($dflt) !== '' && !in_array($n($dflt), $en, true)) return $dflt;
		return null;
	}

	/** Phrase $k for count $n; $own (the site's text) stays only if it is an owner's wording, or an older translation while the plural entry has none. */
	public static function n_efb($k, $n, $own = '') {
		$p = self::plural_defs_efb()[$k];
		list(, $dflt) = self::plural_texts_efb(array($k));
		$keep = self::plural_own_efb($p, $own, isset($dflt[$k]) ? $dflt[$k] : '');
		return $keep !== null ? $keep : esc_html(translate_nooped_plural($p, (int) $n, 'easy-form-builder'));
	}

	public function text_efb($inp,$page_request = 'default') {

         if (static::$cached_settings === null) {
            static::$cached_settings = get_setting_Emsfb();
            static::$cached_lang = $this->detect_current_lang_slug();
        }
	// L10N-1: once the saved phrases are only the changes, the old compatibility code is not used.
	$efb_dflt = self::$l10n_defaults_efb;
	$ac = $efb_dflt !== false || (class_exists('\\Emsfb\\L10n_Overrides') && \Emsfb\L10n_Overrides::migrated()) ? static::$cached_settings : $this->normalize_text_settings_compat(static::$cached_settings);
	static::$cached_settings = $ac;
        $efb_lang = static::$cached_lang;
        $efb_needX    = ($inp === 1);
        $efb_ver      = $this->get_text_version($ac);

        $efb_subset   = 'all';
        if (is_array($inp)) {
            $tmp = array_values(array_unique($inp));
            sort($tmp);
            $efb_subset = 'subset:' . substr(md5(json_encode($tmp)), 0, 12);
        } elseif ($efb_needX) {
            $efb_subset = 'with-extra';
        }

        // NOTE: the cache group here is 'efb', not the plugin's usual 'emsfb'.
        // It is only paired with the matching wp_cache_set() at the end of this
        // method; both must be changed together or the cache silently misses on
        // every request and the whole array is rebuilt each time.
        // Cache key for the fully-built language array. Invalidation is by
        // versioning the key ($efb_ver changes when the text settings change),
        // which is why no wp_cache_delete() exists for this entry. The plugin
        // version is part of the key as well: the defaults below ship with the
        // code, so without it an update would keep serving the previous
        // release's phrases from a persistent object cache until the entry
        // expired on its own.
        // determine_locale() keeps admins with different profile languages and
        // switch_to_locale() calls apart; the add-on signature changes whenever a
        // migrated add-on's phrase or language file changes. A subset never reads
        // add-on files, so it needs no signature.
        $efb_locale    = function_exists('determine_locale') ? determine_locale() : $efb_lang;
        $efb_addon_sig = is_array($inp) ? 'subset' : emsfb_addon_i18n_signature_efb();
        $efb_ck_final = "langfinal:" . EMSFB_PLUGIN_VERSION . ":$efb_lang:$efb_locale:$efb_addon_sig:$efb_ver:$efb_subset:$page_request" . ($efb_dflt !== false ? ':dflt:' . $efb_dflt : '');

        if (isset(self::$req_cache[$efb_ck_final])) {
            return self::$req_cache[$efb_ck_final];
        }
        $efb_cached_final = wp_cache_get($efb_ck_final, 'efb');
        if ($efb_cached_final !== false) {
            self::$req_cache[$efb_ck_final] = $efb_cached_final;
            return $efb_cached_final;
        }

		$ac= get_setting_Emsfb();
		$state= $efb_dflt === false && $ac!=='null' && isset($ac->text) && gettype($ac->text)!='string' ? true : false ;
		$efb_lk = "$efb_lang:$efb_locale:$efb_ver:$efb_dflt";
		if (isset(self::$req_lang[$efb_lk])) {
			$lang = self::$req_lang[$efb_lk];
		} else {
		// "key" => static fn() => esc_html__(…): an owner's own text of the key goes first (below).
		$lang = [

			/* translators: Create = to make or build form */
			"create" => static fn() => esc_html__('Create','easy-form-builder'),
			"define" => static fn() => esc_html__('Define','easy-form-builder'),
			"formName" => static fn() => esc_html__('Form Name','easy-form-builder'),
			"createDate" => static fn() => esc_html__('Create Date','easy-form-builder'),
			"edit" => static fn() => esc_html__('Edit','easy-form-builder'),
			"content" => static fn() => esc_html__('Content','easy-form-builder'),
			"trackNo" => static fn() => esc_html__('Confirmation Code','easy-form-builder'),
			/* translators: By = submitted by/created by (indicating author/creator) */
			"by" => static fn() => esc_html__('By','easy-form-builder'),
			/* translators: IP = Internet Protocol address */
			"ip" => static fn() => esc_html__('IP','easy-form-builder'),
			/* translators: Guest = user who is not logged in */
			"guest" => static fn() => esc_html__('Guest','easy-form-builder'),
			/* translators: Response = reply or answer to a form submission */
			"response" => static fn() => esc_html__('Response','easy-form-builder'),
			/* translators: Date Picker = calendar widget for selecting dates */
			"date" => static fn() => esc_html__('Date Picker','easy-form-builder'),
			/* translators: Video Download Link = link to download a video file */
			"videoDownloadLink" => static fn() => esc_html__('Video Download','easy-form-builder'),
			/* translators: Download Video = action to save a video file locally */
			"downloadViedo" => static fn() => esc_html__('Download Video','easy-form-builder'),
			"download" => static fn() => esc_html__('Download','easy-form-builder'),
			"youCantUseHTMLTagOrBlank" => static fn() => esc_html__('Please avoid using HTML tags and ensure that your message is not blank.','easy-form-builder'),
			/* translators: Reply = label for replying to a message */
			"reply" => static fn() => esc_html__('Reply','easy-form-builder'),
			/* translators: Placeholder shown inside the empty reply editor in the responses panel */
			"replyMsg" => static fn() => esc_html__('Type your reply&hellip;','easy-form-builder'),
			/* translators: Messages = plural of message, multiple communications */
			"messages" => static fn() => esc_html__('Messages','easy-form-builder'),
			"pleaseWaiting" => static fn() => esc_html__('Please Wait','easy-form-builder'),
			"loading" => static fn() => esc_html__('Loading','easy-form-builder'),
			"remove" => static fn() => esc_html__('Remove!','easy-form-builder'),
			"areYouSureYouWantDeleteItem" => static fn() => esc_html__('Are you sure you want to delete this?','easy-form-builder'),
			"no" => static fn() => esc_html__('No','easy-form-builder'),
			"yes" => static fn() => esc_html__('Yes','easy-form-builder'),

			"proVersion" => static fn() => esc_html__('Pro Version','easy-form-builder'),
			"getProVersion" => static fn() => esc_html__('Activate Pro version','easy-form-builder'),
			"reCAPTCHA" => static fn() => esc_html__('reCAPTCHA','easy-form-builder'),

			"alertEmail" => static fn() => esc_html__('Alert Email','easy-form-builder'),
			/* translators: Enter Admin Email = input field for administrator's email address */
			"enterAdminEmail" => static fn() => esc_html__('Enter the admin email address to receive email notifications.','easy-form-builder'),
			/* translators: Confirmation Code Finder = tool to locate confirmation codes [shortcode] */
			"trackingCodeFinder" => static fn() => esc_html__('Confirmation Code Finder','easy-form-builder'),
			"copyAndPasteBelowShortCodeTrackingCodeFinder" => static fn() => esc_html__('Copy and paste this shortcode to add the confirmation code finder to any page or post.','easy-form-builder'),
			"save" => static fn() => esc_html__('Save','easy-form-builder'),
			"saved" => static fn() => esc_html__('Saved','easy-form-builder'),
			/* translators: Step Name = name of a step in a multi-step form */
			"stepName" => static fn() => esc_html__('Step Name','easy-form-builder'),
			/* translators: Elements = components or tags of a form */
			"elements" => static fn() => esc_html__('Elements:','easy-form-builder'),
			"delete" => static fn() => esc_html__('Delete','easy-form-builder'),
			/* translators: New Option = label for adding a new option to a form field */
			"newOption" => static fn() => esc_html__('New option','easy-form-builder'),
			/* translators: Required = field must be filled out */
			"required" => static fn() => esc_html__('Required','easy-form-builder'),
			/* translators: Text = label for a input field for text */
			"button" => static fn() => esc_html__('Text','easy-form-builder'),
			/* translators: Password = input field for password */
			"password" => static fn() => esc_html__('Password','easy-form-builder'),
			/* translators: Email = input field for email address */
			"email" => static fn() => esc_html__('Email','easy-form-builder'),
			/* translators: Number = input field for numeric values */
			"number" => static fn() => esc_html__('Number','easy-form-builder'),
			/* translators: File = input field for uploading files */
			"file" => static fn() => esc_html__('File upload','easy-form-builder'),
			/* translators: Tel = Telephone/Phone number */
			"tel" => static fn() => esc_html__('Tel','easy-form-builder'),
			/* translators: Textarea = input field for text[textarea] */
			"textarea" => static fn() => esc_html__('Longer Text','easy-form-builder'),
			/* translators: Checkbox = input field for selecting options */
			"checkbox" => static fn() => esc_html__('Check Box','easy-form-builder'),
			/* translators: Radio Button = input field for selecting one option from many */
			"radiobutton" => static fn() => esc_html__('Radio Button','easy-form-builder'),
			/* translators: Radio = input field for selecting one option from many */
			"radio" => static fn() => esc_html__('Radio','easy-form-builder'),
			/* translators: URL = Website address/link */
			"url" => static fn() => esc_html__('URL','easy-form-builder'),
			/* translators: Range = input field for selecting a value within a range */
			"range" => static fn() => esc_html__('Range','easy-form-builder'),
			/* translators: Color Picker = input field for selecting a color */
			"color" => static fn() => esc_html__('Color Picker','easy-form-builder'),
			/* translators: File Type = type of file allowed for upload (e.g., jpg, png, pdf) */
			"fileType" => static fn() => esc_html__('File Type','easy-form-builder'),
			/* translators: Label = text label for a form element */
			"label" => static fn() => esc_html__('Label','easy-form-builder'),
			"labels" => static fn() => esc_html__('Labels','easy-form-builder'),
			/* translators: Class = CSS class for styling */
			"class" => static fn() => esc_html__('Class','easy-form-builder'),
			/* translators: ID = Identifier */
			"id" => static fn() => esc_html__('ID','easy-form-builder'),
			/* translators: Tooltip = small popup text that appears when hovering over an element */
			"tooltip" => static fn() => esc_html__('Tooltip','easy-form-builder'),
			/* translators: Congratulations/success message */
			"goodJob" => static fn() => esc_html__('Good Job','easy-form-builder'),
			"formUpdatedDone" => static fn() => esc_html__('The form has been successfully updated','easy-form-builder'),
			"formIsBuild" => static fn() => esc_html__('The form is successfully built','easy-form-builder'),
			/* translators: Form Code = code snippet representing the form */
			"formCode" => static fn() => esc_html__('Form Code','easy-form-builder'),
			"close" => static fn() => esc_html__('Close','easy-form-builder'),
			"done" => static fn() => esc_html__('Done','easy-form-builder'),
			/* translators: Please fill in all required fields = message prompting the user to complete mandatory fields */
			"pleaseFillInRequiredFields" => static fn() => esc_html__('Please fill in all required fields.','easy-form-builder'),
			/* translators: Available in Pro version = message indicating a feature is only available in the Pro version */
			"availableInProversion" => static fn() => esc_html__('This option is only available in the Pro version.','easy-form-builder'),
			"ifYouNeedCreateMoreThan2Steps" => static fn() => esc_html__('If you need to create more than 2 steps, you can activate the pro version of Easy Form Builder, which allows for unlimited steps.','easy-form-builder'),
			"preview" => static fn() => esc_html__('Preview','easy-form-builder'),
			"somethingWentWrongPleaseRefresh" => static fn() => esc_html__('Something went wrong. Please refresh the page and try again.','easy-form-builder'),
			"selectOpetionDisabled" => static fn() => esc_html__('Choose an option (not available in test view)','easy-form-builder'),
			"pleaseEnterTheTracking" => static fn() => esc_html__('Please enter the Confirmation Code','easy-form-builder'),
			"formNotFound" => static fn() => esc_html__('Form not found.','easy-form-builder'),
			/* translators: V01 = Validation error code 01 */
			"errorV01" => static fn() => esc_html__('Oops, V01 Error occurred.','easy-form-builder'),
			"password8Chars" => static fn() => esc_html__('Password should be at least 8 characters long.','easy-form-builder'),
			"registered" => static fn() => esc_html__('Registered','easy-form-builder'),
			"yourInformationRegistered" => static fn() => esc_html__('Your information is successfully registered','easy-form-builder'),
			"youNotPermissionUploadFile" => static fn() => esc_html__('You do not have permission to upload this file:','easy-form-builder'),
			/* translators: NN is the file type (e.g., image, document, PDF) */
			/* translators: QA5 note: visitor: a chosen file of a type the field refuses; %s is the list of allowed extensions (.png, .jpg, …) */
			"fileTypeNotAllowed" => static fn() => esc_html__('This file type is not allowed. Allowed: %s','easy-form-builder'),
			"pleaseUploadA" => static fn() => esc_html__('Please upload NN file','easy-form-builder'),
			"please" => static fn() => esc_html__('Please','easy-form-builder'),
			"trackingForm" => static fn() => esc_html__('Tracking Form','easy-form-builder'),
			"trackingCodeIsNotValid" => static fn() => esc_html__('The confirmation Code is not valid.','easy-form-builder'),
			/* translators: Instruction to check the reCAPTCHA checkbox - 'I am not a robot' */
			"checkedBoxIANotRobot" => static fn() => esc_html__('Please tick the box to confirm you are not a robot.','easy-form-builder'),
			"howConfigureEFB" => static fn() => esc_html__('How to configure Easy Form Builder','easy-form-builder'),

			"howGetGooglereCAPTCHA" => static fn() => esc_html__('How to get Google reCAPTCHA and implement it into Easy Form Builder','easy-form-builder'),
			"howActivateAlertEmail" => static fn() => esc_html__('How to activate the alert email for new form submission','easy-form-builder'),
			"howCreateAddForm" => static fn() => esc_html__('How to create and add a form with Easy Form Builder','easy-form-builder'),
			"howActivateTracking" => static fn() => esc_html__('How to activate a Confirmation Code in Easy Form Builder','easy-form-builder'),
			"howWorkWithPanels" => static fn() => esc_html__('How to work with panels in Easy Form Builder','easy-form-builder'),
			/* translators: Points = score/rating points */
			"points" => static fn() => esc_html__('points','easy-form-builder'),
			"howAddTrackingForm" => static fn() => esc_html__('How to add The Confirmation Code Finder to a post, page, or custom post type','easy-form-builder'),
			"howFindResponse" => static fn() => esc_html__('How to find a specific submission using the Confirmation Code','easy-form-builder'),
			"pleaseEnterVaildValue" => static fn() => esc_html__('Please enter a valid value','easy-form-builder'),
			/* translators: Shown under a Jalali/Hijri date field when the typed value is not a valid date */
			"enterValidDate" => static fn() => esc_html__('Please enter a valid date','easy-form-builder'),
			"step" => static fn() => esc_html__('Step','easy-form-builder'),
			"orClickHere" => static fn() => esc_html__('or click here','easy-form-builder'),
			/* translators: CSV = Comma-Separated Values - a spreadsheet file format */
			"downloadCSVFile" => static fn() => esc_html__('Download CSV file','easy-form-builder'),
			"downloadCSVFileSub" => static fn() => esc_html__('Download subscriptions CSV.','easy-form-builder'),
			"login" => static fn() => esc_html__('Login','easy-form-builder'),
			"send" => static fn() => esc_html__('Send','easy-form-builder'),
			"contactUs" => static fn() => esc_html__('Contact us','easy-form-builder'),
			"support" => static fn() => esc_html__('Support','easy-form-builder'),
			"subscribe" => static fn() => esc_html__('Subscribe','easy-form-builder'),
			"logout" => static fn() => esc_html__('Logout','easy-form-builder'),
			"survey" => static fn() => esc_html__('Survey','easy-form-builder'),
			"chart" => static fn() => esc_html__('Chart','easy-form-builder'),
			"noComment" => static fn() => esc_html__('No comment','easy-form-builder'),
			"easyFormBuilder" => static fn() => esc_html__('Easy Form Builder','easy-form-builder'),
			"byWhiteStudioTeam" => static fn() => esc_html__('By WhiteStudio.team','easy-form-builder'),
			"createForms" => static fn() => esc_html__('Create Forms','easy-form-builder'),
			"tutorial" => static fn() => esc_html__('Tutorial','easy-form-builder'),
			"forms" => static fn() => esc_html__('Forms','easy-form-builder'),
			"efbIsTheUserSentence" => static fn() => esc_html__('Easy Form Builder is an intuitive and user-friendly tool that lets you create custom, multi-step forms in just minutes, without requiring any coding skills.','easy-form-builder'),
			"efbYouDontNeedAnySentence" => static fn() => esc_html__('You do not have to be a coding expert to use Easy Form Builder. Simply drag and drop the fields to create customized multistep forms easily. Plus, you can connect each submission to a unique request using the Confirmation Code feature.','easy-form-builder'),
			"newResponse" => static fn() => esc_html__('New Response','easy-form-builder'),
			"read" => static fn() => esc_html__('Read','easy-form-builder'),
			"copy" => static fn() => esc_html__('Copy','easy-form-builder'),
			"general" => static fn() => esc_html__('General','easy-form-builder'),
			"dadFieldHere" => static fn() => esc_html__('Drag & Drop Fields Here','easy-form-builder'),
			"help" => static fn() => esc_html__('Help','easy-form-builder'),
			"setting" => static fn() => esc_html__('Setting','easy-form-builder'),
			"maps" => static fn() => esc_html__('Maps','easy-form-builder'),
			"youCanFindTutorial" => static fn() => esc_html__('Find video tutorials in the adjacent box and click the document button for tutorials and articles.','easy-form-builder'),
			"proUnlockMsg" => static fn() => esc_html__('Activate Pro version for more features and unlimited access to all plugin services.','easy-form-builder'),
			/* translators: API = Application Programming Interface - a code that allows software to communicate */
			"aPIKey" => static fn() => esc_html__('API KEY','easy-form-builder'),
			"youNeedAPIgMaps" => static fn() => esc_html__('Your form needs an API key for Google Maps to work properly.','easy-form-builder'),
			"copiedClipboard" => static fn() => esc_html__('Copied to Clipboard','easy-form-builder'),
			"noResponse" => static fn() => esc_html__('No Response','easy-form-builder'),
			/* translators: Description shown under the "No Response" empty state in the responses panel */
			"noResponseDesc" => static fn() => esc_html__('Submitted responses will appear here.','easy-form-builder'),
			"clickHere" => static fn() => esc_html__('Click here','easy-form-builder'),
			/* translators: Captchas = tab name in the settings panel for configuring CAPTCHA services */
			"captchas" => static fn() => esc_html__('Captchas','easy-form-builder'),
			"emailServer" => static fn() => esc_html__('Email server','easy-form-builder'),
			"beforeUsingYourEmailServers" => static fn() => esc_html__('Use this test to check if your server can send emails properly.','easy-form-builder'),
			"emailSetting" => static fn() => esc_html__('Email Settings','easy-form-builder'),
			"clickToCheckEmailServer" => static fn() => esc_html__('Check Email Server','easy-form-builder'),
			/* translators: D&D means Drag and Drop */
			"dadfile" => static fn() => esc_html__('D&D File Upload','easy-form-builder'),
			"audio_recorder" => static fn() => esc_html__('Audio Recorder','easy-form-builder'),
			"video_recorder" => static fn() => esc_html__('Video Recorder','easy-form-builder'),
			"screen_recorder" => static fn() => esc_html__('Screen Recorder','easy-form-builder'),
			"field" => static fn() => esc_html__('Field','easy-form-builder'),
			"advanced" => static fn() => esc_html__('Advanced','easy-form-builder'),
			"switch" => static fn() => esc_html__('Switch','easy-form-builder'),
			"locationPicker" => static fn() => esc_html__('Location Picker','easy-form-builder'),
			"rating" => static fn() => esc_html__('Rating','easy-form-builder'),
			"esign" => static fn() => esc_html__('Signature','easy-form-builder'),
			"yesNo" => static fn() => esc_html__('Yes/No','easy-form-builder'),
			/* translators: HTML = HyperText Markup Language - code for web pages */
			"htmlCode" => static fn() => esc_html__('HTML Code','easy-form-builder'),
			/* translators: Desktop = computer/PC view (as opposed to mobile/tablet) */
			"pcPreview" => static fn() => esc_html__('Desktop Preview','easy-form-builder'),
			"youDoNotAddAnyInput" => static fn() => esc_html__('You have not added any fields.','easy-form-builder'),
			"copyShortcode" => static fn() => esc_html__('Copy Shortcode','easy-form-builder'),
			/* translators: ShortCode = a WordPress code snippet inserted in brackets like [form id=1] */
			"shortcode" => static fn() => esc_html__('ShortCode','easy-form-builder'),
			"copyTrackingcode" => static fn() => esc_html__('Copy Confirmation Code','easy-form-builder'),
			"previewForm" => static fn() => esc_html__('Preview Form','easy-form-builder'),
			"activateProVersion" => static fn() => esc_html__('Upgrade to Pro','easy-form-builder'),
			"itAppearedStepsEmpty" => static fn() => esc_html__('It seems that some of the steps in your form are empty. Please add a field to all steps before saving.','easy-form-builder'),
			/* translators: Message shown when user tries to use Pro features without activating Pro version */
			"youUseProElements" => static fn() => esc_html__('You are using the pro field in the form. To save and use the form including pro fields, activate Pro.','easy-form-builder'),
			"sampleDescription" => static fn() => esc_html__('Sample description','easy-form-builder'),
			/* translators: Pro version = Premium/paid version of the plugin */
			"fieldAvailableInProversion" => static fn() => esc_html__('This feature is only available in the Pro version of Easy Form Builder.','easy-form-builder'),
			"editField" => static fn() => esc_html__('Edit Field','easy-form-builder'),
			"description" => static fn() => esc_html__('Description','easy-form-builder'),
			"descriptions" => static fn() => esc_html__('Descriptions','easy-form-builder'),
			"thisEmailNotificationReceive" => static fn() => esc_html__('Enable email notifications','easy-form-builder'),
			"activeTrackingCode" => static fn() => esc_html__('Show Confirmation Code','easy-form-builder'),
			"addGooglereCAPTCHAtoForm" => static fn() => esc_html__('Add Google reCAPTCHA to the form','easy-form-builder'),
			"dontShowIconsStepsName" => static fn() => esc_html__('Hide icons and step names.','easy-form-builder'),
			"dontShowProgressBar" => static fn() => esc_html__('Hide progress bar','easy-form-builder'),
			"stepsStyle" => static fn() => esc_html__('Steps style','easy-form-builder'),
			/* translators: name of the step and progress bar look the plugin has always drawn */
			"styleClassic" => static fn() => esc_html__('Classic','easy-form-builder'),
			"styleClassicHint" => static fn() => esc_html__('The original look. Adds no extra CSS or JavaScript to your page.','easy-form-builder'),
			"styleNewHint" => static fn() => esc_html__('Adds a small amount of CSS to the page, built from your own colours.','easy-form-builder'),
			"progressStyle" => static fn() => esc_html__('Progress bar style','easy-form-builder'),
			/* translators: name of the step indicator drawn as numbered circles joined by a line */
			"stepStyleCircles" => static fn() => esc_html__('Circles','easy-form-builder'),
			/* translators: name of the step indicator drawn as rounded pill shaped buttons */
			"stepStylePills" => static fn() => esc_html__('Pills','easy-form-builder'),
			/* translators: name of the step indicator drawn as a ribbon of arrow shaped segments */
			"stepStyleChevrons" => static fn() => esc_html__('Ribbon','easy-form-builder'),
			/* translators: name of the progress indicator drawn as one continuous bar */
			"progStyleBar" => static fn() => esc_html__('Single bar','easy-form-builder'),
			/* translators: name of the progress indicator drawn as one block per step */
			"progStyleSegments" => static fn() => esc_html__('Segments','easy-form-builder'),
			/* translators: name of the progress indicator drawn as a circular gauge */
			"progStyleRing" => static fn() => esc_html__('Ring','easy-form-builder'),
			/* translators: 1: current step number, 2: total number of steps */
			"stepXofY" => static fn() => esc_html__('Step %1$s of %2$s','easy-form-builder'),
			/* translators: %s: completion percentage, already formatted with a percent sign */
			"percentComplete" => static fn() => esc_html__('%s complete','easy-form-builder'),
			/* translators: Private form = form visible only to logged-in users */
			"showTheFormTologgedUsers" => static fn() => esc_html__('Private form','easy-form-builder'),
			"labelSize" => static fn() => esc_html__('Label size','easy-form-builder'),
			"default" => static fn() => esc_html__('Default','easy-form-builder'),
			"small" => static fn() => esc_html__('Small','easy-form-builder'),
			"large" => static fn() => esc_html__('Large','easy-form-builder'),
			"xlarge" => static fn() => esc_html__('XLarge','easy-form-builder'),
			"xxlarge" => static fn() => esc_html__('XXLarge','easy-form-builder'),
			"xxxlarge" => static fn() => esc_html__('XXXLarge','easy-form-builder'),
			"labelPostion" => static fn() => esc_html__('Label Position','easy-form-builder'),
			"align" => static fn() => esc_html__('Align','easy-form-builder'),
			"left" => static fn() => esc_html__('Left','easy-form-builder'),
			"center" => static fn() => esc_html__('Center','easy-form-builder'),
			"right" => static fn() => esc_html__('Right','easy-form-builder'),
			"width" => static fn() => esc_html__('Width','easy-form-builder'),
			/* translators: Mobile Width = width of element on mobile devices */
			"swidth" => static fn() => esc_html__('%s width','easy-form-builder'),
			/* translators: %s = context prefix (e.g. Mobile/Desktop). Label Position = position of field label */
			"slabelPosition" => static fn() => esc_html__('%s Label Position','easy-form-builder'),
			/* translators: %s = context prefix (e.g. Mobile/Desktop). Label size = font size of field label */
			"slabelSize" => static fn() => esc_html__('%s Label size','easy-form-builder'),
			/* translators: %s = context prefix (e.g. Mobile/Desktop). Label Align = text alignment of field label */
			"slabelAlign" => static fn() => esc_html__('%s Label | Align','easy-form-builder'),
			/* translators: %s = context prefix (e.g. Mobile/Desktop). Description Align = text alignment of field description */
			"sdescAlign" => static fn() => esc_html__('%s Description | Align','easy-form-builder'),
			/* translators: %s = context prefix (e.g. Mobile/Desktop). Buttons Align = alignment of the form navigation/submit buttons */
			"sbtnsAlign" => static fn() => esc_html__('%s Buttons | Align','easy-form-builder'),
			/* translators: Desktop = computer/PC view */
			"desktop" => static fn() => esc_html__('Desktop','easy-form-builder'),
			/* translators: Mobile = mobile phone view */
			"mobileView" => static fn() => esc_html__('Mobile','easy-form-builder'),
			/* translators: CSS = Cascading Style Sheets - used for styling/design */
			"cSSClasses" => static fn() => esc_html__('CSS Classes','easy-form-builder'),
			"defaultValue" => static fn() => esc_html__('Default value','easy-form-builder'),
			"placeholder" => static fn() => esc_html__('Placeholder','easy-form-builder'),
			"enterAdminEmailReceiveNoti" => static fn() => esc_html__('Enter email address to receive notifications.','easy-form-builder'),
			/* translators: Corners = button/element corner style (rounded or square) */
			"corners" => static fn() => esc_html__('Corners','easy-form-builder'),
			"rounded" => static fn() => esc_html__('Rounded','easy-form-builder'),
			"square" => static fn() => esc_html__('Square','easy-form-builder'),
			"icon" => static fn() => esc_html__('Icon','easy-form-builder'),
			"icons" => $state && isset($ac->text->icon) ? $ac->text->icon : esc_html__('Icons','easy-form-builder'),
			"buttonColor" => static fn() => esc_html__('Button color','easy-form-builder'),
			"blue" => static fn() => esc_html__('Blue','easy-form-builder'),
			"green" => static fn() => esc_html__('Green','easy-form-builder'),
			"pink" => static fn() => esc_html__('Pink','easy-form-builder'),
			"yellow" => static fn() => esc_html__('Yellow','easy-form-builder'),
			"light" => static fn() => esc_html__('Light','easy-form-builder'),
			"Red" => static fn() => esc_html__('red','easy-form-builder'),
			"white" => static fn() => esc_html__('White','easy-form-builder'),
			"clr" => static fn() => esc_html__('Color','easy-form-builder'),
			/* translators: %s Checked Color = color of checked radio/checkbox elements, %s is replaced with field type name */
			"checkedClr" => static fn() => esc_html__('%s Checked Color','easy-form-builder'),
			/* translators: Range Thumb range slider button/thumb */
			"rangeThumb" => static fn() => esc_html__('Slider Button','easy-form-builder'),
			/* translators: Range Value  range slider value */
			"rangeValue" => static fn() => esc_html__('Value Text','easy-form-builder'),
			/* translators: Switch %s = dynamic switch label, %s is replaced with On/Off/Handle */
			"switchs" => static fn() => esc_html__('Switch %s','easy-form-builder'),
			/* translators: Handle = the toggle button/thumb of switch */
			"handle" => static fn() => esc_html__('Handle','easy-form-builder'),

			/* translators: %s Color = color of the field element, %s is replaced with field type name */
			"scolor" => static fn() => esc_html__('%s color','easy-form-builder'),

			"borderColor" => static fn() => esc_html__('Border Color','easy-form-builder'),
			"height" => static fn() => esc_html__('Height','easy-form-builder'),
			"name" => static fn() => esc_html__('Name','easy-form-builder'),
			"latitude" => static fn() => esc_html__('Latitude','easy-form-builder'),
			"longitude" => static fn() => esc_html__('Longitude','easy-form-builder'),
			/* translators: e.g. = for example (from Latin exempli gratia) */
			"exDot" => static fn() => esc_html__('e.g.','easy-form-builder'),
			"pleaseDoNotAddJsCode" => static fn() => esc_html__('(Avoid adding JavaScript or jQuery codes to HTML for security reasons.)','easy-form-builder'),
			"button1Value" => static fn() => esc_html__('Button 1 value','easy-form-builder'),
			"button2Value" => static fn() => esc_html__('Button 2 value','easy-form-builder'),
			"previous" => static fn() => esc_html__('Previous','easy-form-builder'),
			"next" => static fn() => esc_html__('Next','easy-form-builder'),
			"selectMonth" => static fn() => esc_html__('Select Month','easy-form-builder'),
			"selectYear" => static fn() => esc_html__('Select Year','easy-form-builder'),
			"selectDecade" => static fn() => esc_html__('Select Decade','easy-form-builder'),
			"noCodeAddedYet" => static fn() => esc_html__('The code has not yet been added. Click on','easy-form-builder'),
			"andAddingHtmlCode" => static fn() => esc_html__('and adding HTML code.','easy-form-builder'),

			/* translators: Essential Features = basic/core features of the plugin */
			"essentialFeatures" => static fn() => esc_html__('Essential Features','easy-form-builder'),
			/* translators: Getting started message */
			"perfectForGettingStarted" => static fn() => esc_html__('Perfect for getting started with simple forms.','easy-form-builder'),
			/* translators: Core form fields = basic input fields like text, email, etc */
			"coreFormFields" => static fn() => esc_html__('Core form fields','easy-form-builder'),
			/* translators: Plan card bullet: the number of form fields in the Free plan. */
			"planFreeFields20" => static fn() => esc_html__('20 form fields','easy-form-builder'),
			/* translators: Plan card bullet: downloading form entries as a CSV file. */
			"planCsvExport" => static fn() => esc_html__('CSV export of entries','easy-form-builder'),
			/* translators: Email notifications = automatic email alerts */
			"emailNotifications" => static fn() => esc_html__('Email notifications','easy-form-builder'),
			/* translators: Advanced form fields = complex input types like file upload, date picker */
			"advancedFormFields" => static fn() => esc_html__('Advanced form fields','easy-form-builder'),
			/* translators: Built-in advanced features = integrated advanced functionality */
			"builtInAdvancedFeatures" => static fn() => esc_html__('Built-in advanced features','easy-form-builder'),
			/* translators: Start with Free = button text for free plan */
			"startWithFree" => static fn() => esc_html__('Start with Free','easy-form-builder'),
			/* translators: Free Plus = plan name for enhanced free version */
			"freePlus" => static fn() => esc_html__('Free Plus','easy-form-builder'),
			/* translators: Pro Pending = label for pending professional plan */
			"proPending" => static fn() => esc_html__('Pro Pending','easy-form-builder'),
			/* translators: Recommended = label for suggested plan */
			"recommended" => static fn() => esc_html__('Recommended','easy-form-builder'),
			/* translators: Core & advanced form fields = both basic and complex input types */
			"coreAdvancedFormFields" => static fn() => esc_html__('Core & advanced form fields','easy-form-builder'),
			/* translators: Continue with Free Plus = button text */
			"continueWithFreePlus" => static fn() => esc_html__('Continue with Free Plus','easy-form-builder'),
			/* translators: Pro = professional/premium plan name */
			"pro" => static fn() => esc_html__('Pro','easy-form-builder'),
			/* translators: Advanced = plan features description */
			"advancedAdFree" => static fn() => esc_html__('Advanced','easy-form-builder'),
			/* translators: free = no-cost plan */
			"free" => static fn() => esc_html__('Free','easy-form-builder'),
			/* translators: Complete clean experience message */
			"completeCleanExperience" => static fn() => esc_html__('For professionals who want the complete, clean experience.','easy-form-builder'),
			/* translators: Everything in Free Plus = includes all features from lower plan */
			"everythingInFreePlus" => static fn() => esc_html__('Everything in Free Plus','easy-form-builder'),
			/* translators: No promotional messages = ad-free experience */
			"noCreditsPromo" => static fn() => esc_html__('No credits or promotional messages','easy-form-builder'),
			/* translators: Upgrade to Pro = button text for upgrading */
			"upgradeToPro" => static fn() => esc_html__('Upgrade to Pro','easy-form-builder'),
			/* translators: Information about plan changeability */
			"canChangeAnytime" => static fn() => esc_html__('You can change this at any time from the panel settings menu. No data is lost when you upgrade.','easy-form-builder'),
			/* translators: Maybe later = postpone action button */
			"maybeLater" => static fn() => esc_html__('Maybe later','easy-form-builder'),
			/* translators: Build professional forms message */
			"buildProfessionalForms" => static fn() => esc_html__('Build professional WordPress forms in minutes. Choose how you\'d like to get started.','easy-form-builder'),

			/* translators: Confirmation shown before replacing a Pro licence with Free Plus. */
			"downgradeProToFreePlusTitle" => static fn() => esc_html__('Switch to Free Plus?','easy-form-builder'),
			"downgradeProToFreePlusBody" => static fn() => esc_html__('Your Pro activation code will be removed from this site. Pro add-ons will be unavailable until you upgrade again. Your forms, entries and settings will not be deleted.','easy-form-builder'),
			"downgradeFreePlusToFreeTitle" => static fn() => esc_html__('Switch to Free?','easy-form-builder'),
			/* translators: Confirmation text for changing from Free Plus to Free. */
			"downgradeFreePlusToFreeAdvancedBody" => static fn() => esc_html__('Advanced features and advanced fields used in your forms will be disabled. Your forms, entries and settings will not be deleted, and will be available again if you upgrade.','easy-form-builder'),
			"downgradeProToFreeBody" => static fn() => esc_html__('Your Pro activation code will be removed from this site. Advanced features, Pro fields and add-ons will be unavailable until you upgrade again. Your forms, entries and settings will not be deleted.','easy-form-builder'),
			"keepPro" => static fn() => esc_html__('Keep Pro','easy-form-builder'),
			"keepFreePlus" => static fn() => esc_html__('Keep Free Plus','easy-form-builder'),
			"switchToFreePlus" => static fn() => esc_html__('Switch to Free Plus','easy-form-builder'),
			"switchToFree" => static fn() => esc_html__('Switch to Free','easy-form-builder'),
			/* translators: Title bar of the dialog that confirms moving to a lower plan. */
			"planChange" => static fn() => esc_html__('Plan change','easy-form-builder'),
			/* translators: Reassurance shown in the downgrade dialog, next to a database icon. */
			"downgradeDataKept" => static fn() => esc_html__('Your data stays untouched; only access to the features is limited.','easy-form-builder'),
			"planSelectionTryAgain" => static fn() => esc_html__('An error occurred. Please try again.','easy-form-builder'),
			"planSelectionFailed" => static fn() => esc_html__('Unable to change the plan. Please try again.','easy-form-builder'),

			/* translators: First-run setup screen. */
			"onboardingPlanSelected" => static fn() => esc_html__('Plan selected','easy-form-builder'),
			"onboardingEmailTitle" => static fn() => esc_html__('Set up form notifications','easy-form-builder'),
			/* translators: Description for the notification setup step. It explains that the email test confirms the selected address can receive form notifications. */
			"onboardingEmailDescription" => static fn() => esc_html__('Check whether your server can send emails, so you know you will receive form notifications.','easy-form-builder'),
			"onboardingAdminEmail" => static fn() => esc_html__('Form notification email','easy-form-builder'),
			"onboardingAdminEmailHint" => static fn() => esc_html__('This is saved in General Settings and can be changed later.','easy-form-builder'),
			"onboardingDefaults" => static fn() => esc_html__('Your default settings','easy-form-builder'),
			"onboardingNotifications" => static fn() => esc_html__('Notifications stay off until delivery is verified','easy-form-builder'),
			"onboardingSender" => static fn() => esc_html__('Sender','easy-form-builder'),
			"onboardingFormsReady" => static fn() => esc_html__('Your forms and submissions are ready to use','easy-form-builder'),
			"onboardingTestEmail" => static fn() => esc_html__('Save and test email delivery','easy-form-builder'),
			"onboardingTesting" => static fn() => esc_html__('Checking email delivery…','easy-form-builder'),
			"onboardingTestStarted" => static fn() => esc_html__('A test email was sent. Waiting for delivery confirmation…','easy-form-builder'),
			"onboardingTestPassed" => static fn() => esc_html__('Email delivery is ready. Form notifications can be sent.','easy-form-builder'),
			/* translators: Shown when the test message was sent but the delivery service has not confirmed receipt yet. */
			"onboardingTestPendingGuidance" => static fn() => esc_html__('Your test email was sent, but delivery is not confirmed yet. Check the inbox or spam folder for the address below; you can finish setup and try again later from General Settings.','easy-form-builder'),
			"onboardingTestFailed" => static fn() => esc_html__('We could not verify delivery. Your email address was saved; please check your mail configuration in General Settings.','easy-form-builder'),
			/* translators: Setup wizard, when the email check could not reach a verdict (service unreachable, answer lost, timed out). */
			"onboardingResultUnknown" => static fn() => esc_html__('The delivery result is not known yet. You can finish setup and check again later.','easy-form-builder'),
			/* translators: Setup wizard, when the address could not be stored so the email check never started. */
			"onboardingEmailSaveFailed" => static fn() => esc_html__('Your email address could not be saved, so the delivery check did not run. Try again, or finish setup and set it later in General Settings.','easy-form-builder'),
			/* translators: Shown when the test message arrived but its deliverability score is too low to rely on. %1$s: measured score, %2$s: minimum acceptable score. */
			"emailDeliveryLowScore" => static fn() => esc_html__('Your test email was delivered, but its deliverability score is only %1$s out of 100 (below %2$s). The emails your forms send will most likely be filtered as spam. Set up SMTP and run the check again.','easy-form-builder'),
			"onboardingFinish" => static fn() => esc_html__('Finish setup','easy-form-builder'),

			/* translators: Heading of the setup card once the email check has a result. */
			"onboardingResultTitle" => static fn() => esc_html__('Your email check','easy-form-builder'),
			/* translators: First-run setup, step chip for the email check step. */
			"onboardingStepEmailCheck" => static fn() => esc_html__('Email check','easy-form-builder'),
			/* translators: First-run setup, the question asked right after the plan is chosen; answered by the "Check now" and "Skip for now" buttons. */
			"onboardingAskTitle" => static fn() => esc_html__('Shall we check that your form emails arrive?','easy-form-builder'),
			/* translators: First-run setup, explanation under the question, for a site owner without technical background. */
			"onboardingAskBody" => static fn() => esc_html__('When someone fills in a form, your site emails you. Email is sent by your hosting company, so it sometimes goes missing or lands in spam. We can check this in about a minute and email you the full report.','easy-form-builder'),
			/* translators: Label of the email address field in the first-run setup. */
			"onboardingYourEmail" => static fn() => esc_html__('Your email','easy-form-builder'),
			/* translators: Hint under the email address field in the first-run setup. */
			"onboardingYourEmailHint" => static fn() => esc_html__('Notifications and the report go here.','easy-form-builder'),
			/* translators: Button that starts the email delivery check. Keep it short. */
			"onboardingCheckNow" => static fn() => esc_html__('Check now','easy-form-builder'),
			/* translators: Button that closes the first-run setup without running the email check. Keep it short. */
			"onboardingSkipForNow" => static fn() => esc_html__('Skip for now','easy-form-builder'),
			/* translators: Small print under the two buttons of the first-run email question. */
			"onboardingSkipNote" => static fn() => esc_html__('If you skip, form notifications stay off until you check or turn them on in Email Settings.','easy-form-builder'),
			/* translators: Short notice shown after the first-run email check was skipped. */
			"onboardingSkipped" => static fn() => esc_html__('Skipped. Notifications are off. Run the check any time from Email Settings.','easy-form-builder'),
			/* translators: Progress line while the test email is being sent. */
			"emailRunSending" => static fn() => esc_html__('Sending a test email…','easy-form-builder'),
			/* translators: Progress line while waiting for the test email to arrive. */
			"emailRunWaiting" => static fn() => esc_html__('Waiting for it to arrive, about a minute…','easy-form-builder'),
			/* translators: Quiet line under the progress bar of the email check: the result is only recorded while this page is open. */
			"emailRunStay" => static fn() => esc_html__('Please keep this page open; it takes about a minute.','easy-form-builder'),
			/* translators: One-sentence result of the email check: delivered with a good score. */
			"emailResultHealthy" => static fn() => esc_html__('Your emails arrive and look trustworthy. Notifications are on.','easy-form-builder'),
			/* translators: One-sentence result: delivered, but the score is so low that most inboxes file the email as spam (the dashboard shows a warning too). */
			"emailResultMostSpam" => static fn() => esc_html__('Your emails arrive, but most inboxes put them in spam. Notifications are on; the guide shows the fix you make at your hosting company.','easy-form-builder'),
			/* translators: One-sentence result: delivered, but the score is below the healthy line. */
			"emailResultSpamRisk" => static fn() => esc_html__('Your emails arrive, but some may land in spam. Notifications are on; the guide shows a fix you make at your hosting company.','easy-form-builder'),
			/* translators: One-sentence result: delivered, but the score is too low to rely on. */
			"emailResultLow" => static fn() => esc_html__('Your test email arrived, but it looks like spam to most inboxes. Notifications are off for now; the guide shows the fix.','easy-form-builder'),
			/* translators: One-sentence result: the test email never arrived. */
			"emailResultNotDelivered" => static fn() => esc_html__('Your test email did not arrive in time. Notifications are off; the guide shows how to fix this at your hosting company.','easy-form-builder'),
			/* translators: One-sentence result: WordPress could not send the test email at all. */
			"emailResultNotSent" => static fn() => esc_html__('Your site could not send the test email. Notifications are off; the guide shows how to connect an email sending service.','easy-form-builder'),
			/* translators: One-sentence result: the test email never arrived; form notifications stay on (a check never turns them off). */
			"emailResultNotDeliveredOn" => static fn() => esc_html__('Your test email did not arrive in time. Notifications stay on; the guide shows how to fix this at your hosting company.','easy-form-builder'),
			/* translators: One-sentence result: WordPress could not send the test email, so form emails cannot be sent either; notifications are left as they were. */
			"emailResultNotSentOn" => static fn() => esc_html__('Your site could not send the test email, so form emails cannot be sent either. The guide shows how to connect an email sending service.','easy-form-builder'),
			/* translators: One-sentence result: the check could not finish (service unreachable, answer lost, timed out). */
			"emailResultUnknown" => static fn() => esc_html__('We could not finish the check, so we do not know yet. Notifications are unchanged; try again now, or later from Email Settings.','easy-form-builder'),
			/* translators: One-sentence result: the testing service refused the check because the free daily limit was used up. */
			"emailResultLimit" => static fn() => esc_html__('The free daily check limit for this site was reached. Notifications are unchanged; run the check again tomorrow from Email Settings.','easy-form-builder'),
			/* translators: One-word label next to the delivery score: 70 and above. */
			"emailScoreGood" => static fn() => esc_html__('Good','easy-form-builder'),
			/* translators: One-word label next to the delivery score: 40 to 69. */
			"emailScoreFair" => static fn() => esc_html__('Fair','easy-form-builder'),
			/* translators: One-word label next to the delivery score: 20 to 39. */
			"emailScoreWeak" => static fn() => esc_html__('Weak','easy-form-builder'),
			/* translators: Label next to the delivery score: below 20, the email is treated as spam. */
			"emailScoreSpamRisk" => static fn() => esc_html__('Spam risk','easy-form-builder'),
			/* translators: Label shown instead of a score when the test email never arrived. */
			"emailScoreNotDelivered" => static fn() => esc_html__('Not delivered','easy-form-builder'),
			/* translators: Label shown instead of a score when WordPress could not send the test email. */
			"emailScoreNotSent" => static fn() => esc_html__('Not sent','easy-form-builder'),
			/* translators: Label shown instead of a score when the check could not finish. */
			"emailScoreNotFinished" => static fn() => esc_html__('Not finished','easy-form-builder'),
			/* translators: %s: email address. Shown under the result when the testing service has sent the full report. */
			"emailReportSent" => static fn() => esc_html__('We emailed the full report to %s.','easy-form-builder'),
			/* translators: %s: email address. Shown while the testing service is still preparing the full report. */
			"emailReportPending" => static fn() => esc_html__('Emailing the full report to %s…','easy-form-builder'),
			/* translators: %s: email address. Shown when the test email has not arrived yet and a report follows if it does. */
			"emailReportLater" => static fn() => esc_html__('If the message turns up later, the report goes to %s.','easy-form-builder'),
			/* translators: Button that opens the guide matching the result. Keep it short. */
			"emailSeeTheFix" => static fn() => esc_html__('See the fix','easy-form-builder'),
			/* translators: Small print under the "See the fix" button. */
			"emailSeeTheFixNote" => static fn() => esc_html__('Opens in a new tab; this window stays open.','easy-form-builder'),
			/* translators: Button that runs the email check again. */
			"emailTryAgain" => static fn() => esc_html__('Try again','easy-form-builder'),
			/* translators: button after an add-on install failed for the plan or activation code; opens the activation code setting */
			"addonChkCode" => static fn() => esc_html__('Check activation code','easy-form-builder'),
			/* translators: Link that expands the technical details of the email check. */
			"emailShowDetails" => static fn() => esc_html__('Show details','easy-form-builder'),
			/* translators: Email check result when the test email was sent but has not arrived yet; the check can be run again. */
			"emailResultPending" => static fn() => esc_html__('Your test email was sent but has not arrived yet. Notifications are unchanged; try again now, or later from Email Settings.','easy-form-builder'),
			/* translators: Email check result when the owner's address could not be saved, so no test email was sent. */
			"emailResultSaveFailed" => static fn() => esc_html__('Your email address could not be saved, so the check did not run. Check the address and try again.','easy-form-builder'),
			/* translators: Short notice after the first-run setup closes on a good email check result. */
			"onboardingFinished" => static fn() => esc_html__('Setup finished. Notifications are on.','easy-form-builder'),
			/* translators: Button that closes the first-run setup after a result that still needs work. */
			"onboardingCloseForNow" => static fn() => esc_html__('Close for now','easy-form-builder'),
			/* translators: Button that closes the email check window in the form builder after a good result. */
			"emailCheckDone" => static fn() => esc_html__('Done','easy-form-builder'),
			/* translators: Title of the form builder's question about email delivery. */
			"emailPromptTitle" => static fn() => esc_html__('Can your site send email?','easy-form-builder'),
			/* translators: Form builder, shown when a form gets an email field and delivery was never checked. */
			"emailPromptBody" => static fn() => esc_html__('You will want an email when someone fills in this form. We have not checked yet that emails from your site arrive.','easy-form-builder'),
			/* translators: Form builder, same situation, when the background check already failed. */
			"emailPromptBodyMonitorFailed" => static fn() => esc_html__('We noticed that emails from your site may not be arriving. Let us check before you rely on notifications.','easy-form-builder'),
			/* translators: %s: date of the last check. Form builder, when the owner's last email check failed. */
			"emailPromptBodyFailed" => static fn() => esc_html__('Your last check on %s found that emails from this site do not reach the inbox. Fix it at your hosting company, then check again.','easy-form-builder'),
			/* translators: Form builder, when the owner's last email check failed and its date is not known. */
			"emailPromptBodyFailedNoDate" => static fn() => esc_html__('Your last check found that emails from this site do not reach the inbox. Fix it at your hosting company, then check again.','easy-form-builder'),
			/* translators: Form builder, same situation, shown to a user who may build forms but not change the site's email settings. */
			"emailPromptBodyFailedPlain" => static fn() => esc_html__('The last email check found that emails from this site do not reach the inbox.','easy-form-builder'),
			/* translators: %s: date the check started. Form builder, when an email check started but never reported back. */
			"emailPromptBodyPending" => static fn() => esc_html__('A check started on %s did not finish. Look for the emailed report in your inbox, or run it again.','easy-form-builder'),
			/* translators: Form builder, when an email check started but never reported back and its date is not known. */
			"emailPromptBodyPendingNoDate" => static fn() => esc_html__('A check was started but did not finish. Look for the emailed report in your inbox, or run it again.','easy-form-builder'),
			/* translators: Button that runs the email check from the form builder. Keep it short. */
			"emailPromptCheck" => static fn() => esc_html__('Check for me','easy-form-builder'),
			/* translators: Small print under the "Check for me" button. */
			"emailPromptCheckNote" => static fn() => esc_html__('Takes about a minute','easy-form-builder'),
			/* translators: Button for a site owner who already knows the host can send email. Keep it short. */
			"emailPromptConfirm" => static fn() => esc_html__('Yes, turn notifications on','easy-form-builder'),
			/* translators: Small print under the "Yes, turn notifications on" button. */
			"emailPromptConfirmNote" => static fn() => esc_html__('Use this if you already know your site sends email','easy-form-builder'),
			/* translators: Link that closes the form builder's email question. */
			"emailPromptNotNow" => static fn() => esc_html__('Not now','easy-form-builder'),
			/* translators: Button that runs the email check again after a failed one. */
			"emailPromptCheckAgain" => static fn() => esc_html__('Check again','easy-form-builder'),
			/* translators: Small print after a failed check; followed by a link to Email Settings. */
			"emailPromptFixedNote" => static fn() => esc_html__('Already fixed it or know it works? Turn notifications on in Email Settings.','easy-form-builder'),
			/* translators: Form builder, shown under the question to a user who may build forms but not change the site's email settings. */
			"emailPromptAskAdmin" => static fn() => esc_html__('Only a site administrator can check email delivery or turn notifications on. Ask them before you rely on this form.','easy-form-builder'),
			/* translators: Notice after the owner turned notifications on without a check. */
			"emailConfirmedToast" => static fn() => esc_html__('Notifications are on. You can run the check any time from Email Settings.','easy-form-builder'),
			/* translators: Notice after the owner turned notifications on although the background check had failed. */
			"emailConfirmedMonitorToast" => static fn() => esc_html__('Notifications are on. An earlier automatic check found that emails from this site may not reach the inbox; if none arrive, run the check from Email Settings.','easy-form-builder'),

			/* translators: Selected = indicates something has been chosen */
			"selected" => static fn() => esc_html__('selected','easy-form-builder'),
			/* translators: Setup reminder message */
			"setupReminder" => static fn() => esc_html__('You can access setup from plugin settings anytime.','easy-form-builder'),


			"howToAddGoogleMap" => static fn() => esc_html__('How to Add Location Picker(maps) to Easy form Builder WordPress Plugin','easy-form-builder'),
			"deletemarkers" => static fn() => esc_html__('Delete markers','easy-form-builder'),
			"updateUrbrowser" => static fn() => esc_html__('update your browser','easy-form-builder'),
			"stars" => static fn() => esc_html__('Stars','easy-form-builder'),
			"nothingSelected" => static fn() => esc_html__('Nothing selected','easy-form-builder'),
			"duplicate" => static fn() => esc_html__('Duplicate','easy-form-builder'),
			"availableProVersion" => static fn() => esc_html__('Available in the Pro version','easy-form-builder'),
			"mobilePreview" => static fn() => esc_html__('Mobile Preview','easy-form-builder'),
			"thanksFillingOutform" => static fn() => esc_html__('Thanks for filling out the form.','easy-form-builder'),
			"finish" => static fn() => esc_html__('Finish','easy-form-builder'),
			"dragAndDropA" => static fn() => esc_html__('Drag & Drop the','easy-form-builder'),
			"browseFile" => static fn() => esc_html__('Browse the file','easy-form-builder'),
			"removeTheFile" => static fn() => esc_html__('Remove the file','easy-form-builder'),
			"enterAPIKey" => static fn() => esc_html__('Enter API KEY','easy-form-builder'),
			"formSetting" => static fn() => esc_html__('Form Settings','easy-form-builder'),
			"select" => static fn() => esc_html__('Select','easy-form-builder'),
			"up" => static fn() => esc_html__('Up','easy-form-builder'),
			"sending" => static fn() => esc_html__('Sending','easy-form-builder'),
			"enterYourMessage" => static fn() => esc_html__('Please enter your message','easy-form-builder'),
			"add" => static fn() => esc_html__('Add','easy-form-builder'),
			"code" => static fn() => esc_html__('Code','easy-form-builder'),
			"star" => static fn() => esc_html__('Star','easy-form-builder'),
			"form" => static fn() => esc_html__('Form','easy-form-builder'),
			"black" => static fn() => esc_html__('Black','easy-form-builder'),
			"pleaseReporProblem" => static fn() => esc_html__('Please kindly report the following issue to the Easy Form Builder team.','easy-form-builder'),
			"reportProblem" => static fn() => esc_html__('Report problem','easy-form-builder'),
			"ddate" => static fn() => esc_html__('Date','easy-form-builder'),
			"serverEmailAble" => static fn() => esc_html__('Your server is capable of sending emails','easy-form-builder'),
			/* translators: SMTP = Simple Mail Transfer Protocol - email sending method */
			"sMTPNotWork" => static fn() => esc_html__('SMTP Error: The host is unable to send an email. Please contact the host support team for assistance.','easy-form-builder'),

			"aPIkeyGoogleMapsFeild" => static fn() => esc_html__('There was an error loading Maps.','easy-form-builder'),
			"fileIsNotRight" => static fn() => esc_html__('The uploaded file is not in the correct file format.','easy-form-builder'),
			"thisElemantNotAvailable" => static fn() => esc_html__('The selected field is not available in this type of form.','easy-form-builder'),
			"clickHereGetActivateCode" => static fn() => esc_html__('Get your activation code now and unlock exclusive features ! Click here.','easy-form-builder'),
			/* translators: Confirmation Code is a unique identifier and after filling the form, users receive this code to track their submission */
			"trackingCode" => static fn() => esc_html__('Confirmation Code','easy-form-builder'),
			"text" => static fn() => esc_html__('Text','easy-form-builder'),
			"multiselect" => static fn() => esc_html__('Multiple Select','easy-form-builder'),
			"newForm" => static fn() => esc_html__('New Form','easy-form-builder'),
			"registerForm" => static fn() => esc_html__('Register Form','easy-form-builder'),
			"loginForm" => static fn() => esc_html__('Login Form','easy-form-builder'),
			"subscriptionForm" => static fn() => esc_html__('Subscription Form','easy-form-builder'),
			"supportForm" => static fn() => esc_html__('Support Form','easy-form-builder'),
			"createBlankMultistepsForm" => static fn() => esc_html__('Start a form from scratch with one or multiple steps.','easy-form-builder'),
			"createContactusForm" => static fn() => esc_html__('Create a Contact us form.','easy-form-builder'),
			"createRegistrationForm" => static fn() => esc_html__('Create a user registration form for your WordPress site.','easy-form-builder'),
			"createLoginForm" => static fn() => esc_html__('Create a login form for your WordPress site','easy-form-builder'),
			"createnewsletterForm" => static fn() => esc_html__('Create a newsletter subscription form','easy-form-builder'),
			"createSupportForm" => static fn() => esc_html__('Create a support contact form.','easy-form-builder'),
			"quoteFormT" => static fn() => esc_html__('Request a Quote','easy-form-builder'),
			"quoteFormD" => static fn() => esc_html__('Collect project details and budget info from clients.','easy-form-builder'),
			"customOrderFormT" => static fn() => esc_html__('Custom Order Form','easy-form-builder'),
			"customOrderFormD" => static fn() => esc_html__('Accept custom orders with product selection and payment.','easy-form-builder'),
			"jobApplicationFormT" => static fn() => esc_html__('Job Application','easy-form-builder'),
			"jobApplicationFormD" => static fn() => esc_html__('Collect resumes and applicant information.','easy-form-builder'),
			"rentCarFormT" => static fn() => esc_html__('Rent a Car','easy-form-builder'),
			"rentCarFormD" => static fn() => esc_html__('Car rental booking form with vehicle and date selection.','easy-form-builder'),
			"salonConsultationFormT" => static fn() => esc_html__('Salon Consultation','easy-form-builder'),
			"salonConsultationFormD" => static fn() => esc_html__('Book salon consultations with service preferences.','easy-form-builder'),
			"graphicDesignOrderFormT" => static fn() => esc_html__('Graphic Design Order','easy-form-builder'),
			"graphicDesignOrderFormD" => static fn() => esc_html__('Collect graphic design project requirements.','easy-form-builder'),
			"sampleCvFormT" => static fn() => esc_html__('CV Application','easy-form-builder'),
			"sampleCvFormD" => static fn() => esc_html__('Collect CV and resume details from applicants.','easy-form-builder'),
			"videographyBriefFormT" => static fn() => esc_html__('Videography Brief','easy-form-builder'),
			"videographyBriefFormD" => static fn() => esc_html__('Gather creative brief details for video projects.','easy-form-builder'),
			"partyInviteFormT" => static fn() => esc_html__('Party Invitation','easy-form-builder'),
			"partyInviteFormD" => static fn() => esc_html__('Create party invitation RSVP forms.','easy-form-builder'),
			"eventRegistrationFormT" => static fn() => esc_html__('Event Registration','easy-form-builder'),
			"eventRegistrationFormD" => static fn() => esc_html__('Register attendees for events with custom fields.','easy-form-builder'),
			"storeSurveyFormT" => static fn() => esc_html__('Store Experience Survey','easy-form-builder'),
			"storeSurveyFormD" => static fn() => esc_html__('Collect customer feedback about in-store experience.','easy-form-builder'),
			"voterSurveyFormT" => static fn() => esc_html__('Voter Behavior Survey','easy-form-builder'),
			"voterSurveyFormD" => static fn() => esc_html__('Survey template for voter behavior research.','easy-form-builder'),
			"signupFormT" => static fn() => esc_html__('Signup Form','easy-form-builder'),
			"signupFormD" => static fn() => esc_html__('Multi-step signup form with payment integration.','easy-form-builder'),
			"sportsLeagueFormT" => static fn() => esc_html__('Sports League Signup','easy-form-builder'),
			"sportsLeagueFormD" => static fn() => esc_html__('Register players for recreational sports leagues.','easy-form-builder'),
			"summerReadingFormT" => static fn() => esc_html__('Summer Reading Program','easy-form-builder'),
			"summerReadingFormD" => static fn() => esc_html__('Sign up participants for summer reading programs.','easy-form-builder'),
			"childrenLibraryCardFormT" => static fn() => esc_html__('Children Library Card','easy-form-builder'),
			"childrenLibraryCardFormD" => static fn() => esc_html__('Application form for children’s library cards.','easy-form-builder'),
			"employeeSuggestionFormT" => static fn() => esc_html__('Employee Suggestion','easy-form-builder'),
			"employeeSuggestionFormD" => static fn() => esc_html__('Collect employee suggestions and feedback.','easy-form-builder'),
			"bookClubFormT" => static fn() => esc_html__('Book Club Suggestion','easy-form-builder'),
			"bookClubFormD" => static fn() => esc_html__('Collect book suggestions from club members.','easy-form-builder'),
			"reservation" => static fn() => esc_html__('Reservation','easy-form-builder'),
			"createsurveyForm" => static fn() => esc_html__('Create survey, poll, or questionnaire forms.','easy-form-builder'),
			"firstName" => static fn() => esc_html__('First name','easy-form-builder'),
			"lastName" => static fn() => esc_html__('Last name','easy-form-builder'),
			"message" => static fn() => esc_html__('Message','easy-form-builder'),
			"subject" => static fn() => esc_html__('Subject','easy-form-builder'),
			"phone" => static fn() => esc_html__('Phone','easy-form-builder'),
			"register" => static fn() => esc_html__('Register','easy-form-builder'),
			"username" => static fn() => esc_html__('Username','easy-form-builder'),
			/* translators: Beside = next to/alongside (label position) */
			"beside" => static fn() => esc_html__('Beside','easy-form-builder'),
			/* translators: F16 phase 2: builder, label position option: the label is shown inside the text box and moves up while typing (a "floating label") */
			"labelFloat" => static fn() => esc_html__('Inside the box','easy-form-builder'),
			/* translators: F16 phase 2: tooltip of the "Inside the box" label position */
			"labelFloatHelp" => static fn() => esc_html__('The label sits inside the box and moves up when the visitor types.','easy-form-builder'),
			"invalidEmail" => static fn() => esc_html__('Invalid Email address','easy-form-builder'),
			"clearUnnecessaryFiles" => static fn() => esc_html__('Delete unnecessary files','easy-form-builder'),
			"youCanRemoveUnnecessaryFileUploaded" => static fn() => esc_html__('Remove leftover files from incomplete form submissions. These are uploads that were never finalized.','easy-form-builder'),
			"whenEasyFormBuilderRecivesNewMessage" => static fn() => esc_html__('When a new message is received through an Easy Form Builder form, an alert email is sent to the site administrator.','easy-form-builder'),
			/* translators: reCAPTCHA v2 = Google's version 2 anti-spam verification system */
			"reCAPTCHAv2" => static fn() => esc_html__('reCAPTCHA v2','easy-form-builder'),
			"shieldSilentCaptcha" => static fn() => esc_html__('silentCAPTCHA Spam Protection','easy-form-builder'),
			"shieldSilentCaptchaDesc" => static fn() => esc_html__("Enable silentCAPTCHA (Shield Security) to protect against spam and bots.",'easy-form-builder'),
			"shieldNotDetected" => static fn() => esc_html__('Shield Security is not detected, but it can be installed to enhance security.','easy-form-builder'),
			"clickHereWatchVideoTutorial" => static fn() => esc_html__('Click here to watch a video tutorial.','easy-form-builder'),
			"siteKey" => static fn() => esc_html__('Site Key','easy-form-builder'),
			"SecreTKey" => static fn() => esc_html__('Secret Key','easy-form-builder'),
			"clearFiles" => static fn() => esc_html__('Clear Files','easy-form-builder'),
			"enterActivateCode" => static fn() => esc_html__('Enter your activation code','easy-form-builder'),
			"error" => static fn() => esc_html__('Error','easy-form-builder'),
			/* translators: Generic error message shown when the form preview could not be generated */
			"errorMsg" => static fn() => esc_html__('Something went wrong. Please try again.','easy-form-builder'),
			/* translators: Label of the auto-added "Other" choice on a radio field with "Add Other option" enabled */
			"otherTxt" => static fn() => esc_html__('Other','easy-form-builder'),
			"somethingWentWrongTryAgain" => static fn() => esc_html__('Something unexpected happened. Please try again by refreshing the page.','easy-form-builder'),
			"enterThePhone" => static fn() => esc_html__('Please enter a valid phone number.','easy-form-builder'),
			"pleaseMakeSureAllFields" => static fn() => esc_html__('Please ensure that all fields are filled correctly.','easy-form-builder'),
			"enterTheEmail" => static fn() => esc_html__('Please enter an email address.','easy-form-builder'),
			/* translators: NN is the maximum file size in megabytes */
			"fileSizeIsTooLarge" => static fn() => esc_html__('The file size exceeds the maximum allowed limit of NN MB','easy-form-builder'),
			"documents" => static fn() => esc_html__('Documents','easy-form-builder'),
			"document" => static fn() => esc_html__('Document','easy-form-builder'),
			"image" => static fn() => esc_html__('Image','easy-form-builder'),
			"media" => static fn() => esc_html__('Media','easy-form-builder'),
			"zip" => static fn() => esc_html__('Zip','easy-form-builder'),
			"alert" => static fn() => esc_html__('Alert!','easy-form-builder'),
			"pleaseWatchTutorial" => static fn() => esc_html__('We recommend watching this tutorial for assistance.','easy-form-builder'),
			"formIsNotShown" => static fn() => esc_html__('The form is not shown because Google reCAPTCHA has not been added to the Easy Form Builder plugin settings.','easy-form-builder'),
			"errorVerifyingRecaptcha" => static fn() => esc_html__('Please try again, Captcha Verification Failed.','easy-form-builder'),
			"enterThePassword" => static fn() => esc_html__('Password must be at least 8 characters long and include a number and an uppercase letter.','easy-form-builder'),
			"PleaseFillForm" => static fn() => esc_html__('Please complete the form.','easy-form-builder'),
			"selectOption" => static fn() => esc_html__('Choose options','easy-form-builder'),
			"selected" => static fn() => esc_html__('Selected','easy-form-builder'),
			"selectedAllOption" => static fn() => esc_html__('Select All','easy-form-builder'),
			"sentSuccessfully" => static fn() => esc_html__('Sent successfully','easy-form-builder'),
			/* translators: Sync = Synchronize - to update and match data */
			"sync" => static fn() => esc_html__('Sync','easy-form-builder'),
			"enterTheValueThisField" => static fn() => esc_html__('This field is required.','easy-form-builder'),
			/* translators: %s will be replaced with field type like "Required", "Validation", etc. Example: "Custom Required Message" */
			"customMessage" => static fn() => esc_html__('Custom %s Message','easy-form-builder'),
			/* translators: Hint text for custom message field. %s will be replaced with type like "message", "value", etc. */
			"customMessageHint" => static fn() => esc_html__('Leave empty to use default %s','easy-form-builder'),
			"thankYou" => static fn() => esc_html__('Thank you','easy-form-builder'),
			"YouSubscribed" => static fn() => esc_html__('You are subscribed','easy-form-builder'),
			"passwordRecovery" => static fn() => esc_html__('Password recovery','easy-form-builder'),
			"info" => static fn() => esc_html__('information','easy-form-builder'),
			"waitingLoadingRecaptcha" => static fn() => esc_html__('Wait for loading reCaptcha','easy-form-builder'),
			"on" => static fn() => esc_html__('On','easy-form-builder'),
			"off" => static fn() => esc_html__('Off','easy-form-builder'),
			"settingsNfound" => static fn() => esc_html__('Settings not found','easy-form-builder'),
			"red" => static fn() => esc_html__('Red','easy-form-builder'),
			"reCAPTCHASetError" => static fn() => esc_html__('Please navigate to the Easy Form Builder Panel, then go to Settings and click on Google Keys to configure the keys for Google reCAPTCHA.','easy-form-builder'),
			"videoOrAudio" => static fn() => esc_html__('(Video or Audio)','easy-form-builder'),
			"localization" => static fn() => esc_html__('Localization','easy-form-builder'),
			/* translators: %1$s and %2$s are opening and closing HTML link tags for the WordPress.org translation portal */
			"translateContrib" => static fn() => esc_html__('Help us speak your language! Translate Easy Form Builder on the %1$sWordPress.org translation portal%2$s and make it accessible to your community.','easy-form-builder'),
			/* translators: %1$s and %2$s are opening and closing HTML link tags for the WordPress.org translation portal, %3$s is the discount percentage */
			"translateDiscount" => static fn() => esc_html__('If your language translation is not available yet, translate it and get a %3$s lifetime discount! Contribute via the %1$sWordPress.org translation portal%2$s.','easy-form-builder'),
			"discountOff" => static fn() => esc_html__('OFF','easy-form-builder'),
			"translateLocal" => static fn() => esc_html__('You can translate Easy Form Builder into your preferred language by translating the following sentences. WARNING: If your WordPress site is multilingual, do not change the values below.','easy-form-builder'),
			/* translators: Settings › Localization: a note above the list of phrases */
			"l10nSaved" => static fn() => esc_html__('Only the phrases you change are saved. The others follow the plugin\'s updates and your site\'s language.','easy-form-builder'),
			/* translators: Settings › Localization: the search box of the list of phrases (placeholder and name) */
			"l10nSearch" => static fn() => esc_html__('Search phrases','easy-form-builder'),
			/* translators: Settings › Localization: %1$s is how many phrases the search shows, %2$s how many there are */
			"l10nShown" => static fn() => esc_html__('%1$s of %2$s phrases','easy-form-builder'),
			/* translators: Settings › Localization: %s is how many phrases the site changed */
			"l10nChangedN" => static fn() => esc_html__('Changed: %s','easy-form-builder'),
			/* translators: Settings › Localization: a check box that lists only the phrases the site changed */
			"l10nChangedOnly" => static fn() => esc_html__('Show changed only','easy-form-builder'),
			/* translators: Settings › Localization: a mark on a phrase whose text differs from the plugin's default */
			"l10nChanged" => static fn() => esc_html__('Changed','easy-form-builder'),
			/* translators: Settings › Localization: under a changed phrase; %s is the plugin's own text of it */
			"l10nDefault" => static fn() => esc_html__('Default: %s','easy-form-builder'),
			/* translators: Settings › Localization: a button that puts one phrase back to the plugin's default */
			"l10nReset" => static fn() => esc_html__('Reset this phrase','easy-form-builder'),
			/* translators: Settings › Localization: a button that puts every phrase back to the plugin's default */
			"l10nResetAll" => static fn() => esc_html__('Reset all','easy-form-builder'),
			/* translators: Settings › Localization: shown after Reset all */
			"l10nResetDone" => static fn() => esc_html__('All phrases are back to their defaults. Select Save to keep this.','easy-form-builder'),
			/* translators: Settings › Localization: a link, shown after an update moved the saved phrases, that puts back the phrases as they were saved before that update */
			"l10nRestore" => static fn() => esc_html__('Restore the phrases saved before the update','easy-form-builder'),
			/* translators: Settings › Localization: the question before "Restore the phrases saved before the update" */
			"l10nRestoreQ" => static fn() => esc_html__('Put back every phrase as it was saved before the update? Phrases you changed since then are replaced. The page reloads.','easy-form-builder'),
			/* translators: Settings › Localization: shown after "Restore the phrases saved before the update" worked, just before the page reloads */
			"l10nRestoreDone" => static fn() => esc_html__('The phrases saved before the update are back.','easy-form-builder'),
			/* translators: Settings › Localization: "Restore the phrases saved before the update" did not work (for example the connection was lost) */
			"l10nRestoreFail" => static fn() => esc_html__('The phrases could not be restored. Please try again.','easy-form-builder'),
			/* translators: Settings › Localization: the search found nothing */
			"l10nNoMatch" => static fn() => esc_html__('No phrase matches your search.','easy-form-builder'),
			"enterValidURL" => static fn() => esc_html__('Please enter a valid URL. Protocol is required (http://, https://)','easy-form-builder'),
			"emailOrUsername" => static fn() => esc_html__('Email or Username','easy-form-builder'),
			"contactusForm" => static fn() => esc_html__('Contact Us Form','easy-form-builder'),
			"clear" => static fn() => esc_html__('Clear','easy-form-builder'),
			"entrTrkngNo" => static fn() => esc_html__('Enter the Confirmation Code','easy-form-builder'),
			"search" => static fn() => esc_html__('Search','easy-form-builder'),
			"enterThePhones" => static fn() => esc_html__('Enter The Phone No','easy-form-builder'),
			"conturyList" => static fn() => esc_html__('Countries Drop-down','easy-form-builder'),
			/* translators: Prov = Province - administrative region/state */
			"stateProvince" => static fn() => esc_html__('State/Prov Drop-down','easy-form-builder'),
			"thankYouMessage" => static fn() => esc_html__('Thank you message','easy-form-builder'),
			"newMessage" => static fn() => esc_html__('New message!', 'easy-form-builder'),
			"newMessageReceived" => static fn() => esc_html__('A New Message has been Received.', 'easy-form-builder'),
			"createdBy" => static fn() => esc_html__('Created by','easy-form-builder'),
			"hiUser" => static fn() => esc_html__('Hi dear user', 'easy-form-builder'),
			"sentBy" => static fn() => esc_html__("Sent by:",'easy-form-builder'),
			"youRecivedNewMessage" => static fn() => esc_html__('You have a new message.', 'easy-form-builder'),
			"formNExist" => static fn() => esc_html__('Form does not exist !!','easy-form-builder'),
			/* translators: E403 = Error code 403 - security/permission error */
			"error403" => static fn() => esc_html__('Your security session has expired or is invalid. Please refresh the page. E403','easy-form-builder'),
			/* translators: E400 = Error code 400 - bad request error */
			"error400" => static fn() => esc_html__('Your security session has expired or is invalid. Please refresh the page. E400','easy-form-builder'),
			"formPrivateM" => static fn() => esc_html__('This is a private form. Please log in to access it.','easy-form-builder'),
			/* translators: site key and secret key = Google reCAPTCHA keys */
			"errorSiteKeyM" => static fn() => esc_html__('Please check the site key and secret key on Easy Form Builder panel > Settings > Google Keys to resolve the error.','easy-form-builder'),
			"errorCaptcha" => static fn() => esc_html__('There seems to be a problem with the Captcha. Please try again.','easy-form-builder'),
			"createAcountDoneM" => static fn() => esc_html__('Your account has been successfully created! You will receive an email containing your information','easy-form-builder'),
			"incorrectUP" => static fn() => esc_html__('This username or password combination is incorrect.','easy-form-builder'),
			"newPassM" => static fn() => esc_html__('If your email is valid, a new password will send to your email.','easy-form-builder'),
			"surveyComplatedM" => static fn() => esc_html__('The survey has been successfully completed.','easy-form-builder'),
			/* translators: Survey Results Display = option to configure how survey results are shown to users after submission */
			"surveyResultsDisplay" => static fn() => esc_html__('Survey Results Display','easy-form-builder'),
			/* translators: Do not show results = option to hide survey results from users */
			"surveyNoChart" => static fn() => esc_html__('Do not show results','easy-form-builder'),
			/* translators: Show results with bar chart = option to display survey results as a bar chart */
			"surveyBarChart" => static fn() => esc_html__('Show results with bar chart','easy-form-builder'),
			/* translators: Show results with pie chart = option to display survey results as a pie chart */
			"surveyPieChart" => static fn() => esc_html__('Show results with pie chart','easy-form-builder'),
			/* translators: Help text explaining survey chart feature */
			"surveyChartHelp" => static fn() => esc_html__('After submission, visitors can see aggregate survey results','easy-form-builder'),
			/* translators: Show this field in public survey results = field-level option to include field in public survey results */
			"showInPublicResults" => static fn() => esc_html__('Show this field in public survey results','easy-form-builder'),
			/* translators: Survey Results = title for survey results section */
			"surveyResults" => static fn() => esc_html__('Survey Results','easy-form-builder'),
			/* translators: Responses = number of survey responses */
			"responses" => static fn() => esc_html__('Responses','easy-form-builder'),
			/* translators: E405 = Error code 405 - security error */
			"error405" => static fn() => esc_html__('We are sorry, but there seems to be a security error (405) with your request.','easy-form-builder'),
			"errorSettingNFound" => static fn() => esc_html__('Error, Setting not Found','easy-form-builder'),
			/* translators: errorMRobot = Error message for robot verification failure */
			"errorMRobot" => static fn() => esc_html__('Sorry, there seems to be an error. Please verify that you are human and try again.','easy-form-builder'),
			/* translators: errorMEmail = Error message for validation field input */
			"enterVValue" => static fn() => esc_html__('Please enter valid values','easy-form-builder'),
			/* translators: Confirmation Code is a unique identifier and after filling the form, users receive this code to track their submission. this message is shown when the confirmation code is not found in the search box */
			"cCodeNFound" => static fn() => esc_html__('Invalid Confirmation Code.','easy-form-builder'),
			"errorFilePer" => static fn() => esc_html__('There seems to be an error with the file permissions.','easy-form-builder'),
			"errorSomthingWrong" => static fn() => esc_html__('Oops! Something went wrong. Please try refreshing the page and try again.','easy-form-builder'),
			"nAllowedUseHtml" => static fn() => esc_html__('HTML tags are not allowed.','easy-form-builder'),
			"messageSent" => static fn() => esc_html__('Your message has been sent.','easy-form-builder'),
			"WeRecivedUrM" => static fn() => esc_html__('We have received your message.','easy-form-builder'),
			"thankFillForm" => static fn() => esc_html__('The form has been submitted successfully','easy-form-builder'),
			"thankRegistering" => static fn() => esc_html__('Your registration is successful.','easy-form-builder'),
			"welcome" => static fn() => esc_html__('Welcome','easy-form-builder'),
			"thankSubscribing" => static fn() => esc_html__('You have successfully subscribed. Thank you!','easy-form-builder'),
			"thankDonePoll" => static fn() => esc_html__('Thank You for taking the time to complete this survey.','easy-form-builder'),
			"goToEFBAddEmailM" => static fn() => esc_html__('Please go to Panel > Settings > Email Settings, click "Check Email Server", then click "Save".','easy-form-builder'),
			"errorCheckInputs" => static fn() => esc_html__('Uh oh, looks like there is a problem with the form. Please make sure all of the input is correct.','easy-form-builder'),
			"formNcreated" => static fn() => esc_html__('The form was not created','easy-form-builder'),
			"NAllowedscriptTag" => static fn() => esc_html__('Scripts tags are not allowed.','easy-form-builder'),
			/* translators: this sentence refers to the Bootstrap Template option in the plugin settings */
			"bootStrapTemp" => static fn() => esc_html__('Bootstrap Template','easy-form-builder'),
			"iUsebootTempW" => static fn() => esc_html__('Warning: If your theme uses Bootstrap, make sure the option below is enabled.','easy-form-builder'),
			"iUsebootTemp" => static fn() => esc_html__('My theme is based on Bootstrap','easy-form-builder'),
			"invalidRequire" => static fn() => esc_html__('Uh oh, it looks like there is a problem with your request. Please review everything and try again.','easy-form-builder'),
			"updated" => static fn() => esc_html__('updated','easy-form-builder'),
			"PEnterMessage" => static fn() => esc_html__('Please type in your message','easy-form-builder'),
			"fileDeleted" => static fn() => esc_html__('The files have been deleted.','easy-form-builder'),
			"activationNcorrect" => static fn() => esc_html__('The activation code you entered is incorrect. Please double-check and try again.','easy-form-builder'),
			"MMessageNSendEr" => static fn() => esc_html__('We are sorry, but the message was not sent due to a settings error. Please contact the admin for assistance.','easy-form-builder'),
			/* translators: OR = logical operator meaning one option or the other */
			"or" => static fn() => esc_html__('OR','easy-form-builder'),
			"emailTemplate" => static fn() => esc_html__('Email Template','easy-form-builder'),
			"reset" => static fn() => esc_html__('reset','easy-form-builder'),
			/* translators: Message explaining email notification is a free feature - shown on form cards on the creation pages */
			"freefeatureNotiEmail" => static fn() => esc_html__('Email notifications are available in all versions, including Free, Free Plus, and Pro.','easy-form-builder'),
			"notFound" => static fn() => esc_html__('Not Found','easy-form-builder'),
			"editor" => static fn() => esc_html__('Editor','easy-form-builder'),
			"addSCEmailM" => static fn() => esc_html__('Please add the shortcode_message shortcode to the email template.','easy-form-builder'),
			"ChrlimitEmail" => static fn() => esc_html__('Your Email Template cannot exceed 10,000 characters.','easy-form-builder'),
			"pleaseEnterVaildEtemp" => static fn() => esc_html__('Please use HTML tags to create your email template.','easy-form-builder'),
			"shortcodeTitleInfo" => static fn() => esc_html__('Add this shortcode inside a tag to display the title of the email.','easy-form-builder'),
			"shortcodeMessageInfo" => static fn() => esc_html__('Add this shortcode inside an HTML tag to display the message content of an email.','easy-form-builder'),
			"shortcodeWebsiteNameInfo" => static fn() => esc_html__('To display the website name, add this shortcode inside an HTML tag.','easy-form-builder'),
			"shortcodeWebsiteUrlInfo" => static fn() => esc_html__('Add this shortcode within an HTML tag to display the Website URL.','easy-form-builder'),
			"shortcodeAdminEmailInfo" => static fn() => esc_html__('You can display the Admin Email address of your WordPress site by adding this shortcode within an HTML tag.','easy-form-builder'),
			"templates" => static fn() => esc_html__('Templates','easy-form-builder'),
			"maxSelect" => static fn() => esc_html__('Max selection','easy-form-builder'),
			"minSelect" => static fn() => esc_html__('Min selection','easy-form-builder'),
			"dNotShowBg" => static fn() => esc_html__('Do not show the background.','easy-form-builder'),
			"contactusTemplate" => static fn() => esc_html__('Contact us Template','easy-form-builder'),
			"curved" => static fn() => esc_html__('Curved','easy-form-builder'),
			"multiStep" => static fn() => esc_html__('Multi-Step','easy-form-builder'),
			"noCoding" => static fn() => esc_html__('No Coding','easy-form-builder'),
			"dragAndDropBadge" => static fn() => esc_html__('Drag & Drop','easy-form-builder'),
			"customerFeedback" => static fn() => esc_html__('Customer Feedback','easy-form-builder'),
			"supportTicketF" => static fn() => esc_html__('Support Ticket Form','easy-form-builder'),
			"paymentform" => static fn() => esc_html__('Payment Form','easy-form-builder'),
			"stripe" => static fn() => esc_html__('Stripe','easy-form-builder'),
			"payment" => $state  &&  isset($ac->text->payment ) ? $ac->text->payment  : esc_html__('Payment','easy-form-builder'),
			"address" => $state  &&  isset($ac->text->address ) ? $ac->text->address  : esc_html__('Address','easy-form-builder'),
			"paymentGateway" => static fn() => esc_html__('Payment Gateway','easy-form-builder'),
			"currency" => static fn() => esc_html__('Currency','easy-form-builder'),
			"onetime" => static fn() => esc_html__('one time','easy-form-builder'),
			"methodPayment" => static fn() => esc_html__('Method payment','easy-form-builder'),
			"heading" => static fn() => esc_html__('Heading','easy-form-builder'),
			"link" => static fn() => esc_html__('Link','easy-form-builder'),
			"mobile" => static fn() => esc_html__('Mobile','easy-form-builder'),
			"product" => static fn() => esc_html__('product','easy-form-builder'),
			"value" => static fn() => esc_html__('value','easy-form-builder'),
			"terms" => static fn() => esc_html__('terms','easy-form-builder'),
			"cardNumber" => static fn() => esc_html__('Card Number','easy-form-builder'),
			/* translators: Reference Code = unique tracking code from payment gateway */
			"refCode" => static fn() => esc_html__('Reference Code','easy-form-builder'),
			"cardExpiry" => static fn() => esc_html__('Card Expiry','easy-form-builder'),
			/* translators: CVC = Card Verification Code - 3-digit security code on credit cards */
			"cardCVC" => static fn() => esc_html__('Card CVC','easy-form-builder'),
			"payNow" => static fn() => esc_html__('Pay Now','easy-form-builder'),
			// QA r20 M1: the entry's payment: an amount the entry does not hold, and Toman as its phrase.
			"payUnknown" => static fn() => esc_html__('Unknown','easy-form-builder'),
			/* translators: %s: an amount in Iranian toman, e.g. 450,000 */
			"payToman" => static fn() => esc_html(emsfb_toman_phrase_efb(__('%s Toman','easy-form-builder'))),
			"payAmount" => static fn() => esc_html__('Pay amount','easy-form-builder'),
			"successPayment" => static fn() => esc_html__('Success payment','easy-form-builder'),
			"transctionId" => static fn() => esc_html__('Transaction Id','easy-form-builder'),
			"addPaymentGetway" => static fn() => esc_html__('Error: No payment gateway has been added to the form.','easy-form-builder'),
			"emptyCartM" => static fn() => esc_html__('Your cart is currently empty. Please add items to continue.','easy-form-builder'),
			"payCheckbox" => static fn() => esc_html__('Payment Multi choose','easy-form-builder'),
			"payRadio" => static fn() => esc_html__('Payment Single choose','easy-form-builder'),
			"paySelect" => static fn() => esc_html__('Payment Selection choose','easy-form-builder'),
			"payMultiselect" => static fn() => esc_html__('Payment dropdown list','easy-form-builder'),
			"errorCode" => static fn() => esc_html__('Error Code','easy-form-builder'),
			"publicKey" => static fn() => esc_html__('Public Key','easy-form-builder'),
			"price" => static fn() => esc_html__('Price','easy-form-builder'),
			"title" => static fn() => esc_html__('title','easy-form-builder'),
			"medium" => static fn() => esc_html__('Medium','easy-form-builder'),
			"small" => static fn() => esc_html__('Small','easy-form-builder'),
			"xsmall" => static fn() => esc_html__('XSmall','easy-form-builder'),
			"xxsmall" => static fn() => esc_html__('XXSmall','easy-form-builder'),
			"createPaymentForm" => static fn() => esc_html__('Create a payment form to collect online payments.','easy-form-builder'),
			"pro" => static fn() => esc_html__('Pro','easy-form-builder'),
			"submit" => static fn() => esc_html__('Submit','easy-form-builder'),
			"purchaseOrder" => static fn() => esc_html__('Purchase Order','easy-form-builder'),
			"paymentNcaptcha" => static fn() => esc_html__('It is not possible to include reCAPTCHA on payment forms.','easy-form-builder'),
			"hostSupportSmtp" => static fn() => esc_html__('This site can send emails','easy-form-builder'),
			"weeklyEmailReport" => static fn() => esc_html__('Weekly email health and form activity report','easy-form-builder'),
			"weeklyEmailReportDesc" => static fn() => esc_html__('Adds your form activity totals &ndash; forms, views and submissions &ndash; to the weekly email your site sends the main administrator. These totals are read on your own site and are never sent to WhiteStudio.','easy-form-builder'),
			"weeklyEmailLastCheck" => static fn() => /* translators: %s: the date and time of the last check */ esc_html__('Last check: %s','easy-form-builder'),
			"weeklyEmailNotRun" => static fn() => esc_html__('No automated email check has run yet.','easy-form-builder'),
			"emailStatsReport" => static fn() => esc_html__('Collect email delivery statistics','easy-form-builder'),
			"emailStatsReportDesc" => static fn() => esc_html__('Counts how many emails were sent or failed, shows them in the dashboard widget, and adds the email delivery status section to the weekly email. Once a week your site runs a delivery test and reports the result. Only Pro users can turn this off.','easy-form-builder'),
			"actions" => static fn() => esc_html__('Actions','easy-form-builder'),

			"interval" => static fn() => esc_html__('Interval','easy-form-builder'),
			"nextBillingD" => static fn() => esc_html__('Next Billing Date','easy-form-builder'),
			"dayly" => static fn() => esc_html__('Daily','easy-form-builder'),
			"monthly" => static fn() => esc_html__('Monthly','easy-form-builder'),
			"weekly" => static fn() => esc_html__('Weekly','easy-form-builder'),
			"yearly" => static fn() => esc_html__('Yearly','easy-form-builder'),
			"howProV" => static fn() => esc_html__('How to activate the Pro version of Easy Form Builder','easy-form-builder'),
			"uploadedFile" => static fn() => esc_html__('Uploaded File','easy-form-builder'),
			"offlineMSend" => static fn() => esc_html__('Your internet connection was lost. Your answers are kept and are sent when you are back online, or select Try again.','easy-form-builder'),
			"offlineSend" => static fn() => esc_html__('Please ensure that you have a stable internet connection and try again.','easy-form-builder'),
			"fileUploadNetworkError" => static fn() => esc_html__('There was a problem uploading the file and the form was not submitted. Please check that your internet connection is stable and try again.','easy-form-builder'),
			"options" => static fn() => esc_html__('Options','easy-form-builder'),
			/* translators: JQ-500 = jQuery error code 500 - JavaScript library issue */
			"eJQ500" => static fn() => esc_html__('You are experiencing issues with jQuery. Please contact the administrator for assistance. (Error code: JQ-500)','easy-form-builder'),
			/* translators: Nonce = Number used once - a security token to prevent unauthorized actions */
			"nonceExpired" => static fn() => esc_html__('Your session has expired. Please refresh the page and try again.','easy-form-builder'),
			"requestBlocked" => static fn() => esc_html__('The website\'s security settings blocked this form. Please try again in a few minutes. If it happens again, contact the site owner.','easy-form-builder'),
			"formsClosed" => static fn() => esc_html__('This website is not accepting forms from visitors right now. Please contact the site owner.','easy-form-builder'),
			"formTooLarge" => static fn() => esc_html__('The form is too large to send, usually because of an attached file or a signature. Use a smaller file and try again.','easy-form-builder'),
			"formNotSentCode" => static fn() => /* translators: %d: the error code */ esc_html__('The form could not be sent (error %d). Your answers are kept. Please try again later.','easy-form-builder'),
			"formExpiredSendAgain" => static fn() => esc_html__('The form expired while this page was open. It has been renewed, so please send it again. Your answers are kept.','easy-form-builder'),
			"loginChangedSendAgain" => static fn() => esc_html__('You signed in or out in another tab. Please send the form again.','easy-form-builder'),
			"noAnswerCheckFirst" => static fn() => esc_html__('The connection was interrupted, so we could not confirm that your form arrived. If you did not receive a confirmation, please send it again.','easy-form-builder'),
			"requestFailedCode" => static fn() => /* translators: %d: the error code */ esc_html__('Your request could not be completed (error %d). Please try again later.','easy-form-builder'),
			"noAnswerRetry" => static fn() => esc_html__('No answer from the website. Please check your connection and try again.','easy-form-builder'),
			"tooManyRequests" => static fn() => esc_html__('Too many requests. Please try again shortly.','easy-form-builder'),
			"paymentNotCompleted" => static fn() => esc_html__('Your payment has not been completed. Please pay before sending the form.','easy-form-builder'),
			"paymentNotStartedNoCharge" => static fn() => esc_html__('The payment could not be started and nothing was charged. Please try again.','easy-form-builder'),
			"basic" => static fn() => esc_html__('Basic','easy-form-builder'),
			"blank" => static fn() => esc_html__('Blank','easy-form-builder'),
			"support" => static fn() => esc_html__('Support','easy-form-builder'),
			/* translators: Sign-In|Up = Sign In or Sign Up (login or register) */
			"signInUp" => static fn() => esc_html__('Sign-In|Up','easy-form-builder'),
			"advance" => static fn() => esc_html__('Advance','easy-form-builder'),
			"all" => static fn() => esc_html__('All','easy-form-builder'),
			"new" => static fn() => esc_html__('New','easy-form-builder'),
			/* translators: Tnx = Thanks - page shown after form submission */
			"landingTnx" => static fn() => esc_html__('Thank you Page','easy-form-builder'),
			"redirectPage" => static fn() => esc_html__('Redirect page','easy-form-builder'),
			"pWRedirect" => static fn() => esc_html__('Please wait, you will be redirected shortly.','easy-form-builder'),
			"persiaPayment" => static fn() => esc_html__('Persia payment','easy-form-builder'),
			"getPro" => static fn() => esc_html__('Unlock Pro Features Today','easy-form-builder'),
			/* translators: QA1-015: the Pro box. %1$s: Pro features (a list from the plan registry), %2$s: the yearly price (from the server) */
			"yProFor" => static fn() => esc_html__('Pro adds %1$s and more, for %2$s a year.','easy-form-builder'),
			"viewProF" => static fn() => esc_html__('View Pro Features','easy-form-builder'),
			/* translators: %1$s is the name of the addon */
			"addon" => static fn() => esc_html__('Add-on','easy-form-builder'),
			"addons" => static fn() => esc_html__('Add-ons','easy-form-builder'),
			"stripeTAddon" => static fn() => esc_html__('Stripe Payment Add-on','easy-form-builder'),
			"stripeDAddon" => static fn() => esc_html__('The Stripe add-on for Easy Form Builder enables you to integrate your WordPress site with Stripe for payment processing, donations, and online orders.','easy-form-builder'),
			"offlineTAddon" => static fn() => esc_html__('Offline Forms Add-on','easy-form-builder'),
			"offlineDAddon" => static fn() => esc_html__('The Offline Forms add-on for Easy Form Builder allows users to save their progress when filling out forms in offline situations.','easy-form-builder'),

			"install" => static fn() => esc_html__('Install','easy-form-builder'),
			"upDMsg" => static fn() => esc_html__('Please update Easy Form Builder before trying again.','easy-form-builder'),
			"AfLnFrm" => static fn() => esc_html__('Activation of offline form mode.','easy-form-builder'),
			"IMAddons" => static fn() => esc_html__('Before activating this option, install','easy-form-builder'),
			"IMAddonP" => static fn() => esc_html__('To create a payment form to collect online payments, you must first install a payment add-on such as the Stripe Add-on.','easy-form-builder'),
			"allformat" => static fn() => esc_html__('All formats','easy-form-builder'),
			"AdnSST" => static fn() => esc_html__('EFB SMS Add-on','easy-form-builder'),
			"AdnSSD" => static fn() => esc_html__('Enable SMS functionality in your forms with the EFB SMS add-on, allowing you to validate mobile numbers and send confirmation codes via SMS, as well as receive notifications through SMS service.','easy-form-builder'),
			"AdnATCT" => static fn() => esc_html__('Advanced confirmation code Add-on','easy-form-builder'),
			"AdnATCD" => static fn() => esc_html__('Send a confirmation code via email or SMS to users and/or admins, allowing them to quickly access new responses.','easy-form-builder'),
			"chlCheckBox" => static fn() => esc_html__('Box Checklist','easy-form-builder'),
			"chlRadio" => static fn() => esc_html__('Radio Checklist','easy-form-builder'),
			/* translators: Qty = Quantity - the amount or number of items */
			"qty" => static fn() => esc_html__('Qty','easy-form-builder'),
			/* translators: WPBakery = a WordPress page builder plugin */
			"wwpb" => static fn() => esc_html__('This is a warning for WPBakery users. For more information, please click here.','easy-form-builder'),
			"clsdrspnsM" => static fn() => esc_html__('Are you sure you want to close replies to this message?','easy-form-builder'),
			"clsdrspnsMo" => static fn() => esc_html__('Are you sure you want to open the responses to this message?','easy-form-builder'),
			"clsdrspn" => static fn() => esc_html__('The response has been closed by Admin.','easy-form-builder'),
			"clsdrspo" => static fn() => esc_html__('The response has been opened by Admin.','easy-form-builder'),
			"open" => static fn() => esc_html__('Open','easy-form-builder'),
			/* translators: I18N-05: %s: the yearly Pro price with its currency, from the server ("$27", "۱٬۴۰۰٬۰۰۰ تومان"; "۱٫۴ میلیون تومان" when the server has no price) */
			"priceyr" => static fn() => esc_html__('%s/year','easy-form-builder'),
			"cols" => static fn() => esc_html__('columns','easy-form-builder'),
			"col" => static fn() => esc_html__('column','easy-form-builder'),
			"ilclizeFfb" => static fn() => esc_html__('I would like to localize Easy Form Builder.','easy-form-builder'),
			"mlen" => static fn() => esc_html__('Max length','easy-form-builder'),
			"milen" => static fn() => esc_html__('Min length','easy-form-builder'),
			"mmlen" => static fn() => esc_html__('The maximum number of characters allowed in the input element is 524288','easy-form-builder'),
			/* translators: NN is the minimum number of characters required */
			"mmplen" => static fn() => esc_html__('Please enter a value that is at least NN characters long.','easy-form-builder'),
			"mcplen" => static fn() => esc_html__('Please enter a number that is greater than or equal to NN.','easy-form-builder'),
			"mmxplen" => static fn() => esc_html__('Please Enter a maximum of NN Characters For this field','easy-form-builder'),
			"mxcplen" => static fn() => esc_html__('Please enter a number that is less than or equal to NN','easy-form-builder'),
			"max" => static fn() => esc_html__('Max','easy-form-builder'),
			"min" => static fn() => esc_html__('Min','easy-form-builder'),
			/* translators: Validation message - minimum value must be less than maximum value */
			"mxlmn" => static fn() => esc_html__('Minimum entry must be lower than the maximum entry','easy-form-builder'),
			/* translators: Form builder, Min and Max of a number field: the owner typed 0 as the maximum (or raised the minimum beside a maximum of 0) */
			"numMaxZeroN" => static fn() => esc_html__('A maximum of 0 counts only with a minimum below 0, such as -10 to 0. Otherwise 0 means no maximum.','easy-form-builder'),
			"disabled" => static fn() => esc_html__('Disabled','easy-form-builder'),
			"hflabel" => static fn() => esc_html__('Hide the label','easy-form-builder'),
			"mobileHideLabel" => static fn() => esc_html__('Hide label on mobile','easy-form-builder'),
			"mobileHideDescription" => static fn() => esc_html__('Hide description on mobile','easy-form-builder'),
			"globalMobileHideLabel" => static fn() => esc_html__('Hide all labels on mobile','easy-form-builder'),
			"clcdetls" => static fn() => esc_html__('Click here for more details','easy-form-builder'),
			"lson" => static fn() => esc_html__('Label of the ON status','easy-form-builder'),
			"lsoff" => static fn() => esc_html__('Label of the OFF status','easy-form-builder'),
			"pr5" => static fn() => esc_html__('5 Point Scale','easy-form-builder'),
			/* translators: NPS = Net Promoter Score (0-10 rating scale) */
			"nps_" => static fn() => esc_html__('Net Promoter Score','easy-form-builder'),
			/* translators: NPS Table Matrix = Net Promoter Score in table/matrix format */
			"nps_tm" => static fn() => esc_html__('NPS Table Matrix','easy-form-builder'),
			"pointr10" => static fn() => esc_html__('Net Promoter Score','easy-form-builder'),
			"pointr5" => static fn() => esc_html__('5 Point Scale','easy-form-builder'),
			"table_matrix" => static fn() => esc_html__('NPS Table Matrix','easy-form-builder'),
			/* translators: Jalali/Persian/Shamsi calendar used in Iran and Afghanistan */
			"pdate" => static fn() => esc_html__('Jalali Date','easy-form-builder'),
			/* translators: Hijri/Islamic calendar used in Islamic countries */
			"ardate" => static fn() => esc_html__('Hijri Date','easy-form-builder'),
			"iaddon" => static fn() => esc_html__('Install the add-on','easy-form-builder'),
			/* translators: Jalili is a typo for Jalali (Persian/Shamsi calendar) */
			"IMAddonPD" => static fn() => esc_html__('Please go to the Add-ons Page of Easy Form Builder plugin and install the Jalili date addons','easy-form-builder'),
			"IMAddonAD" => static fn() => esc_html__('Please go to the Add-ons Page of Easy Form Builder plugin and install the Hijri date addons','easy-form-builder'),
			"warning" => static fn() => esc_html__('warning','easy-form-builder'),
			"datetimelocal" => static fn() => esc_html__('date & time','easy-form-builder'),
			"dsupfile" => static fn() => esc_html__('Enable file upload in the response box','easy-form-builder'),
			"scaptcha" => static fn() => esc_html__('Enable Google reCAPTCHA in the response box','easy-form-builder'),
			"sdlbtn" => static fn() => esc_html__('Enable download button in the response box','easy-form-builder'),
			/* translators: Persia Payment = Iranian online payment gateway service */
			"persiaPayTAddon" => static fn() => esc_html__('Persia Payment Add-on','easy-form-builder'),
			"persiaPayDAddon" => static fn() => esc_html__('The Persia payment add-on for Easy Form Builder enables you to connect your website with Persia payment to process payments, donations, and online orders.','easy-form-builder'),

			"datePTAddon" => static fn() => esc_html__('Jalali Date Add-on','easy-form-builder'),
			/* translators: Shamsi = another name for Jalali/Persian calendar */
			"datePDAddon" => static fn() => esc_html__('The Jalali Date add-on allows you to add a Jalali date field to your forms and create any type of form that includes this Shamsi date field.','easy-form-builder'),
			"dateATAddon" => static fn() => esc_html__('Hijri Date Add-on','easy-form-builder'),
			"dateADAddon" => static fn() => esc_html__('The Hijri Date add-on allows you to add a Hijri date field to your forms and create any type of form that includes this field.','easy-form-builder'),
			"smsTAddon" => static fn() => esc_html__('SMS service Add-on','easy-form-builder'),
			"smsDAddon" => static fn() => esc_html__('The SMS service add-on enables you to receive notification SMS messages when you or your customers receive new messages or responses.','easy-form-builder'),
			"mPAdateW" => static fn() => esc_html__('Please install either the Hijri or Jalali date add-on. You cannot install both add-ons simultaneously.','easy-form-builder'),
			/* translators: Response box = admin panel where responses/submissions are managed and replied to */
			"rbox" => static fn() => esc_html__('Response box','easy-form-builder'),
			"smartcr" => static fn() => esc_html__('Regions Drop-Down','easy-form-builder'),




			"wmaddon" => static fn() => esc_html__('You are seeing this message because your required add-ons are being installed. Please wait a few minutes and then visit this page again. If it has been more than five minutes and nothing has happened, please contact the support team of Easy Form Builder at Whitestudio.team.','easy-form-builder'),
			"cpnnc" => static fn() => esc_html__('The cell phone number is incorrect','easy-form-builder'),
			"icc" => static fn() => esc_html__('Invalid country code','easy-form-builder'),
			"cpnts" => static fn() => esc_html__('The cell phone number is too short','easy-form-builder'),
			"cpntl" => static fn() => esc_html__('The cell phone number is too long','easy-form-builder'),
			"scdnmi" => static fn() => esc_html__('Please select the number of countries to display within an acceptable range.','easy-form-builder'),
			"dField" => static fn() => esc_html__('Disabled Field','easy-form-builder'),
			"hField" => static fn() => esc_html__('Hidden Field','easy-form-builder'),
			"sctdlosp" => static fn() => esc_html__('Select a country to display a list of states/provinces.','easy-form-builder'),
			"sctdlocp" => static fn() => esc_html__('Select a state/province to display a list of cities.','easy-form-builder'),

			"AdnOF" => $state  &&  isset($ac->text->AdnOf) ? $ac->text->AdnOf : esc_html__('Offline Forms Add-on','easy-form-builder'),
			"AdnSPF" => static fn() => esc_html__('Stripe Payment Add-on','easy-form-builder'),
			"AdnPDP" => static fn() => esc_html__('Jalali Date Add-on','easy-form-builder'),
			"AdnADP" => static fn() => esc_html__('Hijri Date Add-on','easy-form-builder'),
			"AdnPPF" => static fn() => esc_html__('Persia Payment Add-on','easy-form-builder'),
			"AdnSS" => static fn() => esc_html__('SMS Service Add-on','easy-form-builder'),
			"tfnapca" => static fn() => esc_html__('This field is currently unavailable. Please contact the site administrator.','easy-form-builder'),
			/* translators: QA r6 G3-3: shown to a visitor where a form field needs an add-on the site does not have; calm, asks nothing of the visitor */
			"partNaVis" => static fn() => esc_html__('This part of the form is not available right now.','easy-form-builder'),
			"wylpfucat" => static fn() => esc_html__('Would you like to customize the form using the colors of the active template?','easy-form-builder'),
			"efbmsgctm" => static fn() => esc_html__('Easy Form Builder has utilized the colors of the active template. Please choose a color for each option below to customize the form you are creating based on the colors of your template. By selecting a color for each option below, the color of all form fields associated with that feature will change accordingly.','easy-form-builder'),
			"btntcs" => static fn() => esc_html__('Buttons text colors','easy-form-builder'),

			"atcfle" => static fn() => esc_html__('attached files','easy-form-builder'),
			"dslctd" => static fn() => esc_html__('Default selected','easy-form-builder'),
			"shwattr" => static fn() => esc_html__('Show attributes','easy-form-builder'),
			"hdattr" => static fn() => esc_html__('Hide attributes','easy-form-builder'),
			"idl5" => static fn() => esc_html__('The ID length should be at least 3 characters long.','easy-form-builder'),
			"idmu" => static fn() => esc_html__('The ID value must be unique, as it is already being used in this field. Please try a new, unique value.','easy-form-builder'),
			"imgRadio" => static fn() => esc_html__('Image picker','easy-form-builder'),
			"iimgurl" => static fn() => esc_html__('Insert an image url','easy-form-builder'),
			/* translators: Conditional Logic Add-on = name shown in the add-ons list */
			"AdnSMF" => static fn() => esc_html__('Conditional Logic Add-on','easy-form-builder'),
			/* translators: Conditional Logic Add-on = header title on the add-on's settings page */
			"condATAddon" => static fn() => esc_html__('Conditional logic Add-on','easy-form-builder'),
			/* translators: Description of the Conditional Logic add-on shown on its settings page */
			"condADAddon" => static fn() => esc_html__('The Conditional Logic Add-on enables dynamic and interactive forms based on specific user inputs or conditional rules. It allows for highly personalized forms tailored to meet users’ unique needs.','easy-form-builder'),
			/* translators: Shown when the Conditional Logic builder script fails to load in the form editor */
			"logicLoadError" => static fn() => esc_html__('The Conditional Logic module failed to load. Please refresh the page; if the problem continues, deactivate and reactivate the Conditional Logic add-on.','easy-form-builder'),
			/* translators: Skipped = test result shown when a rule was not evaluated at all */
			"skipped" => static fn() => esc_html__('Skipped','easy-form-builder'),
			/* translators: Rule trace = section listing the step-by-step evaluation of a rule during testing */
			"logicTrace" => static fn() => esc_html__('Rule trace','easy-form-builder'),
			/* translators: Effects = section listing the actions a rule performed during testing */
			"effects" => static fn() => esc_html__('Effects','easy-form-builder'),
			/* translators: Formula = field label for the calculation expression input */
			"formula" => static fn() => esc_html__('Formula','easy-form-builder'),
			/* translators: Enable = generic toggle action label */
			"enable" => static fn() => esc_html__('Enable','easy-form-builder'),
			/* translators: Disable = generic toggle action label */
			"disable" => static fn() => esc_html__('Disable','easy-form-builder'),
			/* translators: Enabled = generic status label */
			"enabled" => static fn() => esc_html__('Enabled','easy-form-builder'),
			/* translators: Fields = tab listing the form's fields */
			"fields" => static fn() => esc_html__('Fields','easy-form-builder'),
			/* translators: Shown = a field's visibility state after a show/hide rule runs */
			"shown" => static fn() => esc_html__('Shown','easy-form-builder'),
			/* translators: Duplicate = button that copies a rule or condition group */
			"duplicate" => static fn() => esc_html__('Duplicate','easy-form-builder'),
			/* translators: Message shown to the visitor when a Block submit rule prevents form submission */
			"submitBlocked" => static fn() => esc_html__('Submission is not allowed for the current answers.','easy-form-builder'),
			/* translators: Message shown to the visitor when a rule ends the form early */
			"formEnded" => static fn() => esc_html__('This form is closed for your answers.','easy-form-builder'),

			/* translators: Enable Conditional = toggle label that turns on conditional logic for a field */
			"condlogic" => static fn() => esc_html__('Enable Conditional','easy-form-builder'),
			/* translators: Show = field-level show/hide action option */
			"show" => static fn() => esc_html__('Show','easy-form-builder'),
			/* translators: Hide = field-level show/hide action option */
			"hide" => static fn() => esc_html__('Hide','easy-form-builder'),
			/* translators: Contains = text comparison operator */
			"contains" => static fn() => esc_html__('Contains','easy-form-builder'),
			/* translators: Is = equality comparison operator */
			"ise" => static fn() => esc_html__('Is','easy-form-builder'),
			/* translators: Empty = comparison operator meaning the field has no value */
			"empty" => static fn() => esc_html__('Empty','easy-form-builder'),
			/* translators: OR = logical operator meaning one option or the other */
			"or" => static fn() => esc_html__('or','easy-form-builder'),
			/* translators: Done title = field label for the completion screen's title text */
			"doneTitle" => static fn() => esc_html__('Done title','easy-form-builder'),


			"pgbar" => static fn() => esc_html__('Progress bar','easy-form-builder'),
			"cities" => static fn() => esc_html__('cities','easy-form-builder'),
			"list" => static fn() => esc_html__('XXX list','easy-form-builder'),
			"sms_config" => static fn() => esc_html__('SMS Configuration','easy-form-builder'),
			"sms_mp" => static fn() => esc_html__('To enable SMS notifications in your forms, choose a delivery method.','easy-form-builder'),
			"sms_ct" => static fn() => esc_html__('Select an SMS delivery method','easy-form-builder'),
			"sms_admn_no" => static fn() => esc_html__('Enter administrators’ mobile numbers','easy-form-builder'),

			"sms_efbs" => static fn() => esc_html__('Easy Form Builder SMS service','easy-form-builder'),
			/* translators: Phone number format hint shown below the phone input field */
			"phoneFormatHint" => static fn() => esc_html__('Format: +12345678900 or +1 (234) 567-8900','easy-form-builder'),
			/* translators: WP SMS = WSMS = WordPress SMS plugin; VeronaLabs = the plugin developer */
			"sms_wpsmss" => static fn() => esc_html__('WSMS plugin by VeronaLabs','easy-form-builder'),
			"wpsms_nm" => static fn() => esc_html__('WSMS plugin by VeronaLabs is not installed or activated. Please select another option, or install and configure WSMS.','easy-form-builder'),
			/* translators: NN = Name of the add-on */
			"msg_adons" => static fn() => esc_html__('To use this option, please install the NN add-ons from the Easy Form Builder plugin\'s add-ons page.','easy-form-builder'),
			/* translators: AutoPilot B4: Save refused. %1$s: the form type (Login or Register), %2$s: the missing field ids */
			"authFieldsMissing" => static fn() => esc_html__('A %1$s form needs these fields: %2$s. Choose the form type again to add them.','easy-form-builder'),
			/* translators: AutoPilot B4: asked when the admin changes a login or registration form to another type */
			"authFieldsRemoveQ" => static fn() => esc_html__('Remove the login and registration fields from this form?','easy-form-builder'),
			/* translators: AutoPilot B5: shown when the SMS switch of a mobile field also turns on the form's SMS notifications */
			"smsOnForForm" => static fn() => esc_html__('SMS notifications for this form were turned on too, so the person who fills the form gets the confirmation SMS.','easy-form-builder'),
			/* translators: AutoPilot B5: shown after Save. %s: the admin phone numbers that were removed */
			"smsAdminPhoneInvalid" => static fn() => esc_html__('These admin phone numbers were not saved because they are not in the international format (+ and 8 to 15 digits): %s','easy-form-builder'),
			/* translators: AutoPilot B5: shown after Save when a mobile field asks for the confirmation SMS but the form's SMS is off */
			"smsFieldWithoutForm" => static fn() => esc_html__('A mobile field asks for the confirmation SMS, but SMS notifications are off for this form, so no SMS will be sent.','easy-form-builder'),
			/* translators: AutoPilot A5: shown after Save when the form asked for SMS notifications but the SMS add-on is not active */
			"smsOffAddonMissing" => static fn() => esc_html__('SMS notifications were turned off because the SMS add-on is not active. Everything else was saved.','easy-form-builder'),
			/* translators: AutoPilot A5: shown after Save when the form asked for Telegram notifications but the Telegram add-on is not active */
			"telegramOffAddonMissing" => static fn() => esc_html__('Telegram notifications were turned off because the Telegram add-on is not active. Everything else was saved.','easy-form-builder'),
			/* translators: F18: name of a locked feature in the upgrade dialog */
			"upgFtrMobileLayout" => static fn() => esc_html__('Mobile layout settings','easy-form-builder'),
			/* translators: F19: name of a locked feature in the upgrade dialog (solid background colour per form step) */
			"upgFtrStepBgColor" => static fn() => esc_html__('Step background colors','easy-form-builder'),
			/* translators: F19: name of a locked feature in the upgrade dialog (gradient background per form step) */
			"upgFtrStepBgGradient" => static fn() => esc_html__('Gradient step backgrounds','easy-form-builder'),
			/* translators: F19: heading of the background section in the step settings panel */
			"sbgTitle" => static fn() => esc_html__('Step background','easy-form-builder'),
			/* translators: F19: background mode: the step uses the background set for all steps */
			"sbgInherit" => static fn() => esc_html__('Form default','easy-form-builder'),
			/* translators: F19: background mode: no background for this step */
			"sbgNone" => static fn() => esc_html__('None','easy-form-builder'),
			/* translators: F19: background mode: one colour */
			"sbgSolid" => static fn() => esc_html__('Solid color','easy-form-builder'),
			/* translators: F19: background mode: colour gradient */
			"sbgGradient" => static fn() => esc_html__('Gradient','easy-form-builder'),
			/* translators: F19: gradient type */
			"sbgLinear" => static fn() => esc_html__('Linear','easy-form-builder'),
			/* translators: F19: gradient type */
			"sbgRadial" => static fn() => esc_html__('Radial','easy-form-builder'),
			/* translators: F19: direction of a linear gradient in degrees */
			"sbgAngle" => static fn() => esc_html__('Angle','easy-form-builder'),
			/* translators: F19: where a radial gradient starts */
			"sbgCenter" => static fn() => esc_html__('Center point','easy-form-builder'),
			/* translators: F19: position of a radial gradient */
			"sbgPosCenter" => static fn() => esc_html__('Center','easy-form-builder'),
			/* translators: F19: position of a radial gradient */
			"sbgPosTop" => static fn() => esc_html__('Top','easy-form-builder'),
			/* translators: F19: position of a radial gradient */
			"sbgPosBottom" => static fn() => esc_html__('Bottom','easy-form-builder'),
			/* translators: F19: position of a radial gradient */
			"sbgPosLeft" => static fn() => esc_html__('Left','easy-form-builder'),
			/* translators: F19: position of a radial gradient */
			"sbgPosRight" => static fn() => esc_html__('Right','easy-form-builder'),
			/* translators: F19: list of the colours of a gradient */
			"sbgStops" => static fn() => esc_html__('Colors','easy-form-builder'),
			/* translators: F19: button that adds a colour to a gradient */
			"sbgAddStop" => static fn() => esc_html__('Add color','easy-form-builder'),
			/* translators: F19: button that removes a colour from a gradient */
			"sbgRemoveStop" => static fn() => esc_html__('Remove this color','easy-form-builder'),
			/* translators: F19: where a gradient colour sits, 0 to 100 */
			"sbgStopPos" => static fn() => esc_html__('Position (%)','easy-form-builder'),
			/* translators: F19: background opacity, 0 to 100 percent */
			"sbgOpacity" => static fn() => esc_html__('Opacity','easy-form-builder'),
			/* translators: F19: ready-made backgrounds */
			"sbgPresets" => static fn() => esc_html__('Presets','easy-form-builder'),
			/* translators: F19: accessible name of a ready-made background. %s: its number */
			"sbgPreset" => static fn() => esc_html__('Preset %s','easy-form-builder'),
			/* translators: F19: colour of labels and descriptions on the background */
			"sbgText" => static fn() => esc_html__('Text color','easy-form-builder'),
			/* translators: F19: text colour option: keep the colours set on each field */
			"sbgTextKeep" => static fn() => esc_html__('Keep field colors','easy-form-builder'),
			/* translators: F19: text colour option: black or white, whichever is easier to read */
			"sbgTextAuto" => static fn() => esc_html__('Automatic (readable)','easy-form-builder'),
			/* translators: F19: text colour option: a colour the admin picks */
			"sbgTextCustom" => static fn() => esc_html__('Custom','easy-form-builder'),
			/* translators: F19: contrast check result. %s: the ratio, e.g. 7.2 */
			"sbgContrastOk" => static fn() => esc_html__('Contrast %s:1 — easy to read','easy-form-builder'),
			/* translators: F19: contrast warning. %s: the ratio, e.g. 2.1 */
			"sbgContrastLow" => static fn() => esc_html__('Text may be hard to read: contrast %s:1, at least 4.5:1 is needed. Choose “Automatic” text color or change the background.','easy-form-builder'),
			/* translators: F19: button: make this background the form default for every step */
			"sbgApplyAll" => static fn() => esc_html__('Use for all steps','easy-form-builder'),
			/* translators: F19: confirmation before applying a background to every step */
			"sbgApplyAllConfirm" => static fn() => esc_html__('Use this background for every step? Steps with their own background will use it too.','easy-form-builder'),
			/* translators: F19: shown when the step follows the form default but none is set */
			"sbgInheritNone" => static fn() => esc_html__('No form default is set. Use “Use for all steps” to set one.','easy-form-builder'),
			/* translators: F19: shown when the step follows the form default */
			"sbgInheritHint" => static fn() => esc_html__('This step uses the form default.','easy-form-builder'),
			/* translators: F19: mobile-only setting of the step background */
			"sbgMobile" => static fn() => esc_html__('Background on mobile','easy-form-builder'),
			/* translators: F19: mobile background option */
			"sbgMobileSame" => static fn() => esc_html__('Same as desktop','easy-form-builder'),
			/* translators: F19: mobile background option */
			"sbgMobileNone" => static fn() => esc_html__('No background','easy-form-builder'),
			/* translators: F19: mobile background option: use only the first gradient colour */
			"sbgMobileSolid" => static fn() => esc_html__('First color only','easy-form-builder'),
			/* translators: F19 phase 2: note under a see-through step background */
			"sbgDarkNote" => static fn() => esc_html__('On a theme with a dark page, a see-through background looks darker than here.','easy-form-builder'),
			/* translators: F19 phase 2: one-click fix button; %s is the new overlay strength, e.g. 60% */
			"sbgFixOverlay" => static fn() => esc_html__('Make the overlay stronger (%s)','easy-form-builder'),
			/* translators: F19 phase 2: step background picture, builder panel */
			"sbgFixOverlayDark" => static fn() => esc_html__('Use a dark overlay','easy-form-builder'),
			/* translators: P2 review builder: a picture step's fix when dark text cannot be read on a dark overlay */
			"sbgFixOverlayLight" => static fn() => esc_html__('Use a light overlay','easy-form-builder'),
			/* translators: F19 phase 2: step background picture, builder panel */
			"sbgFixSolid" => static fn() => esc_html__('Make it solid','easy-form-builder'),
			/* translators: F19 phase 2: step background picture, builder panel */
			"sbgFixText" => static fn() => esc_html__('Use readable text','easy-form-builder'),
			/* translators: F19 phase 2: the part of a background picture that always stays in view */
			"sbgFocal" => static fn() => esc_html__('Focus point','easy-form-builder'),
			/* translators: F19 phase 2: step background picture, builder panel */
			"sbgFocalHint" => static fn() => esc_html__('Click the part of the picture that must stay in view','easy-form-builder'),
			/* translators: F19 phase 2: slider of the focus point, horizontal position */
			"sbgFocalX" => static fn() => esc_html__('Across','easy-form-builder'),
			/* translators: F19 phase 2: slider of the focus point, vertical position */
			"sbgFocalY" => static fn() => esc_html__('Down','easy-form-builder'),
			/* translators: F19 phase 2: step background mode button: a picture */
			"sbgImage" => static fn() => esc_html__('Picture','easy-form-builder'),
			/* translators: F19 phase 2: step background picture, builder panel */
			"sbgImgBad" => static fn() => esc_html__('This file cannot be used as a background. Choose a .jpg, .png, .gif, .webp or .avif picture.','easy-form-builder'),
			/* translators: F19 phase 2: step background picture, builder panel */
			"sbgImgBadUrl" => static fn() => esc_html__('This address cannot be used: it must be a .jpg, .png, .gif, .webp or .avif file, and from another site it must start with https://.','easy-form-builder'),
			/* translators: F19 phase 2: step background picture, builder panel */
			"sbgImgChange" => static fn() => esc_html__('Change picture','easy-form-builder'),
			/* translators: F19 phase 2: step background picture, builder panel */
			"sbgImgChoose" => static fn() => esc_html__('Choose a picture','easy-form-builder'),
			/* translators: F19 phase 2: step background picture, builder panel */
			"sbgImgContain" => static fn() => esc_html__('Show the whole picture','easy-form-builder'),
			/* translators: F19 phase 2: warning; %s is a contrast ratio such as 2.5 */
			"sbgImgContrastLow" => static fn() => esc_html__('Text may be hard to read on some parts of the picture (contrast %s:1, at least 4.5:1 is needed).','easy-form-builder'),
			/* translators: F19 phase 2: step background picture, builder panel */
			"sbgImgCover" => static fn() => esc_html__('Fill the step (may crop)','easy-form-builder'),
			/* translators: F19 phase 2: step background picture, builder panel */
			"sbgImgFixed" => static fn() => esc_html__('Keep the picture still while scrolling (computers only)','easy-form-builder'),
			/* translators: F19 phase 2: step background picture, builder panel */
			"sbgImgPaste" => static fn() => esc_html__('Or paste a picture address','easy-form-builder'),
			/* translators: F19 phase 2: step background picture, builder panel */
			"sbgImgPasteHelp" => static fn() => esc_html__('A .jpg, .png, .gif, .webp or .avif file. From another site it must start with https://.','easy-form-builder'),
			/* translators: F19 phase 2: step background picture, builder panel */
			"sbgImgRemove" => static fn() => esc_html__('Remove','easy-form-builder'),
			/* translators: F19 phase 2: step background picture, builder panel */
			"sbgImgSize" => static fn() => esc_html__('Picture size','easy-form-builder'),
			/* translators: F19 phase 2: step background picture, builder panel */
			"sbgImgUse" => static fn() => esc_html__('Use this picture','easy-form-builder'),
			/* translators: F19 phase 2: step background picture, builder panel */
			"sbgMobileOverlay" => static fn() => esc_html__('Overlay color only','easy-form-builder'),
			/* translators: F19 phase 2: step background picture, builder panel */
			"sbgOverlay" => static fn() => esc_html__('Overlay color','easy-form-builder'),
			/* translators: F19 phase 2: step background picture, builder panel */
			"sbgOverlayOp" => static fn() => esc_html__('Overlay strength','easy-form-builder'),
			/* translators: F19 phase 2: plan name of the picture step backgrounds feature (upgrade prompt) */
			"upgFtrStepBgImage" => static fn() => esc_html__('Picture step backgrounds','easy-form-builder'),
			/* translators: F13: title of the settings tab and of the form-settings section about personal data */
			"prvTitle" => static fn() => esc_html__('Privacy','easy-form-builder'),
			/* translators: F13: setting: whether the visitor's IP address and browser are stored with each entry */
			"prvIpMode" => static fn() => esc_html__('Visitor IP address and browser','easy-form-builder'),
			/* translators: F13: option of the IP setting: keep the full address */
			"prvIpStore" => static fn() => esc_html__('Store','easy-form-builder'),
			/* translators: F13: option of the IP setting: keep the address without its last part */
			"prvIpAnon" => static fn() => esc_html__('Store anonymized (last part removed)','easy-form-builder'),
			/* translators: F13: option of the IP setting: keep no address and no browser */
			"prvIpNone" => static fn() => esc_html__('Do not store','easy-form-builder'),
			/* translators: F13: option of a form's privacy setting: follow Settings > Privacy */
			"prvIpInherit" => static fn() => esc_html__('Use the global setting','easy-form-builder'),
			/* translators: F13: help text under the IP setting */
			"prvIpHelp" => static fn() => esc_html__('Rate limits and spam protection still work. The address is only read during the request.','easy-form-builder'),
			/* translators: F13: button: empty or anonymize the IP addresses of existing entries */
			"prvPurgeIp" => static fn() => esc_html__('Clear IP addresses already stored','easy-form-builder'),
			/* translators: F13: confirmation before clearing stored IP addresses */
			"prvPurgeIpQ" => static fn() => esc_html__('Clear the IP addresses already stored in entries, replies and visit records? This cannot be undone.','easy-form-builder'),
			/* translators: F13: result after clearing stored IP addresses. %s: a number */
			"prvPurgeIpDone" => static fn() => esc_html__('%s stored addresses were updated.','easy-form-builder'),
			/* translators: F13: note shown to plugin users who are not site administrators */
			"prvAdminOnly" => static fn() => esc_html__('Only an administrator can change the privacy settings.','easy-form-builder'),
			/* translators: F13: setting: number of days after which entries are removed automatically */
			"prvDays" => static fn() => esc_html__('Delete entries automatically after (days)','easy-form-builder'),
			/* translators: F13: help under the automatic deletion days */
			"prvDaysHelp" => static fn() => esc_html__('0 = never. Counted from the last activity (entry or reply).','easy-form-builder'),
			/* translators: F13: setting: what happens to an entry when its retention time is over */
			"prvAction" => static fn() => esc_html__('When the time is up','easy-form-builder'),
			/* translators: F13: option: remove the entry, its replies and files */
			"prvActDelete" => static fn() => esc_html__('Delete completely','easy-form-builder'),
			/* translators: F13: option: clear personal answers but keep choices, numbers and dates */
			"prvActAnon" => static fn() => esc_html__('Anonymize (keep choice answers for statistics)','easy-form-builder'),
			/* translators: F13: checkbox: delete the files uploaded with an entry when the entry is deleted */
			"prvFiles" => static fn() => esc_html__('Also delete uploaded files','easy-form-builder'),
			/* translators: F13: preview of automatic deletion. %s: number of entries */
			"prvPreview" => static fn() => esc_html__('%s entries will be removed on the next run.','easy-form-builder'),
			/* translators: %s: 1 (the number of entries, in the site's digits) */
			"prvPreview1" => static fn() => esc_html__('%s entry will be removed on the next run.','easy-form-builder'),
			/* translators: F13: confirmation before saving automatic deletion. %1$s: number of days */
			"prvConfirm" => static fn() => esc_html__('Entries older than %1$s days will be removed. This cannot be undone. Continue?','easy-form-builder'),
			/* translators: F13: status of the automatic deletion. %1$s: date and time, %2$s: number of entries */
			"prvLastRun" => static fn() => esc_html__('Last run: %1$s, %2$s entries removed','easy-form-builder'),
			/* translators: F13: status when the automatic deletion never ran */
			"prvNeverRun" => static fn() => esc_html__('The automatic cleanup has not run yet.','easy-form-builder'),
			/* translators: F13: button: run the automatic deletion immediately */
			"prvRunNow" => static fn() => esc_html__('Run now','easy-form-builder'),
			/* translators: F13: shown instead of an answer that was anonymized */
			"prvRedacted" => static fn() => esc_html__('Removed for privacy','easy-form-builder'),
			/* translators: F13: badge on an entry whose personal answers were removed */
			"prvAnonBadge" => static fn() => esc_html__('Anonymized','easy-form-builder'),
			/* translators: F13: form setting: own automatic deletion days for this form */
			"prvDaysForm" => static fn() => esc_html__('Delete this form\'s entries automatically after (days)','easy-form-builder'),
			/* translators: F13: help under the form's automatic deletion days */
			"prvDaysFormHelp" => static fn() => esc_html__('Empty = the global setting. 0 = never for this form.','easy-form-builder'),
			/* translators: F13: form setting: the submission is emailed and sent to integrations but not saved */
			"prvNoStore" => static fn() => esc_html__('Do not store entries, send notifications only','easy-form-builder'),
			/* translators: F13: warning shown when entries are not stored */
			"prvNoStoreHelp" => static fn() => esc_html__('Emails, SMS, Telegram, Google Sheets and webhooks still work. The entry list, CSV, response box and replies are not available. The confirmation code is only a reference number.','easy-form-builder'),
			/* translators: F13: part of the warning when entries are not stored. %s: number of days */
			"prvNoStoreFiles" => static fn() => esc_html__('Links to uploaded files in the email work for %s days; then the files are deleted.','easy-form-builder'),
			/* translators: F13: part of the warning when entries are not stored; names the email content option */
			"prvNoStoreCc" => static fn() => esc_html__('“Send email with confirmation code and link” is not available when entries are not stored.','easy-form-builder'),
			/* translators: F13: setting: how long uploads of forms that do not store entries are kept */
			"prvNoStoreFileDays" => static fn() => esc_html__('Keep the files of entries that are not stored for (days)','easy-form-builder'),
			/* translators: F13: setting: what happens to a person's entries when WordPress' Erase Personal Data tool runs */
			"prvEraseMode" => static fn() => esc_html__('When a WordPress erasure request is processed','easy-form-builder'),
			/* translators: F13: form setting: which email field WordPress' export and erase tools match */
			"prvIdField" => static fn() => esc_html__('Email field that identifies the person in privacy requests','easy-form-builder'),
			/* translators: F13: option of the identifying email field: the form's user email field, else any email field */
			"prvIdAuto" => static fn() => esc_html__('Automatic','easy-form-builder'),
			/* translators: F13: field setting: whether anonymization removes this field's answer */
			"prvPii" => static fn() => esc_html__('Clear this answer when anonymizing','easy-form-builder'),
			/* translators: F13: option of the anonymization field setting. %s: Yes or No, the default for this field type */
			"prvPiiAuto" => static fn() => esc_html__('By field type (%s)','easy-form-builder'),
			/* translators: F13: option of the anonymization field setting: keep the answer */
			"prvPiiNo" => static fn() => esc_html__('No','easy-form-builder'),
			/* translators: F11 phase 2: builder, screen readers. %s: row number */
			"schedWeeklyRow" => static fn() => esc_html__('Opening hours %s','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"schedFrom" => static fn() => esc_html__('From','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"schedTo" => static fn() => esc_html__('To','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"schedWeeklyDel" => static fn() => esc_html__('Remove these hours','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"schedWeekly" => static fn() => esc_html__('Weekly opening hours','easy-form-builder'),
			/* translators: F11 phase 2: builder. %s: the site time zone */
			"schedWeeklyHelp" => static fn() => esc_html__('Empty = open at all hours. Times are in the site time zone (%s). An end before the start runs past midnight.','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"schedWeeklyAdd" => static fn() => esc_html__('Add opening hours','easy-form-builder'),
			/* translators: F11 phase 2: builder. Keep %s: it becomes the next opening time */
			"schedWeeklyMsg" => static fn() => esc_html__('Message outside the opening hours (%s = next opening)','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"schedWeeklyErr" => static fn() => esc_html__('Pick at least one day and two different times for each row.','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"accLockNone" => static fn() => esc_html__('No lock','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"accPwOn" => static fn() => esc_html__('A password','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"accAcl" => static fn() => esc_html__('An access list (Google Sheet, webhook or a list)','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"accLock" => static fn() => esc_html__('Who can open this form','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"accLockSel" => static fn() => esc_html__('Lock','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"accPwChange" => static fn() => esc_html__('New password (empty = keep the current one)','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"accPwLabel" => static fn() => esc_html__('Password','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"accPwIsSet" => static fn() => esc_html__('A password is set. It is stored only as a hash and is never shown.','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"accPwHelp" => static fn() => esc_html__('Visitors type it to open the form. It is stored only as a hash.','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"accScope" => static fn() => esc_html__('What the lock covers','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"accScopeVF" => static fn() => esc_html__('Seeing and filling the form','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"accScopeF" => static fn() => esc_html__('Filling only (the form is visible)','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"accTitle" => static fn() => esc_html__('Title of the lock screen','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"accText" => static fn() => esc_html__('Text of the lock screen','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"accForgot" => static fn() => esc_html__('Text under “Forgot?” (who to contact)','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"ageMin" => static fn() => esc_html__('Minimum age (empty = no age check)','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"ageHelp" => static fn() => esc_html__('Visitors confirm their age before they see the form. This is not an identity check.','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"ageMode" => static fn() => esc_html__('How visitors answer','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"ageModeC" => static fn() => esc_html__('A button: “I am old enough”','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"ageModeD" => static fn() => esc_html__('Date of birth','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"endOpIs" => static fn() => esc_html__('is','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"endOpNot" => static fn() => esc_html__('is not','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"endOpHas" => static fn() => esc_html__('contains','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"endOpGt" => static fn() => esc_html__('is more than','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"endOpLt" => static fn() => esc_html__('is less than','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"endOpEmpty" => static fn() => esc_html__('is empty','easy-form-builder'),
			/* translators: F11 phase 2: builder. %s: ending number */
			"endRuleN" => static fn() => esc_html__('Ending %s','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"endWhen" => static fn() => esc_html__('When the answer to','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"endOp" => static fn() => esc_html__('Condition','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"endVal" => static fn() => esc_html__('Value','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"endTitle" => static fn() => esc_html__('Title of this ending','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"endText" => static fn() => esc_html__('Text of this ending','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"endUrl" => static fn() => esc_html__('Or go to this address (optional)','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"endDel" => static fn() => esc_html__('Remove this ending','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"startEnd" => static fn() => esc_html__('Start and end screens','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"landOn" => static fn() => esc_html__('Show a start screen before the form','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"landTitle" => static fn() => esc_html__('Title (empty = the form name)','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"landText" => static fn() => esc_html__('Description','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"landBtn" => static fn() => esc_html__('Start button label','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"rdDelay" => static fn() => esc_html__('Seconds before the redirect after sending (0-30)','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"rdDelayHelp" => static fn() => esc_html__('Only when “After sending” goes to another page. A countdown and a “Stay on this page” button are shown.','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"endRules" => static fn() => esc_html__('Endings by answer','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"endRulesHelp" => static fn() => esc_html__('The first ending that matches is shown after sending; otherwise the usual thank-you message. Conditional Logic confirmation rules come first.','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"endAdd" => static fn() => esc_html__('Add an ending','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"timeLimit" => static fn() => esc_html__('Time to fill the form (minutes, empty = no limit)','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"timeLimitHelp" => static fn() => esc_html__('The clock starts when the form is shown (or Start is pressed) and keeps running on reload.','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"timeMode" => static fn() => esc_html__('When the time is up','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"timeModeS" => static fn() => esc_html__('Send the answers automatically','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"timeModeB" => static fn() => esc_html__('Close the form','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"kioskOn" => static fn() => esc_html__('Kiosk mode (a shared device)','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"kioskHelp" => static fn() => esc_html__('After each answer the form starts again. Nothing is kept in the browser; “Save and continue later” and partial answers are turned off.','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"kioskResetL" => static fn() => esc_html__('Seconds before the form starts again','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"kioskIdleL" => static fn() => esc_html__('Clear an unfinished answer after this many idle seconds (empty = never)','easy-form-builder'),
			/* translators: F11 phase 2 / F22: builder label */
			"limTrashNote" => static fn() => esc_html__('Moving an answer to the trash keeps its place (also for the per-person limits); deleting it for good or emptying the trash frees it.','easy-form-builder'),
			/* translators: F11 phase 2 / F22: visitor */
			"accReqM" => static fn() => esc_html__('Please unlock this form to continue.','easy-form-builder'),
			/* translators: F11 phase 2 / F22: visitor */
			"accPwTitle" => static fn() => esc_html__('This form is protected','easy-form-builder'),
			/* translators: F11 phase 2 / F22: visitor */
			"accPwText" => static fn() => esc_html__('Enter the password to open the form.','easy-form-builder'),
			/* translators: F11 phase 2 / F22: visitor */
			"accPwWrong" => static fn() => esc_html__('That password is not right. Please try again.','easy-form-builder'),
			/* translators: F11 phase 2 / F22: visitor */
			"accUnlock" => static fn() => esc_html__('Open the form','easy-form-builder'),
			/* translators: F11 phase 2 / F22: visitor */
			"accContinue" => static fn() => esc_html__('Continue','easy-form-builder'),
			/* translators: F11 phase 2 / F22: visitor */
			"accForgotDef" => static fn() => esc_html__('Forgot it? Contact the form owner.','easy-form-builder'),
			/* translators: F11 phase 2 / F22: visitor */
			"accForgotQ" => static fn() => esc_html__('Forgot?','easy-form-builder'),
			/* translators: F11 phase 2 / F22: too many wrong tries. %s: minutes to wait */
			"accTooMany" => static fn() => esc_html__('Too many tries. Please try again in %s minutes.','easy-form-builder'),
			/* translators: F11 phase 2 / F22: visitor */
			"accUnavailable" => static fn() => esc_html__('This form is not available right now.','easy-form-builder'),
			/* translators: F11 phase 2 / F22: visitor */
			"accAgain" => static fn() => esc_html__('Please unlock the form again.','easy-form-builder'),
			/* translators: F22: after unlocking. %s: the person's name */
			"accWelcome" => static fn() => esc_html__('Welcome, %s','easy-form-builder'),
			/* translators: F11 phase 2 / F22: visitor */
			"accLeave" => static fn() => esc_html__('Not you? Sign out','easy-form-builder'),
			/* translators: F11 phase 2 / F22: visitor */
			"accChecking" => static fn() => esc_html__('Checking…','easy-form-builder'),
			/* translators: F11 phase 2 / F22: visitor */
			"accNetErr" => static fn() => esc_html__('We could not check that right now. Please try again.','easy-form-builder'),
			/* translators: F11 phase 2 / F22: visitor */
			"ageTitle" => static fn() => esc_html__('Age check','easy-form-builder'),
			/* translators: F11 phase 2: age gate. %s: the minimum age */
			"ageText" => static fn() => esc_html__('This form is for people aged %s or older.','easy-form-builder'),
			/* translators: F11 phase 2: age gate button. %s: the minimum age */
			"ageYes" => static fn() => esc_html__('I am %s or older','easy-form-builder'),
			/* translators: F11 phase 2 / F22: visitor */
			"ageNo" => static fn() => esc_html__('I am younger','easy-form-builder'),
			/* translators: F11 phase 2 / F22: visitor */
			"ageDob" => static fn() => esc_html__('Date of birth','easy-form-builder'),
			/* translators: F11 phase 2 / F22: visitor */
			"ageDobBad" => static fn() => esc_html__('Please enter a real date of birth.','easy-form-builder'),
			/* translators: F11 phase 2: age gate. %s: the minimum age */
			"ageDenied" => static fn() => esc_html__('Sorry, this form is only for people aged %s or older.','easy-form-builder'),
			/* translators: F11 phase 2 / F22: visitor */
			"landStart" => static fn() => esc_html__('Start','easy-form-builder'),
			/* translators: F11 phase 2 / F22: visitor */
			"timeLeftL" => static fn() => esc_html__('Time left','easy-form-builder'),
			/* translators: F11 phase 2 / F22: visitor */
			"timeUpM" => static fn() => esc_html__('The time to fill this form is over.','easy-form-builder'),
			/* translators: F11 phase 2 / F22: visitor */
			"timeUpSend" => static fn() => esc_html__('Time is up. Sending your answers…','easy-form-builder'),
			/* translators: F11 phase 2: time limit, announced to screen readers. %s: minutes */
			"timeWarn" => static fn() => esc_html__('%s minutes left','easy-form-builder'),
			/* translators: F11 phase 2: time limit. %s: seconds */
			"timeWarnS" => static fn() => esc_html__('%s seconds left','easy-form-builder'),
			/* translators: F11 phase 2: start screen. %s: minutes */
			"timeIntro" => static fn() => esc_html__('You have %s minutes to fill this form.','easy-form-builder'),
			/* translators: review 2 S25: a timed form's timer could not start (network, a blocked request); the visitor may still fill and send the form */
			"timeStartFail" => static fn() => esc_html__('The timer could not start. Your answers are still accepted.','easy-form-builder'),
			/* translators: review 2 S25: button next to "The timer could not start" */
			"timeRetry" => static fn() => esc_html__('Try again','easy-form-builder'),
			/* translators: F11 phase 2: before the redirect. %s: seconds */
			"rdCount" => static fn() => esc_html__('Going to the next page in %s seconds.','easy-form-builder'),
			/* translators: F11 phase 2 / F22: visitor */
			"rdGo" => static fn() => esc_html__('Go now','easy-form-builder'),
			/* translators: F11 phase 2: kiosk mode. %s: seconds */
			"kioskReset" => static fn() => esc_html__('The form starts again in %s seconds.','easy-form-builder'),
			/* translators: F11 phase 2: kiosk mode. %s: seconds */
			"kioskIdle" => static fn() => esc_html__('Are you still there? The form will be cleared in %s seconds.','easy-form-builder'),
			/* translators: F11 phase 2 / F22: visitor */
			"kioskStay" => static fn() => esc_html__('I\'m still here','easy-form-builder'),
			/* translators: F11 phase 2 / F22: visitor */
			"kioskNew" => static fn() => esc_html__('Start a new answer','easy-form-builder'),
			/* translators: F11 phase 2: the form is outside its weekly opening hours. %s: date and time of the next opening */
			"schedHoursM" => static fn() => esc_html__('This form is open at set hours. It opens again on %s.','easy-form-builder'),
			/* translators: F11 phase 2 / F22: visitor */
			"schedHoursNoneM" => static fn() => esc_html__('This form is closed right now.','easy-form-builder'),
			/* translators: F11 phase 2 / F22: visitor */
			"accEmpty" => static fn() => esc_html__('Please fill in this field.','easy-form-builder'),
			/* translators: F11: shown instead of a form that reached its total number of answers */
			"limFullM" => static fn() => esc_html__('This form has reached its limit and no longer accepts answers.','easy-form-builder'),
			/* translators: F11: above a form with a total limit. %s: number of places */
			"limLeft" => static fn() => esc_html__('%s places left','easy-form-builder'),
			/* translators: F11: a person who already sent the form as often as allowed */
			"limReachedM" => static fn() => esc_html__('You have already sent this form.','easy-form-builder'),
			/* translators: F11: per-person limit with a period. %s: date and time */
			"limReachedUntilM" => static fn() => esc_html__('You can send this form again after %s.','easy-form-builder'),
			/* translators: F11: before the form opens. %s: date and time */
			"schedPendingM" => static fn() => esc_html__('This form opens on %s.','easy-form-builder'),
			/* translators: F11: after the form closed. %s: date and time */
			"schedClosedM" => static fn() => esc_html__('This form closed on %s and no longer accepts answers.','easy-form-builder'),
			/* translators: F11: a logged-in user whose role may not use a private form */
			"roleDeniedM" => static fn() => esc_html__('Your account does not have access to this form.','easy-form-builder'),
			/* translators: F11: builder section title (form settings) */
			"accessLimits" => static fn() => esc_html__('Access and limits','easy-form-builder'),
			/* translators: F11: builder label */
			"limTotal" => static fn() => esc_html__('Maximum number of answers','easy-form-builder'),
			/* translators: F11: builder help */
			"limTotalHelp" => static fn() => esc_html__('Empty = no limit. Deleting an answer frees its place.','easy-form-builder'),
			/* translators: F11: builder switch */
			"limShowLeft" => static fn() => esc_html__('Show the number of places left','easy-form-builder'),
			/* translators: F11: builder label */
			"limFullMsg" => static fn() => esc_html__('Message when the form is full','easy-form-builder'),
			/* translators: F11: builder label */
			"limPerUser" => static fn() => esc_html__('Answers per logged-in user','easy-form-builder'),
			/* translators: F11: builder label */
			"limPerIp" => static fn() => esc_html__('Answers per IP address','easy-form-builder'),
			/* translators: F11: builder label */
			"limPerCookie" => static fn() => esc_html__('Answers per browser (cookie)','easy-form-builder'),
			/* translators: F11: builder label */
			"limPerEmail" => static fn() => esc_html__('Answers per email address','easy-form-builder'),
			/* translators: F11: builder label */
			"limEmailField" => static fn() => esc_html__('Email field for this limit','easy-form-builder'),
			/* translators: F11: builder label */
			"limPeriod" => static fn() => esc_html__('Period of the limits','easy-form-builder'),
			/* translators: F11: option of the period */
			"limEver" => static fn() => esc_html__('Ever','easy-form-builder'),
			/* translators: F11: option of the period */
			"limDay" => static fn() => esc_html__('Per day','easy-form-builder'),
			/* translators: F11: option of the period */
			"limWeek" => static fn() => esc_html__('Per week','easy-form-builder'),
			/* translators: F11: option of the period */
			"limMonth" => static fn() => esc_html__('Per month','easy-form-builder'),
			/* translators: F11: option of the period */
			"limYear" => static fn() => esc_html__('Per year','easy-form-builder'),
			/* translators: F11: builder label */
			"limUserMsg" => static fn() => esc_html__('Message when a person reached the limit','easy-form-builder'),
			/* translators: F11: builder button: set the per-person counters of this form to zero */
			"limReset" => static fn() => esc_html__('Reset the counters','easy-form-builder'),
			/* translators: F11: after the reset button */
			"limResetDone" => static fn() => esc_html__('The counters of this form were reset.','easy-form-builder'),
			/* translators: F11: builder warning under the IP limit */
			"limSharedIpWarn" => static fn() => esc_html__('Many people can share one address (office, school, mobile network). A cookie limit is easy to clear.','easy-form-builder'),
			/* translators: F11: save warning */
			"limPlanWarn" => static fn() => esc_html__('Limits per person need Free Plus or Pro; they are not applied on this site now.','easy-form-builder'),
			/* translators: F11: save warning */
			"limIpOffWarn" => static fn() => esc_html__('This form stores no IP addresses, so the limit per IP address is not applied.','easy-form-builder'),
			/* translators: F11: save warning */
			"limEmailFieldWarn" => static fn() => esc_html__('Choose the email field for the limit per email address.','easy-form-builder'),
			/* translators: F11: save warning. %s: number of entries */
			"limTotalReachedWarn" => static fn() => esc_html__('This form already has %s entries, so it is full now.','easy-form-builder'),
			/* translators: F11: builder label */
			"schedOpen" => static fn() => esc_html__('Opens on','easy-form-builder'),
			/* translators: F11: builder label */
			"schedClose" => static fn() => esc_html__('Closes on','easy-form-builder'),
			/* translators: F11: builder label */
			"schedGrace" => static fn() => esc_html__('Minutes still accepted after closing (for pages opened before)','easy-form-builder'),
			/* translators: F11: builder help. %1$s: date and time, %2$s: time zone */
			"schedSiteTime" => static fn() => esc_html__('Site time now: %1$s (%2$s)','easy-form-builder'),
			/* translators: F11: builder and save error */
			"schedOrderErr" => static fn() => esc_html__('The form must close after it opens.','easy-form-builder'),
			/* translators: F11: builder label */
			"schedPendingMsg" => static fn() => esc_html__('Message before the form opens','easy-form-builder'),
			/* translators: F11: builder label */
			"schedClosedMsg" => static fn() => esc_html__('Message after the form closed','easy-form-builder'),
			/* translators: F11: builder label (private form) */
			"allowedRoles" => static fn() => esc_html__('Only these roles (empty = every logged-in user)','easy-form-builder'),
			/* translators: F11: builder label */
			"customCss" => static fn() => esc_html__('Custom CSS for this form','easy-form-builder'),
			/* translators: F11: builder help */
			"customCssHelp" => static fn() => esc_html__('Applies to this form only. :root, html and body mean the form itself.','easy-form-builder'),
			/* translators: F11: builder note */
			"customCssNoPerm" => static fn() => esc_html__('Only users who may post unfiltered HTML can change this CSS.','easy-form-builder'),
			/* translators: F11: builder note, one rule removed. %s: the number */
			"customCssDropped1" => static fn() => esc_html(translate_nooped_plural(self::plural_defs_efb()['customCssDropped'], 1, 'easy-form-builder')),
			/* translators: F11: builder note, several rules removed. %s: the number */
			"customCssDropped" => static fn() => esc_html(translate_nooped_plural(self::plural_defs_efb()['customCssDropped'], 100, 'easy-form-builder')),
			/* translators: F11: builder switch */
			"draftOn" => static fn() => esc_html__('Save and continue later','easy-form-builder'),
			/* translators: F11: builder label */
			"draftDays" => static fn() => esc_html__('Saved answers are kept for (days)','easy-form-builder'),
			/* translators: F11: builder switch */
			"partialOn" => static fn() => esc_html__('Keep partial answers (abandoned forms)','easy-form-builder'),
			/* translators: F11: builder switch */
			"partialNeedContact" => static fn() => esc_html__('Only when an email or mobile number is filled in','easy-form-builder'),
			/* translators: F11: builder label */
			"partialDays" => static fn() => esc_html__('Partial answers are kept for (days)','easy-form-builder'),
			/* translators: F11: builder label */
			"partialConsentMode" => static fn() => esc_html__('How visitors agree','easy-form-builder'),
			/* translators: F11: option */
			"partialConsentBox" => static fn() => esc_html__('A checkbox the visitor ticks','easy-form-builder'),
			/* translators: F11: option */
			"partialConsentNotice" => static fn() => esc_html__('A notice above the form','easy-form-builder'),
			/* translators: F11: tab of the entries list */
			"partialEntries" => static fn() => esc_html__('Partial','easy-form-builder'),
			/* translators: F11: column */
			"partialProgress" => static fn() => esc_html__('Progress','easy-form-builder'),
			/* translators: F11: column */
			"partialStep" => static fn() => esc_html__('Last step','easy-form-builder'),
			/* translators: F11: column */
			"partialContact" => static fn() => esc_html__('Contact','easy-form-builder'),
			/* translators: F11: empty list */
			"partialNone" => static fn() => esc_html__('No partial answers.','easy-form-builder'),
			/* translators: F11: block option */
			"popupMode" => static fn() => esc_html__('Show as a popup','easy-form-builder'),
			/* translators: F11: block option */
			"popupLabel" => static fn() => esc_html__('Popup button text','easy-form-builder'),
			/* translators: F11: block option */
			"popupStyleBtn" => static fn() => esc_html__('Button','easy-form-builder'),
			/* translators: F11: block option */
			"popupStyleLink" => static fn() => esc_html__('Link','easy-form-builder'),
			/* translators: F11: close button of the popup */
			"popupClose" => static fn() => esc_html__('Close','easy-form-builder'),
			/* translators: F11: default text of the button that opens a popup form */
			"popupOpen" => static fn() => esc_html__('Open the form','easy-form-builder'),
			/* translators: F11: button next to Next */
			"draftSave" => static fn() => esc_html__('Save and continue later','easy-form-builder'),
			/* translators: F11: dialog title */
			"draftSaved" => static fn() => esc_html__('Your answers are saved.','easy-form-builder'),
			/* translators: F11: dialog button */
			"draftCopy" => static fn() => esc_html__('Copy link','easy-form-builder'),
			/* translators: F11: dialog field */
			"draftEmail" => static fn() => esc_html__('Email address','easy-form-builder'),
			/* translators: F11: dialog button */
			"draftSendLink" => static fn() => esc_html__('Send link','easy-form-builder'),
			/* translators: F11: dialog message */
			"draftLinkSent" => static fn() => esc_html__('The link was sent.','easy-form-builder'),
			/* translators: F11: dialog. %s: date */
			"draftExpires" => static fn() => esc_html__('This link works until %s.','easy-form-builder'),
			/* translators: F11: dialog */
			"draftNotSaved" => static fn() => esc_html__('Passwords, files, recordings, signatures and payment details are not saved.','easy-form-builder'),
			/* translators: F11: dialog */
			"draftKeepSafe" => static fn() => esc_html__('Anyone with this link can see your saved answers. Keep it private.','easy-form-builder'),
			/* translators: F11: banner after opening a resume link */
			"draftRestored" => static fn() => esc_html__('Your saved answers were restored. Enter files and passwords again.','easy-form-builder'),
			/* translators: F11: banner after opening a resume link (or an offline restore) when some answers could not be shown again; %s: the names of those fields, as a list */
			"draftRestoredSome" => static fn() => esc_html__('Most of your saved answers were restored. Please fill in again: %s. Also enter files and passwords again.','easy-form-builder'),
			/* translators: F11: banner button */
			"draftStartOver" => static fn() => esc_html__('Start over','easy-form-builder'),
			/* translators: F11: resume link expired or wrong */
			"draftInvalid" => static fn() => esc_html__('This link has expired or is not valid.','easy-form-builder'),
			/* translators: F11: saving the answers failed */
			"draftFailed" => static fn() => esc_html__('Your answers could not be saved. Please try again.','easy-form-builder'),
			/* translators: F11: checkbox above the first step */
			"partialConsent" => static fn() => esc_html__('Save my answers before I send them.','easy-form-builder'),
			/* translators: F11: notice above the form */
			"partialNotice" => static fn() => esc_html__('Your answers are saved as you type so the site owner can follow up.','easy-form-builder'),
			/* translators: F11: email subject. %s: form name */
			"resumeLinkSub" => static fn() => esc_html__('Continue your form: %s','easy-form-builder'),
			/* translators: F11: email. %s: date */
			"resumeLinkBody" => static fn() => esc_html__('Use this link to continue the form. It works until %s. If you did not ask for it, ignore this email.','easy-form-builder'),
			/* translators: F11: email button */
			"resumeLinkBtn" => static fn() => esc_html__('Continue the form','easy-form-builder'),
			/* translators: F13: name of the plugin in WordPress' personal data export and erase tools */
			"prvExporterName" => static fn() => esc_html__('Easy Form Builder entries','easy-form-builder'),
			/* translators: F13: section title of a personal data export */
			"prvGroupLabel" => static fn() => esc_html__('Form entries','easy-form-builder'),
			/* translators: F13: section title of a personal data export: emails the plugin sent to the address */
			"prvEmailLog" => static fn() => esc_html__('Email delivery log','easy-form-builder'),
			/* translators: F13: label in the email delivery log export */
			"prvLogTo" => static fn() => esc_html__('Recipient','easy-form-builder'),
			/* translators: F13: label in the email delivery log export */
			"prvLogSubject" => static fn() => esc_html__('Subject','easy-form-builder'),
			/* translators: F13: message after a WordPress erasure request. %s: number of entries */
			"prvRetainedPay" => static fn() => esc_html__('%s payment entries were anonymized and kept for financial records.','easy-form-builder'),
			/* translators: F13: link to WordPress' Tools > Export Personal Data */
			"prvLinkExport" => static fn() => esc_html__('Export personal data','easy-form-builder'),
			/* translators: F13: link to WordPress' Tools > Erase Personal Data */
			"prvLinkErase" => static fn() => esc_html__('Erase personal data','easy-form-builder'),
			/* translators: F13: link to WordPress' Settings > Privacy > Policy guide */
			"prvLinkPolicy" => static fn() => esc_html__('Privacy policy guide','easy-form-builder'),
			/* translators: F13: suggested privacy policy text */
			"prvPolicyIntro" => static fn() => esc_html__('When you submit a form on this site, the answers you enter are sent to us together with the form.','easy-form-builder'),
			/* translators: F13: suggested privacy policy text */
			"prvPolicyStored" => static fn() => esc_html__('We store the answers, the files you upload and the replies exchanged about them, unless a form says that its entries are not stored.','easy-form-builder'),
			/* translators: F13: suggested privacy policy text, when IP addresses are stored */
			"prvPolicyIp" => static fn() => esc_html__('We also store your IP address and the type of your browser.','easy-form-builder'),
			/* translators: F13: suggested privacy policy text, when IP addresses are anonymized */
			"prvPolicyIpAnon" => static fn() => esc_html__('We store your IP address only in anonymized form (its last part removed), and the type of your browser.','easy-form-builder'),
			/* translators: F13: suggested privacy policy text, when IP addresses are not stored */
			"prvPolicyNoIp" => static fn() => esc_html__('We do not store your IP address or your browser.','easy-form-builder'),
			/* translators: F13: suggested privacy policy text. %s: number of days */
			"prvPolicyRetention" => static fn() => esc_html__('Entries are deleted automatically %s days after their last activity.','easy-form-builder'),
			/* translators: F13: suggested privacy policy text, when there is no automatic deletion */
			"prvPolicyForever" => static fn() => esc_html__('Entries are kept until a site administrator deletes them.','easy-form-builder'),
			/* translators: F13: suggested privacy policy text. %s: list of services such as Telegram or Google Sheets */
			"prvPolicyShare" => static fn() => esc_html__('Notifications about your submission are sent by email, and may also be sent to: %s.','easy-form-builder'),
			/* translators: F13: suggested privacy policy text, when reCAPTCHA is configured */
			"prvPolicyCaptcha" => static fn() => esc_html__('Some forms use Google reCAPTCHA to tell people from automated programs; Google\'s privacy policy applies to it.','easy-form-builder'),
			/* translators: F13: suggested privacy policy text about the visitor's rights */
			"prvPolicyRights" => static fn() => esc_html__('You can ask for a copy of the personal data your entries contain, or for its deletion, through this site\'s privacy request.','easy-form-builder'),
			/* translators: PAY00: name of a locked feature in the upgrade dialog */
			"upgFtrPayStyle" => static fn() => esc_html__('Payment button and layout design','easy-form-builder'),
			/* translators: PAY00: name of a locked feature in the upgrade dialog */
			"upgFtrPayDonation" => static fn() => esc_html__('Donation amounts on payments','easy-form-builder'),
			/* translators: PAY00: name of a locked feature in the upgrade dialog */
			"upgFtrPayActions" => static fn() => esc_html__('When payment notifications are sent','easy-form-builder'),
			/* translators: P2-PAY-A: name of a locked feature in the upgrade dialog */
			"upgFtrPayCoupons" => static fn() => esc_html__('Discount codes on payments','easy-form-builder'),
			/* translators: P2-PAY-A: name of a locked feature in the upgrade dialog */
			"upgFtrPayMulti" => static fn() => esc_html__('Several payment gateways on one form','easy-form-builder'),
			/* translators: P2-PAY-A: name of a locked feature in the upgrade dialog */
			"upgFtrPayTaxFees" => static fn() => esc_html__('Tax and fees on payments','easy-form-builder'),
			/* translators: P2-PAY-A: name of a locked feature in the upgrade dialog */
			"upgFtrPayReceipts" => static fn() => esc_html__('Payment receipts','easy-form-builder'),
			/* translators: P2-PAY-A: name of a locked feature in the upgrade dialog */
			"upgFtrPayCsv" => static fn() => esc_html__('Download payments as CSV','easy-form-builder'),
			/* translators: P2-PAY-B: name of a locked feature in the upgrade dialog */
			"upgFtrPayRecurring" => static fn() => esc_html__('Recurring payments (subscriptions)','easy-form-builder'),
			/* translators: PAY00: name of a locked feature in the upgrade dialog */
			"upgFtrPayGateway" => static fn() => esc_html__('Payment gateways','easy-form-builder'),
			/* translators: PAY00: add-on name */
			"mollieTAddon" => static fn() => esc_html__('Mollie payments','easy-form-builder'),
			/* translators: PAY00: add-on name */
			"payplugTAddon" => static fn() => esc_html__('Payplug payments','easy-form-builder'),
			/* translators: PAY00: add-on name */
			"tapTAddon" => static fn() => esc_html__('Tap payments','easy-form-builder'),
			/* translators: PAY00: add-on name */
			"omiseTAddon" => static fn() => esc_html__('Omise payments','easy-form-builder'),
			/* translators: PAY00: add-on name */
			"paytabsTAddon" => static fn() => esc_html__('PayTabs payments','easy-form-builder'),
			/* translators: PAY00: add-on name */
			"paymobTAddon" => static fn() => esc_html__('Paymob payments','easy-form-builder'),
			/* translators: PAY00: add-on name */
			"xenditTAddon" => static fn() => esc_html__('Xendit payments','easy-form-builder'),
			/* translators: F18: name of a locked feature in the upgrade dialog */
			"upgFtrHideDisable" => static fn() => esc_html__('Hidden and disabled fields','easy-form-builder'),
			/* translators: F18: name of a locked feature in the upgrade dialog */
			"upgFtrRequiredMsg" => static fn() => esc_html__('Custom “required” message','easy-form-builder'),
			/* translators: F18: name of a locked feature in the upgrade dialog */
			"upgFtrColors" => static fn() => esc_html__('Custom colors','easy-form-builder'),
			/* translators: F18: name of a locked feature in the upgrade dialog */
			"upgFtrReplyAttach" => static fn() => esc_html__('File attachments in replies','easy-form-builder'),
			/* translators: F18: name of a locked feature in the upgrade dialog */
			"upgFtrSenderEmail" => static fn() => esc_html__('Sender email address','easy-form-builder'),
			/* translators: F18: name of a locked feature in the upgrade dialog */
			"upgFtrEmailCredit" => static fn() => esc_html__('Email without the Easy Form Builder footer','easy-form-builder'),
			/* translators: F18: name of a locked feature in the upgrade dialog */
			"upgFtrBulkRead" => static fn() => esc_html__('Mark selected as read','easy-form-builder'),
			/* translators: F18: name of a locked feature in the upgrade dialog */
			"upgFtrDeleteResponse" => static fn() => esc_html__('Deleting responses','easy-form-builder'),
			/* translators: F18: name of a locked feature in the upgrade dialog */
			"upgFtrPaymentKeys" => static fn() => esc_html__('Payment gateway keys','easy-form-builder'),
			/* translators: F18: name of a locked feature in the upgrade dialog */
			"upgFtrMapKey" => static fn() => esc_html__('Map API key','easy-form-builder'),
			/* translators: F18: name of a locked feature in the upgrade dialog (the payment form template) */
			"upgFtrPaymentForm" => static fn() => esc_html__('Payment form','easy-form-builder'),
			/* translators: F18: name of a locked feature in the upgrade dialog (saving a form that uses them) */
			"upgFtrLockedFields" => static fn() => esc_html__('Advanced fields in this form','easy-form-builder'),
			/* translators: F18: upgrade dialog title. %s: name of the locked feature */
			"upgDialogTitle" => static fn() => esc_html__('Unlock %s','easy-form-builder'),
			/* translators: F18: upgrade dialog title when the feature has no name */
			"upgDialogTitleGeneric" => static fn() => esc_html__('Unlock this feature','easy-form-builder'),
			/* translators: F18: upgrade dialog headline. %s: name of the locked feature */
			"upgInFreePlus" => static fn() => esc_html__('%s is included in Free Plus — free','easy-form-builder'),
			/* translators: F18: upgrade dialog headline without a feature name */
			"upgThisInFreePlus" => static fn() => esc_html__('This feature is included in Free Plus — free','easy-form-builder'),
			/* translators: F18: upgrade dialog headline. %s: name of the locked feature */
			"upgIsPro" => static fn() => esc_html__('%s is a Pro feature','easy-form-builder'),
			/* translators: F18: upgrade dialog headline without a feature name */
			"upgThisIsPro" => static fn() => esc_html__('This is a Pro feature','easy-form-builder'),
			/* translators: F18: stands in for a feature name in the upgrade dialog */
			"upgThisFeature" => static fn() => esc_html__('This feature','easy-form-builder'),
			/* translators: F18: upgrade dialog text for a Free Plus feature */
			"upgFreePlusBody" => static fn() => esc_html__('Free Plus costs nothing. It also unlocks advanced fields, conditional logic, and Stripe and PayPal payments.','easy-form-builder'),
			/* translators: F18: disclosure next to the Activate Free Plus button */
			"upgCreditDisclosure" => static fn() => esc_html__('With Free Plus, pages that show a form also show a small “Powered by Easy Form Builder” credit with a link. You can change your plan at any time in Settings.','easy-form-builder'),
			/* translators: F18: expands a preview of the Free Plus credit */
			"upgCreditWhat" => static fn() => esc_html__('What will appear?','easy-form-builder'),
			/* translators: F18: preview of the credit Free Plus shows under forms; keep it identical to the public credit text */
			"upgCreditPreview" => static fn() => esc_html__('Powered by Easy Form Builder, the best form plugin for WordPress.','easy-form-builder'),
			/* translators: F18: part of the Free Plus disclosure */
			"upgCreditMeta" => static fn() => esc_html__('It also adds page metadata (structured data and an author link) that names Easy Form Builder.','easy-form-builder'),
			/* translators: F18: main button of the upgrade dialog */
			"upgActivateFreePlus" => static fn() => esc_html__('Activate Free Plus','easy-form-builder'),
			/* translators: F18: button text while Free Plus is being activated */
			"upgActivating" => static fn() => esc_html__('Activating…','easy-form-builder'),
			/* translators: F18: button. %s: price per year */
			"upgGetProNoCredit" => static fn() => esc_html__('Get Pro — no credit · %s','easy-form-builder'),
			/* translators: F18: button. %s: price per year */
			"upgGetPro" => static fn() => esc_html__('Get Pro · %s','easy-form-builder'),
			/* translators: F18: closes the upgrade dialog */
			"upgNotNow" => static fn() => esc_html__('Not now','easy-form-builder'),
			/* translators: F18: link to the licence key setting */
			"upgHaveKey" => static fn() => esc_html__('I have a licence key','easy-form-builder'),
			/* translators: F18: upgrade dialog text for a Pro feature */
			"upgProBody" => static fn() => esc_html__('Pro includes every feature and add-on, shows no credit on your pages, and includes support.','easy-form-builder'),
			/* translators: F18: small note in the Pro upgrade dialog */
			"upgNotInFreePlus" => static fn() => esc_html__('Free Plus does not include this.','easy-form-builder'),
			/* translators: F18: %s: name of the locked feature */
			"upgOnFreePlus" => static fn() => esc_html__('Your site uses Free Plus. %s needs Pro.','easy-form-builder'),
			/* translators: F18: headline when the Pro licence lapsed */
			"upgLapsedTitle" => static fn() => esc_html__('Your Pro licence is not active','easy-form-builder'),
			/* translators: F18: %1$s: feature name, %2$s: plan name */
			"upgLapsedBody" => static fn() => esc_html__('%1$s needs %2$s. Renew Pro to get it back, or check your licence key.','easy-form-builder'),
			/* translators: F18: button */
			"upgRenewPro" => static fn() => esc_html__('Renew Pro','easy-form-builder'),
			/* translators: F18: button */
			"upgCheckLicence" => static fn() => esc_html__('Check licence','easy-form-builder'),
			/* translators: F18: button for a lapsed Pro licence */
			"upgUseFreePlus" => static fn() => esc_html__('Use Free Plus instead','easy-form-builder'),
			/* translators: F18: warning before switching a lapsed Pro site to Free Plus */
			"upgRemovesKey" => static fn() => esc_html__('This also removes the stored licence key from this site. You can enter it again later.','easy-form-builder'),
			/* translators: F18: button */
			"upgSwitchFreePlus" => static fn() => esc_html__('Switch to Free Plus','easy-form-builder'),
			/* translators: F18: button */
			"upgBack" => static fn() => esc_html__('Back','easy-form-builder'),
			/* translators: F18: %d: number of steps */
			"upgStepsTitle" => static fn() => esc_html__('Free allows up to %d steps per form','easy-form-builder'),
			/* translators: F18: upgrade dialog text for the step limit */
			"upgStepsBody" => static fn() => esc_html__('Free Plus and Pro allow unlimited steps.','easy-form-builder'),
			/* translators: F18: %1$d: number, %2$s: what is limited (rules, conditions) */
			"upgLimitTitle" => static fn() => esc_html__('Free Plus allows up to %1$d %2$s per form','easy-form-builder'),
			/* translators: F18: upgrade dialog for a user who may not change the plan */
			"upgAskAdmin" => static fn() => esc_html__('Only a site administrator can change the plan. Ask them to activate Free Plus (free) or Pro.','easy-form-builder'),
			/* translators: F18: headline after activation */
			"upgFreePlusOn" => static fn() => esc_html__('Free Plus is on','easy-form-builder'),
			/* translators: F18: %s: feature name */
			"upgAddonNeeded" => static fn() => esc_html__('%s needs an add-on','easy-form-builder'),
			/* translators: F18: %s: add-on name */
			"upgAddonNext" => static fn() => esc_html__('One more step: install the %s add-on.','easy-form-builder'),
			/* translators: F18: button. %s: add-on name */
			"upgInstallAddon" => static fn() => esc_html__('Install %s','easy-form-builder'),
			/* translators: F18: notice after activation. %s: feature name */
			"upgReadyToast" => static fn() => esc_html__('Free Plus is on. %s is ready.','easy-form-builder'),
			/* translators: F18: %s: the server's message */
			"upgFailed" => static fn() => esc_html__('Free Plus could not be activated. %s','easy-form-builder'),
			/* translators: F18: button */
			"upgTryAgain" => static fn() => esc_html__('Try again','easy-form-builder'),
			/* translators: F18: error in the upgrade dialog */
			"upgSessionExpired" => static fn() => esc_html__('Your session has expired. Save your work and reload the page.','easy-form-builder'),
			/* translators: F18: for screen readers, after a link that opens a new tab */
			"upgNewTab" => static fn() => esc_html__('(opens in a new tab)','easy-form-builder'),
			/* translators: F18: shown when a script, not a person, pressed the button */
			"upgNeedsClick" => static fn() => esc_html__('Free Plus can only be activated by a click on this button.','easy-form-builder'),
			/* translators: F18: short note next to a locked control */
			"upgTipFreePlus" => static fn() => esc_html__('Included in Free Plus (free)','easy-form-builder'),
			/* translators: F18: short note next to a locked control */
			"upgTipPro" => static fn() => esc_html__('Pro feature','easy-form-builder'),
			/* translators: F18: opens the upgrade dialog from the short note */
			"upgSeeOptions" => static fn() => esc_html__('See options','easy-form-builder'),
			/* translators: F18: shown before a reload when the page could not be redrawn after a plan change */
			"upgReloading" => static fn() => esc_html__('To finish, the page reloads now.','easy-form-builder'),
			/* translators: F18: in the upgrade dialog when a form with locked fields is saved. %s: the field names */
			"upgLockedFieldsList" => static fn() => esc_html__('This form uses: %s.','easy-form-builder'),
			/* translators: F18: after upgLockedFieldsList, for a user who does not want another plan. Empty on a screen whose language pack does not have it yet. */
			"upgLockedFieldsSkip" => static fn() => emsfb_phrase_or_existing_efb(esc_html__('Without these fields, the form can be saved on your current plan.','easy-form-builder'), 'Without these fields, the form can be saved on your current plan.', array(''), ''),
			/* translators: F18: on the public page, only for a user who can change the plan, in place of a locked field */
			"upgAdminFieldNote" => static fn() => esc_html__('Visitors see this field once Free Plus or Pro is active.','easy-form-builder'),
			/* translators: F18: link after upgAdminFieldNote; opens the upgrade dialog in the form builder */
			"upgAdminFieldLink" => static fn() => esc_html__('Activate it in the form builder','easy-form-builder'),
			"sms_noti" => static fn() => esc_html__('SMS Notifications','easy-form-builder'),
			"sms_dnoti" => static fn() => esc_html__('Enter the administrators’ mobile numbers to receive SMS notifications, such as alerts or new messages.','easy-form-builder'),
			"sms_ndnoti" => static fn() => esc_html__('All SMS notifications sent by Easy Form Builder will be delivered to the numbers entered here.','easy-form-builder'),
			"emlc" => static fn() => esc_html__('Choose Email notification content','easy-form-builder'),
			"emlacl" => static fn() => esc_html__('Send email with confirmation code and link','easy-form-builder'),
			"emlml" => static fn() => esc_html__('Send email with submitted form content and link','easy-form-builder'),
			"msgemlmp" => static fn() => esc_html__('To view the map and selected points, simply click here to navigate to the received message page','easy-form-builder'),

			"sms" => static fn() => esc_html__('SMS','easy-form-builder'),
			"documentation" => static fn() => esc_html__('Documentation','easy-form-builder'),
			"esmsno" => static fn() => esc_html__('Enable SMS notifications','easy-form-builder'),
			"etelegramno" => static fn() => esc_html__('Enable Telegram notifications','easy-form-builder'),
			"telegram" => static fn() => esc_html__('Telegram','easy-form-builder'),
			"payPalTAddon" => static fn() => esc_html__('PayPal Payment Add-on','easy-form-builder'),
			"payPalDAddon" => $state  &&  isset($ac->text->payPaleDAddon) ? $ac->text->payPaleDAddon : esc_html__('The PayPal add-on for Easy Form Builder enables you to integrate your WordPress site with PayPal for payment processing, donations, and online orders.','easy-form-builder'),
			"file_cstm" => static fn() => esc_html__('Acceptable file types','easy-form-builder'),
			"cstm_rd" => static fn() => esc_html__('Customized Ordering','easy-form-builder'),
			"maxfs" => static fn() => esc_html__('Max File Size','easy-form-builder'),
			"recStart" => static fn() => esc_html__('Start Recording','easy-form-builder'),
			"recStop" => static fn() => esc_html__('Stop','easy-form-builder'),
			"recPause" => static fn() => esc_html__('Pause','easy-form-builder'),
			"recResume" => static fn() => esc_html__('Resume','easy-form-builder'),
			"recRedo" => static fn() => esc_html__('Re-record','easy-form-builder'),
			"recPlay" => static fn() => esc_html__('Play','easy-form-builder'),
			"recReady" => static fn() => esc_html__('Ready to record','easy-form-builder'),
			"recRecording" => static fn() => esc_html__('Recording…','easy-form-builder'),
			"recPaused" => static fn() => esc_html__('Paused','easy-form-builder'),
			"recReadyToSubmit" => static fn() => esc_html__('Recording ready.','easy-form-builder'),
			"recUpload" => static fn() => esc_html__('Upload','easy-form-builder'),
			"recUploading" => static fn() => esc_html__('Uploading recording…','easy-form-builder'),
			"recUploaded" => static fn() => esc_html__('Recording uploaded.','easy-form-builder'),
			"recUploadFailed" => static fn() => esc_html__('The recording could not be uploaded. Please try again.','easy-form-builder'),
			"recUploadOffline" => static fn() => esc_html__('You are offline. Please reconnect and upload the recording again.','easy-form-builder'),
			"recUploadUnavailable" => static fn() => esc_html__('Uploading is not available right now. Please try again.','easy-form-builder'),
			"recNoFile" => static fn() => esc_html__('No recording is ready to upload.','easy-form-builder'),
			"recFileTooLarge" => static fn() => esc_html__('The recording is larger than the allowed file size.','easy-form-builder'),
			"recInvalidFile" => static fn() => esc_html__('This recording format is not allowed.','easy-form-builder'),
			"recDurationExceeded" => static fn() => esc_html__('The recording is longer than the allowed duration.','easy-form-builder'),
			"recQuality" => static fn() => esc_html__('Recording Quality','easy-form-builder'),
			"recDuration" => static fn() => esc_html__('Max Duration (seconds)','easy-form-builder'),
			"recQualityLow" => static fn() => esc_html__('Low','easy-form-builder'),
			"recQualityStandard" => static fn() => esc_html__('Standard','easy-form-builder'),
			"recQualityHigh" => static fn() => esc_html__('High','easy-form-builder'),
			"recQuality480" => static fn() => esc_html__('480p','easy-form-builder'),
			"recQuality720" => static fn() => esc_html__('720p (HD)','easy-form-builder'),
			"recQuality1080" => static fn() => esc_html__('1080p (Full HD)','easy-form-builder'),
			"recPermissionDenied" => static fn() => esc_html__('Permission to access your microphone/camera/screen was denied.','easy-form-builder'),
			"recNotSupported" => static fn() => esc_html__('Your browser does not support this recording feature.','easy-form-builder'),
			"recMaxDurationReached" => static fn() => esc_html__('Maximum recording duration reached.','easy-form-builder'),
			/* translators: Watermark label shown over the video/screen recorder preview frame */
			"recWatermark" => static fn() => esc_html__('Made by Easy Form Builder','easy-form-builder'),
			"recTapToStart" => static fn() => esc_html__('Tap to start recording','easy-form-builder'),
			/* translators: Button title: download a local copy of the recording */
			"recDownload" => static fn() => esc_html__('Download recording','easy-form-builder'),
			/* translators: Shown when the page is served over plain HTTP so browsers block mic/camera/screen APIs */
			"recNeedsHttps" => static fn() => esc_html__('Recording requires a secure (HTTPS) connection. Please ask the site administrator to enable HTTPS on this host.','easy-form-builder'),
			/* translators: Shown for the screen recorder on browsers without getDisplayMedia (practically all mobile browsers) */
			"recScreenNotSupported" => static fn() => esc_html__('Screen recording is not supported on this device or browser (most mobile browsers do not allow it). Please open the form in a desktop browser such as Chrome, Edge or Firefox.','easy-form-builder'),
			/* translators: Setting label: get-ready countdown shown before recording starts */
			"recCountdown" => static fn() => esc_html__('Countdown before recording','easy-form-builder'),
			/* translators: Setting label: which phone camera the video recorder opens with */
			"recFacing" => static fn() => esc_html__('Default camera (mobile)','easy-form-builder'),
			"recFacingFront" => static fn() => esc_html__('Front (selfie)','easy-form-builder'),
			"recFacingBack" => static fn() => esc_html__('Back (environment)','easy-form-builder'),
			/* translators: Setting label: mirror the live camera preview (recorded file stays unmirrored) */
			"recMirror" => static fn() => esc_html__('Mirror the live preview','easy-form-builder'),
			/* translators: Setting label: microphone noise suppression / echo cancellation */
			"recNoise" => static fn() => esc_html__('Noise suppression & echo cancellation','easy-form-builder'),
			/* translators: Setting label: show the watermark overlay on the recorder preview */
			"recShowWatermark" => static fn() => esc_html__('Show watermark on the preview','easy-form-builder'),
			/* translators: Setting label: let the visitor download a copy of their recording */
			"recAllowDownload" => static fn() => esc_html__('Let the user download a copy of the recording','easy-form-builder'),
			/* translators: %s = megabytes. Hint under the max file size setting showing the hosting upload limit */
			"hostUploadLimit" => static fn() => esc_html__('Your hosting accepts uploads up to %s MB.','easy-form-builder'),
			/* translators: %s = megabytes. Warning when the configured size exceeds the hosting upload limit */
			"hostUploadLimitOver" => static fn() => esc_html__('This is larger than the hosting upload limit (%s MB); uploads will fail.','easy-form-builder'),
			"cityList" => static fn() => esc_html__('Cities Drop-Down','easy-form-builder'),
			"elan" => static fn() => esc_html__('English language','easy-form-builder'),
			"nlan" => static fn() => esc_html__('National language','easy-form-builder'),
			"stsd" => static fn() => esc_html__('Select display language','easy-form-builder'),

			"rnfn" => static fn() => esc_html__('Rename the file name','easy-form-builder'),
			"conlog" => static fn() => esc_html__('Conditional logic','easy-form-builder'),
			"fil" => static fn() => esc_html__('Form is loading','easy-form-builder'),
			"stf" => static fn() => esc_html__('Submitting the form','easy-form-builder'),
			"address_line" => $state  &&  isset($ac->text->address_line ) ? $ac->text->address_line  : esc_html__('Address','easy-form-builder'),
			"postalcode" => $state  &&  isset($ac->text->postalcode ) ? $ac->text->postalcode  : esc_html__('Postal Code','easy-form-builder'),
			"vmgs" => $state  &&  isset($ac->text->vmgs ) ? $ac->text->vmgs  : esc_html__('View message and reply','easy-form-builder'),
			"prcfld" => static fn() => esc_html__('Price field','easy-form-builder'),
			"ttlprc" => static fn() => esc_html__('Total price','easy-form-builder'),
			"total" => static fn() => esc_html__('Total','easy-form-builder'),
			"mlsbjt" => static fn() => esc_html__('Email Subject','easy-form-builder'),
			"frmtype" => static fn() => esc_html__('Form type','easy-form-builder'),
			"loadingType" => static fn() => esc_html__('Loading Animation','easy-form-builder'),
			"loadingColor" => static fn() => esc_html__('Loading Color','easy-form-builder'),
			"dots" => static fn() => esc_html__('Dots','easy-form-builder'),
			"spinner" => static fn() => esc_html__('Spinner','easy-form-builder'),
			"pulse" => static fn() => esc_html__('Pulse','easy-form-builder'),
			"bars" => static fn() => esc_html__('Bars','easy-form-builder'),
			"ripple" => static fn() => esc_html__('Ripple','easy-form-builder'),
			"bounce" => static fn() => esc_html__('Bounce','easy-form-builder'),
			"orbit" => static fn() => esc_html__('Orbit','easy-form-builder'),
			"wave" => static fn() => esc_html__('Wave','easy-form-builder'),
			"hourglass" => static fn() => esc_html__('Hourglass','easy-form-builder'),

			/* translators: Dashboard widget — card label: %s is replaced with the word 'Page' at runtime. Example: "Page views" */
			"dwVisits" => static fn() => esc_html__('%s views','easy-form-builder'),
			/* translators: Dashboard widget — card label: number of form submissions */
			"dwSubmissions" => static fn() => esc_html__('Submissions','easy-form-builder'),
			/* translators: Generic noun used in labels like "%s Views". Example: "Page" */
			"page" => static fn() => esc_html__('Page','easy-form-builder'),
			/* translators: Dashboard widget card label. Example: "Emails sent" */
			"dwEmailsSent" => static fn() => esc_html__('Emails sent','easy-form-builder'),
			/* translators: Dashboard widget — card label: %s is replaced with the word 'Email' at runtime. Example: "Email Failures" */
			"dwEmailsFailed" => static fn() => esc_html__('%s Failures','easy-form-builder'),
			/* translators: Dashboard widget — panel title: %s is replaced with the word 'Email' at runtime. Example: "Email Error Log" */
			"dwEmailErrors" => static fn() => esc_html__('%s Error Log','easy-form-builder'),
			/* translators: Dashboard widget — table column header: recipient email address */
			"dwRecipient" => static fn() => esc_html__('Recipient','easy-form-builder'),
			/* translators: Dashboard widget — table column header: %s is replaced with the word 'Error' at runtime. Example: "Error Details" */
			"dwErrorDetail" => static fn() => esc_html__('%s Details','easy-form-builder'),
			/* translators: Dashboard widget — shown when there is no data to display */
			"dwNoData" => static fn() => esc_html__('No data available for this period','easy-form-builder'),
			"fernvtf" => static fn() => esc_html__('The entered data does not match the form type. If you are an admin, please review the form type.','easy-form-builder'),
			"fetf" => static fn() => esc_html__('Error: Please ensure there is only one form per page.','easy-form-builder'),
			"actvtcmsg" => static fn() => esc_html__('Your activation code has been verified. Enjoy all Pro features of Easy Form Builder.','easy-form-builder'),

			/* translators: %s is the confirmation code */
			"msgdml" => static fn() => esc_html__('The confirmation code for this message is %s. By clicking the button below, you will be able to track messages and view received responses. If needed, you can also send a new reply.','easy-form-builder'),

			/* translators: %1$s and %2$s are opening and closing link tags for documentation */
			"msgnml" => static fn() => esc_html__('To explore the full functionality and settings of Easy Form Builder, including email configurations, form creation options, and other features, simply delve into our %1$s documentation %2$s .','easy-form-builder'),

			"rspcon" => static fn() => esc_html__('Responses & Confirmation','easy-form-builder'),

			/* translators: %1$s, %2$s, %3$s, %4$s are opening and closing link tags for help resources */
			"mlntip" => static fn() => esc_html__('Test emails may land in your spam folder. If emails are not delivered, this is usually related to your hosting or email server settings. %1$sLearn how to fix email delivery issues%2$s or %3$scontact Easy Form Builder support%4$s.','easy-form-builder'),
			"from" => static fn() => esc_html__('From Address','easy-form-builder'),
			"msgfml" => static fn() => esc_html__('Make sure this email address matches the one configured in your SMTP settings to prevent email delivery issues.','easy-form-builder'),
			"prsm" => static fn() => esc_html__('To preview the form, you need to save the built form and try again.','easy-form-builder'),
			"nsrf" => static fn() => esc_html__('No selected rows found.','easy-form-builder'),
			"spprt" => static fn() => esc_html__('Support','easy-form-builder'),
			"mread" => static fn() => esc_html__('Mark as Read','easy-form-builder'),
			"admines" => static fn() => esc_html__('Require admin login to view responses','easy-form-builder'),
			"devMode" => static fn() => esc_html__('Development Mode (Sandbox)','easy-form-builder'),
			"devModeDesc" => static fn() => esc_html__('When enabled, uses sandbox/demo servers for PayPal and other services. Disable for production.','easy-form-builder'),
			"devModeWarn" => static fn() => esc_html__('After changing the Development Mode (Sandbox) option, save the settings, then deactivate and reactivate Easy Form Builder plugin from the Plugins page for the changes to take effect.','easy-form-builder'),

			/* translators: %1$s and %2$s are opening and closing link tags for terms and conditions */
			"trmcn" => static fn() => esc_html__('I have read and agree to %1$sthe terms and conditions%2$s','easy-form-builder'),
			"trmCheckbox" => static fn() => esc_html__('Terms','easy-form-builder'),
			"prvnt" => static fn() => esc_html__('Preview in new tab','easy-form-builder'),
			"mxdt" => static fn() => esc_html__('Maximum date','easy-form-builder'),
			"mindt" => static fn() => esc_html__('Minimum date','easy-form-builder'),

			/* translators: %s is the list of valid file formats */
			"ivf" => static fn() => esc_html__('Valid formats: %s','easy-form-builder'),
			"zoom" => static fn() => esc_html__('Zoom','easy-form-builder'),
			/* translators: Leaflet.js (leafletjs.com) is a mapping library; "Address & Postal" is the name of an Easy Form Builder add-on */
			"lpds" => static fn() => esc_html__('To enable the Location Picker field, the Address & Postal add-on loads Leaflet.js from its own files — only on pages where this feature is used. The map tiles come from OpenStreetMap.','easy-form-builder'),
			"elpo" => static fn() => esc_html__('Enable Location Picker in Easy Form Builder','easy-form-builder'),
			"jqinl" => static fn() => esc_html__('Easy Form Builder cannot display the form because jQuery is not properly loaded. This issue might be due to incorrect jQuery invocation by another plugin or the current website theme.','easy-form-builder'),

			"tlgmAddon" => static fn() => esc_html__('Telegram Notification Add-on','easy-form-builder'),
			"tlgmDAddon" => static fn() => esc_html__('The Telegram notification add-on lets you get notifications on your Telegram app whenever you receive new messages or responses','easy-form-builder'),
			"eln" => static fn() => esc_html__('Enter a location name','easy-form-builder'),

			/* translators: %1$s is the plugin name, %2$s and %3$s are opening and closing link tags for support */
			"alns" => static fn() => esc_html__('The %1$s pages are currently unavailable. It looks like another plugin is causing a conflict with %1$s . To fix this issue, %2$s contact %1$s support %3$s for assistance or try disabling your plugins one at a time to identify the one causing the conflict.','easy-form-builder'),

			"settings" => static fn() => esc_html__('Settings','easy-form-builder'),
			"emlcc" => static fn() => esc_html__('Send email with submitted form content only','easy-form-builder'),
			"copied" => static fn() => /* translators: %s: what was copied */ esc_html__('%s copied!','easy-form-builder'),
			"srvnrsp" => static fn() => esc_html__('The website is not responding; please refresh and try again—saving or submitting is not available until it is restored.','easy-form-builder'),

			"sxnlex" => static fn() => esc_html__('Your session has expired or is no longer valid. Please refresh the page to continue.','easy-form-builder'),
			"uraatn" => static fn() => esc_html__('Your account has been successfully activated. You can now log in and get started!','easy-form-builder'),
			/* translators: Success message indicating completion */
			"yad" => static fn() => esc_html__('You\'re all done','easy-form-builder'),
			"servpss" => static fn() => esc_html__('Enter your email to reset your password','easy-form-builder'),
			"imvpwsy" => static fn() => esc_html__('If your email is valid, a password reset link has been sent to your email address.','easy-form-builder'),
			/* translators: %s is the feature name being enabled (e.g., SMS, Email, Auto-Populate) */
			"enbl" => static fn() => esc_html__('Enable %s','easy-form-builder'),
			"atfll" => static fn() => esc_html__('Auto-Populate','easy-form-builder'),
			"atflldm" => static fn() => esc_html__('Auto-populate from previously submitted forms','easy-form-builder'),
			"atflltm" => static fn() => esc_html__('Enable Auto-Populate to automatically populate this field','easy-form-builder'),
			"atfllApiActive" => static fn() => esc_html__('API Auto-Populate Integration is Active','easy-form-builder'),
			"atfllApiActiveDesc" => static fn() => esc_html__('This form uses External API Auto-Populate. To configure settings, go to','easy-form-builder'),
			"atfllApiLink" => static fn() => esc_html__('Auto-Populate Integrations','easy-form-builder'),

			"selectFormTitle" => static fn() => esc_html__('Select Form', 'easy-form-builder'),
			"targetForm" => static fn() => esc_html__('Target Form', 'easy-form-builder'),
			"selectForm" => static fn() => esc_html__('Select a Form', 'easy-form-builder'),
			"targetFormHelp" => static fn() => esc_html__('Select the form that will receive data from the API', 'easy-form-builder'),
			"searchFieldsTitle" => static fn() => esc_html__('Search Fields (Trigger Fields)', 'easy-form-builder'),
			"selectFormFirst" => static fn() => esc_html__('Please select a form first', 'easy-form-builder'),
			"targetFieldsTitle" => static fn() => esc_html__('Target Fields (Fields to Fill)', 'easy-form-builder'),
			"targetFieldsInfo" => static fn() => esc_html__('Map API response fields to form fields. The API data will automatically fill these fields.', 'easy-form-builder'),
			"noFieldsFound" => static fn() => esc_html__('No fillable fields found in this form', 'easy-form-builder'),
			"atfllFieldSingular" => static fn() => esc_html(translate_nooped_plural(self::plural_defs_efb()['atfllField'], 1, 'easy-form-builder')),
			"atfllFieldPlural" => static fn() => esc_html(translate_nooped_plural(self::plural_defs_efb()['atfllField'], 100, 'easy-form-builder')),
			"apiFieldName" => static fn() => esc_html__('API Field Name', 'easy-form-builder'),
			"formFieldSelect" => static fn() => esc_html__('Form Field', 'easy-form-builder'),
			"selectField" => static fn() => esc_html__('Select Field', 'easy-form-builder'),
			"cacheSettings" => static fn() => esc_html__('Cache Settings', 'easy-form-builder'),
			"cacheHelp" => static fn() => esc_html__('Cache API responses to improve performance', 'easy-form-builder'),
			"externalApi" => static fn() => esc_html__('External API Connections', 'easy-form-builder'),
			"addNewApi" => static fn() => esc_html__('Add API Connection', 'easy-form-builder'),
			/* translators: %s is the file type (e.g., Image, Document, ZIP, JPEG PNG ...) */
			"uplsf" => static fn() => esc_html__('Upload the %s file','easy-form-builder'),
			"csv" => static fn() => esc_html__('CSV','easy-form-builder'),
			/* translators: Dataset = collection of data/information */
			"datas" => static fn() => esc_html__('Dataset','easy-form-builder'),
			/* translators: %s is the action or process that was successfully completed */
			"tshbc" => static fn() => esc_html__('The %s has been successfully completed','easy-form-builder'),
			"rename" => static fn() => esc_html__('Rename','easy-form-builder'),
			"source" => static fn() => esc_html__('Source','easy-form-builder'),
			/* translators: %s is the item that was not found (e.g., File, Form, Response) */
			"snotfound" => static fn() => esc_html__('%s not found','easy-form-builder'),
			/* translators: %s is the location name of places or cities */
			"slocation" => static fn() => esc_html__('%s Location','easy-form-builder'),
			"installation" => static fn() => esc_html__('installation','easy-form-builder'),
			/* translators: %s is the label name of field that must be filled correctly (e.g., Email, Password) */
			"sfmcfop" => static fn() => esc_html__('The %s field must be correctly filled out to proceed.','easy-form-builder'),
			"fform" => static fn() => esc_html__('Submitted Form','easy-form-builder'),
			"paymentNcaptcha" => static fn() => esc_html__('You can\'t add reCAPTCHA to payment forms.','easy-form-builder'),

			/* translators: %s is the feature name */
			"lmavt" => static fn() => esc_html__('Learn more about %s or watch the video tutorial.','easy-form-builder'),

			"lrnmrs" => static fn() => /* translators: %s: what to learn more about (may be empty) */ esc_html__('Learn more %s','easy-form-builder'),

			"grecaptcha" => static fn() => esc_html__('Google reCAPTCHA','easy-form-builder'),

			/* translators: the builder, after a sentence that says why a save did not work (an error of the host, a sign-in that ended). "this browser" = the one the owner uses now */
			"saveKept" => static fn() => emsfb_phrase_or_existing_efb(esc_html__('Your form is not lost: it is kept in this browser until it is saved.','easy-form-builder'), 'Your form is not lost: it is kept in this browser until it is saved.', array(array(esc_html__('The connection was interrupted, but don\'t worry—your edits are safely stored in your browser. Refresh the page to continue working.','easy-form-builder'), esc_html('The connection was interrupted, but don\'t worry—your edits are safely stored in your browser. Refresh the page to continue working.'))), '%s'),
			/* translators: the builder, a save the host cannot take. %1$s: size of this form in MB, %2$s: the host's limit in MB; post_max_size is the name of the setting and stays as it is */
			"saveOverHost" => static fn() => esc_html__('This form needs %1$s MB, but your hosting accepts only %2$s MB in one request. Ask your hosting to raise post_max_size, then save again.','easy-form-builder'),
			"srvnsave" => static fn() => esc_html__('The connection was interrupted, but don\'t worry—your edits are safely stored in your browser. Refresh the page to continue working.','easy-form-builder'),

			"rasfmb" => static fn() => esc_html__('There is an auto-saved version of the form available. Do you want to restore it?','easy-form-builder'),
			"smsWPN" => static fn() => esc_html__('SMS notification could not be sent. Check if the SMS plugin is installed and configured properly.','easy-form-builder'),
			/* translators: %1$s and %2$s are HTML tags for formatting the success message */
			"msgSndBut" => static fn() => esc_html__('Your request was completed successfully. %1$s %2$s', 'easy-form-builder'),
			"paypal" => static fn() => esc_html__('PayPal','easy-form-builder'),
			/* translators: %1$s is the payment service name (e.g., Stripe, PayPal), %2$s is the key type (e.g., API, Public) */
			"ufinyf" => static fn() => esc_html__('To use %1$s features in your forms, you need to get your %2$s keys.','easy-form-builder'),
			"payment" => static fn() => esc_html__('Payment','easy-form-builder'),
			/* translators: %s: Add-on name */
			"INAddonMsg" => static fn() => esc_html__('Go to the add-ons page in the Easy Form Builder plugin, install the %s add-on, and try again.','easy-form-builder'),
			/* translators: %s: Payment add-on name */
			"IMAddonPMsg" => static fn() => esc_html__('To create a payment form to collect online payments, install a payment add-on such as the %s Add-on first.', 'easy-form-builder'),
			"activated" => static fn() => esc_html__('Activated','easy-form-builder'),
			"thank" => static fn() => esc_html__('Thank','easy-form-builder'),

			/* translators: %1$s is the field name, %2$s is the minimum character count */
			"ptrnMmm_" => static fn() => esc_html__('The value of the %1$s field does not match the pattern and must be at least %2$s characters.','easy-form-builder'),
			/* translators: %1$s is the field name, %2$s is the maximum character count */
			"ptrnMmx_" => static fn() => esc_html__('The value of the %1$s field does not match the pattern and must be at most %2$s characters.','easy-form-builder'),
			/* translators: %s is the field name[Label name of the field] */
			"mnvvXXX_" => static fn() => esc_html__('Please enter valid value for the %s field.','easy-form-builder'),
			/* translators: %s is the list name */
			"list_" => static fn() => esc_html__('%s list','easy-form-builder'),
			/* translators: %s is the file size in MB */
			"fSiz_l_dy_" => static fn() => esc_html__('The uploaded file exceeds the allowable limit of %s MB.','easy-form-builder'),
			/* translators: %s is the file size in MB */
			"fSiz_s_dy_" => static fn() => esc_html__('The uploaded file is below the required minimum size of %s MB.','easy-form-builder'),
			/* translators: %s is the tab name of the settings in the panel Easy Form Builder */
			"msgchckvt_" => static fn() => esc_html__('Review the entered values in the %s tab. This message appeared because an error was detected.','easy-form-builder'),
			/* translators: %s is the item being duplicated (e.g., form, field) */
			"ausdup_" => static fn() => esc_html__('Are you sure you want to duplicate the "%s" ?','easy-form-builder'),
			/* translators: %s is the option name */
			"bkXpM_" => static fn() => esc_html__('We are sorry, the booking time for the %s option has expired. Please choose from the other available options.','easy-form-builder'),
			/* translators: %s is the option name */
			"bkFlM_" => static fn() => esc_html__('We are sorry, the %s option is currently at full capacity. Please choose from the other available options.','easy-form-builder'),
			/* translators: %s is the payment add-on name like Stripe and Paypal */
			"sSTAddon" => static fn() => esc_html__('%s Payment Add-on','easy-form-builder'),
			/* translators: Activation code = license key. */
			'activationCode' => $state  &&  isset($ac->text->activationCode) ? $ac->text->activationCode : esc_html__('Activation Code','easy-form-builder'),

			/* translators: Message indicating a feature is available in Free Plus or Pro versions */
			'thisFeatureAvailableFreePlusPro' => $state && isset($ac->text->thisFeatureAvailableFreePlusPro) ? $ac->text->thisFeatureAvailableFreePlusPro : esc_html__('Want to use this feature? It is included in Free Plus and Pro plans.','easy-form-builder'),

			/* translators: Button text for Free Plus Guide  (link to https://easyformbuilder.com/document/easy-form-builder-free-plus-activation-guide/) */
			'freePlusActivation' => $state && isset($ac->text->freePlusActivation) ? $ac->text->freePlusActivation : esc_html__('Free Plus Guide','easy-form-builder'),

			/* translators: Headline of the upgrade dialog when the locked item is Pro-only. */
			'proFeatureTitle' => $state && isset($ac->text->proFeatureTitle) ? $ac->text->proFeatureTitle : esc_html__('A Pro version feature','easy-form-builder'),
			/* translators: Headline of the same dialog when Free Plus also unlocks the item. */
			'freePlusUnlocksThis' => $state && isset($ac->text->freePlusUnlocksThis) ? $ac->text->freePlusUnlocksThis : esc_html__('Free Plus unlocks this too','easy-form-builder'),
			/* translators: One-line description of the Free Plus plan, in the two-plan comparison. */
			'planFreePlusDesc' => $state && isset($ac->text->planFreePlusDesc) ? $ac->text->planFreePlusDesc : esc_html__('Unlocked by a free activation, which is enough for this feature.','easy-form-builder'),
			/* translators: One-line description of the Pro plan, in the two-plan comparison. */
			'planProDesc' => $state && isset($ac->text->planProDesc) ? $ac->text->planProDesc : esc_html__('Every feature, with no limits, and support included.','easy-form-builder'),


			/* translators: Search Results - header for search results */
			'searchResults' => $state && isset($ac->text->searchResults) ? $ac->text->searchResults : esc_html__('Search Results','easy-form-builder'),


			/* translators: Single result text */
			'result' => $state && isset($ac->text->result) ? $ac->text->result : esc_html__('result','easy-form-builder'),

			/* translators: Multiple results text */
			'results' => $state && isset($ac->text->results) ? $ac->text->results : esc_html__('results','easy-form-builder'),

			/* translators: No results found message */
			'noResultsFound' => $state && isset($ac->text->noResultsFound) ? $ac->text->noResultsFound : esc_html__('No results found for:','easy-form-builder'),



			/* translators: Template for found results text with placeholders - %1$s is result count, %2$s is result/results text */
			'foundResultsText' => $state && isset($ac->text->foundResultsText) ? $ac->text->foundResultsText : esc_html__('Found %1$s %2$s for','easy-form-builder'),

			/* translators: Session Duration = title for nonce/session expiration settings */
			"sessionDuration" => static fn() => esc_html__('Session Duration','easy-form-builder'),


			/* translators: Session Duration Description = explanation of session duration setting */
			"sessionDurationDesc" => static fn() => esc_html__('Set how long form security tokens remain valid. Longer durations provide better user experience but may reduce security.','easy-form-builder'),

			/* translators: %s Day = singular form for day count in session duration (e.g., "1 Day") */
			"sessionDurationDay" => static fn() => esc_html__('%s Day','easy-form-builder'),

			/* translators: %s Days = plural form for day count in session duration (e.g., "2 Days") */
			"sessionDurationDays" => static fn() => esc_html__('%s Days','easy-form-builder'),

			/* translators: Select Duration = placeholder text for session duration dropdown */
			"selectDuration" => static fn() => esc_html__('Select Duration','easy-form-builder'),

			/* translators: %s is the feature name (e.g., Confirmation Code) */
			"trackCodeStyleDesc" => static fn() => esc_html__('Choose the style for the %s.','easy-form-builder'),

			/* translators: %1$s + %2$s = pattern for composing code option labels like "Date + Random Numbers" */
			"trackCodeDatePlus" => static fn() => esc_html__('%1$s + %2$s','easy-form-builder'),

			/* translators: %1$s %2$s & %3$s = pattern for composing labels like "Local Letters & Numbers" */
			"trackCodeTriple" => static fn() => esc_html__('%1$s %2$s & %3$s','easy-form-builder'),

			/* translators: Letters = alphabet characters */
			"tLetters" => static fn() => esc_html__('Letters','easy-form-builder'),

			/* translators: Unique Number = a unique numeric identifier (date-based) */
			"uniqueNum" => static fn() => esc_html__('Unique Number (date-based)','easy-form-builder'),

			"trackCodeLocalChars" => implode('', (get_locale_script_chars_efb() ?: ['alpha' => []])['alpha']),
			"trackCodeLocalDigits" => implode('', (get_locale_script_chars_efb() ?: ['digits' => null])['digits'] ?: []),

			/* translators: Colors & Fonts = heading for the color and font section */
			"respColors" => static fn() => esc_html__('Colors & Fonts','easy-form-builder'),

			/* translators: Description under color settings heading */
			"respColorsDesc" => static fn() => esc_html__('Customize colors and fonts of the response viewer to match your brand.','easy-form-builder'),

			/* translators: Primary Color = label for main brand color picker */
			"respClrPrimary" => static fn() => esc_html__('Primary','easy-form-builder'),

			/* translators: Primary Dark Color = label for dark variant of primary color */
			"respClrPrimaryDk" => static fn() => esc_html__('Primary Dark','easy-form-builder'),

			/* translators: Accent Color = label for highlight/accent color */
			"respClrAccent" => static fn() => esc_html__('Accent','easy-form-builder'),

			/* translators: Text Color = label for main text color */
			"respClrText" => static fn() => esc_html__('Text','easy-form-builder'),

			/* translators: Muted Text = label for secondary/muted text color */
			"respClrMuted" => static fn() => esc_html__('Muted Text','easy-form-builder'),

			/* translators: Card Background = label for card background color */
			"respClrBgCard" => static fn() => esc_html__('Card Background','easy-form-builder'),

			/* translators: Meta Background = label for meta bar background color */
			"respClrBgMeta" => static fn() => esc_html__('Meta Background','easy-form-builder'),

			/* translators: Reset Colors = button label to restore default colors */
			"respClrReset" => static fn() => esc_html__('Reset to Defaults','easy-form-builder'),

			/* translators: Customize Colors = button label to open the color customization modal */
			"respClrCustomize" => static fn() => esc_html__('Customize Colors','easy-form-builder'),

			/* translators: Live Preview = label shown on the live preview section in color modal */
			"respClrPreview" => static fn() => esc_html__('Live Preview','easy-form-builder'),

			/* translators: Tracker Background = label for tracker section background color */
			"respClrBgTrack" => static fn() => esc_html__('Tracker Background','easy-form-builder'),

			/* translators: Response Area Background = label for chat/response area background */
			"respClrBgResp" => static fn() => esc_html__('Response Area Background','easy-form-builder'),

			/* translators: Editor Background = label for rich editor background color */
			"respClrBgEditor" => static fn() => esc_html__('Editor Background','easy-form-builder'),

			/* translators: Editor Text = label for rich editor text/value color */
			"respClrEditorText" => static fn() => esc_html__('Editor Text','easy-form-builder'),

			/* translators: Placeholder = label for editor placeholder color */
			"respClrEditorPh" => static fn() => esc_html__('Placeholder','easy-form-builder'),

			/* translators: Button Text = label for button text color */
			"respClrBtnText" => static fn() => esc_html__('Button Text','easy-form-builder'),

			/* translators: Font Family = label for font family selector */
			"respFontFamily" => static fn() => esc_html__('Font Family','easy-form-builder'),

			/* translators: Inherit = keep the font the surrounding theme already uses. First option of the font family selector */
			"respFontDefault" => static fn() => esc_html__('Default (Inherit)','easy-form-builder'),

			/* translators: Font Size = label for font size selector */
			"respFontSize" => static fn() => esc_html__('Font Size','easy-form-builder'),

			/* translators: Custom Font = label for custom font input */
			"respCustomFont" => static fn() => esc_html__('Custom Font','easy-form-builder'),

			/* translators: Font Name = placeholder for custom font name input */
			"respCustomFontName" => static fn() => esc_html__('Font Name','easy-form-builder'),

			/* translators: Font URL = placeholder for custom font URL input */
			"respCustomFontUrl" => static fn() => esc_html__('Font URL (CSS/Google Fonts)','easy-form-builder'),

			/* translators: Add Custom Font description */
			"respCustomFontDesc" => static fn() => esc_html__('Add your own font by entering the font name and its CSS URL (e.g. Google Fonts link).','easy-form-builder'),

			/* translators: Subtitle under the Colors & Fonts dialog title */
			"respClrSubtitle" => static fn() => esc_html__('Click any part of the preview to edit the colors of that part.','easy-form-builder'),

			/* translators: Hint shown next to the preview tabs in the Colors & Fonts dialog */
			"respClrHint" => static fn() => esc_html__('Click the preview to select a part','easy-form-builder'),

			/* translators: Presets = heading of the ready-made palette buttons */
			"respClrPresets" => static fn() => esc_html__('Presets','easy-form-builder'),

			/* translators: Parts = heading of the list of editable areas of the response box */
			"respClrParts" => static fn() => esc_html__('Parts','easy-form-builder'),

			/* translators: Light = name of the light color preset */
			"respPresetLight" => static fn() => esc_html__('Light','easy-form-builder'),

			/* translators: Dark = name of the dark color preset */
			"respPresetDark" => static fn() => esc_html__('Dark','easy-form-builder'),

			/* translators: Brand = name of the preset built from a single brand color */
			"respPresetBrand" => static fn() => esc_html__('Brand','easy-form-builder'),

			/* translators: Label of the single color the Brand preset is derived from */
			"respBrandColor" => static fn() => esc_html__('Your brand color','easy-form-builder'),

			/* translators: Hint under the brand color picker */
			"respBrandColorHint" => static fn() => esc_html__('Primary and primary dark are derived from it','easy-form-builder'),

			/* translators: Brand & buttons = name of the brand color group */
			"respZoneBrand" => static fn() => esc_html__('Brand & buttons','easy-form-builder'),

			/* translators: Message card = name of the response card color group */
			"respZoneCard" => static fn() => esc_html__('Message card','easy-form-builder'),

			/* translators: Response area = name of the surface behind the message cards */
			"respZoneResp" => static fn() => esc_html__('Response area','easy-form-builder'),

			/* translators: Editor = name of the reply editor color group */
			"respZoneEditor" => static fn() => esc_html__('Editor','easy-form-builder'),

			/* translators: Code finder = name of the tracking-code lookup card */
			"respZoneTrack" => static fn() => esc_html__('Code finder','easy-form-builder'),

			/* translators: Font = name of the typography group */
			"respZoneType" => static fn() => esc_html__('Font','easy-form-builder'),

			/* translators: Reset this part = restores the defaults of the selected group only */
			"respClrResetZone" => static fn() => esc_html__('Reset this part','easy-form-builder'),

			/* translators: Reset all = restores every color and font to the plugin defaults */
			"respClrResetAll" => static fn() => esc_html__('Reset all','easy-form-builder'),

			/* translators: Conversation = preview tab showing the message card */
			"respViewConv" => static fn() => esc_html__('Conversation','easy-form-builder'),

			/* translators: Reply form = preview tab showing the reply editor */
			"respViewReply" => static fn() => esc_html__('Reply form','easy-form-builder'),

			/* translators: Note explaining that these colors never touch the admin panel */
			"respClrScopeNote" => static fn() => esc_html__('These settings apply to the public response box only; the admin panel always keeps the default palette.','easy-form-builder'),

			/* translators: Save changes = the save button of the Colors & Fonts dialog */
			"respClrSave" => static fn() => esc_html__('Save changes','easy-form-builder'),

			/* translators: Cancel = discards the edits made in the Colors & Fonts dialog */
			"respClrCancel" => static fn() => esc_html__('Cancel','easy-form-builder'),

			/* translators: Asked before closing the Colors & Fonts dialog while changes are still unsaved */
			"respClrUnsaved" => static fn() => esc_html__('Your color changes have not been saved yet. Close and lose them?','easy-form-builder'),

			/* translators: Saved = confirmation shown after the colors are stored */
			"respClrSaved" => static fn() => esc_html__('Saved','easy-form-builder'),

			/* translators: Shown in the dialog footer while there is nothing left to save */
			"respClrClean" => static fn() => esc_html__('Everything is saved','easy-form-builder'),

			/* translators: Shown in the dialog footer when exactly one value was changed */
			"respClrDirtyOne" => static fn() => esc_html__('1 unsaved change','easy-form-builder'),

			/* translators: %s = number of changed values, always 2 or more */
			"respClrDirtyMany" => static fn() => esc_html__('%s unsaved changes','easy-form-builder'),

			/* translators: Hint under the Primary color picker */
			"respHintPrimary" => static fn() => esc_html__('Buttons, icons, field labels','easy-form-builder'),

			/* translators: Hint under the Primary Dark color picker */
			"respHintPrimaryDk" => static fn() => esc_html__('End of button gradients','easy-form-builder'),

			/* translators: Hint under the Accent color picker. Names the two places the response box uses it. */
			"respHintAccent" => static fn() => esc_html__('Rating stars and payment totals','easy-form-builder'),

			/* translators: Hint under the Button Text color picker */
			"respHintBtnText" => static fn() => esc_html__('Label and icon on colored buttons','easy-form-builder'),

			/* translators: Hint under the body Text color picker */
			"respHintText" => static fn() => esc_html__('Field values and message body','easy-form-builder'),

			/* translators: Hint under the Muted Text color picker */
			"respHintMuted" => static fn() => esc_html__('Dates, hints, secondary titles','easy-form-builder'),

			/* translators: Hint under the Card Background color picker */
			"respHintBgCard" => static fn() => esc_html__('The message card surface','easy-form-builder'),

			/* translators: Hint under the Meta Background color picker */
			"respHintBgMeta" => static fn() => esc_html__('Date bar and editor toolbar','easy-form-builder'),

			/* translators: Hint under the Response Area Background color picker */
			"respHintBgResp" => static fn() => esc_html__('Behind all cards','easy-form-builder'),

			/* translators: Hint under the Tracker Background color picker */
			"respHintBgTrack" => static fn() => esc_html__('The code lookup card','easy-form-builder'),

			/* translators: Hint under the Editor Background color picker */
			"respHintBgEditor" => static fn() => esc_html__('Reply box and code input','easy-form-builder'),

			/* translators: Hint under the Editor Text color picker */
			"respHintEditorText" => static fn() => esc_html__('What the user types','easy-form-builder'),

			/* translators: Hint under the Placeholder color picker */
			"respHintEditorPh" => static fn() => esc_html__('Field placeholder text','easy-form-builder'),

			/* translators: Your reply = title of the reply card in the dialog preview */
			"respPvReplyTitle" => static fn() => esc_html__('Your reply','easy-form-builder'),

			/* translators: Sample subject line shown in the dialog preview */
			"respPvSubject" => static fn() => esc_html__('Order follow-up','easy-form-builder'),

			/* translators: Sample message body shown in the dialog preview */
			"respPvMsg" => static fn() => esc_html__('Hi, I placed my order last week and still have no tracking code. Could you check it?','easy-form-builder'),

			/* translators: Attach = the attachment button of the reply editor, shown in the preview */
			"respPvAttach" => static fn() => esc_html__('Attach','easy-form-builder'),

			/* translators: Plan Management = heading for the plan/subscription management section in settings */
			"plnMng" => static fn() => esc_html__('Plan Management','easy-form-builder'),

			/* translators: Description text under Plan Management heading */
			"plnMngD" => static fn() => esc_html__('Choose a plan or upgrade to unlock advanced features.','easy-form-builder'),

			/* translators: Change Plan = button label to switch subscription plan */
			"chngPln" => static fn() => esc_html__('Change Plan','easy-form-builder'),

			/* translators: Description under Change Plan button - explains clicking opens plan selection */
			"plnMngSw" => static fn() => esc_html__('Click to view and choose from Free, Free Plus, or Pro plans.','easy-form-builder'),

			/* translators: Current Plan = label showing the user's active plan */
			"crntPln" => static fn() => esc_html__('Current Plan','easy-form-builder'),

			/* translators: Block type labels for drag-and-drop email builder */
			"ebHeader" => static fn() => esc_html__('Header','easy-form-builder'),
			"ebTitle" => static fn() => esc_html__('Title','easy-form-builder'),
			"ebTextBlock" => static fn() => esc_html__('Text Block','easy-form-builder'),
			"ebMessageContent" => static fn() => esc_html__('Message Content','easy-form-builder'),
			"ebButton" => static fn() => esc_html__('Button','easy-form-builder'),
			"ebDivider" => static fn() => esc_html__('Divider','easy-form-builder'),
			"ebSpacer" => static fn() => esc_html__('Spacer','easy-form-builder'),
			"ebImage" => static fn() => esc_html__('Image','easy-form-builder'),
			"ebTwoColumns" => static fn() => esc_html__('Two Columns','easy-form-builder'),
			"ebSocialLinks" => static fn() => esc_html__('Social Links','easy-form-builder'),
			"ebFooter" => static fn() => esc_html__('Footer','easy-form-builder'),
			"ebCustomHTML" => static fn() => esc_html__('Custom HTML','easy-form-builder'),

			/* translators: Template labels for email builder */
			"ebProfessional" => static fn() => esc_html__('Professional','easy-form-builder'),
			"ebModernDark" => static fn() => esc_html__('Modern Dark','easy-form-builder'),
			"ebMinimalClean" => static fn() => esc_html__('Minimal Clean','easy-form-builder'),
			"ebElegant" => static fn() => esc_html__('Elegant','easy-form-builder'),
			"ebColorful" => static fn() => esc_html__('Colorful','easy-form-builder'),

			/* translators: Category labels for email builder blocks panel */
			"ebCatLayout" => static fn() => esc_html__('Layout','easy-form-builder'),
			"ebCatContent" => static fn() => esc_html__('Content','easy-form-builder'),
			"ebCatShortcodes" => static fn() => esc_html__('Shortcodes','easy-form-builder'),
			"ebCatAdvanced" => static fn() => esc_html__('Advanced','easy-form-builder'),

			/* translators: Canvas & UI labels for email builder */
			"ebDragBlocksHere" => static fn() => esc_html__('Drag blocks here to build your email template','easy-form-builder'),
			"ebOrChooseTemplate" => static fn() => esc_html__('or choose a template from the Templates panel','easy-form-builder'),
			"ebSelectBlock" => static fn() => esc_html__('Select a block to edit its properties','easy-form-builder'),
			"ebMoveUp" => static fn() => esc_html__('Move Up','easy-form-builder'),
			"ebMoveDown" => static fn() => esc_html__('Move Down','easy-form-builder'),

			/* translators: Property labels for email builder properties panel */
			"ebBgColor" => static fn() => esc_html__('Background Color','easy-form-builder'),
			"ebBgCSS" => static fn() => esc_html__('Background (CSS)','easy-form-builder'),
			"ebPadding" => static fn() => esc_html__('Padding','easy-form-builder'),
			"ebImageURL" => static fn() => esc_html__('Image URL','easy-form-builder'),
			"ebWidthPx" => static fn() => esc_html__('Width (px)','easy-form-builder'),
			"ebAltText" => static fn() => esc_html__('Alt Text','easy-form-builder'),
			"ebFontSize" => static fn() => esc_html__('Font Size (px)','easy-form-builder'),
			"ebTitleText" => static fn() => esc_html__('Title Text','easy-form-builder'),
			"ebWeight" => static fn() => esc_html__('Weight','easy-form-builder'),
			"ebLineHeight" => static fn() => esc_html__('Line Height','easy-form-builder'),
			"ebButtonText" => static fn() => esc_html__('Button Text','easy-form-builder'),
			"ebLinkURL" => static fn() => esc_html__('Link URL','easy-form-builder'),
			"ebBackground" => static fn() => esc_html__('Background','easy-form-builder'),
			"ebTextColor" => static fn() => esc_html__('Text Color','easy-form-builder'),
			"ebBorderRadius" => static fn() => esc_html__('Border Radius (px)','easy-form-builder'),
			"ebInnerPadding" => static fn() => esc_html__('Inner Padding','easy-form-builder'),
			"ebOuterPadding" => static fn() => esc_html__('Outer Padding','easy-form-builder'),
			"ebThickness" => static fn() => esc_html__('Thickness (px)','easy-form-builder'),
			"ebWidthPercent" => static fn() => esc_html__('Width (%)','easy-form-builder'),
			"ebHeightPx" => static fn() => esc_html__('Height (px)','easy-form-builder'),
			"ebWidthUnit" => static fn() => esc_html__('Width Unit','easy-form-builder'),
			"ebLeftColumn" => static fn() => esc_html__('Left Column','easy-form-builder'),
			"ebRightColumn" => static fn() => esc_html__('Right Column','easy-form-builder'),
			"ebLeftTextColor" => static fn() => esc_html__('Left Text Color','easy-form-builder'),
			"ebRightTextColor" => static fn() => esc_html__('Right Text Color','easy-form-builder'),
			"ebGap" => static fn() => esc_html__('Gap (px)','easy-form-builder'),
			"ebAddLink" => static fn() => esc_html__('Add Link','easy-form-builder'),
			"ebFooterText" => static fn() => esc_html__('Footer Text','easy-form-builder'),
			"ebHeaderChildren" => static fn() => esc_html__('Header Children','easy-form-builder'),
			"ebLinks" => static fn() => esc_html__('Links','easy-form-builder'),

			/* translators: Shortcode button labels for email builder */
			"ebInsertShortcode" => static fn() => esc_html__('Insert shortcode:','easy-form-builder'),
			"ebSCMessage" => static fn() => esc_html__('Message *','easy-form-builder'),
			"ebSCTitle" => static fn() => esc_html__('Title','easy-form-builder'),
			"ebSCSiteName" => static fn() => esc_html__('Site Name','easy-form-builder'),
			"ebSCSiteURL" => static fn() => esc_html__('Site URL','easy-form-builder'),
			"ebSCAdminEmail" => static fn() => esc_html__('Admin Email','easy-form-builder'),
			"ebSCFormData" => static fn() => esc_html__('Form data','easy-form-builder'),
			"ebSCFormName" => static fn() => esc_html__('Form name','easy-form-builder'),
			"ebSCBlogName" => static fn() => esc_html__('Blog name','easy-form-builder'),
			"ebSCHomeURL" => static fn() => esc_html__('Home URL','easy-form-builder'),
			"ebSCAdminEmailDesc" => static fn() => esc_html__('Admin email','easy-form-builder'),

			/* translators: Notification messages for email builder */
			"ebSCRequired" => static fn() => esc_html__('shortcode_message is required!','easy-form-builder'),
			"ebMustContainSC" => static fn() => esc_html__('Template must contain shortcode_message!','easy-form-builder'),
			"ebTemplateExported" => static fn() => esc_html__('Template exported!','easy-form-builder'),
			"ebHTMLApplied" => static fn() => esc_html__('HTML code applied!','easy-form-builder'),
			"ebResetConfirm" => static fn() => esc_html__('Are you sure you want to reset the email template? This cannot be undone.','easy-form-builder'),
			"ebTemplateReset" => static fn() => esc_html__('Template reset to default!','easy-form-builder'),
			"ebFormContentHere" => static fn() => esc_html__('Form content appears here','easy-form-builder'),
			"ebAddImageURL" => static fn() => esc_html__('Add image URL','easy-form-builder'),
			"ebUnknownBlock" => static fn() => esc_html__('Unknown block','easy-form-builder'),

			/* translators: Toolbar & sidebar labels for email builder */
			"ebUndo" => static fn() => esc_html__('Undo','easy-form-builder'),
			"ebRedo" => static fn() => esc_html__('Redo','easy-form-builder'),
			"ebExport" => static fn() => esc_html__('Export','easy-form-builder'),
			"ebBlocks" => static fn() => esc_html__('Blocks','easy-form-builder'),
			"ebProperties" => static fn() => esc_html__('Properties','easy-form-builder'),
			"ebHTMLSourceCode" => static fn() => esc_html__('HTML Source Code','easy-form-builder'),
			"ebApply" => static fn() => esc_html__('Apply','easy-form-builder'),

			/* translators: Global settings labels for email builder */
			"ebEmailBg" => static fn() => esc_html__('Email Background','easy-form-builder'),
			"ebContentBg" => static fn() => esc_html__('Content Background','easy-form-builder'),
			"ebContentWidth" => static fn() => esc_html__('Content Width (px)','easy-form-builder'),
			/* translators: QA2-018: e-mail template designer: the text direction follows the language the e-mail is written in */
			"ebDirAuto" => static fn() => esc_html__('Automatic (site language)','easy-form-builder'),
			"ebDirection" => static fn() => esc_html__('Direction','easy-form-builder'),

			/* translators: Message block notice in email builder properties */
			"ebMessageNotice" => static fn() => esc_html__('This block outputs shortcode_message — the submitted form data.','easy-form-builder'),
			/* translators: Email-safe HTML notice */
			"ebNoScript" => static fn() => esc_html__('Use email-safe HTML only. No script tags.','easy-form-builder'),
			"ebBlkCount" => static fn() => esc_html__('blocks','easy-form-builder'),
			/* translators: Copy shortcode label with tooltip */
			"ebCopyShortcode" => static fn() => esc_html__('Copy shortcode','easy-form-builder'),
			"ebCopied" => static fn() => esc_html__('Copied!','easy-form-builder'),
			"ebSCReference" => static fn() => esc_html__('Shortcode Reference','easy-form-builder'),
			"ebSCInserted" => static fn() => esc_html__('Shortcode inserted!','easy-form-builder'),
			"ebSCSelectBlock" => static fn() => esc_html__('Select a text block first, or shortcode copied to clipboard.','easy-form-builder'),
			"ebSCRequired" => static fn() => esc_html__('Required','easy-form-builder'),
			"ebViewWebsite" => static fn() => esc_html__('View Website','easy-form-builder'),
			"ebDisclaimerText" => static fn() => esc_html__('This email was sent automatically. Please do not reply directly.','easy-form-builder'),

			/* translators: Label and image alt text for the Logo block in the email template builder */
			"ebLogo" => static fn() => esc_html__('Logo','easy-form-builder'),
			/* translators: Aria-label suffix ("Block 1", "Block 2"...) on each block wrapper in the email template builder */
			"ebBlock" => static fn() => esc_html__('Block','easy-form-builder'),
			/* translators: Aria-label for a block's move/duplicate/delete toolbar in the email template builder */
			"ebBlockActions" => static fn() => esc_html__('Block actions','easy-form-builder'),
			/* translators: Aria-label for the block canvas list in the email template builder */
			"ebEmailBlocks" => static fn() => esc_html__('Email template blocks','easy-form-builder'),
			/* translators: Property panel label for the font-family selector in the email template builder */
			"ebFontFamily" => static fn() => esc_html__('Font','easy-form-builder'),
			/* translators: Property panel label for the "Default Font" field in the email template builder */
			"ebDefaultFont" => static fn() => esc_html__('Default Font','easy-form-builder'),
			/* translators: Placeholder option meaning "use the default font" (shown as a dash between em-dashes) */
			"ebDefaultOption" => static fn() => esc_html__('— Default —','easy-form-builder'),
			/* translators: Property panel label for a button block's background color */
			"ebBtnBgColor" => static fn() => esc_html__('Button Background','easy-form-builder'),
			/* translators: Property panel label for a button block's text color */
			"ebBtnTextColor" => static fn() => esc_html__('Button Text Color','easy-form-builder'),
			/* translators: Field label for the icon picker on a social-link block */
			"ebIcon" => static fn() => esc_html__('Icon','easy-form-builder'),
			/* translators: Property panel label for a social icon's color */
			"ebIconColor" => static fn() => esc_html__('Icon Color','easy-form-builder'),
			/* translators: Property panel label for a social icon's size (px) range slider */
			"ebIconSize" => static fn() => esc_html__('Icon Size (px)','easy-form-builder'),
			/* translators: Button title for choosing a custom SVG icon on a social-link block */
			"ebCustomSVG" => static fn() => esc_html__('Custom SVG','easy-form-builder'),
			/* translators: Label for the custom SVG markup textarea on a social-link block */
			"ebCustomSVGCode" => static fn() => esc_html__('Custom SVG Code','easy-form-builder'),
			/* translators: Default name given to a newly added social link */
			"ebLink" => static fn() => esc_html__('Link','easy-form-builder'),
			/* translators: Fallback label shown for a social link with no preset name */
			"ebCustom" => static fn() => esc_html__('Custom','easy-form-builder'),
			/* translators: Name of the built-in "Website" social icon preset */
			"ebWebsite" => static fn() => esc_html__('Website','easy-form-builder'),
			/* translators: Tooltip on the padding editor button that links all four sides together */
			"ebLinkAllSides" => static fn() => esc_html__('Link all sides','easy-form-builder'),
			/* translators: Default heading shown in the email builder when the form has no title */
			"ebFormTitle" => static fn() => esc_html__('Form Title','easy-form-builder'),

			/* translators: Default placeholder text inserted into a newly-added Text block */
			"ebTextDefault" => static fn() => esc_html__('Your text here…','easy-form-builder'),
			/* translators: Default button label inserted into a newly-added Button block */
			"ebVisitWebsite" => static fn() => esc_html__('Visit Website','easy-form-builder'),
			/* translators: Default placeholder text for the left column of a newly-added two-column block */
			"ebLeftColContent" => static fn() => esc_html__('Left column content','easy-form-builder'),
			/* translators: Default placeholder text for the right column of a newly-added two-column block */
			"ebRightColContent" => static fn() => esc_html__('Right column content','easy-form-builder'),
			/* translators: Default footer text — keep the literal token "shortcode_website_name", it is replaced at runtime with the site name */
			"ebFooterDefault" => static fn() => esc_html__('Sent by shortcode_website_name','easy-form-builder'),
			/* translators: Default placeholder content inserted into a newly-added custom HTML block */
			"ebCustomHTMLContent" => static fn() => esc_html__('Custom HTML content','easy-form-builder'),

			/* translators: Sample name shown in place of the shortcode_message merge tag when previewing an email template */
			"ebSampleName" => static fn() => esc_html__('John Doe','easy-form-builder'),
			/* translators: Sample message text shown in place of the shortcode_message merge tag when previewing an email template */
			"ebSampleSubmission" => static fn() => esc_html__('This is a sample form submission.','easy-form-builder'),
			/* translators: Sample site name shown in place of the shortcode_website_name merge tag when previewing an email template */
			"ebSampleWebsite" => static fn() => esc_html__('My Website','easy-form-builder'),

			/* translators: Tooltip on the Bold button in the response-viewer rich-text editor toolbar */
			"rtBold" => static fn() => esc_html__('Bold','easy-form-builder'),
			/* translators: Tooltip on the Italic button in the response-viewer rich-text editor toolbar */
			"rtItalic" => static fn() => esc_html__('Italic','easy-form-builder'),
			/* translators: Tooltip on the Underline button in the response-viewer rich-text editor toolbar */
			"rtUnderline" => static fn() => esc_html__('Underline','easy-form-builder'),
			/* translators: Tooltip on the "Clear formatting" button in the response-viewer rich-text editor toolbar */
			"clearFormatting" => static fn() => esc_html__('Clear formatting','easy-form-builder'),
			/* translators: Aria-label for the collapsible navbar toggle button in the form-builder element panel */
			"toggleNavigation" => static fn() => esc_html__('Toggle navigation','easy-form-builder'),
			/* translators: Aria-label for the desktop/mobile preview view-toggle button group in the form builder */
			"viewToggle" => static fn() => esc_html__('View toggle','easy-form-builder'),
			/* translators: Title attribute on the "Locate Me" button of the map field */
			"locateMe" => static fn() => esc_html__('Locate Me','easy-form-builder'),
			/* translators: Error message prefix shown when reverse-geocoding the map field's location fails */
			"errorFetchingAddress" => static fn() => esc_html__('Error fetching address','easy-form-builder'),
			/* translators: Alert shown when the browser does not support the Geolocation API, on the map field's "Locate Me" button */
			"geolocationNotSupported" => static fn() => esc_html__('Geolocation is not supported by this browser.','easy-form-builder'),
			/* translators: Placeholder on the phone verification code input */
			"verify" => static fn() => esc_html__('verify','easy-form-builder'),
			/* translators: Title shown when a required-field validation step fails */
			"failed" => static fn() => esc_html__('Failed','easy-form-builder'),
			/* translators: Alert shown when a payment-type form has no payment method configured */
			"paymentMethodMissing" => static fn() => esc_html__('The form cannot be submitted because it requires a payment method, which is currently missing. If you are the Admin, please add a payment method to the form or change the form type to "Form" or "Survey".','easy-form-builder'),

			'payments' => $state && isset($ac->text->payments) ? $ac->text->payments : esc_html__('Payments','easy-form-builder'),
			/* translators: Cache warning messages shown to admin when cache plugins detected */
			"cacheWarnTitle" => static fn() => esc_html__('Cache Plugin Detected','easy-form-builder'),
			"cacheWarnMsg" => static fn() => esc_html__('The following cache plugins may interfere with form functionality. If you experience issues, please review the documentation.','easy-form-builder'),
			"cacheWarnPlugin" => static fn() => esc_html__('Plugin','easy-form-builder'),
			"cacheWarnVersion" => static fn() => esc_html__('Version','easy-form-builder'),
			"cacheWarnDoc" => static fn() => esc_html__('Read more about cache compatibility','easy-form-builder'),
			"dismiss" => static fn() => esc_html__('Dismiss','easy-form-builder'),
			"dismissAll" => static fn() => esc_html__('Dismiss All','easy-form-builder'),
			/* translators: %s: item label */
			"dismissItem" => static fn() => esc_html__('Dismiss %s','easy-form-builder'),
			/* translators: Security plugin warning messages shown to admin on public forms */
			"securityWarnTitle" => static fn() => esc_html__('Security Plugin Detected','easy-form-builder'),
			"securityWarnMsg" => static fn() => esc_html__('The following security plugin may block form submissions with 403 errors. It may block the REST API, remove the X-WP-Nonce header, or apply firewall rules to form requests.','easy-form-builder'),
			"securityWarnPlugin" => static fn() => esc_html__('Plugin','easy-form-builder'),
			"securityWarnVersion" => static fn() => esc_html__('Version','easy-form-builder'),
			"securityWarnDoc" => static fn() => esc_html__('Read more about security plugin compatibility','easy-form-builder'),

			"TAdnAtF" => static fn() => esc_html__('Auto-Populate Add-on','easy-form-builder'),
			"DAdnAtF" => static fn() => esc_html__('The Auto-Populate add-on enables you to automatically populate form fields from datasets, previously submitted forms, or external APIs.','easy-form-builder'),
			/* translators: B4/B7 hand-off: the name of the security and spam add-on (a product name, formerly "Form Security & Spam Protection") */
			"TAdnHSH" => static fn() => esc_html__('Human Shield','easy-form-builder'),
			"DAdnHSH" => static fn() => esc_html__('Behavior-based anti-spam and API abuse protection with rate limits and a stop-loss for paid notifications such as SMS, Telegram, email and webhooks.','easy-form-builder'),
			/* translators: Google Sheet add-on card title on the Add-ons page */
			"TAdnGoS" => static fn() => esc_html__('Google Sheet Add-on','easy-form-builder'),
			/* translators: Google Sheet add-on card description on the Add-ons page */
			"DAdnGoS" => static fn() => esc_html__('Automatically send form submissions to your Google Sheets in real time. Connect a service account, map fields to columns, and keep a live, styled spreadsheet of every response — no webhook or browser login required.','easy-form-builder'),
			/* translators: Numbers & Calculations add-on card title on the Add-ons page (SPLIT) */
			"TAdnCLC" => static fn() => esc_html__('Numbers & Calculations','easy-form-builder'),
			/* translators: Numbers & Calculations add-on card description on the Add-ons page */
			"DAdnCLC" => static fn() => esc_html__('Number format, steps and decimals, two-handle sliders, calculated fields with formulas, calculation values on choices and a calculated amount to pay.','easy-form-builder'),
			/* translators: Typed Signature add-on card title on the Add-ons page (SPLIT) */
			"TAdnTSG" => static fn() => esc_html__('Typed Signature','easy-form-builder'),
			/* translators: Typed Signature add-on card description on the Add-ons page */
			"DAdnTSG" => static fn() => esc_html__('Let visitors sign by typing their name in a handwriting font, beside or instead of drawing.','easy-form-builder'),
			/* translators: Address & Postal add-on card title on the Add-ons page (SPLIT) */
			"TAdnADR" => static fn() => esc_html__('Address & Postal','easy-form-builder'),
			/* translators: Address & Postal add-on card description on the Add-ons page */
			"DAdnADR" => static fn() => esc_html__('Postal code formats for 18 countries, the map field and address search.','easy-form-builder'),
			/* translators: Booking add-on card title on the Add-ons page (SPLIT) */
			"TAdnBEF" => static fn() => esc_html__('Booking','easy-form-builder'),
			/* translators: Booking add-on card description on the Add-ons page */
			"DAdnBEF" => static fn() => esc_html__('Edit booking forms: an end date and a number of places for each choice, and booking availability for dates.','easy-form-builder'),
			/* translators: Visitor Country add-on card title on the Add-ons page (SPLIT) */
			"TAdnGEO" => static fn() => esc_html__('Visitor Country','easy-form-builder'),
			/* translators: Visitor Country add-on card description on the Add-ons page */
			"DAdnGEO" => static fn() => esc_html__('Fill a hidden field with the visitor\'s country, found from the IP address by the service you choose with your own API key.','easy-form-builder'),
			/* translators: Access List add-on card title on the Add-ons page (F22) */
			"TAdnACL" => static fn() => esc_html__('Access List','easy-form-builder'),
			/* translators: Access List add-on card description on the Add-ons page */
			"DAdnACL" => static fn() => esc_html__('Open a form only for the people on your list: a Google Sheet, your own server or a list you upload. Password, username, ID or a one-time code by e-mail or text message.','easy-form-builder'),
			/* translators: Drawing Board add-on card title on the Add-ons page (F10 phase 2) */
			"TAdnDRW" => static fn() => esc_html__('Drawing Board','easy-form-builder'),
			/* translators: Drawing Board add-on card description on the Add-ons page */
			"DAdnDRW" => static fn() => esc_html__('Let visitors draw or sketch in the form with a pen, six colours, three widths, an eraser and undo; the drawing is saved as an image with the entry.','easy-form-builder'),
			/* translators: Fill in the Blanks add-on card title on the Add-ons page (F10 phase 2) */
			"TAdnFIB" => static fn() => esc_html__('Fill in the Blanks','easy-form-builder'),
			/* translators: Fill in the Blanks add-on card description on the Add-ons page */
			"DAdnFIB" => static fn() => esc_html__('A sentence with small boxes to fill in, such as "The capital of France is ___". Each answer is kept on its own and shown in the sentence.','easy-form-builder'),
			/* translators: builder palette tile: the drawing board field */
			"drawBoard" => static fn() => esc_html__('Drawing board','easy-form-builder'),
			/* translators: builder palette tile: the fill-in-the-blanks field */
			"blanks" => static fn() => esc_html__('Fill in the blanks','easy-form-builder'),
			/* translators: the sample sentence of a new fill-in-the-blanks field; keep the double square brackets; the word inside them names the blank for screen readers */
			"blanksSample" => static fn() => esc_html__('The capital of France is [[capital]].','easy-form-builder'),
			/* translators: My Fields add-on card title on the Add-ons page (F15 phase 2): reusable favourite fields */
			"TAdnFAV" => static fn() => esc_html__('My Fields','easy-form-builder'),
			/* translators: My Fields add-on card description */
			"DAdnFAV" => static fn() => esc_html__('Save fields you have set up, alone or as a group, and add them to any form from “My fields” in the field list.','easy-form-builder'),
			/* translators: %s: name of an Easy Form Builder add-on (a product name, not translated). Shown on a field or form whose feature is now an add-on */
			"addonNeededT" => static fn() => esc_html__('Needs the %s add-on','easy-form-builder'),
			/* translators: Button that installs an Easy Form Builder add-on */
			"addonInstallBtn" => static fn() => esc_html__('Install','easy-form-builder'),
			/* translators: Button on an add-on card of the Add-ons page: the installed add-on is older than this version of Easy Form Builder and is downloaded again (QA3-002) */
			"addonUpdateBtn" => static fn() => esc_html__('Update','easy-form-builder'),
			/* translators: %1$s: the add-on's new version (such as 1.0.3); %2$s: the version installed on this site. Shown on an add-on card of the Add-ons page next to its Update button (QA r13 A2) */
			"addonNewVersionT" => static fn() => esc_html__('Version %1$s is ready (this site has %2$s). Updating keeps your settings and data.','easy-form-builder'),
			/* translators: %1$s: the add-on version the update server offers (such as 1.0.1); %2$s: the version installed on this site (the same). Shown on an add-on card of the Add-ons page after an Update that brought no newer version (QA r14 A1) */
			"addonNoNewerT" => static fn() => esc_html__('The update server still offers version %1$s; this site has %2$s. We will offer the update when a newer version is available.','easy-form-builder'),
			/* translators: %s: the add-on's new version (such as 1.0.1). Shown on an add-on card of the Add-ons page next to its Update button when the installed copy is so old it does not say its version (QA r15 A2) */
			"addonNewVersionOldT" => static fn() => esc_html__('Version %s is ready (this site has an older version). Updating keeps your settings and data.','easy-form-builder'),
			/* translators: Shown on an add-on card of the Add-ons page after an Update that brought no newer version, when the add-on does not say its version (QA r15 A2) */
			"addonNoNewerOldT" => static fn() => esc_html__('The update server still offers the older version this site has. We will offer the update when a newer version is available.','easy-form-builder'),
			/* translators: %s: name of a payment add-on. Card description on the Add-ons page while the add-on server's catalogue cannot be reached (QA3-007) */
			"addonPayDescT" => static fn() => esc_html__('Take payments in your forms with %s.','easy-form-builder'),
			/* translators: %s: name of a CAPTCHA add-on (a product name). Card description on the Add-ons page while the add-on server's catalogue cannot be reached (QA3-007) */
			"addonCaptchaDescT" => static fn() => esc_html__('Protect your forms from spam with %s.','easy-form-builder'),
			/* translators: %s: name of an Easy Form Builder add-on (a product name) */
			"addonKeysKept" => static fn() => esc_html__('Settings of %s are kept until the add-on is installed.','easy-form-builder'),
			/* translators: Admin message: a payment form whose amount comes from the calculation add-on */
			"payCalcUnavailable" => static fn() => esc_html__('The amount of this form is calculated by an add-on that is not active. Payment is paused.','easy-form-builder'),
			/* translators: %s: name of an Easy Form Builder add-on (a product name) */
			"addonUpdateNeeded" => static fn() => esc_html__('Update %s to keep using it with this version.','easy-form-builder'),
			/* translators: Card in the forms panel pointing to the separate free plugin Easy Form Builder Data Tools */
			"dataToolsCard" => static fn() => esc_html__('Import and export forms with Easy Form Builder Data Tools (free).','easy-form-builder'),
			/* translators: Admin notice on a date field that uses booking availability without the Booking add-on */
			"bkCapUnchecked" => static fn() => esc_html__('Capacity is not checked until Booking is installed.','easy-form-builder'),
			/* translators: Visitor sees this in place of a field whose add-on is not active */
			"addonFieldNotice" => static fn() => esc_html__('This field needs an add-on that is not active on this site.','easy-form-builder'),
			/* translators: Validation message shown when a required form field is left empty */
			"fillrequiredfields" => static fn() => esc_html__('Please fill in all required fields', 'easy-form-builder'),

			/* translators: Email server test section title */
			"emailServerStatus" => static fn() => esc_html__('Email Server Status','easy-form-builder'),
			/* translators: Title shown when WordPress cannot send emails */
			"emailDeliveryNotWorking" => static fn() => esc_html__('The test email never arrived','easy-form-builder'),
			/* translators: Description shown when WordPress cannot send emails */
			"emailDeliveryNotWorkingDesc" => static fn() => esc_html__('Your WordPress site cannot send emails reliably. This is a very common hosting issue — the default PHP mail function is often blocked or ends up in spam. Installing an SMTP plugin routes your emails through a verified mail service and fixes this in minutes.','easy-form-builder'),
			/* translators: Title shown when WordPress sent the message but it never reached the delivery service */
			"emailSentNotArrivedTitle" => static fn() => esc_html__('WordPress sent the email - it just never arrived','easy-form-builder'),
			/* translators: Description shown when WordPress sent the message but it never reached the delivery service */
			"emailSentNotArrivedDesc" => static fn() => esc_html__('Your site handed the message to your mail server successfully, so WordPress and this plugin did their part. It was lost, delayed or rejected afterwards - most often the receiving mailbox filed it as spam, or your host never delivered it from the outbound queue. Sending through an SMTP service, with SPF and DKIM records for your domain, is what fixes this.','easy-form-builder'),
			/* translators: Title shown when wp_mail() itself failed and nothing left the site */
			"emailWpMailFailedTitle" => static fn() => esc_html__('WordPress could not send the email','easy-form-builder'),
			/* translators: Description shown when wp_mail() itself failed and nothing left the site */
			"emailWpMailFailedDesc" => static fn() => esc_html__('The message never left your website: WordPress returned an error while sending it. Install and configure an SMTP plugin, or ask your host whether PHP mail is disabled.','easy-form-builder'),
			/* translators: Title shown when the email arrives but its score is too low for the inbox */
			"emailSpamRiskTitle" => static fn() => esc_html__('Your emails arrive, but will most likely land in spam','easy-form-builder'),
			/* translators: Guidance shown when the email arrives but its score is too low for the inbox */
			"emailSpamRiskGuidance" => static fn() => esc_html__('Delivery itself works - the test message reached us. What is missing is trust: sending through an SMTP service and adding SPF and DKIM records for your domain is what moves your emails from the spam folder to the inbox.','easy-form-builder'),
			/* translators: Result sentence for a delivered email with a low score. %1$s: measured score, %2$s: healthy score threshold. */
			"emailSpamRiskDesc" => static fn() => esc_html__('The test email was delivered with a deliverability score of %1$s out of 100. Under %2$s, most mailboxes file messages in the spam folder, so the people filling in your forms may never see them.','easy-form-builder'),
			/* translators: Button label linking to the SMTP setup guide */
			"smtpSetupGuideBtn" => static fn() => esc_html__('Step-by-step SMTP setup guide','easy-form-builder'),
			/* translators: Message shown when email test succeeds. %s is replaced with the admin email address (e.g. "...sent to admin@example.com.") */
			"emailServerWorkingReport" => static fn() => esc_html__('Your email server is working. A detailed HTML report has been sent to %s.','easy-form-builder'),
			/* translators: Fallback text when admin email address is not available */
			"yourAdminEmail" => static fn() => esc_html__('your admin email address','easy-form-builder'),
			/* translators: Title of the spam score notification box shown when email test succeeds */
			"emailSpamReportTitle" => static fn() => esc_html__('Spam Score Report on the Way!','easy-form-builder'),
			/* translators: Description in spam score notification box. %s is replaced with the admin email address */
			"emailSpamReportDesc" => static fn() => esc_html__('A complete email health report — including your spam score, deliverability details, and recommendations — will be sent to %s within the next few minutes.','easy-form-builder'),
			/* translators: Heading of the box offering two ways to fix a low email score */
			"emailNextStepsTitle" => static fn() => esc_html__('What you can do now','easy-form-builder'),
			/* translators: Sentence under that heading; tells the admin this is about hosting/domain, not the plugin */
			"emailNextStepsIntro" => static fn() => esc_html__('These settings belong to your hosting and your domain name, not to Easy Form Builder. The plugin only runs the test and shows the result; it cannot change them for you. Both options below are free.','easy-form-builder'),
			/* translators: Title of option 1: fix the domain records yourself */
			"emailNextStepsFreeTitle" => static fn() => esc_html__('Option 1: set up your domain records (free, about 15 minutes)','easy-form-builder'),
			/* translators: Description of option 1 */
			"emailNextStepsFreeDesc" => static fn() => esc_html__('Each guide has a short video, screenshots and a ready-made prompt you can paste into any AI assistant to be walked through it step by step.','easy-form-builder'),
			/* translators: Title of option 2: send through an email service */
			"emailNextStepsServicesTitle" => static fn() => esc_html__('Option 2: send through an email service (free plans available)','easy-form-builder'),
			/* translators: Description of option 2 */
			"emailNextStepsServicesDesc" => static fn() => esc_html__('A sending service delivers your form emails from its own trusted servers. Install the official plugin with one click, sign in and connect; most services also give you the SPF and DKIM records to copy.','easy-form-builder'),
			/* translators: Label of the SPF check in the next-steps box */
			"emailNextStepsSpf" => static fn() => esc_html__('Sender permission (SPF)','easy-form-builder'),
			/* translators: Label of the DKIM check in the next-steps box */
			"emailNextStepsDkim" => static fn() => esc_html__('Email signature (DKIM)','easy-form-builder'),
			/* translators: Label of the DMARC check in the next-steps box */
			"emailNextStepsDmarc" => static fn() => esc_html__('Domain protection policy (DMARC)','easy-form-builder'),
			/* translators: Status chip: this record is missing or failing */
			"emailNextStepsNeedsSetup" => static fn() => esc_html__('Needs setup','easy-form-builder'),
			/* translators: Status chip: this record passed */
			"emailNextStepsOk" => static fn() => esc_html__('Looks good','easy-form-builder'),
			/* translators: Status chip: this record was not checked */
			"emailNextStepsUnknown" => static fn() => esc_html__('Not checked','easy-form-builder'),
			/* translators: Link text to one guide (article + video + prompt) */
			"emailNextStepsGuide" => static fn() => esc_html__('Guide, video and AI prompt','easy-form-builder'),
			/* translators: Link text to the overview article */
			"emailNextStepsOverview" => static fn() => esc_html__('Why this happens and which option to pick','easy-form-builder'),
			/* translators: Button that opens the WordPress installer for a service plugin */
			"emailNextStepsInstall" => static fn() => esc_html__('Install','easy-form-builder'),
			/* translators: Label when the service plugin is already on the site */
			"emailNextStepsInstalled" => static fn() => esc_html__('Installed','easy-form-builder'),
			/* translators: Link to the Plugins screen for an installed service */
			"emailNextStepsOpenPlugins" => static fn() => esc_html__('Open Plugins','easy-form-builder'),
			/* translators: Shown when the current user cannot install plugins */
			"emailNextStepsAskAdmin" => static fn() => esc_html__('Ask a site administrator to install one of these plugins.','easy-form-builder'),
			/* translators: Link text to the services comparison article */
			"emailNextStepsCompare" => static fn() => esc_html__('Compare the free plans','easy-form-builder'),
			/* translators: Small print under the services list */
			"emailNextStepsPlansNote" => static fn() => esc_html__('Free-plan limits are set by each service and change over time; check the plan before you rely on it.','easy-form-builder'),
			/* translators: Warning title shown after saving a form whose email notifications may not reach the admin */
			"emailNotificationRiskTitle" => static fn() => esc_html__('Email notifications may not be delivered','easy-form-builder'),
			/* translators: %s = numeric spam score out of 100. Shown when the form has email notifications on but delivery is unverified */
			"emailNotificationRiskDesc" => static fn() => esc_html__('This form\'s email notification feature is enabled, but email delivery has not been verified and the latest spam score is %s/100. The form was saved, but admin notification emails may not reach you until SMTP/email delivery is fixed.','easy-form-builder'),
			/* translators: Title shown in the form builder when the "This site can send emails" switch is off */
			"emailSendingOffTitle" => static fn() => esc_html__('Notification emails are turned off','easy-form-builder'),
			/* translators: Explains that no email at all is sent while the switch is off */
			"emailSendingOffDesc" => static fn() => esc_html__('Easy Form Builder will not send any email — neither to you nor to the person who submits this form — until "This site can send emails" is enabled in Email Settings.','easy-form-builder'),
			/* translators: Button label that opens Email Settings on the switch */
			"emailSendingOffCta" => static fn() => esc_html__('Enable email sending','easy-form-builder'),
			/* translators: Step-by-step hint shown next to the switch in Email Settings */
			"emailSendingOffHowTo" => static fn() => esc_html__('Click "Check Email Server" to test delivery, turn this switch on, then press Save.','easy-form-builder'),
			/* translators: Title of the delayed delivery warning box */
			"deliveryDelayedTitle" => static fn() => esc_html__('Delivery is taking longer than expected','easy-form-builder'),
			/* translators: Description shown when email delivery is delayed */
			"deliveryDelayedDesc" => static fn() => esc_html__('WordPress sent the test email, but our server has not received it yet. This may be a temporary delay. Check the diagnostics below to troubleshoot.','easy-form-builder'),

			/* translators: Email test step 1 — title */
			"stepPrepareTest" => static fn() => esc_html__('Prepare Test','easy-form-builder'),
			/* translators: Email test step 1 — description */
			"stepPrepareTestDesc" => static fn() => esc_html__('Connecting to WhiteStudio to generate a unique test email address.','easy-form-builder'),
			/* translators: Email test step 2 — title */
			"stepSendEmail" => static fn() => esc_html__('WordPress Sends the Email','easy-form-builder'),
			/* translators: Email test step 2 — description */
			"stepSendEmailDesc" => static fn() => esc_html__('WordPress hands a real message to your mail server. A tick here means WordPress sent it, not yet that it arrived.','easy-form-builder'),
			/* translators: Email test step 3 — title */
			"stepWaitDelivery" => static fn() => esc_html__('Waiting for Delivery','easy-form-builder'),
			/* translators: Email test step 3 — description */
			"stepWaitDeliveryDesc" => static fn() => esc_html__('Checking whether the test email arrived at our server (usually takes a few seconds).','easy-form-builder'),
			/* translators: Email test step 4 — title */
			"stepQuickResult" => static fn() => esc_html__('Quick Result','easy-form-builder'),
			/* translators: Email test step 4 — description */
			"stepQuickResultDesc" => static fn() => esc_html__('Showing the first delivery result — you will see right away if email is working.','easy-form-builder'),
			/* translators: Email test step 5 — title */
			"stepFullReport" => static fn() => esc_html__('Full Report','easy-form-builder'),
			/* translators: Email test step 5 — description */
			"stepFullReportDesc" => static fn() => esc_html__('A detailed HTML report with full diagnostics is being prepared and emailed to you.','easy-form-builder'),

			/*
			 * The email server test panel. Both places the test runs - the
			 * settings modal and the setup wizard - read these, so the two can
			 * never drift into two different vocabularies.
			 */
			/* translators: Status chip shown while the email test is still running */
			"emailTestPhaseRunning" => static fn() => esc_html__('Running','easy-form-builder'),
			/* translators: Status chip shown when the email test finished successfully */
			"emailTestPhaseDone" => static fn() => esc_html__('Finished','easy-form-builder'),
			/* translators: Status chip shown when the email test finished with a warning */
			"emailTestPhaseWarn" => static fn() => esc_html__('Needs attention','easy-form-builder'),
			/* translators: Status chip shown when the email test failed */
			"emailTestPhaseFailed" => static fn() => esc_html__('Failed','easy-form-builder'),
			/* translators: %s = how many of the five test steps have finished */
			"emailTestStepsDone" => static fn() => esc_html__('%s of 5 steps done','easy-form-builder'),
			/* translators: %s = which of the five test steps is running now */
			"emailTestStepsRunning" => static fn() => esc_html__('Step %s of 5','easy-form-builder'),
			/* translators: Shown under the deliverability score, as in "92 / 100" */
			"emailTestScoreOutOf" => static fn() => esc_html__('/ 100','easy-form-builder'),
			"emailTestStartingTitle" => static fn() => esc_html__('Test started','easy-form-builder'),
			"emailTestStartingSub" => static fn() => esc_html__('A unique address is being generated for this test.','easy-form-builder'),
			"emailTestPendingSub" => static fn() => esc_html__('We check our server every few seconds. Please keep this page open.','easy-form-builder'),
			"emailTestOkTitle" => static fn() => esc_html__('Your email server is healthy','easy-form-builder'),
			"emailTestOkSub" => static fn() => esc_html__('The test email arrived, and the subject and unique-code checks both passed.','easy-form-builder'),
			"emailTestLowTitle" => static fn() => esc_html__('Delivered, but likely to be filtered as spam','easy-form-builder'),
			"emailTestSpamTitle" => static fn() => esc_html__('Delivered, but deliverability is weak','easy-form-builder'),
			"emailTestExpiredTitle" => static fn() => esc_html__('No email arrived','easy-form-builder'),
			"emailTestExpiredSub" => static fn() => esc_html__('Nothing was received during the test window, so your server most likely cannot send email.','easy-form-builder'),
			"emailTestTimeoutTitle" => static fn() => esc_html__('The test timed out','easy-form-builder'),
			"emailTestStartErrorTitle" => static fn() => esc_html__('The test email could not be sent','easy-form-builder'),
			"emailTestStartErrorSub" => static fn() => esc_html__('WordPress returned an error while sending. See the message below.','easy-form-builder'),
			"emailTestNetErrorTitle" => static fn() => esc_html__('The connection was lost','easy-form-builder'),
			"emailTestNetErrorSub" => static fn() => esc_html__('No answer came back from the server. Refresh the page and try again.','easy-form-builder'),
			"emailTestUpgradeTitle" => static fn() => esc_html__('This test needs a higher plan','easy-form-builder'),
			"emailTestUpgradeSub" => static fn() => esc_html__('Upgrade your plan to run the full delivery test.','easy-form-builder'),
			/* Email test outcomes that are NOT a verdict on email: the check could
			   not run or its answer was lost. See docs/email-server-test.md. */
			/* translators: Email test headline after wp_mail() accepted the test message; arrival is still being checked */
			"emailTestAcceptedTitle" => static fn() => esc_html__('Accepted for sending; delivery not confirmed yet','easy-form-builder'),
			/* translators: Email test headline when the testing service did not accept the test, so nothing was sent */
			"emailTestStartFailedTitle" => static fn() => esc_html__('The test could not start','easy-form-builder'),
			"emailTestStartFailedSub" => static fn() => esc_html__('Nothing was sent yet, so this says nothing about your email. Try again later.','easy-form-builder'),
			/* translators: Email test headline when no usable answer about delivery came back */
			"emailTestUnknownTitle" => static fn() => esc_html__('Delivery result unknown','easy-form-builder'),
			"emailTestUnreachableSub" => static fn() => esc_html__('Your site got no answer from the testing service, so delivery was not checked. This does not mean the email failed.','easy-form-builder'),
			"emailTestInvalidResponseSub" => static fn() => esc_html__('An answer came back that could not be read, so delivery was not checked. Try again later.','easy-form-builder'),
			"emailTestTimeoutUnknownSub" => static fn() => esc_html__('No final answer arrived in time. Delivery is unknown, not failed. Try again later.','easy-form-builder'),
			"emailTestExpiredHandedOffSub" => static fn() => esc_html__('WordPress sent the email, but it did not reach the test mailbox before the time limit.','easy-form-builder'),
			"emailTestFormsSeparate" => static fn() => esc_html__('Form submissions and email status are checked separately.','easy-form-builder'),
			/* translators: Label of a collapsible section with raw error text from the email test */
			"emailTestTechnicalDetails" => static fn() => esc_html__('Technical details','easy-form-builder'),
			/* translators: Sentence lead-in; the email address is appended after it */
			"emailServerWorkingReportLead" => static fn() => esc_html__('Your email server is working. A detailed HTML report has been sent to','easy-form-builder'),
			/* translators: Sentence lead-in; the email address is appended after it */
			"emailSpamReportLead" => static fn() => esc_html__('A complete email health report — including your spam score, deliverability details, and recommendations — will be sent within the next few minutes to','easy-form-builder'),
			"upgradeRequired" => static fn() => esc_html__('Upgrade required','easy-form-builder'),

			/* The auto-save restore prompt. "Yes"/"No" said nothing about which
			   button kept the draft, so both choices are named. */
			"restoreAutoSaveTitle" => static fn() => esc_html__('An auto-saved version exists','easy-form-builder'),
			/* translators: Button that restores the auto-saved draft */
			"restoreIt" => static fn() => esc_html__('Restore it','easy-form-builder'),
			/* translators: Button that discards the auto-saved draft and starts over */
			"startFresh" => static fn() => esc_html__('Start fresh','easy-form-builder'),
			/* translators: Label before the date and time the draft was auto-saved */
			"lastSaved" => static fn() => esc_html__('Last saved','easy-form-builder'),

			/* translators: Delivery details box title */
			"deliveryDetailsTitle" => static fn() => esc_html__('Delivery Details','easy-form-builder'),
			/* translators: Label for the email address the test was sent to */
			"testSentTo" => static fn() => esc_html__('Test sent to','easy-form-builder'),
			/* translators: Label for the email subject used in the delivery test */
			"emailSubjectLabel" => static fn() => esc_html__('Email subject','easy-form-builder'),
			/* translators: Label for the sender email address shown in delivery details */
			"senderAddress" => static fn() => esc_html__('Sender address','easy-form-builder'),
			/* translators: Label showing whether the test email was received */
			"emailReceived" => static fn() => esc_html__('Email received','easy-form-builder'),
			/* translators: Label showing whether the email subject line matched the expected value */
			"subjectMatched" => static fn() => esc_html__('Subject matched','easy-form-builder'),
			/* translators: Label showing whether the unique verification hash in the email matched */
			"uniqueCodeVerified" => static fn() => esc_html__('Unique code verified','easy-form-builder'),
			/* translators: Label showing how many seconds the test waited for the email */
			"timeWaited" => static fn() => esc_html__('Time waited','easy-form-builder'),
			/* translators: Label showing the maximum wait time before the test expires */
			"maxWaitTime" => static fn() => esc_html__('Max wait time','easy-form-builder'),
			/* translators: Label showing the reason email delivery failed */
			"failureReason" => static fn() => esc_html__('Failure reason','easy-form-builder'),

			/* translators: Diagnostics section title — & is an ampersand */
			"diagnosisTitle" => static fn() => esc_html__('Diagnosis & Troubleshooting','easy-form-builder'),
			/* translators: Heading for the list of possible reasons email failed */
			"possibleCauses" => static fn() => esc_html__('Possible causes','easy-form-builder'),
			/* translators: Heading for the list of recommended next troubleshooting steps */
			"whatToCheckNext" => static fn() => esc_html__('What to check next','easy-form-builder'),

			/* translators: Recommendations section title shown in email test result */
			"recommendations" => static fn() => esc_html__('Recommendations','easy-form-builder'),
			/* translators: Score label in email test result badge. %s is replaced with the numeric score value (e.g. "Score: 8") */
			"score" => static fn() => esc_html__('Score: %s','easy-form-builder'),
			/* translators: Upgrade button label shown when a higher plan is required */
			"upgrade" => static fn() => esc_html__('Upgrade','easy-form-builder'),

			/* translators: Status message shown while waiting for the test email to arrive */
			"waitingForEmail" => static fn() => esc_html__('Waiting for the test email to arrive…','easy-form-builder'),
			/* translators: Status message shown when the test email is delayed */
			"emailOnItsWay" => static fn() => esc_html__('Email is on its way — still waiting for delivery confirmation.','easy-form-builder'),
			/* translators: Status message shown when no test email arrived before expiry */
			"emailNeverArrived" => static fn() => esc_html__('No email arrived during the test window.','easy-form-builder'),
			/* translators: Status message shown while polling for test results */
			"stillChecking" => static fn() => esc_html__('Still checking — please wait a moment…','easy-form-builder'),
			/* translators: Status message shown when the email server test begins */
			"startingEmailTest" => static fn() => esc_html__('Starting email delivery test…','easy-form-builder'),
			/* translators: Status message shown after the test email has been sent */
			"testEmailSent" => static fn() => esc_html__('WordPress accepted and sent the message. Waiting for it to arrive…','easy-form-builder'),
			/* translators: Connection error message with HTTP status code. %s is replaced with the error code (e.g. "Code: 500") */
			"connectionErrorCode" => static fn() => esc_html__('Connection error. Please refresh the page and try again. (Code: %s)','easy-form-builder'),

			/* translators: Form template field labels */
			"fullName" => static fn() => esc_html__('Full Name','easy-form-builder'),
			"emailAddress" => static fn() => esc_html__('Email Address','easy-form-builder'),
			"areaCode" => static fn() => esc_html__('Area Code','easy-form-builder'),
			"city" => static fn() => esc_html__('City','easy-form-builder'),
			"comment" => static fn() => esc_html__('Comment','easy-form-builder'),
			"personalInformation" => static fn() => esc_html__('Personal Information','easy-form-builder'),
			"streetAddress" => static fn() => esc_html__('Street Address','easy-form-builder'),
			"streetAddressLine2" => static fn() => esc_html__('Street Address Line 2','easy-form-builder'),
			"stateProvinceLabel" => static fn() => esc_html__('State / Province','easy-form-builder'),
			"selectAVehicle" => static fn() => esc_html__('Select a Vehicle','easy-form-builder'),
			"pickupDate" => static fn() => esc_html__('Pickup Date','easy-form-builder'),
			"pickupAddress" => static fn() => esc_html__('Pickup Address','easy-form-builder'),
			"pickupCity" => static fn() => esc_html__('Pickup City','easy-form-builder'),
			"pickupStateProvince" => static fn() => esc_html__('Pickup State / Province','easy-form-builder'),
			"dropoffDate" => static fn() => esc_html__('Dropoff Date','easy-form-builder'),
			"dropoffAddress" => static fn() => esc_html__('Dropoff Address','easy-form-builder'),
			"dropoffCity" => static fn() => esc_html__('Dropoff City','easy-form-builder'),
			"dropoffStateProvince" => static fn() => esc_html__('Dropoff State / Province','easy-form-builder'),
			"selectADate" => static fn() => esc_html__('Select a Date','easy-form-builder'),
			"exEmailExample" => static fn() => esc_html__('ex: example@mail.com','easy-form-builder'),
			"howCanWeHelpYou" => static fn() => esc_html__('How can we help you?','easy-form-builder'),

			/* translators: Form template option values */
			"optionNo" => static fn() => esc_html__('No','easy-form-builder'),
			"optionSomewhat" => static fn() => esc_html__('Somewhat','easy-form-builder'),
			"optionNotObserved" => static fn() => esc_html__('Not Observed','easy-form-builder'),
			"optionOther" => static fn() => esc_html__('Other','easy-form-builder'),
			"optionNone" => static fn() => esc_html__('None','easy-form-builder'),
			"optionMale" => static fn() => esc_html__('Male','easy-form-builder'),
			"optionFemale" => static fn() => esc_html__('Female','easy-form-builder'),
			"optionEnglish" => static fn() => esc_html__('English','easy-form-builder'),
			"optionFrench" => static fn() => esc_html__('French','easy-form-builder'),
			"optionGerman" => static fn() => esc_html__('German','easy-form-builder'),
			"optionRussian" => static fn() => esc_html__('Russian','easy-form-builder'),
			"optionPortuguese" => static fn() => esc_html__('Portuguese','easy-form-builder'),
			"optionHindi" => static fn() => esc_html__('Hindi','easy-form-builder'),
			"optionPasta" => static fn() => esc_html__('Pasta','easy-form-builder'),
			"optionPizza" => static fn() => esc_html__('Pizza','easy-form-builder'),
			"optionFishSeafood" => static fn() => esc_html__('Fish and seafood','easy-form-builder'),
			"optionVegetables" => static fn() => esc_html__('Vegetables','easy-form-builder'),
			"optionGeneralQuestion" => static fn() => esc_html__('General question','easy-form-builder'),
			"optionFeatureRequest" => static fn() => esc_html__('Feature request','easy-form-builder'),
			"optionBugReport" => static fn() => esc_html__('Bug report','easy-form-builder'),
			"optionMyAccount" => static fn() => esc_html__('My account','easy-form-builder'),
			"optionComments" => static fn() => esc_html__('Comments','easy-form-builder'),
			"optionQuestions" => static fn() => esc_html__('Questions','easy-form-builder'),
			"optionBugReports" => static fn() => esc_html__('Bug Reports','easy-form-builder'),
			"optionFeatureRequestT" => static fn() => esc_html__('Feature Request','easy-form-builder'),
			"optionVegetarian" => static fn() => esc_html__('Vegetarian','easy-form-builder'),
			"optionVegan" => static fn() => esc_html__('Vegan','easy-form-builder'),
			"optionKosher" => static fn() => esc_html__('Kosher','easy-form-builder'),
			"optionGlutenFree" => static fn() => esc_html__('Gluten-free','easy-form-builder'),

			/* translators: Form template vehicle options */
			"optionLimousine" => static fn() => esc_html__('Limousine','easy-form-builder'),
			"optionExecutiveLimousine" => static fn() => esc_html__('Executive Limousine','easy-form-builder'),
			"optionSuvLimousine" => static fn() => esc_html__('SUV Limousine','easy-form-builder'),
			"optionCoupe" => static fn() => esc_html__('COUPE','easy-form-builder'),
			"optionSportsCar" => static fn() => esc_html__('SPORTS CAR','easy-form-builder'),
			"optionConvertible" => static fn() => esc_html__('CONVERTIBLE','easy-form-builder'),

			/* translators: Form template salon service options */
			"optionCutShape" => static fn() => esc_html__('Cut - Shape','easy-form-builder'),
			"optionCurlyCut" => static fn() => esc_html__('Curly Cut','easy-form-builder'),
			"optionHairColor" => static fn() => esc_html__('Hair Color','easy-form-builder'),

			/* translators: Form template additional field labels */
			"anySpecialInstructions" => static fn() => esc_html__('Any special instructions?','easy-form-builder'),
			"additionalInformation" => static fn() => esc_html__('Additional Information','easy-form-builder'),
			"positionApplyingFor" => static fn() => esc_html__('Position Applying For','easy-form-builder'),
			"yourName" => static fn() => esc_html__('Your Name','easy-form-builder'),
			"notSure" => static fn() => esc_html__('Not Sure','easy-form-builder'),
			"website" => static fn() => esc_html__('Website','easy-form-builder'),
			"accountingQuestion" => static fn() => esc_html__('Accounting & Sell question','easy-form-builder'),
			"technicalQuestion" => static fn() => esc_html__('Technical & support question','easy-form-builder'),

			/* translators: Form template salon service options */
			"optionHighlights" => static fn() => esc_html__('Highlights','easy-form-builder'),
			"optionTwistOut" => static fn() => esc_html__('Twist-Out','easy-form-builder'),
			"optionTrim" => static fn() => esc_html__('Trim','easy-form-builder'),
			"optionTwoStrandTwists" => static fn() => esc_html__('Two-Strand Twists','easy-form-builder'),
			"optionNailPolish" => static fn() => esc_html__('Nail Polish','easy-form-builder'),
			"optionNailCare" => static fn() => esc_html__('Nail Care','easy-form-builder'),
			"optionMakeup" => static fn() => esc_html__('Make-up','easy-form-builder'),
			"optionIronCurling" => static fn() => esc_html__('Iron/Curling','easy-form-builder'),
			"optionTreatments" => static fn() => esc_html__('Treatments','easy-form-builder'),
			"optionShampooBlowdry" => static fn() => esc_html__('Shampoo & Blowdry','easy-form-builder'),
			"optionStraighteningPerming" => static fn() => esc_html__('Straightening and Perming','easy-form-builder'),
			"optionWashGo" => static fn() => esc_html__('Wash & Go','easy-form-builder'),
			"optionWaxing" => static fn() => esc_html__('Waxing','easy-form-builder'),

			/* translators: Form template graphic design type options */
			"optionFlyer" => static fn() => esc_html__('Flyer','easy-form-builder'),
			"optionBusinessCard" => static fn() => esc_html__('Business Card','easy-form-builder'),
			"optionPostCard" => static fn() => esc_html__('Post Card','easy-form-builder'),
			"optionBrochure" => static fn() => esc_html__('Brochure (trifold)','easy-form-builder'),
			"optionLogo" => static fn() => esc_html__('Logo','easy-form-builder'),
			"optionBanner" => static fn() => esc_html__('Banner','easy-form-builder'),

			/* translators: Form template party food options */
			"optionMains" => static fn() => esc_html__('Mains','easy-form-builder'),
			"optionSalad" => static fn() => esc_html__('Salad','easy-form-builder'),
			"optionDessert" => static fn() => esc_html__('Dessert','easy-form-builder'),
			"optionDrinks" => static fn() => esc_html__('Drinks','easy-form-builder'),
			"optionSidesAppetizers" => static fn() => esc_html__('Sides/Appetizers','easy-form-builder'),

			/* translators: Statistic labels shown under public survey/poll result charts */
			"pcResponses" => static fn() => esc_html__('Responses','easy-form-builder'),
			"pcAverage" => static fn() => esc_html__('Average','easy-form-builder'),
			"pcMin" => static fn() => esc_html__('Min','easy-form-builder'),
			"pcMax" => static fn() => esc_html__('Max','easy-form-builder'),
			"pcAvgLength" => static fn() => esc_html__('Avg Length','easy-form-builder'),

			/* translators: F01 builder: label of the select that picks an input format (phone, national ID, IBAN ...) for a text field */
			"mskFormat" => static fn() => esc_html__('Format / mask','easy-form-builder'),
			/* translators: F01 builder: "no input format" option, and "no check digit" option */
			"mskNone" => static fn() => esc_html__('None','easy-form-builder'),
			/* translators: F01 builder: option that lets the admin type their own input mask */
			"mskCustom" => static fn() => esc_html__('Custom mask','easy-form-builder'),
			/* translators: F01 builder: help under the custom mask box. Keep 9, a, * and [ ] exactly as they are; they are mask tokens */
			"mskCustomHelp" => static fn() => esc_html__('Use 9 for a digit, a for a letter, * for a letter or digit and [ ] for an optional part.','easy-form-builder'),
			/* translators: F01 builder: label of the live preview of a custom mask */
			"mskPreview" => static fn() => esc_html__('Preview','easy-form-builder'),
			/* translators: F01 builder: select of the check-digit algorithm (Luhn, IBAN ...) for a custom mask */
			"mskChecksum" => static fn() => esc_html__('Check digit','easy-form-builder'),
			/* translators: F01 builder: check-digit algorithm option; Luhn is a proper name */
			"mskCsLuhn" => static fn() => esc_html__('Luhn (card numbers)','easy-form-builder'),
			/* translators: F01 builder: check-digit algorithm option; keep "IBAN" and "MOD 97-10" */
			"mskCsIban" => static fn() => esc_html__('IBAN (MOD 97-10)','easy-form-builder'),
			/* translators: F01 builder: check-digit algorithm option (Iranian national ID number) */
			"mskCsIrNc" => static fn() => esc_html__('Iranian national code','easy-form-builder'),
			/* translators: F01 builder: check-digit algorithm option; Verhoeff and Aadhaar are proper names */
			"mskCsVerhoeff" => static fn() => esc_html__('Verhoeff (Aadhaar)','easy-form-builder'),
			/* translators: F01 builder: radio group that decides how a formatted value is stored in the entries */
			"mskStore" => static fn() => esc_html__('Save the value','easy-form-builder'),
			/* translators: F01 builder: store digits only / +98912... (no spaces or dashes) */
			"mskStoreCanonical" => static fn() => esc_html__('Clean value (recommended)','easy-form-builder'),
			/* translators: F01 builder: store the value with its spaces and dashes, as formatted on screen */
			"mskStoreDisplay" => static fn() => esc_html__('As shown to the visitor','easy-form-builder'),
			/* translators: F01 builder: toggle that applies a stricter (community, unofficial) rule to a format */
			"mskStrict" => static fn() => esc_html__('Strict format','easy-form-builder'),
			/* translators: F01 builder: badge / tooltip on formats whose rules were not confirmed with an official source */
			"mskUnverified" => static fn() => esc_html__('Not checked against an official source','easy-form-builder'),
			/* translators: F01 builder: error when a custom mask has an unclosed [ or {, is too long or has no 9, a or * slot */
			"mskInvalidMask" => static fn() => esc_html__('This mask is not valid.','easy-form-builder'),
			/* translators: F01 builder: shown in the format select while the list loads */
			"mskLoading" => static fn() => esc_html__('Loading formats…','easy-form-builder'),
			/* translators: F01 builder: confirm dialog when a format is chosen on a field that has min/max length */
			"mskLenReplaced" => static fn() => esc_html__('This format sets the length. Remove the minimum and maximum length?','easy-form-builder'),
			/* translators: F01 builder: group name for formats that are not tied to one country (IBAN, card, dates) */
			"mskIntl" => static fn() => esc_html__('International','easy-form-builder'),
			/* translators: F01 builder: second help line under the custom mask box. Keep A, &, a and * as they are; they are mask tokens */
			"mskCustomHelpCase" => static fn() => esc_html__('A and & work like a and * and turn letters into capitals.','easy-form-builder'),
			/* translators: F01 builder: third help line under the custom mask box. Keep || and the example mask exactly as they are */
			"mskCustomHelpAlt" => static fn() => esc_html__('Separate masks with || to accept any of them, for example (99) 9999-9999||(99) 99999-9999.','easy-form-builder'),
			/* translators: F01 builder: select that turns the letters of a custom-mask field into capitals or small letters */
			"mskCase" => static fn() => esc_html__('Letter case','easy-form-builder'),
			/* translators: F01 builder, letter case option: keep the letters as the visitor types them */
			"mskCaseNone" => static fn() => esc_html__('As typed','easy-form-builder'),
			/* translators: F01 builder, letter case option: capitals; write it in capitals where the script has case */
			"mskCaseUpper" => static fn() => esc_html__('UPPERCASE','easy-form-builder'),
			/* translators: F01 builder, letter case option: small letters */
			"mskCaseLower" => static fn() => esc_html__('lowercase','easy-form-builder'),
			/* translators: F01 builder: select of the on-screen keyboard phones show for a field (HTML inputmode) */
			"mskKeyboard" => static fn() => esc_html__('Mobile keyboard','easy-form-builder'),
			/* translators: F01 builder, mobile keyboard option: chosen from the field format, or the phone default */
			"mskKbAuto" => static fn() => esc_html__('Automatic','easy-form-builder'),
			/* translators: F01 builder, mobile keyboard option: the normal letters keyboard */
			"mskKbText" => static fn() => esc_html__('Text','easy-form-builder'),
			/* translators: F01 builder, mobile keyboard option: digits only */
			"mskKbNumeric" => static fn() => esc_html__('Numbers','easy-form-builder'),
			/* translators: F01 builder, mobile keyboard option: digits and a decimal separator */
			"mskKbDecimal" => static fn() => esc_html__('Numbers with decimals','easy-form-builder'),
			/* translators: F01 builder, mobile keyboard option: telephone keypad with + * # */
			"mskKbTel" => static fn() => esc_html__('Phone keypad','easy-form-builder'),
			/* translators: F01 builder, mobile keyboard option: keyboard with @ and . */
			"mskKbEmail" => static fn() => esc_html__('Email','easy-form-builder'),
			/* translators: F01 builder, mobile keyboard option: keyboard with / and .com */
			"mskKbUrl" => static fn() => esc_html__('Web address','easy-form-builder'),
			/* translators: F01 builder, mobile keyboard option: no on-screen keyboard, for fields that open their own picker */
			"mskKbNone" => static fn() => esc_html__('No keyboard (custom widget)','easy-form-builder'),
			/* translators: F01 visitor error. %1$s: the field label, %2$s: an example of the expected format such as 0912 345 6789 */
			"mskFormat_" => static fn() => esc_html__('The %1$s field is not in the correct format (example: %2$s).','easy-form-builder'),
			/* translators: F01 visitor error when the check digit of an ID, card or IBAN is wrong. %s: the field label */
			"mskChecksum_" => static fn() => esc_html__('%s is not valid. Please check the digits for typos.','easy-form-builder'),
			/* translators: F01 visitor error for an impossible value (a date that does not exist, a reserved number). %s: the field label */
			"mskRule_" => static fn() => esc_html__('%s contains a value that is not possible, for example a date that does not exist.','easy-form-builder'),
			/* translators: F01 visitor error when a number is below the minimum, above the maximum or negative where not allowed. %s: the field label */
			"mskRange_" => static fn() => esc_html__('%s is outside the allowed range.','easy-form-builder'),
			/* translators: F01 builder: format option for numbers and money amounts with separators */
			"mskNumeric" => static fn() => esc_html__('Number or amount','easy-form-builder'),
			/* translators: F01 builder, number format: the character between groups of digits (1,234,567) */
			"mskNumGroup" => static fn() => esc_html__('Thousands separator','easy-form-builder'),
			/* translators: F01 builder, number format: the character before the decimals (12.5 or 12,5) */
			"mskNumRadix" => static fn() => esc_html__('Decimal separator','easy-form-builder'),
			/* translators: F01 builder, number format: how many digits after the decimal separator */
			"mskNumDigits" => static fn() => esc_html__('Decimal places','easy-form-builder'),
			/* translators: F01 builder, number format: 12.5 is shown and saved as 12.50 */
			"mskNumFixed" => static fn() => esc_html__('Always show all decimal places','easy-form-builder'),
			/* translators: F01 builder, number format */
			"mskNumNegative" => static fn() => esc_html__('Allow negative numbers','easy-form-builder'),
			/* translators: F01 builder, number format */
			"mskNumMin" => static fn() => esc_html__('Minimum value','easy-form-builder'),
			/* translators: F01 builder, number format */
			"mskNumMax" => static fn() => esc_html__('Maximum value','easy-form-builder'),
			/* translators: F01 builder, number format: for example a currency sign such as $ */
			"mskNumPrefix" => static fn() => esc_html__('Text before the number','easy-form-builder'),
			/* translators: F01 builder, number format: for example a unit such as kg or a currency name */
			"mskNumSuffix" => static fn() => esc_html__('Text after the number','easy-form-builder'),
			/* translators: F01 builder, number format: thousands (1,234,567) or Indian lakh (12,34,567) */
			"mskNumGrouping" => static fn() => esc_html__('Digit grouping','easy-form-builder'),
			/* translators: F01 builder, digit grouping option; keep the example digits */
			"mskNumThousand" => static fn() => esc_html__('Thousands (1,234,567)','easy-form-builder'),
			/* translators: F01 builder, digit grouping option (Indian numbering); keep the example digits */
			"mskNumLakh" => static fn() => esc_html__('Lakh (12,34,567)','easy-form-builder'),
			/* translators: F01 builder, thousands separator option */
			"mskNumNoGroup" => static fn() => esc_html__('No separator','easy-form-builder'),
			/* translators: F01 builder, thousands separator option: a space character */
			"mskNumSpace" => static fn() => esc_html__('Space','easy-form-builder'),
			/* translators: F01 visitor error when a formatted field is only partly filled. %s: the field label */
			"mskIncomplete_" => static fn() => esc_html__('Please complete the %s field.','easy-form-builder'),
			/* translators: F03 builder switch: refuse a value that an earlier entry of this form already used */
			"tvUnique" => static fn() => esc_html__('Accept each value only once','easy-form-builder'),
			/* translators: F03 builder note under the unique switch */
			"tvUniqueHint" => static fn() => esc_html__('Checked when the form is sent. Earlier entries are checked too.','easy-form-builder'),
			/* translators: F03 phase 2 builder select under "Accept each value only once": how two values are compared */
			"tvUniqueCase" => static fn() => esc_html__('Compare values','easy-form-builder'),
			/* translators: F03 phase 2 option of "Compare values"; keep the example names */
			"tvUniqueCi" => static fn() => esc_html__('Ignore upper and lower case (Ali = ali)','easy-form-builder'),
			/* translators: F03 phase 2 option of "Compare values"; keep the example letters as they are */
			"tvUniqueFold" => static fn() => esc_html__('Also ignore Arabic and Persian letter forms (ي = ی, ك = ک)','easy-form-builder'),
			/* translators: F03 phase 2 option of "Compare values"; keep the example names */
			"tvUniqueCs" => static fn() => esc_html__('Exactly as typed (Ali ≠ ali)','easy-form-builder'),
			/* translators: F03 J1 builder switch on an email field */
			"tvSuggest" => static fn() => esc_html__('Suggest a fix for common email typos','easy-form-builder'),
			/* translators: F03 J1 builder note under the typo switch; keep the example address */
			"tvSuggestHint" => static fn() => esc_html__('For example "Did you mean name@gmail.com?". The visitor can still send what they typed.','easy-form-builder'),
			/* translators: F03 J3 builder: the name attribute of the input, for browser autofill or a CRM */
			"tvNameAttr" => static fn() => esc_html__('HTML name attribute (for developers)','easy-form-builder'),
			/* translators: F03 J3 builder note under the name box */
			"tvNameAttrHint" => static fn() => esc_html__('Letters, digits, _ - : . and a letter first. Leave empty to keep the default.','easy-form-builder'),
			/* translators: F03 J3 builder error: the typed name has a character that cannot be used */
			"tvNameBad" => static fn() => esc_html__('Use letters, digits, _ - : . and start with a letter.','easy-form-builder'),
			/* translators: F03 J3 builder error: names such as submit or action break a form */
			"tvNameReserved" => static fn() => esc_html__('This name is reserved by the browser. Please choose another.','easy-form-builder'),
			/* translators: F03 J3 builder error */
			"tvNameDup" => static fn() => esc_html__('Another field of this form already has this name.','easy-form-builder'),
			/* translators: F03 J5 builder: a list the visitor can pick from while typing */
			"tvDatalist" => static fn() => esc_html__('Suggestions while typing (one per line)','easy-form-builder'),
			/* translators: F03 J5 builder note under the suggestion list */
			"tvDatalistHint" => static fn() => esc_html__('The visitor can pick one or type anything else. For a closed list, use a drop-down field.','easy-form-builder'),
			/* translators: F03 J5 builder status. %s: the number of suggestions */
			"tvDatalistCount" => static fn() => esc_html__('%s suggestions','easy-form-builder'),
			/* translators: builder, below the list of suggestions. %1$s: a number (200), %2$s: line numbers, "2, 5" */
			"tvDatalistCut" => static fn() => esc_html__('A suggestion can have up to %1$s characters; these lines were cut: %2$s','easy-form-builder'),
			/* translators: F03 J4 form setting switch */
			"tvDenyEmpty" => static fn() => esc_html__('Do not accept an empty form','easy-form-builder'),
			/* translators: F03 J4 form setting note */
			"tvDenyEmptyHint" => static fn() => esc_html__('A form with nothing filled in, or with only the default values, is not sent, even when no field is required.','easy-form-builder'),
			/* translators: F03 J4 form setting: the visitor message; empty = the default sentence */
			"tvDenyEmptyMsg" => static fn() => esc_html__('Message for an empty form','easy-form-builder'),
			/* translators: F03 builder switch: the field shows its default value and the visitor cannot change it */
			"tvReadonly" => static fn() => esc_html__('Read-only','easy-form-builder'),
			/* translators: F03 builder: short text shown before the input box, e.g. +98 or $ */
			"tvPrefix" => static fn() => esc_html__('Prefix','easy-form-builder'),
			/* translators: F03 builder: short text shown after the input box, e.g. kg or .com */
			"tvSuffix" => static fn() => esc_html__('Suffix','easy-form-builder'),
			/* translators: F03 builder: where the field description is shown */
			"tvHelpPlace" => static fn() => esc_html__('Show the description','easy-form-builder'),
			/* translators: F03 builder option of "Show the description" */
			"tvHelpBelow" => static fn() => esc_html__('Below the field','easy-form-builder'),
			/* translators: F03 builder option of "Show the description" */
			"tvHelpAbove" => static fn() => esc_html__('Above the field','easy-form-builder'),
			/* translators: F03 builder option of "Show the description" */
			"tvHelpFocus" => static fn() => esc_html__('While the field is in focus','easy-form-builder'),
			/* translators: F03 builder option of "Show the description": a small help button next to the label */
			"tvHelpTip" => static fn() => esc_html__('Behind a help button','easy-form-builder'),
			/* translators: F03 builder group title */
			"tvWords" => static fn() => esc_html__('Word limit','easy-form-builder'),
			/* translators: F03 builder */
			"tvMinWords" => static fn() => esc_html__('Minimum words','easy-form-builder'),
			/* translators: F03 builder */
			"tvMaxWords" => static fn() => esc_html__('Maximum words','easy-form-builder'),
			/* translators: F03 builder: a live counter under the field */
			"tvCounter" => static fn() => esc_html__('Counter','easy-form-builder'),
			/* translators: F03 builder counter option */
			"tvCntNone" => static fn() => esc_html__('No counter','easy-form-builder'),
			/* translators: F03 builder counter option */
			"tvCntChars" => static fn() => esc_html__('Characters','easy-form-builder'),
			/* translators: F03 builder counter option */
			"tvCntWords" => static fn() => esc_html__('Words','easy-form-builder'),
			/* translators: F03 builder counter style option */
			"tvCntRemaining" => static fn() => esc_html__('Show what is left','easy-form-builder'),
			/* translators: F03 builder counter style option */
			"tvCntUsed" => static fn() => esc_html__('Show what is used','easy-form-builder'),
			/* translators: F03 builder: a regular expression the value must match */
			"tvPattern" => static fn() => esc_html__('Custom pattern (regular expression)','easy-form-builder'),
			/* translators: F03 builder switch for the pattern */
			"tvPatternCase" => static fn() => esc_html__('Ignore upper and lower case','easy-form-builder'),
			/* translators: F03 builder switch: Persian and Arabic digits count as 0-9 for the pattern */
			"tvPatternAscii" => static fn() => esc_html__('Treat Persian and Arabic digits as 0-9','easy-form-builder'),
			/* translators: F03 builder: a box to try the pattern; one value per line */
			"tvPatternTest" => static fn() => esc_html__('Try some values, one per line','easy-form-builder'),
			/* translators: F03 builder note under the pattern box */
			"tvPatternHint" => static fn() => esc_html__('The whole value must match. You do not need ^ or $.','easy-form-builder'),
			/* translators: F03 builder error. %s: why the pattern cannot be used */
			"tvPatternBad" => static fn() => esc_html__('This pattern cannot be used: %s','easy-form-builder'),
			/* translators: F03 builder pattern test result for one line */
			"tvPatternOk" => static fn() => esc_html__('Accepted','easy-form-builder'),
			/* translators: F03 builder pattern test result for one line */
			"tvPatternNo" => static fn() => esc_html__('Refused','easy-form-builder'),
			/* translators: F03 builder group title */
			"tvEmailDomains" => static fn() => esc_html__('Email domains','easy-form-builder'),
			/* translators: F03 builder option */
			"tvDomNone" => static fn() => esc_html__('Any domain','easy-form-builder'),
			/* translators: F03 builder option */
			"tvDomAllow" => static fn() => esc_html__('Only these domains','easy-form-builder'),
			/* translators: F03 builder option */
			"tvDomDeny" => static fn() => esc_html__('Block these domains','easy-form-builder'),
			/* translators: F03 builder note under the domain list */
			"tvDomHint" => static fn() => esc_html__('Separate with commas: example.com, *.edu, name@example.com','easy-form-builder'),
			/* translators: F03 builder after normalizing the list. %1$s: accepted count, %2$s: refused count */
			"tvDomCount" => static fn() => esc_html__('%1$s accepted, %2$s not understood','easy-form-builder'),
			/* translators: F03 builder switch on a password field */
			"tvPwConfirm" => static fn() => esc_html__('Ask to type the password twice','easy-form-builder'),
			/* translators: F03 builder switch on a password field */
			"tvPwMeter" => static fn() => esc_html__('Show password strength','easy-form-builder'),
			/* translators: F03 builder select on a password field */
			"tvPwMin" => static fn() => esc_html__('Minimum strength','easy-form-builder'),
			/* translators: F03 builder switch on a password field */
			"tvPwToggle" => static fn() => esc_html__('Show-password button','easy-form-builder'),
			/* translators: F03 builder minimum strength option */
			"tvPwNone" => static fn() => esc_html__('No minimum','easy-form-builder'),
			/* translators: F03 builder group of the per-rule error messages */
			"tvErrMsgs" => static fn() => esc_html__('Error messages','easy-form-builder'),
			/* translators: F03 builder note. %s is written as is */
			"tvErrMsgsHint" => static fn() => esc_html__('Leave empty to use the default message. %s is replaced by the field label.','easy-form-builder'),
			/* translators: F03 builder progress while earlier entries are checked. %s: number of entries */
			"tvBackfill" => static fn() => esc_html__('Checking %s earlier entries for duplicates…','easy-form-builder'),
			/* translators: F03 builder after the check. %s: number of earlier duplicate entries found */
			"tvBackfillDone" => static fn() => esc_html__('Earlier entries checked. Duplicates already stored: %s','easy-form-builder'),
			/* translators: F03 visitor counter under a field. %s: number */
			"tvCharsLeft" => static fn() => esc_html__('%s characters left','easy-form-builder'),
			/* translators: F03 visitor counter under a field. %s: number */
			"tvWordsLeft" => static fn() => esc_html__('%s words left','easy-form-builder'),
			/* translators: F03 visitor counter under a field. %1$s: used, %2$s: maximum */
			"tvCharsUsed" => static fn() => esc_html__('%1$s of %2$s characters','easy-form-builder'),
			/* translators: F03 visitor counter under a field. %1$s: used, %2$s: maximum */
			"tvWordsUsed" => static fn() => esc_html__('%1$s of %2$s words','easy-form-builder'),
			/* translators: F03 hidden hint for screen readers. %s: number */
			"tvLimitHint" => static fn() => esc_html__('Up to %s characters','easy-form-builder'),
			/* translators: F03 hidden hint for screen readers. %s: number */
			"tvLimitWordsHint" => static fn() => esc_html__('Up to %s words','easy-form-builder'),
			/* translators: F03 button on a password field */
			"tvPwShow" => static fn() => esc_html__('Show password','easy-form-builder'),
			/* translators: F03 button on a password field */
			"tvPwHide" => static fn() => esc_html__('Hide password','easy-form-builder'),
			/* translators: F16 hidden word read by screen readers before a field's error message */
			"a11yErrPrefix" => static fn() => esc_html__('Error:','easy-form-builder'),
			/* translators: F16 title of the error list at the top of a form with one problem */
			"a11yErrSumOne" => static fn() => esc_html__('There is a problem','easy-form-builder'),
			/* translators: F16 title of the error list at the top of a form. %s: number of problems */
			"a11yErrSumN" => static fn() => esc_html__('%s problems need your attention','easy-form-builder'),
			/* translators: F16 hidden name of a form step for screen readers. %1$s: step number, %2$s: number of steps, %3$s: step name */
			"a11yStepOf" => static fn() => esc_html__('Step %1$s of %2$s: %3$s','easy-form-builder'),
			/* translators: F16 announced when the visitor moves to another step. %1$s: step number, %2$s: number of steps */
			"a11yStepNow" => static fn() => esc_html__('Step %1$s of %2$s','easy-form-builder'),
			/* translators: F16 button that stops the redirect after a form is sent */
			"a11yStay" => static fn() => esc_html__('Stay on this page','easy-form-builder'),
			/* translators: F16 form builder setting: when the visitor's answers are checked */
			"a11yValTiming" => static fn() => esc_html__('Check fields','easy-form-builder'),
			/* translators: F16 form builder: option of "Check fields" */
			"a11yValBlur" => static fn() => esc_html__('When the visitor leaves a field (recommended)','easy-form-builder'),
			/* translators: F16 form builder: option of "Check fields" */
			"a11yValChange" => static fn() => esc_html__('When the value changes (previous behaviour)','easy-form-builder'),
			/* translators: F16 form builder switch */
			"a11yErrSummary" => static fn() => esc_html__('Show a list of problems at the top of the form','easy-form-builder'),
			/* translators: F16 form builder switch */
			"a11yWarnUnsaved" => static fn() => esc_html__('Warn visitors who leave a half-filled form','easy-form-builder'),
			/* translators: F16 form builder: what the browser may fill into a field */
			"a11yAutocomplete" => static fn() => esc_html__('Browser autofill','easy-form-builder'),
			/* translators: F16 form builder: "Browser autofill" option */
			"a11yAcAuto" => static fn() => esc_html__('Automatic','easy-form-builder'),
			/* translators: F16 form builder: "Browser autofill" option */
			"a11yAcOff" => static fn() => esc_html__('Off','easy-form-builder'),
			/* translators: F17: label of the single name field */
			"nmFull" => static fn() => esc_html__('Full name','easy-form-builder'),
			/* translators: F17: label of the name title (Mr, Mrs, Dr …) */
			"nmPrefix" => static fn() => esc_html__('Title','easy-form-builder'),
			"nmMiddle" => static fn() => esc_html__('Middle name','easy-form-builder'),
			"nmFather" => static fn() => esc_html__('Father\'s name','easy-form-builder'),
			"nmGrandfather" => static fn() => esc_html__('Grandfather\'s name','easy-form-builder'),
			"nmFamily" => static fn() => esc_html__('Family name','easy-form-builder'),
			/* translators: F17 form builder: a name format */
			"nmFmtFull" => static fn() => esc_html__('Single field','easy-form-builder'),
			"nmFmtFl" => static fn() => esc_html__('First and last name','easy-form-builder'),
			"nmFmtPfl" => static fn() => esc_html__('With title','easy-form-builder'),
			"nmFmtFml" => static fn() => esc_html__('With middle name','easy-form-builder'),
			"nmFmtAr4" => static fn() => esc_html__('Four-part Arabic name','easy-form-builder'),
			"nmFmtAr3" => static fn() => esc_html__('Three-part Arabic name','easy-form-builder'),
			/* translators: F17 form builder: title of the format chooser */
			"nmFmtPick" => static fn() => esc_html__('Choose a name format','easy-form-builder'),
			"addrSchPick" => static fn() => esc_html__('Choose an address format','easy-form-builder'),
			/* translators: F17 form builder: badge on the format the site language suggests */
			"nmSuggested" => static fn() => esc_html__('Suggested','easy-form-builder'),
			"cmpAlways" => static fn() => esc_html__('Always use this','easy-form-builder'),
			/* translators: F17 form builder: the name / address group block of a part */
			"cmpGroup" => static fn() => esc_html__('Group','easy-form-builder'),
			"cmpPart" => static fn() => esc_html__('This part','easy-form-builder'),
			"cmpDelGroup" => static fn() => esc_html__('Delete the whole group','easy-form-builder'),
			"nmStrict" => static fn() => esc_html__('Letters only (no digits)','easy-form-builder'),
			"addrCascade" => static fn() => esc_html__('Cities follow the chosen province','easy-form-builder'),
			"addrLookupOpt" => static fn() => esc_html__('Add an address search button','easy-form-builder'),
			"addrLookupNeedsAdr" => static fn() => esc_html__('Address search needs the Address & Postal add-on.','easy-form-builder'),
			"addrLookupPrivacy" => static fn() => esc_html__('Searching sends the address the visitor types to OpenStreetMap.','easy-form-builder'),
			/* translators: F17 form builder: switch on the first part of an address group (the AdnADR add-on) */
			"addrLocateOpt" => static fn() => esc_html__('Add a "Use my location" button','easy-form-builder'),
			"addrLocatePrivacy" => static fn() => esc_html__('The visitor\'s location is sent to OpenStreetMap to find the address, only when they click the button.','easy-form-builder'),
			"addrLocateNeedsAdr" => static fn() => esc_html__('"Use my location" needs the Address & Postal add-on.','easy-form-builder'),
			/* translators: F17 form builder: list of the address groups above that a visitor can copy */
			"addrSameAsOpt" => static fn() => esc_html__('Offer "Same as" another address','easy-form-builder'),
			"addrSameAsNone" => static fn() => esc_html__('No','easy-form-builder'),
			"addrSameAsHelp" => static fn() => esc_html__('The visitor can tick "Same as" to copy an address above of the same format.','easy-form-builder'),
			"addrSameAsNeedsAdr" => static fn() => esc_html__('"Same as" needs the Address & Postal add-on.','easy-form-builder'),
			"addrReqMode" => static fn() => esc_html__('Required parts','easy-form-builder'),
			"addrReqAll" => static fn() => esc_html__('Every required part','easy-form-builder'),
			"addrSaShortOrFullOpt" => static fn() => esc_html__('The short address, or the full National Address','easy-form-builder'),
			/* translators: F17: an address format */
			"addrSchIntl" => static fn() => esc_html__('International','easy-form-builder'),
			"addrSchIr" => static fn() => esc_html__('Iran','easy-form-builder'),
			"addrSchSa" => static fn() => esc_html__('Saudi National Address','easy-form-builder'),
			"addrSchAe" => static fn() => esc_html__('United Arab Emirates','easy-form-builder'),
			"addrSchEg" => static fn() => esc_html__('Egypt','easy-form-builder'),
			"addrSchUs" => static fn() => esc_html__('United States','easy-form-builder'),
			"addrSchUk" => static fn() => esc_html__('United Kingdom','easy-form-builder'),
			"addrSchCa" => static fn() => esc_html__('Canada','easy-form-builder'),
			"addrSchDe" => static fn() => esc_html__('Germany','easy-form-builder'),
			"addrSchJp" => static fn() => esc_html__('Japan','easy-form-builder'),
			"addrSchTr" => static fn() => esc_html__('Türkiye','easy-form-builder'),
			/* translators: F17: label of an address part */
			"addrCountry" => static fn() => esc_html__('Country','easy-form-builder'),
			"addrState" => static fn() => esc_html__('State','easy-form-builder'),
			"addrProvince" => static fn() => esc_html__('Province','easy-form-builder'),
			"addrRegion" => static fn() => esc_html__('Region','easy-form-builder'),
			"addrEmirate" => static fn() => esc_html__('Emirate','easy-form-builder'),
			"addrGovernorate" => static fn() => esc_html__('Governorate','easy-form-builder'),
			"addrPrefecture" => static fn() => esc_html__('Prefecture','easy-form-builder'),
			"addrTown" => static fn() => esc_html__('Town or city','easy-form-builder'),
			"addrCityWard" => static fn() => esc_html__('City, ward or town','easy-form-builder'),
			"addrLine1" => static fn() => esc_html__('Address line 1','easy-form-builder'),
			"addrLine2" => static fn() => esc_html__('Address line 2','easy-form-builder'),
			"addrStreet" => static fn() => esc_html__('Street','easy-form-builder'),
			"addrStreetNo" => static fn() => esc_html__('Street and house number','easy-form-builder'),
			"addrMainStreet" => static fn() => esc_html__('Main street or neighbourhood','easy-form-builder'),
			"addrAlley" => static fn() => esc_html__('Side street or alley','easy-form-builder'),
			"addrPlaque" => static fn() => esc_html__('Plaque','easy-form-builder'),
			"addrFloor" => static fn() => esc_html__('Floor','easy-form-builder'),
			"addrUnit" => static fn() => esc_html__('Unit','easy-form-builder'),
			"addrApartment" => static fn() => esc_html__('Apartment','easy-form-builder'),
			"addrBuildingNo" => static fn() => esc_html__('Building number','easy-form-builder'),
			"addrDistrict" => static fn() => esc_html__('District','easy-form-builder'),
			"addrNeighbourhood" => static fn() => esc_html__('Neighbourhood','easy-form-builder'),
			"addrAdditionalNo" => static fn() => esc_html__('Additional number','easy-form-builder'),
			"addrShortCode" => static fn() => esc_html__('Short address','easy-form-builder'),
			"addrArea" => static fn() => esc_html__('Area','easy-form-builder'),
			"addrBuilding" => static fn() => esc_html__('Building or villa','easy-form-builder'),
			"addrMakani" => static fn() => esc_html__('Makani number','easy-form-builder'),
			"addrPoBox" => static fn() => esc_html__('P.O. Box','easy-form-builder'),
			"addrLandmark" => static fn() => esc_html__('Landmark','easy-form-builder'),
			"addrCounty" => static fn() => esc_html__('County','easy-form-builder'),
			"addrPostcode" => static fn() => esc_html__('Postcode','easy-form-builder'),
			/* translators: F17: the one-line address in entries and e-mails */
			"addrFullLine" => static fn() => esc_html__('Full address','easy-form-builder'),
			/* translators: F17 form: a city list before its province is chosen */
			"addrPickStateFirst" => static fn() => esc_html__('Choose the province first','easy-form-builder'),
			/* translators: F17 form: the city box when the city list cannot load */
			"addrCityManual" => static fn() => esc_html__('Type the city name','easy-form-builder'),
			/* translators: F17 form: %s is the name of the field */
			"addrInvalidX" => static fn() => esc_html__('%s is not valid for this address format.','easy-form-builder'),
			/* translators: F17 form: a typed province or city refused; 1: the name of the field, 2: the characters it may not have (digits, < >), e.g. "1 2 <" */
			"addrPlaceCharsX" => static fn() => esc_html__('%1$s cannot have these characters: %2$s','easy-form-builder'),
			/* translators: F17 form: a typed province or city of more than 100 characters; %s is the name of the field */
			"addrPlaceLongX" => static fn() => esc_html__('%s is too long. Use at most 100 characters.','easy-form-builder'),
			/* translators: F17 form: %s is the name of the field */
			"addrPostalX" => static fn() => esc_html__('Enter a valid postal code for %s.','easy-form-builder'),
			/* translators: F17 form: Saudi National Address */
			"addrSaShortOrFull" => static fn() => esc_html__('Enter the short address, or fill in the full National Address.','easy-form-builder'),
			/* translators: F17 form: %s is the name of the field */
			"nmInvalidX" => static fn() => esc_html__('%s can only have letters, spaces, hyphens, apostrophes and dots.','easy-form-builder'),
			/* translators: F17 form: help under a four-part Arabic name */
			"nmAsOnId" => static fn() => esc_html__('As on your national ID','easy-form-builder'),
			/* translators: F16 form builder: group in the "Browser autofill" list */
			"a11yAcGrpName" => static fn() => esc_html__('Name','easy-form-builder'),
			/* translators: F16 form builder: group in the "Browser autofill" list */
			"a11yAcGrpContact" => static fn() => esc_html__('Contact','easy-form-builder'),
			/* translators: F16 form builder: group in the "Browser autofill" list */
			"a11yAcGrpAddress" => static fn() => esc_html__('Address','easy-form-builder'),
			/* translators: F16 form builder: group in the "Browser autofill" list */
			"a11yAcGrpPay" => static fn() => esc_html__('Payment','easy-form-builder'),
			/* translators: F16 form builder: group in the "Browser autofill" list */
			"a11yAcGrpOther" => static fn() => esc_html__('Other','easy-form-builder'),
			/* translators: F16 phase 2: accessibility check of the form builder (rule A1) */
			"a11yA1" => static fn() => esc_html__('This field has no label. Screen readers cannot say what to type.','easy-form-builder'),
			/* translators: F16 phase 2: accessibility check of the form builder (rule A2) */
			"a11yA2" => static fn() => esc_html__('The label is hidden and only the placeholder says what to type. The placeholder goes away while typing.','easy-form-builder'),
			/* translators: F16 phase 2: accessibility check of the form builder (rule A3) */
			"a11yA3" => static fn() => esc_html__('Two fields in this step have the same label. Give each one its own.','easy-form-builder'),
			/* translators: F16 phase 2: accessibility check of the form builder (rule A4) */
			"a11yA4" => static fn() => esc_html__('The placeholder is long. Instructions are easier to read as help text under the field.','easy-form-builder'),
			/* translators: F16 phase 2: accessibility check of the form builder (rule A5) */
			"a11yA5" => static fn() => esc_html__('A picture choice has no text. People who cannot see the picture cannot choose it.','easy-form-builder'),
			/* translators: F16 phase 2: accessibility check of the form builder (rule A6) */
			"a11yA6" => static fn() => esc_html__('The link text does not say where it goes (for example “click here”).','easy-form-builder'),
			/* translators: F16 phase 2: accessibility check; %s is a contrast ratio such as 2.5 */
			"a11yA7" => static fn() => esc_html__('The text colour is hard to read on the background (contrast %s:1, at least 4.5:1 is needed).','easy-form-builder'),
			/* translators: F16 phase 2: accessibility check of the form builder (rule A8) */
			"a11yA8" => static fn() => esc_html__('After sending, the page moves on by itself after a few seconds. Some people need more time to read the message.','easy-form-builder'),
			/* translators: F16 phase 2: accessibility check of the form builder (rule A9) */
			"a11yA9" => static fn() => esc_html__('Autofill is off for a personal field. Visitors have to type it all.','easy-form-builder'),
			/* translators: F16 phase 2: accessibility check of the form builder (rule A10) */
			"a11yA10" => static fn() => esc_html__('The HTML block has an image without a text (alt) or skips a heading level.','easy-form-builder'),
			/* translators: F16 phase 2: accessibility check of the form builder (rule A11) */
			"a11yA11" => static fn() => esc_html__('The CAPTCHA asks a picture puzzle. Visitors who cannot see it need another way.','easy-form-builder'),
			/* translators: F16 phase 2: accessibility check of the form builder (rule A12) */
			"a11yA12" => static fn() => esc_html__('Errors are shown while visitors are still typing. Showing them after the visitor leaves a field is easier to follow.','easy-form-builder'),
			/* translators: F16 phase 2: builder toolbar button that opens the accessibility check */
			"a11yCheck" => static fn() => esc_html__('Check accessibility','easy-form-builder'),
			/* translators: F16 phase 2: short label of the accessibility check button in the builder toolbar */
			"a11yCheckShort" => static fn() => esc_html__('Accessibility','easy-form-builder'),
			/* translators: F16 phase 2: accessibility check of the form builder */
			"a11yFixAutofill" => static fn() => esc_html__('Turn autofill on','easy-form-builder'),
			/* translators: F16 phase 2: accessibility check of the form builder */
			"a11yFixColor" => static fn() => esc_html__('Use the default colour','easy-form-builder'),
			/* translators: F16 phase 2: accessibility check of the form builder */
			"a11yFixMoveHelp" => static fn() => esc_html__('Move to the help text','easy-form-builder'),
			/* translators: F16 phase 2: accessibility check of the form builder */
			"a11yFixShowLabel" => static fn() => esc_html__('Show the label','easy-form-builder'),
			/* translators: F16 phase 2: accessibility check of the form builder */
			"a11yFixTiming" => static fn() => esc_html__('Switch to recommended','easy-form-builder'),
			/* translators: F16 phase 2: undo-history label of a one-click accessibility fix; %s is the fix, e.g. "Show the label" */
			"a11yFixed" => static fn() => esc_html__('Accessibility: %s','easy-form-builder'),
			/* translators: F16 phase 2: %s is the number of findings of the accessibility check */
			"a11yFound" => static fn() => esc_html__('Found %s things to look at. Nothing is blocked: the form still saves.','easy-form-builder'),
			/* translators: F16 phase 2: accessibility check of the form builder */
			"a11yGoTo" => static fn() => esc_html__('Go to field','easy-form-builder'),
			/* translators: F16 phase 2: shown when the high-contrast choice could not be saved */
			"a11yHcNotSaved" => static fn() => esc_html__('High contrast is on for this page only; it could not be saved.','easy-form-builder'),
			/* translators: F16 phase 2: toggle for a high-contrast admin view (only for the current user) */
			"a11yHighContrast" => static fn() => esc_html__('High contrast','easy-form-builder'),
			/* translators: F16 phase 2: %s is a number of accessibility findings */
			"a11yIssuesN" => static fn() => esc_html__('%s to look at','easy-form-builder'),
			/* translators: F16 phase 2: accessibility check of the form builder */
			"a11yNoIssue" => static fn() => esc_html__('Nothing found. Well done.','easy-form-builder'),
			/* translators: F16 phase 2: accessibility check of the form builder */
			"a11ySevError" => static fn() => esc_html__('Problem','easy-form-builder'),
			/* translators: F16 phase 2: accessibility check of the form builder */
			"a11ySevInfo" => static fn() => esc_html__('Tip','easy-form-builder'),
			/* translators: F16 phase 2: accessibility check of the form builder */
			"a11ySevWarn" => static fn() => esc_html__('Check','easy-form-builder'),
			/* translators: P2 review builder: the accessibility check's one-click fix of a faint text colour */
			"a11yFixColorRead" => static fn() => esc_html__('Use a readable colour','easy-form-builder'),
			/* translators: P2 review builder: high-contrast mode, the word after a switch that is on */
			"a11yHcOn" => static fn() => esc_html__('On','easy-form-builder'),
			/* translators: P2 review builder: high-contrast mode, the word after a switch that is off */
			"a11yHcOff" => static fn() => esc_html__('Off','easy-form-builder'),
			/* translators: P2 review builder: Settings, Theme compatibility, for a user who is not an administrator */
			"compatAdminOnly" => static fn() => esc_html__('Only an administrator can change this.','easy-form-builder'),
			/* translators: P2 review builder: Settings, Theme compatibility, when the box is ticked because the OceanWP theme is active */
			"compatAutoOcean" => static fn() => esc_html__('On because your theme, OceanWP, draws the new buttons a little lower. Your choice here is kept.','easy-form-builder'),
			/* translators: F16 phase 2: Settings, General tab: a section for theme compatibility options */
			"compatTitle" => static fn() => esc_html__('Theme compatibility','easy-form-builder'),
			/* translators: F16 phase 2: Settings checkbox; the old link-style form buttons for themes that show the new buttons wrongly */
			"legacyBtn" => static fn() => esc_html__('Use links for the Next, Previous and Send buttons (older themes)','easy-form-builder'),
			/* translators: F16 phase 2: help text under the legacy buttons checkbox */
			"legacyBtnHelp" => static fn() => esc_html__('Forms now use real buttons, which work better with keyboards and screen readers and look the same. Turn this on only if your theme shows these buttons wrongly.','easy-form-builder'),
			/* translators: F03 label of the password strength meter */
			"tvPwStrength" => static fn() => esc_html__('Password strength','easy-form-builder'),
			/* translators: F03 password strength level */
			"tvPwWeak" => static fn() => esc_html__('Weak','easy-form-builder'),
			/* translators: F03 password strength level */
			"tvPwFair" => static fn() => esc_html__('Fair','easy-form-builder'),
			/* translators: F03 password strength level */
			"tvPwGood" => static fn() => esc_html__('Good','easy-form-builder'),
			/* translators: F03 password strength level */
			"tvPwStrong" => static fn() => esc_html__('Strong','easy-form-builder'),
			/* translators: F03 label of the second password box */
			"tvPwConfirmLbl" => static fn() => esc_html__('Confirm password','easy-form-builder'),
			/* translators: F03 help button on a field. %s: the field label */
			"tvHelpBtn" => static fn() => esc_html__('Help: %s','easy-form-builder'),
			/* translators: F03 builder, why an owner's regular expression cannot be used (shown after "This pattern cannot be used:") */
			"tvRx_too_long" => static fn() => esc_html__('longer than 256 bytes','easy-form-builder'),
			/* translators: F03 builder, why an owner's regular expression cannot be used (shown after "This pattern cannot be used:") */
			"tvRx_syntax" => static fn() => esc_html__('it is not a complete pattern','easy-form-builder'),
			/* translators: F03 builder, why an owner's regular expression cannot be used (shown after "This pattern cannot be used:") */
			"tvRx_lookbehind" => static fn() => esc_html__('look-behind is not supported: (?<= and (?<!','easy-form-builder'),
			/* translators: F03 builder, why an owner's regular expression cannot be used (shown after "This pattern cannot be used:") */
			"tvRx_named_group" => static fn() => esc_html__('named groups are not supported','easy-form-builder'),
			/* translators: F03 builder, why an owner's regular expression cannot be used (shown after "This pattern cannot be used:") */
			"tvRx_backref" => static fn() => esc_html__('back-references such as \\1 are not supported','easy-form-builder'),
			/* translators: F03 builder, why an owner's regular expression cannot be used (shown after "This pattern cannot be used:") */
			"tvRx_inline_flag" => static fn() => esc_html__('inline flags such as (?i) are not supported; use the switch instead','easy-form-builder'),
			/* translators: F03 builder, why an owner's regular expression cannot be used (shown after "This pattern cannot be used:") */
			"tvRx_atomic" => static fn() => esc_html__('atomic groups (?> are not supported','easy-form-builder'),
			/* translators: F03 builder, why an owner's regular expression cannot be used (shown after "This pattern cannot be used:") */
			"tvRx_possessive" => static fn() => esc_html__('possessive repeats such as *+ are not supported','easy-form-builder'),
			/* translators: F03 builder, why an owner's regular expression cannot be used (shown after "This pattern cannot be used:") */
			"tvRx_escape" => static fn() => esc_html__('this escape is not supported','easy-form-builder'),
			/* translators: F03 builder, why an owner's regular expression cannot be used (shown after "This pattern cannot be used:") */
			"tvRx_posix_class" => static fn() => esc_html__('POSIX classes such as [[:alpha:]] are not supported','easy-form-builder'),
			/* translators: F03 builder, why an owner's regular expression cannot be used (shown after "This pattern cannot be used:") */
			"tvRx_script_property" => static fn() => esc_html__('only \\p{L}, \\p{Lu}, \\p{Ll}, \\p{N}, \\p{Nd}, \\p{P}, \\p{S} and \\p{Z} are supported','easy-form-builder'),
			/* translators: F03 builder, why an owner's regular expression cannot be used (shown after "This pattern cannot be used:") */
			"tvRx_unicode_escape" => static fn() => esc_html__('write the character itself instead of \\u or \\x{…}','easy-form-builder'),
			/* translators: F03 builder, why an owner's regular expression cannot be used (shown after "This pattern cannot be used:") */
			"tvRx_tilde" => static fn() => esc_html__('the character ~ cannot be used','easy-form-builder'),
			/* translators: F03 builder, why an owner's regular expression cannot be used (shown after "This pattern cannot be used:") */
			"tvRx_brace" => static fn() => esc_html__('write \\{, \\} or \\] for a literal brace or bracket','easy-form-builder'),
			/* translators: F03 builder, why an owner's regular expression cannot be used (shown after "This pattern cannot be used:") */
			"tvRx_empty_class" => static fn() => esc_html__('an empty class [] matches nothing','easy-form-builder'),
			/* translators: F03 builder, why an owner's regular expression cannot be used (shown after "This pattern cannot be used:") */
			"tvRx_range_order" => static fn() => esc_html__('a range or a repeat count is in the wrong order','easy-form-builder'),
			/* translators: F03 builder, why an owner's regular expression cannot be used (shown after "This pattern cannot be used:") */
			"tvRx_class_range" => static fn() => esc_html__('a range cannot start or end with \\d, \\w or \\s','easy-form-builder'),
			/* translators: F03 builder, why an owner's regular expression cannot be used (shown after "This pattern cannot be used:") */
			"tvRx_class_escape" => static fn() => esc_html__('\\D, \\W and \\S cannot be used inside [ ]','easy-form-builder'),
			/* translators: F03 builder, why an owner's regular expression cannot be used (shown after "This pattern cannot be used:") */
			"tvRx_nothing_to_repeat" => static fn() => esc_html__('a repeat sign has nothing to repeat','easy-form-builder'),
			/* translators: F03 builder, why an owner's regular expression cannot be used (shown after "This pattern cannot be used:") */
			"tvRx_quantified_assertion" => static fn() => esc_html__('an anchor or look-ahead cannot be repeated','easy-form-builder'),
			/* translators: F03 builder, why an owner's regular expression cannot be used (shown after "This pattern cannot be used:") */
			"tvRx_too_large" => static fn() => esc_html__('a repeat count is larger than 1000','easy-form-builder'),
			/* translators: F03 builder, why an owner's regular expression cannot be used (shown after "This pattern cannot be used:") */
			"tvRx_nested_quantifier" => static fn() => esc_html__('a repeated group repeats something inside it again, which can be very slow','easy-form-builder'),
			/* translators: F03 builder, why an owner's regular expression cannot be used (shown after "This pattern cannot be used:") */
			"tvRx_alternation" => static fn() => esc_html__('a repeated group of alternatives can be very slow; use a [class] instead','easy-form-builder'),
			/* translators: F03 builder, why an owner's regular expression cannot be used (shown after "This pattern cannot be used:") */
			"tvRx_too_complex" => static fn() => esc_html__('too many unlimited repeats','easy-form-builder'),
			/* translators: F03 visitor error when the value was used in an earlier entry */
			"tvUnique_" => static fn() => esc_html__('This value has already been used.','easy-form-builder'),
			/* translators: F03 visitor error on a unique email field (sent after the form is submitted) */
			"tvUniqueEm_" => static fn() => esc_html__('This email address has already been used.','easy-form-builder'),
			/* translators: F03 J1 visitor hint under an email field. %s: the corrected email address */
			"tvDidYouMean" => static fn() => esc_html__('Did you mean %s?','easy-form-builder'),
			/* translators: F03 J1 visitor button that puts the suggested email address in the field */
			"tvUseThis" => static fn() => esc_html__('Use this','easy-form-builder'),
			/* translators: F03 visitor error. %1$s: field label, %2$s: number */
			"tvMinLen_" => static fn() => esc_html__('%1$s needs at least %2$s characters.','easy-form-builder'),
			/* translators: F03 visitor error. %1$s: field label, %2$s: number */
			"tvMaxLen_" => static fn() => esc_html__('%1$s can have at most %2$s characters.','easy-form-builder'),
			/* translators: F03 visitor error. %1$s: field label, %2$s: number */
			"tvMinWords_" => static fn() => esc_html__('%1$s needs at least %2$s words.','easy-form-builder'),
			/* translators: F03 visitor error. %1$s: field label, %2$s: number */
			"tvMaxWords_" => static fn() => esc_html__('%1$s can have at most %2$s words.','easy-form-builder'),
			/* translators: F03 visitor error. %s: field label */
			"tvPattern_" => static fn() => esc_html__('The %s field is not in the expected format.','easy-form-builder'),
			/* translators: F03 visitor error */
			"tvDomAllow_" => static fn() => esc_html__('Please use an email address from an allowed domain.','easy-form-builder'),
			/* translators: F03 visitor error */
			"tvDomDeny_" => static fn() => esc_html__('This email domain is not accepted.','easy-form-builder'),
			/* translators: F03 visitor error */
			"tvPwMismatch_" => static fn() => esc_html__('The two passwords do not match.','easy-form-builder'),
			/* translators: F03 visitor error */
			"tvPwWeak_" => static fn() => esc_html__('Please choose a stronger password.','easy-form-builder'),
			/* translators: F02 visitor: button that sends a one-time code */
			"vrfSend" => static fn() => emsfb_vrf_phrase_efb('vrfSend', esc_html__('Send code','easy-form-builder')),
			/* translators: F02 visitor: status while the code is being sent */
			"vrfSending" => static fn() => esc_html__('Sending code…','easy-form-builder'),
			/* translators: F02 visitor: %1$s = number of digits, %2$s = masked mobile number */
			"vrfSentSms" => static fn() => esc_html__('We sent a %1$s-digit code to %2$s.','easy-form-builder'),
			/* translators: F02 visitor: %1$s = number of digits, %2$s = masked e-mail address */
			"vrfSentEmail" => static fn() => emsfb_vrf_phrase_efb('vrfSentEmail', esc_html__('We emailed a %1$s-digit code to %2$s. Check your spam folder too.','easy-form-builder')),
			/* translators: F02 visitor: label of the code box */
			"vrfCodeLabel" => static fn() => emsfb_vrf_phrase_efb('vrfCodeLabel', esc_html__('Verification code','easy-form-builder')),
			/* translators: F02 visitor: button that checks the code */
			"vrfVerify" => static fn() => emsfb_vrf_phrase_efb('vrfVerify', esc_html__('Verify','easy-form-builder')),
			/* translators: F02 visitor: badge after a correct code */
			"vrfVerified" => static fn() => esc_html__('Verified','easy-form-builder'),
			/* translators: F02 visitor: %s = time left, e.g. 0:59 */
			"vrfResendIn" => static fn() => emsfb_vrf_phrase_efb('vrfResendIn', esc_html__('Resend in %s','easy-form-builder')),
			/* translators: F02 visitor: button */
			"vrfResend" => static fn() => emsfb_vrf_phrase_efb('vrfResend', esc_html__('Resend code','easy-form-builder')),
			/* translators: F02 visitor: link to change the number or address */
			"vrfEdit" => static fn() => esc_html__('Change','easy-form-builder'),
			/* translators: F02 visitor: %s = attempts left */
			"vrfWrong" => static fn() => emsfb_vrf_phrase_efb('vrfWrong', esc_html__('That code is not correct. %s attempts left.','easy-form-builder')),
			/* translators: F02 visitor error */
			"vrfExpired" => static fn() => esc_html__('The code has expired. Please request a new one.','easy-form-builder'),
			/* translators: F02 visitor error */
			"vrfLocked" => static fn() => esc_html__('Too many attempts. Please try again later.','easy-form-builder'),
			/* translators: F02 visitor error */
			"vrfCountry" => static fn() => esc_html__('Verification codes cannot be sent to this country.','easy-form-builder'),
			/* translators: F02 visitor error: %s = waiting time, e.g. 4 min */
			"vrfLimit" => static fn() => emsfb_vrf_phrase_efb('vrfLimit', esc_html__('Too many code requests. Please try again in %s.','easy-form-builder')),
			/* translators: R11 visitor: the session already used its new addresses (or numbers) for today; one that already received a code can still get another */
			"vrfLimitNewAddr" => static fn() => esc_html__('A new address or number cannot get a code today. You can still request a code for one that already received a code.','easy-form-builder'),
			/* translators: R11 visitor: no more codes today; %s = time until the limit resets, e.g. "21 h 30 min" */
			"vrfLimitDay" => static fn() => emsfb_vrf_phrase_efb('vrfLimitDay', esc_html__('You have received the most codes allowed for today. Please try again tomorrow, in %s.','easy-form-builder')),
			/* translators: R6 G2-3 visitor: a wait under an hour, %s = minutes (e.g. "Try again in 4 min"); keep the unit short */
			"vrfMin" => static fn() => emsfb_vrf_phrase_efb('vrfMin', esc_html__('%s min','easy-form-builder')),
			/* translators: R6 G2-3 visitor: a wait of an hour or more, %1$s = hours, %2$s = minutes (e.g. "22 h 39 min") */
			"vrfHMin" => static fn() => emsfb_vrf_phrase_efb('vrfHMin', esc_html__('%1$s h %2$s min','easy-form-builder')),
			/* translators: F02 visitor error */
			"vrfFailed" => static fn() => esc_html__('We could not send the code. Please try again shortly.','easy-form-builder'),
			/* translators: F02 visitor error: %s = field label */
			"vrfRequired" => static fn() => esc_html__('Please verify %s before continuing.','easy-form-builder'),
			/* translators: F02 visitor error */
			"vrfUnavailable" => static fn() => esc_html__('Verification is not available right now. Please contact the site owner.','easy-form-builder'),
			/* translators: QA g3: visitor message at a field whose verification code this site's plan cannot send; the form is not sent */
			"vrfFormBlocked" => static fn() => esc_html__('This form cannot be sent right now. Please contact the site owner.','easy-form-builder'),
			/* translators: F02 visitor: label of the second e-mail box */
			"vrfEmailRetype" => static fn() => esc_html__('Confirm email','easy-form-builder'),
			/* translators: F02 visitor error */
			"vrfEmailMismatch" => static fn() => esc_html__('The email addresses do not match.','easy-form-builder'),
			/* translators: F02 visitor error: the number or address is not valid */
			"vrfDestination" => static fn() => esc_html__('Please enter a valid number or address first.','easy-form-builder'),
			/* translators: F02 visitor error: spam protection refused the request */
			"vrfBlocked" => static fn() => esc_html__('This request was blocked. Please try again later.','easy-form-builder'),
			/* translators: F02 visitor error: the page is older than the form */
			"vrfRefresh" => static fn() => esc_html__('This form was updated. Please refresh the page.','easy-form-builder'),
			/* translators: F02 visitor: link that shows delivery tips */
			"vrfNoCode" => static fn() => esc_html__('Did not get the code?','easy-form-builder'),
			/* translators: F02 visitor: delivery tips */
			"vrfNoCodeTips" => static fn() => esc_html__('Check the number or address and your spam folder. You can ask for a new code when the timer ends.','easy-form-builder'),
			/* translators: F02 visitor: announced when the code box opens */
			"vrfCodeSentA11y" => static fn() => esc_html__('Enter the code you received.','easy-form-builder'),
			/* translators: F02 visitor: the form has a CAPTCHA that must be solved before a code is sent */
			"vrfCaptchaFirst" => static fn() => esc_html__('Complete the security check first, then we will send your code.','easy-form-builder'),
			/* translators: F02 visitor: the CAPTCHA answer of the code request is too old or used */
			"vrfCaptchaExpired" => static fn() => esc_html__('The security check expired. Please complete it again.','easy-form-builder'),
			/* translators: F02 visitor: shown in place of the CAPTCHA box once it was solved for the code request */
			"vrfCaptchaDone" => static fn() => esc_html__('Security check complete.','easy-form-builder'),
			/* translators: F02 visitor: a signed-in visitor whose account has this e-mail or number needs no code */
			"vrfAccount" => static fn() => esc_html__('Verified with your account','easy-form-builder'),
			/* translators: Settings › Save, a warning: the other settings were saved but the licence server could not be reached to check the activation code */
			"licUnchecked" => static fn() => esc_html__('Your settings were saved, but we could not reach the licence server to check your activation code. Your current plan and code are kept. Please try again later.','easy-form-builder'),
			/* translators: Settings › Save, a notice: the activation code field was empty on a page opened before the code was added or changed in another window */
			"licKeptOther" => static fn() => esc_html__('Your settings were saved. The activation code was added or changed in another window, so it was kept. This page now shows the current code.','easy-form-builder'),
			/* translators: Settings › Save, a notice: the page was opened with an activation code that was removed in another window since; the removal is kept */
			"licGoneOther" => static fn() => esc_html__('Your settings were saved. The activation code was removed in another window, so it was not added back. This page now shows the current plan. To use the code again, enter it and save.','easy-form-builder'),
			/* translators: Settings › Save, a notice: the stored activation code is not confirmed by the licence server; it is kept and the plan is unchanged */
			"licNotConfirmed" => static fn() => esc_html__('Your settings were saved. Your activation code is kept, but the licence server has not confirmed it yet, so your plan stays as it is.','easy-form-builder'),
			/* translators: Settings › Save, the title of a question: the owner emptied the activation code field */
			"licRemoveQ" => static fn() => esc_html__('Remove the activation code?','easy-form-builder'),
			/* translators: Settings › Save, the question's text when the owner emptied the activation code field */
			"licRemoveM" => static fn() => esc_html__('Pro features stop on this site and the plan changes to Free. Your forms, entries and other settings are kept. You can enter the code again at any time.','easy-form-builder'),
			/* translators: Settings › Save, the button that confirms removing the activation code */
			"licRemoveY" => static fn() => esc_html__('Remove the code','easy-form-builder'),
			/* translators: F02 visitor: shown at the code field when Next or Send is pressed while the typed code is still being checked */
			"vrfChecking" => static fn() => esc_html__('Please wait, we are checking your code…','easy-form-builder'),
			/* translators: F02 SMS text: %1$s = code, %2$s = site name */
			"vrfSmsBody" => static fn() => esc_html__('%1$s is your %2$s verification code.','easy-form-builder'),
			/* translators: F02 e-mail subject: %s = site name */
			"vrfEmailSubject" => static fn() => esc_html__('Your verification code for %s','easy-form-builder'),
			/* translators: F02 e-mail text before the code */
			"vrfEmailBody" => static fn() => esc_html__('Enter this code to continue:','easy-form-builder'),
			/* translators: F20 customer portal sign-in e-mail subject: %s = site name */
			"prtMailSubject" => static fn() => esc_html__('Your sign-in code for %s','easy-form-builder'),
			/* translators: F20 customer portal sign-in e-mail: text before the code */
			"prtMailBody" => static fn() => esc_html__('Enter this code to see your submissions:','easy-form-builder'),
			/* translators: F20 customer portal sign-in SMS: %1$s = code, %2$s = site name */
			"prtSmsSignin" => static fn() => esc_html__('%1$s is your sign-in code for %2$s.','easy-form-builder'),
			/* translators: F20 customer portal: %s = the masked address or number */
			"prtCodeSent" => static fn() => esc_html__('If we find submissions for %s, a code is on its way.','easy-form-builder'),
			/* translators: F20 customer portal */
			"prtNotFound" => static fn() => esc_html__('We could not find this submission.','easy-form-builder'),
			/* translators: F20 customer portal */
			"prtUnavailable" => static fn() => esc_html__('The customer portal is not available right now.','easy-form-builder'),
			/* translators: F20 customer portal: %s = wait time */
			"prtTooMany" => static fn() => esc_html__('Too many requests. Please try again in %s.','easy-form-builder'),
			/* translators: F20 customer portal */
			"prtWindowClosed" => static fn() => esc_html__('This can no longer be changed. Please contact us.','easy-form-builder'),
			/* translators: F20 customer portal */
			"prtPaidLocked" => static fn() => esc_html__('Paid bookings cannot be cancelled here. Please contact us.','easy-form-builder'),
			/* translators: F20 customer portal */
			"prtSlotTaken" => static fn() => esc_html__('That time is no longer available. Please choose another.','easy-form-builder'),
			/* translators: F20 customer portal */
			"prtClosedNew" => static fn() => esc_html__('This conversation is closed. Please send a new form.','easy-form-builder'),
			/* translators: F20 customer portal: e-mail to the customer */
			"prtCancelled" => static fn() => esc_html__('Your booking was cancelled.','easy-form-builder'),
			/* translators: F20 customer portal: e-mail to the customer */
			"prtRescheduledMail" => static fn() => esc_html__('Your booking was moved to another time.','easy-form-builder'),
			/* translators: F20 customer portal */
			"prtAddonBooking" => static fn() => esc_html__('Changing a booking needs the Booking add-on.','easy-form-builder'),
			/* translators: F20 customer portal: e-mail to the site, %s = confirmation code */
			"prtAdminCancelled" => static fn() => esc_html__('A customer cancelled the booking %s.','easy-form-builder'),
			/* translators: F20 customer portal: e-mail to the site, %s = confirmation code */
			"prtAdminRescheduled" => static fn() => esc_html__('A customer moved the booking %s to another time.','easy-form-builder'),
			/* translators: F20 customer portal: note on the entries, %s = export or erase */
			"prtPrivacyNote" => static fn() => esc_html__('The customer asked for their data (%s) from the customer portal.','easy-form-builder'),
			/* translators: F02 e-mail text */
			"vrfEmailIgnore" => static fn() => esc_html__('If you did not request this, you can ignore this email.','easy-form-builder'),
			/* translators: F02 e-mail text: %s = minutes */
			"vrfEmailExpires" => static fn() => esc_html__('The code expires in %s minutes.','easy-form-builder'),
			/* translators: F02 settings tab */
			"vrfTab" => static fn() => esc_html__('Verification','easy-form-builder'),
			/* translators: F02 settings intro */
			"vrfTabIntro" => static fn() => esc_html__('Visitors confirm a mobile number or an e-mail address with a one-time code before the form is sent.','easy-form-builder'),
			/* translators: F02 builder: e-mail field setting */
			"vrfEmailMode" => static fn() => esc_html__('Email confirmation','easy-form-builder'),
			/* translators: F02 builder option */
			"vrfModeNone" => static fn() => esc_html__('Off','easy-form-builder'),
			/* translators: F02 builder option */
			"vrfModeRetype" => static fn() => esc_html__('Type it twice','easy-form-builder'),
			/* translators: F02 builder option */
			"vrfModeOtp" => static fn() => esc_html__('Send a code','easy-form-builder'),
			/* translators: F02 builder option */
			"vrfModeRetypeOtp" => static fn() => esc_html__('Type it twice and send a code','easy-form-builder'),
			/* translators: F02 builder: mobile field switch */
			"vrfEnableSms" => static fn() => esc_html__('Verify with an SMS code','easy-form-builder'),
			/* translators: F02 builder: when the code is asked for */
			"vrfWhen" => static fn() => esc_html__('Ask for the code','easy-form-builder'),
			/* translators: F02 builder option */
			"vrfWhenFilled" => static fn() => esc_html__('When the field is filled in','easy-form-builder'),
			/* translators: F02 builder option */
			"vrfWhenAlways" => static fn() => esc_html__('Always (an empty field cannot be sent)','easy-form-builder'),
			/* translators: F02 builder: ISO country codes for SMS codes */
			"vrfCountries" => static fn() => esc_html__('Countries that may receive the code (ISO codes, empty = the site list)','easy-form-builder'),
			/* translators: F02 builder */
			"vrfBtnLabel" => static fn() => esc_html__('Button text','easy-form-builder'),
			/* translators: F02 builder */
			"vrfRetypeLabel" => static fn() => esc_html__('Label of the second box','easy-form-builder'),
			/* translators: F02 builder: placeholders in brackets */
			"vrfSubject" => static fn() => esc_html__('E-mail subject ([website_name], [otp_code])','easy-form-builder'),
			/* translators: F02 builder */
			"vrfBody" => static fn() => esc_html__('E-mail text (must contain [otp_code])','easy-form-builder'),
			/* translators: F02 builder and save warning */
			"vrfBodyNeedsCode" => static fn() => esc_html__('The e-mail text must contain [otp_code]. The default text is used instead.','easy-form-builder'),
			/* translators: F02 builder and save warning */
			"vrfNotOnRegister" => static fn() => esc_html__('Codes are not used on registration and login forms yet.','easy-form-builder'),
			/* translators: F02 builder and save warning */
			"vrfSmsNotReady" => static fn() => esc_html__('SMS codes are sent through the WP SMS plugin. Install and set up WP SMS and turn on the SMS add-on. Until then a visitor who fills in this field cannot send the form.','easy-form-builder'),
			/* translators: F02 builder and save warning */
			"vrfEmailNotReady" => static fn() => esc_html__('This site does not send e-mails, so e-mail codes cannot be sent. Turn on e-mail sending first.','easy-form-builder'),
			/* translators: QA g3: builder, settings and save warning, after a plan downgrade; %s = the name of a plan (Free Plus) */
			"vrfEmailNeedsPlan" => static fn() => esc_html__('E-mail codes need the %s plan. Until you upgrade, a visitor who fills in this field cannot send the form.','easy-form-builder'),
			/* translators: QA g3: builder, settings and save warning, after a plan downgrade; %s = the name of a plan (Pro) */
			"vrfSmsNeedsPlan" => static fn() => esc_html__('SMS codes need the %s plan. Until you upgrade, a visitor who fills in this field cannot send the form.','easy-form-builder'),
			/* translators: QA g3: builder, settings and save warning, on the Free plan (the mobile field is not shown there); %s = the name of a plan (Pro) */
			"vrfSmsNeedsPlanHidden" => static fn() => esc_html__('SMS codes need the %s plan. On this plan the mobile field is not shown, so visitors cannot send this form until you upgrade.','easy-form-builder'),
			/* translators: QA g3: builder, form settings > Who can open this form, after a plan downgrade; %s = the name of a plan (Pro) */
			"accAclNeedsPlan" => static fn() => esc_html__('The access list needs the %s plan. Until you upgrade, this form stays closed: visitors see "This form is not available right now." Your list and its settings are kept.','easy-form-builder'),
			/* translators: QA g3: builder, form settings > Who can open this form, when the Access List add-on is off */
			"accAclAddonOff" => static fn() => esc_html__('The Access List add-on is off, so this form stays closed: visitors see "This form is not available right now." Turn the add-on on in Add-ons. Your list and its settings are kept.','easy-form-builder'),
			/* translators: QA g3: admin notice and admin-only hint: the name of a feature */
			"unavFeatVerifyEmail" => static fn() => esc_html__('E-mail verification codes','easy-form-builder'),
			/* translators: QA g3: admin notice and admin-only hint: the name of a feature */
			"unavFeatVerifySms" => static fn() => esc_html__('SMS verification codes','easy-form-builder'),
			/* translators: QA g3: admin notice and admin-only hint: the name of a feature */
			"unavFeatAcl" => static fn() => esc_html__('Access list','easy-form-builder'),
			/* translators: QA round 3: admin-only hint on the public page, the name of a feature inside the sentence "this form uses %s, which this site cannot run now" (lower case where the language has it) */
			"unavFeatVerifyEmailIn" => static fn() => esc_html__('e-mail verification codes','easy-form-builder'),
			/* translators: QA round 3: admin-only hint on the public page, the name of a feature inside the sentence "this form uses %s, which this site cannot run now" */
			"unavFeatVerifySmsIn" => static fn() => esc_html__('SMS verification codes','easy-form-builder'),
			/* translators: QA round 3: admin-only hint on the public page, the name of a feature inside the sentence "this form uses %s, which this site cannot run now" */
			"unavFeatAclIn" => static fn() => esc_html__('the access list','easy-form-builder'),
			/* translators: QA g3: admin notice title; %s = a number of forms */
			"unavTitle" => static fn() => esc_html__('%s of your published forms use a feature this site cannot run now.','easy-form-builder'),
			/* translators: QA g3: admin notice; %1$s = a feature name, %2$s = a plan name (Free Plus or Pro) */
			"unavNeedsPlan" => static fn() => esc_html__('%1$s: only on the %2$s plan, and this site is on a lower plan.','easy-form-builder'),
			/* translators: QA g3: admin notice; %s = a feature name */
			"unavNeedsAddon" => static fn() => esc_html__('%s: its add-on is off.','easy-form-builder'),
			/* translators: QA g3: admin notice, after the cause; a list of forms follows */
			"unavEffBlocked" => static fn() => esc_html__('Visitors cannot send these forms:','easy-form-builder'),
			/* translators: QA g3: admin notice, after the cause (a verification code on a field that is not required); a list of forms follows */
			"unavEffFilled" => static fn() => esc_html__('Visitors who fill in that field cannot send these forms (with the field left empty they can):','easy-form-builder'),
			/* translators: QA g3: admin notice, after the cause (the access list); a list of forms follows */
			"unavEffClosed" => static fn() => esc_html__('These forms stay closed to visitors:','easy-form-builder'),
			/* translators: QA g3: admin notice, last line */
			"unavKept" => static fn() => esc_html__('The forms and their settings are kept. Visitors see a short message instead of the feature.','easy-form-builder'),
			/* translators: QA g3: public page, shown only to administrators above a form; %s = feature names */
			"unavHint" => static fn() => esc_html__('Admins only: this form uses %s, which this site cannot run now, so visitors cannot send it.','easy-form-builder'),
			/* translators: QA g3: public page, shown only to administrators above a form (a verification code on a field that is not required); %s = feature names */
			"unavHintFilled" => static fn() => esc_html__('Admins only: this form uses %s, which this site cannot run now, so visitors who fill in that field cannot send it.','easy-form-builder'),
			/* translators: QA g3: public page, shown only to administrators above a form (the access list); %s = feature names */
			"unavHintClosed" => static fn() => esc_html__('Admins only: this form uses %s, which this site cannot run now, so it stays closed to visitors.','easy-form-builder'),
			/* translators: QA g3: link to the plans in the admin notice, the builder and Settings */
			"unavSeePlans" => static fn() => esc_html__('See the plans','easy-form-builder'),
			/* translators: F02 builder link */
			"vrfOpenSettings" => static fn() => esc_html__('Open the verification settings','easy-form-builder'),
			/* translators: F02 settings */
			"vrfNoProviders" => static fn() => esc_html__('The SMS add-on is off. Turn it on in Add-ons: SMS codes are sent through the WP SMS plugin.','easy-form-builder'),
			/* translators: F02 settings */
			"vrfAllowedCountries" => static fn() => esc_html__('Countries that may receive SMS codes (ISO codes, comma separated; empty = no SMS codes)','easy-form-builder'),
			/* translators: F02 settings */
			"vrfDailyBudget" => static fn() => esc_html__('Daily budget (codes per day)','easy-form-builder'),
			/* translators: F02 settings */
			"vrfCodeLength" => static fn() => esc_html__('Code length (digits)','easy-form-builder'),
			/* translators: F02 settings */
			"vrfTtl" => static fn() => esc_html__('Code lifetime (seconds)','easy-form-builder'),
			/* translators: F02 settings: placeholders in braces */
			"vrfMessage" => static fn() => esc_html__('Message text ({code}, {site}, {domain})','easy-form-builder'),
			/* translators: F02 settings */
			"vrfWebOtp" => static fn() => esc_html__('Add the line for automatic code filling (@domain #code)','easy-form-builder'),
			/* translators: F02 settings button */
			"vrfTestSend" => static fn() => esc_html__('Send a test code','easy-form-builder'),
			/* translators: F02 settings */
			"vrfTestTo" => static fn() => esc_html__('Your number or address','easy-form-builder'),
			/* translators: F02 settings */
			"vrfTestSent" => static fn() => esc_html__('The test code was sent.','easy-form-builder'),
			/* translators: F02 settings: %1$s = codes sent, %2$s = codes verified */
			"vrfStats" => static fn() => esc_html__('Last 24 hours: %1$s codes sent, %2$s verified.','easy-form-builder'),
			/* translators: F02 settings warning */
			"vrfStatsWarn" => static fn() => esc_html__('Few codes are entered after being sent. This can be SMS pumping: check the limits and the countries.','easy-form-builder'),
			/* translators: F02 settings: where SMS codes go */
			"vrfSmsVia" => static fn() => esc_html__('SMS codes are sent through the WP SMS plugin. Its gateway, credentials and sender number are set up in WP SMS.','easy-form-builder'),
			/* translators: F02 settings: WP SMS is not active */
			"vrfWpSmsMissing" => static fn() => esc_html__('WP SMS is not installed or not active.','easy-form-builder'),
			/* translators: F02 settings link */
			"vrfWpSmsInstall" => static fn() => esc_html__('Install and set up WP SMS','easy-form-builder'),
			/* translators: F02 settings link */
			"vrfWpSmsSettings" => static fn() => esc_html__('WP SMS settings','easy-form-builder'),
			/* translators: F02 settings link */
			"vrfAddons" => static fn() => esc_html__('Add-ons','easy-form-builder'),
			/* translators: F02 settings section */
			"vrfLimits" => static fn() => esc_html__('Limits','easy-form-builder'),
			/* translators: F02 settings section */
			"vrfEmailSection" => static fn() => esc_html__('E-mail codes','easy-form-builder'),
			/* translators: F02 settings section */
			"vrfSmsSection" => static fn() => esc_html__('SMS codes','easy-form-builder'),
			/* translators: F02 settings */
			"vrfCodeInSubject" => static fn() => esc_html__('Put the code in the subject (shown on lock screens)','easy-form-builder'),
			/* translators: F02 settings */
			"vrfBlockedDomains" => static fn() => esc_html__('Blocked e-mail domains (comma separated)','easy-form-builder'),
			/* translators: F02 settings */
			"vrfSaved" => static fn() => esc_html__('Verification settings saved.','easy-form-builder'),
			/* translators: F02 settings note */
			"vrfSecurityNote" => static fn() => esc_html__('An SMS code shows that the visitor receives messages on that number. It is not a strong login factor.','easy-form-builder'),
			/* translators: F02 response viewer badge */
			"vrfBadgeSms" => static fn() => esc_html__('Verified by SMS','easy-form-builder'),
			/* translators: F02 response viewer badge */
			"vrfBadgeEmail" => static fn() => esc_html__('Verified by email','easy-form-builder'),
			/* translators: F02 entry viewer and exports: a mobile or e-mail answer of a field with codes that was not verified */
			"vrfNotVerified" => static fn() => esc_html__('Not verified','easy-form-builder'),
			/* translators: F02 entry viewer badge: the signed-in visitor's WordPress account had this e-mail or number */
			"vrfBadgeAccount" => static fn() => esc_html__('Verified with the account','easy-form-builder'),
			/* translators: F02 CSV/XLSX verified column: verified */
			"vrfYes" => static fn() => esc_html__('Yes','easy-form-builder'),
			/* translators: F02 CSV/XLSX verified column: not verified */
			"vrfNo" => static fn() => esc_html__('No','easy-form-builder'),
			/* translators: F02 CSV/XLSX: header of the column next to a mobile or e-mail column; %s = the field name */
			"vrfColSuffix" => static fn() => esc_html__('%s (verified)','easy-form-builder'),
			/* translators: F02 builder: field option */
			"vrfSkipAccount" => static fn() => esc_html__('Skip the code for signed-in users whose account has this value','easy-form-builder'),
			/* translators: F02 builder: help under the option */
			"vrfSkipAccountHelp" => static fn() => esc_html__('E-mail: the WordPress account e-mail. Mobile: the user meta field set in Settings, Verification. The server checks it at submit.','easy-form-builder'),
			/* translators: F02 settings: the meta key read for the signed-in exemption of mobile fields */
			"vrfPhoneMeta" => static fn() => esc_html__('User meta field with the mobile number','easy-form-builder'),
			/* translators: F02 settings: help under the user meta field of the signed-in exemption (review 2 S14: a field users cannot edit) */
			"vrfPhoneMetaHelp" => static fn() => esc_html__('Only a field users cannot change themselves, such as a number your site has already verified. Never billing_phone or another field of the profile or account page: anyone can type a number that belongs to someone else there. The number must be in international form (+ and country code). Empty (the default): mobile fields never skip the code.','easy-form-builder'),
			/* translators: F02 settings status */
			"vrfChannelReady" => static fn() => esc_html__('Ready','easy-form-builder'),
			/* translators: F02 settings status */
			"vrfChannelOff" => static fn() => esc_html__('Not available','easy-form-builder'),
			/* translators: F02 settings help */
			"vrfLimitsHelp" => static fn() => esc_html__('Per destination, per visitor address and per form. A refused request costs nothing.','easy-form-builder'),

			/* F06 phrases begin (advanced date field) */
			/* translators: palette name of the F06 field */
			"advdate" => static fn() => esc_html__('Date (advanced)','easy-form-builder'),
			/* translators: F06 picker button */
			"cal_choose_date" => static fn() => esc_html__('Choose date','easy-form-builder'),
			/* translators: F06 picker button of a range field */
			"cal_choose_range" => static fn() => esc_html__('Choose dates','easy-form-builder'),
			/* translators: F06 picker */
			"cal_today" => static fn() => esc_html__('Today','easy-form-builder'),
			/* translators: F06 picker */
			"cal_clear" => static fn() => esc_html__('Clear','easy-form-builder'),
			/* translators: F06 picker */
			"cal_ok" => static fn() => esc_html__('OK','easy-form-builder'),
			/* translators: F06 picker */
			"cal_prev_month" => static fn() => esc_html__('Previous month','easy-form-builder'),
			/* translators: F06 picker */
			"cal_next_month" => static fn() => esc_html__('Next month','easy-form-builder'),
			/* translators: F06 picker */
			"cal_prev_year" => static fn() => esc_html__('Previous year','easy-form-builder'),
			/* translators: F06 picker */
			"cal_next_year" => static fn() => esc_html__('Next year','easy-form-builder'),
			/* translators: F06 picker: opens the month and year view */
			"cal_month_year_view" => static fn() => esc_html__('Choose month and year','easy-form-builder'),
			/* translators: F06 range: first date */
			"cal_from" => static fn() => esc_html__('From','easy-form-builder'),
			/* translators: F06 range: last date */
			"cal_to" => static fn() => esc_html__('To','easy-form-builder'),
			/* translators: F06 %s = number of nights */
			"cal_nights_n" => static fn() => esc_html__('%s nights','easy-form-builder'),
			/* translators: F06 %s = number of days */
			"cal_days_n" => static fn() => esc_html__('%s days','easy-form-builder'),
			/* translators: F06 picker */
			"cal_time" => static fn() => esc_html__('Time','easy-form-builder'),
			/* translators: F06 list of chosen dates */
			"cal_selected_dates" => static fn() => esc_html__('Selected dates','easy-form-builder'),
			/* translators: F06 %s = a date */
			"cal_remove_date" => static fn() => esc_html__('Remove %s','easy-form-builder'),
			/* translators: F06 %s = a sample date in the expected format */
			"cal_format_hint" => static fn() => esc_html__('Format: %s','easy-form-builder'),
			/* translators: F06 a day that cannot be chosen */
			"cal_closed" => static fn() => esc_html__('not available','easy-form-builder'),
			/* translators: F06 picker */
			"cal_holiday" => static fn() => esc_html__('holiday','easy-form-builder'),
			/* translators: F06 booking */
			"cal_full" => static fn() => esc_html__('fully booked','easy-form-builder'),
			/* translators: F06 booking, %s = places left */
			"cal_remaining_n" => static fn() => esc_html__('%s left','easy-form-builder'),
			/* translators: F06 %s = time zone name */
			"cal_tz_note" => static fn() => esc_html__('time in %s','easy-form-builder'),
			/* translators: F06 note on old or far Hijri dates */
			"cal_approx_note" => static fn() => esc_html__('This date may differ by one day from the official calendar.','easy-form-builder'),
			/* translators: F06 the calendar switch */
			"cal_switch_label" => static fn() => esc_html__('Calendar','easy-form-builder'),
			/* translators: F06 multiple dates */
			"cal_add_date" => static fn() => esc_html__('Add date','easy-form-builder'),
			/* translators: F06 picker */
			"cal_year" => static fn() => esc_html__('Year','easy-form-builder'),
			/* translators: F06 picker */
			"cal_selected" => static fn() => esc_html__('selected','easy-form-builder'),
			/* translators: F06 range summary: %1$s first date, %2$s last date, %3$s length */
			"cal_range_sum" => static fn() => esc_html__('%1$s to %2$s (%3$s)','easy-form-builder'),
			/* translators: F06 dialog name, %s = month and year */
			"cal_dialog" => static fn() => esc_html__('Choose date, %s','easy-form-builder'),
			/* translators: F06 picker */
			"cal_back" => static fn() => esc_html__('Back to days','easy-form-builder'),
			/* translators: F06 visitor error (%s is filled in) */
			"cal_err_invalid_format" => static fn() => esc_html__('Please enter the date as %s.','easy-form-builder'),
			/* translators: F06 visitor error */
			"cal_err_invalid_date" => static fn() => esc_html__('This date does not exist.','easy-form-builder'),
			/* translators: F06 visitor error */
			"cal_err_calendar_not_allowed" => static fn() => esc_html__('This calendar cannot be used in this field.','easy-form-builder'),
			/* translators: F06 visitor error (%s is filled in) */
			"cal_err_before_min" => static fn() => esc_html__('Please choose %s or a later date.','easy-form-builder'),
			/* translators: F06 visitor error (%s is filled in) */
			"cal_err_after_max" => static fn() => esc_html__('Please choose %s or an earlier date.','easy-form-builder'),
			/* translators: F06 visitor error */
			"cal_err_weekday_disabled" => static fn() => esc_html__('This day of the week cannot be chosen.','easy-form-builder'),
			/* translators: F06 visitor error */
			"cal_err_date_disabled" => static fn() => esc_html__('This date cannot be chosen.','easy-form-builder'),
			/* translators: F06 visitor error */
			"cal_err_not_enabled" => static fn() => esc_html__('This date cannot be chosen.','easy-form-builder'),
			/* translators: F06 visitor error (%s is filled in) */
			"cal_err_holiday" => static fn() => esc_html__('This date is a holiday: %s.','easy-form-builder'),
			/* translators: F06 visitor error */
			"cal_err_unavailable" => static fn() => esc_html__('This date is not available.','easy-form-builder'),
			/* translators: F06 visitor error */
			"cal_err_full" => static fn() => esc_html__('This date is fully booked.','easy-form-builder'),
			/* translators: F06 visitor error */
			"cal_err_range_order" => static fn() => esc_html__('The end date must come after the start date.','easy-form-builder'),
			/* translators: F06 visitor error (%s is filled in) */
			"cal_err_range_too_short" => static fn() => esc_html__('Please choose at least %s.','easy-form-builder'),
			/* translators: F06 visitor error (%s is filled in) */
			"cal_err_range_too_long" => static fn() => esc_html__('Please choose at most %s.','easy-form-builder'),
			/* translators: F06 visitor error (%s is filled in) */
			"cal_err_range_contains_disabled" => static fn() => esc_html__('The dates you chose include %s, which cannot be chosen.','easy-form-builder'),
			/* translators: F06 visitor error (%s is filled in) */
			"cal_err_too_many_dates" => static fn() => esc_html__('You can choose at most %s dates.','easy-form-builder'),
			/* translators: F06 visitor error */
			"cal_err_time_required" => static fn() => esc_html__('Please choose a time.','easy-form-builder'),
			/* translators: F06 visitor error */
			"cal_err_time_out_of_range" => static fn() => esc_html__('This time is not available.','easy-form-builder'),
			/* translators: F06 visitor error (%s is filled in) */
			"cal_err_time_step" => static fn() => esc_html__('Please choose a time in steps of %s minutes.','easy-form-builder'),
			/* translators: F06 visitor error */
			"cal_err_time_closed_weekday" => static fn() => esc_html__('No time can be chosen on this day.','easy-form-builder'),
			/* translators: F06 visitor error (%s is filled in) */
			"cal_err_age_too_young" => static fn() => esc_html__('You must be at least %s years old.','easy-form-builder'),
			/* translators: F06 visitor error (%s is filled in) */
			"cal_err_age_too_old" => static fn() => esc_html__('The age can be at most %s years.','easy-form-builder'),
			/* translators: F06 visitor error */
			"cal_err_depends_on_empty" => static fn() => esc_html__('Please choose the date it depends on first.','easy-form-builder'),
			/* translators: F06 visitor error */
			"cal_err_required" => static fn() => esc_html__('Please fill in this field.','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_age_max" => static fn() => esc_html__('Oldest age','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_age_min" => static fn() => esc_html__('Youngest age','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_auto" => static fn() => esc_html__('Automatic, from the site language','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_auto_cal" => static fn() => esc_html__('From the calendar and language','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_auto_lang" => static fn() => esc_html__('From the site language','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_cal_allowed" => static fn() => esc_html__('Calendars the visitor can switch to','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_cal_default" => static fn() => esc_html__('Calendar','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_cal_secondary" => static fn() => esc_html__('Second calendar under each day','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_cal_switch" => static fn() => esc_html__('Let the visitor switch calendars','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_closed_days" => static fn() => esc_html__('Closed days of the week','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_dates_help" => static fn() => esc_html__('One per line: YYYY-MM-DD or a range YYYY-MM-DD/YYYY-MM-DD (Gregorian).','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_days" => static fn() => esc_html__('Days (every day must be open)','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_default" => static fn() => esc_html__('Default value','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_default_help" => static fn() => esc_html__('Empty, "today", "today+N" or a date as YYYY-MM-DD (Gregorian).','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_digits" => static fn() => esc_html__('Digits','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_disabled_dates" => static fn() => esc_html__('Closed dates','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_enabled_dates" => static fn() => esc_html__('Only these dates','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_enabled_help" => static fn() => esc_html__('When filled, only these dates can be chosen (closed weekdays stay closed).','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_err_age" => static fn() => esc_html__('The youngest age is above the oldest age.','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_err_cycle" => static fn() => esc_html__('Two date fields limit each other in a circle.','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_err_dangling" => static fn() => esc_html__('A limit names a date field that is not in this form.','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_err_default" => static fn() => esc_html__('The calendar must be one of the calendars the visitor can use.','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_err_minmax" => static fn() => esc_html__('The earliest date is after the latest date.','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_err_range" => static fn() => esc_html__('The shortest stay is longer than the longest.','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_err_self" => static fn() => esc_html__('A limit cannot name its own field.','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_err_time" => static fn() => esc_html__('The first time must come before the last time.','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_format" => static fn() => esc_html__('Typed format','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_g_advanced" => static fn() => esc_html__('Advanced','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_g_age" => static fn() => esc_html__('Age','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_g_basic" => static fn() => esc_html__('Date','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_g_calendar" => static fn() => esc_html__('Calendar','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_g_limits" => static fn() => esc_html__('Limits','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_g_range" => static fn() => esc_html__('Range and several dates','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_g_time" => static fn() => esc_html__('Time','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_hijri_adjust" => static fn() => esc_html__('Hijri sighting adjustment (days)','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_hol_disable" => static fn() => esc_html__('Cannot be chosen','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_hol_mark" => static fn() => esc_html__('Marked, can be chosen','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_holiday_mode" => static fn() => esc_html__('Holidays','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_holiday_sets" => static fn() => esc_html__('Holiday lists','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_holidays_custom" => static fn() => esc_html__('Own holidays','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_holidays_help" => static fn() => esc_html__('One per line: a calendar, month-day and days (every year), or a Gregorian date, then the name.','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_input_both" => static fn() => esc_html__('Typing and the calendar','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_input_mode" => static fn() => esc_html__('Input','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_input_picker" => static fn() => esc_html__('The calendar only','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_input_typed" => static fn() => esc_html__('Typing only','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_keep_local" => static fn() => esc_html__('Keep the old local format in new answers','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_lim_absolute" => static fn() => esc_html__('A fixed date (YYYY-MM-DD)','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_lim_amount" => static fn() => esc_html__('How many (e.g. 1, -1, 2 week, 1 month)','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_lim_date" => static fn() => esc_html__('Date (YYYY-MM-DD)','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_lim_field" => static fn() => esc_html__('Another date field','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_lim_none" => static fn() => esc_html__('No limit','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_lim_relative" => static fn() => esc_html__('Days from today','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_lim_which" => static fn() => esc_html__('Which field','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_max" => static fn() => esc_html__('Latest date','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_min" => static fn() => esc_html__('Earliest date','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_mode" => static fn() => esc_html__('Kind of answer','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_mode_multiple" => static fn() => esc_html__('Several dates','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_mode_range" => static fn() => esc_html__('Start and end (range)','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_mode_single" => static fn() => esc_html__('One date','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_multi_max" => static fn() => esc_html__('Most dates (several dates)','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_nights" => static fn() => esc_html__('Nights (check-out day can be closed)','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_preset" => static fn() => esc_html__('Quick setup','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_preset_birth" => static fn() => esc_html__('Date of birth','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_preset_future" => static fn() => esc_html__('Only future dates (from tomorrow)','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_preset_past" => static fn() => esc_html__('Only past dates','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_preset_today" => static fn() => esc_html__('Today or later','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_preview_n" => static fn() => esc_html__('Next 90 days: %1$s can be chosen.','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_range_max" => static fn() => esc_html__('At most','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_range_min" => static fn() => esc_html__('At least','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_range_unit" => static fn() => esc_html__('Count','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_rollback" => static fn() => esc_html__('Back to the old field','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_store" => static fn() => esc_html__('Stored value','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_store_iso" => static fn() => esc_html__('Gregorian (YYYY-MM-DD)','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_store_local" => static fn() => esc_html__('Keep the old local format','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_time" => static fn() => esc_html__('Ask for a time','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_time_format" => static fn() => esc_html__('Clock','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_time_max" => static fn() => esc_html__('Until (HH:mm)','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_time_min" => static fn() => esc_html__('From (HH:mm)','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_time_step" => static fn() => esc_html__('Step in minutes','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_time_week" => static fn() => esc_html__('Hours per weekday','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_time_week_help" => static fn() => esc_html__('One weekday per line (1 = Monday … 7 = Sunday).','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_tz" => static fn() => esc_html__('Time zone for "today" and times','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_tz_site" => static fn() => esc_html__('The site\'s','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_tz_visitor" => static fn() => esc_html__('The visitor\'s (within a day of the site)','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_unverified" => static fn() => esc_html__('check the dates before use','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_upgrade" => static fn() => esc_html__('Upgrade to the advanced date','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_upgrade_note" => static fn() => esc_html__('The advanced date field has every calendar, limits, holidays, ranges and times, without the old add-ons. New answers are stored as Gregorian dates (YYYY-MM-DD). If a webhook or Google Sheet expects the local date, keep the old format.','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_upgraded_note" => static fn() => esc_html__('This field was upgraded from the old date field. Its old settings are kept.','easy-form-builder'),
			/* translators: builder, date field panel: lines of a box that are no date or time; %s is those lines */
			"cal_b_unread" => static fn() => esc_html__('Not understood, so not used: %s','easy-form-builder'),
			/* translators: F06 builder, advanced date field panel */
			"cal_b_week_start" => static fn() => esc_html__('Week starts on','easy-form-builder'),
			/* translators: F06 Settings: heading */
			"cal_admin_display" => static fn() => esc_html__('Date display for admins','easy-form-builder'),
			/* translators: F06 Settings: help */
			"cal_admin_display_desc" => static fn() => esc_html__('How advanced date answers are shown in the response viewer, CSV, PDF and notification e-mails.','easy-form-builder'),
			/* translators: F06 Settings: option */
			"cal_admin_display_site" => static fn() => esc_html__('The site calendar, with the ISO date (2026-03-19)','easy-form-builder'),
			/* translators: F06 Settings: option */
			"cal_admin_display_visitor" => static fn() => esc_html__('As the visitor saw it','easy-form-builder'),
			/* translators: F06 Settings: option */
			"cal_admin_display_iso" => static fn() => esc_html__('ISO only (YYYY-MM-DD)','easy-form-builder'),
			/* translators: F06 add-ons page note on the Jalali and Hijri date add-ons */
			"cal_addon_replaced" => static fn() => esc_html__('Replaced by the Date (advanced) field, which has every calendar without this add-on. Fields that use it keep working.','easy-form-builder'),
			/* F06 phrases end */
			/* translators: F07 builder: label of the number of files a field takes */
			"maxFiles" => static fn() => esc_html__('Maximum number of files','easy-form-builder'),
			/* translators: F07 builder: label */
			"minFiles" => static fn() => esc_html__('Minimum number of files','easy-form-builder'),
			/* translators: F07 builder: label */
			"maxTotalSize" => static fn() => esc_html__('Maximum total size (MB)','easy-form-builder'),
			/* translators: F07 builder: warning under the total size */
			"maxTotalLtFile" => static fn() => esc_html__('The total size must be at least the per-file size.','easy-form-builder'),
			/* translators: F07 builder: warning; %s is a number of megabytes */
			"maxTotalHostWarn" => static fn() => esc_html__('Visitors cannot send more than %s MB in this field with the hosting\'s upload limit.','easy-form-builder'),
			/* translators: F07 builder: label of the camera option */
			"fileCapture" => static fn() => esc_html__('Camera','easy-form-builder'),
			/* translators: F07 builder: help under the camera option */
			"fileCaptureHelp" => static fn() => esc_html__('With a camera set, phones open the camera only and the gallery cannot be used.','easy-form-builder'),
			/* translators: F07 builder: camera option */
			"captureNone" => static fn() => esc_html__('None (file or camera)','easy-form-builder'),
			/* translators: F07 builder: camera option */
			"captureUser" => static fn() => esc_html__('Front camera','easy-form-builder'),
			/* translators: F07 builder: camera option */
			"captureEnv" => static fn() => esc_html__('Back camera','easy-form-builder'),
			/* translators: F07 builder: label */
			"imgMaxPx" => static fn() => esc_html__('Resize images to at most (pixels)','easy-form-builder'),
			/* translators: F07 builder: help; resizing in the browser also removes location data */
			"imgMaxPxHelp" => static fn() => esc_html__('0 = keep the original. Photos are made smaller in the visitor\'s browser before upload, which also removes their location data (EXIF).','easy-form-builder'),
			/* translators: F07 builder: label */
			"imgQuality" => static fn() => esc_html__('Image quality','easy-form-builder'),
			/* translators: F07 builder: label */
			"fileStore" => static fn() => esc_html__('Where to store files','easy-form-builder'),
			/* translators: F07 builder: storage option */
			"fileStorePublic" => static fn() => esc_html__('Uploads folder (public link)','easy-form-builder'),
			/* translators: F07 builder: storage option */
			"fileStoreMedia" => static fn() => esc_html__('Media Library','easy-form-builder'),
			/* translators: F07 builder: storage option */
			"fileStorePrivate" => static fn() => esc_html__('Private (download through WordPress only)','easy-form-builder'),
			/* translators: F07 builder: help under the storage option */
			"fileStoreHelp" => static fn() => esc_html__('Private files are kept out of the public uploads address and reach you through the entry viewer or a signed link in the e-mail.','easy-form-builder'),
			/* translators: F07 builder: warning when the web server serves the private folder */
			"privateDirUnsafe" => static fn() => esc_html__('Your web server serves the private folder publicly. Add the rule below or choose another storage.','easy-form-builder'),
			/* translators: F07 builder: result of the private folder check */
			"privateDirOk" => static fn() => esc_html__('The private folder is not reachable from the web.','easy-form-builder'),
			/* translators: F07 save warning */
			"fileStoreMediaDenied" => static fn() => esc_html__('Only a user who may upload files can store answers in the Media Library. This field keeps the uploads folder.','easy-form-builder'),
			/* translators: F07 save warning */
			"fileMultiPlan" => static fn() => esc_html__('Several files in one field need Free Plus or Pro. Visitors can attach one file until then.','easy-form-builder'),
			/* translators: F07 save warning */
			"emailAttachPlan" => static fn() => esc_html__('Attaching files to the e-mail needs Pro. The e-mail keeps the links until then.','easy-form-builder'),
			/* translators: F07 save warning */
			"fileStoreChanged" => static fn() => esc_html__('Where uploaded files are kept, or how many a field takes, has changed. New uploads follow the new setting.','easy-form-builder'),
			/* translators: F07 form settings: switch */
			"emailAttach" => static fn() => esc_html__('Attach uploaded files to the admin email','easy-form-builder'),
			/* translators: F07 form settings: help */
			"emailAttachHelp" => static fn() => esc_html__('Up to 10 MB in total; larger files stay links. Visitors never receive the files by e-mail.','easy-form-builder'),
			/* translators: F07 Settings > Privacy: label */
			"prvFileLinkDays" => static fn() => esc_html__('Download links to private files work for (days)','easy-form-builder'),
			/* translators: F07 response viewer: accessible name of a group of files; %s = number of files */
			"filesOfField" => static fn() => esc_html__('%s files','easy-form-builder'),
			/* translators: F07 response viewer: link title */
			"downloadFile" => static fn() => esc_html__('Download','easy-form-builder'),
			/* translators: F07 visitor: drop zone of a field that takes several files */
			"dragAndDropMany" => static fn() => esc_html__('Drag and drop files here','easy-form-builder'),
			/* translators: F07 visitor: shown while files are dragged over the drop zone */
			"releaseToUpload" => static fn() => esc_html__('Release to upload','easy-form-builder'),
			/* translators: F07 visitor: counter; 1: files chosen, 2: files allowed */
			"filesCountOf" => static fn() => esc_html__('%1$s of %2$s files','easy-form-builder'),
			/* translators: F07 visitor: a size in megabytes; %s = the number */
			"fileSizeMB" => static fn() => esc_html__('%s MB','easy-form-builder'),
			/* translators: F07 visitor: a size in kilobytes; %s = the number */
			"fileSizeKB" => static fn() => esc_html__('%s KB','easy-form-builder'),
			/* translators: F07 visitor: state of one file */
			"fileQueued" => static fn() => esc_html__('Waiting','easy-form-builder'),
			/* translators: F07 visitor: state of one file */
			"fileUploading" => static fn() => esc_html__('Uploading','easy-form-builder'),
			/* translators: F07 visitor: state of one file */
			"fileUploaded" => static fn() => esc_html__('Uploaded','easy-form-builder'),
			/* translators: F07 visitor: state of one file */
			"fileFailed" => static fn() => esc_html__('Upload failed','easy-form-builder'),
			/* translators: F07 visitor: button */
			"retryUpload" => static fn() => esc_html__('Try again','easy-form-builder'),
			/* translators: F07 visitor: remove button label; %s = the file name */
			"removeFileNamed" => static fn() => esc_html__('Remove %s','easy-form-builder'),
			/* translators: F07 visitor: shown when the field is full */
			"maxFilesReached" => static fn() => esc_html__('Maximum number of files reached','easy-form-builder'),
			/* translators: F07 visitor and server; 1: number, 2: field name */
			"maxFilesMsg" => static fn() => esc_html__('You can attach up to %1$s files to %2$s.','easy-form-builder'),
			/* translators: F07 visitor and server; 1: number, 2: field name */
			"minFilesMsg" => static fn() => esc_html__('Please attach at least %1$s files to %2$s.','easy-form-builder'),
			/* translators: F07 visitor and server; 1: field name, 2: megabytes */
			"maxTotalMsg" => static fn() => esc_html__('The files attached to %1$s exceed the total limit of %2$s MB.','easy-form-builder'),
			/* translators: F07 server: a file that was not uploaded into this form by this visitor */
			"fileNotOwned" => static fn() => esc_html__('This file could not be verified. Please attach it again.','easy-form-builder'),
			/* translators: added to the sentence above in a page opened before an update: a browser does nothing when the same file is chosen twice */
			"filePickSame" => static fn() => esc_html__('To attach the same file, choose another file first and then this one.','easy-form-builder'),
			/* translators: server, at an optional file field: the refused file is missing in the form that was sent */
			"fileSendWithout" => static fn() => esc_html__('The file is not attached. Press Send again to send the form without it.','easy-form-builder'),
			/* F08 hidden field, smart tags, answer piping and URL prefill (docs/feature-gaps/F08-hidden-smart-tags.fa.md §15). */
			/* translators: F08 builder: palette tile and default name of a hidden field */
			"hiddenField" => static fn() => esc_html__('Hidden field','easy-form-builder'),
			/* translators: F08 builder: label of the hidden field's preset list */
			"hdnPreset" => static fn() => esc_html__('Fill with','easy-form-builder'),
			"hdnStatic" => static fn() => esc_html__('Fixed value','easy-form-builder'),
			/* translators: F08 builder: %s = source, medium, campaign, term or content */
			"hdnUtm" => static fn() => esc_html__('UTM %s','easy-form-builder'),
			"hdnAdClick" => static fn() => esc_html__('Ad click ID','easy-form-builder'),
			"hdnQueryParam" => static fn() => esc_html__('URL parameter','easy-form-builder'),
			"hdnParamName" => static fn() => esc_html__('Parameter name','easy-form-builder'),
			"hdnReferrer" => static fn() => esc_html__('Referring page','easy-form-builder'),
			"hdnPageUrl" => static fn() => esc_html__('Page address','easy-form-builder'),
			"hdnPageTitle" => static fn() => esc_html__('Page title','easy-form-builder'),
			"hdnPostId" => static fn() => esc_html__('Post ID','easy-form-builder'),
			"hdnIp" => static fn() => esc_html__('Visitor IP address','easy-form-builder'),
			"hdnUserId" => static fn() => esc_html__('User ID','easy-form-builder'),
			"hdnUserEmail" => static fn() => esc_html__('User email','easy-form-builder'),
			"hdnUserLogin" => static fn() => esc_html__('Username','easy-form-builder'),
			"hdnUserName" => static fn() => esc_html__('User display name','easy-form-builder'),
			"hdnUserRole" => static fn() => esc_html__('User role','easy-form-builder'),
			"hdnDate" => static fn() => esc_html__('Date','easy-form-builder'),
			"hdnTime" => static fn() => esc_html__('Time','easy-form-builder'),
			"hdnDateTime" => static fn() => esc_html__('Date and time','easy-form-builder'),
			"hdnUid" => static fn() => esc_html__('Unique ID','easy-form-builder'),
			"hdnCookie" => static fn() => esc_html__('Cookie','easy-form-builder'),
			"hdnCookieName" => static fn() => esc_html__('Cookie name','easy-form-builder'),
			"hdnTemplate" => static fn() => esc_html__('Value template','easy-form-builder'),
			"hdnVisitorMail" => static fn() => esc_html__('Include in the visitor\'s email copy','easy-form-builder'),
			/* translators: F08: badge of a hidden value in the response viewer */
			"hdnBadge" => static fn() => esc_html__('Hidden','easy-form-builder'),
			/* translators: F05 builder: button that opens the bulk dialog */
			"bulkAdd" => static fn() => esc_html__('Add in bulk','easy-form-builder'),
			/* translators: F05 builder: help of the bulk dialog */
			"bulkHelp" => static fn() => esc_html__('One choice per line. Use “Label|value” to store a different value.','easy-form-builder'),
			/* translators: F05 builder */
			"bulkReplace" => static fn() => esc_html__('Replace current choices','easy-form-builder'),
			/* translators: F05 builder */
			"bulkAppend" => static fn() => esc_html__('Add to the end','easy-form-builder'),
			/* translators: F05 builder: the dialog's button */
			"bulkApply" => static fn() => esc_html__('Add choices','easy-form-builder'),
			/* translators: F05 builder: preview; %1$s = number of choices, %2$s = number of repeated labels */
			"bulkCount" => static fn() => esc_html__('%1$s choices, %2$s repeated labels','easy-form-builder'),
			/* translators: builder: the states of a country or the cities of a state could not be loaded; %s is the country or the state */
			"placeListFail" => static fn() => esc_html__('The list of %s could not be loaded. The choices you had stay.','easy-form-builder'),
			/* translators: below a text box of the form builder. The signs in brackets are the ones stored instead; keep all signs as they are. */
			"signsReplaced" => static fn() => esc_html__('The signs " < > were replaced with signs that look like them (“ ” ＜ ＞). The box shows what is stored.','easy-form-builder'),
			/* translators: F05 builder: %s = line numbers */
			"bulkStripped" => static fn() => esc_html__('The characters " < and > were removed from lines %s.','easy-form-builder'),
			/* translators: F05 builder */
			"bulkTooMany" => static fn() => esc_html__('Only the first 500 lines are added.','easy-form-builder'),
			/* translators: F05 builder: %s = the repeated stored values */
			"bulkDupValue" => static fn() => esc_html__('These stored values are used twice: %s','easy-form-builder'),
			/* translators: F05 phase 2 builder, the "Add in bulk" preview. %s: a number of choice groups */
			"bulkGroups" => static fn() => esc_html__('%s choice groups','easy-form-builder'),
			/* translators: F05 phase 2 builder, under the "Add in bulk" box. Keep “## ” as it is */
			"bulkGroupHelp" => static fn() => esc_html__('A line “## Group name” starts a group of choices; “##” alone ends it.','easy-form-builder'),
			/* translators: F05 phase 2 builder: the group a choice belongs to (shown as a heading above its choices) */
			"optGroup" => static fn() => esc_html__('Group','easy-form-builder'),
			/* translators: F05 builder */
			"presetLists" => static fn() => esc_html__('Ready-made lists','easy-form-builder'),
			/* translators: F05 builder */
			"presetNone" => static fn() => esc_html__('Type or paste your own','easy-form-builder'),
			/* translators: F05 builder: label of the stored value of a choice */
			"optValue" => static fn() => esc_html__('Stored value','easy-form-builder'),
			/* translators: F05 builder */
			"optValDup" => static fn() => esc_html__('Two choices cannot have the same stored value.','easy-form-builder'),
			/* translators: F05 builder */
			"optValPublic" => static fn() => esc_html__('Visitors can see this value in the page source.','easy-form-builder'),
			/* translators: F05 builder */
			"opRandom" => static fn() => esc_html__('Shuffle choices','easy-form-builder'),
			/* translators: F05 builder: a choice that keeps its place when the choices are shuffled */
			"opLock" => static fn() => esc_html__('Keep in place','easy-form-builder'),
			/* translators: F05 builder: badge on the canvas */
			"opRandomBadge" => static fn() => esc_html__('Shuffled for each visitor','easy-form-builder'),
			/* translators: F05: the text of the “Other” choice */
			"otherOpt" => static fn() => esc_html__('Other','easy-form-builder'),
			/* translators: F05 builder */
			"otherAllow" => static fn() => esc_html__('Add an “Other” choice','easy-form-builder'),
			/* translators: F05 builder */
			"otherLabel" => static fn() => esc_html__('Text of the “Other” choice','easy-form-builder'),
			/* translators: F05 builder */
			"otherMax" => static fn() => esc_html__('Longest “Other” answer (characters)','easy-form-builder'),
			/* translators: F05 visitor: %s = the field label */
			"otherReq" => static fn() => esc_html__('Please describe your “Other” answer for %s.','easy-form-builder'),
			/* translators: F05 */
			"selectAll" => static fn() => esc_html__('Select all','easy-form-builder'),
			/* translators: F05 builder */
			"selAllMax" => static fn() => esc_html__('“Select all” is hidden because the maximum is lower than the number of choices.','easy-form-builder'),
			/* translators: a visitor chose something from a list and the site has taken it out of the list meanwhile */
			"optGone" => static fn() => esc_html__('One of your choices is no longer available. Please choose again.','easy-form-builder'),
			/* translators: F05 visitor: %1$s = the field label, %2$s = a number */
			"minSelM_" => static fn() => esc_html__('Choose at least %2$s options in %1$s.','easy-form-builder'),
			/* translators: F05 visitor: %1$s = the field label, %2$s = a number */
			"maxSelM_" => static fn() => esc_html__('Choose at most %2$s options in %1$s.','easy-form-builder'),
			/* translators: builder, a note under the Required / Hidden / Disabled / Read-only switch */
			"chkClosed" => static fn() => esc_html__('Visitors cannot fill this field, so it is not required.','easy-form-builder'),
			/* translators: builder, a switch under "Required" of a Matrix (a table of questions, one per row): what "required" asks of the visitor */
			"mxRowsAll" => static fn() => esc_html__('Every row needs an answer','easy-form-builder'),
			/* translators: builder, the line under that switch while it is off */
			"mxRowsOne" => static fn() => esc_html__('An answer in one row is enough.','easy-form-builder'),
			/* translators: builder, a note under "URL parameter for prefill" of a disabled field */
			"chkKeyOff" => static fn() => esc_html__('A disabled field is not filled from the page address.','easy-form-builder'),
			/* translators: builder, a note under the "Hidden Field" switch of a price field; "rules" = Conditional Logic rules */
			"chkHiddenPrice" => static fn() => esc_html__('This price is hidden, so it is not counted in a form with rules.','easy-form-builder'),
			/* translators: builder, after "This price is hidden, so it is not counted in a form with rules."; "disable" = the "Disabled" switch beside it */
			"chkHiddenPriceDo" => static fn() => esc_html__('To count it, show the field and disable it instead.','easy-form-builder'),
			/* translators: builder, a note beside a radio, checkbox, select, matrix or ranking field whose choices were all deleted */
			"chkNoChoice" => static fn() => esc_html__('This field has no choices yet, so visitors can leave it empty.','easy-form-builder'),
			/* translators: builder, a note beside the list of choices; "text" = the wording of one choice */
			"chkEmptyChoice" => static fn() => esc_html__('A choice has no text. An answer without a text cannot be stored.','easy-form-builder'),
			/* translators: builder, a note under "Min selection"; %1$s and %2$s are the same number: the most choices a visitor can pick */
			"chkMin" => static fn() => esc_html__('At most %1$s can be chosen here, so a higher minimum counts as %2$s.','easy-form-builder'),
			/* translators: builder, "Redirect page" is chosen but its address is empty */
			"chkRedirect" => static fn() => esc_html__('The address of the page is missing. Visitors see the thank-you message instead.','easy-form-builder'),
			/* translators: builder, heading of a list of fields in the dialog after a form was saved */
			"chkSaved" => static fn() => esc_html__('Saved. Please have a look at this:','easy-form-builder'),
			/* translators: F05 builder */
			"minMaxNoLimit" => static fn() => esc_html__('0 or empty = no limit','easy-form-builder'),
			/* translators: F05 builder */
			"invTrack" => static fn() => esc_html__('Limit how many times each choice can be picked','easy-form-builder'),
			/* translators: F05 builder: capacity of one choice */
			"invCap" => static fn() => esc_html__('Available','easy-form-builder'),
			/* translators: F05 builder: help of a choice's capacity */
			"invCapNone" => static fn() => esc_html__('Empty = no limit','easy-form-builder'),
			/* translators: F05 builder */
			"invShowMode" => static fn() => esc_html__('When a choice is used up','easy-form-builder'),
			/* translators: F05 builder: inv_show = disable */
			"invShowDisable" => static fn() => esc_html__('Show it turned off','easy-form-builder'),
			/* translators: F05 builder: inv_show = hide */
			"invShowHide" => static fn() => esc_html__('Hide it','easy-form-builder'),
			/* translators: F05 builder: inv_show = label */
			"invShowLabel" => static fn() => esc_html__('Show “Fully booked” next to it','easy-form-builder'),
			/* translators: F05 builder */
			"invShowLeft" => static fn() => esc_html__('Show how many are left','easy-form-builder'),
			/* translators: F05 visitor: %s = a number */
			"invLeftN" => static fn() => esc_html__('%s left','easy-form-builder'),
			/* translators: F05 visitor: a choice that has no place left */
			"soldOut" => static fn() => esc_html__('Fully booked','easy-form-builder'),
			/* translators: F05 builder */
			"invRelease" => static fn() => esc_html__('Free the place when an entry is deleted','easy-form-builder'),
			"invPool" => static fn() => esc_html__('Shared stock','easy-form-builder'),
			"invPoolNone" => static fn() => esc_html__('Not shared','easy-form-builder'),
			"invPools" => static fn() => esc_html__('Shared stock pools','easy-form-builder'),
			"invPoolHelp" => static fn() => esc_html__('A shared stock pool counts the places of choices in several forms together. Each answer with a linked choice takes one place of the pool.','easy-form-builder'),
			"invPoolName" => static fn() => esc_html__('Pool name','easy-form-builder'),
			"invPoolCap" => static fn() => esc_html__('Places','easy-form-builder'),
			"invPoolUsed" => static fn() => esc_html__('Taken','easy-form-builder'),
			"invPoolLeft" => static fn() => esc_html__('Left','easy-form-builder'),
			"invPoolAdd" => static fn() => esc_html__('Add a pool','easy-form-builder'),
			"invPoolSave" => static fn() => esc_html__('Save','easy-form-builder'),
			/* translators: %s: the name of a shared stock pool (a label of a button that deletes it) */
			"invPoolDel" => static fn() => esc_html__('Delete %s','easy-form-builder'),
			"invPoolDelQ" => static fn() => esc_html__('Delete this pool? The choices linked to it stop counting against it.','easy-form-builder'),
			"invPoolNameM" => static fn() => esc_html__('Please enter a name for the pool.','easy-form-builder'),
			"invPoolCapM" => static fn() => esc_html__('Please enter the number of places (a whole number).','easy-form-builder'),
			"invPoolEmpty" => static fn() => esc_html__('No pools yet.','easy-form-builder'),
			/* translators: F05 builder: %s = a number */
			"invUsed" => static fn() => esc_html__('Taken: %s','easy-form-builder'),
			/* translators: F05 builder */
			"dynSource" => static fn() => esc_html__('Choices come from','easy-form-builder'),
			/* translators: F05 builder */
			"dynManual" => static fn() => esc_html__('Typed here','easy-form-builder'),
			/* translators: F05 builder */
			"dynPosts" => static fn() => esc_html__('Posts or pages','easy-form-builder'),
			/* translators: F05 builder */
			"dynTerms" => static fn() => esc_html__('Categories or tags','easy-form-builder'),
			/* translators: F05 builder */
			"dynUsers" => static fn() => esc_html__('Users','easy-form-builder'),
			/* translators: F05 builder */
			"dynCsv" => static fn() => esc_html__('CSV file','easy-form-builder'),
			/* translators: F05 builder */
			"dynUsersPublic" => static fn() => esc_html__('User display names will be visible to everyone who opens the form.','easy-form-builder'),
			/* translators: F05 builder */
			"dynPostType" => static fn() => esc_html__('Content type','easy-form-builder'),
			/* translators: F05 builder */
			"dynTax" => static fn() => esc_html__('Taxonomy','easy-form-builder'),
			/* translators: F05 builder */
			"dynTerm" => static fn() => esc_html__('Only these categories (ids or slugs, comma separated)','easy-form-builder'),
			/* translators: F05 builder */
			"dynRole" => static fn() => esc_html__('Only these roles','easy-form-builder'),
			/* translators: F05 builder */
			"dynOrderBy" => static fn() => esc_html__('Order by','easy-form-builder'),
			/* translators: F05 builder */
			"dynLimit" => static fn() => esc_html__('How many choices','easy-form-builder'),
			/* translators: F05 builder */
			"dynCsvPick" => static fn() => esc_html__('Choose a CSV file','easy-form-builder'),
			/* translators: F05 builder: %s = number of choices */
			"dynPreviewN" => static fn() => esc_html__('Preview (first %s)','easy-form-builder'),
			/* translators: F05 builder */
			"dynManualKept" => static fn() => esc_html__('Your typed choices are kept and come back when you switch to “Typed here”.','easy-form-builder'),
			/* translators: F05 builder */
			"dynEmpty" => static fn() => esc_html__('Nothing found for this source.','easy-form-builder'),
			/* translators: F05: name of the field type */
			"ranking" => static fn() => esc_html__('Ranking','easy-form-builder'),
			/* translators: F05 visitor: %s = an item */
			"rnkUp" => static fn() => esc_html__('Move %s up','easy-form-builder'),
			/* translators: F05 visitor: %s = an item */
			"rnkDown" => static fn() => esc_html__('Move %s down','easy-form-builder'),
			/* translators: F05 visitor (screen reader): %1$s = the item, %2$s = its position, %3$s = the number of items */
			"rnkMoved" => static fn() => esc_html__('%1$s, position %2$s of %3$s','easy-form-builder'),
			/* translators: F05 visitor */
			"rnkConfirm" => static fn() => esc_html__('Keep this order','easy-form-builder'),
			/* translators: F05 phase 2 ranking results: a column, the average place of a choice (1 = first) */
			"rnkAvg" => static fn() => esc_html__('Average rank','easy-form-builder'),
			/* translators: F05 phase 2 ranking results: a column, the Borda points of a choice (more = ranked higher) */
			"rnkBorda" => static fn() => esc_html__('Points','easy-form-builder'),
			/* translators: F05 phase 2 ranking results: a column, how many answers ranked the choice */
			"rnkTimes" => static fn() => esc_html__('Ranked by','easy-form-builder'),
			/* translators: F05 phase 2 ranking results: a column, the choice */
			"rnkChoice" => static fn() => esc_html__('Choice','easy-form-builder'),
			/* translators: F05 phase 2 entries screen: a button and dialog title */
			"rnkResults" => static fn() => esc_html__('Ranking results','easy-form-builder'),
			/* translators: F05 phase 2 ranking results: how the points are counted */
			"rnkHow" => static fn() => esc_html__('Points: each answer gives a choice the number of choices minus its place (Borda count). Average rank: 1 is first, counted over the answers that ranked it.','easy-form-builder'),
			/* translators: F05 phase 2 ranking results: %s is a number of answers */
			"rnkAnswers" => static fn() => esc_html__('%s answers','easy-form-builder'),
			/* translators: F05 phase 2 ranking results: a button */
			"rnkCsv" => static fn() => esc_html__('Download the results (CSV)','easy-form-builder'),
			/* translators: F05 phase 2 ranking results: a form without a ranking question or without answers */
			"rnkNone" => static fn() => esc_html__('No ranking answers yet.','easy-form-builder'),
			/* translators: F05 visitor: %s = the field label */
			"rnkReq" => static fn() => esc_html__('Please put the items in %s in order.','easy-form-builder'),
			/* translators: F05 visitor */
			"rnkHelp" => static fn() => esc_html__('Drag an item, use its arrows, or press Alt and the up or down arrow.','easy-form-builder'),
			/* translators: F05 builder */
			"rankTop" => static fn() => esc_html__('Rank only the first (0 = all)','easy-form-builder'),
			/* translators: F05 builder */
			"rankTouch" => static fn() => esc_html__('The visitor must move an item or confirm the order','easy-form-builder'),
			/* translators: F05 Settings > export */
			"csvOptVal" => static fn() => esc_html__('Export choices as','easy-form-builder'),
			/* translators: F05 Settings > export */
			"csvOptLabel" => static fn() => esc_html__('Labels','easy-form-builder'),
			/* translators: F05 Settings > export */
			"csvOptValue" => static fn() => esc_html__('Stored values','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plIrProv" => static fn() => esc_html__('Provinces of Iran','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plAfProv" => static fn() => esc_html__('Provinces of Afghanistan','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plJalaliMonths" => static fn() => esc_html__('Solar Hijri months','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plFaWeekdays" => static fn() => esc_html__('Days of the week (from Saturday)','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plFaEducation" => static fn() => esc_html__('Education level (Iran)','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plFaMarital" => static fn() => esc_html__('Marital status','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plFaMilitary" => static fn() => esc_html__('Military service status','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plFaSatisf" => static fn() => esc_html__('Satisfaction scale (Persian)','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plFaLikert" => static fn() => esc_html__('Agreement scale (Persian)','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plFaAge" => static fn() => esc_html__('Age range (Persian)','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plArabStates" => static fn() => esc_html__('Arab League member states','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plSaRegions" => static fn() => esc_html__('Regions of Saudi Arabia','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plAeEmirates" => static fn() => esc_html__('Emirates of the UAE','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plEgGov" => static fn() => esc_html__('Governorates of Egypt','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plGcc" => static fn() => esc_html__('GCC countries','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plHijriMonths" => static fn() => esc_html__('Hijri months','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plArMonths" => static fn() => esc_html__('Gregorian months (Arabic names)','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plArWeekdays" => static fn() => esc_html__('Days of the week (from Sunday, Arabic)','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plArEducation" => static fn() => esc_html__('Education level (Arabic)','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plArSatisf" => static fn() => esc_html__('Satisfaction scale (Arabic)','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plUsStates" => static fn() => esc_html__('U.S. states','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plCaProv" => static fn() => esc_html__('Canadian provinces and territories','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plUkNations" => static fn() => esc_html__('UK nations','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plAuStates" => static fn() => esc_html__('Australian states and territories','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plMonths" => static fn() => esc_html__('Months','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plWeekdays" => static fn() => esc_html__('Days of the week','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plAge" => static fn() => esc_html__('Age range','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plSatisf" => static fn() => esc_html__('Satisfaction scale','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plLikert" => static fn() => esc_html__('Agreement scale','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plImportance" => static fn() => esc_html__('Importance scale','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plLikelihood" => static fn() => esc_html__('Likelihood scale','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plYesNo" => static fn() => esc_html__('Yes / no / not sure','easy-form-builder'),
			/* translators: F05 ready-made list */
			"plEducation" => static fn() => esc_html__('Education level','easy-form-builder'),
			/* translators: F05 builder: link shown instead of a country list */
			"plCountryHint" => static fn() => esc_html__('For countries, use the Country field.','easy-form-builder'),
			"stInsert" => static fn() => esc_html__('Insert a smart tag','easy-form-builder'),
			/* translators: F08 builder: %s = the tag as typed */
			"stUnknown" => static fn() => esc_html__('Unknown smart tag: %s','easy-form-builder'),
			/* translators: F08 builder: %s = a smart tag */
			"stNotHere" => static fn() => esc_html__('%s cannot be used here.','easy-form-builder'),
			"stFieldLater" => static fn() => esc_html__('This answer comes from a later step, so it will be empty here.','easy-form-builder'),
			"stTagUrlPart" => static fn() => esc_html__('Smart tags can only be used after “?” or “#” in a redirect address.','easy-form-builder'),
			"stIpPrivacy" => static fn() => esc_html__('Storing IP addresses may require consent in your country. Check the privacy settings.','easy-form-builder'),
			"stCookieDenied" => static fn() => esc_html__('WordPress sign-in cookies cannot be read.','easy-form-builder'),
			"prefillKey" => static fn() => esc_html__('URL parameter for prefill','easy-form-builder'),
			"prefillExample" => static fn() => esc_html__('Example link','easy-form-builder'),
			"prefillLock" => static fn() => esc_html__('Make read-only after prefill','easy-form-builder'),
			"prefillDup" => static fn() => esc_html__('Another field already uses this parameter.','easy-form-builder'),
			"prefillInvalid" => static fn() => esc_html__('Use letters, digits, "_" or "-" (up to 40).','easy-form-builder'),
			"prefillReserved" => static fn() => esc_html__('WordPress already uses this parameter. Choose another name.','easy-form-builder'),
			/* translators: F08: the general fallback of a smart tag */
			"stUnavailable" => static fn() => esc_html__('Not available','easy-form-builder'),
			/* translators: F07 visitor: one file is too large; %s = megabytes */
			"fileTooBigMB" => static fn() => esc_html__('This file is larger than %s MB.','easy-form-builder'),
			/* translators: F07 visitor: one file of a type the field does not take */
			"fileTypeRefused" => static fn() => esc_html__('This file type is not accepted here.','easy-form-builder'),
			/* translators: F07 visitor: one file would pass the total; %s = megabytes */
			"fileTotalOver" => static fn() => esc_html__('This file would pass the total limit of %s MB.','easy-form-builder'),
			/* translators: F07 visitor: Next / Send pressed while files are still uploading */
			"fileWaitUploads" => static fn() => esc_html__('Please wait until the files finish uploading.','easy-form-builder'),
			/* translators: F07 visitor: button of a field that takes several files */
			"filesAddMore" => static fn() => esc_html__('Add files','easy-form-builder'),
			/* translators: F07 visitor: screen reader announcement; %s = the file name */
			"fileRemovedA11y" => static fn() => esc_html__('%s removed','easy-form-builder'),
			/* translators: F07 visitor: state of one photo being made smaller */
			"fileResizing" => static fn() => esc_html__('Preparing','easy-form-builder'),
			/* F07 phrases end */
			/* translators: F09 builder: heading of the repeater fields in the formula's "Insert field" list (each gives a list of values, one per row) */
			"calcRows" => static fn() => esc_html__('Rows','easy-form-builder'),
			/* translators: F09 builder: palette tile and type name of the repeater group (a set of fields the visitor can repeat) */
			"repeater" => static fn() => esc_html__('Repeater group','easy-form-builder'),
			/* translators: F09 builder: the fewest rows a repeater group needs */
			"minRows" => static fn() => esc_html__('Minimum rows','easy-form-builder'),
			/* translators: F09 builder: the most rows a repeater group allows */
			"maxRows" => static fn() => esc_html__('Maximum rows','easy-form-builder'),
			/* translators: F09 builder: how many rows a repeater group shows when the form opens */
			"defaultRows" => static fn() => esc_html__('Rows shown at start','easy-form-builder'),
			/* translators: F09 builder: take the number of rows from another field (e.g. "Number of travellers") */
			"rowsFrom" => static fn() => esc_html__('Number of rows from field','easy-form-builder'),
			/* translators: F09 builder: choice meaning the visitor adds and removes rows */
			"rowsFromManual" => static fn() => esc_html__('Visitor adds rows','easy-form-builder'),
			/* translators: F09 builder: the title of each row of a repeater group */
			"rowLabel" => static fn() => esc_html__('Row title','easy-form-builder'),
			/* translators: F09 builder: help under the row title; {n} must stay as it is */
			"rowLabelHelp" => static fn() => esc_html__('Use {n} for the row number.','easy-form-builder'),
			/* translators: F09 builder: switch that lets the visitor fold rows */
			"collapsibleRows" => static fn() => esc_html__('Rows can be collapsed','easy-form-builder'),
			/* translators: F09 builder: switch that folds the earlier rows when a row is added */
			"collapsePrev" => static fn() => esc_html__('Collapse earlier rows when a row is added','easy-form-builder'),
			/* translators: F09 builder: how the fields of a row are placed */
			"rptLayout" => static fn() => esc_html__('Row layout','easy-form-builder'),
			/* translators: F09 builder: layout choice, each row in its own card */
			"rptLayoutBlocks" => static fn() => esc_html__('One card per row','easy-form-builder'),
			/* translators: F09 builder: layout choice, the fields of a row next to each other */
			"rptLayoutInline" => static fn() => esc_html__('Fields side by side','easy-form-builder'),
			/* translators: F09 builder: the text of the button that adds a row */
			"rptBtnAdd" => static fn() => esc_html__('Add button text','easy-form-builder'),
			/* translators: F09 builder: switch that asks the visitor before a row is removed */
			"rmvConfirm" => static fn() => esc_html__('Ask before removing a row','easy-form-builder'),
			/* translators: F09 builder: error when a field type cannot go inside a repeater group */
			"rptTypeNotAllowed" => static fn() => esc_html__('This field type cannot be placed inside a repeater group.','easy-form-builder'),
			/* translators: F09 builder: error on save; %s = the group name */
			"rptNoChildren" => static fn() => esc_html__('Add at least one field to the repeater group %s.','easy-form-builder'),
			/* translators: F09 builder: field toolbar button that moves the field into a repeater group */
			"moveToGroup" => static fn() => esc_html__('Move into group','easy-form-builder'),
			/* translators: F09 builder: field toolbar button that moves the field out of its repeater group */
			"moveOutGroup" => static fn() => esc_html__('Move out of group','easy-form-builder'),
			/* translators: F09 builder: delete question for a group; %s = number of fields inside it */
			"rptDeleteConfirm" => static fn() => esc_html__('Delete the group and the %s fields inside it?','easy-form-builder'),
			/* translators: F09 builder: warning about the Conditional Logic add-on and rules inside rows */
			"rptLogicRowsUnsupported" => static fn() => esc_html__('Your Conditional Logic add-on does not support per-row rules yet; required checks inside rows are relaxed on the server.','easy-form-builder'),
			/* translators: F09: CSV column with the number of rows; %s = the group name */
			"rptCount" => static fn() => esc_html__('%s (count)','easy-form-builder'),
			/* translators: F09 builder: hint inside an empty repeater group on the canvas */
			"rptDropHere" => static fn() => esc_html__('Drop fields here','easy-form-builder'),
			/* translators: F09 builder: line on the canvas; %1$s = minimum, %2$s = maximum number of rows */
			"rptRowsRange" => static fn() => esc_html__('Rows: %1$s – %2$s','easy-form-builder'),
			/* translators: F09 builder: error; %s = the most fields a group may hold */
			"rptChildrenCap" => static fn() => esc_html__('A repeater group holds at most %s fields.','easy-form-builder'),
			/* translators: F09 builder: error on save; %s = the most groups a form may hold */
			"rptGroupsCap" => static fn() => esc_html__('A form holds at most %s repeater groups.','easy-form-builder'),
			/* translators: F09 builder: message when there is no group to move a field into */
			"rptNoGroup" => static fn() => esc_html__('Add a repeater group to the form first.','easy-form-builder'),
			/* translators: F09 builder: help under the row limits; %s = the most rows */
			"rptLimitsHelp" => static fn() => esc_html__('At most %s rows.','easy-form-builder'),
			/* translators: F09 builder: error for a row limit that is not a whole number */
			"rptLimitsBad" => static fn() => esc_html__('Please enter a whole number.','easy-form-builder'),
			/* translators: F09 builder: error; %s = the most rows allowed */
			"rptMaxBad" => static fn() => esc_html__('The maximum must be between 1 and %s.','easy-form-builder'),
			/* translators: F09 builder: error for a minimum above the maximum */
			"rptMinBad" => static fn() => esc_html__('The minimum cannot be more than the maximum.','easy-form-builder'),
			/* translators: F09 builder: error for the starting rows */
			"rptDefaultBad" => static fn() => esc_html__('Rows shown at start must be between the minimum and the maximum.','easy-form-builder'),
			/* translators: F09 builder: error for the field that gives the number of rows */
			"rptFromBad" => static fn() => esc_html__('Choose a number or choice field placed before the group.','easy-form-builder'),
			/* translators: F09: the default title of a row; %s = the row number */
			"rowN" => static fn() => esc_html__('Row %s','easy-form-builder'),
			/* translators: F09: the button that adds a row to a repeater group */
			"addRow" => static fn() => esc_html__('Add another','easy-form-builder'),
			/* translators: F09: label of the button that removes a row; %s = the row number */
			"removeRow" => static fn() => esc_html__('Remove row %s','easy-form-builder'),
			/* translators: F09: question shown inside a row before it is removed */
			"removeRowConfirm" => static fn() => esc_html__('Remove this row?','easy-form-builder'),
			/* translators: F09: button that confirms removing a row */
			"rptRemoveBtn" => static fn() => esc_html__('Remove','easy-form-builder'),
			/* translators: F09: button that keeps a row (cancels removing it) */
			"rptKeepBtn" => static fn() => esc_html__('Keep','easy-form-builder'),
			/* translators: F09: screen reader announcement; %s = the row number */
			"rowAdded" => static fn() => esc_html__('Row %s added','easy-form-builder'),
			/* translators: F09: screen reader announcement after a row is removed */
			"rowRemoved" => static fn() => esc_html__('Row removed','easy-form-builder'),
			/* translators: F09: label of the button that opens a folded row; %s = the row number */
			"expandRow" => static fn() => esc_html__('Show row %s','easy-form-builder'),
			/* translators: F09: label of the button that folds a row; %s = the row number */
			"collapseRow" => static fn() => esc_html__('Hide row %s','easy-form-builder'),
			/* translators: F09: message when no more rows can be added; %s = the most rows */
			"rptMaxReached" => static fn() => esc_html__('You have reached the maximum of %s rows.','easy-form-builder'),
			/* translators: F09: error; %1$s = the group name, %2$s = the fewest rows */
			"rptMinRowsMsg" => static fn() => esc_html__('%1$s needs at least %2$s rows.','easy-form-builder'),
			/* translators: F09: error; %1$s = the group name, %2$s = the most rows */
			"rptMaxRowsMsg" => static fn() => esc_html__('%1$s allows at most %2$s rows.','easy-form-builder'),
			/* translators: F09: error; %s = the group name */
			"rptCountMismatch" => static fn() => esc_html__('The number of rows in %s does not match the number you selected.','easy-form-builder'),
			/* translators: F09: error; %1$s = the field name, %2$s = the row number */
			"rptRowRequired" => static fn() => esc_html__('%1$s in row %2$s is required.','easy-form-builder'),
			/* translators: F09: accessible name of a field inside a row; %1$s = the field label, %2$s = the row number */
			"rptChildLabel" => static fn() => esc_html__('%1$s, row %2$s','easy-form-builder'),
			/* translators: F09: number of rows in the response viewer; %s = the number */
			"rptRowsCount" => static fn() => esc_html__('%s rows','easy-form-builder'),
			/* translators: F09 e-mail: after the first rows of a long group; %s = rows not shown */
			"rptMoreRows" => static fn() => esc_html__('%s more rows. See the whole answer in the dashboard.','easy-form-builder'),
			/* translators: F10: form setting (switch) */
			"rvwBfrSbmt" => static fn() => esc_html__('Review answers before submitting','easy-form-builder'),
			/* translators: F10: form setting (switch) */
			"rvwHdEmpty" => static fn() => esc_html__('Hide empty answers in the review','easy-form-builder'),
			/* translators: F10: form setting label */
			"rvwTtlLbl" => static fn() => esc_html__('Review page title','easy-form-builder'),
			/* translators: F10: title of the review page shown before the form is sent */
			"rvwTtl" => static fn() => esc_html__('Review your answers','easy-form-builder'),
			/* translators: F10: button on the review page */
			"rvwEdit" => static fn() => esc_html__('Edit','easy-form-builder'),
			/* translators: F10: accessible name of a button; %s = the step name */
			"rvwEditStep" => static fn() => esc_html__('Edit step %s','easy-form-builder'),
			/* translators: F10: accessible name of a button; %s = the field label */
			"rvwEditField" => static fn() => esc_html__('Edit %s','easy-form-builder'),
			/* translators: F10: button that returns to the review page */
			"rvwBackToReview" => static fn() => esc_html__('Back to review','easy-form-builder'),
			/* translators: F10: button on the review page */
			"rvwConfirm" => static fn() => esc_html__('Confirm and submit','easy-form-builder'),
			/* translators: F10: review page: an optional field left empty */
			"rvwNoAnswer" => static fn() => esc_html__('No answer','easy-form-builder'),
			/* translators: F10: builder note */
			"rvwNotPayment" => static fn() => esc_html__('Review is not available on forms that take a payment inside the form (Stripe, PayPal, PersiaPay).','easy-form-builder'),
			/* translators: F10: review page: the payment amount row */
			"rvwAmount" => static fn() => esc_html__('Amount to pay','easy-form-builder'),
			/* translators: F10: review page: while the site computes the amount */
			"rvwAmountLoading" => static fn() => esc_html__('Checking the amount…','easy-form-builder'),
			/* translators: F10: review page: when the amount could not be checked */
			"rvwAmountLater" => static fn() => esc_html__('The amount is confirmed when you pay.','easy-form-builder'),
			/* translators: F10: review page: alternative text of the signature image */
			"rvwSigned" => static fn() => esc_html__('Signature','easy-form-builder'),
			/* translators: F10: review page; %s = number of files */
			"rvwFilesN" => static fn() => esc_html__('%s files','easy-form-builder'),
			/* translators: F10: review page: text under the title */
			"rvwHelp" => static fn() => esc_html__('Check your answers. Use Edit to change one, then send the form.','easy-form-builder'),
			/* translators: F10: palette tile: a section heading that can collapse the fields after it */
			"section" => static fn() => esc_html__('Section','easy-form-builder'),
			/* translators: F10: section setting (switch) */
			"sectionCollapsible" => static fn() => esc_html__('Visitors can collapse this section','easy-form-builder'),
			/* translators: F10: section setting (switch) */
			"sectionCollapsed" => static fn() => esc_html__('Collapsed when the form opens','easy-form-builder'),
			/* translators: F10: form setting (switch) */
			"sectionAccordion" => static fn() => esc_html__('Keep only one section open at a time','easy-form-builder'),
			/* translators: F10: textarea setting (switch): visitors can format their answer */
			"richText" => static fn() => esc_html__('Rich text editor','easy-form-builder'),
			/* translators: F10: rich text setting label */
			"richToolbar" => static fn() => esc_html__('Toolbar','easy-form-builder'),
			/* translators: F10: rich text toolbar choice */
			"richBasic" => static fn() => esc_html__('Basic','easy-form-builder'),
			/* translators: F10: rich text toolbar choice */
			"richFull" => static fn() => esc_html__('Full','easy-form-builder'),
			/* translators: F10: rich text setting help */
			"richHelp" => static fn() => esc_html__('Bold, italic, underline and lists; Full adds links, quotes and headings. The site keeps only these formats.','easy-form-builder'),
			/* translators: F10: accessible name of the editor's toolbar */
			"rteToolbar" => static fn() => esc_html__('Formatting','easy-form-builder'),
			/* translators: F10: editor button */
			"rteBold" => static fn() => esc_html__('Bold','easy-form-builder'),
			/* translators: F10: editor button */
			"rteItalic" => static fn() => esc_html__('Italic','easy-form-builder'),
			/* translators: F10: editor button */
			"rteUnderline" => static fn() => esc_html__('Underline','easy-form-builder'),
			/* translators: F10: editor button */
			"rteBullets" => static fn() => esc_html__('Bulleted list','easy-form-builder'),
			/* translators: F10: editor button */
			"rteNumbers" => static fn() => esc_html__('Numbered list','easy-form-builder'),
			/* translators: F10: editor button */
			"rteLink" => static fn() => esc_html__('Link','easy-form-builder'),
			/* translators: F10: editor button */
			"rteQuote" => static fn() => esc_html__('Quote','easy-form-builder'),
			/* translators: F10: editor button */
			"rteHeading" => static fn() => esc_html__('Heading','easy-form-builder'),
			/* translators: F10: editor button */
			"rteClear" => static fn() => esc_html__('Clear formatting','easy-form-builder'),
			/* translators: F10: prompt of the editor's link button */
			"rteLinkPrompt" => static fn() => esc_html__('Link address (https://…)','easy-form-builder'),
			/* translators: F10: editor message */
			"rteLinkBad" => static fn() => esc_html__('Only web (http, https) and e-mail links are allowed.','easy-form-builder'),
			/* translators: F10: section settings help */
			"sectionHelp" => static fn() => esc_html__('The section holds the fields after it in this step, up to the next section.','easy-form-builder'),
			"pdfview" => static fn() => esc_html__('PDF viewer','easy-form-builder'),
			"pdfDoc" => static fn() => esc_html__('PDF document','easy-form-builder'),
			"pdfOpen" => static fn() => esc_html__('Open the PDF','easy-form-builder'),
			"pdfDownload" => static fn() => esc_html__('Download the PDF','easy-form-builder'),
			"pdfNone" => static fn() => esc_html__('No PDF chosen yet.','easy-form-builder'),
			/* translators: R7 C5: shown only to the site owner on the live form, after "No PDF chosen yet." */
			"pdfNoneVis" => static fn() => esc_html__('Visitors do not see this field until a PDF is chosen.','easy-form-builder'),
			/* translators: R7 C5: link on the live form (owner only) that opens this PDF field in the form builder */
			"pdfPick" => static fn() => esc_html__('Choose a PDF','easy-form-builder'),
			"pdfSrc" => static fn() => esc_html__('PDF file','easy-form-builder'),
			"pdfChoose" => static fn() => esc_html__('Choose from the media library','easy-form-builder'),
			"pdfSrcHelp" => static fn() => esc_html__('A PDF from this site\'s media library. On phones the form shows a button that opens it.','easy-form-builder'),
			"pdfBad" => static fn() => esc_html__('Choose a PDF from this site\'s media library (an address on another site is not shown).','easy-form-builder'),
			"pdfHeight" => static fn() => esc_html__('Viewer height','easy-form-builder'),
			"pdfDl" => static fn() => esc_html__('Show a download link','easy-form-builder'),
			"pdfHelp" => static fn() => esc_html__('To ask visitors to confirm they read it, add a terms checkbox after the viewer.','easy-form-builder'),
			/* translators: F10: builder, a field's setting: who sees the field */
			"visFor" => static fn() => esc_html__('Show this field to','easy-form-builder'),
			/* translators: F10: builder, Show this field to: every visitor */
			"visAll" => static fn() => esc_html__('Everyone','easy-form-builder'),
			/* translators: F10: builder, Show this field to: users who are logged in */
			"visIn" => static fn() => esc_html__('Signed-in visitors','easy-form-builder'),
			/* translators: F10: builder, Show this field to: visitors who are not logged in */
			"visOut" => static fn() => esc_html__('Guests (not signed in)','easy-form-builder'),
			/* translators: F10: builder, Show this field to: users with one of the WordPress roles ticked below */
			"visRoles" => static fn() => esc_html__('Chosen user roles','easy-form-builder'),
			/* translators: F10: builder canvas mark before the people who see the field, e.g. 'Only for: Editor' */
			"visBadge" => static fn() => esc_html__('Only for','easy-form-builder'),
			/* translators: F10: builder canvas mark when no role is ticked */
			"visNoRole" => static fn() => esc_html__('No role chosen: nobody sees this field','easy-form-builder'),
			/* translators: F10: builder help under Show this field to */
			"visHelp" => static fn() => esc_html__('The site leaves this field out of the page and out of the sent answers for anyone else, and it is never required for them. Administrators follow the rule too.','easy-form-builder'),
			/* translators: F10: shown with a signature that was typed, followed by the name, e.g. 'Typed signature: Jane Doe' */
			"sigTyped" => static fn() => esc_html__('Typed signature','easy-form-builder'),
			/* translators: F10: save notice (and the AI preview): a field visibility rule or a rich text editor changed */
			"layoutSecChange" => static fn() => esc_html__('Who sees a field, or a rich text editor, has changed on this form.','easy-form-builder'),
			/* translators: F12: builder form settings and Settings > Captchas: which CAPTCHA a form shows */
			"captchaProvider" => static fn() => esc_html__('CAPTCHA service','easy-form-builder'),
			/* translators: F12: builder: the CAPTCHA service of the site's settings */
			"siteDefault" => static fn() => esc_html__('Site default','easy-form-builder'),
			/* translators: F12: CAPTCHA service name */
			"reCAPTCHAv3" => static fn() => esc_html__('Google reCAPTCHA v3','easy-form-builder'),
			/* translators: F12: reCAPTCHA v3: the score an answer needs */
			"rc3Threshold" => static fn() => esc_html__('Minimum score','easy-form-builder'),
			/* translators: F12: help under Minimum score */
			"rc3ThresholdHelp" => static fn() => esc_html__('Scores run from 0.0 (likely a bot) to 1.0 (likely a person). 0.5 suits most sites.','easy-form-builder'),
			/* translators: F12: reCAPTCHA v3: what a score under the minimum does */
			"rc3LowAction" => static fn() => esc_html__('Low score','easy-form-builder'),
			/* translators: F12: an answer that looks like spam is kept with the Spam status */
			"markAsSpam" => static fn() => esc_html__('Save as spam','easy-form-builder'),
			/* translators: F12: an answer that looks like spam is refused */
			"blockSubmission" => static fn() => esc_html__('Block the submission','easy-form-builder'),
			/* translators: F12: under a form with reCAPTCHA v3 (Google's required wording; keep the names Privacy Policy and Terms of Service as Google's page titles) */
			"rc3Notice" => static fn() => esc_html__('This site is protected by reCAPTCHA and the Google Privacy Policy and Terms of Service apply.','easy-form-builder'),
			/* translators: F12: builder: a CAPTCHA service without its keys in Settings */
			"captchaKeyMissing" => static fn() => esc_html__('Keys are not set for this service.','easy-form-builder'),
			/* translators: F12: visitor: the CAPTCHA token timed out */
			"captchaExpired" => static fn() => esc_html__('The check expired. Please complete it again.','easy-form-builder'),
			/* translators: F12: visitor: label of the CAPTCHA widget (read by screen readers) */
			"captchaLabel" => static fn() => esc_html__('Security check','easy-form-builder'),
			/* translators: F12: visitor: the CAPTCHA widget could not load or answer */
			"captchaFailed" => static fn() => esc_html__('The security check could not be completed. Please try again.','easy-form-builder'),
			/* translators: QA2-011: visitor: the CAPTCHA service's script did not load (blocked or offline); the form is not sent */
			"captchaNoLoad" => static fn() => esc_html__('The security check could not load. Check your connection, then reload the page.','easy-form-builder'),
			/* translators: F12: visitor: while the CAPTCHA widget loads */
			"captchaLoading" => static fn() => esc_html__('Loading the security check…','easy-form-builder'),
			/* translators: F12: builder preview: placeholder of the CAPTCHA (%s = the service name) */
			"captchaPreview" => static fn() => esc_html__('%s will show here on the page.','easy-form-builder'),
			/* translators: F12: builder select: the site's CAPTCHA service (%s = its name) */
			"captchaSiteDefaultNow" => static fn() => esc_html__('Site default (now %s)','easy-form-builder'),
			/* translators: F12: Settings > Captchas: section title */
			"antiSpamNoCaptcha" => static fn() => esc_html__('Spam protection without CAPTCHA','easy-form-builder'),
			/* translators: F12: Settings: a field people never see; bots that fill it are caught */
			"spamHoneypot" => static fn() => esc_html__('Hidden trap field (honeypot)','easy-form-builder'),
			/* translators: F12: help under the honeypot switch */
			"spamHoneypotHelp" => static fn() => esc_html__('A field visitors never see or reach. Bots that fill every field are caught; people are not asked anything.','easy-form-builder'),
			/* translators: F12: Settings: answers sent faster than this look like spam */
			"spamMinTime" => static fn() => esc_html__('Minimum time to fill (seconds)','easy-form-builder'),
			/* translators: F12: help under Minimum time */
			"spamMinTimeHelp" => static fn() => esc_html__('An answer sent sooner after the visitor starts the form is treated as spam. 0 turns this off.','easy-form-builder'),
			/* translators: F12: Settings: an answer sent without the page's script is treated as spam */
			"spamRequireJs" => static fn() => esc_html__('Require JavaScript','easy-form-builder'),
			/* translators: F12: warning under Require JavaScript */
			"spamRequireJsWarn" => static fn() => esc_html__('Only after checking Request Health: visitors whose firewall blocks the plugin\'s REST route, and pages cached before this version, would be treated as spam.','easy-form-builder'),
			/* translators: F12: Settings: save as spam or refuse */
			"spamAction" => static fn() => esc_html__('What to do with spam','easy-form-builder'),
			/* translators: F12: Settings: spam is refused with an error message */
			"spamReject" => static fn() => esc_html__('Refuse it (nothing is saved)','easy-form-builder'),
			/* translators: F12: help under What to do with spam */
			"spamActionHelp" => static fn() => esc_html__('Payment, registration and login forms always refuse spam.','easy-form-builder'),
			/* translators: F12: Settings: send answers to Akismet */
			"spamAkismet" => static fn() => esc_html__('Check answers with Akismet','easy-form-builder'),
			/* translators: F12: Settings: why the Akismet switch is off */
			"spamAkismetMissing" => static fn() => esc_html__('Akismet is not installed or active.','easy-form-builder'),
			/* translators: F12: privacy note under the Akismet switch */
			"spamAkismetPrivacy" => static fn() => esc_html__('Akismet sends the answers to Automattic to check them.','easy-form-builder'),
			/* translators: F12: Settings: Settings > Discussion > Disallowed Comment Keys */
			"spamDisallowed" => static fn() => esc_html__('Check WordPress\' disallowed words','easy-form-builder'),
			/* translators: F12: help under the disallowed words switch */
			"spamDisallowedHelp" => static fn() => esc_html__('Uses the list in Settings › Discussion › Disallowed Comment Keys.','easy-form-builder'),
			/* translators: F12: Settings: spam answers are deleted after this many days */
			"spamRetention" => static fn() => esc_html__('Delete spam after (days)','easy-form-builder'),
			/* translators: F12: help under Delete spam after */
			"spamRetentionHelp" => static fn() => esc_html__('0 keeps spam until you delete it.','easy-form-builder'),
			/* translators: F12: builder form settings (advanced) */
			"spamOff" => static fn() => esc_html__('Turn off spam checks for this form','easy-form-builder'),
			/* translators: F12: help under Turn off spam checks */
			"spamOffHelp" => static fn() => esc_html__('For an internal form only: the hidden field, the minimum time and the content checks are skipped. The CAPTCHA still applies.','easy-form-builder'),
			/* translators: F12: builder form settings: Akismet for this form */
			"spamFormAkismet" => static fn() => esc_html__('Check this form with Akismet','easy-form-builder'),
			/* translators: F12: dismissible admin notice on sites updated from an older version */
			"spamSuggestNotice" => static fn() => esc_html__('Easy Form Builder can now catch spam without a CAPTCHA: a hidden trap field and a minimum time to fill. Turn them on in Settings › Captchas.','easy-form-builder'),
			/* translators: F12: Settings: note after changing CAPTCHA keys */
			"purgeCacheAfterKeys" => static fn() => esc_html__('Clear the page cache of pages that show a form in a widget after you change CAPTCHA keys.','easy-form-builder'),
			/* translators: F12: Settings > Captchas: tells the two products apart */
			"shieldVsHuman" => static fn() => esc_html__('Shield Security is a separate plugin; Human Shield is the security add-on of Easy Form Builder.','easy-form-builder'),
			/* translators: F12: save notice (and the AI preview): CAPTCHA off or spam checks off */
			"spamSecChange" => static fn() => esc_html__('Spam protection of this form was turned off.','easy-form-builder'),
			/* translators: F12: entries: why an answer is spam (%s = reasons, comma separated) */
			"spamWhy" => static fn() => esc_html__('Spam: %s','easy-form-builder'),
			/* translators: F12: entries history: the answer was saved with the Spam status when it was sent */
			"spamAuto" => static fn() => esc_html__('Saved as spam','easy-form-builder'),
			/* translators: F12: spam reason */
			"spamR_honeypot" => static fn() => esc_html__('Hidden field filled','easy-form-builder'),
			/* translators: F12: spam reason */
			"spamR_too_fast" => static fn() => esc_html__('Sent too fast','easy-form-builder'),
			/* translators: F12: spam reason */
			"spamR_no_js" => static fn() => esc_html__('Sent without JavaScript','easy-form-builder'),
			/* translators: F12: spam reason */
			"spamR_low_score" => static fn() => esc_html__('Low reCAPTCHA score','easy-form-builder'),
			/* translators: F12: spam reason */
			"spamR_akismet" => static fn() => esc_html__('Akismet','easy-form-builder'),
			/* translators: F12: spam reason */
			"spamR_disallowed_keys" => static fn() => esc_html__('Disallowed words','easy-form-builder'),
			/* translators: F12: spam reason: a plugin decided through the efb_spam_verdict filter */
			"spamR_filter" => static fn() => esc_html__('Another plugin','easy-form-builder'),
			/* translators: F12: Settings: placeholder of a stored secret key */
			"captchaSecretSaved" => static fn() => esc_html__('Saved. Type a new key to replace it.','easy-form-builder'),
			/* translators: F12b: name of a CAPTCHA service (product name) */
			"reCAPTCHAv2i" => static fn() => esc_html__('Google reCAPTCHA v2 (invisible)','easy-form-builder'),
			/* translators: F12b: builder: reCAPTCHA v3 option */
			"rc3Fallback" => static fn() => esc_html__('Show the checkbox when the score is low','easy-form-builder'),
			/* translators: F12b: builder: help of the option above */
			"rc3FallbackHelp" => static fn() => esc_html__('Needs the reCAPTCHA v2 keys too.','easy-form-builder'),
			/* translators: F12b: builder: the reCAPTCHA v3 action name of a form */
			"rc3Action" => static fn() => esc_html__('Action name','easy-form-builder'),
			/* translators: F12b: builder: help of the action name */
			"rc3ActionHelp" => static fn() => esc_html__('Letters, digits, _ and / only. Shown in your reCAPTCHA admin console.','easy-form-builder'),
			/* translators: F12b: Settings > Captchas: where Google's script is loaded from */
			"rcHost" => static fn() => esc_html__('Load reCAPTCHA from','easy-form-builder'),
			/* translators: F12b: Settings > Captchas: help */
			"rcHostHelp" => static fn() => esc_html__('Use recaptcha.net where google.com is blocked.','easy-form-builder'),
			/* translators: F12b: builder: CAPTCHA option */
			"cpTheme" => static fn() => esc_html__('Theme','easy-form-builder'),
			/* translators: F12b: builder: CAPTCHA option */
			"cpSize" => static fn() => esc_html__('Size','easy-form-builder'),
			/* translators: F12b: builder: CAPTCHA option (language of the widget) */
			"cpLang" => static fn() => esc_html__('Language','easy-form-builder'),
			/* translators: F12b: builder: CAPTCHA option */
			"cpAlign" => static fn() => esc_html__('Alignment','easy-form-builder'),
			/* translators: F12b: builder: CAPTCHA option (Google's badge) */
			"cpBadge" => static fn() => esc_html__('Badge position','easy-form-builder'),
			/* translators: F12b: builder: CAPTCHA option (when the widget shows) */
			"cpAppearance" => static fn() => esc_html__('Appearance','easy-form-builder'),
			/* translators: F12b: builder: CAPTCHA option (when the check starts) */
			"cpStart" => static fn() => esc_html__('Start the check','easy-form-builder'),
			/* translators: F12b: builder: CAPTCHA option */
			"cpDifficulty" => static fn() => esc_html__('Difficulty','easy-form-builder'),
			/* translators: F12b: builder: CAPTCHA option value */
			"cpAuto" => static fn() => esc_html__('Automatic','easy-form-builder'),
			/* translators: F12b: builder: CAPTCHA option value (theme) */
			"cpLight" => static fn() => esc_html__('Light','easy-form-builder'),
			/* translators: F12b: builder: CAPTCHA option value (theme) */
			"cpDark" => static fn() => esc_html__('Dark','easy-form-builder'),
			/* translators: F12b: builder: CAPTCHA option value (size) */
			"cpNormal" => static fn() => esc_html__('Normal','easy-form-builder'),
			/* translators: F12b: builder: CAPTCHA option value (size) */
			"cpCompact" => static fn() => esc_html__('Compact','easy-form-builder'),
			/* translators: F12b: builder: CAPTCHA option value (size) */
			"cpFlexible" => static fn() => esc_html__('Full width','easy-form-builder'),
			/* translators: F12b: builder: CAPTCHA option value (size) */
			"cpInvisible" => static fn() => esc_html__('Invisible','easy-form-builder'),
			/* translators: F12b: builder: CAPTCHA option value (alignment: the start of the line) */
			"cpStartAlign" => static fn() => esc_html__('Start','easy-form-builder'),
			/* translators: F12b: builder: CAPTCHA option value (alignment) */
			"cpCenter" => static fn() => esc_html__('Center','easy-form-builder'),
			/* translators: F12b: builder: CAPTCHA option value (alignment: the end of the line) */
			"cpEndAlign" => static fn() => esc_html__('End','easy-form-builder'),
			/* translators: F12b: builder: CAPTCHA option value (badge) */
			"cpInline" => static fn() => esc_html__('Inline','easy-form-builder'),
			/* translators: F12b: builder: CAPTCHA option value (badge) */
			"cpHidden" => static fn() => esc_html__('Hidden','easy-form-builder'),
			/* translators: F12b: builder: CAPTCHA option value (badge) */
			"cpBottomRight" => static fn() => esc_html__('Bottom right','easy-form-builder'),
			/* translators: F12b: builder: CAPTCHA option value (badge) */
			"cpBottomLeft" => static fn() => esc_html__('Bottom left','easy-form-builder'),
			/* translators: F12b: builder: CAPTCHA option value (language) */
			"cpPageLang" => static fn() => esc_html__('Language of the page','easy-form-builder'),
			/* translators: F12b: builder: when Google's badge is hidden */
			"cpBadgeHiddenNote" => static fn() => esc_html__('Google requires its notice when the badge is hidden; it is shown under the submit button.','easy-form-builder'),
			/* translators: F12b: builder: CAPTCHA option */
			"cpMsgFailed" => static fn() => esc_html__('Message when the check fails','easy-form-builder'),
			/* translators: F12b: builder: CAPTCHA option */
			"cpMsgRequired" => static fn() => esc_html__('Message when the check is missing','easy-form-builder'),
			/* translators: F12b: visitor: the score was low, the checkbox is shown */
			"cpChallenge" => static fn() => esc_html__('Please confirm you are not a robot.','easy-form-builder'),
			/* translators: F12b: builder / settings: link to the Add-ons page */
			"cpInstallAddon" => static fn() => esc_html__('Install the add-on','easy-form-builder'),
			/* translators: F12b: builder / settings: a CAPTCHA add-on that is not installed */
			"cpNotInstalled" => static fn() => esc_html__('Not installed','easy-form-builder'),
			/* translators: F12b: builder / settings: a CAPTCHA add-on needs a plan */
			"cpPlanNeeded" => static fn() => esc_html__('Available on Free Plus and Pro','easy-form-builder'),
			/* translators: F12b: admin notice. %1$s: number of forms, %2$s: a CAPTCHA service, %3$s: what protects them now */
			"cpUnavailableNotice" => static fn() => esc_html__('%1$s forms use %2$s, which is not available now. They are protected by %3$s.','easy-form-builder'),
			/* translators: F12b: admin notice: what protects the forms (fills %3$s above) */
			"cpFallbackSoft" => static fn() => esc_html__('the hidden field and the minimum time','easy-form-builder'),
			/* translators: F12b: shown above a form to a signed-in administrator only */
			"cpKeysMissingAdmin" => static fn() => esc_html__('The CAPTCHA keys of this form are not set. Visitors see the form with basic spam protection.','easy-form-builder'),
			/* translators: F12b: admin notice. %s: add-on name */
			"cpUpdateAddon" => static fn() => esc_html__('Update the %s add-on: it was made for an older version of Easy Form Builder.','easy-form-builder'),
			/* translators: F12b: settings: a CAPTCHA add-on that is off or too old */
			"cpUpdateAddonShort" => static fn() => esc_html__('Update or turn on the add-on','easy-form-builder'),
			/* translators: F12b: builder: a CAPTCHA service on a form that stores no IP address */
			"cpPrivacyIp" => static fn() => esc_html__('This service gets the visitor\'s IP address from the browser, whatever your IP setting.','easy-form-builder'),
			/* translators: F12b: settings: %s: the company and country a CAPTCHA service sends data to */
			"cpPrivacyWhere" => static fn() => esc_html__('Data goes to: %s','easy-form-builder'),
			/* translators: F12b: settings: heading of the CAPTCHA add-ons' settings */
			"cpAddonProviders" => static fn() => esc_html__('CAPTCHA add-ons','easy-form-builder'),
			/* translators: F12b: settings: %s: names of the values that were not saved */
			"cpvRefused" => static fn() => esc_html__('Not saved: %s','easy-form-builder'),
			/* translators: F12b: settings: a secret key is saved; %s: its last characters as •••• 1234 */
			"secretSavedMask" => static fn() => esc_html__('Saved (%s)','easy-form-builder'),
			/* translators: F12b: settings: button */
			"secretReplace" => static fn() => esc_html__('Replace','easy-form-builder'),
			/* translators: F12b: settings: button that removes a saved secret key */
			"secretRemove" => static fn() => esc_html__('Remove','easy-form-builder'),
			/* translators: F12b: settings: help under a secret key */
			"secretKeep" => static fn() => esc_html__('Leave empty to keep the saved key.','easy-form-builder'),
			/* translators: F12b-L: settings: under the list of the installed CAPTCHA add-ons */
			"cpAddonsHelp" => static fn() => esc_html__('Each add-on has its own settings page.','easy-form-builder'),
			/* translators: F12b-L: settings: status of a CAPTCHA add-on whose keys are set */
			"cpStatusReady" => static fn() => esc_html__('Ready','easy-form-builder'),
			/* translators: F12b-L: settings: status of a CAPTCHA add-on whose keys are missing */
			"cpStatusKeys" => static fn() => esc_html__('Needs keys','easy-form-builder'),
			/* translators: R6 G2-4: settings: status of a CAPTCHA service whose keys the service itself refused (they do not belong together) */
			"cpStatusRefused" => static fn() => esc_html__('Keys refused','easy-form-builder'),
			/* translators: R6 G2-4: owner notice and settings warning: %1$s = CAPTCHA service name, %2$s = date and time of the refusal */
			"cpKeysRefused" => static fn() => esc_html__('%1$s refused this site\'s keys on %2$s, so forms that use it cannot be sent. Copy the site key and the secret key of the same site from the service\'s dashboard and save them again.','easy-form-builder'),
			/* translators: R6 G2-4: owner notice: link to the CAPTCHA keys */
			"cpFixKeys" => static fn() => esc_html__('Check the keys','easy-form-builder'),
			/* translators: R6 G2-4: visitor: the CAPTCHA service refused the site's keys (the owner's set-up); nothing to solve again */
			"cpUnavailable" => static fn() => esc_html__('The security check is not working on this site right now, so the form cannot be sent. Please try again later.','easy-form-builder'),
			/* translators: R7 C3: visitor, after the CAPTCHA sentence above, only when the owner's dashboard notice exists */
			"cpOwnerSees" => static fn() => esc_html__('The site owner can see this problem in their dashboard.','easy-form-builder'),
			/* translators: F12b-L: settings: status of a CAPTCHA add-on the site's plan does not include */
			"cpStatusPlan" => static fn() => esc_html__('Off for your plan','easy-form-builder'),
			/* translators: PAY-OUT: settings › Payments: title of the list of forms moved to the payment add-ons' new fields */
			"pmvTitle" => static fn() => esc_html__('Forms moved to the new payment fields','easy-form-builder'),
			/* translators: PAY-OUT: settings › Payments: help under that title */
			"pmvHelp" => static fn() => esc_html__('Forms with the older Stripe, PayPal or Persia Pay field are moved one by one to the add-on\'s new field. They charge the same amounts, and earlier entries and receipts stay as they are. You can move a form back.','easy-form-builder'),
			/* translators: PAY-OUT: status of a form moved to the new payment field */
			"pmvMoved" => static fn() => esc_html__('Moved','easy-form-builder'),
			/* translators: PAY-OUT: status of a form not looked at yet */
			"pmvPending" => static fn() => esc_html__('Waiting to be moved','easy-form-builder'),
			/* translators: PAY-OUT: status of a form whose payment add-on is off or older */
			"pmvWaitAddon" => static fn() => esc_html__('Waiting: update or turn on the add-on','easy-form-builder'),
			/* translators: PAY-OUT: status of a form whose gateway has no keys yet */
			"pmvWaitKeys" => static fn() => esc_html__('Waiting: add the keys in the add-on\'s settings','easy-form-builder'),
			/* translators: PAY-OUT: status of a form that keeps the older field (a subscription or another gateway) */
			"pmvStays" => static fn() => esc_html__('Stays on the older field','easy-form-builder'),
			/* translators: PAY-OUT: status of a form that is not moved because the charged amount would change */
			"pmvAmount" => static fn() => esc_html__('Not moved: the amount would change','easy-form-builder'),
			/* translators: QA r9 A4: Settings › Payments: status of a Toman form of the older Persia Pay field, which charges ZarinPal rials */
			"pmvToman" => static fn() => esc_html__('Not moved: visitors pay a tenth of the Toman prices shown (the older field charges rials)','easy-form-builder'),
			/* translators: QA r9 A4: button that moves that form to the new ZarinPal field keeping its Toman prices */
			"pmvTomanMove" => static fn() => esc_html__('Charge the Toman prices shown','easy-form-builder'),
			/* translators: QA r9 A4: confirmation of that button */
			"pmvTomanConfirm" => static fn() => esc_html__('Move this form to the new ZarinPal field in Toman? Visitors then pay the Toman prices shown, ten times what the older field charges now. You can move it back.','easy-form-builder'),
			/* translators: PAY-OUT: status of a form that is not moved because it is not ready to take payments */
			"pmvNotReady" => static fn() => esc_html__('Not moved yet: fix the form','easy-form-builder'),
			"pmvRecurPro" => static fn() => esc_html__('Waiting: subscriptions need the Pro plan','easy-form-builder'),
			/* translators: PAY-OUT: status of a form the admin moved back to the older field */
			"pmvBack" => static fn() => esc_html__('Moved back','easy-form-builder'),
			/* translators: PAY-OUT: button that moves a form back to the older payment field */
			"pmvUndo" => static fn() => esc_html__('Move back','easy-form-builder'),
			/* translators: PAY-OUT: button that moves a form to the new payment field now */
			"pmvMove" => static fn() => esc_html__('Move now','easy-form-builder'),
			/* translators: PAY-OUT: button that looks at the waiting forms now */
			"pmvRun" => static fn() => esc_html__('Check now','easy-form-builder'),
			/* translators: PAY-OUT: confirmation before moving a form back */
			"pmvConfirm" => static fn() => esc_html__('Move this form back to the older payment field? Visitors then pay through the older field again.','easy-form-builder'),
			/* translators: PAY-OUT: the move or the move back could not be done */
			"pmvFailed" => static fn() => esc_html__('That did not work. Please try again.','easy-form-builder'),
			/* translators: F12b-L: add-on settings page: before the status of the add-on */
			"cpStatus" => static fn() => esc_html__('Status:','easy-form-builder'),
			/* translators: F12b-L: add-on settings page title. %s: the CAPTCHA add-on's name */
			"cpSettingsOf" => static fn() => esc_html__('%s settings','easy-form-builder'),
			/* translators: F12b-L: add-on settings page: link back to Easy Form Builder's Settings */
			"cpBackToSettings" => static fn() => esc_html__('Back to Settings','easy-form-builder'),
			/* translators: F12b-L: add-on settings page of an add-on that is not there */
			"cpScreenMissing" => static fn() => esc_html__('This CAPTCHA add-on is not installed or not active.','easy-form-builder'),
			/* translators: F12b-L: add-on settings page: after Save */
			"cpSettingsSaved" => static fn() => esc_html__('Settings saved.','easy-form-builder'),
			/* translators: F12b-L: add-on settings page: under the title */
			"cpSecretsNote" => static fn() => esc_html__('Keys are stored encrypted and never shown again. Leave a key empty to keep the saved one.','easy-form-builder'),
			/* translators: F12b-L: add-on settings page: checkbox under a saved secret key */
			"cpRemoveSaved" => static fn() => esc_html__('Remove the saved key','easy-form-builder'),
			/* translators: F12b: settings: confirmation before a saved key is removed */
			"secretRemoveConfirm" => static fn() => esc_html__('Remove the saved key? The forms that use it lose this check until you add a new one.','easy-form-builder'),
			/* translators: F12b: admin notice button */
			"spamTurnOnRecommended" => static fn() => esc_html__('Turn on recommended protection','easy-form-builder'),
			/* translators: F12b: admin notice after the button above */
			"spamTurnedOn" => static fn() => esc_html__('Spam protection is on: hidden field, 3 seconds, spam kept 30 days.','easy-form-builder'),
			/* translators: F12b: visitor: label of the CAPTCHA of a reply box */
			"replyCaptchaLabel" => static fn() => esc_html__('Security check for replies','easy-form-builder'),
			/* translators: F12b: visitor: too many replies were sent */
			"replyTooMany" => static fn() => esc_html__('Too many replies. Please wait a few minutes.','easy-form-builder'),
			/* translators: F12b: visitor: too many replies; %s is the time left, for example "5 minutes" */
			"replyWaitFor" => static fn() => esc_html__('Too many replies for now. You can send again in %s. Your text is kept.','easy-form-builder'),
			/* translators: F12b: visitor: the wait after too many replies is over */
			"replyReady" => static fn() => esc_html__('You can send your reply now.','easy-form-builder'),
			/* translators: F12b: Settings > Captchas: title of the reply box settings */
			"replyBoxTitle" => static fn() => esc_html__('Reply box','easy-form-builder'),
			/* translators: F12b: Settings > Captchas */
			"replyPassMin" => static fn() => esc_html__('After one solved check, no new check for (minutes)','easy-form-builder'),
			/* translators: F12b: Settings > Captchas */
			"replyPassHelp" => static fn() => esc_html__('Each reply renews it. Staff and the signed-in sender of an entry are never asked; staff have no limits.','easy-form-builder'),
			/* translators: F12b: Settings > Captchas */
			"replyRlTrack" => static fn() => esc_html__('Replies per conversation in 10 minutes','easy-form-builder'),
			/* translators: F12b: Settings > Captchas */
			"replyRlIpOn" => static fn() => esc_html__('Limit replies per address','easy-form-builder'),
			/* translators: F12b: Settings > Captchas */
			"replyRlIp" => static fn() => esc_html__('Replies per address in an hour','easy-form-builder'),
			/* translators: F12b: Settings > Captchas */
			"loginCaptchaOn" => static fn() => esc_html__('Also check the CAPTCHA on login and registration','easy-form-builder'),
			/* translators: F12: Settings: link to the CAPTCHA service's key page */
			"captchaGetKeys" => static fn() => esc_html__('Get the keys','easy-form-builder'),
			/* translators: F15: builder palette: search box label and placeholder */
			"searchFields" => static fn() => esc_html__('Search fields','easy-form-builder'),
			/* translators: F15: builder palette search: no result; %s is what the admin typed */
			"noFieldFound" => static fn() => esc_html__('No field matches "%s"','easy-form-builder'),
			/* translators: F15: builder palette search: number of tiles shown; %s is a number */
			"nFieldsFound" => static fn() => esc_html__('%s fields found','easy-form-builder'),
			/* translators: F15: builder: title of the shortcuts dialog and its toolbar button */
			"shortcuts" => static fn() => esc_html__('Keyboard shortcuts','easy-form-builder'),
			/* translators: F15: builder shortcuts dialog: switch for the one-key shortcuts (accessibility) */
			"scSingleKeys" => static fn() => esc_html__('Allow single-key shortcuts (/ and ?)','easy-form-builder'),
			/* translators: F15: builder shortcuts dialog: help text */
			"scNote" => static fn() => esc_html__('Shortcuts work while the builder is open and no text box has the focus (Save and Esc work everywhere).','easy-form-builder'),
			/* translators: F15: builder shortcuts dialog: column header */
			"scAction" => static fn() => esc_html__('Action','easy-form-builder'),
			/* translators: F15: builder shortcuts dialog: column header */
			"scKeys" => static fn() => esc_html__('Keys','easy-form-builder'),
			/* translators: F15: builder shortcut: save the form */
			"scSave" => static fn() => esc_html__('Save','easy-form-builder'),
			/* translators: F15: builder shortcut */
			"scUndo" => static fn() => esc_html__('Undo','easy-form-builder'),
			/* translators: F15: builder shortcut */
			"scRedo" => static fn() => esc_html__('Redo','easy-form-builder'),
			/* translators: F15: builder shortcut: focus the palette search */
			"scSearch" => static fn() => esc_html__('Search fields','easy-form-builder'),
			/* translators: F15: builder shortcut */
			"scDelete" => static fn() => esc_html__('Delete selected field','easy-form-builder'),
			/* translators: F15: builder shortcut */
			"scDuplicate" => static fn() => esc_html__('Duplicate selected field','easy-form-builder'),
			/* translators: F15: builder shortcut: Alt+Up / Alt+Down */
			"scMove" => static fn() => esc_html__('Move selected field','easy-form-builder'),
			/* translators: F15: builder shortcut: Esc */
			"scClose" => static fn() => esc_html__('Close panel','easy-form-builder'),
			/* translators: F15: builder shortcut: Alt+P */
			"scPreview" => static fn() => esc_html__('Preview','easy-form-builder'),
			/* translators: F15: builder shortcut: Shift+/ */
			"scHelp" => static fn() => esc_html__('Show shortcuts','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the text field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_text" => static fn() => esc_html__('text, single line, short answer, input','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the name field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_name" => static fn() => esc_html__('name, full name, first name, last name','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the password field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_password" => static fn() => esc_html__('password, secret, pin','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the email field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_email" => static fn() => esc_html__('email, e-mail, mail','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the number field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_number" => static fn() => esc_html__('number, numeric, digits, quantity','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the textarea field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_textarea" => static fn() => esc_html__('long text, paragraph, comment, message','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the steps field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_steps" => static fn() => esc_html__('step, page, page break','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the checkbox field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_checkbox" => static fn() => esc_html__('checkbox, multiple choice, tick','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the radio field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_radio" => static fn() => esc_html__('radio, single choice, option','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the select field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_select" => static fn() => esc_html__('dropdown, select, list','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the multiselect field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_multiselect" => static fn() => esc_html__('multi select, dropdown, tags','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the tel field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_tel" => static fn() => esc_html__('phone, telephone','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the mobile field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_mobile" => static fn() => esc_html__('phone, cell, cellphone, mobile number, sms','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the range field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_range" => static fn() => esc_html__('slider, scale','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the date field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_date" => static fn() => esc_html__('date, day, calendar, birthday','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the advdate field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_advdate" => static fn() => esc_html__('date range, time, calendar, booking','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the file field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_file" => static fn() => esc_html__('upload, attachment, document','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the dadfile field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_dadfile" => static fn() => esc_html__('drag and drop, upload, attachment','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the audio_recorder field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_audio_recorder" => static fn() => esc_html__('audio, voice, microphone','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the video_recorder field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_video_recorder" => static fn() => esc_html__('video, camera, webcam','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the screen_recorder field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_screen_recorder" => static fn() => esc_html__('screen, screencast, capture','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the address field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_address" => static fn() => esc_html__('address, street, city, postal code','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the payCheckbox field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_payCheckbox" => static fn() => esc_html__('products, price, payment','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the payRadio field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_payRadio" => static fn() => esc_html__('product, price, payment','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the prcfld field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_prcfld" => static fn() => esc_html__('price, amount','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the ttlprc field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_ttlprc" => static fn() => esc_html__('total, sum, cart','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the maps field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_maps" => static fn() => esc_html__('map, location, place','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the stripe field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_stripe" => static fn() => esc_html__('card, credit card, payment','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the paypal field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_paypal" => static fn() => esc_html__('payment','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the url field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_url" => static fn() => esc_html__('link, website','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the conturyList field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_conturyList" => static fn() => esc_html__('country, nation','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the stateProvince field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_stateProvince" => static fn() => esc_html__('state, province, region','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the cityList field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_cityList" => static fn() => esc_html__('city, town','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the esign field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_esign" => static fn() => esc_html__('signature, sign','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the switch field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_switch" => static fn() => esc_html__('toggle, on off','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the chlCheckBox field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_chlCheckBox" => static fn() => esc_html__('checklist, quantity','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the heading field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_heading" => static fn() => esc_html__('title, header','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the section field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_section" => static fn() => esc_html__('group, divider','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the pdfview field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_pdfview" => static fn() => esc_html__('pdf, document, viewer, terms','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the drawing field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_drawing" => static fn() => esc_html__('drawing, sketch, draw, paint, doodle','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the blanks field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_blanks" => static fn() => esc_html__('fill in the blanks, cloze, gaps, sentence','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the color field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_color" => static fn() => esc_html__('colour, picker','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the rating field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_rating" => static fn() => esc_html__('stars, review, score','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the yesNo field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_yesNo" => static fn() => esc_html__('yes, no, confirm','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the link field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_link" => static fn() => esc_html__('button, url','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the html field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_html" => static fn() => esc_html__('code, custom content','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the pointr5 field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_pointr5" => static fn() => esc_html__('score, points','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the pointr10 field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_pointr10" => static fn() => esc_html__('score, nps, points','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the imgRadio field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_imgRadio" => static fn() => esc_html__('image choice, picture','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the pdate field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_pdate" => static fn() => esc_html__('jalali, shamsi, calendar','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the ardate field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_ardate" => static fn() => esc_html__('hijri, calendar','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the trmCheckbox field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_trmCheckbox" => static fn() => esc_html__('terms, consent, agree, privacy','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the ranking field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_ranking" => static fn() => esc_html__('order, sort, priority','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the calc field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_calc" => static fn() => esc_html__('calculation, formula, total','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the repeater field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_repeater" => static fn() => esc_html__('repeat, rows, add more','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the hiddenField field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_hiddenField" => static fn() => esc_html__('hidden, utm, tracking','easy-form-builder'),
			/* translators: F15: builder toolbar button and shortcut */
			"undo" => static fn() => esc_html__('Undo','easy-form-builder'),
			/* translators: F15: builder toolbar button and shortcut */
			"redo" => static fn() => esc_html__('Redo','easy-form-builder'),
			/* translators: F15: builder message after undo; %s names the change */
			"undoneX" => static fn() => esc_html__('Undone: %s','easy-form-builder'),
			/* translators: F15: builder message after redo; %s names the change */
			"redoneX" => static fn() => esc_html__('Redone: %s','easy-form-builder'),
			/* translators: F15: undo history entry; %s is a field type name */
			"hAddField" => static fn() => esc_html__('Add %s','easy-form-builder'),
			/* translators: F15: undo history entry; %s is a field label */
			"hDelField" => static fn() => esc_html__('Delete %s','easy-form-builder'),
			/* translators: F15: undo history entry; %s is a field label */
			"hDupField" => static fn() => esc_html__('Duplicate %s','easy-form-builder'),
			/* translators: F15: undo history entry; %s is a field label */
			"hMoveField" => static fn() => esc_html__('Move %s','easy-form-builder'),
			/* translators: F15: undo history entry; %s is the name of a setting or a field */
			"hEditSetting" => static fn() => esc_html__('Change %s','easy-form-builder'),
			/* translators: F15: undo history entry */
			"hAddOption" => static fn() => esc_html__('Add option','easy-form-builder'),
			/* translators: F15: undo history entry */
			"hDelOption" => static fn() => esc_html__('Delete option','easy-form-builder'),
			/* translators: F15: undo history entry */
			"hAddStep" => static fn() => esc_html__('Add step','easy-form-builder'),
			/* translators: F15: undo history entry */
			"hDelStep" => static fn() => esc_html__('Delete step','easy-form-builder'),
			/* translators: F15: undo history entry: the list of states or cities was loaded */
			"hLoadStates" => static fn() => esc_html__('Load list','easy-form-builder'),
			/* translators: F15: undo history entry without a name */
			"hEdit" => static fn() => esc_html__('Change','easy-form-builder'),
			/* translators: F15: undo history entry of a change made by the AI assistant; %s names it */
			"hAutoPilot" => static fn() => esc_html__('AutoPilot: %s','easy-form-builder'),
			/* translators: F15: undo history entry of the AI assistant */
			"hApiSetForm" => static fn() => esc_html__('Replace the form','easy-form-builder'),
			/* translators: F15: undo history entry of the AI assistant */
			"hApiInsert" => static fn() => esc_html__('Add fields','easy-form-builder'),
			/* translators: F15: undo history entry of the AI assistant */
			"hApiRemove" => static fn() => esc_html__('Remove fields','easy-form-builder'),
			/* translators: F15: undo history entry of the AI assistant */
			"hApiType" => static fn() => esc_html__('Change the form type','easy-form-builder'),
			/* translators: F15: undo history entry of the AI assistant */
			"hApiSettings" => static fn() => esc_html__('Change the form settings','easy-form-builder'),
			/* translators: F15: builder palette search: other words for the table_matrix field, comma separated; write the words people use in your language (not a translation of each English word) */
			"palette_syn_table_matrix" => static fn() => esc_html__('matrix, grid, likert','easy-form-builder'),
			/* translators: F15: builder toolbar button and dialog title: saved versions of the form */
			"revisions" => static fn() => esc_html__('Versions','easy-form-builder'),
			/* translators: F15: versions dialog */
			"revNone" => static fn() => esc_html__('No earlier versions yet. A version is kept each time you save.','easy-form-builder'),
			/* translators: F15: versions dialog button */
			"revRestore" => static fn() => esc_html__('Restore','easy-form-builder'),
			/* translators: F15: versions dialog button: show the fields of a version */
			"revPreview" => static fn() => esc_html__('View','easy-form-builder'),
			/* translators: F15: versions dialog button */
			"revCompare" => static fn() => esc_html__('Compare with current','easy-form-builder'),
			/* translators: F15: builder message; %s is a date */
			"revRestored" => static fn() => esc_html__('Version from %s loaded. Save to keep it.','easy-form-builder'),
			/* translators: F15: note kept with a version saved after a restore; %s is a date */
			"revRestoredNote" => static fn() => esc_html__('Restored from the version of %s','easy-form-builder'),
			/* translators: F15: versions dialog question; %s is a date */
			"revRestoreQ" => static fn() => esc_html__('Load the version from %s into the builder? Nothing is saved until you click Save, and you can undo it.','easy-form-builder'),
			/* translators: F15: undo history entry; %s is a date */
			"hRestoreRev" => static fn() => esc_html__('Restore version from %s','easy-form-builder'),
			/* translators: F15: versions dialog column */
			"revDate" => static fn() => esc_html__('Date','easy-form-builder'),
			/* translators: F15: versions dialog column: user and how (builder, AutoPilot, ...) */
			"revSource" => static fn() => esc_html__('Saved by','easy-form-builder'),
			/* translators: F15: versions dialog column */
			"revFields" => static fn() => esc_html__('Fields','easy-form-builder'),
			/* translators: F15: versions dialog column */
			"revSteps" => static fn() => esc_html__('Steps','easy-form-builder'),
			/* translators: F15: versions dialog column */
			"revNote" => static fn() => esc_html__('Note','easy-form-builder'),
			/* translators: F15 phase 2: builder toolbar button and dialog title; a short note kept with the version the next save makes */
			"verNote" => static fn() => esc_html__('Note for this version','easy-form-builder'),
			/* translators: F15 phase 2: short label of the version note button */
			"verNoteShort" => static fn() => esc_html__('Note','easy-form-builder'),
			/* translators: F15 phase 2: version note button when a note waits for the next save */
			"verNoteSet" => static fn() => esc_html__('Version note (added)','easy-form-builder'),
			/* translators: F15 phase 2: help under the version note box */
			"verNoteHelp" => static fn() => esc_html__('Optional. It is kept with the version your next save makes, and shown in Versions.','easy-form-builder'),
			/* translators: F15 phase 2: %1$s typed characters, %2$s the limit */
			"verNoteCount" => static fn() => esc_html__('%1$s of %2$s characters','easy-form-builder'),
			/* translators: F15 phase 2: version note dialog button */
			"verNoteKeep" => static fn() => esc_html__('Keep for the next save','easy-form-builder'),
			/* translators: F15 phase 2: screen reader message */
			"verNoteKept" => static fn() => esc_html__('The note will be saved with the next version.','easy-form-builder'),
			/* translators: F15 phase 2: version note dialog button */
			"verNoteSave" => static fn() => esc_html__('Save now with this note','easy-form-builder'),
			/* translators: F15 phase 2: name of the group of view buttons above the canvas */
			"builderView" => static fn() => esc_html__('Builder view','easy-form-builder'),
			/* translators: F15 phase 2: button that shows each field as one line */
			"compactView" => static fn() => esc_html__('Compact view','easy-form-builder'),
			/* translators: F15 phase 2: screen reader message */
			"compactOn" => static fn() => esc_html__('Compact view on: one line per field.','easy-form-builder'),
			/* translators: F15 phase 2: screen reader message */
			"compactOff" => static fn() => esc_html__('Compact view off.','easy-form-builder'),
			/* translators: F15 phase 2: button that turns on selecting several fields by tapping them */
			"selectMode" => static fn() => esc_html__('Select fields','easy-form-builder'),
			/* translators: F15 phase 2: screen reader message */
			"selectModeOn" => static fn() => esc_html__('Select mode on: tap fields to select them.','easy-form-builder'),
			/* translators: F15 phase 2: screen reader message */
			"selectModeOff" => static fn() => esc_html__('Select mode off.','easy-form-builder'),
			/* translators: F15 phase 2: name of the toolbar shown when several fields are selected */
			"msBar" => static fn() => esc_html__('Actions for the selected fields','easy-form-builder'),
			/* translators: F15 phase 2: %s is a number */
			"msCount" => static fn() => esc_html__('%s fields selected','easy-form-builder'),
			/* translators: F15 phase 2: screen reader message */
			"msCleared" => static fn() => esc_html__('Selection cleared.','easy-form-builder'),
			/* translators: F15 phase 2: button */
			"msClear" => static fn() => esc_html__('Clear the selection','easy-form-builder'),
			/* translators: F15 phase 2: list of steps in the selection toolbar */
			"msMoveTo" => static fn() => esc_html__('Move to step','easy-form-builder'),
			/* translators: F15 phase 2: list of widths in the selection toolbar */
			"msWidthQ" => static fn() => esc_html__('Width','easy-form-builder'),
			/* translators: F15 phase 2: button that makes the selected fields required */
			"msReq" => static fn() => esc_html__('Required','easy-form-builder'),
			/* translators: F15 phase 2: button that makes the selected fields optional */
			"msOpt" => static fn() => esc_html__('Optional','easy-form-builder'),
			/* translators: F15 phase 2: dialog title */
			"msDelete" => static fn() => esc_html__('Delete fields','easy-form-builder'),
			/* translators: F15 phase 2: %s is a number */
			"msDeleteQ" => static fn() => esc_html__('Delete %s fields? You can undo it.','easy-form-builder'),
			/* translators: F15 phase 2: %s is a number */
			"msDeleted" => static fn() => esc_html__('%s fields deleted.','easy-form-builder'),
			/* translators: F15 phase 2: %s is a number */
			"msDuplicated" => static fn() => esc_html__('%s fields duplicated.','easy-form-builder'),
			/* translators: F15 phase 2: %1$s number of fields, %2$s step number */
			"msMoved" => static fn() => esc_html__('%1$s fields moved to step %2$s.','easy-form-builder'),
			/* translators: F15 phase 2: %s is a number */
			"msRequired" => static fn() => esc_html__('%s fields are now required.','easy-form-builder'),
			/* translators: F15 phase 2: %s is a number */
			"msOptional" => static fn() => esc_html__('%s fields are now optional.','easy-form-builder'),
			/* translators: F15 phase 2: %s is a number of fields such as headings */
			"msSkipped" => static fn() => esc_html__('%s had nothing to fill in and were left as they were.','easy-form-builder'),
			/* translators: P2 review builder: %s is a number of fields that a login or sign-up form cannot lose (they are not deleted) */
			"msKeptAuth" => static fn() => esc_html__('%s fields stay: a login or sign-up form needs them.','easy-form-builder'),
			/* translators: P2 review builder: %s is a percentage such as 50%; the width used on phones (Mobile view) */
			"msWidthMobile" => static fn() => esc_html__('Width on phones set to %s.','easy-form-builder'),
			/* translators: P2 review builder: read by screen readers on a field that is part of the selection */
			"msSelected" => static fn() => esc_html__('Selected','easy-form-builder'),
			/* translators: F15 phase 2: %s is a percentage such as 50% */
			"msWidth" => static fn() => esc_html__('Width set to %s.','easy-form-builder'),
			/* translators: F15 phase 2: undo history entry; %s is a number */
			"hBulkDel" => static fn() => esc_html__('Delete %s fields','easy-form-builder'),
			/* translators: F15 phase 2: undo history entry; %s is a number */
			"hBulkDup" => static fn() => esc_html__('Duplicate %s fields','easy-form-builder'),
			/* translators: F15 phase 2: undo history entry */
			"hBulkMove" => static fn() => esc_html__('Move %1$s fields to step %2$s','easy-form-builder'),
			/* translators: F15 phase 2: undo history entry */
			"hBulkReq" => static fn() => esc_html__('Make %s fields required','easy-form-builder'),
			/* translators: F15 phase 2: undo history entry */
			"hBulkOpt" => static fn() => esc_html__('Make %s fields optional','easy-form-builder'),
			/* translators: F15 phase 2: undo history entry; %2$s is a percentage */
			"hBulkWidth" => static fn() => esc_html__('Set the width of %1$s fields to %2$s','easy-form-builder'),
			/* translators: F15 phase 2: delete question, one Conditional Logic rule or calculation; %s is the number */
			"delRefsWarn1" => static fn() => esc_html(translate_nooped_plural(self::plural_defs_efb()['delRefsWarn'], 1, 'easy-form-builder')),
			/* translators: F15 phase 2: delete question, several Conditional Logic rules or calculations; %s is the number */
			"delRefsWarn" => static fn() => esc_html(translate_nooped_plural(self::plural_defs_efb()['delRefsWarn'], 100, 'easy-form-builder')),
			/* translators: F15 phase 2: button that keeps the selected fields for other forms (My Fields add-on) */
			"favSave" => static fn() => esc_html__('Save to My fields','easy-form-builder'),
			/* translators: F15 phase 2: tab of the field list with the saved favourite fields */
			"favTab" => static fn() => esc_html__('My fields','easy-form-builder'),
			/* translators: F15 phase 2: keyboard shortcuts dialog */
			"scMultiSel" => static fn() => esc_html__('Select several fields','easy-form-builder'),
			/* translators: F15 phase 2: keyboard shortcuts dialog */
			"scSelAll" => static fn() => esc_html__('Select every field of the step','easy-form-builder'),
			/* translators: the mouse click in a keyboard shortcut ("Shift + Click") */
			"scClick" => static fn() => esc_html__('Click','easy-form-builder'),
			/* translators: F15: versions dialog badge of the newest version */
			"revCurrent" => static fn() => esc_html__('Current','easy-form-builder'),
			/* translators: F15: versions dialog; %1$s and %2$s are numbers */
			"revCount" => static fn() => esc_html__('%1$s versions kept (up to %2$s earlier ones with this plan and setting).','easy-form-builder'),
			/* translators: F15: versions dialog link */
			"revBack" => static fn() => esc_html__('Back to the list','easy-form-builder'),
			/* translators: F15: versions dialog outline; %s is a number */
			"revStepN" => static fn() => esc_html__('Step %s','easy-form-builder'),
			/* translators: F15: versions dialog comparison heading */
			"revOnlyOld" => static fn() => esc_html__('Only in this version','easy-form-builder'),
			/* translators: F15: versions dialog comparison heading */
			"revOnlyNow" => static fn() => esc_html__('Only in the current form','easy-form-builder'),
			/* translators: F15: versions dialog comparison heading */
			"revDiffer" => static fn() => esc_html__('Changed','easy-form-builder'),
			/* translators: F15: versions dialog comparison; %s lists setting keys */
			"revSettingsChanged" => static fn() => esc_html__('Form settings changed: %s','easy-form-builder'),
			/* translators: F15: versions dialog comparison */
			"revSame" => static fn() => esc_html__('This version is the same as the current form.','easy-form-builder'),
			/* translators: F15: versions dialog */
			"revSaveFirst" => static fn() => esc_html__('Save the form first: versions are kept from the first save.','easy-form-builder'),
			/* translators: F15: versions dialog */
			"revOff" => static fn() => esc_html__('Versions are turned off (Settings › General).','easy-form-builder'),
			/* translators: F15: Settings, General */
			"revKeep" => static fn() => esc_html__('Number of earlier versions to keep per form','easy-form-builder'),
			/* translators: F15: Settings, General: help; %s is a number */
			"revKeepHelp" => static fn() => esc_html__('0 turns versions off. Your plan keeps up to %s.','easy-form-builder'),
			/* translators: F15: how a version was saved */
			"revSrcBuilder" => static fn() => esc_html__('Builder','easy-form-builder'),
			/* translators: F15: how a version was saved: by the AI assistant */
			"revSrcAutoPilot" => static fn() => esc_html__('AutoPilot','easy-form-builder'),
			/* translators: F15: how a version was saved */
			"revSrcRestore" => static fn() => esc_html__('Restored version','easy-form-builder'),
			/* translators: F15: how a version was saved */
			"revSrcCreated" => static fn() => esc_html__('Form created','easy-form-builder'),
			/* translators: F15: how a version was saved: the form as it was before the first save with versions */
			"revSrcInitial" => static fn() => esc_html__('Before versions were kept','easy-form-builder'),
			/* translators: F15: how a version was saved */
			"revSrcApi" => static fn() => esc_html__('API','easy-form-builder'),
			/* translators: F15: how a version was saved */
			"revSrcImport" => static fn() => esc_html__('Import','easy-form-builder'),
			/* translators: F15: how a version was saved */
			"revSrcDuplicate" => static fn() => esc_html__('Copy of a form','easy-form-builder'),
			/* translators: F14: %s = number */
			"entExported" => static fn() => esc_html__('%s entries exported.','easy-form-builder'),
			/* translators: F14: export column */
			"entPayStatus" => static fn() => esc_html__('Payment status','easy-form-builder'),
			/* translators: F14: export column */
			"entTid" => static fn() => esc_html__('Transaction ID','easy-form-builder'),
			/* translators: P2-PAY-A: export column, the discount code used on the payment */
			"entCoupon" => static fn() => esc_html__('Discount code','easy-form-builder'),
			/* translators: P2-PAY-A: export column, the amount taken off by the discount code */
			"entDiscount" => static fn() => esc_html__('Discount','easy-form-builder'),
			/* translators: P2-PAY-A: export column, the tax of the payment */
			"entTax" => static fn() => esc_html__('Tax','easy-form-builder'),
			/* translators: P2-PAY-A: export column, the fee added to the payment */
			"entFee" => static fn() => esc_html__('Fee','easy-form-builder'),
			/* translators: P2-PAY-B: export column and entry detail, the state of a subscription (Active, Canceled …) */
			"entSubStatus" => static fn() => esc_html__('Subscription status','easy-form-builder'),
			/* translators: P2-PAY-B: export column and entry detail, the date of a subscription's next payment */
			"entSubNext" => static fn() => esc_html__('Next payment','easy-form-builder'),
			/* translators: F14 entries tab */
			"entAll" => static fn() => esc_html__('All','easy-form-builder'),
			/* translators: F14 entries tab */
			"entUnread" => static fn() => esc_html__('Unread','easy-form-builder'),
			/* translators: F14 entries tab */
			"entStarred" => static fn() => esc_html__('Starred','easy-form-builder'),
			/* translators: F14 entries tab */
			"entPending" => static fn() => esc_html__('Payment pending','easy-form-builder'),
			/* translators: F14 entries tab: closed tickets */
			"entClosed" => static fn() => esc_html__('Closed','easy-form-builder'),
			/* translators: F14 entries tab */
			"entSpam" => static fn() => esc_html__('Spam','easy-form-builder'),
			/* translators: F14 entries tab */
			"entTrash" => static fn() => esc_html__('Trash','easy-form-builder'),
			/* translators: F14: accessible name of the tab list */
			"entStatusTabs" => static fn() => esc_html__('Entry status','easy-form-builder'),
			/* translators: F14: button */
			"entStar" => static fn() => esc_html__('Star','easy-form-builder'),
			/* translators: F14: button */
			"entUnstar" => static fn() => esc_html__('Remove star','easy-form-builder'),
			/* translators: F14: action */
			"entMarkUnread" => static fn() => esc_html__('Mark as unread','easy-form-builder'),
			/* translators: F14: action */
			"entMarkSpam" => static fn() => esc_html__('Mark as spam','easy-form-builder'),
			/* translators: F14: action */
			"entNotSpam" => static fn() => esc_html__('Not spam','easy-form-builder'),
			/* translators: QA r6 G3-6: entries: an answer kept as spam only because it was sent very fast (maybe a person) */
			"entPossSpam" => static fn() => emsfb_vrf_phrase_efb('entPossSpam', esc_html__('Possible spam','easy-form-builder')),
			/* translators: QA r6 G3-6: dashboard notice button: open the answers held as possible spam */
			"spamReview" => static fn() => esc_html__('Review','easy-form-builder'),
			/* translators: F14: action */
			"entMoveTrash" => static fn() => esc_html__('Move to trash','easy-form-builder'),
			/* translators: F14: action in the trash */
			"entRestore" => static fn() => esc_html__('Restore','easy-form-builder'),
			/* translators: F14: action in the trash */
			"entDeleteForever" => static fn() => esc_html__('Delete permanently','easy-form-builder'),
			/* translators: F14: question before deleting entries for good */
			"entDeleteConfirm" => static fn() => esc_html__('Delete permanently? This cannot be undone.','easy-form-builder'),
			/* translators: F14: action */
			"entEmptyTrash" => static fn() => esc_html__('Empty trash','easy-form-builder'),
			/* translators: F14: button in the message after moving to the trash */
			"entUndo" => static fn() => esc_html__('Undo','easy-form-builder'),
			/* translators: F14: %s = number of entries */
			"entMovedTrash" => static fn() => esc_html__('%s entries moved to trash.','easy-form-builder'),
			/* translators: F14: %s = number of entries */
			"entRestored" => static fn() => esc_html__('%s entries restored.','easy-form-builder'),
			/* translators: F14: %s = number of entries */
			"entDeleted" => static fn() => esc_html__('%s entries deleted permanently.','easy-form-builder'),
			/* translators: F14: %s = number of entries */
			"entMarkedSpam" => static fn() => esc_html__('%s entries marked as spam.','easy-form-builder'),
			/* translators: F14: %s = number of entries */
			"entMarkedNotSpam" => static fn() => esc_html__('%s entries moved back from spam.','easy-form-builder'),
			/* translators: F14: %s = number of entries */
			"entMarkedRead" => static fn() => esc_html__('%s entries marked as read.','easy-form-builder'),
			/* translators: F14: %s = number of entries */
			"entMarkedUnread" => static fn() => esc_html__('%s entries marked as unread.','easy-form-builder'),
			/* translators: F14: %s = number of entries */
			"entStarredN" => static fn() => esc_html__('%s entries starred.','easy-form-builder'),
			/* translators: F14: %s = number of entries */
			"entUnstarredN" => static fn() => esc_html__('%s stars removed.','easy-form-builder'),
			/* translators: F14: announcement */
			"entStarredOne" => static fn() => esc_html__('Starred','easy-form-builder'),
			/* translators: F14: announcement */
			"entUnstarredOne" => static fn() => esc_html__('Star removed','easy-form-builder'),
			/* translators: F14: %s = number of days */
			"entTrashAuto" => static fn() => esc_html__('Entries in the trash are deleted after %s days.','easy-form-builder'),
			/* translators: F14: empty trash tab */
			"entTrashEmpty" => static fn() => esc_html__('The trash is empty.','easy-form-builder'),
			/* translators: F14: empty list with filters */
			"entNoMatch" => static fn() => esc_html__('No entries match these filters.','easy-form-builder'),
			/* translators: F14: %s = number of results */
			"entSelectAllN" => static fn() => esc_html__('Select all %s results','easy-form-builder'),
			/* translators: F14: %s = number of results */
			"entAllSelectedN" => static fn() => esc_html__('All %s results are selected.','easy-form-builder'),
			/* translators: F14: %s = number of entries */
			"entPageSelected" => static fn() => esc_html__('All %s entries on this page are selected.','easy-form-builder'),
			/* translators: F14: %s = number of selected entries */
			"entNSelected" => static fn() => esc_html__('%s selected','easy-form-builder'),
			/* translators: F14: button */
			"entUnselect" => static fn() => esc_html__('Clear selection','easy-form-builder'),
			/* translators: F14: accessible name of the selection bar */
			"entSelection" => static fn() => esc_html__('Selected entries','easy-form-builder'),
			/* translators: F14: accessible name of the header check box */
			"entSelectPage" => static fn() => esc_html__('Select every entry on this page','easy-form-builder'),
			/* translators: F14: %1$s = first, %2$s = last, %3$s = total */
			"entShowingXY" => static fn() => emsfb_vrf_phrase_efb('entShowingXY', esc_html__('Showing %1$s–%2$s of %3$s','easy-form-builder')),
			/* translators: F14: an estimated total; %s = number */
			"entMoreThan" => static fn() => esc_html__('More than %s','easy-form-builder'),
			/* translators: F14: announcement; %s = 1 */
			"entOneResult" => static fn() => esc_html__('%s result','easy-form-builder'),
			/* translators: F14: announcement; %s = number */
			"entNResults" => static fn() => esc_html__('%s results','easy-form-builder'),
			/* translators: F14: label of the page size */
			"entPerPage" => static fn() => esc_html__('Per page','easy-form-builder'),
			/* translators: F14: accessible name of the page links */
			"entPages" => static fn() => esc_html__('Pages','easy-form-builder'),
			/* translators: F14: menu button of a row */
			"entMore" => static fn() => esc_html__('More actions','easy-form-builder'),
			/* translators: F14: button that chooses the table columns */
			"entColumns" => static fn() => esc_html__('Columns','easy-form-builder'),
			/* translators: F14: column order */
			"entMoveUp" => static fn() => esc_html__('Move up','easy-form-builder'),
			/* translators: F14: column order */
			"entMoveDown" => static fn() => esc_html__('Move down','easy-form-builder'),
			/* translators: F14: column */
			"entEditedCol" => static fn() => esc_html__('Last edit','easy-form-builder'),
			/* translators: F14: column */
			"entStatusCol" => static fn() => esc_html__('Status','easy-form-builder'),
			/* translators: F14: badge of an edited entry */
			"entEditedShort" => static fn() => esc_html__('Edited','easy-form-builder'),
			/* translators: F14: button */
			"entFilters" => static fn() => esc_html__('Filters','easy-form-builder'),
			/* translators: F14: search placeholder */
			"entSearchPh" => static fn() => esc_html__('Search answers, codes and notes','easy-form-builder'),
			/* translators: F14: button */
			"entAddCond" => static fn() => esc_html__('Add condition','easy-form-builder'),
			/* translators: F14: accessible name */
			"entCondition" => static fn() => esc_html__('Condition','easy-form-builder'),
			/* translators: F14: button */
			"entClearFilters" => static fn() => esc_html__('Clear filters','easy-form-builder'),
			/* translators: F14: date range start */
			"entFrom" => static fn() => esc_html__('From','easy-form-builder'),
			/* translators: F14: date range end */
			"entTo" => static fn() => esc_html__('To','easy-form-builder'),
			/* translators: F14: date shortcut */
			"entToday" => static fn() => esc_html__('Today','easy-form-builder'),
			/* translators: F14: date shortcut */
			"entLast7" => static fn() => esc_html__('Last 7 days','easy-form-builder'),
			/* translators: F14: date shortcut */
			"entLast30" => static fn() => esc_html__('Last 30 days','easy-form-builder'),
			/* translators: F14: date shortcut */
			"entThisMonth" => static fn() => esc_html__('This month','easy-form-builder'),
			/* translators: F14: condition operator */
			"entOpEq" => static fn() => esc_html__('is','easy-form-builder'),
			/* translators: F14: condition operator */
			"entOpHas" => static fn() => esc_html__('contains','easy-form-builder'),
			/* translators: F14: condition operator */
			"entOpEmpty" => static fn() => esc_html__('is empty','easy-form-builder'),
			/* translators: F14: condition operator */
			"entOpFilled" => static fn() => esc_html__('is not empty','easy-form-builder'),
			/* translators: F14: dialog button */
			"entCancel" => static fn() => esc_html__('Cancel','easy-form-builder'),
			/* translators: F14: tab and column */
			"entNotes" => static fn() => esc_html__('Notes','easy-form-builder'),
			/* translators: F14: button */
			"entNoteAdd" => static fn() => esc_html__('Add note','easy-form-builder'),
			/* translators: F14: note area help */
			"entNotePrivate" => static fn() => esc_html__('Only administrators can see notes.','easy-form-builder'),
			/* translators: F14: %s = the most characters */
			"entNoteTooLong" => static fn() => esc_html__('A note can have at most %s characters.','easy-form-builder'),
			/* translators: F14: error */
			"entNoteHtml" => static fn() => esc_html__('HTML is not allowed in notes.','easy-form-builder'),
			/* translators: F14: announcement */
			"entNoteDeleted" => static fn() => esc_html__('Note deleted.','easy-form-builder'),
			/* translators: F14: announcement */
			"entNoteSaved" => static fn() => esc_html__('Note added.','easy-form-builder'),
			/* translators: F14: empty notes */
			"entNoNotes" => static fn() => esc_html__('No notes yet.','easy-form-builder'),
			/* translators: F14: tab */
			"entHistory" => static fn() => esc_html__('History','easy-form-builder'),
			/* translators: F14: empty history */
			"entNoHistory" => static fn() => esc_html__('No changes yet.','easy-form-builder'),
			/* translators: F14 history: %1$s = person, %2$s = field, %3$s = old value, %4$s = new value */
			"entHistEdit" => static fn() => esc_html__('%1$s changed “%2$s” from “%3$s” to “%4$s”','easy-form-builder'),
			/* translators: F14 history: %1$s = person, %2$s = old status, %3$s = new status */
			"entHistStatus" => static fn() => esc_html__('%1$s moved the entry from %2$s to %3$s','easy-form-builder'),
			/* translators: F14 history: %1$s = person */
			"entHistStar" => static fn() => esc_html__('%1$s starred the entry','easy-form-builder'),
			/* translators: F14 history: %1$s = person */
			"entHistUnstar" => static fn() => esc_html__('%1$s removed the star','easy-form-builder'),
			/* translators: F14 history: %1$s = person */
			"entHistRead" => static fn() => esc_html__('%1$s marked the entry as read','easy-form-builder'),
			/* translators: F14 history: %1$s = person */
			"entHistUnread" => static fn() => esc_html__('%1$s marked the entry as unread','easy-form-builder'),
			/* translators: F14 history: %1$s = person, %2$s = number */
			"entHistResend" => static fn() => esc_html__('%1$s resent the notification to %2$s recipients','easy-form-builder'),
			/* translators: F14 history: %1$s = person */
			"entHistNoteDel" => static fn() => esc_html__('%1$s deleted a note','easy-form-builder'),
			/* translators: F14 history: %1$s = person, %2$s = number */
			"entHistExport" => static fn() => esc_html__('%1$s exported %2$s entries','easy-form-builder'),
			/* translators: F14 history: %1$s = person, %2$s = application */
			"entHistApi" => static fn() => esc_html__('%1$s read the entries through %2$s','easy-form-builder'),
			/* translators: F14: status name */
			"entStActive" => static fn() => esc_html__('Active','easy-form-builder'),
			/* translators: F14: button */
			"entEdit" => static fn() => esc_html__('Edit entry','easy-form-builder'),
			/* translators: F14: %s = date and time */
			"entEdited" => static fn() => esc_html__('Edited %s','easy-form-builder'),
			/* translators: F14: edit form */
			"entReason" => static fn() => esc_html__('Reason (optional)','easy-form-builder'),
			/* translators: F14: edit conflict */
			"entConflict" => static fn() => esc_html__('This entry was changed in the meantime. Refresh and try again.','easy-form-builder'),
			/* translators: QA r8 B1, a note after "Not spam". %1$s: confirmation code, %2$s: what is full or taken now (a list) */
			"entRelFull" => static fn() => esc_html__('%1$s is back in your entries, but these are full or taken now: %2$s. Nothing was booked twice and no notification was sent; you can contact the sender.','easy-form-builder'),
			/* translators: QA r8 B1, in the note after "Not spam". %s: a field name */
			"entRelUsed" => static fn() => esc_html__('%s (already used by another entry)','easy-form-builder'),
			/* translators: QA r8 B1, entry history after "Not spam" */
			"entHistPlaces" => static fn() => esc_html__('The answer took its places (entry limit, capacities, unique values).','easy-form-builder'),
			/* translators: QA r8 B1, entry history after "Not spam". %s: what is full or taken (a list) */
			"entHistPlacesFull" => static fn() => esc_html__('Not booked, full or taken now: %s. Nothing was sent.','easy-form-builder'),
			/* translators: QA r12 S4, entry history. %s: E-mail or Webhook */
			"entHistNqQueued" => static fn() => esc_html__('A notification (%s) could not be sent. It will be tried again automatically.','easy-form-builder'),
			/* translators: QA r12 S4, entry history. %s: E-mail or Webhook */
			"entHistNqSent" => static fn() => esc_html__('A notification (%s) that had failed was sent on a later try.','easy-form-builder'),
			/* translators: QA r12 S4, entry history. %s: E-mail or Webhook */
			"entHistNqFailed" => static fn() => esc_html__('A notification (%s) could not be sent, even after several tries. The administrators were told.','easy-form-builder'),
			/* translators: QA r12 S4, a kind of notification */
			"nqEmail" => static fn() => esc_html__('E-mail','easy-form-builder'),
			/* translators: QA r12 S4, a kind of notification */
			"nqWebhook" => static fn() => esc_html__('Webhook','easy-form-builder'),
			/* translators: QA r12 S4, button of the notice about notifications that could not be delivered */
			"nqRetry" => static fn() => esc_html__('Try again now','easy-form-builder'),
			/* translators: QA r12 S4, button of the notice about notifications that could not be delivered (hides it) */
			"nqDismiss" => static fn() => esc_html__('I have dealt with it','easy-form-builder'),
			/* translators: QA r12 S4, after "Try again now" */
			"nqRetrying" => static fn() => esc_html__('Trying again now. This notice goes away when they are delivered.','easy-form-builder'),
			/* translators: QA r12 S4, after "I have dealt with it" */
			"nqDismissed" => static fn() => esc_html__('Done. The entries stay as they are.','easy-form-builder'),
			/* translators: QA r13 N4, when "Try again now" or "I have dealt with it" could not reach the site (network error or refused) */
			"nqAjaxFail" => static fn() => esc_html__('That did not work. Check your connection and try again.','easy-form-builder'),
			/* translators: QA r12 S1, entry history: Akismet gave no answer in time when the entry was sent */
			"entHistUnchecked" => static fn() => esc_html__('Akismet could not check this answer in time. It was saved and its notifications were sent as usual.','easy-form-builder'),
			/* translators: QA r8 B1, in the note after "Not spam" */
			"entRelLimit" => static fn() => esc_html__("the form's entry limit",'easy-form-builder'),
			/* translators: F14: an option that no longer exists; %s = the stored answer */
			"entOldValue" => static fn() => esc_html__('(old value) %s','easy-form-builder'),
			/* translators: F14: fill a field that has no answer */
			"entAddValue" => static fn() => esc_html__('Add value','easy-form-builder'),
			/* translators: F14: edit form */
			"entReadOnly" => static fn() => esc_html__('This answer cannot be edited.','easy-form-builder'),
			/* translators: F14: edit form note */
			"entLogicNote" => static fn() => esc_html__('Field visibility rules are not applied when an administrator edits an entry.','easy-form-builder'),
			/* translators: F14: edit form note on a paid entry */
			"entPaidLocked" => static fn() => esc_html__('The payment of this entry cannot change: price fields stay as paid.','easy-form-builder'),
			/* translators: F14: edit saved */
			"entSaved" => static fn() => esc_html__('Changes saved.','easy-form-builder'),
			/* translators: F14: edit */
			"entNoChange" => static fn() => esc_html__('Nothing was changed.','easy-form-builder'),
			/* translators: F14: edit, file field */
			"entRemoveFile" => static fn() => esc_html__('Remove file','easy-form-builder'),
			/* translators: F14: edit, file field */
			"entReplaceFile" => static fn() => esc_html__('Replace file','easy-form-builder'),
			/* translators: F14: button */
			"entResend" => static fn() => esc_html__('Resend notification','easy-form-builder'),
			/* translators: F14: resend option */
			"entResendOrig" => static fn() => esc_html__('As originally sent','easy-form-builder'),
			/* translators: F14: resend option */
			"entResendAdmin" => static fn() => esc_html__('Administrator only','easy-form-builder'),
			/* translators: F14: resend option */
			"entResendVisitor" => static fn() => esc_html__('Visitor only','easy-form-builder'),
			/* translators: F14: resend option */
			"entResendCustom" => static fn() => esc_html__('Another address','easy-form-builder'),
			/* translators: F14: resend preview label */
			"entResendTo" => static fn() => esc_html__('Recipients','easy-form-builder'),
			/* translators: F14: resend input */
			"entResendEmails" => static fn() => esc_html__('E-mail addresses (separate with commas)','easy-form-builder'),
			/* translators: F14: resend */
			"entResendNone" => static fn() => esc_html__('There is no recipient for this choice.','easy-form-builder'),
			/* translators: F14: resend limit */
			"entResendLimit" => static fn() => esc_html__('This notification was resent too many times. Try again later.','easy-form-builder'),
			/* translators: F14: %s = number */
			"entResent" => static fn() => esc_html__('Notification sent to %s recipients.','easy-form-builder'),
			/* translators: F14: %s = the address typed */
			"entResendBad" => static fn() => esc_html__('%s is not a valid e-mail address.','easy-form-builder'),
			/* translators: F14: resend error */
			"entResendFailed" => static fn() => esc_html__('The notification could not be sent.','easy-form-builder'),
			/* translators: F14: resend, %s = number */
			"entResendMax" => static fn() => esc_html__('At most %s entries at once.','easy-form-builder'),
			/* translators: F14: resend, %s = number */
			"entResendMany" => static fn() => esc_html__('At most %s addresses.','easy-form-builder'),
			/* translators: F14: resend error */
			"entMailOff" => static fn() => esc_html__('E-mail notifications are turned off in the settings.','easy-form-builder'),
			/* translators: F14: resend preview */
			"entResendRules" => static fn() => esc_html__('The form\'s notification rules decide the administrator\'s copy.','easy-form-builder'),
			/* translators: F14: resend preview, %s = number */
			"entResendBulk" => static fn() => esc_html__('Each of the %s selected entries is sent to its own recipients.','easy-form-builder'),
			/* translators: F14: button */
			"entPrint" => static fn() => esc_html__('Print','easy-form-builder'),
			/* translators: F14: print option */
			"entPrintNotes" => static fn() => esc_html__('Include notes','easy-form-builder'),
			/* translators: F14: %s = number */
			"entPrintMax" => static fn() => esc_html__('At most %s entries can be printed at once.','easy-form-builder'),
			/* translators: F14: button */
			"entExport" => static fn() => esc_html__('Export','easy-form-builder'),
			/* translators: F14: export */
			"entExportFmt" => static fn() => esc_html__('File format','easy-form-builder'),
			/* translators: F14: export */
			"entExportCols" => static fn() => esc_html__('Columns to export','easy-form-builder'),
			/* translators: F14: export */
			"entExportRows" => static fn() => esc_html__('Entries','easy-form-builder'),
			/* translators: F14: export scope; %s = number */
			"entExportFiltered" => static fn() => esc_html__('Entries matching the current filters (%s)','easy-form-builder'),
			/* translators: F14: export scope; %s = number */
			"entExportSelected" => static fn() => esc_html__('Selected entries (%s)','easy-form-builder'),
			/* translators: F14: export option */
			"entExportMulti" => static fn() => esc_html__('Several choices','easy-form-builder'),
			/* translators: F14: export option */
			"entExportJoin" => static fn() => esc_html__('In one cell','easy-form-builder'),
			/* translators: F14: export option */
			"entExportSplit" => static fn() => esc_html__('One column per choice','easy-form-builder'),
			/* translators: F14: export limit */
			"entExportTooMany" => static fn() => esc_html__('Too many entries. Choose a shorter date range.','easy-form-builder'),
			/* translators: F14: export column of a removed field; %s = its label */
			"entDeletedField" => static fn() => esc_html__('%s (deleted)','easy-form-builder'),
			/* translators: F14: export column group */
			"entExportMeta" => static fn() => esc_html__('Entry details','easy-form-builder'),
			/* translators: F14: export */
			"entSelectAllCols" => static fn() => esc_html__('Select all','easy-form-builder'),
			/* translators: F14: export */
			"entXlsxPlan" => static fn() => esc_html__('XLSX export is included in Free Plus and Pro.','easy-form-builder'),
			/* translators: F14: tab */
			"entStats" => static fn() => esc_html__('Statistics','easy-form-builder'),
			/* translators: F14: statistics */
			"entViews" => static fn() => esc_html__('Views','easy-form-builder'),
			/* translators: F14: statistics */
			"entSubmits" => static fn() => esc_html__('Submissions','easy-form-builder'),
			/* translators: F14: statistics */
			"entConv" => static fn() => esc_html__('Conversion rate','easy-form-builder'),
			/* translators: F14: statistics */
			"entNoStatsYet" => static fn() => esc_html__('No data yet','easy-form-builder'),
			/* translators: F14: dashboard widget */
			"entTopForms" => static fn() => esc_html__('Top forms','easy-form-builder'),
			/* translators: F14: statistics period; %s = number */
			"entDays" => static fn() => esc_html__('Last %s days','easy-form-builder'),
			/* translators: F14: statistics help */
			"entStatsHelp" => static fn() => esc_html__('Views count each new visit session of the form page.','easy-form-builder'),
			/* translators: F14: error before the DB update ran */
			"entDbUpgrade" => static fn() => esc_html__('A database update is required. Please reload the page.','easy-form-builder'),
			/* translators: F14 settings */
			"entAiAccess" => static fn() => esc_html__('AI assistants: access to entries','easy-form-builder'),
			/* translators: F14 settings option */
			"entAiOff" => static fn() => esc_html__('No access','easy-form-builder'),
			/* translators: F14 settings option */
			"entAiStats" => static fn() => esc_html__('Counts only','easy-form-builder'),
			/* translators: F14 settings option */
			"entAiRows" => static fn() => esc_html__('Entries (personal answers hidden)','easy-form-builder'),
			/* translators: F14 settings */
			"entTrashDays" => static fn() => esc_html__('Empty the trash after (days, 0 = never)','easy-form-builder'),
			/* translators: F14 settings section title */
			"entSettingsTitle" => static fn() => esc_html__('Entries','easy-form-builder'),
			/* F04 phrases end */
			/* B7 (4.3.2 backlog: lifecycle, Settings, builder) phrases */
			/* translators: LIFE-01: Settings › Privacy, title of the part about deleting the plugin from the Plugins screen */
			"prvUninstallTitle" => static fn() => esc_html__('When the plugin is deleted','easy-form-builder'),
			/* translators: LIFE-01: Settings › Privacy checkbox, off by default */
			"prvDeleteOnUninstall" => static fn() => esc_html__('Delete all data when the plugin is deleted','easy-form-builder'),
			/* translators: LIFE-01: help under the checkbox "Delete all data when the plugin is deleted" */
			"prvUninstallHelp" => static fn() => esc_html__('Off: deleting Easy Form Builder from the Plugins screen keeps your forms, entries, files and settings for a later install. Deactivating never deletes anything.','easy-form-builder'),
			/* translators: LIFE-01: warning shown while "Delete all data when the plugin is deleted" is ticked */
			"prvUninstallWarn" => static fn() => esc_html__('On: when you delete the plugin, every form, entry, uploaded file, payment record and setting of this site is removed for good. Export what you want to keep first.','easy-form-builder'),
			/* translators: FR-01: first-run plan chooser, Free plan */
			"planFreeAddons" => static fn() => esc_html__('Free add-ons: offline forms, addresses and postal codes','easy-form-builder'),
			/* translators: FR-01: first-run plan chooser, Free plan, not included */
			"planFreePlusAddonsLocked" => static fn() => esc_html__('Payments and the other Free Plus add-ons','easy-form-builder'),
			/* translators: FR-01: first-run plan chooser, the Free Plus plan in one sentence */
			"planFreePlusDesc" => static fn() => esc_html__('Advanced fields and features at no cost, with a small credit link on your forms.','easy-form-builder'),
			/* translators: FR-01: first-run plan chooser, Free Plus plan */
			"planPaymentsFreeAddons" => static fn() => esc_html__('Payments: Stripe, PayPal and other gateways (free add-ons)','easy-form-builder'),
			/* translators: FR-01: first-run plan chooser, Free Plus plan */
			"planFreePlusAddons" => static fn() => esc_html__('Conditional logic, calculations and CAPTCHA add-ons','easy-form-builder'),
			/* translators: FR-01: first-run plan chooser, Free Plus plan, not included */
			"planProAddonsLocked" => static fn() => esc_html__('Pro add-ons: SMS, Telegram, Google Sheets, booking and more','easy-form-builder'),
			/* translators: FR-01: first-run plan chooser, Free Plus plan: the credit link on the forms */
			"planPoweredLink" => static fn() => esc_html__('Shows a small “Powered by Easy Form Builder” link','easy-form-builder'),
			/* translators: FR-01: first-run plan chooser, Pro plan */
			"planProAllAddons" => static fn() => esc_html__('Every add-on: SMS, Telegram, Google Sheets, booking and more','easy-form-builder'),
			/* translators: FR-01: first-run plan chooser, Pro plan; Human Shield is the security add-on's name */
			"planProSecurity" => static fn() => esc_html__('Human Shield security and spam protection','easy-form-builder'),
			/* translators: FR-01: read by screen readers before a feature the plan does not include */
			"planNotIncluded" => static fn() => esc_html__('Not included:','easy-form-builder'),
			/* translators: PUB-03: the name of the Calculation field's tile in the builder's field list (an add-on's field) */
			"calcField" => static fn() => esc_html__('Calculation','easy-form-builder'),
			/* B7 phrases end */

		];
		// FX-ADMIN (4.4.0): the phrases of the QA-1 fixes; the Localization tab overrides them like the others.
		foreach (array(
			/* translators: %1$s, %2$s: the smallest and the largest number a setting takes */
			'numRangeInt' => __('Enter a whole number from %1$s to %2$s.', 'easy-form-builder'),
			/* translators: %1$s, %2$s: the smallest and the largest number (a decimal point allowed) */
			'numRangeDec' => __('Enter a number from %1$s to %2$s.', 'easy-form-builder'),
			/* translators: Settings › Verification, a limit (a number per hour) */
			'vrfLimIpHourSms' => __('SMS codes from one visitor address per hour', 'easy-form-builder'),
			'vrfLimIpDaySms' => __('SMS codes from one visitor address per day', 'easy-form-builder'),
			'vrfLimIpHourEmail' => __('E-mail codes from one visitor address per hour', 'easy-form-builder'),
			'vrfLimIpDayEmail' => __('E-mail codes from one visitor address per day', 'easy-form-builder'),
			/* translators: Settings › Verification, a limit: different numbers or e-mail addresses one visit (one page view) may get a code for, counted per day */
			'vrfLimSidDest' => __('Different numbers or addresses in one visit, per day', 'easy-form-builder'),
			/* translators: Settings › Verification, a limit: codes one visit (one page view) may get in all, counted per day */
			'vrfLimSidSends' => __('Codes sent in one visit, per day', 'easy-form-builder'),
			'vrfLimFormHourSms' => __('SMS codes from one form per hour', 'easy-form-builder'),
			'vrfLimPrefixHourSms' => __('SMS codes to numbers with the same prefix per hour', 'easy-form-builder'),
			'vrfLimFailDestDay' => __('Wrong codes for one number or address per day', 'easy-form-builder'),
			'vrfLimFailIpHour' => __('Wrong codes from one visitor address per hour', 'easy-form-builder'),
			'vrfLimSmsDestHour' => __('SMS codes to one number per hour', 'easy-form-builder'),
			'vrfLimSmsDestDay' => __('SMS codes to one number per day', 'easy-form-builder'),
			'vrfLimEmailDestHour' => __('E-mail codes to one address per hour', 'easy-form-builder'),
			'vrfLimEmailDestDay' => __('E-mail codes to one address per day', 'easy-form-builder'),
			/* translators: Versions › Compare: %s: a number of settings that changed without a name of their own */
			'revOtherKeys' => __('%s other settings', 'easy-form-builder'),
			/* translators: the name a field of the builder's canvas has for screen readers; %s: its label */
			'editFieldN' => __('Edit field: %s', 'easy-form-builder'),
			/* translators: a link after the builder's field search that moves the keyboard into the form */
			'skipToCanvas' => __('Skip to the form', 'easy-form-builder'),
			/* translators: QA1-025: a template's title (one phrase each, so every language can order its words) */
			'tplCurvedContact' => __('Contact us template, rounded', 'easy-form-builder'),
			'tplStepsContact' => __('Contact us template in several steps', 'easy-form-builder'),
			'tplPrivateContact' => __('Contact us template for signed-in users', 'easy-form-builder'),
			'tplOrderPay' => __('Purchase order with payment', 'easy-form-builder'),
			/* translators: QA1-027: after a delete (one phrase per thing, so every language can inflect it) */
			'delField' => __('The field was deleted.', 'easy-form-builder'),
			'delStep' => __('The step was deleted.', 'easy-form-builder'),
			'delForm' => __('The form was deleted.', 'easy-form-builder'),
			'delMsg' => __('The entry was deleted.', 'easy-form-builder'),
			'delAddon' => __('The add-on was deleted.', 'easy-form-builder'),
			'delDone' => __('Deleted.', 'easy-form-builder'),
			/* translators: QA1-029: the three labels drawn over the Panel's illustration */
			'heroForms' => __('Create unlimited forms', 'easy-form-builder'),
			'heroMobile' => __('Mobile-friendly responsive forms', 'easy-form-builder'),
			'heroRtl' => __('Right-to-left languages', 'easy-form-builder'),
			/* translators: the poll results when the plugin's chart library (Chart.js) is missing */
			'chartMissing' => __('The charts cannot be drawn here: the chart library of the plugin is missing. Reinstall the plugin.', 'easy-form-builder'),
			/* translators: the name of the first-run guide's group of buttons */
			'onboardingActions' => __('Setup actions', 'easy-form-builder'),
			/* translators: Settings › Payments: moves every moved form back to its older payment field */
			'pmvUndoAll' => __('Move every form back', 'easy-form-builder'),
			'pmvConfirmAll' => __('Move every moved form back to its older payment field? Visitors then pay through the older fields again.', 'easy-form-builder'),
			/* translators: %s: how many forms stayed on the new payment field */
			'pmvAllLeft' => __('Forms not moved back: %s.', 'easy-form-builder'),
			'pmvErrChanged' => __('The payment field was changed after the move, so this form cannot be moved back.', 'easy-form-builder'),
			'pmvErrNoBackup' => __('There is no copy of this form from before the move.', 'easy-form-builder'),
			'pmvErrNoForm' => __('This form no longer exists.', 'easy-form-builder'),
			/* translators: the builder's Save found the form saved elsewhere since it was opened */
			'staleTitle' => __('This form was changed elsewhere', 'easy-form-builder'),
			'staleChoice' => __('Overwrite saves your version here and removes that change. Reload shows the saved form; your changes here are lost.', 'easy-form-builder'),
			/* translators: the same question when the builder keeps the owner's version in the browser, whatever is chosen */
			'staleKept' => emsfb_phrase_or_existing_efb(__('Overwrite saves your version here in place of that one. Reload shows the saved form; your version stays in this browser and is offered to you there.', 'easy-form-builder'), 'Overwrite saves your version here in place of that one. Reload shows the saved form; your version stays in this browser and is offered to you there.', array(array(__('Overwrite saves your version here and removes that change. Reload shows the saved form; your changes here are lost.', 'easy-form-builder'), 'Overwrite saves your version here and removes that change. Reload shows the saved form; your changes here are lost.')), '%s'),
			/* translators: a button: save this version over the one saved elsewhere */
			'staleOverwrite' => __('Overwrite', 'easy-form-builder'),
			/* translators: a button: load the saved form again (verb) */
			'staleReload' => __('Reload', 'easy-form-builder'),
		) as $k => $v) $lang[$k] = $state && isset($ac->text->$k) ? $ac->text->$k : esc_html($v);
		self::$req_lang[$efb_lk] = $lang;
		}
		if (is_array($inp)) $lang = array_intersect_key($lang, array_flip(in_array('tvUniqueEm_', $inp, true) ? array_merge($inp, array('tvUnique_')) : $inp));
		foreach ($lang as $k => $v) if ($v instanceof \Closure) $lang[$k] = $state && isset($ac->text->$k) ? $ac->text->$k : $v();
		// F03 phase 2: until a language has the e-mail sentence, its general "already used" sentence (not English in a Persian form).
		if (isset($lang['tvUniqueEm_']) && !($state && isset($ac->text->tvUniqueEm_)) && $lang['tvUniqueEm_'] === 'This email address has already been used.' && strpos((string) determine_locale(), 'en') !== 0) $lang['tvUniqueEm_'] = $lang['tvUnique_'];

		$rtrn =[];
		$st="null";

		if(gettype($inp) =="array"){
			$rtrn=array_intersect_key($lang, array_flip($inp));
			// SPLIT §16: keys a SPLIT add-on took into its own text domain (efb-calc, efb-typed-signature, …) come from
			// its phrase file while it is installed; a subset asks for them only when core no longer has them.
			if (count($rtrn) < count($inp)) {
				static $efb_split_phrases = null;
				if ($efb_split_phrases === null) {
					if (!class_exists('EfbAddonPhrases') && defined('EMSFB_PLUGIN_DIRECTORY') && is_readable(EMSFB_PLUGIN_DIRECTORY . 'includes/phrases.php')) require_once EMSFB_PLUGIN_DIRECTORY . 'includes/phrases.php';
					$efb_split_phrases = class_exists('EfbAddonPhrases') ? emsfb_decode_typographic_entities_efb((array) EfbAddonPhrases::get_addon_base_phrases_efb($ac, $state)) : array();
				}
				$rtrn += array_intersect_key($efb_split_phrases, array_flip($inp));
			}
		}else{
			if($inp==1){
				$lan_2 =$this->efb_sentence_forms();
				$rtrn= array_merge( $lang, $lan_2);
			}else{

				$rtrn=$lang;
			}

			// Dashboard phrases that migrated add-ons ship in their own text domain.
			// Full arrays only: a front-end subset never loads add-on files.
			if (!class_exists('EfbAddonPhrases')) {
				require_once EMSFB_PLUGIN_DIRECTORY . 'includes/phrases.php';
			}
			$addon_base_phrases = EfbAddonPhrases::get_addon_base_phrases_efb($ac, $state);
			if (!empty($addon_base_phrases)) {
				$rtrn = array_merge($rtrn, $addon_base_phrases);
			}
		}

		if ($page_request !== 'default') {

			if (!class_exists('EfbAddonPhrases')) {
				require_once EMSFB_PLUGIN_DIRECTORY . 'includes/phrases.php';
			}

			$addon_phrases = efb_get_addon_phrases($page_request, $ac, $state);
			if (!empty($addon_phrases)) {
				$rtrn = array_merge($rtrn, $addon_phrases);
			}
		}

		// The phrases spell punctuation as an entity (&hellip;, &mdash;) the way
		// WordPress core writes translatable strings. That renders on its own in
		// markup, but this array is also handed to wp_localize_script() under the
		// nested 'text' key, and core only decodes the top level - so anything
		// JavaScript assigns to textContent or to a placeholder property would
		// show the raw entity. Resolving it once here covers every consumer,
		// including the add-ons that localize their own copy of efb_var.
		$rtrn = emsfb_decode_typographic_entities_efb($rtrn);

		// A visitor's phrase that the language pack does not have yet: an older one that says the same, instead of English.
		foreach (array(
			array('cal_format_hint', 'Format: %s', __('e.g.', 'easy-form-builder'), 'e.g.', '%s %%s'), array('addRow', 'Add another', __('Add', 'easy-form-builder'), 'Add', '%s'),
			array('pdfOpen', 'Open the PDF', __('View', 'easy-form-builder'), 'View', '%s PDF'), array('rnkConfirm', 'Keep this order', __('Apply', 'easy-form-builder'), 'Apply', '%s'),
			array('accUnlock', 'Open the form', __('Next', 'easy-form-builder'), 'Next', '%s'), array('accContinue', 'Continue', __('Next', 'easy-form-builder'), 'Next', '%s'), array('popupOpen', 'Open the form', __('Form', 'easy-form-builder'), 'Form', '%s'),
		) as $p_efb) if (isset($rtrn[$p_efb[0]]) && $rtrn[$p_efb[0]] === $p_efb[1]) $rtrn[$p_efb[0]] = esc_html(emsfb_phrase_or_existing_efb($p_efb[1], $p_efb[1], array(array($p_efb[2], $p_efb[3])), $p_efb[4]));

		// Group 'efb' must stay identical to the wp_cache_get() near the top of
		// this method (where $efb_ck_final is built); changing only one of the
		// two turns every lookup into a miss without raising any error.
		wp_cache_set($efb_ck_final, $rtrn, 'efb', 7200);
		self::$req_cache[$efb_ck_final] = $rtrn;
		return $rtrn;
	}

	/**
	 * An 8th argument (B5 → B6), the content type (traking_link, message_link or just_message), is passed on to
	 * EmsfbEmailHandler (content_type_for_state()). Read with func_get_arg() so a subclass that overrides this method
	 * with the seven parameters stays compatible.
	 */
	public function send_email_state_new($to, $sub, $cont, $pro, $state, $link, $st = "null") {
		$content_type = func_num_args() > 7 ? func_get_arg(7) : null;

		if (!class_exists('EmsfbEmailHandler')) {
			$email_handler_file = EMSFB_PLUGIN_DIRECTORY . 'includes/class-email-handler.php';
			if (file_exists($email_handler_file)) {
				require_once $email_handler_file;
			} else {
				return false;
			}
		}

		$emailHandler = new EmsfbEmailHandler();
		return $emailHandler->send_email_state_new($to, $sub, $cont, $pro, $state, $link, $st, $content_type);
	}

	public function response_to_user_by_msd_id($msg_id,$pro){

		global $wpdb;
		$text = ['youRecivedNewMessage'];
        $lang= $this->text_efb($text);

		$msg_id = preg_replace('/[,]+/','',$msg_id);
		$email="null";
		$table_name =  $wpdb->prefix . "emsfb_msg_";
		$data =  $wpdb->get_results( $wpdb->prepare( "SELECT content, form_id, track FROM `{$table_name}` WHERE msg_id = %s ORDER BY msg_id DESC LIMIT 1", $msg_id ) );

		$form_id = $data[0]->form_id;
		$response_msg = $data[0]->content;
		$trackingCode = $data[0]->track;
		$response_msg  = emsfb_json_normalize_efb($response_msg);

		$user_res = json_decode($response_msg,true);
		$lst = end($user_res);
		if (($lst['type'] ?? '') === 'w_link' && class_exists('\\Emsfb\\Notify_Queue')) $lst['value'] = \Emsfb\Notify_Queue::link($lst['value']);
		$link_w = $lst['type']=="w_link" ? apply_filters('efb_entry_view_url', \Emsfb\Notify_Queue::track($lst['value'], $trackingCode), (int) $msg_id, (string) $trackingCode, 'reply_email') : 'null'; // F20-core P8
		// sms_ready_for_send_efb adds track= itself, so it must get the bare page URL
		$link_sms = $lst['type']=="w_link" ? $lst['value'] : 'null';

		$table_name =  $wpdb->prefix . "emsfb_form";
		$data =  $wpdb->get_results( $wpdb->prepare( "SELECT form_structer FROM `{$table_name}` WHERE form_id = %s ORDER BY form_id DESC LIMIT 1", $form_id ) );

		$data =emsfb_json_normalize_efb($data[0]->form_structer);
		$data = json_decode($data,true);
		if(($data[0]['sendEmail']=="true"|| $data[0]['sendEmail']==true ) &&   strlen($data[0]['email_to'])>2 ){
			$emailsId=[];
			$email_to = $data[0]["email_to"];

			foreach($data as $key=>$val){
				if($val['type']=="email" && isset($val['noti']) && in_array($val['noti'] ,[1,'1',true,'true'],true) ){
					$emailsId[]=$val['id_'];
				}else if ($val['type']=="email" &&  $val['id_']==$email_to){
					$emailsId[]=$val['id_'];
				}
			}

			$settings = get_setting_Emsfb();
			$smtp = emsfb_is_email_sending_enabled_efb($settings);
			if($smtp) {

				$rtrn = false;
				$emails =[];
				foreach($user_res as $key=>$val){
					if(isset($user_res[$key]["id_"]) && in_array($user_res[$key]["id_"],$emailsId,true) && isset($val["value"]) && is_email($val["value"]) ){
						$email=$val["value"];
						$subject ="📮 ".$lang["youRecivedNewMessage"];
						$rtrn =$this->send_email_state_new($email ,$subject ,$trackingCode,$pro,"newMessage",$link_w,'null');
					}
				}
			}
			// No early return here: email and SMS notifications are independent,
			// the SMS block below must still run for forms that also send email.
		}

		if(isset($data[0]['smsnoti']) && intval($data[0]['smsnoti'])==1){

			$phone_numbers=[[],[]];
			$setting = get_setting_Emsfb();

			$numbers = is_object($setting) && isset($setting->sms_config) && isset($setting->phnNo) && is_string($setting->phnNo) && strlen($setting->phnNo)>5  ? explode(',',$setting->phnNo) :[];
			$phone_numbers[0]= $numbers;

			$have_noti_id =[];
			foreach($data as $key=>$val){
				if($val['type']=="mobile" && isset($val['smsnoti']) && intval($val['smsnoti'])==1){
					array_push($have_noti_id,$val['id_']);
				}
			}
			if(!empty($have_noti_id)){
				foreach ($user_res as $value) {

					if($value['type']=="mobile" && in_array($value['id_'],$have_noti_id)){

						array_push($phone_numbers[1],$value['value']);

					}
				}
			}

			$smsSendResult =true;
			if(isset($setting->sms_config) && ($setting->sms_config=="wpsms" || $setting->sms_config=='ws.team') ) $smsSendResult = $this->sms_ready_for_send_efb($form_id, $phone_numbers,$link_sms,'respp' ,'wpsms' ,$trackingCode);
		}

		return 0;
	}

	/** F04: whether $k is a Calc key on a row of $type (the Numbers & Calculations add-on, SPLIT §6; without it the
	 *  stored values of its keys are kept by Addon_Keys::keep()). */
	private function calc_key_efb($k, $type) {
		return class_exists('\\Emsfb\\Calc') && \Emsfb\Calc::is_key($k, is_string($type) ? $type : '');
	}

	/** wp_kses() for an HTML field, where a colour may be written rgb(200, 0, 0) or hsl(…): WordPress drops the whole style rule for its brackets. */
	public static function kses_html_code_efb($html, $allowed, $protocols = array()) {
		// WordPress splits a style at every ";", the one of &#039; too: its quotes are written plainly first.
		$html = self::map_style_efb($html, function ($css) { return str_replace(array('&#039;', '&#39;', '&apos;', '&quot;', '&#34;', '"'), "'", $css); });
		$ok = function ($allow, $css) {
			return $allow || (is_string($css) && !preg_match('%[\\\\(&=}]|/\*%', (string) preg_replace('/\b(?:rgb|hsl)a?\([0-9.,%\s\/-]+(?:deg[0-9.,%\s\/-]+)?\)/i', '', $css)));
		};
		add_filter('safecss_filter_attr_allow_css', $ok, 10, 2);
		try { return wp_kses($html, $allowed, $protocols); } finally { remove_filter('safecss_filter_attr_allow_css', $ok, 10); }
	}

	/** An HTML field's code: the builder sends " as @! and a line break as @efb@nq#. Marks an earlier save left inside a value's quotes go. */
	public static function html_code_efb($v, $nl = '') {
		return str_replace(array('@!', '@efb@nq#'), array('"', $nl), (string) preg_replace('/(=")(?:@!)+|(?:@!)+(?=")/', '$1', (string) $v));
	}

	public function sanitize_obj_msg_efb ($valp){

		foreach ($valp as $key => $val) {
			$type = $val['type'];
			foreach ($val as $k => $v) {
				// F06: the advanced date field's keys keep their arrays and objects (allow-lists of the contract's schema).
				if ($type === 'advdate' && class_exists('\\Emsfb\\Calendar') && \Emsfb\Calendar::is_key($k)) {
					$valp[$key][$k] = \Emsfb\Calendar::sanitize_key($k, $v);
					continue;
				}
				switch ($k) {
					case 'value':
						$type =strtolower($type);
						if( (gettype($v)!="array" || gettype($v)!="object" ) && preg_match("/multi/i", $type)==false
						&& (preg_match("/select/i", $type)==true ||  preg_match("/radio/i", $type)==true) ){
							$valp[$key][$k] =$type!="html" ? \efb_text_field($v) : $this->sanitize_full_html_efb($v);
						}else if ( preg_match("/checkbox/i", $type)==true || preg_match("/multi/i", $type)==true ||gettype($v)=="array" || gettype($v)=="object"){
							if(gettype($v)=="string") { $valp[$key][$k] = \efb_text_field($v); break; }
							foreach ($v as $ki => $va) {
								$v[$ki]=\efb_text_field($va);
							}
							$valp[$key][$k] =$v;
						}else{
							$valp[$key][$k] =$type!="html" ? \efb_text_field($v) : str_replace("\n", '@efb@nq#', $this->sanitize_full_html_efb(self::html_code_efb($v, "\n")));
						}

					break;
					case 'email':
					case 'email_to':
						$valp[$key][$k]= $key!=0 && $k!="email_to" ?  sanitize_email($v): \efb_text_field($v);
					break;
					case 'file':
						$valp[$key][$k]=\efb_text_field($v);
					break ;
					case 'href':

						$valp[$key][$k]= sanitize_url($v);
					break;
					case 'rePage':
						// F08: smart tags in the redirect address survive (masked around sanitize_url, resolved on submit).
						$valp[$key][$k] = $this->sanitize_url_keep_tags_efb($v);
					break;
					case 'src':

						$valp[$key][$k]=sanitize_url($v);

					break;
					// F08: URL prefill and the hidden field's visitor-copy switch (st_uses is computed, never taken).
					case 'prefill_key':
					case 'prefill_lock':
					case 'hdn_visitor_mail':
					case 'st_uses':
						if (!class_exists('\\Emsfb\\Smart_Tags') && is_readable(__DIR__ . '/class-Emsfb-smart-tags.php')) require_once __DIR__ . '/class-Emsfb-smart-tags.php';
						$valp[$key][$k] = class_exists('\\Emsfb\\Smart_Tags') ? \Emsfb\Smart_Tags::sanitize_key($k, $v) : '';
					break;
					case 'thank_you_message':

						if (!is_array($v)) {
							$v = [];
						}
						$valp[$key][$k] = [
							'icon' => \efb_text_field($v['icon'] ?? 'bi-hand-thumbs-up'),
							'thankYou' => \efb_text_field($v['thankYou'] ?? esc_html__('Thank you message','easy-form-builder')),
							'done' => \efb_text_field($v['done'] ?? esc_html__('Done','easy-form-builder')),
							'trackingCode' => \efb_text_field($v['trackingCode'] ??  esc_html__('Confirmation Code', 'easy-form-builder')),
							'pleaseFillInRequiredFields' => \efb_text_field($v['pleaseFillInRequiredFields'] ?? esc_html__('Please fill in all required fields.','easy-form-builder')),
						];
					break;
					case 'autofill_conditions':
						foreach ($valp[$key][$k] as $kei => $value) {
							foreach ($value as $ke => $va) {
								$ke =\efb_text_field($ke);
								$valp[$key][$k][$kei][$ke]=\efb_text_field($va);
							}
						}
					break;
					case 'c_c':
						foreach ($valp[$key][$k] as $kei => $value) {
							$valp[$key][$k][$kei] = \efb_text_field($value);
						}
						break;
						case 'c_n':
							foreach ($valp[$key][$k] as $kei => $value) {
								$valp[$key][$k][$kei] = \efb_text_field($value);
							}
							break;
					case 'id':
						$valp[$key][$k]= \efb_text_field($valp[$key][$k]);
						if(strlen($valp[$key][$k])<1) break;

						if($valp[$key]['type']=="option"){

							foreach ($valp as $ki => $vl) {
								if(array_key_exists('id_',$vl)==false) continue;

								if($vl['id_']!=$valp[$key]['parent']){
									continue;
								}
								foreach ($vl as $kii => $vll) {
									if($kii!="value") continue;
									if(gettype($vll)!="array" && gettype($vll)!="object" ){
										// F05 §19: the field's default follows the renamed choice (this wrote a local copy before).
										if($vll==$valp[$key]['id_'])$valp[$ki][$kii]=$valp[$key][$k];
									}else{
										foreach ($vll as $ke => $vn) {
											if($vn==$valp[$key]['id_']) {
												$valp[$ki][$kii][$ke] =$valp[$key][$k];
											}
										}
									}

								}
							}
							$valp[$key]['id_'] = \efb_text_field($valp[$key]['id_']);
							$valp[$key]['id_old']=$valp[$key]['id_'];
							$valp[$key]['id_'] = $valp[$key][$k];
							if(isset($valp[$key]['id_op']))$valp[$key]['id_op']=$valp[$key][$k];
							if(isset($valp[$key]['dataId']))$valp[$key]['dataId']=$valp[$key][$k] ."-id";
							$valp[$key]['option'] = $valp[$key][$k];
						}
					break;
					case 'conditions':
						if(is_array($v)){
							$valp[$key][$k] = $this->sanitize_logic_conditions($v);
						} else {
							$valp[$key][$k]=\efb_text_field($v);
						}
					break;
					case 'logic_rules':
						if(is_array($v)){
							$valp[$key][$k] = $this->sanitize_logic_rules($v, $valp);
						} else {
							$valp[$key][$k]=\efb_text_field($v);
						}
					break;
					case 'notification_rules':
						$valp[$key][$k] = is_array($v) ? $this->sanitize_notification_rules($v, $valp) : array();
					break;
					case 'confirmation_rules':
						$valp[$key][$k] = is_array($v) ? $this->sanitize_confirmation_rules($v, $valp) : array();
					break;
					case 'webhook_rules':
						$valp[$key][$k] = is_array($v) ? $this->sanitize_webhook_rules($v, $valp) : array();
					break;
					// F07 upload keys: numbers in range and allow-lists ('' = not set, one file in the uploads folder).
					case 'max_files':
					case 'min_files':
					case 'max_total_mb':
					case 'capture':
					case 'img_max_px':
					case 'img_quality':
					case 'file_store':
					case 'email_attach':
						$valp[$key][$k] = class_exists('\\Emsfb\\Uploads') ? \Emsfb\Uploads::sanitize_key($k, $v) : (is_scalar($v) ? \efb_text_field($v) : '');
					break;
					// F01 input masks: allow-lists, so a save accepts exactly what the builder offers.
					case 'mask_preset':
						$valp[$key][$k] = $this->sanitize_mask_preset_efb($v);
					break;
					case 'mask_custom':
						// Not sanitize_text_field(): it collapses spaces and strips %XX, which changes a mask.
						$valp[$key][$k] = $this->sanitize_mask_custom_efb($v);
					break;
					case 'mask_checksum':
						$valp[$key][$k] = is_string($v) && in_array($v, array('luhn', 'iso7064_mod97_10', 'iran_national_code', 'verhoeff'), true) ? $v : '';
					break;
					// F01-I1 numeric mode keys (allow-lists; anything else falls back to the default).
					case 'num_group':
						$valp[$key][$k] = in_array($v, array('', ',', '.', ' ', "'", "\u{066C}"), true) ? $v : ',';
					break;
					case 'num_radix':
						$valp[$key][$k] = in_array($v, array('.', ',', "\u{066B}"), true) ? $v : '.';
					break;
					case 'num_digits':
						// F04: on a number, slider, price or calc field num_digits is the digits shown (auto / latin / native).
						if ($this->calc_key_efb($k, $type)) { $valp[$key][$k] = \Emsfb\Calc::sanitize_key($k, $v, $type); if ($valp[$key][$k] === '') unset($valp[$key][$k]); break; }
						$valp[$key][$k] = is_scalar($v) && preg_match('/^[0-6]$/', (string) $v) ? (string) $v : '0';
					break;
					case 'num_digits_fixed':
					case 'num_negative':
						$valp[$key][$k] = in_array($v, array(1, '1', true), true) ? '1' : '0';
					break;
					case 'num_min':
					case 'num_max':
						$valp[$key][$k] = is_string($v) && preg_match('/^-?\d{1,30}(\.\d{1,6})?$/', $v) ? $v : '';
					break;
					case 'num_prefix':
					case 'num_suffix':
						// F04: on a number, slider, price or calc field: plain text up to 20 characters.
						if ($this->calc_key_efb($k, $type)) { $valp[$key][$k] = \Emsfb\Calc::sanitize_key($k, $v, $type); if ($valp[$key][$k] === '') unset($valp[$key][$k]); break; }
						$valp[$key][$k] = is_string($v) && preg_match('//u', $v) && preg_match_all('/./us', $v) <= 8 && !preg_match('/[0-9<>"%\x00-\x1F]/', $v) ? $v : '';
					break;
					case 'num_grouping':
						$valp[$key][$k] = $v === 'lakh' ? 'lakh' : 'thousand';
					break;
					case 'mask_case':
						$valp[$key][$k] = in_array($v, array('upper', 'lower'), true) ? $v : '';
					break;
					case 'mask_store':
						$valp[$key][$k] = $v === 'display' ? 'display' : 'canonical';
					break;
					case 'mask_strict':
						$valp[$key][$k] = in_array($v, array(1, '1', true), true) ? '1' : '0';
					break;
					case 'inputmode':
						$valp[$key][$k] = is_string($v) && in_array($v, array('auto', 'text', 'numeric', 'decimal', 'tel', 'email', 'url', 'none'), true) ? $v : 'auto';
					break;
					// F19 step background: allow-lists and a canonical stop list; never a CSS string.
					case 'step_bg_type':
					case 'step_bg_color':
					case 'step_bg_stops':
					case 'step_bg_angle':
					case 'step_bg_pos':
					case 'step_bg_opacity':
					case 'step_bg_text':
					case 'mobile_step_bg':
					// F19 phase 2: a picture (step_bg_type "image").
					case 'step_bg_size':
					case 'step_bg_focal':
					case 'step_bg_overlay':
					case 'step_bg_overlay_op':
					case 'step_bg_fixed':
						$valp[$key][$k] = function_exists('efb_step_bg_sanitize_key_efb') ? efb_step_bg_sanitize_key_efb($k, $v) : '';
					break;
					// A picture from this site's media library, or a pasted https address of a picture file.
					case 'step_bg_image':
					case 'step_bg_image_m':
						$valp[$key][$k] = function_exists('efb_step_bg_url_site_efb') ? efb_step_bg_url_site_efb($v) : '';
					break;
					// F11 form gate, save and resume, custom CSS (row 0 only): allow-lists, numbers in range,
					// local date-times, existing role slugs, base64 CSS cleaned by Form_Css. '' = not set.
					case 'lim_total':
					case 'lim_user':
					case 'lim_ip':
					case 'lim_cookie':
					case 'lim_email':
					case 'lim_period':
					case 'lim_email_field':
					case 'lim_show_left':
					case 'lim_full_msg':
					case 'lim_user_msg':
					case 'sched_open':
					case 'sched_close':
					case 'sched_grace':
					case 'sched_pending_msg':
					case 'sched_closed_msg':
					case 'allowed_roles':
					case 'custom_css':
					case 'draft_on':
					case 'draft_days':
					case 'partial_on':
					case 'partial_days':
					case 'partial_consent':
					case 'partial_need_contact':
					case 'sched_weekly':
					case 'sched_weekly_msg':
						if ((int) $key === 0 && class_exists('\\Emsfb\\Form_Gate')) {
							$valp[$key][$k] = \Emsfb\Form_Gate::sanitize_key($k, $v);
						} else {
							$valp[$key][$k] = is_scalar($v) ? \efb_text_field($v) : '';
						}
					break;
					// Phase 2 / F22 (row 0): the lock (acc_pw is hashed and removed by the save), age gate, landing screen,
					// timed redirect, endings by answer, time limit and kiosk mode: Form_Access::sanitize_key.
					case 'acc_lock': case 'acc_scope': case 'acc_title': case 'acc_text': case 'acc_forgot': case 'acc_pw': case 'acc_pw_set':
					case 'age_min': case 'age_mode': case 'land_on': case 'land_title': case 'land_text': case 'land_btn': case 'rdrct_delay':
					case 'end_rules': case 'time_limit': case 'time_mode': case 'kiosk_on': case 'kiosk_reset': case 'kiosk_idle':
						if ((int) $key === 0 && class_exists('\\Emsfb\\Form_Access')) {
							$valp[$key][$k] = \Emsfb\Form_Access::sanitize_key($k, $v);
						} elseif ((int) $key === 0) {
							unset($valp[$key][$k]);
						} else {
							$valp[$key][$k] = is_scalar($v) ? \efb_text_field($v) : '';
						}
					break;
					// F03 field rules (field rows): explicit cases, because a pattern needs < > " % and
					// spaces that the default sanitize_text_field() would strip (pattern_b64 is base64url),
					// and lists, numbers and choices are kept to what the builder offers. '' = not set.
					case 'unique':
					case 'unique_scope':
					case 'wmin':
					case 'wmax':
					case 'counter':
					case 'counter_style':
					case 'pattern_b64':
					case 'pattern_case':
					case 'pattern_ascii':
					case 'email_domain_mode':
					case 'email_domains':
					case 'readonly':
					case 'prefix':
					case 'suffix':
					case 'message_place':
					case 'pw_confirm':
					case 'pw_meter':
					case 'pw_toggle':
					case 'pw_strength_min':
					case 'pw_confirm_label':
					case 'msg_format':
					case 'msg_minlen':
					case 'msg_maxlen':
					case 'msg_words':
					case 'msg_pattern':
					case 'msg_unique':
					case 'msg_domain':
					case 'msg_mismatch':
					case 'msg_strength':
					case 'unique_case':
					case 'email_suggest':
					case 'name_attr':
					case 'datalist':
					case 'deny_empty':
					case 'deny_empty_msg':
						if (!class_exists('\\Emsfb\\Field_Rules') && is_readable(__DIR__ . '/class-Emsfb-field-rules.php')) require_once __DIR__ . '/class-Emsfb-field-rules.php';
						$valp[$key][$k] = class_exists('\\Emsfb\\Field_Rules') ? \Emsfb\Field_Rules::sanitize_key($k, $v) : '';
					break;
					// F04 numbers and calculations (explicit cases: one rule set, Calc::sanitize_key() = EFBCalc.sanitizeKey());
					// formula_err is the server's own mark, rebuilt below (Calc::normalize_rows()); calc on an option row.
					case 'num_step':
					case 'num_decimals':
					case 'num_format':
					case 'num_dec_sep':
					case 'num_grp_sep':
					case 'num_currency':
					case 'num_max_zero':
					case 'formula':
					case 'formula_err':
					case 'calc_show':
					case 'calc_empty':
					case 'calc_as_price':
					case 'range_mode':
					case 'calc':
						if ($k === 'calc' && $type !== 'option') { $valp[$key][$k] = is_scalar($v) ? \efb_text_field($v) : ''; break; }
						if (!$this->calc_key_efb($k, $type)) { $valp[$key][$k] = is_scalar($v) ? \efb_text_field($v) : ''; break; }
						$valp[$key][$k] = \Emsfb\Calc::sanitize_key($k, $v, $type);
						if ($valp[$key][$k] === '' && $k !== 'formula') unset($valp[$key][$k]);
					break;
					// F05 choices: the stored value of a choice, flags, numbers, enums and the dynamic-source
					// keys (explicit cases: one rule set, Choices::sanitize_key() = EfbChoices.rules.sanitizeKey()).
					case 'opt_value':
					case 'op_lock':
					case 'inv_cap':
					case 'op_random':
					case 'op_other':
					case 'op_other_label':
					case 'op_other_max':
					case 'op_select_all':
					case 'minSelect':
					case 'maxSelect':
					case 'inv_on':
					case 'inv_show':
					case 'inv_left':
					case 'inv_release':
					case 'dyn_src':
					case 'dyn_post_type':
					case 'dyn_tax':
					case 'dyn_term':
					case 'dyn_role':
					case 'dyn_orderby':
					case 'dyn_order':
					case 'dyn_limit':
					case 'dyn_csv':
					case 'rank_top':
					case 'rank_touch':
					case 'optgroup': // phase 2: the group label of a choice
					case 'inv_pool': // phase 2: the shared stock pool of a choice (Pro)
						if (!class_exists('\\Emsfb\\Choices') && is_readable(__DIR__ . '/class-Emsfb-choices.php')) require_once __DIR__ . '/class-Emsfb-choices.php';
						$valp[$key][$k] = class_exists('\\Emsfb\\Choices') ? \Emsfb\Choices::sanitize_key($k, $v) : (is_scalar($v) ? \efb_text_field($v) : '');
					break;
					// F09 repeater group: its settings and a child's `group` (explicit cases: one rule set,
					// Repeater::sanitize_key() = EFBRepeaterCore.sanitizeKey()); rpt_* are run-time keys, never stored.
					case 'min_rows':
					case 'max_rows':
					case 'default_rows':
					case 'rows_from':
					case 'row_label':
					case 'collapsible':
					case 'collapse_prev':
					case 'rpt_layout':
					case 'btn_add_text':
					case 'rmv_confirm':
					case 'group':
					case 'rpt_base':
					case 'rpt_n':
					case 'rpt_group':
					case 'rpt_ri':
						if (!class_exists('\\Emsfb\\Repeater') && is_readable(__DIR__ . '/class-Emsfb-repeater.php')) require_once __DIR__ . '/class-Emsfb-repeater.php';
						$valp[$key][$k] = class_exists('\\Emsfb\\Repeater') ? \Emsfb\Repeater::sanitize_key($k, $v) : '';
						if ($valp[$key][$k] === '' && !in_array($k, array('row_label', 'btn_add_text'), true)) unset($valp[$key][$k]);
					break;
					// F16: val_timing / err_summary / warn_unsaved (row 0) and autocomplete (a field): allow-lists, A11y::sanitize_key().
					case 'val_timing':
					case 'err_summary':
					case 'warn_unsaved':
					case 'autocomplete':
						if (!class_exists('\\Emsfb\\A11y') && is_readable(__DIR__ . '/class-Emsfb-a11y.php')) require_once __DIR__ . '/class-Emsfb-a11y.php';
						$valp[$key][$k] = class_exists('\\Emsfb\\A11y') && (($k === 'autocomplete') === ($key > 0)) ? \Emsfb\A11y::sanitize_key($k, $v) : '';
						if ($valp[$key][$k] === '') unset($valp[$key][$k]);
					break;
					// F17: the keys of a name / address part (row > 0): allow-lists, Address_Schemes::sanitize_key(); a bad value is dropped.
					case 'cmp_grp':
					case 'cmp_kind':
					case 'name_format':
					case 'name_part':
					case 'name_strict':
					case 'addr_scheme':
					case 'addr_part':
					case 'addr_cascade':
					case 'addr_lookup':
					case 'addr_req_mode':
					case 'addr_locate':
					case 'addr_copy_from':
						if (!class_exists('\\Emsfb\\Address_Schemes') && is_readable(__DIR__ . '/class-Emsfb-address-schemes.php')) require_once __DIR__ . '/class-Emsfb-address-schemes.php';
						$valp[$key][$k] = class_exists('\\Emsfb\\Address_Schemes') && $key > 0 ? \Emsfb\Address_Schemes::sanitize_key($k, $v) : '';
						if ($valp[$key][$k] === '') unset($valp[$key][$k]);
					break;
					// F10 layout keys: one rule set, Layout::sanitize_key() (= EFBLayoutCore.sanitizeKey() in layout-efb.js).
					// vis_view / vis_empty are the page's own marks (a cached page's public view, a step with no field for
					// this viewer), never saved.
					case 'review_before_submit':
					case 'review_hide_empty':
					case 'review_title':
					case 'section_accordion':
					case 'collapsed':
					case 'rich_text':
					case 'rich_toolbar':
					case 'vis_mode':
					case 'vis_roles':
					case 'esign_mode':
					case 'esign_font':
					case 'vis_view':
					case 'vis_empty':
						if (!class_exists('\\Emsfb\\Layout') && is_readable(__DIR__ . '/class-Emsfb-layout.php')) require_once __DIR__ . '/class-Emsfb-layout.php';
						$valp[$key][$k] = class_exists('\\Emsfb\\Layout') ? \Emsfb\Layout::sanitize_key($k, $v, $type) : '';
						if ($valp[$key][$k] === '' && $k !== 'review_title') unset($valp[$key][$k]);
					break;
					// F12 anti-spam keys of row 0: the CAPTCHA service (an allow-list), the v3 score (0.0 … 1.0, local digits
					// accepted), spam_off and spam_akismet flags. One rule set, Spam::sanitize_key() (= EFBSpamCore in
					// builder-api-efb.js); on a field row they mean nothing and are dropped. Secrets never reach a form.
					case 'captcha_provider':
					case 'rc3_threshold':
					case 'rc3_action':
					case 'rc3_fallback':
					case 'spam_off':
					case 'spam_akismet':
						if (!class_exists('\\Emsfb\\Spam') && is_readable(__DIR__ . '/class-Emsfb-spam.php')) { if (!class_exists('\\Emsfb\\Captcha')) require_once __DIR__ . '/class-Emsfb-captcha.php'; require_once __DIR__ . '/class-Emsfb-spam.php'; }
						$valp[$key][$k] = ((string) $key === '0' && class_exists('\\Emsfb\\Spam')) ? \Emsfb\Spam::sanitize_form_key($k, $v) : '';
						if ($valp[$key][$k] === '') unset($valp[$key][$k]);
					break;
					case 'rc3SecretKey':
					case 'rciSecretKey':
					case 'hcSecretKey':
					case 'tsSecretKey':
					case 'secretKey':
						unset($valp[$key][$k]);
					break;
					// The server's own marks on rows: never taken from a save (dyn = a choice built from the site, inv_mode = booking).
					case 'dyn':
					case 'inv_mode':
						unset($valp[$key][$k]);
					break;
					// F02 one-time codes (mobile and e-mail fields): enums, an ISO list, short plain texts and the
					// e-mail text (newlines kept as @n#). One rule set, Verification::sanitize_key() (= EFBVerify.sanitizeKey()).
					case 'otp_enabled':
					case 'otp_channel':
					case 'otp_required_when':
					case 'otp_countries':
					case 'otp_btn_label':
					case 'otp_skip_account':
					case 'email_confirm_mode':
					case 'email_retype_label':
					case 'email_otp_required_when':
					case 'email_otp_subject':
					case 'email_otp_body':
						if (!class_exists('\\Emsfb\\Verification') && is_readable(__DIR__ . '/class-Emsfb-verification.php')) {
							if (!interface_exists('\\Emsfb\\Verification\\Provider') && is_readable(__DIR__ . '/verification/interface-provider.php')) require_once __DIR__ . '/verification/interface-provider.php';
							require_once __DIR__ . '/class-Emsfb-verification.php';
						}
						$valp[$key][$k] = class_exists('\\Emsfb\\Verification') ? \Emsfb\Verification::sanitize_key($k, $v) : '';
					break;
					// PAY00 payment field (pf_*, on the gateway field row) and payment actions (pay_act_*,
					// row 0): allow-lists, canonical lists, plain text; never CSS or HTML. '' = not set.
					case 'pf_btn_text':
					case 'pf_btn_bg':
					case 'pf_btn_fg':
					case 'pf_btn_bg_h':
					case 'pf_btn_fg_h':
					case 'pf_btn_radius':
					case 'pf_btn_size':
					case 'pf_btn_width':
					case 'pf_btn_icon':
					case 'pf_btn_icon_pos':
					case 'pf_order':
					case 'pf_hide':
					case 'pf_layout':
					case 'pf_methods_style':
					case 'pf_methods':
					case 'pf_summary':
					case 'pf_label_pos':
					case 'pf_card_bg':
					case 'pf_card_border':
					case 'pf_card_radius':
					case 'pf_accent':
					case 'pf_logo_size':
					case 'pf_digits':
					case 'pf_i18n_b64':
					case 'pf_secure_text':
					case 'pf_t_summary':
					case 'pf_t_methods':
					case 'pf_t_pending':
					case 'pf_t_success':
					case 'pf_t_fail':
					case 'pf_t_amount':
					case 'pf_fixed':
					case 'pf_fixed_label':
					case 'pf_amount':
					case 'pf_presets':
					case 'pf_other':
					case 'pf_default':
					case 'pf_min':
					case 'pf_max':
					case 'mobile_pf_order':
					case 'mobile_pf_hide':
					case 'mobile_pf_btn_size':
					case 'mobile_pf_btn_width':
					case 'mobile_pf_methods_style':
					case 'pay_act_admin_mail':
					case 'pay_act_user_mail':
					case 'pay_act_sms':
					case 'pay_act_tlg':
					case 'pay_act_gs':
					case 'pay_act_wh':
					case 'pay_fail_notify':
					// PAY00 phase 2 (row 0): discount box, tax, fee, receipt.
					case 'pay_coupon':
					case 'pay_tax_rate':
					case 'pay_tax_mode':
					case 'pay_tax_label':
					case 'pay_fee_fixed':
					case 'pay_fee_pct':
					case 'pay_fee_label':
					case 'pay_receipt':
					case 'pay_receipt_sub':
					case 'pay_receipt_msg':
					// P2-PAY-B (row 0): recurring payments.
					case 'pay_recur_count':
					case 'pay_trial_days':
					case 'pay_setup_fee':
					case 'pay_recur_coupon':
						$valp[$key][$k] = class_exists('\\Emsfb\\Payments\\Field') ? \Emsfb\Payments\Field::sanitize_key($k, $v) : '';
					break;
					default:
					// PAY00: a gateway's own options on its field (pgw_*), sanitized from the gateway's
					// field_schema() (kept conservatively when the add-on is not active); a malformed
					// pgw_ key is dropped.
					// F12b: the options of the form's CAPTCHA service (cp_*), by its schema; kept as plain text while its
					// add-on is absent (switching it off must not wipe them); on a field row they mean nothing.
					if (is_string($k) && strpos($k, 'cp_') === 0) {
						if ((string) $key !== '0' || !class_exists('\\Emsfb\\Captcha\\Registry')) { unset($valp[$key][$k]); break; }
						$cp_v_efb = \Emsfb\Captcha\Registry::sanitize_form_option(\Emsfb\Captcha\Registry::wanted($val), $k, $v);
						if ($cp_v_efb === '') unset($valp[$key][$k]); else $valp[$key][$k] = $cp_v_efb;
						break;
					}
					if (is_string($k) && strpos($k, 'pgw_') === 0) {
						if (!preg_match('/^pgw_[a-z0-9_]{1,40}$/', $k) || !class_exists('\\Emsfb\\Payments\\Field')) { unset($valp[$key][$k]); break; }
						$gw_type = isset($val['type']) && is_string($val['type']) ? $val['type'] : '';
						$gw_schema = $gw_type !== '' && class_exists('\\Emsfb\\Payments\\Registry') ? \Emsfb\Payments\Registry::field_schema($gw_type) : null;
						$valp[$key][$k] = \Emsfb\Payments\Field::sanitize_gateway_key($k, $v, $gw_schema);
						break;
					}
					$k =\efb_text_field($k);
					$valp[$key][$k]=\efb_text_field($v);

					break;
				}
			}
		}
		if (function_exists('emsfb_row_attrs_efb')) $valp = \emsfb_row_attrs_efb($valp);
		// F08: hidden templates cleaned, prefill keys once per form and only on fields an address may fill,
		// row 0 st_uses (the namespaces the form uses) for the page and forms/session/prepare.
		if (is_array($valp)) {
			if (!class_exists('\\Emsfb\\Smart_Tags') && is_readable(__DIR__ . '/class-Emsfb-smart-tags.php')) require_once __DIR__ . '/class-Emsfb-smart-tags.php';
			if (class_exists('\\Emsfb\\Smart_Tags')) $valp = \Emsfb\Smart_Tags::normalize_rows($valp);
			// F05: a stored value used twice inside one field is kept on its first choice only.
			if (!class_exists('\\Emsfb\\Choices') && is_readable(__DIR__ . '/class-Emsfb-choices.php')) require_once __DIR__ . '/class-Emsfb-choices.php';
			if (class_exists('\\Emsfb\\Choices')) $valp = \Emsfb\Choices::normalize_rows($valp);
			// F04: formula_err on every calc field whose formula does not parse, reads a missing or forbidden field, or
			// is part of a cycle (the builder shows why; the page leaves the result empty).
			if (class_exists('\\Emsfb\\Calc')) $valp = \Emsfb\Calc::normalize_rows($valp);
			// F09: repeater limits in order, children in their group's step and right after it, `group` only where it makes a child.
			if (!class_exists('\\Emsfb\\Repeater') && is_readable(__DIR__ . '/class-Emsfb-repeater.php')) require_once __DIR__ . '/class-Emsfb-repeater.php';
			if (class_exists('\\Emsfb\\Repeater')) $valp = \Emsfb\Repeater::normalize_rows($valp);
			// F03 J3: a custom name attribute stays unique in the form.
			if (class_exists('\\Emsfb\\Field_Rules')) $valp = \Emsfb\Field_Rules::dedupe_names($valp);
		}
		return $valp;
	}

	/**
	 * F08: a redirect address that may hold smart tags ({get:x}, {field:id}, the old {field_id}): each tag is
	 * masked, the rest goes through sanitize_url(), the tags come back (without < > " ' or control characters).
	 * A value without a brace is sanitize_url($v) exactly as before.
	 */
	public function sanitize_url_keep_tags_efb($v) {
		if (!is_string($v)) return '';
		if (strpos($v, '{') === false) return sanitize_url($v);
		$tokens = array();
		$salt = bin2hex(random_bytes(4));
		$masked = preg_replace_callback('/\{[^{}]{1,200}\}/u', function ($m) use (&$tokens, $salt) {
			if (class_exists('\\Emsfb\\Smart_Tags') && !\Emsfb\Smart_Tags::tags($m[0], true)) return '';
			$marker = 'EFBTOKEN' . $salt . count($tokens) . 'END';
			$tokens[$marker] = preg_replace('/[<>"\'\x00-\x1F\x7F]/', '', $m[0]);
			return $marker;
		}, $v);
		return strtr(sanitize_url($masked), $tokens);
	}

	/**
	 * F01: a stored mask preset is a catalog id, "custom" or "". Anything else (an unknown or forged id
	 * such as "../x") becomes "", so no made-up id reaches the renderers.
	 */
	public function sanitize_mask_preset_efb($v) {
		if (!is_string($v)) {
			return '';
		}
		$v = trim($v);
		if ($v === '' || $v === 'custom' || $v === 'numeric') {
			return $v;
		}
		if (!preg_match('/^[a-z]{2,4}\.[a-z0-9_]{2,40}$/', $v)) {
			return '';
		}
		if (class_exists('\\Emsfb\\Masks')) {
			return \Emsfb\Masks::preset($v) !== null ? $v : '';
		}
		return $v;
	}

	/**
	 * F01: a custom token mask (9 a * [ ] {n,m} \x). Valid UTF-8, no control characters or < > " %,
	 * at most 64 characters, and a syntax the mask engine accepts; otherwise "".
	 */
	public function sanitize_mask_custom_efb($v) {
		if (!is_string($v) || $v === '') {
			return '';
		}
		if (function_exists('wp_check_invalid_utf8')) {
			$v = wp_check_invalid_utf8($v);
		} elseif (!preg_match('//u', $v)) {
			return '';
		}
		if ($v === '' || preg_match('/[\x00-\x1F\x7F<>"%]/', $v)) {
			return '';
		}
		if (class_exists('\\Emsfb\\Masks')) {
			return \Emsfb\Masks::check_mask($v) ? $v : '';
		}
		return preg_match_all('/./us', $v) <= 64 ? $v : '';
	}

	/**
	 * Sanitize logic_rules array (new conditional logic data model)
	 */
	private function sanitize_logic_rules($rules, $form_structure = array()) {
		if (!is_array($rules)) return array();

		$clean = array();
		$valid_fields = array();
		$valid_steps = array();
		foreach ($form_structure as $field) {
			if (!is_array($field) || empty($field['id_'])) continue;
			$id = \efb_text_field($field['id_']);
			if (($field['type'] ?? '') === 'step') {
				$valid_steps[$id] = true;
			} elseif (!in_array(($field['type'] ?? ''), array('form', 'option', 'r_matrix', 'buttonNav'), true)) {
				$valid_fields[$id] = true;
			}
		}

		$allowed_action_types = array('show_field','hide_field','set_required','set_optional','enable_field','disable_field','show_step','hide_step','jump_to_step','set_value','copy_value','calculate','clear_value','show_message','set_placeholder','set_help','set_label','focus_field','scroll_to_field','block_submit','end_form');
		$targetless_action_types = array('block_submit','end_form');
		$allowed_scopes = array('field','step','notification','confirmation','webhook','pricing');

		foreach ($rules as $rule) {
			if (!is_array($rule)) continue;

			$r = array();
			$r['id'] = isset($rule['id']) ? \efb_text_field($rule['id']) : '';
			$r['name'] = isset($rule['name']) ? \efb_text_field($rule['name']) : '';
			$r['scope'] = isset($rule['scope']) && in_array($rule['scope'], $allowed_scopes, true) ? $rule['scope'] : 'field';
			$r['enabled'] = isset($rule['enabled']) ? (bool) $rule['enabled'] : true;
			$r['priority'] = isset($rule['priority']) ? max(0, min(100000, intval($rule['priority']))) : 10;
			$r['stop_processing'] = !empty($rule['stop_processing']);
			$r['conditions'] = $this->sanitize_logic_condition_group(
				$rule['conditions'] ?? array(),
				$valid_fields
			);

			$r['actions'] = array();
			if (isset($rule['actions']) && is_array($rule['actions'])) {
				foreach ($rule['actions'] as $act) {
					if (!is_array($act)) continue;

					$a = array();
					$a['type'] = isset($act['type']) && in_array($act['type'], $allowed_action_types, true) ? $act['type'] : '';
					$a['target'] = isset($act['target']) ? \efb_text_field($act['target']) : '';
					if ($a['type'] === '') continue;

					$is_step_action = in_array($a['type'], array('show_step', 'hide_step', 'jump_to_step'), true);
					$is_targetless = in_array($a['type'], $targetless_action_types, true);
					$valid_targets = $is_step_action ? $valid_steps : $valid_fields;
					if ($is_targetless) {
						$a['target'] = '';
					} elseif ($a['target'] === '' || !isset($valid_targets[$a['target']])) {
						continue;
					}

					if (isset($act['value'])) {
						$a['value'] = is_array($act['value'])
							? array_map('efb_text_field', $act['value'])
							: \efb_text_field($act['value']);
					}
					if ($a['type'] === 'set_value') {
						$a['value_type'] = isset($act['value_type']) && $act['value_type'] === 'autofill_key'
							? 'autofill_key'
							: 'static';
					}
					if ($a['type'] === 'copy_value') {
						/* value must reference a real form field to copy from */
						if (!isset($a['value']) || !is_string($a['value']) || !isset($valid_fields[$a['value']])) continue;
					}
					if ($a['type'] === 'calculate' && isset($act['decimals'])) {
						$a['decimals'] = max(0, min(6, intval($act['decimals'])));
					}
					$r['actions'][] = $a;
				}
			}

			$clean[] = $r;
		}
		return $clean;
	}

	private function get_logic_valid_fields_from_structure($form_structure) {
		$valid_fields = array();
		if (!is_array($form_structure)) return $valid_fields;

		foreach ($form_structure as $field) {
			if (!is_array($field) || empty($field['id_'])) continue;
			$type = isset($field['type']) ? $field['type'] : '';
			if (in_array($type, array('form', 'step', 'option', 'r_matrix', 'buttonNav'), true)) continue;
			$valid_fields[\efb_text_field($field['id_'])] = true;
		}

		return $valid_fields;
	}

	private function sanitize_notification_rules($rules, $form_structure = array()) {
		if (!is_array($rules)) return array();
		$valid_fields = $this->get_logic_valid_fields_from_structure($form_structure);
		$clean = array();

		foreach ($rules as $rule) {
			if (!is_array($rule)) continue;
			$recipient = isset($rule['recipient']) ? sanitize_email($rule['recipient']) : '';
			if ($recipient === '') continue;

			$clean[] = array(
				'id' => isset($rule['id']) ? \efb_text_field($rule['id']) : '',
				'enabled' => isset($rule['enabled']) ? (bool) $rule['enabled'] : true,
				'name' => isset($rule['name']) ? \efb_text_field($rule['name']) : '',
				'priority' => isset($rule['priority']) ? max(0, min(100000, intval($rule['priority']))) : 10,
				'conditions' => $this->sanitize_logic_condition_group($rule['conditions'] ?? array(), $valid_fields),
				'recipient' => $recipient,
				'cc' => $this->sanitize_logic_email_list($rule['cc'] ?? ''),
				'bcc' => $this->sanitize_logic_email_list($rule['bcc'] ?? ''),
				'subject' => isset($rule['subject']) ? \efb_text_field($rule['subject']) : '',
				'template' => isset($rule['template']) ? \efb_text_field($rule['template']) : 'default',
			);
		}

		return $clean;
	}

	private function sanitize_confirmation_rules($rules, $form_structure = array()) {
		if (!is_array($rules)) return array();
		$valid_fields = $this->get_logic_valid_fields_from_structure($form_structure);
		$clean = array();

		foreach ($rules as $rule) {
			if (!is_array($rule)) continue;
			$action = isset($rule['action']) && in_array($rule['action'], array('message', 'redirect'), true)
				? $rule['action']
				: 'message';

			$clean[] = array(
				'id' => isset($rule['id']) ? \efb_text_field($rule['id']) : '',
				'enabled' => isset($rule['enabled']) ? (bool) $rule['enabled'] : true,
				'name' => isset($rule['name']) ? \efb_text_field($rule['name']) : '',
				'priority' => isset($rule['priority']) ? max(0, min(100000, intval($rule['priority']))) : 10,
				'conditions' => $this->sanitize_logic_condition_group($rule['conditions'] ?? array(), $valid_fields),
				'action' => $action,
				'url' => isset($rule['url']) ? $this->sanitize_logic_redirect_url($rule['url']) : '',
				'message' => isset($rule['message']) ? wp_kses_post($rule['message']) : '',
				'done' => isset($rule['done']) ? \efb_text_field($rule['done']) : '',
				'icon' => $this->sanitize_logic_bi_icon($rule['icon'] ?? ''),
				'tracking_label' => isset($rule['tracking_label']) ? \efb_text_field($rule['tracking_label']) : '',
				'icon_color' => $this->sanitize_logic_hex_color($rule['icon_color'] ?? ''),
				'title_color' => $this->sanitize_logic_hex_color($rule['title_color'] ?? ''),
				'message_color' => $this->sanitize_logic_hex_color($rule['message_color'] ?? ''),
			);
		}

		return $clean;
	}

	/* CC/BCC lists: comma-separated string or array in, array of valid emails out. */
	private function sanitize_logic_email_list($value) {
		$items = is_array($value) ? $value : explode(',', (string) $value);
		$clean = array();
		foreach ($items as $item) {
			$email = sanitize_email(trim((string) $item));
			if ($email !== '' && is_email($email) && !in_array($email, $clean, true)) $clean[] = $email;
		}
		return $clean;
	}

	/* Confirmation display overrides: only a bootstrap-icons class name is a valid icon. */
	/**
	 * esc_url_raw() for a conditional redirect, keeping its {field_id}
	 * placeholders: they are filled in at submit time, and esc_url_raw()
	 * strips the braces, so "?budget={budget}" was saved as "?budget=budget".
	 */
	private function sanitize_logic_redirect_url($url) {
		if (!is_string($url)) return '';
		$tokens = array();
		$salt = bin2hex(random_bytes(4));
		// F08: the old {field_id} token and every smart tag ({get:x}, {field:id.value}, …) survive.
		$masked = preg_replace_callback('/\{[^{}]{1,200}\}/u', function ($match) use (&$tokens, $salt) {
			if (!preg_match('/^\{[A-Za-z0-9_-]+\}$/', $match[0]) && !(class_exists('\\Emsfb\\Smart_Tags') && \Emsfb\Smart_Tags::tags($match[0]))) return $match[0];
			$marker = 'EFBTOKEN' . $salt . count($tokens) . 'END';
			$tokens[$marker] = preg_replace('/[<>"\'\x00-\x1F\x7F]/', '', $match[0]);
			return $marker;
		}, $url);
		return strtr(esc_url_raw($masked), $tokens);
	}

	private function sanitize_logic_bi_icon($icon) {
		$icon = is_string($icon) ? trim($icon) : '';
		return preg_match('/^bi-[a-z0-9-]+$/', $icon) ? $icon : '';
	}

	/* Confirmation display overrides: only a full 6-digit hex color is accepted. */
	private function sanitize_logic_hex_color($color) {
		$color = is_string($color) ? trim($color) : '';
		return preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? strtolower($color) : '';
	}

	private function sanitize_webhook_rules($rules, $form_structure = array()) {
		if (!is_array($rules)) return array();
		$valid_fields = $this->get_logic_valid_fields_from_structure($form_structure);
		$clean = array();

		foreach ($rules as $rule) {
			if (!is_array($rule)) continue;
			$rule_action = isset($rule['action']) && $rule['action'] === 'stop' ? 'stop' : 'trigger';
			$url = isset($rule['url']) ? esc_url_raw($rule['url'], array('http', 'https')) : ''; // a webhook is an http(s) endpoint, never ftp:
			/* stop rules cancel other webhooks; they never call a URL themselves */
			if ($url === '' && $rule_action !== 'stop') continue;
			$method = isset($rule['method']) ? strtoupper(\efb_text_field($rule['method'])) : 'POST';
			if (!in_array($method, array('POST', 'GET'), true)) $method = 'POST';

			$payload_fields = array();
			$payload_raw = isset($rule['payload_fields']) ? $rule['payload_fields'] : '';
			foreach ((is_array($payload_raw) ? $payload_raw : explode(',', (string) $payload_raw)) as $payload_field) {
				$payload_field = \efb_text_field(trim((string) $payload_field));
				if ($payload_field !== '' && isset($valid_fields[$payload_field]) && !in_array($payload_field, $payload_fields, true)) {
					$payload_fields[] = $payload_field;
				}
			}

			$clean[] = array(
				'id' => isset($rule['id']) ? \efb_text_field($rule['id']) : '',
				'enabled' => isset($rule['enabled']) ? (bool) $rule['enabled'] : true,
				'name' => isset($rule['name']) ? \efb_text_field($rule['name']) : '',
				'scope' => 'webhook',
				'priority' => isset($rule['priority']) ? max(0, min(100000, intval($rule['priority']))) : 10,
				'conditions' => $this->sanitize_logic_condition_group($rule['conditions'] ?? array(), $valid_fields),
				'webhook_id' => isset($rule['webhook_id']) ? \efb_text_field($rule['webhook_id']) : '',
				'url' => $url,
				'method' => $method,
				'action' => $rule_action,
				'payload_fields' => $payload_fields,
			);
		}

		return $clean;
	}

	/**
	 * Sanitize a nested conditional-logic group.
	 */
	private function sanitize_logic_condition_group($group, $valid_fields) {
		$allowed_compares = array(
			'is', 'is_not', 'contains', 'not_contains', 'starts_with', 'ends_with',
			'gt', 'gte', 'lt', 'lte', 'between', 'not_between',
			'is_empty', 'is_not_empty',
			'is_paid', 'is_not_paid', 'amount_eq', 'amount_gt', 'amount_lt',
			'date_before', 'date_after', 'date_between',
			/* F06 advanced date operators, the same as Calendar::LOGIC_OPS. */
			'date_weekday_is', 'date_age_gte', 'date_age_lte', 'date_within_next', 'date_range_nights_gte', 'date_range_nights_lte',
			/* ADD-03: the number of files of an upload field, read by the logic add-on as gte / lte. */
			'count_gte', 'count_lte'
		);
		$allowed_sources = array('field', 'query_param', 'user', 'current_step');
		$clean = array(
			'type' => 'group',
			'operator' => 'AND',
			'items' => array(),
		);

		if (!is_array($group)) return $clean;
		$operator = strtoupper(\efb_text_field($group['operator'] ?? 'AND'));
		$clean['operator'] = in_array($operator, array('AND', 'OR'), true) ? $operator : 'AND';
		if (!empty($group['negate'])) $clean['negate'] = true;

		foreach (($group['items'] ?? array()) as $item) {
			if (!is_array($item)) continue;
			$connector = strtoupper(\efb_text_field($item['connector'] ?? ''));
			$connector = in_array($connector, array('AND', 'OR'), true) ? $connector : '';
			if (($item['type'] ?? '') === 'group' || isset($item['items'])) {
				$nested = $this->sanitize_logic_condition_group($item, $valid_fields);
				if (!empty($nested['items'])) {
					if ($connector !== '' && !empty($clean['items'])) $nested['connector'] = $connector;
					$clean['items'][] = $nested;
				}
				continue;
			}

			$source = \efb_text_field($item['source'] ?? 'field');
			if (!in_array($source, $allowed_sources, true)) $source = 'field';

			$field_id = \efb_text_field($item['field_id'] ?? '');
			if ($source === 'field') {
				if ($field_id === '' || !isset($valid_fields[$field_id])) continue;
			} elseif ($source === 'query_param') {
				/* field_id carries the query-string key; only URL-safe chars */
				$field_id = preg_replace('/[^A-Za-z0-9_\-\[\]]/', '', (string)($item['param'] ?? $field_id));
				if ($field_id === '') continue;
			} elseif ($source === 'user') {
				if (!in_array($field_id, array('logged_in', 'role'), true)) continue;
			} else { /* current_step */
				$field_id = 'current_step';
			}

			$compare = \efb_text_field($item['compare'] ?? 'is');
			if (!in_array($compare, $allowed_compares, true)) $compare = 'is';
			$value = $item['value'] ?? '';
			if (is_array($value)) {
				$value = array_map('efb_text_field', $value);
			} else {
				$value = \efb_text_field($value);
			}

			$condition = array(
				'type' => 'condition',
				'source' => $source,
				'field_id' => $field_id,
				'compare' => $compare,
				'value' => $value,
			);
			if ($source === 'query_param') $condition['param'] = $field_id;
			if ($connector !== '' && !empty($clean['items'])) $condition['connector'] = $connector;
			$clean['items'][] = $condition;
		}

		return $clean;
	}

	/**
	 * Sanitize legacy conditions array
	 */
	private function sanitize_logic_conditions($conditions) {
		if (!is_array($conditions)) return array();
		$clean = array();
		foreach ($conditions as $cond) {
			if (!is_array($cond)) continue;
			$c = array();
			$c['id_'] = isset($cond['id_']) ? \efb_text_field($cond['id_']) : '';
			$c['state'] = isset($cond['state']) ? (bool) $cond['state'] : false;
			$c['show'] = isset($cond['show']) ? (bool) $cond['show'] : true;
			if (isset($cond['condition']) && is_array($cond['condition'])) {
				$c['condition'] = array();
				foreach ($cond['condition'] as $rule) {
					if (!is_array($rule)) continue;
					$c['condition'][] = array(
						'no' => isset($rule['no']) ? \efb_text_field($rule['no']) : '0',
						'term' => isset($rule['term']) ? \efb_text_field($rule['term']) : 'is',
						'one' => isset($rule['one']) ? \efb_text_field($rule['one']) : '',
						'two' => isset($rule['two']) ? \efb_text_field($rule['two']) : ''
					);
				}
			}
			$clean[] = $c;
		}
		return $clean;
	}

	  public function get_ip_address() {
		// Trusted-proxy aware (F13; BUGS-FOUND "spoofable IP"): see \Emsfb\Privacy::client_ip().
		if (!class_exists('\\Emsfb\\Privacy')) require_once __DIR__ . '/class-Emsfb-privacy.php';
		return \Emsfb\Privacy::client_ip();
	  }

	public function resume_addon_downloads_efb(){

		if ( ! get_option('emsfb_addons_renew_required') ) {
			return;
		}
		delete_option('emsfb_addons_renew_required');
		delete_transient('emsfb_addons_renew_backoff');
		delete_option('emsfb_addons_dl_failures');
		delete_transient('emsfb_addons_dl_backoff');
		// The next relevant admin/form request performs recovery directly.
	}

	/**
	 * The plan an add-on needs: 0 = every plan, 3 = Free Plus or Pro, 1 = Pro.
	 *
	 * This is the plugin's own answer, and it has to be: the licensing server
	 * only refuses add-ons that are actually sold, so it hands Conditional
	 * Logic to any site that asks and hands everything to localhost. Without a
	 * local rule the Add-ons page drew a lock the install path did not keep.
	 *
	 * @param string $addon Add-on flag key.
	 * @return int
	 */
	public function addon_required_package_efb($addon) {
		// SPLIT §4.4: one table (Emsfb\Addon_Catalog::ADDONS, filter efb_addon_catalog); an unknown key is Pro.
		$this->addon_catalog_loaded_efb();
		return class_exists('\\Emsfb\\Addon_Catalog') ? \Emsfb\Addon_Catalog::package((string) $addon) : 1;
	}

	/** SPLIT §4.4: the add-on catalogue is loaded even when this file runs without the plugin bootstrap (tests, CLI). */
	private function addon_catalog_loaded_efb() {
		if (!class_exists('\\Emsfb\\Addon_Catalog') && is_readable(__DIR__ . '/class-Emsfb-addon-catalog.php')) require_once __DIR__ . '/class-Emsfb-addon-catalog.php';
	}

	/**
	 * B2 (AutoPilot): the builder's field templates for server-side form building.
	 * See \Emsfb\Builder_Api::field_templates(); filter efb_field_templates.
	 */
	public function field_templates_efb($palette_id = null, $args = array()) {
		return class_exists('\Emsfb\Builder_Api') ? \Emsfb\Builder_Api::field_templates($palette_id, is_array($args) ? $args : array()) : array();
	}

	/**
	 * B3 (AutoPilot, F18): the plan and add-on registry, the same data as efb_var.capabilities.
	 * See \Emsfb\Builder_Api::capabilities(); filter efb_capabilities.
	 */
	public function capabilities_efb($args = array()) {
		return class_exists('\Emsfb\Builder_Api') ? \Emsfb\Builder_Api::capabilities(is_array($args) ? $args : array()) : array();
	}

	/**
	 * Add-on keys this plan keeps when downgrading to it.
	 *
	 * @param int $package_type Plan being moved to.
	 * @return array<int, string>
	 */
	public function addon_keys_allowed_by_package_efb($package_type) {
		$package_type = (int) $package_type;
		$allowed = array();
		foreach ($this->get_all_addon_keys_efb() as $key) {
			$required = $this->addon_required_package_efb($key);
			if (0 === $required || 1 === $package_type || (3 === $package_type && 3 === $required)
				|| (class_exists('\\Emsfb\\Addon_Catalog') && \Emsfb\Addon_Catalog::grandfathered($key))) {
				$allowed[] = $key;
			}
		}
		return $allowed;
	}

	/**
	 * Whether this site's plan entitles it to install an add-on.
	 *
	 * A stored activation code that still validates for this domain wins over
	 * the plan option: a network blip has been known to reset emsfb_pro, and a
	 * paying customer must not be told to upgrade because of it.
	 *
	 * @param string $addon Add-on flag key.
	 * @return bool
	 */
	public function addon_plan_allows_install_efb($addon) {
		$required = $this->addon_required_package_efb($addon);
		if (0 === $required) {
			return true;
		}

		$local_package = (int) get_option('emsfb_pro', 2);
		if (1 === $local_package) {
			return true;
		}
		if (3 === $local_package && 3 === $required) {
			return true;
		}
		// SPLIT open question 2 (approved by owner 2026-11-14): a site that used a feature on its plan before the
		// feature became an add-on keeps it (emsfb_split_scan.grandfather, written by the upgrade scan).
		$this->addon_catalog_loaded_efb();
		if (class_exists('\\Emsfb\\Addon_Catalog') && \Emsfb\Addon_Catalog::grandfathered($addon)) {
			return true;
		}

		$active_code = (string) get_option('emsfb_pro_activeCode', '');
		if ('' === $active_code) {
			$settings = get_setting_Emsfb('decoded');
			$active_code = is_object($settings) && isset($settings->activeCode) ? (string) $settings->activeCode : '';
		}
		if ('' === $active_code) {
			return false;
		}

		return $this->is_efb_pro_license_valid_efb($active_code) && (!class_exists('\Emsfb\Licence_Check') || \Emsfb\Licence_Check::code_ok($active_code));
	}

	/**
	 * True when an activation code was minted for this domain. No network call.
	 *
	 * @param string $active_code Stored activation code.
	 * @return bool
	 */
	public function is_efb_pro_license_valid_efb($active_code) {
		$active_code = explode('@', (string) $active_code)[0];
		if ('' === $active_code) {
			return false;
		}
		foreach ($this->license_domain_candidates_efb() as $host) {
			if (md5($host) === $active_code) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Canonical list of every add-on flag key.
	 *
	 * Single source of truth for the add-on identifiers used across the plugin.
	 * When bundling a new add-on, add its key here once (and, if it ships files,
	 * to get_addon_required_files_efb()); every consumer that only needs the
	 * full set of keys reads it from here instead of hard-coding its own copy.
	 *
	 * @return array<int, string>
	 */
	public function get_all_addon_keys_efb(){
		// SPLIT §4.4: read from Emsfb\Addon_Catalog::ADDONS (filter efb_addon_catalog), historical order first.
		$this->addon_catalog_loaded_efb();
		return \Emsfb\Addon_Catalog::keys();
	}

	/**
	 * Return the files that prove a bundled add-on is usable locally.
	 *
	 * This intentionally performs no HTTP request. Admin pages call this on
	 * every load, while a missing add-on is recovered later by WP-Cron.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function get_addon_required_files_efb(){
		// SPLIT §4.4: the files of each add-on come from Emsfb\Addon_Catalog::ADDONS.
		$this->addon_catalog_loaded_efb();
		return \Emsfb\Addon_Catalog::required_files();
	}

	/**
	 * Files a migrated add-on needs for its dashboard phrases to translate.
	 *
	 * Deliberately not part of get_addon_required_files_efb(): that list also
	 * gates public forms, install checks and the background runner, and none of
	 * them may wait for translations. Only Create and Panel check these (scope
	 * 'admin'), so a site still holding a package from before the add-on had its
	 * own translations downloads it again there. Keep in step with
	 * EfbAddonPhrases::register_default_addons().
	 *
	 * @return array<string, array<int, string>>
	 */
	public function get_addon_i18n_required_files_efb(){
		return array(
			'AdnTLG' => array( 'vendor/telegram/telegram-phrases-efb.php', 'vendor/telegram/languages/locales.json' ),
			'AdnGoS' => array( 'vendor/googlesheet/googlesheet-phrases-efb.php', 'vendor/googlesheet/languages/locales.json' ),
			'AdnATF' => array( 'vendor/autofill/autofill-phrases-efb.php', 'vendor/autofill/languages/locales.json' ),
			'AdnHSH' => array( 'vendor/human-shield/human-shield-phrases-efb.php', 'vendor/human-shield/languages/locales.json' ),
			'AdnSMF' => array( 'vendor/logic/logic-phrases-efb.php', 'vendor/logic/languages/locales.json' ),
			'AdnPAP' => array( 'vendor/paypal/paypal-phrases-efb.php', 'vendor/paypal/languages/locales.json' ),
			'AdnSPF' => array( 'vendor/stripe/stripe-phrases-efb.php', 'vendor/stripe/languages/locales.json' ),
			'AdnSS'  => array( 'vendor/smssended/smssended-phrases-efb.php', 'vendor/smssended/languages/locales.json' ),
			// PAY00 gateway add-ons: own text domain efb-<folder>, phrases class + locales.json.
			'AdnMOL' => array( 'vendor/mollie/mollie-phrases-efb.php', 'vendor/mollie/languages/locales.json' ),
			'AdnPPG' => array( 'vendor/payplug/payplug-phrases-efb.php', 'vendor/payplug/languages/locales.json' ),
			'AdnTAP' => array( 'vendor/tappay/tappay-phrases-efb.php', 'vendor/tappay/languages/locales.json' ),
			'AdnOMS' => array( 'vendor/omise/omise-phrases-efb.php', 'vendor/omise/languages/locales.json' ),
			'AdnPTB' => array( 'vendor/paytabs/paytabs-phrases-efb.php', 'vendor/paytabs/languages/locales.json' ),
			'AdnPMB' => array( 'vendor/paymob/paymob-phrases-efb.php', 'vendor/paymob/languages/locales.json' ),
			'AdnXND' => array( 'vendor/xendit/xendit-phrases-efb.php', 'vendor/xendit/languages/locales.json' ),
		) + ( $this->addon_catalog_i18n_efb() );
	}

	/** SPLIT add-ons: their phrase files from the catalogue (own text domain efb-<dir>). */
	private function addon_catalog_i18n_efb() {
		$this->addon_catalog_loaded_efb();
		return class_exists('\\Emsfb\\Addon_Catalog') ? \Emsfb\Addon_Catalog::i18n_files() : array();
	}

	/**
	 * Health scope of the recovery in progress: 'admin' while Create, Panel or the
	 * Recover button recover, so the downloader also replaces a package that lacks
	 * the files in get_addon_i18n_required_files_efb().
	 *
	 * @var string
	 */
	public $addon_health_scope_efb = 'runtime';

	/**
	 * Add-on keys downloaded again although their files are present
	 * (process_addon_i18n_refetch_efb()).
	 *
	 * @var array<string, bool>
	 */
	public $addon_force_refetch_efb = array();

	/**
	 * Whether an add-on whose runtime files are present also satisfies the current
	 * recovery scope. Always true in scope 'runtime', which keeps public forms,
	 * installs and the background runner exactly as before.
	 *
	 * @param string $addon_key Add-on setting key.
	 * @return bool
	 */
	public function addon_scope_files_present_efb( $addon_key ){
		if ( isset( $this->addon_force_refetch_efb[ $addon_key ] ) ) {
			return false;
		}
		if ( 'admin' !== $this->addon_health_scope_efb ) {
			return true;
		}
		$i18n_files = $this->get_addon_i18n_required_files_efb();
		foreach ( isset( $i18n_files[ $addon_key ] ) ? $i18n_files[ $addon_key ] : array() as $relative_file ) {
			if ( ! file_exists( EMSFB_PLUGIN_DIRECTORY . $relative_file ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Check enabled add-ons from disk only. This is deliberately cheap enough
	 * to run for every Create and Panel page request.
	 *
	 * @param object|null $settings Decoded EFB settings.
	 * @param string      $scope    'runtime' (default): the files an add-on needs to run.
	 *                              'admin': also its translation files (Create, Panel).
	 * @return array{missing: array<string, array<int, string>>, checked: array<int, string>}
	 */
	public function get_addon_local_health_efb( $settings = null, $scope = 'runtime' ){
		if ( ! is_object( $settings ) ) {
			$settings = get_setting_Emsfb( 'decoded' );
		}

		$missing = array();
		$checked = array();
		$i18n_files = 'admin' === $scope ? $this->get_addon_i18n_required_files_efb() : array();
		foreach ( $this->get_addon_required_files_efb() as $addon_key => $required_files ) {
			if ( ! is_object( $settings ) || empty( $settings->{$addon_key} ) ) {
				continue;
			}

			$checked[] = $addon_key;
			if ( isset( $i18n_files[ $addon_key ] ) ) {
				$required_files = array_merge( $required_files, $i18n_files[ $addon_key ] );
			}
			$missing_files = array();
			foreach ( $required_files as $relative_file ) {
				if ( ! file_exists( EMSFB_PLUGIN_DIRECTORY . $relative_file ) ) {
					$missing_files[] = $relative_file;
				}
			}

			if ( ! empty( $missing_files ) ) {
				$missing[ $addon_key ] = $missing_files;
			}
		}

		return array(
			'missing' => $missing,
			'checked' => $checked,
		);
	}

	/**
	 * Determine whether an add-on that has a local manifest is already usable.
	 * Unknown legacy add-ons deliberately return false so their manual recovery
	 * path remains available.
	 */
	public function is_addon_installed_locally_efb( $addon_key ){
		$requirements = $this->get_addon_required_files_efb();
		if ( ! isset( $requirements[ $addon_key ] ) ) {
			return false;
		}

		foreach ( $requirements[ $addon_key ] as $relative_file ) {
			if ( ! file_exists( EMSFB_PLUGIN_DIRECTORY . $relative_file ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * User-facing names for recovery diagnostics.
	 *
	 * @param string $addon_key Add-on setting key.
	 * @return string
	 */
	public function get_addon_recovery_label_efb( $addon_key ) {
		// QA r16 V2: plain translated names (the card's script writes them with textContent); every place that prints one
		// as HTML escapes it there (esc_html).
		$labels = array(
			'AdnSPF' => __( 'Stripe', 'easy-form-builder' ),
			'AdnOF'  => __( 'Offline Forms', 'easy-form-builder' ),
			'AdnPPF' => __( 'Persia Payment', 'easy-form-builder' ),
			'AdnSS'  => __( 'SMS Notifications', 'easy-form-builder' ),
			'AdnPDP' => __( 'Persian Date Picker', 'easy-form-builder' ),
			'AdnADP' => __( 'Arabic Date Picker', 'easy-form-builder' ),
			'AdnPAP' => __( 'PayPal', 'easy-form-builder' ),
			'AdnTLG' => __( 'Telegram', 'easy-form-builder' ),
			'AdnATF' => __( 'Auto-Populate', 'easy-form-builder' ),
			'AdnGoS' => __( 'Google Sheets', 'easy-form-builder' ),
			'AdnSMF' => __( 'Conditional Logic', 'easy-form-builder' ),
			'AdnHSH' => __( 'Human Shield', 'easy-form-builder' ),
			// QA r13 A1: the other add-ons by the phrases of their Add-ons page cards (the same words, one translation).
			/* translators: name of the Booking add-on (its card on the Add-ons page) */
			'AdnBEF' => __( 'Booking', 'easy-form-builder' ),
			/* translators: name of the Mollie payment add-on (its card on the Add-ons page) */
			'AdnMOL' => __( 'Mollie payments', 'easy-form-builder' ),
			/* translators: name of the Payplug payment add-on (its card on the Add-ons page) */
			'AdnPPG' => __( 'Payplug payments', 'easy-form-builder' ),
			/* translators: name of the Tap payment add-on (its card on the Add-ons page) */
			'AdnTAP' => __( 'Tap payments', 'easy-form-builder' ),
			/* translators: name of the Omise payment add-on (its card on the Add-ons page) */
			'AdnOMS' => __( 'Omise payments', 'easy-form-builder' ),
			/* translators: name of the PayTabs payment add-on (its card on the Add-ons page) */
			'AdnPTB' => __( 'PayTabs payments', 'easy-form-builder' ),
			/* translators: name of the Paymob payment add-on (its card on the Add-ons page) */
			'AdnPMB' => __( 'Paymob payments', 'easy-form-builder' ),
			/* translators: name of the Xendit payment add-on (its card on the Add-ons page) */
			'AdnXND' => __( 'Xendit payments', 'easy-form-builder' ),
			/* translators: name of the Numbers & Calculations add-on (its card on the Add-ons page) */
			'AdnCLC' => __( 'Numbers & Calculations', 'easy-form-builder' ),
			/* translators: name of the Typed Signature add-on (its card on the Add-ons page) */
			'AdnTSG' => __( 'Typed Signature', 'easy-form-builder' ),
			/* translators: name of the Address & Postal add-on (its card on the Add-ons page) */
			'AdnADR' => __( 'Address & Postal', 'easy-form-builder' ),
			/* translators: name of the Visitor Country add-on (its card on the Add-ons page) */
			'AdnGEO' => __( 'Visitor Country', 'easy-form-builder' ),
			/* translators: name of the Access List add-on (its card on the Add-ons page) */
			'AdnACL' => __( 'Access List', 'easy-form-builder' ),
			/* translators: name of the Drawing Board add-on (its card on the Add-ons page) */
			'AdnDRW' => __( 'Drawing Board', 'easy-form-builder' ),
			/* translators: name of the Fill in the Blanks add-on (its card on the Add-ons page) */
			'AdnFIB' => __( 'Fill in the Blanks', 'easy-form-builder' ),
			/* translators: name of the My Fields add-on (its card on the Add-ons page) */
			'AdnFAV' => __( 'My Fields', 'easy-form-builder' ),
		);

		if ( isset( $labels[ $addon_key ] ) ) {
			return $labels[ $addon_key ];
		}
		// The CAPTCHA add-ons and any add-on a filter adds: the catalogue's product name, never the bare code.
		$this->addon_catalog_loaded_efb();
		$name = class_exists( '\\Emsfb\\Addon_Catalog' ) ? (string) \Emsfb\Addon_Catalog::name( $addon_key ) : '';
		return sanitize_text_field( '' !== $name ? $name : $addon_key );
	}

	/**
	 * QA r13 A1: the add-ons the recovery downloads, in this order: the 15 keys of the hand-written list it had (old
	 * flags such as AdnATC, AdnESZ and AdnSE included, so nothing that was recovered before is left out), then every
	 * other add-on of the catalogue that ships files (Addon_Catalog, filter efb_addon_catalog).
	 *
	 * @return string[]
	 */
	public function addon_recovery_keys_efb() {
		$keys = array( 'AdnSPF', 'AdnATC', 'AdnTLG', 'AdnPPF', 'AdnSS', 'AdnESZ', 'AdnSE', 'AdnPDP', 'AdnADP', 'AdnATF', 'AdnGoS', 'AdnPAP', 'AdnOF', 'AdnSMF', 'AdnHSH' );
		foreach ( array_keys( $this->get_addon_required_files_efb() ) as $addon_key ) {
			if ( ! in_array( $addon_key, $keys, true ) ) {
				$keys[] = $addon_key;
			}
		}
		return $keys;
	}

	/**
	 * Recover missing enabled add-ons in the current request.
	 *
	 * Normal requests only do local file checks. A network request happens here
	 * only when a file is actually missing, which means recovery does not depend
	 * on WP-Cron and a form/admin screen cannot continue with partial add-ons.
	 *
	 * @param object|null $settings Decoded EFB settings.
	 * @param string      $source   Recovery initiator, used for diagnostics.
	 * @return array<string, mixed>
	 */
	public function recover_missing_addons_efb( $settings = null, $source = 'automatic' ) {
		static $request_result = null;
		if ( null !== $request_result ) {
			return $request_result;
		}

		// Create, Panel and the Recover button also restore a package that predates
		// the add-on's own translations; every other source checks runtime files only.
		$health_scope = in_array( sanitize_key( $source ), array( 'create', 'panel', 'manual' ), true ) ? 'admin' : 'runtime';
		$health = $this->get_addon_local_health_efb( $settings, $health_scope );
		$initial_missing = array_keys( $health['missing'] );
		if ( empty( $initial_missing ) ) {
			if ( false !== get_option( 'emsfb_addons_reinstall_required', false ) ) {
				delete_option( 'emsfb_addons_reinstall_required' );
			}
			if ( false !== get_option( 'emsfb_addon_recovery_result', false ) ) {
				delete_option( 'emsfb_addon_recovery_result' );
			}
			return $request_result = array(
				'success'         => true,
				'needed'          => false,
				'recovered'       => false,
				'initial_missing' => array(),
				'missing'         => array(),
				'errors'          => array(),
				'renew_required'  => false,
			);
		}

		$source = sanitize_key( $source );

		/* After a failed attempt nothing but the Recover button retries until the
		 * backoff expires. Otherwise every admin page view, and on a site without
		 * cron every visitor, waits on the add-on server again for the same
		 * answer.
		 * The same goes while another request is downloading (another tab, the
		 * Recover button, the background runner) or a few minutes after one died
		 * mid-run, see addon_recovery_run_state_efb(). The Recover button waits
		 * only for a run that is still alive. */
		$run_state   = $this->addon_recovery_run_state_efb();
		$in_progress = 'active' === $run_state || ( 'manual' !== $source && 'stale' === $run_state );
		if ( $in_progress || ( 'manual' !== $source && ( get_transient( 'emsfb_addons_dl_backoff' ) || get_transient( 'emsfb_addons_renew_backoff' ) ) ) ) {
			$last = get_option( 'emsfb_addon_recovery_result', array() );
			$last = is_array( $last ) ? $last : array();
			return $request_result = array(
				'success'         => false,
				'needed'          => true,
				'recovered'       => false,
				'initial_missing' => $initial_missing,
				'missing'         => $initial_missing,
				'errors'          => isset( $last['errors'] ) && is_array( $last['errors'] ) ? $last['errors'] : array(),
				'renew_required'  => ! empty( $last['renew_required'] ) || false !== get_transient( 'emsfb_addons_renew_backoff' ),
				'source'          => $source,
				'skipped'         => $in_progress ? 'in_progress' : 'backoff',
			);
		}

		/* The report email is for owners who are not watching. Whoever opened
		 * Create, Panel or Add-ons, or pressed Recover, already has the reason on
		 * screen; emailing them sent one message per page view. */
		$muted_before = $this->suppress_addon_report_efb;
		if ( in_array( $source, array( 'create', 'panel', 'addons', 'manual' ), true ) ) {
			$this->suppress_addon_report_efb = true;
		}
		$scope_before = $this->addon_health_scope_efb;
		$this->addon_health_scope_efb = $health_scope;
		// Someone waits on every caller of this method, so the run gets a budget.
		$budget_before = $this->addon_recovery_budget_efb;
		if ( 'manual' === $source ) {
			$this->addon_recovery_budget_efb = self::ADDON_RECOVERY_BUDGET_MANUAL_EFB;
		} elseif ( 0 === strpos( $source, 'public' ) ) {
			$this->addon_recovery_budget_efb = self::ADDON_RECOVERY_BUDGET_VISITOR_EFB;
		} else {
			$this->addon_recovery_budget_efb = self::ADDON_RECOVERY_BUDGET_PAGE_EFB;
		}
		try {
			$download = $this->download_all_addons_efb( true );
		} finally {
			$this->suppress_addon_report_efb = $muted_before;
			$this->addon_health_scope_efb = $scope_before;
			$this->addon_recovery_budget_efb = $budget_before;
		}
		$health_after = $this->get_addon_local_health_efb( $settings, $health_scope );
		$success = empty( $health_after['missing'] );
		$deferred = is_array( $download ) && ! empty( $download['deferred'] ) ? array_values( (array) $download['deferred'] ) : array();
		/* Only add-ons the budget left for later are still missing, and this run
		 * installed at least one: reload as after a full repair, so the restored
		 * add-ons load and the next page view carries on with the rest. */
		$partial = ! $success && ! empty( $deferred ) && ! empty( $download['installed'] )
			&& ! array_diff( array_keys( $health_after['missing'] ), $deferred );
		$result = array(
			'success'         => $success,
			'needed'          => true,
			'recovered'       => $success || $partial,
			'initial_missing' => $initial_missing,
			'missing'         => array_keys( $health_after['missing'] ),
			'errors'          => isset( $download['errors'] ) ? $download['errors'] : array(),
			'renew_required'  => ! empty( $download['renew_required'] ),
			'source'          => sanitize_key( $source ),
			'attempted_at'    => current_time( 'mysql' ),
			'deferred'        => $deferred,
		);

		if ( $success ) {
			delete_option( 'emsfb_addons_reinstall_required' );
			if ( false !== get_option( 'emsfb_addon_recovery_result', false ) ) {
				delete_option( 'emsfb_addon_recovery_result' );
			}
			delete_option( 'emsfb_addons_dl_failures' );
			delete_transient( 'emsfb_addons_dl_backoff' );
		} elseif ( ! $partial ) {
			update_option( 'emsfb_addon_recovery_result', $result, false );
		}

		return $request_result = $result;
	}

	/**
	 * Add-ons a form cannot work without, read from its stored structure.
	 *
	 * Only add-ons that shape what the visitor sees or submits count. SMS,
	 * Telegram, Google Sheets and Form Security & Spam Protection run after the
	 * submit behind their own file guards, so none of them is a reason to hide
	 * a form.
	 *
	 * @param  string $form_structure The raw form_structer column.
	 * @return string[]               Add-on keys.
	 */
	public function get_form_required_addons_efb( $form_structure ) {
		// Stored with escaped quotes; the renderer strips them the same way.
		$structure = emsfb_json_normalize_efb((string) $form_structure );
		$has_type  = function ( $types ) use ( $structure ) {
			foreach ( (array) $types as $type ) {
				if ( false !== strpos( $structure, '"type":"' . $type . '"' ) ) {
					return true;
				}
			}
			return false;
		};

		$required = array();
		// The same test the renderer uses before it loads the conditional logic runtime.
		if ( false !== strpos( $structure, '"logic":"1"' ) || false !== strpos( $structure, '"logic_rules"' ) ) {
			$required[] = 'AdnSMF';
		}
		if ( $has_type( 'stripe' ) ) {
			$required[] = 'AdnSPF';
		}
		if ( $has_type( 'paypal' ) ) {
			$required[] = 'AdnPAP';
		}
		if ( $has_type( array( 'persiaPay', 'persiapay', 'zarinPal' ) ) ) {
			$required[] = 'AdnPPF';
		}
		if ( $has_type( 'pdate' ) ) {
			$required[] = 'AdnPDP';
		}
		if ( $has_type( 'ardate' ) ) {
			$required[] = 'AdnADP';
		}
		// Country, state and city lists are fetched from the offline add-on's JSON files.
		if ( $has_type( array( 'country', 'conturyList', 'statePro', 'stateProvince', 'cityList', 'city' ) ) ) {
			$required[] = 'AdnOF';
		}
		// Auto-Populate only when the form uses it (form_uses_autofill_efb()): its add-on leaves "autofill_id":"0" in row 0
		// when autofill is taken off a form, and an exported form carries "autofill_id":"" (Form_Package::SITE_ROW0).
		$rows = emsfb_json_decode_efb( $structure, true );
		if ( is_array( $rows ) && isset( $rows[0] ) && is_array( $rows[0] ) ) {
			if ( self::form_uses_autofill_efb( $rows[0] ) ) {
				$required[] = 'AdnATF';
			}
		} elseif ( false !== strpos( $structure, '"autofill_id":' ) || preg_match( '/"autofill_api":"?(true|1)"?[,}]/', $structure ) ) {
			$required[] = 'AdnATF';
		}

		return $required;
	}

	/**
	 * Whether a form uses the Auto-Populate add-on (AdnATF), from its row 0 (array or object): a dataset
	 * (autofill_id > 0), the previous-entries mode (auto_fill 1 with autofill_id 0) or the autofill API switched on.
	 * "autofill_id" alone, 0 or empty, is not a use: the add-on leaves it behind when autofill is taken off a form, and a
	 * form package clears it for another site. Such a form must render without the add-on.
	 *
	 * @param array|object $row0 The form's settings row.
	 * @return bool
	 */
	public static function form_uses_autofill_efb( $row0 ) {
		$r = is_object( $row0 ) ? get_object_vars( $row0 ) : ( is_array( $row0 ) ? $row0 : array() );
		$on = static function ( $v ) {
			return true === $v || 1 === $v || '1' === $v || 'true' === $v;
		};
		if ( isset( $r['autofill_id'] ) && is_numeric( $r['autofill_id'] ) && (int) $r['autofill_id'] > 0 ) {
			return true;
		}
		if ( array_key_exists( 'autofill_id', $r ) && isset( $r['auto_fill'] ) && $on( $r['auto_fill'] ) ) {
			return true;
		}
		return isset( $r['autofill_api'] ) && $on( $r['autofill_api'] );
	}

	/**
	 * Health gate for public form rendering.
	 *
	 * Deliberately does no network work. recover_missing_addons_efb() downloads
	 * inline, which is right in wp-admin where an administrator is waiting for
	 * the result, but on a visitor request it blocks page rendering for as long
	 * as the add-on server takes to answer. Here the repair is handed to the
	 * background runner and the caller is told immediately whether the form can
	 * be rendered.
	 *
	 * A form waits only for the add-ons it uses. Any other missing add-on is
	 * repaired in the background while the form keeps working, so one missing
	 * add-on no longer takes every form on the site down.
	 *
	 * Returns the same shape as recover_missing_addons_efb() so callers keep
	 * their existing branches.
	 *
	 * @param  object|null   $settings Optional settings object.
	 * @param  string[]|null $required Add-ons the form uses, from
	 *                                 get_form_required_addons_efb(). Null counts
	 *                                 every enabled add-on as required.
	 * @return array
	 */
	public function check_addons_for_public_request_efb( $settings = null, $required = null ) {
		/* No result cache here on purpose: the health check is a handful of
		 * file_exists() calls, and both expensive branches below are already
		 * once-per-request — recover_missing_addons_efb() keeps its own guard and
		 * queue_addon_recovery_efb() is rate limited by a transient lock. */
		$health   = $this->get_addon_local_health_efb( $settings );
		$missing  = array_keys( $health['missing'] );
		$blocking = null === $required ? $missing : array_values( array_intersect( $missing, (array) $required ) );

		if ( empty( $blocking ) ) {
			// Repair what this form does not use without making the visitor wait for it.
			$queue = empty( $missing ) ? array() : $this->queue_addon_recovery_efb( array(
				'addon'  => reset( $missing ),
				'source' => 'public_background',
			) );

			return array(
				'success'         => true,
				'needed'          => false,
				'recovered'       => false,
				'initial_missing' => $missing,
				'missing'         => $missing,
				'errors'          => array(),
				'renew_required'  => false,
				'source'          => 'public_form',
				'deferred'        => false,
				'queued'          => ! empty( $queue['queued'] ),
			);
		}

		/* No usable scheduler: deferring would leave the form showing the update
		 * notice forever, so repair here and now. The wait is capped by
		 * addon_inline_mode_efb, and on success recover_missing_addons_efb()
		 * reports recovered = true, which makes the caller render the reload UI
		 * and the visitor lands on a working form. */
		if ( ! $this->is_cron_available_efb() ) {
			$this->addon_inline_mode_efb = true;
			// The repair has a short budget here: this form's own add-ons go first.
			$this->addon_recovery_priority_efb = $blocking;
			try {
				$inline = $this->recover_missing_addons_efb( $settings, 'public_inline' );
			} finally {
				$this->addon_inline_mode_efb = false;
				$this->addon_recovery_priority_efb = array();
			}
			// Judged by this form's add-ons: another one still missing does not keep it hidden.
			$inline['success']   = ! array_intersect( (array) $inline['missing'], $blocking );
			$inline['recovered'] = $inline['success'] && ! empty( $inline['needed'] );
			$inline['deferred']  = false;
			$inline['queued']    = false;
			$inline['inline']    = true;
			return $inline;
		}

		$queue = $this->queue_addon_recovery_efb( array(
			'addon'  => reset( $blocking ),
			'source' => 'public_form',
		) );

		return array(
			'success'         => false,
			'needed'          => true,
			'recovered'       => false,
			'initial_missing' => $missing,
			'missing'         => $blocking,
			'errors'          => array(),
			'renew_required'  => false,
			'source'          => 'public_form',
			'deferred'        => true,
			'queued'          => ! empty( $queue['queued'] ),
			'queue_reason'    => isset( $queue['reason'] ) ? $queue['reason'] : '',
		);
	}

	/**
	 * Turn the latest recovery result into a short, actionable summary.
	 *
	 * @param array<string, mixed> $result Recovery result.
	 * @return string
	 */
	public function get_addon_recovery_message_efb( $result ) {
		if ( isset( $result['skipped'] ) && 'in_progress' === $result['skipped'] ) {
			return esc_html__( 'The add-ons are already being reinstalled in another tab or in the background. Wait a minute, then reload this page.', 'easy-form-builder' );
		}

		if ( ! empty( $result['renew_required'] ) ) {
			return esc_html__( 'Your subscription needs renewing before the missing add-ons can be restored.', 'easy-form-builder' );
		}

		if ( ! empty( $result['errors'] ) && is_array( $result['errors'] ) ) {
			$messages = array();
			foreach ( $result['errors'] as $addon_key => $message ) {
				$messages[] = esc_html( $this->get_addon_recovery_label_efb( $addon_key ) ) . ': ' . $this->kses_addon_recovery_error_efb( $message );
			}
			return implode( '<br>', $messages );
		}

		return esc_html__( 'The missing add-on files could not be restored. Check the server connection and file permissions, then try again.', 'easy-form-builder' );
	}

	/**
	 * Keep only the dashboard link and line breaks in an add-on error message.
	 * Text from the add-on server is tag-stripped before it is stored.
	 *
	 * @param mixed $message Stored error message.
	 * @return string
	 */
	public function kses_addon_recovery_error_efb( $message ) {
		return wp_kses( (string) $message, array(
			'a'  => array( 'href' => true, 'target' => true, 'rel' => true ),
			'br' => array(),
		) );
	}

	/**
	 * Decide how the admin add-on recovery UI should behave for this request.
	 *
	 * Returns one of:
	 *  - 'block'  : a plugin update ran and required add-on files are still
	 *               missing; Create/Panel/Add-ons must not render their normal
	 *               contents until recovery completes.
	 *  - 'inline' : files are missing without a pending update; show a recovery
	 *               banner but let the page load.
	 *  - 'none'   : every enabled add-on is present on disk.
	 *
	 * The post-update flag is cleared automatically once nothing is missing, so
	 * the block clears itself the moment recovery (or a manual reinstall) lands.
	 *
	 * @param object|null $settings Decoded EFB settings.
	 * @param string      $scope    'admin' on Create and Panel, see get_addon_local_health_efb().
	 * @return string
	 */
	public function addon_recovery_state_efb( $settings = null, $scope = 'runtime' ) {
		$health      = $this->get_addon_local_health_efb( $settings, $scope );
		$missing     = ! empty( $health['missing'] );
		$post_update = (bool) get_option( 'emsfb_addons_reinstall_required' );

		if ( ! $missing ) {
			if ( $post_update ) {
				delete_option( 'emsfb_addons_reinstall_required' );
			}
			if ( false !== get_option( 'emsfb_addon_recovery_result', false ) ) {
				delete_option( 'emsfb_addon_recovery_result' );
			}
			return 'none';
		}

		return $post_update ? 'block' : 'inline';
	}

	/**
	 * QA r13 A4: the table of the register and password-recovery links (wp_emsfb_temp_links), created when it is needed.
	 * It was created only when an administrator saved or imported a login or register form, so a site without it (a
	 * form copied from another site, a restored database, the option emsfb_temp_links_table_exists saying "yes" for a
	 * table that is gone) mailed links that could never work and logged a database error on every request. Checked once
	 * per request, and only on those rare paths (a register or recovery e-mail, its link, the new password).
	 *
	 * @param bool $recheck Ask the database again in this request (tests).
	 * @return bool Whether the table is there.
	 */
	public function ensure_temp_links_table_efb( $recheck = false ) {
		static $ok = null;
		if ( null !== $ok && ! $recheck ) {
			return $ok;
		}
		global $wpdb;
		$table  = $wpdb->prefix . 'emsfb_temp_links';
		$exists = function () use ( $wpdb, $table ) {
			return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table;
		};
		$ok = $exists();
		if ( ! $ok ) {
			$charset_collate = $wpdb->get_charset_collate();
			// The same table as efbAdmin::create_temporary_links_table_Emsfb().
			$sql = "CREATE TABLE $table (
				id INT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
				username VARCHAR(60) NOT NULL,
				created_at DATETIME NOT NULL,
				code VARCHAR(60) NOT NULL,
				ip_address VARCHAR(45) NOT NULL,
				status_ TINYINT(1) NOT NULL,
				PRIMARY KEY (id)
			) $charset_collate;";
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			dbDelta( $sql );
			$ok = $exists();
		}
		if ( (bool) get_option( 'emsfb_temp_links_table_exists', false ) !== $ok ) {
			update_option( 'emsfb_temp_links_table_exists', $ok );
		}
		return $ok;
	}

	/**
	 * QA r13 A1: "Continue without them for now" on the "Finish updating" screen. The owner opens the plugin while an
	 * add-on cannot be reinstalled (the server does not give it, no network): only the post-update block is lifted, so
	 * the pages load with the inline recovery banner (Recover stays there). The add-ons stay on and their settings and
	 * data are untouched (decision 23); a form that uses a missing add-on stays paused as before.
	 */
	public function ajax_skip_addon_recovery_efb() {
		if ( ! check_ajax_referer( 'wp_rest', 'nonce', false ) || ! $this->user_permission_efb_admin_dashboard() ) {
			wp_send_json_error( array( 'message' => esc_html__( 'You do not have permission to do this.', 'easy-form-builder' ) ), 403 );
		}
		delete_option( 'emsfb_addons_reinstall_required' );
		update_option( 'emsfb_addons_recovery_skipped', time(), false );
		wp_send_json_success( array( 'done' => true ) );
	}

	/**
	 * Install every missing add-on on demand (the Recover button). Runs the same
	 * routine as the background cron, but reports the outcome to the browser so
	 * the user can activate immediately afterwards.
	 */
	public function ajax_recover_addons_efb() {
		if ( ! check_ajax_referer( 'wp_rest', 'nonce', false ) || ! $this->user_permission_efb_admin_dashboard() ) {
			wp_send_json_error( array( 'message' => esc_html__( 'You do not have permission to do this.', 'easy-form-builder' ) ), 403 );
		}

		// QA r15 A2: the card asks what is still missing (a second tab, or the owner back on the tab): files on disk only,
		// nothing is downloaded and no backoff or stored reason changes.
		if ( ! empty( $_POST['status'] ) ) {
			$scope = isset( $_POST['scope'] ) && 'admin' === $_POST['scope'] ? 'admin' : 'runtime';
			wp_send_json_success( $this->addon_recovery_status_efb( $scope ) );
			return;
		}

		// A manual recovery must never be skipped by an earlier automatic back-off.
		delete_option( 'emsfb_addons_dl_failures' );
		delete_transient( 'emsfb_addons_dl_backoff' );

		// QA r14 A2: the recovery card restores one add-on per request and shows its progress.
		$one = isset( $_POST['addon'] ) ? sanitize_text_field( wp_unslash( $_POST['addon'] ) ) : '';
		if ( '' !== $one ) {
			$this->ajax_recover_one_addon_efb( $one );
			return;
		}

		$result = $this->recover_missing_addons_efb( null, 'manual' );
		/* 'recovered' without 'success': the budget left some add-ons for later.
		 * The "Activate" reload opens a page whose own recovery installs the rest. */
		if ( ! empty( $result['success'] ) || ! empty( $result['recovered'] ) ) {
			wp_send_json_success( array( 'done' => ! empty( $result['success'] ), 'message' => esc_html__( 'All required add-ons were restored.', 'easy-form-builder' ) ) );
		}

		wp_send_json_error( array(
			'message' => $this->get_addon_recovery_message_efb( $result ),
			'missing' => isset( $result['missing'] ) ? $result['missing'] : array(),
			'errors'  => isset( $result['errors'] ) ? $result['errors'] : array(),
		) );
	}

	/**
	 * QA r15 A2: what the recovery card needs to refresh itself: the add-ons still missing (code and name), whether a
	 * recovery is downloading right now (another tab or the background) and the names of those whose last attempt failed.
	 *
	 * @param string $scope 'admin' (Create, Panel) or 'runtime', as the card was drawn.
	 * @return array{missing: array, running: bool, failed: string[]}
	 */
	public function addon_recovery_status_efb( $scope = 'runtime' ) {
		$health  = $this->get_addon_local_health_efb( null, $scope );
		$missing = array();
		foreach ( array_keys( (array) $health['missing'] ) as $addon_key ) {
			$missing[] = array( 'k' => (string) $addon_key, 'l' => $this->get_addon_recovery_label_efb( $addon_key ) );
		}
		$last   = get_option( 'emsfb_addon_recovery_result', array() );
		$failed = array();
		if ( is_array( $last ) && ! empty( $last['errors'] ) && is_array( $last['errors'] ) ) {
			foreach ( array_keys( $last['errors'] ) as $addon_key ) {
				if ( isset( $health['missing'][ $addon_key ] ) ) {
					$failed[] = $this->get_addon_recovery_label_efb( $addon_key );
				}
			}
		}
		return array(
			'missing' => $missing,
			'running' => 'active' === $this->addon_recovery_run_state_efb(),
			'failed'  => $failed,
		);
	}

	/**
	 * QA r14 A2: Recover for ONE add-on (the recovery card calls it once per missing add-on, one after the other, so a
	 * slow add-on server never holds a request for all of them and the owner sees "3 of 11 restored"). Only the
	 * add-on's files are downloaded; flags, settings and data are untouched (decision 23). The reasons stored for the
	 * other add-ons that are still missing are kept, so the card can still name them after a reload.
	 *
	 * Answers success with: addon, label, restored, done (nothing missing any more), remaining, busy (another run is
	 * downloading), renew (the subscription needs renewing), detail (the technical reason, plain text, for the card's
	 * "Technical details").
	 *
	 * @param string $addon_key Add-on code of the catalogue.
	 * @return void
	 */
	public function ajax_recover_one_addon_efb( $addon_key ) {
		if ( ! in_array( $addon_key, $this->addon_recovery_keys_efb(), true ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'The missing add-on files could not be restored. Check the server connection and file permissions, then try again.', 'easy-form-builder' ), 'code' => 'addon_unknown' ) );
			return;
		}
		$before        = get_option( 'emsfb_addon_recovery_result', array() );
		$before        = is_array( $before ) ? $before : array();
		$before_errors = isset( $before['errors'] ) && is_array( $before['errors'] ) ? $before['errors'] : array();

		$only_before = $this->addon_recovery_only_efb;
		$this->addon_recovery_only_efb = array( $addon_key );
		try {
			$result = $this->recover_missing_addons_efb( null, 'manual' );
		} finally {
			$this->addon_recovery_only_efb = $only_before;
		}
		$missing  = isset( $result['missing'] ) ? array_values( (array) $result['missing'] ) : array();
		$restored = ! in_array( $addon_key, $missing, true );
		$busy     = isset( $result['skipped'] ) && 'in_progress' === $result['skipped'];
		$error    = isset( $result['errors'][ $addon_key ] ) ? (string) $result['errors'][ $addon_key ] : '';

		if ( empty( $result['success'] ) && ! $busy ) {
			$errors = array();
			foreach ( $before_errors as $k => $m ) {
				if ( $k !== $addon_key && in_array( $k, $missing, true ) ) {
					$errors[ $k ] = $m;
				}
			}
			if ( ! $restored && '' !== $error ) {
				$errors[ $addon_key ] = $error;
			}
			if ( $errors ) {
				update_option( 'emsfb_addon_recovery_result', array_merge( $before, array(
					'success'        => false,
					'needed'         => true,
					'recovered'      => false,
					'missing'        => $missing,
					'errors'         => $errors,
					'renew_required' => ! empty( $result['renew_required'] ) || ! empty( $before['renew_required'] ),
					'source'         => 'manual',
					'attempted_at'   => current_time( 'mysql' ),
				) ), false );
			} elseif ( false !== get_option( 'emsfb_addon_recovery_result', false ) ) {
				delete_option( 'emsfb_addon_recovery_result' );
			}
		}

		$detail = '';
		if ( ! $restored ) {
			$detail = '' !== $error ? $error : $this->get_addon_recovery_message_efb( $result );
			$detail = trim( html_entity_decode( wp_strip_all_tags( str_replace( array( '<br>', '<br/>', '<br />' ), "\n", $detail ) ), ENT_QUOTES, 'UTF-8' ) );
		}
		wp_send_json_success( array(
			'addon'     => $addon_key,
			'label'     => $this->get_addon_recovery_label_efb( $addon_key ),
			'restored'  => $restored,
			'done'      => ! empty( $result['success'] ),
			'remaining' => count( $missing ),
			'busy'      => $busy,
			'renew'     => ! empty( $result['renew_required'] ),
			'detail'    => $detail,
		) );
	}

	/**
	 * Download again the add-ons whose language file for a locale in use is gone
	 * (queued in emsfb_addon_i18n_refetch by emsfb_flag_addon_i18n_refetch_efb()).
	 *
	 * Called by the Add-ons, Create and Panel screens only; never on the front end.
	 * It never changes addon_recovery_state_efb(), never emails, and honours the
	 * download and renewal backoffs. A failed attempt waits 6 hours.
	 *
	 * @return array{attempted: string[], restored: string[], skipped: string}
	 */
	public function process_addon_i18n_refetch_efb() {
		$result  = array( 'attempted' => array(), 'restored' => array(), 'skipped' => '' );
		$pending = get_option( 'emsfb_addon_i18n_refetch', array() );
		if ( empty( $pending ) || ! is_array( $pending ) || ! wp_is_file_mod_allowed( 'emsfb_addons' ) ) {
			return $result;
		}
		if ( get_transient( 'emsfb_addons_dl_backoff' ) || get_transient( 'emsfb_addons_renew_backoff' ) || get_transient( 'emsfb_addon_i18n_refetch_backoff' )
			|| 'none' !== $this->addon_recovery_run_state_efb() ) {
			$result['skipped'] = 'backoff';
			return $result;
		}

		$keys_by_slug = array();
		foreach ( $this->get_addon_i18n_required_files_efb() as $addon_key => $files ) {
			if ( preg_match( '#^vendor/([^/]+)/#', (string) reset( $files ), $match ) ) {
				$keys_by_slug[ $match[1] ] = $addon_key;
			}
		}
		$settings = get_setting_Emsfb( 'decoded' );
		$log      = get_option( 'emsfb_addon_i18n_refetch_log', array() );
		$log      = is_array( $log ) ? $log : array();

		$muted_before = $this->suppress_addon_report_efb;
		$this->suppress_addon_report_efb = true;
		try {
			foreach ( $pending as $slug => $locales ) {
				$addon_key = isset( $keys_by_slug[ $slug ] ) ? $keys_by_slug[ $slug ] : '';
				// Disabled, unknown or not installed: nothing to refresh, recovery owns a missing add-on.
				if ( '' === $addon_key || ! is_object( $settings ) || empty( $settings->{$addon_key} ) || ! $this->is_addon_installed_locally_efb( $addon_key ) ) {
					unset( $pending[ $slug ] );
					continue;
				}
				$result['attempted'][] = $slug;
				$this->addon_force_refetch_efb[ $addon_key ] = true;
				try {
					$installed = $this->addon_add_efb( $addon_key );
				} finally {
					unset( $this->addon_force_refetch_efb[ $addon_key ] );
				}
				foreach ( (array) $locales as $locale ) {
					$log[ $slug . '|' . $locale ] = time();
				}
				if ( is_array( $installed ) && ! empty( $installed['status'] ) ) {
					unset( $pending[ $slug ] );
					$result['restored'][] = $slug;
				} else {
					set_transient( 'emsfb_addon_i18n_refetch_backoff', 1, 6 * 3600 );
					break;
				}
			}
		} finally {
			$this->suppress_addon_report_efb = $muted_before;
		}

		update_option( 'emsfb_addon_i18n_refetch_log', $log, false );
		if ( empty( $pending ) ) {
			delete_option( 'emsfb_addon_i18n_refetch' );
		} else {
			update_option( 'emsfb_addon_i18n_refetch', $pending, false );
		}
		return $result;
	}

	/**
	 * Recovery UI shared by Create, Panel and the Add-ons page.
	 *
	 * The card asks the user to reinstall missing add-ons, installs them over
	 * admin-ajax, then swaps in an "Activate" button that reloads the page so the
	 * freshly restored add-on files are loaded by PHP.
	 *
	 * @param string $mode  'block' for the full-screen post-update gate, otherwise
	 *                      an inline banner.
	 * @param string $scope 'admin' on Create and Panel, see get_addon_local_health_efb().
	 * @return string
	 */
	public function render_addon_recovery_ui_efb( $mode = 'inline', $scope = 'runtime' ) {
		$is_block = ( 'block' === $mode );
		$ajax     = admin_url( 'admin-ajax.php' );
		$nonce    = wp_create_nonce( 'wp_rest' );
		$health   = $this->get_addon_local_health_efb( null, $scope );
		$last_result = get_option( 'emsfb_addon_recovery_result', array() );
		$has_error = is_array( $last_result ) && ! empty( $last_result['errors'] );
		$missing_labels = array();
		// QA r14 A2: the add-ons the card restores, one request each ("3 of 11 restored").
		$queue = array();
		foreach ( array_keys( $health['missing'] ) as $addon_key ) {
			$missing_labels[] = $this->get_addon_recovery_label_efb( $addon_key );
			$queue[] = array( 'k' => (string) $addon_key, 'l' => $this->get_addon_recovery_label_efb( $addon_key ) );
		}
		/* QA r14 A2: the page never waits on the add-on server any more (a slow server held Panel 22 s). The card
		 * starts the recovery itself once the page is shown, unless a recent attempt failed (backoff: the owner sees
		 * that reason and presses Recover) or another run is downloading right now. */
		$run_state = $this->addon_recovery_run_state_efb();
		$auto = ! empty( $queue ) && ! $has_error
			&& false === get_transient( 'emsfb_addons_dl_backoff' ) && false === get_transient( 'emsfb_addons_renew_backoff' )
			&& 'none' === $run_state;
		/* QA r15 A2: another tab (or the background) is restoring them right now: this card says so and refreshes itself
		 * when they are back, instead of asking the owner to click a button that can only answer "busy". */
		$waiting = ! empty( $queue ) && ! $has_error && 'active' === $run_state;
		$failed_labels = array();
		if ( $has_error ) {
			foreach ( array_keys( $last_result['errors'] ) as $addon_key ) {
				if ( isset( $health['missing'][ $addon_key ] ) ) {
					$failed_labels[] = $this->get_addon_recovery_label_efb( $addon_key );
				}
			}
		}

		$title = $is_block
			? __( 'Finish updating Easy Form Builder', 'easy-form-builder' )
			: __( 'Some add-on files are missing', 'easy-form-builder' );
		$intro = $is_block
			? __( 'The plugin was updated, so its add-ons must be reinstalled before this page can load. Click the button below to install them.', 'easy-form-builder' )
			: __( 'One or more add-on files are missing. Click the button below to reinstall them.', 'easy-form-builder' );
		$fail_intro = __( 'Automatic recovery was attempted but did not finish. Review the reason below, fix it if necessary, then try again.', 'easy-form-builder' );
		$reinstalling_intro = $is_block
			/* translators: "Finish updating Easy Form Builder" screen while the missing add-ons are being downloaded again */
			? __( 'The plugin was updated, so its add-ons are being reinstalled now. This page opens by itself when they are back.', 'easy-form-builder' )
			/* translators: Banner while missing add-on files are being downloaded again; the page can be used meanwhile */
			: __( 'One or more add-on files are missing. They are being reinstalled now; you can keep working.', 'easy-form-builder' );
		if ( $has_error ) {
			$intro = $fail_intro;
		} elseif ( $auto || $waiting ) {
			// QA r14 A2: the card is already restoring them; no button to look for.
			$intro = $reinstalling_intro;
		}

		// QA r17 V2: raw text: the card's script writes these with textContent; PHP escapes them where it prints HTML.
		$t = array(
			'failIntro' => $fail_intro,
			'recover'   => __( 'Recover add-ons', 'easy-form-builder' ),
			'installing'=> __( 'Installing add-ons…', 'easy-form-builder' ),
			'doneTitle' => __( 'Installation complete.', 'easy-form-builder' ),
			'doneBody'  => __( 'Click to activate the add-ons.', 'easy-form-builder' ),
			'activate'  => __( 'Activate add-ons', 'easy-form-builder' ),
			'error'     => __( 'Installation failed. Please try again.', 'easy-form-builder' ),
			/* translators: Button on the "Finish updating Easy Form Builder" screen: open the plugin without the add-ons that could not be reinstalled yet */
			'skip'      => __( 'Continue without them for now', 'easy-form-builder' ),
			/* translators: Status while the "Finish updating" screen opens the plugin without the missing add-ons */
			'skipping'  => __( 'Opening…', 'easy-form-builder' ),
			/* translators: Progress line of the add-on recovery card. %1$s: how many add-ons are restored so far; %2$s: how many add-ons are being restored */
			'progress'  => __( 'Restoring add-ons… %1$s of %2$s restored', 'easy-form-builder' ),
			'failed'    => emsfb_phrase_or_existing_efb(
				/* translators: Add-on recovery card, after some add-ons could not be downloaded. %s: names of those add-ons (product names), separated by commas */
				__( 'These add-ons could not be restored right now: %s. The add-on server did not answer or did not send them. Your forms, entries and settings are safe; try again in a few minutes.', 'easy-form-builder' ),
				'These add-ons could not be restored right now: %s. The add-on server did not answer or did not send them. Your forms, entries and settings are safe; try again in a few minutes.',
				// QA r17 V3: until the language pack has it, the existing translated sentence and "Missing add-ons:" (%s: the names).
				array(
					array( __( 'The missing add-on files could not be restored. Check the server connection and file permissions, then try again.', 'easy-form-builder' ), 'The missing add-on files could not be restored. Check the server connection and file permissions, then try again.' ),
					array( __( 'Missing add-ons:', 'easy-form-builder' ), 'Missing add-ons:' ),
					'%s',
				),
				'%1$s %2$s %3$s'
			),
			'renew'     => __( 'Your subscription needs renewing before the missing add-ons can be restored.', 'easy-form-builder' ),
			'busy'      => __( 'The add-ons are already being reinstalled in another tab or in the background. Wait a minute, then reload this page.', 'easy-form-builder' ),
			/* translators: Add-on recovery card while another browser tab (or the site in the background) is downloading the missing add-ons; the card refreshes by itself */
			'waiting'   => __( 'The add-ons are being reinstalled in another tab or in the background. This card updates by itself when they are back.', 'easy-form-builder' ),
			'reinstalling' => $reinstalling_intro,
			'details'   => __( 'Technical details', 'easy-form-builder' ),
			'restored'  => __( 'All required add-ons were restored.', 'easy-form-builder' ),
			// QA r16 V3: the card's heading once every add-on is back (the phrase the reload screen already uses).
			'restoredTitle' => __( 'Add-ons restored successfully', 'easy-form-builder' ),
		);
		/* translators: Note under the "Continue without them for now" button of the "Finish updating Easy Form Builder" screen */
		$skip_note = __( 'Their settings and data are kept. Forms that use them stay paused until they are reinstalled; you can reinstall them later from this page or from Add-ons.', 'easy-form-builder' );
		// The reason of the last attempt, said once in plain words; the server's own words stay in "Technical details".
		$first_status = $waiting ? $t['waiting'] : '';
		if ( $has_error ) {
			if ( ! empty( $last_result['renew_required'] ) ) {
				$first_status = $t['renew'];
			} elseif ( ! empty( $failed_labels ) ) {
				$first_status = sprintf( $t['failed'], implode( ', ', $failed_labels ) );
			}
		}

		$outer_style = $is_block
			? 'max-width:640px;margin:60px auto;'
			: 'max-width:960px;margin:16px auto;';

		ob_start();
		?>
		<div class="efb efb-addon-recovery" id="efb-addon-recovery" style="<?php echo esc_attr( $outer_style ); ?>">
			<?php /* QA r15 A2: a focus ring that is easy to see on the yellow card (navy, 3 px: over 3:1 on the card, the white button and the yellow one). */ ?>
			<style>#efb-addon-recovery button:focus-visible,#efb-addon-recovery a:focus-visible,#efb-addon-recovery summary:focus-visible{outline:3px solid #1e3a8a!important;outline-offset:2px!important;box-shadow:none!important;}</style>
			<div id="efb-recover-box" style="border:1px solid #e0c200;background:#fff9db;border-radius:14px;padding:28px 26px;text-align:center;box-shadow:0 4px 18px rgba(0,0,0,0.06);">
				<div id="efb-recover-icon" style="margin-bottom:12px;font-size:34px;line-height:1;color:#b58900;"><i class="efb bi-shield-exclamation" aria-hidden="true"></i></div>
				<h3 class="efb" id="efb-recover-title" style="margin:0 0 10px;font-size:1.4em;color:#5a4b00;"><?php echo esc_html( $title ); ?></h3>
				<p class="efb" id="efb-recover-intro" dir="auto" style="margin:0 0 18px;color:#6b5d16;font-size:1.02em;line-height:1.7;"><?php echo esc_html( $intro ); ?></p>
				<?php if ( ! empty( $missing_labels ) ) : ?>
					<p class="efb" id="efb-recover-missing-row" dir="auto" style="margin:0 0 14px;color:#5a4b00;overflow-wrap:anywhere;"><strong><?php echo esc_html__( 'Missing add-ons:', 'easy-form-builder' ); ?></strong> <span id="efb-recover-missing"><?php echo esc_html( implode( ', ', $missing_labels ) ); ?></span></p>
				<?php endif; ?>
				<div id="efb-recover-actions">
					<button type="button" id="efb-recover-btn" class="efb btn btn-warning btn-lg" onclick="efbRecoverAddons_efb(this)" style="border:none;border-radius:9px;padding:10px 26px;font-size:1em;cursor:pointer;background:#e0b100;color:#3a2f00;font-weight:600;min-height:44px;">
						<i class="efb bi-arrow-repeat" aria-hidden="true" style="margin-inline-end:6px;"></i><?php echo esc_html( $t['recover'] ); ?>
					</button>
					<?php if ( $is_block ) : // QA r13 A1: an add-on the server cannot give never keeps the owner out. ?>
						<button type="button" id="efb-recover-skip" class="efb btn btn-lg" aria-describedby="efb-recover-skip-note" onclick="efbSkipAddonRecovery_efb(this)" style="margin:10px 6px 0;border:1px solid #b58900;border-radius:9px;padding:9px 20px;font-size:1em;cursor:pointer;background:#fff;color:#4a3d09;font-weight:600;min-height:44px;">
							<?php echo esc_html( $t['skip'] ); ?>
						</button>
						<p id="efb-recover-skip-note" class="efb" dir="auto" style="margin:10px auto 0;max-width:520px;color:#6b5d16;font-size:0.92em;line-height:1.6;"><?php echo esc_html( $skip_note ); ?></p>
					<?php endif; ?>
				</div>
				<div id="efb-recover-status" class="efb" role="status" dir="auto" style="margin-top:14px;font-size:0.95em;color:#4a3d09;min-height:1.2em;line-height:1.6;overflow-wrap:anywhere;" aria-live="polite"><?php echo esc_html( $first_status ); ?></div>
				<?php // QA r14 A2: the add-on server's own words, once, closed: the plain reason is the status line above. ?>
				<details class="efb" id="efb-recover-details"<?php echo $has_error ? '' : ' hidden'; ?> style="margin:12px 0 0;text-align:start;background:#fff;border:1px solid #eadc98;border-radius:8px;padding:10px 14px;color:#4a3d09;font-size:0.9em;">
					<summary style="cursor:pointer;font-weight:600;"><?php echo esc_html( $t['details'] ); ?></summary>
					<ul id="efb-recover-details-list" style="margin:10px 0 0;padding-inline-start:20px;overflow-wrap:anywhere;">
						<?php if ( $has_error ) : ?>
							<?php foreach ( $last_result['errors'] as $addon_key => $message ) : ?>
								<li dir="auto"><strong><?php echo esc_html( $this->get_addon_recovery_label_efb( $addon_key ) ); ?>:</strong> <?php echo $this->kses_addon_recovery_error_efb( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses ?></li>
							<?php endforeach; ?>
						<?php endif; ?>
					</ul>
				</details>
				<?php if ( $is_block && current_user_can( 'Emsfb_addon' ) ) : ?>
					<p class="efb" style="margin:12px 0 0;"><a href="<?php echo esc_url( admin_url( 'admin.php?page=Emsfb_addon' ) ); ?>" id="efb-recover-addons-link" style="color:#5a4b00;font-weight:600;text-decoration:underline;"><i class="efb bi-plugin" aria-hidden="true" style="margin-inline-end:6px;"></i><?php echo esc_html__( 'Add-ons', 'easy-form-builder' ); ?></a></p>
				<?php endif; ?>
			</div>
		</div>
		<script>
		if (typeof window.efbRecoverAddons_efb !== 'function') {
			window.efbRecoverAddonsCfg_efb = {
				ajax: <?php echo wp_json_encode( $ajax ); ?>,
				nonce: <?php echo wp_json_encode( $nonce ); ?>,
				t: <?php echo wp_json_encode( $t ); ?>,
				queue: <?php echo wp_json_encode( $queue ); ?>,
				block: <?php echo $is_block ? 'true' : 'false'; ?>,
				auto: <?php echo $auto ? 'true' : 'false'; ?>,
				watch: <?php echo $waiting ? 'true' : 'false'; ?>,
				scope: <?php echo wp_json_encode( 'admin' === $scope ? 'admin' : 'runtime' ); ?>
			};
			/* QA r14 A2: one request per add-on, one after the other, with "3 of 11 restored"; the reason once in plain
			   words, the server's words in "Technical details". The add-ons' flags and data are never touched here. */
			window.efbRecoverAddons_efb = function (btn, auto) {
				var cfg = window.efbRecoverAddonsCfg_efb;
				if (cfg.running) { return; }
				var status = document.getElementById('efb-recover-status');
				var actions = document.getElementById('efb-recover-actions');
				var det = document.getElementById('efb-recover-details');
				var list = document.getElementById('efb-recover-details-list');
				var queue = (cfg.queue || []).slice();
				var total = queue.length, done = 0, failed = [], renew = false, busy = false;
				var say = function (s) { if (status) { status.textContent = s; } };
				var progress = function () { say(String(cfg.t.progress).replace('%1$s', done).replace('%2$s', total)); };
				var finish = function () {
					cfg.running = false;
					if (btn) { btn.disabled = false; btn.removeAttribute('aria-busy'); }
					if (!failed.length) {
						// Nothing on the "Finish updating" screen can be lost: it opens the page by itself.
						window.efbRecoverShowDone_efb(!auto, auto && cfg.block);
						return;
					}
					cfg.queue = failed.map(function (f) { return { k: f.k, l: f.l }; });
					var intro = document.getElementById('efb-recover-intro');
					var miss = document.getElementById('efb-recover-missing');
					if (intro) { intro.textContent = cfg.t.failIntro; }
					if (miss) { miss.textContent = failed.map(function (f) { return f.l; }).join(', '); }
					if (renew) { say(cfg.t.renew); }
					else if (busy) {
						// QA r15 A2: another tab is restoring them: say so and refresh this card when they are back.
						if (intro) { intro.textContent = cfg.t.reinstalling; }
						say(cfg.t.waiting);
						window.efbRecoverWatch_efb(true);
					}
					else { say(String(cfg.t.failed).replace('%s', failed.map(function (f) { return f.l; }).join(', '))); }
					if (list) {
						list.textContent = '';
						failed.forEach(function (f) {
							if (!f.d) { return; }
							var li = document.createElement('li'); li.setAttribute('dir', 'auto');
							var b = document.createElement('strong'); b.textContent = f.l + ': ';
							li.appendChild(b); li.appendChild(document.createTextNode(f.d));
							li.style.whiteSpace = 'pre-line';
							list.appendChild(li);
						});
					}
					if (det) { det.hidden = !(list && list.children.length); det.open = false; }
				};
				var next = function () {
					if (!queue.length || busy) {
						if (busy) { queue.forEach(function (q) { failed.push({ k: q.k, l: q.l, d: '' }); }); queue = []; }
						finish();
						return;
					}
					var item = queue.shift();
					var body = new FormData();
					body.append('action', 'emsfb_recover_addons');
					body.append('nonce', cfg.nonce);
					body.append('addon', item.k);
					fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body })
						.then(function (r) { return r.json().catch(function () { return { success: false, data: { detail: 'HTTP ' + r.status } }; }); })
						.then(function (res) {
							var d = (res && res.data) || {};
							if (res && res.success && d.restored) { done++; }
							else {
								if (d.busy) { busy = true; }
								if (d.renew) { renew = true; }
								failed.push({ k: item.k, l: d.label || item.l, d: d.detail || d.message || '' });
							}
						})
						.catch(function (e) { failed.push({ k: item.k, l: item.l, d: String(e && e.message ? e.message : e) }); })
						.then(function () { progress(); next(); });
				};
				cfg.running = true;
				if (btn) { btn.disabled = true; btn.setAttribute('aria-busy', 'true'); }
				if (det) { det.hidden = true; }
				if (!total) {
					// No list (an older page): the request that restores every missing add-on.
					say(cfg.t.installing);
					var all = new FormData();
					all.append('action', 'emsfb_recover_addons');
					all.append('nonce', cfg.nonce);
					fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body: all })
						.then(function (r) { return r.json(); })
						.then(function (res) { if (!(res && res.success)) { failed.push({ k: '', l: '', d: (res && res.data && res.data.message) ? String(res.data.message).replace(/<[^>]*>/g, ' ') : '' }); } })
						.catch(function () { failed.push({ k: '', l: '', d: '' }); })
						.then(function () { if (failed.length) { cfg.running = false; if (btn) { btn.disabled = false; btn.removeAttribute('aria-busy'); } say(cfg.t.error); return; } finish(); });
					return;
				}
				progress();
				next();
			};
			/* QA r15 A2: all add-ons are back: the card says so (no "did not finish", no old Missing list) and offers
			   Activate; focusIt moves focus to it (the owner pressed Retry), reload opens the page by itself. */
			window.efbRecoverShowDone_efb = function (focusIt, reload) {
				var cfg = window.efbRecoverAddonsCfg_efb;
				var actions = document.getElementById('efb-recover-actions');
				var status = document.getElementById('efb-recover-status');
				var det = document.getElementById('efb-recover-details');
				var intro = document.getElementById('efb-recover-intro');
				var row = document.getElementById('efb-recover-missing-row');
				cfg.done = true; cfg.queue = [];
				window.efbRecoverWatch_efb(false);
				// QA r17 V2: the phrases are raw text; the three written as HTML are escaped here.
				var esc = function (s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;'); };
				if (actions) {
					actions.innerHTML = '<button type="button" id="efb-recover-activate" class="efb btn btn-success btn-lg" onclick="location.reload()" style="border:none;border-radius:9px;padding:10px 26px;font-size:1em;cursor:pointer;background:#157347!important;background-image:none!important;color:#fff!important;font-weight:600;min-height:44px;"><i class="efb bi-check2-circle" aria-hidden="true" style="margin-inline-end:6px;"></i>' + esc(cfg.t.activate) + '</button>';
				}
				if (intro) { intro.textContent = cfg.t.restored; }
				// QA r16 V3: the heading no longer says files are missing above "restored".
				var title = document.getElementById('efb-recover-title');
				if (title && cfg.t.restoredTitle) { title.textContent = cfg.t.restoredTitle; }
				if (row) { row.hidden = true; }
				// QA r17 V2: a success look (green card, check icon) instead of the yellow warning one.
				var box = document.getElementById('efb-recover-box');
				var icon = document.getElementById('efb-recover-icon');
				if (box) { box.style.borderColor = '#9bd7b5'; box.style.background = '#f1fff6'; }
				if (icon) { icon.style.color = '#157347'; icon.innerHTML = '<i class="efb bi-check2-circle" aria-hidden="true"></i>'; }
				[title, intro, status].forEach(function (n) { if (n) { n.style.color = '#155d32'; } });
				if (status) { status.innerHTML = '<strong>' + esc(cfg.t.doneTitle) + '</strong> ' + esc(cfg.t.doneBody); }
				if (det) { det.hidden = true; }
				var act = document.getElementById('efb-recover-activate');
				if (reload) { window.setTimeout(function () { location.reload(); }, 600); }
				else if (act && focusIt) { act.focus(); }
			};
			/* QA r15 A2: asks the site what is still missing (files on disk only, nothing is downloaded) and brings the
			   card up to date: another tab restored them, or the owner comes back to this tab later. */
			window.efbRecoverCheck_efb = function () {
				var cfg = window.efbRecoverAddonsCfg_efb;
				if (cfg.running || cfg.done || cfg.checking) { return; }
				cfg.checking = true;
				var body = new FormData();
				body.append('action', 'emsfb_recover_addons');
				body.append('nonce', cfg.nonce);
				body.append('status', '1');
				body.append('scope', cfg.scope || 'runtime');
				fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body })
					.then(function (r) { return r.json(); })
					.then(function (res) {
						var d = res && res.success ? res.data : null;
						if (!d || cfg.running || cfg.done) { return; }
						var missing = d.missing || [];
						if (!missing.length) { window.efbRecoverShowDone_efb(false, cfg.block); return; }
						cfg.queue = missing;
						var miss = document.getElementById('efb-recover-missing');
						if (miss) { miss.textContent = missing.map(function (m) { return m.l; }).join(', '); }
						// The other run sends one request per add-on: a single quiet moment between two of them is not its end.
						cfg.idle = d.running ? 0 : (cfg.idle || 0) + 1;
						if (cfg.watch && cfg.idle >= 2) {
							// The other run ended and some are still missing: the reason, and Recover is the owner's.
							window.efbRecoverWatch_efb(false);
							var intro = document.getElementById('efb-recover-intro');
							var status = document.getElementById('efb-recover-status');
							var btn = document.getElementById('efb-recover-btn');
							if (intro) { intro.textContent = cfg.t.failIntro; }
							if (status) { status.textContent = (d.failed && d.failed.length) ? String(cfg.t.failed).replace('%s', d.failed.join(', ')) : ''; }
							if (btn) { btn.disabled = false; btn.removeAttribute('aria-busy'); }
						}
					})
					.catch(function () {})
					.then(function () { cfg.checking = false; });
			};
			window.efbRecoverWatch_efb = function (on) {
				var cfg = window.efbRecoverAddonsCfg_efb;
				cfg.watch = !!on;
				if (cfg.timer) { window.clearInterval(cfg.timer); cfg.timer = 0; }
				if (on) { cfg.timer = window.setInterval(window.efbRecoverCheck_efb, 5000); }
			};
			window.efbSkipAddonRecovery_efb = function (btn) {
				var cfg = window.efbRecoverAddonsCfg_efb;
				var status = document.getElementById('efb-recover-status');
				if (btn) { btn.disabled = true; }
				if (status) { status.textContent = cfg.t.skipping; }
				var body = new FormData();
				body.append('action', 'emsfb_skip_addon_recovery');
				body.append('nonce', cfg.nonce);
				fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body })
					.then(function (r) { return r.json(); })
					.then(function (res) {
						if (res && res.success) { location.reload(); return; }
						if (btn) { btn.disabled = false; }
						if (status) { status.textContent = (res && res.data && res.data.message) ? res.data.message : cfg.t.error; }
					})
					.catch(function () {
						if (btn) { btn.disabled = false; }
						if (status) { status.textContent = cfg.t.error; }
					});
			};
			if (window.efbRecoverAddonsCfg_efb.auto) {
				var efbRecoverStart_efb = function () { window.efbRecoverAddons_efb(document.getElementById('efb-recover-btn'), true); };
				if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', efbRecoverStart_efb); } else { efbRecoverStart_efb(); }
			}
			// QA r15 A2: a card in another tab, or one left open, refreshes itself (every 5 s while another run works, and
			// whenever the owner comes back to the tab).
			if (window.efbRecoverAddonsCfg_efb.watch) { window.efbRecoverWatch_efb(true); }
			if (window.addEventListener) { window.addEventListener('focus', function () { window.efbRecoverCheck_efb(); }); }
			document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') { window.efbRecoverCheck_efb(); } });
		}
		</script>
		<?php
		return ob_get_clean();
	}

	/**
	 * Show a brief transition after a synchronous repair. Reloading is required
	 * because the add-on classes were not available when PHP started this request.
	 *
	 * @param bool $public Whether this is rendered for a public form page.
	 * @return string
	 */
	public function render_addon_recovery_reload_ui_efb( $public = false ) {
		$title = $public
			? esc_html__( 'Preparing your form', 'easy-form-builder' )
			: esc_html__( 'Add-ons restored successfully', 'easy-form-builder' );
		$body = $public
			? esc_html__( 'The form is being prepared. This page will reload automatically.', 'easy-form-builder' )
			: esc_html__( 'The page will reload automatically so the restored add-ons can be activated.', 'easy-form-builder' );
		$reload = esc_html__( 'Reload now', 'easy-form-builder' );

		ob_start();
		?>
		<div class="efb efb-addon-recovery" style="max-width:640px;margin:60px auto;text-align:center;">
			<div style="border:1px solid #9bd7b5;background:#f1fff6;border-radius:14px;padding:28px 26px;color:#155d32;">
				<div style="font-size:34px;line-height:1;margin-bottom:12px;"><i class="efb bi-check2-circle"></i></div>
				<h3 class="efb" style="margin:0 0 10px;"><?php echo esc_html( $title ); ?></h3>
				<p class="efb" style="margin:0 0 14px;"><?php echo esc_html( $body ); ?></p>
				<p class="efb" style="margin:0;"><a href="" onclick="location.reload();return false;" style="color:#155d32;font-weight:600;"><?php echo esc_html( $reload ); ?></a></p>
			</div>
		</div>
		<script>window.setTimeout(function(){ window.location.reload(); }, 100);</script>
		<?php
		return ob_get_clean();
	}

	/**
	 * Safe front-end fallback when automatic recovery cannot finish. Detailed
	 * diagnostics are retained for wp-admin; visitors only see an actionable,
	 * non-sensitive availability message.
	 *
	 * @return string
	 */
	/**
	 * Safe front-end fallback when the form cannot be rendered yet.
	 *
	 * @param int $retry_after_seconds Reload the page after this many seconds.
	 *                                 Pass 0 when a reload cannot help, so the
	 *                                 visitor is not put in a refresh loop.
	 * @return string
	 */
	public function render_addon_recovery_public_error_ui_efb( $retry_after_seconds = 0 ) {
		return '<div class="efb" role="alert" style="margin:18px 0;padding:20px;border:1px solid #e3b7b7;border-radius:10px;background:#fff7f7;color:#7a2020;text-align:center;">'
			. '<strong>' . esc_html__( 'This form is temporarily unavailable.', 'easy-form-builder' ) . '</strong><br>'
			. esc_html__( 'We could not restore a required form component automatically. Please try again shortly; the site administrator can view the exact recovery error in Easy Form Builder.', 'easy-form-builder' )
			. $this->addon_reload_script_efb( $retry_after_seconds )
			. '</div>';
	}

	/**
	 * One-shot auto-reload for the "please wait" notices.
	 *
	 * The repair runs in a scheduled event, so the page that shows the notice
	 * has to come back on its own for the visitor to see the working form.
	 * Guarded so several notices on one page schedule a single reload.
	 *
	 * @param  int $seconds Delay before reloading; 0 disables the reload.
	 * @return string       Inline script, or an empty string.
	 */
	public function addon_reload_script_efb( $seconds = 0 ) {
		$seconds = (int) $seconds;
		if ( $seconds <= 0 ) {
			return '';
		}

		/* At most one automatic reload per page every five minutes, remembered for
		 * the tab: whatever the next response says, a visitor is never put in a
		 * refresh loop. Without sessionStorage the server-side queue check alone
		 * decides. */
		return '<script>(function(){if(window.efbAddonReloadScheduled){return;}'
			. 'window.efbAddonReloadScheduled=true;'
			. 'try{var k="efbAddonReload:"+location.pathname,last=+sessionStorage.getItem(k)||0;'
			. 'if(last&&Date.now()-last<300000){return;}sessionStorage.setItem(k,String(Date.now()));}catch(e){}'
			. 'window.setTimeout(function(){window.location.reload();},' . ( $seconds * 1000 ) . ');})();</script>';
	}

	/** QA r6 G3-5: a failed add-on download: a plain sentence (m), code addon_licence | addon_download_failed, detail. */
	public function addon_fail_efb($detail, $addon, $body = '') {
		$name = class_exists('\\Emsfb\\Addon_Catalog') ? \Emsfb\Addon_Catalog::name($addon) : $addon;
		$lic = (bool) preg_match('/plan_mismatch|licen[cs]e|activation|subscription|\\bplan\\b/i', $detail . ' ' . (strpos($detail, 'invalid_json') ? substr(wp_strip_all_tags((string) $body), 0, 2000) : ''));
		return array('success' => false, 'code' => $lic ? 'addon_licence' : 'addon_download_failed', 'addon' => (string) $addon, 'detail' => html_entity_decode(wp_strip_all_tags((string) $detail), ENT_QUOTES, 'UTF-8'),
			'm' => sprintf($lic
				/* translators: %s: an add-on's name (a product name) */
				? esc_html__('Your plan or activation code does not include %s yet.', 'easy-form-builder')
				/* translators: %s: an add-on's name (a product name) */
				: esc_html__('We could not download %s right now. Please try again in a few minutes, or upload the add-on .zip in Plugins.', 'easy-form-builder'), '<bdi>' . esc_html($name) . '</bdi>'));
	}

/** The add-on server's answer could not be used: the sentence with the server and a short code (invalid_json …). */
	public function server_error_efb($server, $code) {
		/* translators: 1: the add-on server's address, 2: a short error code such as invalid_json */
		return sprintf(esc_html__('Error: server (%1$s) responded with an invalid request. responded code: %2$s', 'easy-form-builder'), $server, $code);
	}

public function addon_add_efb($value) {

		// A local health check has already proved this add-on is ready. Never
		// contact the licensing/download endpoint just to rediscover that fact.
		if ( $this->is_addon_installed_locally_efb( $value ) && $this->addon_scope_files_present_efb( $value ) ) {
			return array(
				'status'  => true,
				'message' => esc_html__( 'The add-on is already installed.', 'easy-form-builder' ),
			);
		}

        if (!emsfb_is_addon_install_ready_efb()) {
            $status = emsfb_get_file_access_status_efb();
            if ($status) {
                $message = $status['error_message'] ?? $status['current_message'];
                return array('status' => false, 'message' => $message);
            } else {
                $message = esc_html__('File access status not checked yet. Please wait.', 'easy-form-builder');
                return array('status' => false, 'message' => $message);
            }
        }

		/* Putting back the files of an add-on that is on keeps working where file changes are switched off (a deployment
		 * replaces vendor/, and its forms would stay paused); a site can refuse it with WordPress' own filter
		 * file_mod_allowed (context emsfb_addon_restore). */
		if (!apply_filters('file_mod_allowed', true, 'emsfb_addon_restore')) {
			require_once EMSFB_PLUGIN_DIRECTORY . 'includes/class-Emsfb-addon-installer.php';
			return array('status' => false, 'message' => \Emsfb\Addon_Installer::refusal_text('locked', $value));
		}
        // Same normalisation as the interactive install (add_addons_Emsfb): the
        // licence row holds the bare host, and the add-on route on the server
        // does not accept a ":port" suffix at all.
        $server_name = rawurlencode($this->addon_request_host_efb($this->site_host_efb()));
        $vwp = get_bloginfo('version');
		$vwp = substr($vwp,0,3);
		$vefb = EMSFB_PLUGIN_VERSION;
        $is_persian_locale = get_locale() === 'fa_IR';
        $build_addon_url = function($base_domain) use ($server_name, $value, $vwp, $vefb) {
            return untrailingslashit($base_domain) . '/wp-json/wl/v1/addons-link/' . $server_name . '/' . $value . '/' . $vwp . '/' . $vefb . '/';
        };
		// Same endpoint order as the install handler, from the same helper.
		$addon_endpoints = $this->addon_api_domains_efb();
		$remaining_endpoints = isset($addon_endpoints['endpoints'])
			? array_values((array) $addon_endpoints['endpoints'])
			: array_filter(array($addon_endpoints['primary'], $addon_endpoints['fallback']));
		// Skip endpoints that already failed to answer in this request (see addon_unreachable_hosts_efb).
		$answering_endpoints = array();
		foreach ($remaining_endpoints as $endpoint) {
			if (empty($this->addon_unreachable_hosts_efb[untrailingslashit((string) $endpoint)])) {
				$answering_endpoints[] = $endpoint;
			}
		}
		if (empty($answering_endpoints)) {
			return array(
				'status'      => false,
				'message'     => sprintf(
					/* translators: %s: the add-on server's host name */ esc_html__('Cannot install add-ons of Easy Form Builder because the plugin is not able to connect to the %s server','easy-form-builder'),
					wp_parse_url((string) reset($remaining_endpoints), PHP_URL_HOST)
				),
				'unreachable' => true,
			);
		}
		$remaining_endpoints = $answering_endpoints;
		/* Inline repair runs inside a visitor's page load, so the wait is capped
		 * hard: one short attempt against a limited number of endpoints instead
		 * of the full ladder used when nobody is waiting on the other end. */
		$request_plan    = $this->addon_request_plan_efb($is_persian_locale);
		$request_timeout = $request_plan['timeout'];
		$remaining_endpoints = array_slice($remaining_endpoints, 0, max(1, (int) ($request_plan['max_endpoints'] ?? 3)));
		$domain = (string) array_shift($remaining_endpoints);
        $server_label = wp_parse_url($domain, PHP_URL_HOST);
        $u = $build_addon_url($domain);
		$name_space = 'emsfb_addon_' . $value;
		// QA r13 A1: an add-on that is on stays on while it is downloaded again; a failed recovery never switches it off.
		if ( (int) get_option( $name_space, 0 ) < 1 ) {
			delete_option($name_space);
		}

        $max_attempts = $request_plan['attempts'];
        $fallback_max_attempts = 1;
        $attempt = 0;
        $success = false;
        $error_message = $this->server_error_efb($domain, 'not_success');
        /* Walks the whole endpoint list rather than a single spare domain: with
         * an independent mirror in play a site can now have three places to
         * ask, and stopping at the second would leave the last one unused
         * exactly when it is needed most. */
        $switch_to_fallback = function($reason) use (&$domain, &$u, &$attempt, &$max_attempts, &$remaining_endpoints, &$server_label, $fallback_max_attempts, $build_addon_url, $value) {
            while (!empty($remaining_endpoints)) {
                $next = untrailingslashit((string) array_shift($remaining_endpoints));
                if ('' === $next || untrailingslashit($domain) === $next) {
                    continue;
                }

                $this->addon_api_mark_down_efb($domain);
                $domain = $next;
                $u = $build_addon_url($domain);
                $server_label = wp_parse_url($domain, PHP_URL_HOST);
                $attempt = 0;
                $max_attempts = $fallback_max_attempts;
                return true;
            }

            return false;
        };

        while ($attempt < $max_attempts && !$success) {
            $request_started = microtime(true);
            $request = wp_remote_get($u, ['timeout' => $request_timeout]);

            if (is_wp_error($request)) {
                $attempt++;
                $error_message = sprintf(
                    /* translators: %s: the add-on server's host name */ esc_html__('Cannot install add-ons of Easy Form Builder because the plugin is not able to connect to the %s server','easy-form-builder'),
                    $server_label
                );

                /* The whole timeout passed without an answer: asking the same host
                 * again only repeats the wait, so neither this add-on nor the rest
                 * of this request asks it again. A quick failure (refused, DNS)
                 * costs next to nothing to repeat and may be a one-off blip, so the
                 * next add-on still asks as before. */
                if ((microtime(true) - $request_started) >= max(1, $request_timeout - 1)
                    || false !== stripos((string) $request->get_error_message(), 'timed out')) {
                    $attempt = $max_attempts;
                    $this->addon_unreachable_hosts_efb[untrailingslashit($domain)] = true;
                }
                if ($attempt >= $max_attempts) {
                    if ($switch_to_fallback('remote_request_wp_error')) {
                        continue;
                    }
                    return array('status' => false, 'message' => $error_message, 'unreachable' => true);
                }
                continue;
            }

            $response_code = wp_remote_retrieve_response_code($request);

            if ($response_code != 200) {
                $attempt++;
                $error_message = $this->server_error_efb($server_label, $response_code);

                if ($attempt >= $max_attempts) {
                    if ($switch_to_fallback('remote_response_invalid_code')) {
                        continue;
                    }
                    /* 401/403/429 from an endpoint that is plainly up means
                     * something between us and it is refusing the request —
                     * typically the host's IP-reputation firewall. The raw
                     * status code tells the site owner nothing they can act
                     * on, so hand them the offline route instead. */
                    if (in_array((int) $response_code, array(401, 403, 406, 429), true)) {
                        $this->notify_admin_addon_blocked_efb($server_label, $value);
                        return array(
                            'status'  => false,
                            'message' => $this->addon_offline_hint_efb($server_label),
                            'blocked' => true,
                        );
                    }
                    return array('status' => false, 'message' => $error_message);
                }
                continue;
            }

            $body = wp_remote_retrieve_body($request);
            $data = json_decode($body);

            if (json_last_error() !== JSON_ERROR_NONE) {
                $attempt++;
				$error_message = $this->server_error_efb($server_label, 'invalid_json');

                if ($attempt >= $max_attempts) {
                    if ($switch_to_fallback('remote_response_invalid_json')) {
                        continue;
                    }
                    return array('status' => false, 'message' => $error_message);
                }
                continue;
            }
			if($data==null){
				$attempt++;
				$error_message = $this->server_error_efb($server_label, 'invalid_data');

				if ($attempt >= $max_attempts) {
                    if ($switch_to_fallback('remote_response_empty_data')) {
                        continue;
                    }
					return array('status' => false, 'message' => $error_message);
				}
				continue;
			}
			$data = $this->addon_answer_efb($data);

            if ($data->status == false) {
				if (!$is_persian_locale && isset($data->reason) && $data->reason == 'expired') {
					update_option('emsfb_addons_renew_required', time());
					set_transient('emsfb_addons_renew_backoff', 1, DAY_IN_SECONDS);
					// F21 (Bug 2): the server's link, else a link without the activation code.
					$renew_url = class_exists('\Emsfb\Renewal_Reminder') ? \Emsfb\Renewal_Reminder::answer_renew_url(isset($data->renew) ? $data->renew : '', $domain) : $domain . '/checkout';
					$error_message = esc_html__('Your Easy Form Builder Pro subscription has expired, so the Pro add-ons could not be downloaded. The plugin keeps working without them. Renew your subscription to restore all Pro features:', 'easy-form-builder') . ' ' . $renew_url;
					return array('status' => false, 'message' => $error_message, 'expired' => true);
				}
				$error_message = $this->server_error_efb($server_label, 'invalid_status');
                if ($is_persian_locale) {
                    $attempt++;
                    if ($attempt >= $max_attempts) {
                        if ($switch_to_fallback('remote_response_status_false')) {
                            continue;
                        }
                        return array('status' => false, 'message' => $error_message);
                    }
                    continue;
                }
                return array('status' => false, 'message' => $error_message);
            }

            if (version_compare(EMSFB_PLUGIN_VERSION, $data->v) == -1) {
                return array('status' => false, 'message' =>  esc_html__('The version of the add-on is not compatible with the version of the Easy Form Builder plugin.','easy-form-builder'));
            }

            if ($data->download == true) {
                $url = $this->normalize_addon_download_url_efb( isset( $data->link ) ? $data->link : '' );
                if ( is_wp_error( $url ) ) {
                    $attempt++;
                    $error_message = $url->get_error_message();
                    if ( $attempt >= $max_attempts ) {
                        if ( $switch_to_fallback( 'download_url_not_allowed' ) ) {
                            continue;
                        }
                        return array( 'status' => false, 'message' => $error_message );
                    }
                    continue;
                }

				// A directory alone is not a valid installation: updates or partial
				// copies can leave the folder present while its required bootstrap file
				// is gone. Re-extract in that case so automatic recovery truly repairs
				// missing files instead of reporting a false success.
				if (! $this->is_addon_installed_locally_efb( $value ) || ! $this->addon_scope_files_present_efb( $value )) {
					$result = $this->fun_addon_new($url, $value, isset($data->sha256) ? $data->sha256 : '');
                    if (is_wp_error($result)) {
                        if ($is_persian_locale) {
                            $attempt++;
                            $error_message = $result->get_error_message();
                            if ($attempt >= $max_attempts) {
                                if ($switch_to_fallback('download_helper_failed')) {
                                    continue;
                                }
                                return array('status' => false, 'message' => $error_message);
                            }
                            continue;
                        }
                        return array('status' => false, 'message' => $result->get_error_message());
                    }
                }
				update_option($name_space, 1);
                $success = true;
            } else {
                $attempt++;
                $error_message = $this->server_error_efb($server_label, 'download_unavailable');
                if ($attempt >= $max_attempts) {
                    if ($switch_to_fallback('download_flag_false')) {
                        continue;
                    }
                    return array('status' => false, 'message' => $error_message);
                }
            }
        }

        if ($success) {
			update_option($name_space, 1);
			$ac = get_setting_Emsfb('decoded');

			if(isset($ac->AdnSPF)==false){
				$ac->AdnSPF=0;
				$ac->AdnOF=0;
				$ac->AdnPPF=0;
				$ac->AdnATC=0;
				$ac->AdnSS=0;
				$ac->AdnCPF=0;
				$ac->AdnESZ=0;
				$ac->AdnSE=0;
				$ac->AdnWHS=0;
				$ac->AdnPAP=0;
				$ac->AdnWSP=0;
				$ac->AdnSMF=0;
				$ac->AdnPLF=0;
				$ac->AdnMSF=0;
				$ac->AdnBEF=0;
				$ac->AdnGoS=0;
				$ac->AdnHSH=0;
				$ac->AdnPDP=0;
				$ac->AdnADP=0;
			}
			$ac->{$value}=1;
			$ac->efb_version=EMSFB_PLUGIN_VERSION;
			$this->set_setting_Emsfb( $ac, $ac->emailSupporter );
			$message = /* translators: %s: the step that was completed, such as installation */ esc_html__('The %s has been successfully completed','easy-form-builder');
			$message = sprintf($message,  esc_html__('installation','easy-form-builder'));
            return array('status' => true, 'message' => $message );
        } else {
            return array('status' => false, 'message' => $error_message);
        }

}

	   public function fun_addon_new($url, $addon = '', $sha256 = ''){
		// QA3-002: one download path with the Add-ons page (staged, swapped, the opcode cache told).
		if (!class_exists('\\Emsfb\\Addon_Installer')) {
			require_once EMSFB_PLUGIN_DIRECTORY . 'includes/class-Emsfb-addon-installer.php';
		}
		return \Emsfb\Addon_Installer::download_and_install($url, $addon, $sha256);
	}

	public function download_all_addons_efb( $return_details = false ){
		$state=true;
		$details = array(
			'success'         => false,
			'attempted'       => array(),
			'installed'       => array(),
			'already_present' => array(),
			'errors'          => array(),
			'missing'         => array(),
			'renew_required'  => false,
			'deferred'        => array(),
		);
		$settings=get_setting_Emsfb();
		// QA r13 A1: every add-on of the catalogue (Addon_Catalog), not 15 keys by hand: the 21 add-ons added since
		// could never be recovered after a core update, and the owner stayed on "Finish updating".
		$addons = array();
		foreach ( $this->addon_recovery_keys_efb() as $addon_key ) {
			$addons[ $addon_key ] = isset( $settings->{$addon_key} ) ? $settings->{$addon_key} : 0;
		}
		if ( ! empty( $this->addon_recovery_priority_efb ) ) {
			$addons = array_merge( array_intersect_key( $addons, array_flip( (array) $this->addon_recovery_priority_efb ) ), $addons );
		}

		$error_messag ='';
		$renew_required = false;
		$download_message = sprintf(
			/* translators: %s: link to the WhiteStudio dashboard. */
			esc_html__( 'To fix this, sign in to your %s, download the Add-ons Handler plugin from the Downloads section, then install and activate it. After that, activate the add-ons you need from the Add-ons Handler plugin.', 'easy-form-builder' ),
			'<a href="https://whitestudio.team/login" target="_blank" rel="noopener noreferrer">' . esc_html__( 'WhiteStudio dashboard', 'easy-form-builder' ) . '</a>'
		);
		$budget     = max( 0, (int) $this->addon_recovery_budget_efb );
		$started    = microtime( true );
		$run_marked = false;
		foreach ($addons as $key => $value) {

			if($value ==1){
				// Do not make an external request for add-ons whose required local
				// files are already present. This guard protects automatic recovery,
				// the manual recovery button, and every legacy caller.
				if ( $this->is_addon_installed_locally_efb( $key ) && $this->addon_scope_files_present_efb( $key ) ) {
					$details['already_present'][] = $key;
					continue;
				}

				if ($key === 'AdnGoS') {
					$local_gs = EMSFB_PLUGIN_DIRECTORY . '/vendor/googlesheet/class-Emsfb-googlesheet.php';
					// A package without its translations (admin scope, Create/Panel recovery) is re-downloaded.
					if (file_exists($local_gs) && $this->addon_scope_files_present_efb($key)) {
						update_option('emsfb_addon_AdnGoS', 2);
						continue;
					}
				}
				// Form Security & Spam Protection is downloaded like every other add-on:
				// it is not in the plugin zip, so an update always removes it.

				// QA r14 A2: a run for one add-on (the recovery card) leaves the others for their own request.
				if ( ! empty( $this->addon_recovery_only_efb ) && ! in_array( $key, (array) $this->addon_recovery_only_efb, true ) ) {
					$details['deferred'][] = $key;
					continue;
				}
				/* Budget used up: leave the rest for the next page view or the background
				 * runner. Not once every add-on server timed out in this request: the
				 * rest then fail at once without a request, and the card lists every
				 * reason instead of a few. */
				if ( $budget > 0 && $run_marked && ( microtime( true ) - $started ) >= $budget && ! $this->addon_api_all_unreachable_efb() ) {
					$details['deferred'][] = $key;
					continue;
				}
				// Written before the first request to the add-on server, refreshed before each one.
				set_transient( self::ADDON_RECOVERY_RUN_KEY_EFB, time(), self::ADDON_RECOVERY_RUN_TTL_EFB );
				$run_marked = true;
				$details['attempted'][] = $key;
				$r =$this->addon_add_efb($key);
				if(!is_array($r) || !isset($r['status'])){
					$state=false;
					$details['errors'][ $key ] = esc_html__( 'The add-on server returned an unexpected response.', 'easy-form-builder' );
					$details['errors'][ $key ] .= '<br>' . $download_message;
					continue;
				}
				if($r['status']==false){
					$state=false;
					$details['errors'][ $key ] = isset( $r['message'] ) ? wp_strip_all_tags( (string) $r['message'] ) : esc_html__( 'The add-on could not be installed.', 'easy-form-builder' );
					$details['errors'][ $key ] .= '<br>' . $download_message;
					if(!empty($r['expired'])){
						$renew_required = true;
						continue;
					}
					$error_messag .= $r['message']."<br>";
				} else {
					$details['installed'][] = $key;
				}
			}
		}

		// The loop finished (a request that dies mid-run leaves the marker to expire).
		if ( $run_marked ) {
			delete_transient( self::ADDON_RECOVERY_RUN_KEY_EFB );
		}

		$details['renew_required'] = $renew_required;
		$health_after = $this->get_addon_local_health_efb( $settings, $this->addon_health_scope_efb );
		$details['missing'] = array_keys( $health_after['missing'] );
		// An add-on left for later is still missing, but it has not failed.
		if ( array_diff( $details['missing'], $details['deferred'] ) ) {
			$state = false;
		}

		if($renew_required){
			// Subscription expired: the add-on server refuses the downloads and
			// notifies the customer itself, so no report email is needed here.
			$details['success'] = false;
			return $return_details ? $details : false;
		}

		if($state==false){
			update_option('emsfb_addons_dl_failures', (int) get_option('emsfb_addons_dl_failures', 0) + 1);
			set_transient('emsfb_addons_dl_backoff', 1, DAY_IN_SECONDS);
		}

		if($state==false){
			/* The background recovery runner suppresses this report while it still
			 * has retries left, so the site owner gets one precise email after the
			 * last attempt instead of one per attempt. */
			if($this->suppress_addon_report_efb){
				return $return_details ? $details : false;
			}

			/* One report per failure, not one per attempt or per retry cycle: the
			 * same add-ons failing again within a day is not news to the owner. */
			$report_signature = md5(implode(',', $details['missing']) . '|' . implode(',', array_keys($details['errors'])));
			if(get_transient('emsfb_addons_report_sent') === $report_signature){
				return $return_details ? $details : false;
			}

			$to = isset($settings->emailSupporter) ? $settings->emailSupporter : null;
			if($to==null){$to = get_option('admin_email');}

			if($to==null || $to=="null" || $to=="") return $return_details ? $details : false;
			$sub = esc_html__('Report problem','easy-form-builder') .' ['. esc_html__('Easy Form Builder','easy-form-builder').']';
			$m = $this->build_addon_recovery_report_efb($details, $error_messag);

			if(emsfb_is_email_sending_enabled_efb($settings)) {
				$this->send_email_state_new($to ,$sub ,$m,0,"addonsDlProblem",'null','null');
				set_transient('emsfb_addons_report_sent', $report_signature, DAY_IN_SECONDS);
			}
			return $return_details ? $details : false;
		}

		if ( ! empty( $details['deferred'] ) ) {
			// Nothing failed, the budget ran out: no backoff and no report, the next run carries on.
			return $return_details ? $details : false;
		}

			delete_option('emsfb_addons_renew_required');
			delete_transient('emsfb_addons_renew_backoff');
			delete_option('emsfb_addons_dl_failures');
			delete_transient('emsfb_addons_dl_backoff');
			delete_transient('emsfb_addons_report_sent');

            return true;

	}

	/* ================================================================
	 * Background add-on recovery
	 *
	 * A visitor request must never wait on the add-on server. The public
	 * runtime only *queues* a recovery here; the work itself happens in a
	 * WP-Cron event, which core spawns through a non-blocking loopback so
	 * the page that queued it is not delayed.
	 * ============================================================= */

	/** Cron hook name for the background recovery runner. */
	const ADDON_RECOVERY_EVENT_EFB = 'emsfb_addon_recovery_event';

	/** Minutes to wait before each attempt: immediate, then backs off. */
	const ADDON_RECOVERY_DELAYS_EFB = array(0, 15, 120);

	/**
	 * Transient marking a download run in progress, see addon_recovery_run_state_efb().
	 * Holds the time it was last refreshed.
	 */
	const ADDON_RECOVERY_RUN_KEY_EFB = 'emsfb_addon_recovery_running';

	/**
	 * Seconds the run marker outlives a request that died mid-run (PHP, FPM
	 * or proxy time limit, fatal error). Automatic recovery waits that long
	 * before it tries again; the Recover button does not.
	 */
	const ADDON_RECOVERY_RUN_TTL_EFB = 600;

	/** A marker refreshed within this many seconds belongs to a run that is still going. */
	const ADDON_RECOVERY_RUN_LIVE_EFB = 90;

	/**
	 * Download budgets, in seconds, for runs someone is waiting on. Once a
	 * run has used its budget the remaining add-ons are left for the next page
	 * view (or the background runner) instead of holding the request; one
	 * add-on is always tried, so every run makes progress.
	 * Page: Create, Panel and Add-ons. Manual: the Recover button, kept well
	 * under the 60-second limit common proxies put on one request. Visitor: a
	 * form on a site without a working cron.
	 */
	const ADDON_RECOVERY_BUDGET_PAGE_EFB    = 20;
	const ADDON_RECOVERY_BUDGET_MANUAL_EFB  = 30;
	const ADDON_RECOVERY_BUDGET_VISITOR_EFB = 5;

	/**
	 * Can a scheduled event actually be relied on to run?
	 *
	 * Without WP-Cron the background runner may never fire, which would leave a
	 * form showing the update notice forever. WP-Cron spawning on page loads is
	 * the normal case; when it is switched off, a real server cron may still be
	 * calling wp-cron.php, so this observes whether our own event has run
	 * recently rather than assuming either way.
	 *
	 * @return bool
	 */
	public function is_cron_available_efb(){
		if(!$this->wp_cron_disabled_efb()){
			return true; // Core spawns pending events on ordinary requests.
		}

		// WP-Cron is off: only trust it if a server cron proved it works.
		$last = (int) get_option('emsfb_cron_last_run', 0);
		return $last > 0 && (time() - $last) < DAY_IN_SECONDS;
	}

	/**
	 * Whether WP-Cron spawning is switched off on this site.
	 *
	 * Split out from is_cron_available_efb() so the decision above can be
	 * exercised in both states: DISABLE_WP_CRON is a constant and cannot be
	 * changed once the process has started.
	 *
	 * @return bool
	 */
	protected function wp_cron_disabled_efb(){
		return defined('DISABLE_WP_CRON') && DISABLE_WP_CRON;
	}


	/**
	 * Dedicated add-on API and archive host for Persian sites.
	 *
	 * @var string
	 */
	const EMSFB_ADDON_IR_DOMAIN = 'https://easyformbuilder.ir';

	/**
	 * How long a "this domain did not answer" verdict is trusted.
	 *
	 * Retained for backwards compatibility with existing helper callers. It is
	 * used only to remember a temporary endpoint failure while the Persian
	 * add-on flow switches from Whitestudio to Easy Form Builder.
	 *
	 * Spelled out rather than written as HOUR_IN_SECONDS: a class constant is
	 * resolved the moment the class is touched, and a harness that loads this
	 * file without WordPress has no such constant - a fatal, not a skip.
	 */
	const EMSFB_ADDON_DOWN_TTL = 3600;

	/**
	 * Ordered endpoints for the add-on API.
	 *
	 * Whitestudio for everyone, plus easyformbuilder.ir on Persian sites.
	 *
	 * A third, independent mirror was built and then removed: every shared host
	 * evaluated for it sits behind an IP-reputation firewall of its own, so the
	 * mirror reproduced the same failure at a new address. When no endpoint
	 * answers, the caller now surfaces that to the administrator instead, and
	 * the offline Add-ons Handler plugin covers the case entirely.
	 *
	 * Both add-on call sites (the install handler and the background recovery)
	 * go through here so they cannot disagree about which endpoint is live.
	 *
	 * 'primary' and 'fallback' are kept alongside the ordered list purely so
	 * older callers keep working; new code should read 'endpoints'.
	 *
	 * @return array{endpoints:string[], primary:string, fallback:string, is_persian:bool, mirror_skipped:bool}
	 */
	public function addon_api_domains_efb() {
		$is_persian = ( get_locale() === 'fa_IR' );
		$endpoints  = array( untrailingslashit( EMSFB_SERVER_URL ) );

		if ( $is_persian ) {
			$endpoints[] = untrailingslashit( self::EMSFB_ADDON_IR_DOMAIN );
		}

		// A domain already proven dead within the TTL is moved to the back
		// rather than dropped: if every endpoint is marked down we still need
		// something to try.
		$live = array();
		$down = array();
		foreach ( array_values( array_unique( $endpoints ) ) as $index => $endpoint ) {
			if ( 0 !== $index && get_transient( $this->addon_api_down_key_efb( $endpoint ) ) ) {
				$down[] = $endpoint;
				continue;
			}
			$live[] = $endpoint;
		}
		$ordered = array_merge( $live, $down );

		return array(
			'endpoints'      => $ordered,
			'primary'        => $ordered[0],
			'fallback'       => isset( $ordered[1] ) ? $ordered[1] : '',
			'is_persian'     => $is_persian,
			'mirror_skipped' => ! empty( $down ),
		);
	}

	/**
	 * The add-on server's decoded answer with its plain fields only: every field the plugin reads is text, a number or
	 * true / false, so a field of another type counts as missing.
	 *
	 * @param  mixed $data json_decode() of the answer.
	 * @return object With at least status, v and download.
	 */
	public function addon_answer_efb( $data ) {
		$data = is_object( $data ) ? array_filter( get_object_vars( $data ), 'is_scalar' ) : array();
		return (object) ( $data + array( 'status' => false, 'v' => '', 'download' => false ) );
	}

	/**
	 * Validate an add-on archive URL without changing its provider.
	 *
	 * The allow-list is enforced for every locale, not just fa_IR. It used to
	 * be Persian-only, which was survivable while a single hardcoded domain
	 * answered every request; now that the endpoint list has more than one
	 * host, an unchecked "link" from any of them would be an open redirect
	 * into fun_addon_new() — i.e. arbitrary archive download and extraction.
	 *
	 * The answer's link is used over https only, without a sign-in part or another port. The address this site itself
	 * sets as its add-on server (EMSFB_SERVER_URL, a test server) is taken as it is.
	 *
	 * @param  string $url      Archive URL supplied by the add-on API.
	 * @param  bool   $any_path A redirect's target: its path need not end in .zip.
	 * @return string|WP_Error
	 */
	public function normalize_addon_download_url_efb( $url, $any_path = false ) {
		$url = is_string( $url ) ? esc_url_raw( $url ) : '';
		if ( '' === $url ) {
			return new \WP_Error(
				'emsfb_addon_download_url_missing',
				esc_html__( 'The add-on server did not provide a download URL.', 'easy-form-builder' )
			);
		}

		$parts  = wp_parse_url( $url );
		$parts  = is_array( $parts ) ? $parts : array();
		$host   = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
		$path   = isset( $parts['path'] ) ? (string) $parts['path'] : '';
		$own    = 0 === strpos( $url, untrailingslashit( EMSFB_SERVER_URL ) . '/' );

		if (
			! ( $own || (
				in_array( $host, $this->addon_download_allowed_hosts_efb(), true )
				&& in_array( strtolower( isset( $parts['scheme'] ) ? $parts['scheme'] : '' ), array( 'https', 'http' ), true )
				&& ! isset( $parts['user'] ) && ! isset( $parts['pass'] )
				&& ( ! isset( $parts['port'] ) || 443 === $parts['port'] )
			) )
			|| '/' !== substr( $path, 0, 1 )
			|| ( ! $any_path && ! preg_match( '/\.zip$/i', $path ) )
		) {
			return new \WP_Error(
				'emsfb_addon_download_host_not_allowed',
				esc_html__( 'The add-on download URL is not an approved Easy Form Builder source.', 'easy-form-builder' )
			);
		}

		return $own ? $url : set_url_scheme( $url, 'https' );
	}

	/**
	 * The offline route out of an unreachable download server.
	 *
	 * Some hosts sit behind an IP-reputation firewall that answers 403 to
	 * perfectly ordinary server-to-server requests, and the site owner can
	 * neither see it nor appeal it. Rather than leaving them with a bare
	 * "responded code: 403", point them at the Add-ons Handler plugin, which
	 * carries the archives inside itself and needs no network.
	 *
	 * @param  string $server_label Host that refused, for context.
	 * @return string HTML-safe message.
	 */
	public function addon_offline_hint_efb( $server_label = '' ) {
		$server_label = $server_label !== '' ? $server_label : wp_parse_url( EMSFB_SERVER_URL, PHP_URL_HOST );

		$message = sprintf(
			/* translators: 1: download server host name, 2: sign-in URL */
			esc_html__( 'Your server could not reach %1$s, so the add-on could not be downloaded. This is almost always a firewall on your hosting blocking the outgoing request, not a problem with your licence. To install add-ons without any download at all, sign in at %2$s and download the Easy Form Builder Add-ons Handler plugin, then install it like any other plugin. It contains every add-on your licence covers.', 'easy-form-builder' ),
			esc_html( (string) $server_label ),
			esc_url( EMSFB_SERVER_URL . '/login' )
		);

		// Only worth saying when we can actually name the address; telling
		// someone to "give your host this address: unknown" helps nobody.
		$outgoing_ip = $this->outgoing_ip_hint_efb();
		if ( '' !== $outgoing_ip ) {
			$message .= ' ' . sprintf(
				/* translators: %s: this site's outgoing IP address */
				esc_html__( 'If you would rather fix the connection, ask your hosting provider why outgoing requests from %s are being blocked.', 'easy-form-builder' ),
				esc_html( $outgoing_ip )
			);
		}

		return $message;
	}

	/**
	 * This site's outgoing address, as the blocking side would see it.
	 *
	 * Support tickets stall for days without it, because the address a host
	 * blocks is the outgoing one, which the site owner usually cannot name.
	 * Server-reported values are used as-is; nothing is fetched, so this stays
	 * safe to call while rendering a page.
	 *
	 * @return string
	 */
	public function outgoing_ip_hint_efb() {
		$cached = get_transient( 'emsfb_outgoing_ip_hint' );
		if ( is_string( $cached ) && '' !== $cached ) {
			return 'none' === $cached ? '' : $cached;
		}

		$ip = '';
		foreach ( array( 'SERVER_ADDR', 'LOCAL_ADDR' ) as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				$candidate = sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
				if ( filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
					$ip = $candidate;
					break;
				}
			}
		}

		// An empty result is cached too: the server either reports an address
		// or it does not, and re-deriving it on every page view buys nothing.
		set_transient( 'emsfb_outgoing_ip_hint', '' !== $ip ? $ip : 'none', DAY_IN_SECONDS );

		return $ip;
	}

	/**
	 * Tell the site owner once that add-on downloads are being blocked.
	 *
	 * Rate limited to one message per day: the failure repeats on every
	 * retry, and a mailbox full of identical warnings gets filtered out
	 * exactly when it matters.
	 *
	 * @param  string $server_label Host that refused.
	 * @param  string $addon_key    Add-on that could not be installed.
	 * @return bool                 Whether a message was sent.
	 */
	public function notify_admin_addon_blocked_efb( $server_label = '', $addon_key = '' ) {
		if ( get_transient( 'emsfb_addon_blocked_notice_sent' ) ) {
			return false;
		}
		set_transient( 'emsfb_addon_blocked_notice_sent', 1, DAY_IN_SECONDS );

		$settings = get_setting_Emsfb( 'decoded' );
		if ( function_exists( 'emsfb_is_email_sending_enabled_efb' ) && ! emsfb_is_email_sending_enabled_efb( $settings ) ) {
			return false;
		}

		$to = is_object( $settings ) && ! empty( $settings->emailSupporter ) ? $settings->emailSupporter : get_option( 'admin_email' );
		if ( empty( $to ) ) {
			return false;
		}

		$subject = esc_html__( 'Easy Form Builder: add-on downloads are being blocked', 'easy-form-builder' );
		$body    = '<p>' . $this->addon_offline_hint_efb( $server_label ) . '</p>';
		if ( '' !== $addon_key ) {
			// get_addon_recovery_label_efb() is the plugin's only add-on name
			// map. This used to call a get_addon_display_names_efb() that has
			// never existed, so the first 401/403/406/429 from a download
			// server ended the install request in a fatal: the visitor saw
			// "something went wrong, Code:500" instead of the offline route
			// hint, and the once-a-day transient above was already set, so the
			// next attempt looked fine and the failure read as intermittent.
			$name  = $this->get_addon_recovery_label_efb( $addon_key );
			$body .= '<p>' . sprintf(
				/* translators: %s: add-on name */
				esc_html__( 'Add-on affected: %s', 'easy-form-builder' ),
				esc_html( $name )
			) . '</p>';
		}

		return (bool) wp_mail( $to, $subject, $body, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/**
	 * Hosts an add-on archive may be downloaded from.
	 *
	 * Derived from the endpoint list rather than hardcoded, so a mirror can
	 * never be reachable for the API but rejected for its own archives.
	 *
	 * @return string[] Lowercased hosts, each with and without a www prefix.
	 */
	public function addon_download_allowed_hosts_efb() {
		$hosts = array();

		$domains   = $this->addon_api_domains_efb();
		$candidates = isset( $domains['endpoints'] ) ? (array) $domains['endpoints'] : array();
		// The Iranian domain stays listed even for non-Persian locales: an
		// archive link can legitimately point there for a site that switched
		// locale after installing.
		$candidates[] = self::EMSFB_ADDON_IR_DOMAIN;
		$candidates[] = EMSFB_SERVER_URL;

		foreach ( $candidates as $candidate ) {
			$host = strtolower( (string) wp_parse_url( (string) $candidate, PHP_URL_HOST ) );
			if ( '' === $host ) {
				continue;
			}
			$hosts[] = $host;
			$hosts[] = 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : 'www.' . $host;
		}

		return array_values( array_unique( array_filter( $hosts ) ) );
	}

	/**
	 * Transient key holding the "did not answer" verdict for one domain.
	 *
	 * @param  string $domain
	 * @return string
	 */
	public function addon_api_down_key_efb( $domain ) {
		return 'emsfb_addon_api_down_' . md5( untrailingslashit( (string) $domain ) );
	}

	/**
	 * Record that a domain failed to answer, so the next run can skip it.
	 *
	 * Any endpoint except the first one may be demoted. The first is never
	 * marked down: with every endpoint demoted the plugin would have nowhere
	 * left to ask, and a primary that is genuinely failing is better retried
	 * than removed.
	 *
	 * @param  string $domain
	 * @return void
	 */
	public function addon_api_mark_down_efb( $domain ) {
		$domain = untrailingslashit( (string) $domain );
		if ( '' === $domain || untrailingslashit( EMSFB_SERVER_URL ) === $domain ) {
			return;
		}
		set_transient( $this->addon_api_down_key_efb( $domain ), 'down', self::EMSFB_ADDON_DOWN_TTL );
	}

	/**
	 * Has every add-on API endpoint timed out during this request?
	 *
	 * Then addon_add_efb() answers each further add-on at once, without a
	 * request (see addon_unreachable_hosts_efb).
	 *
	 * @return bool
	 */
	public function addon_api_all_unreachable_efb() {
		if ( empty( $this->addon_unreachable_hosts_efb ) ) {
			return false;
		}
		$domains   = $this->addon_api_domains_efb();
		$endpoints = isset( $domains['endpoints'] ) ? (array) $domains['endpoints'] : array();
		foreach ( $endpoints as $endpoint ) {
			if ( empty( $this->addon_unreachable_hosts_efb[ untrailingslashit( (string) $endpoint ) ] ) ) {
				return false;
			}
		}
		return ! empty( $endpoints );
	}
	/**
	 * Timeout and attempt budget for one add-on download.
	 *
	 * Isolated because it is the arithmetic that decides how long a visitor can
	 * be held: inline repairs get one short attempt, background repairs get the
	 * full retry ladder.
	 *
	 * max_endpoints is the ceiling that keeps this honest now that the list can
	 * hold three hosts: without it an inline repair would multiply its timeout
	 * by the number of endpoints and hold a visitor for the better part of
	 * half a minute. Background repairs have nobody waiting, so they may walk
	 * the whole list.
	 *
	 * @param  bool $is_persian_locale Persian sites retry against a fallback domain.
	 * @return array{timeout:int, attempts:int, max_endpoints:int}
	 */
	public function addon_request_plan_efb($is_persian_locale = false){
		if($this->addon_inline_mode_efb){
			return array(
				'timeout'       => min(5, max(3, (int) $this->addon_request_timeout_efb)),
				'attempts'      => 1,
				'max_endpoints' => 2,
			);
		}

		return array(
			'timeout'       => max(3, (int) $this->addon_request_timeout_efb),
			'attempts'      => $is_persian_locale ? 3 : 1,
			'max_endpoints' => 3,
		);
	}

	/**
	 * Timeout, in seconds, for one add-on download request.
	 * Lowered while repairing inline so a visitor is never held for long.
	 *
	 * @var int
	 */
	public $addon_request_timeout_efb = 15;

	/**
	 * Repairing inside a visitor request: one attempt per add-on, no retries.
	 *
	 * @var bool
	 */
	public $addon_inline_mode_efb = false;

	/**
	 * Download budget, in seconds, of the current run; 0 = none.
	 * Set by recover_missing_addons_efb() for the run it starts (see the
	 * ADDON_RECOVERY_BUDGET_* constants). The background runner has nobody
	 * waiting on it and keeps 0.
	 *
	 * @var int
	 */
	public $addon_recovery_budget_efb = 0;

	/**
	 * Add-on keys the current run installs first: the add-ons the visitor's
	 * form needs, so its short budget is spent on them. Empty = settings order.
	 *
	 * @var string[]
	 */
	public $addon_recovery_priority_efb = array();

	/**
	 * QA r14 A2: the only add-ons the current run downloads (the recovery card asks for one add-on per request, so the
	 * owner sees "3 of 11 restored" and no request waits on more than one add-on). The others are left for later
	 * (deferred), never counted as failed. Empty = every missing add-on.
	 *
	 * @var string[]
	 */
	public $addon_recovery_only_efb = array();

	/**
	 * Add-on API endpoints that did not answer during this request.
	 *
	 * A host that accepts the connection and never replies used to cost the
	 * full timeout once per add-on, three minutes for twelve add-ons. Once it
	 * has timed out, the rest of the request skips it (another endpoint is
	 * still tried); the next request asks it again. A quick failure (refused,
	 * DNS) is not recorded here: asking again costs next to nothing.
	 *
	 * @var array<string, bool>
	 */
	public $addon_unreachable_hosts_efb = array();

	/**
	 * Queue a background add-on recovery.
	 *
	 * Safe to call from a public request: it performs no network, filesystem
	 * or mail work, and is rate limited so a burst of concurrent visitors
	 * schedules a single job.
	 *
	 * @param  array $context Diagnostic context (form_id, addon, source).
	 * @return array          ['queued' => bool, 'reason' => string]
	 */
	public function queue_addon_recovery_efb($context = array()){
		// A previous run already exhausted its attempts; wait out the backoff
		// instead of hammering the server on every page view. This transient
		// was written before but never read, so recovery retried endlessly.
		if(get_transient('emsfb_addons_dl_backoff')){
			return array('queued' => false, 'reason' => 'backoff');
		}

		if(get_transient('emsfb_addons_renew_backoff')){
			return array('queued' => false, 'reason' => 'renew_backoff');
		}

		/* The counter is a ceiling *within* the backoff window, not a permanent
		 * give-up. Once the day-long backoff above has expired, a site whose host
		 * or network has since been fixed gets a fresh set of attempts instead of
		 * staying broken until an administrator happens to log in. */
		if((int) get_option('emsfb_addons_dl_failures', 0) >= 3){
			delete_option('emsfb_addons_dl_failures');
		}

		// One job per 5 minutes, however many visitors hit the form.
		if(get_transient('emsfb_addon_recovery_lock')){
			return array('queued' => false, 'reason' => 'already_queued');
		}

		if(!function_exists('wp_schedule_single_event')){
			return array('queued' => false, 'reason' => 'cron_unavailable');
		}

		// Scheduling an event nothing will ever execute would leave the caller
		// promising a repair that cannot happen, and any auto-reload built on
		// that promise would loop the visitor forever.
		if(!$this->is_cron_available_efb()){
			return array('queued' => false, 'reason' => 'cron_unavailable');
		}

		set_transient('emsfb_addon_recovery_lock', 1, 5 * MINUTE_IN_SECONDS);

		$context = is_array($context) ? $context : array();
		$context['attempt']    = 0;
		$context['queued_at']  = time();
		$context['cron_disabled'] = defined('DISABLE_WP_CRON') && DISABLE_WP_CRON;
		$context['queued_url'] = isset($_SERVER['REQUEST_URI'])
			? esc_url_raw(home_url(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI']))))
			: home_url();

		// The rich context lives in the option, not in the cron arguments: WP-Cron
		// detects duplicate events by hook + arguments, and a timestamp or URL in
		// there would make every event unique and defeat that protection.
		update_option('emsfb_addon_recovery_pending', $context, false);
		wp_schedule_single_event(time() + 5, self::ADDON_RECOVERY_EVENT_EFB, array(array('attempt' => 0)));

		return array('queued' => true, 'reason' => 'scheduled');
	}

	/**
	 * Cron callback: try to repair the installation, then escalate.
	 *
	 * Retries on its own schedule and only reports to the site owner once
	 * every attempt has been used, so a transient network problem is fixed
	 * silently and a real problem is explained precisely.
	 *
	 * @param array $context Context handed over by queue_addon_recovery_efb().
	 */
	public function run_addon_recovery_event_efb($context = array()){
		/* Proof that scheduled events really execute on this site. is_cron_available_efb()
		 * reads it to decide whether deferring is safe when WP-Cron is switched off. */
		update_option('emsfb_cron_last_run', time(), false);

		$context = is_array($context) ? $context : array();
		$attempt = isset($context['attempt']) ? (int) $context['attempt'] : 0;
		$last    = $attempt >= (count(self::ADDON_RECOVERY_DELAYS_EFB) - 1);

		// Nothing to do: the files came back by other means (a manual recovery
		// or a re-install) while this job was waiting in the queue.
		$health = $this->get_addon_local_health_efb();
		if(empty($health['missing'])){
			$this->clear_addon_recovery_state_efb();
			return;
		}

		/* An admin page view or the Recover button is downloading right now.
		 * Running alongside it would extract the same archives twice; look again
		 * once it has had time to finish. This does not use up an attempt. */
		if('active' === $this->addon_recovery_run_state_efb()){
			set_transient('emsfb_addon_recovery_lock', 1, 7 * MINUTE_IN_SECONDS);
			wp_schedule_single_event(time() + (2 * MINUTE_IN_SECONDS), self::ADDON_RECOVERY_EVENT_EFB, array(array('attempt' => $attempt)));
			return;
		}

		// Suppress the report until the final attempt. Reset in finally so a fatal
		// inside the downloader cannot leave reporting muted for later runs.
		$this->suppress_addon_report_efb = !$last;
		try {
			$details = $this->download_all_addons_efb(true);
		} finally {
			$this->suppress_addon_report_efb = false;
		}

		$missing_after = $this->get_addon_local_health_efb();
		if(empty($missing_after['missing'])){
			$this->clear_addon_recovery_state_efb();
			return;
		}

		if($last){
			// download_all_addons_efb() has already emailed the detailed report.
			delete_transient('emsfb_addon_recovery_lock');
			update_option('emsfb_addon_recovery_result', is_array($details) ? $details : array(), false);
			return;
		}

		$next = $attempt + 1;
		$delay = self::ADDON_RECOVERY_DELAYS_EFB[$next] * MINUTE_IN_SECONDS;

		$pending = get_option('emsfb_addon_recovery_pending', array());
		$pending = is_array($pending) ? $pending : array();
		$pending['attempt'] = $next;

		// Keep the lock alive across the wait so page views do not queue a
		// duplicate job while this one is still retrying.
		set_transient('emsfb_addon_recovery_lock', 1, $delay + (5 * MINUTE_IN_SECONDS));
		update_option('emsfb_addon_recovery_pending', $pending, false);
		wp_schedule_single_event(time() + $delay, self::ADDON_RECOVERY_EVENT_EFB, array(array('attempt' => $next)));
	}

	/**
	 * Is an add-on download run going on in another request?
	 *
	 * download_all_addons_efb() writes the marker before its first request to
	 * the add-on server, refreshes it before each further add-on and removes it
	 * when its loop ends. A marker that is no longer refreshed belongs to a
	 * request that died mid-run; until its TTL runs out it stands in for the
	 * backoff that request never got to store, so automatic recovery does not
	 * start the same wait again on every admin page view.
	 *
	 * @return string 'none', 'active' (refreshed recently) or 'stale'.
	 */
	public function addon_recovery_run_state_efb(){
		$beat = get_transient(self::ADDON_RECOVERY_RUN_KEY_EFB);
		if(false === $beat){
			return 'none';
		}
		// Anything but a recent time (garbage, or a clock far ahead) counts as stale, so it never locks out the Recover button.
		$age = time() - (int) $beat;
		return ($age > -self::ADDON_RECOVERY_RUN_LIVE_EFB && $age < self::ADDON_RECOVERY_RUN_LIVE_EFB) ? 'active' : 'stale';
	}

	/** Clear every flag the recovery cycle sets once the files are healthy. */
	public function clear_addon_recovery_state_efb(){
		delete_transient('emsfb_addon_recovery_lock');
		delete_transient('emsfb_addons_dl_backoff');
		delete_transient('emsfb_addons_report_sent');
		delete_option('emsfb_addons_dl_failures');
		delete_option('emsfb_addon_recovery_pending');
	}

	/**
	 * Build the diagnostic report emailed to the site owner.
	 *
	 * Says what is missing, what was tried, what the server or host answered,
	 * and what to do next — a generic "report problem" line leaves the owner
	 * with no way to act.
	 *
	 * @param  array  $details  Result array from download_all_addons_efb(true).
	 * @param  string $fallback Last error message seen during the run.
	 * @return string           HTML email body.
	 */
	public function build_addon_recovery_report_efb($details, $fallback = ''){
		$details = is_array($details) ? $details : array();
		$missing = isset($details['missing']) && is_array($details['missing']) ? $details['missing'] : array();
		$errors  = isset($details['errors'])  && is_array($details['errors'])  ? $details['errors']  : array();

		$rows = '';
		foreach($missing as $key){
			$name   = $this->get_addon_recovery_label_efb($key);
			$reason = isset($errors[$key]) ? $errors[$key] : $fallback;
			if($reason === '' || $reason === null){
				$reason = esc_html__('No response was recorded for this add-on.', 'easy-form-builder');
			}
			$rows .= '<tr><td style="padding:6px 10px;border:1px solid #ddd;"><strong>' . esc_html($name) . '</strong><br><small>' . esc_html($key) . '</small></td>'
				. '<td style="padding:6px 10px;border:1px solid #ddd;">' . $this->kses_addon_recovery_error_efb($reason) . '</td></tr>';
		}

		if($rows === ''){
			$rows = '<tr><td colspan="2" style="padding:6px 10px;border:1px solid #ddd;">'
				. esc_html(wp_strip_all_tags((string) $fallback)) . '</td></tr>';
		}

		$access  = function_exists('emsfb_get_file_access_status_efb') ? emsfb_get_file_access_status_efb() : null;
		$fs_ok   = is_array($access) && !empty($access['status']);
		$fs_note = $fs_ok
			? esc_html__('Writable', 'easy-form-builder')
			: esc_html__('Not writable — the add-on folder cannot be created or extracted into.', 'easy-form-builder');

		$blocked = (defined('WP_HTTP_BLOCK_EXTERNAL') && WP_HTTP_BLOCK_EXTERNAL)
			? esc_html__('Blocked by WP_HTTP_BLOCK_EXTERNAL — outgoing requests are disabled on this site.', 'easy-form-builder')
			: esc_html__('Allowed', 'easy-form-builder');

		$pending = get_option('emsfb_addon_recovery_pending', array());
		$origin  = is_array($pending) && !empty($pending['queued_url']) ? $pending['queued_url'] : home_url();
		$form_id = is_array($pending) && !empty($pending['form_id']) ? (int) $pending['form_id'] : 0;

		/* With WP-Cron switched off, the background retries only run if a real
		 * server cron calls wp-cron.php. Saying so turns "it never recovered"
		 * into something the site owner can actually check. */
		$cron_note = (is_array($pending) && !empty($pending['cron_disabled']))
			? esc_html__('DISABLE_WP_CRON is on — background retries only run if a server cron task calls wp-cron.php.', 'easy-form-builder')
			: esc_html__('Enabled', 'easy-form-builder');

		$facts = array(
			esc_html__('Site', 'easy-form-builder')            => get_bloginfo('name') . ' — ' . home_url(),
			esc_html__('Page that needed it', 'easy-form-builder') => $origin,
			esc_html__('Form', 'easy-form-builder')            => $form_id > 0 ? '#' . $form_id : '—',
			esc_html__('Plugin version', 'easy-form-builder')  => defined('EMSFB_PLUGIN_VERSION') ? EMSFB_PLUGIN_VERSION : '—',
			esc_html__('WordPress', 'easy-form-builder')       => get_bloginfo('version'),
			'PHP'                                              => PHP_VERSION,
			esc_html__('Add-on folder', 'easy-form-builder')   => $fs_note,
			esc_html__('Outgoing requests', 'easy-form-builder') => $blocked,
			esc_html__('WP-Cron', 'easy-form-builder')         => $cron_note,
			esc_html__('Attempts made', 'easy-form-builder')   => (string) count(self::ADDON_RECOVERY_DELAYS_EFB),
		);

		$fact_rows = '';
		foreach($facts as $label => $value){
			$fact_rows .= '<tr><td style="padding:4px 10px;border:1px solid #ddd;width:38%;">' . esc_html($label) . '</td>'
				. '<td style="padding:4px 10px;border:1px solid #ddd;">' . esc_html(wp_strip_all_tags((string) $value)) . '</td></tr>';
		}

		$admin_url = admin_url('admin.php?page=Emsfb');

		return '<div style="font-family:Arial,sans-serif;font-size:14px;line-height:1.7;">'
			. '<p>' . esc_html__('Easy Form Builder could not reinstall its add-on files automatically. Forms that rely on those add-ons are showing a temporary message to visitors until this is resolved.', 'easy-form-builder') . '</p>'

			. '<h3 style="margin:18px 0 6px;">' . esc_html__('What is missing', 'easy-form-builder') . '</h3>'
			. '<table style="border-collapse:collapse;width:100%;">' . $rows . '</table>'

			. '<h3 style="margin:18px 0 6px;">' . esc_html__('Diagnostics', 'easy-form-builder') . '</h3>'
			. '<table style="border-collapse:collapse;width:100%;">' . $fact_rows . '</table>'

			. '<h3 style="margin:18px 0 6px;">' . esc_html__('What to do next', 'easy-form-builder') . '</h3>'
			. '<ol>'
			. '<li>' . esc_html__('Open Easy Form Builder in your dashboard and use the Recover add-ons button.', 'easy-form-builder') . ' <a href="' . esc_url($admin_url) . '">' . esc_html($admin_url) . '</a></li>'
			. '<li>' . esc_html__('If the add-on folder is not writable, ask your host to allow writing to the plugin folder.', 'easy-form-builder') . '</li>'
			. '<li>' . esc_html__('If outgoing requests are blocked, ask your host to allow connections to the Easy Form Builder update server.', 'easy-form-builder') . '</li>'
			/* translators: Premium and Agency are the names of the paid Easy Form Builder plans */
			. '<li>' . esc_html__('Some add-ons are only available on the Premium or Agency plans. If your subscription has expired, renew it to get those add-ons back.', 'easy-form-builder') . '</li>'
			. '</ol>'

			. '<p><a href="https://whitestudio.team/support/" target="_blank">' . esc_html__('Please kindly report the following issue to the Easy Form Builder team.', 'easy-form-builder') . '</a></p>'
			. '<p>' . esc_html__('Easy Form Builder', 'easy-form-builder') . '</p>'
			. '<p><a href="' . esc_url(home_url()) . '" target="_blank">' . esc_html__('Sent by:', 'easy-form-builder') . ' ' . esc_html(get_bloginfo('name')) . '</a></p>'
			. '</div>';
	}

	/**
	 * Public "we are updating" placeholder shown in place of a form whose
	 * add-on files are missing. Reuses the existing wait-message string so no
	 * new translatable phrase is introduced.
	 *
	 * @return string HTML.
	 */
	public function addon_wait_message_public_efb($retry_after_seconds = 25){
		return "<div id='body_efb' class='efb card-public row pb-3 efb px-2' style='color: #9F6000; background-color: #FEEFB3; padding: 5px 10px;'>"
			. "<div class='efb text-center my-5'><h2 style='text-align: center;'></h2>"
			. "<h3 class='efb warning text-center text-darkb fs-4'>"
			. esc_html__('We have made some updates. Please wait a few minutes before trying again.', 'easy-form-builder')
			. "</h3><p class='efb fs-5 text-center my-1 text-pinkEfb' style='text-align: center;'><p>"
			. $this->addon_reload_script_efb($retry_after_seconds)
			. "</div></div>";
	}

	public function efb_sentence_forms(){
		$r =[
			/* translators: Lead-in sentence used when advertising one of the plugin's free features */
			"s_t" => esc_html__('One of the free features','easy-form-builder'),

		];
		// PUB-03 (B5 → B7 hand-off): the ready-made templates' texts (forms-efb.js efbTplT()), on the Create screen only.
		if (!function_exists('emsfb_template_phrases_efb') && defined('EMSFB_PLUGIN_DIRECTORY') && is_readable(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/template-phrases-efb.php')) {
			require_once EMSFB_PLUGIN_DIRECTORY . 'includes/admin/template-phrases-efb.php';
		}
		if (function_exists('emsfb_template_phrases_efb')) {
			$r = array_merge($r, emsfb_template_phrases_efb());
		}
		return $r;
	}

	public function efb_list_form(){
		global $wpdb;

		$table_name = $wpdb->prefix . "emsfb_form";
		$value = $wpdb->get_results( "SELECT form_id,form_name,form_create_date,form_type FROM `$table_name`" );
		// AI-4: drafts are marked (draft = 1) for the list's badge and Publish button.
		if ( class_exists( '\\Emsfb\\Form_Status' ) ) $value = \Emsfb\Form_Status::mark_list( $value );
		$date_format = get_option( 'date_format' );
		foreach ( $value as $row ) {
			$row->form_name = \emsfb_codes_to_text_efb( $row->form_name );
			if ( ! empty( $row->form_create_date ) ) {
				$timestamp = strtotime( $row->form_create_date );
				if ( $timestamp !== false ) {
					$row->form_create_date = wp_date( $date_format, $timestamp );
				}
			}
		}
		return $value;
	}

	public function efb_code_validate_create($fid, $type, $status, $tc) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'emsfb_stts_';
		$ip = $this->get_ip_address();
		$date_now = wp_date('Y-m-d H:i:s');

		$settings = get_setting_Emsfb();
		$sessionDuration = isset($settings->sessionDuration) && is_numeric($settings->sessionDuration) ? intval($settings->sessionDuration) : 1;
		$date_limit = wp_date('Y-m-d H:i:s', strtotime("+{$sessionDuration} days"));

		// Some hardened hosts disable OpenSSL. Generate the tracking suffix via
		// the shared capability-aware helper so confirmation-code creation keeps
		// working without invoking a disabled PHP function.
		$sid = wp_date("ymdHis") . emsfb_generate_token_efb(9);
		$uid = get_current_user_id() ?? 0;
		$os = $this->getVisitorOS();
		$browser = $this->getVisitorBrowser();
		// F13: the session row follows the form's IP setting: "anon" keeps the
		// anonymized address (and the OS / browser family), "none" keeps neither.
		if (class_exists('\Emsfb\Privacy')) {
			$ip = \Emsfb\Privacy::store_ip($ip, $fid);
			if (!\Emsfb\Privacy::store_agent($fid)) {
				$os = '';
				$browser = '';
			}
		}

		$data = array(
			'sid' => $sid,
			'fid' => $fid,
			'type_' => $type,
			'status' => $status,
			'ip' => $ip,
			'os' => $os,
			'browser' => $browser,
			'uid' => $uid,
			'tc' => $tc,
			'active' => 1,
			'date' => $date_now,
			'read_date' => $date_limit
		);

		// Sessions are per visitor, never per IP. Reusing an existing row keyed on
		// (fid, uid, ip, active) collapsed every visitor sharing one resolved
		// address - corporate/mobile NAT, or any reverse proxy that leaves
		// REMOTE_ADDR as the proxy - onto a single session row, so the first
		// person to submit flipped active=0 and locked out everyone behind that
		// address. v3 always inserted a fresh row; this restores that. Volume is
		// handled by the sid/lookup indexes and the daily prune, not by
		// conflating unrelated visitors.
		$state = $wpdb->query($wpdb->prepare(
			"INSERT INTO %i (`sid`, `fid`, `type_`, `status`, `ip`, `os`, `browser`, `uid`, `tc`, `active`, `date`, `read_date`)
			VALUES (%s, %d, %d, %s, %s, %s, %s, %d, %s, %d, %s, %s)",
			$table_name, $sid, $fid, $type, $status, $ip, $os, $browser, $uid, $tc, 1, $date_now, $date_limit
		));
		return $state === false ? '' : $sid;
	}

    public function efb_code_validate_update($sid ,$status ,$tc ) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'emsfb_stts_';
		$active = 0;
		$read_date = wp_date('Y-m-d H:i:s');
		if($status=="rsp" || $status=="ppay")  $active =1;

		$stmt = $wpdb->query($wpdb->prepare(
			'UPDATE %i SET status = %s, active = %d, read_date = %s, tc = %s WHERE sid = %s AND active = 1',
			$table_name, $status, $active, $read_date, $tc, $sid
		));
		return $stmt > 0;
    }

    public function efb_code_validate_select($sid ,$fid) {
		global $wpdb;

		$fid = intval($fid);
		$table_name = $wpdb->prefix . 'emsfb_stts_';
        $date_now = wp_date('Y-m-d H:i:s');

        if(empty($fid) || $fid == 0) {
            $result = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE sid = %s AND read_date > %s AND active = 1 ORDER BY date DESC LIMIT 1', $table_name, $sid, $date_now), ARRAY_A);
        } else {
            $result = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE sid = %s AND read_date > %s AND active = 1 AND fid = %s ORDER BY date DESC LIMIT 1', $table_name, $sid, $date_now, $fid), ARRAY_A);
        }

		if(empty($result)){
			// A caching plugin serves the sid that was minted when the page copy
			// was generated, so on a cached page this row is routinely past
			// read_date (sessionDuration defaults to a single day) while the
			// form itself is perfectly legitimate. Rejecting it here is what
			// made every later visitor unsubmittable. Accept a plain 'visit'
			// row that is still inside the absolute cap and slide its window
			// forward, exactly as efb_code_touch_session() would.
			if ($this->efb_revive_visit_session($sid, $fid)) {
				return true;
			}

			$result = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE sid = %s  AND fid = %s ORDER BY date DESC LIMIT 1', $table_name, $sid, $fid), ARRAY_A);
			$valid = ['regis','login','reset','recov','logou'];
			if(empty($result) || !in_array($result['status'], $valid)){
				return false;
			}
			$wpdb->query($wpdb->prepare("UPDATE {$table_name} SET status = %s WHERE sid = %s", 'inact', $sid));
		}

        return !empty($result);
    }

	/**
	 * Re-open an expired but still-recent 'visit' session.
	 *
	 * Only ever touches rows whose status is 'visit' - the single-use auth
	 * statuses (regis/login/reset/recov/logou) keep their one-shot semantics and
	 * are handled by the caller. Bounded by efb_session_absolute_max_days so an
	 * abandoned session cannot be revived indefinitely.
	 *
	 * @param string $sid Session id.
	 * @param int    $fid Form id (0 = any form).
	 * @return bool True when a session was revived.
	 */
	private function efb_revive_visit_session($sid, $fid) {
		global $wpdb;

		if ('' === (string) $sid) {
			return false;
		}

		$table_name = $wpdb->prefix . 'emsfb_stts_';
		$fid        = intval($fid);

		$max_days = (int) apply_filters('efb_session_absolute_max_days', 7);
		if ($max_days < 1) {
			$max_days = 1;
		}
		$cap_cutoff = wp_date('Y-m-d H:i:s', strtotime("-{$max_days} days"));

		if (empty($fid)) {
			$row = $wpdb->get_row($wpdb->prepare(
				"SELECT id FROM {$table_name} WHERE sid = %s AND status = %s AND active = 1 AND `date` > %s ORDER BY `date` DESC LIMIT 1",
				$sid, 'visit', $cap_cutoff
			), ARRAY_A);
		} else {
			$row = $wpdb->get_row($wpdb->prepare(
				"SELECT id FROM {$table_name} WHERE sid = %s AND fid = %d AND status = %s AND active = 1 AND `date` > %s ORDER BY `date` DESC LIMIT 1",
				$sid, $fid, 'visit', $cap_cutoff
			), ARRAY_A);
		}

		if (empty($row)) {
			return false;
		}

		$settings        = get_setting_Emsfb();
		$sessionDuration = isset($settings->sessionDuration) && is_numeric($settings->sessionDuration) ? intval($settings->sessionDuration) : 1;
		if ($sessionDuration < 1) {
			$sessionDuration = 1;
		}

		$wpdb->update(
			$table_name,
			array('read_date' => wp_date('Y-m-d H:i:s', strtotime("+{$sessionDuration} days"))),
			array('id' => (int) $row['id']),
			array('%s'),
			array('%d')
		);

		return true;
	}

    /**
     * Read-only twin of efb_code_validate_select(): reports whether the sid
     * belongs to a live form session (or a not-yet-consumed one-shot auth
     * session) without ever mutating it.
     *
     * The consuming variant flips a single-use regis/login/reset/recov/logou
     * row to 'inact' the first time it accepts it. Guards that only need to
     * *observe* liveness (e.g. Human Shield, which runs before core on the same
     * request and can even run on a mere field focus) must not burn that
     * one-shot acceptance, so they call this instead.
     *
     * The name has to be the stored one exactly: limits are counted per session.
     *
     * @param string $sid Session id.
     * @param int    $fid Form id (0 = any form for this session).
     * @return bool
     */
    public function efb_code_validate_check($sid, $fid) {
		global $wpdb;

		$fid = intval($fid);
		$sid = (string) $sid;
		$table_name = $wpdb->prefix . 'emsfb_stts_';
		$date_now = wp_date('Y-m-d H:i:s');

		if(empty($fid) || $fid == 0) {
			$found = $wpdb->get_row($wpdb->prepare('SELECT sid FROM %i WHERE sid = %s AND read_date > %s AND active = 1 ORDER BY date DESC LIMIT 1', $table_name, $sid, $date_now), ARRAY_A);
		} else {
			$found = $wpdb->get_row($wpdb->prepare('SELECT sid FROM %i WHERE sid = %s AND read_date > %s AND active = 1 AND fid = %s ORDER BY date DESC LIMIT 1', $table_name, $sid, $date_now, $fid), ARRAY_A);
		}

		if(!empty($found)){
			return $found['sid'] === $sid;
		}

		// A 'visit' session past its sliding window but inside the absolute cap:
		// the submit path accepts it (efb_revive_visit_session), so the read-only
		// check must too. Otherwise a page cached longer than the session window
		// passed the core but failed Human Shield's session check on every try.
		$max_days = (int) apply_filters('efb_session_absolute_max_days', 7);
		if ($max_days < 1) {
			$max_days = 1;
		}
		$cap_cutoff = wp_date('Y-m-d H:i:s', strtotime("-{$max_days} days"));
		if (empty($fid)) {
			$revivable = $wpdb->get_var($wpdb->prepare(
				"SELECT sid FROM {$table_name} WHERE sid = %s AND status = %s AND active = 1 AND `date` > %s LIMIT 1",
				$sid, 'visit', $cap_cutoff
			));
		} else {
			$revivable = $wpdb->get_var($wpdb->prepare(
				"SELECT sid FROM {$table_name} WHERE sid = %s AND fid = %d AND status = %s AND active = 1 AND `date` > %s LIMIT 1",
				$sid, $fid, 'visit', $cap_cutoff
			));
		}
		if (!empty($revivable)) {
			return $revivable === $sid;
		}

		// Fallback: a one-shot auth session may still be pending. Mirror the
		// acceptance rule of efb_code_validate_select() but never consume it.
		$result = $wpdb->get_row($wpdb->prepare('SELECT sid, status FROM %i WHERE sid = %s  AND fid = %s ORDER BY date DESC LIMIT 1', $table_name, $sid, $fid), ARRAY_A);
		$valid = ['regis','login','reset','recov','logou'];

		return !empty($result) && $result['sid'] === $sid && in_array($result['status'], $valid, true);
    }

	/**
	 * Slides a form session's expiry forward so a legitimately open form keeps a
	 * valid sid (used by the sid-fallback auth path and by nonce/refresh) instead
	 * of failing once the original session window elapses. Bounded by an absolute
	 * cap measured from the row's creation date, so an abandoned session can never
	 * live forever. Only ever extends an already-active, not-yet-capped row.
	 */
	public function efb_code_touch_session( $sid, $fid = 0 ) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'emsfb_stts_';

		$settings        = get_setting_Emsfb();
		$sessionDuration = isset( $settings->sessionDuration ) && is_numeric( $settings->sessionDuration ) ? intval( $settings->sessionDuration ) : 1;
		if ( $sessionDuration < 1 ) {
			$sessionDuration = 1;
		}
		$new_read = wp_date( 'Y-m-d H:i:s', strtotime( "+{$sessionDuration} days" ) );

		$max_days = (int) apply_filters( 'efb_session_absolute_max_days', 7 );
		if ( $max_days < 1 ) {
			$max_days = 1;
		}
		$cap_cutoff = wp_date( 'Y-m-d H:i:s', strtotime( "-{$max_days} days" ) );

		return $wpdb->query( $wpdb->prepare(
			"UPDATE `{$table_name}` SET read_date = %s WHERE sid = %s AND active = 1 AND `date` > %s",
			$new_read,
			$sid,
			$cap_cutoff
		) );
	}

	public function getVisitorOS() {

		// Defaults to '' rather than null: there is no user agent under WP-CLI or
		// WP-Cron, and PHP 8.1+ deprecates passing null to strtolower().
		$_HTTP_USER_AGENT = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
		$ua = strtolower($_HTTP_USER_AGENT);
		$os = "Unknown";

		if ($ua) {
		        if (strpos($ua, 'windows') !== false) {
		            $os = "Windows";
		        } elseif (strpos($ua, 'linux') !== false) {
		            $os = "Linux";
		        } elseif (strpos($ua, 'macintosh') !== false || strpos($ua, 'mac os x') !== false) {
		            $os = "Mac";
		        } elseif (strpos($ua, 'android') !== false) {
		            $os = "Android";
		        } elseif (strpos($ua, 'ios') !== false) {
		            $os = "iOS";
		        }
		    }

		return $os;
	}

	public function getVisitorBrowser() {

	    // See getVisitorOS(): '' rather than null, for WP-CLI and WP-Cron.
	    $_HTTP_USER_AGENT = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
	    $ua = strtolower($_HTTP_USER_AGENT);
	    $b = "Unknown";

	    if ($ua) {
	        if (strpos($ua, 'firefox') !== false) {
	            $b = "Mozilla Firefox";
	        } elseif (strpos($ua, 'chrome') !== false) {
	            if (strpos($ua, 'edg') !== false) {
	                $b = "Microsoft Edge";
	            } elseif (strpos($ua, 'brave') !== false) {
	                $b = "Brave";
	            } else {
	                $b = "Google Chrome";
	            }
	        } elseif (strpos($ua, 'safari') !== false) {
	            $b = "Apple Safari";
	        } elseif (strpos($ua, 'opera') !== false) {
	            $b = "Opera";
	        } elseif (strpos($ua, 'msie') !== false || strpos($ua, 'trident') !== false) {
	            $b = "Internet Explorer";
	        }
	    }

	    return $b;
	}

	public function sms_ready_for_send_efb($form_id , $numbers ,$page_url ,$state ,$severType,$tracking_code = null){
		$sms_exists =get_option('emsfb_addon_AdnSS',false);
		if(!$sms_exists){
			return false;
		}
		$path = EMSFB_PLUGIN_DIRECTORY."/vendor/smssended/smsefb.php";
		if(!file_exists($path)){
			if (class_exists('\\Emsfb\\Notify_Hold')) \Emsfb\Notify_Hold::hold('sms', array($form_id, $numbers, $page_url, $state, $severType, $tracking_code)); // sent when the add-on is back
			return false;
		}
		require_once($path);
		$smssendefb = new \Emsfb\smssendefb();
		$this->last_sms_error_efb = '';
		$sms_content = $smssendefb->get_sms_contact_efb($form_id);

		if(empty($sms_content->id)) return false;
		if (class_exists('\\Emsfb\\Notify_Queue')) $page_url = \Emsfb\Notify_Queue::link($page_url);
		$recived_your_message = $sms_content->recived_message_noti_user;
		$new_message = $sms_content->new_message_noti_user;
		$news_response = $sms_content->new_response_noti;

		if(!empty($sms_content->admin_numbers)){
			$admin_numbers = explode(',',$sms_content->admin_numbers);
			$numbers[0] = array_values(array_unique(array_filter(array_map('trim', array_merge((array) $numbers[0],$admin_numbers)), 'strlen')));
			$numbers[1] = array_values(array_unique(array_filter(array_map('trim', (array) $numbers[1]), 'strlen')));
		}

		$efb_view_link = \Emsfb\Notify_Queue::track($page_url, $tracking_code);
		$rp = [
			['[confirmation_code]','[link_page]','[link_domain]','[link_response]','[website_name]'],
			[$tracking_code, $page_url, get_site_url(), $efb_view_link , get_bloginfo('name')]
		];

		$recived_your_message = \Emsfb\Notify_Queue::track_links(str_replace($rp[0],$rp[1],$recived_your_message),$page_url,$tracking_code);
		$new_message = \Emsfb\Notify_Queue::track_links(str_replace($rp[0],$rp[1],$new_message),$page_url,$tracking_code,true);
		$news_response = \Emsfb\Notify_Queue::track_links(str_replace($rp[0],$rp[1],$news_response),$page_url,$tracking_code,$state==="resppa");

		// Human Shield (or any other guard) may veto paid side effects here.
		$efb_shield_sms_context = array(
			'channel'       => 'sms',
			'event'         => $state,
			'form_id'       => $form_id,
			'tracking_code' => $tracking_code,
			'recipients'    => $numbers,
			'source'        => 'sms_ready_for_send_efb',
		);
		if ( ! apply_filters( 'efb_shield_allow_side_effect', true, $efb_shield_sms_context ) ) {
			return false;
		}

		$sent_any = false;
		// F20-core P8: the visitor's link may go to another page (the customer portal); the administrator's stays.
		$efb_view = (string) apply_filters('efb_entry_view_url', $efb_view_link, 0, (string) $tracking_code, 'sms');
		if ($efb_view !== $efb_view_link) { $recived_your_message = str_replace($efb_view_link, $efb_view, (string) $recived_your_message); if ($state === 'respp' || $state === 'respadmin') $news_response = str_replace($efb_view_link, $efb_view, (string) $news_response); }
		if($state=="fform"){
			if(!empty($numbers[1]) && $recived_your_message){
				$resukt_send_message = $smssendefb->send_sms_efb($numbers[1],$recived_your_message,$form_id,$severType);
				if($resukt_send_message != false) { $sent_any = true; } else { $this->remember_sms_error_efb($smssendefb); }
			}
			if(!empty($numbers[0]) && $new_message){
				$resukt_send_message = $smssendefb->send_sms_efb($numbers[0],$new_message,$form_id,$severType);
				if($resukt_send_message != false) { $sent_any = true; } else { $this->remember_sms_error_efb($smssendefb); }
			}
			return $sent_any;
		}else if($state=="resppa"){
			if(!empty($numbers[1]) && $recived_your_message){
				$resukt_send_message =  $smssendefb->send_sms_efb($numbers[1],$recived_your_message,$form_id,$severType);
				if($resukt_send_message != false) { $sent_any = true; } else { $this->remember_sms_error_efb($smssendefb); }
			}
			if(!empty($numbers[0]) && $news_response){
				$resukt_send_message =  $smssendefb->send_sms_efb($numbers[0],$news_response,$form_id,$severType);
				if($resukt_send_message != false) { $sent_any = true; } else { $this->remember_sms_error_efb($smssendefb); }
			}
			return $sent_any;
		}else if ($state=="respp" || $state=="respadmin"){
			if(!empty($numbers[1]) && $news_response){
				$resukt_send_message = $smssendefb->send_sms_efb($numbers[1],$news_response,$form_id,$severType);
				if($resukt_send_message != false) { $sent_any = true; } else { $this->remember_sms_error_efb($smssendefb); }
			}
			return $sent_any;
		}
	}

	/** Keep the SMS add-on's reason for a failed send (older add-on builds have none). */
	private function remember_sms_error_efb($smssendefb) {
		$code = property_exists($smssendefb, 'last_error_efb') ? (string) $smssendefb->last_error_efb : '';
		$text = property_exists($smssendefb, 'last_error_message_efb') && is_scalar($smssendefb->last_error_message_efb) ? (string) $smssendefb->last_error_message_efb : '';
		$reason = trim($code . ($text !== '' ? ': ' . wp_strip_all_tags($text) : ''));
		if ($reason !== '') {
			$this->last_sms_error_efb = function_exists('mb_substr') ? mb_substr($reason, 0, 300) : substr($reason, 0, 300);
		}
	}

	public function check_for_active_plugins_cache() {

		$cache_plugins = get_option('emsfb_cache_plugins' ,0);
		if(!is_bool($cache_plugins)){
			$cache_plugins_list = json_decode($cache_plugins, true);
			$name = '';
			if (empty($cache_plugins_list)) return 0;
			foreach ($cache_plugins_list as $plugin) {
				$name .= $plugin['name'] . ', ';
			}

			$name = rtrim($name, ', ');
			return $name;
		}

		return 0;
	}

	/**
	 * Add missing add-on flags to legacy settings without losing their option
	 * based activation state.
	 *
	 * @param mixed $settings Add-on settings object from an older plugin version.
	 * @return \stdClass
	 */
	public function normalize_addon_settings_efb($settings) {
		if (!is_object($settings)) {
			$settings = new \stdClass();
		}

		// Older settings rows do not contain every later add-on flag.  Keep the
		// persisted state shape in sync after an update so a bundled add-on is not
		// installed successfully but omitted from the editor/menu state.
		foreach ( $this->get_all_addon_keys_efb() as $addon_key ) {
			if ( ! property_exists( $settings, $addon_key ) ) {
				$legacy_value = get_option( 'emsfb_addon_' . $addon_key, false );
				$settings->{$addon_key} = $legacy_value !== false && absint( $legacy_value ) >= 1 ? 1 : 0;
			}
		}

		return $settings;
	}

	public function setting_version_efb_update($st ,$pro, $skip_redirect = false){
		global $wpdb;

		if($st=='null' || !is_object($st)){
			$st=get_setting_Emsfb();
		}
		// L10N-1: the saved phrases are moved while the row still says which version saved them.
		if (class_exists('\\Emsfb\\L10n_Overrides') && !\Emsfb\L10n_Overrides::migrated()) {
			\Emsfb\L10n_Overrides::maybe_migrate();
			if (\Emsfb\L10n_Overrides::migrated()) $st = get_setting_Emsfb();
		}
		$previous_settings = is_object( $st ) ? wp_json_encode( $st ) : '';
		$st = $this->normalize_addon_settings_efb($st);
		$st->efb_version=EMSFB_PLUGIN_VERSION;

		// Create used to write the settings option on every page load. Only write
		// when migration/version data actually changed.
		if ( $previous_settings !== wp_json_encode( $st ) ) {
			$this->set_setting_Emsfb($st, isset($st->emailSupporter) ? $st->emailSupporter : '');
		}

		if($pro == true || $pro ==1){

			$is_pro = (int) get_option('emsfb_pro' ,2);
			if($is_pro==3){ return true; }

			// Recovery is deliberately not scheduled here. The specific admin/form
			// entry point performs it synchronously only when files are missing.

			if($skip_redirect === true) {
				return true;
			}

			$request_uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : null;
		    if(isset($request_uri)==true && strpos($request_uri, 'Emsfb') === false ){
				wp_safe_redirect($request_uri);
				exit;
			}else{
				?>

				<script>
					location.reload();
				</script>
				<?php
			}

		}

	}

	/**
	 * SPLIT §10.2: Leaflet for the map field is the Address & Postal add-on's (local and versioned, efb_maps_assets).
	 * Before SPLIT this sent a HEAD request to unpkg.com on every render and loaded Leaflet.fullscreen without a version
	 * (§20 item 3). True when the add-on enqueued it.
	 */
	public function openstreet_map_required_efb($s){
		return function_exists('apply_filters') ? (bool) apply_filters('efb_maps_assets', false, $s) : false;
	}

	public function check_and_enqueue_google_captcha_efb($lang) {
		/* F12: no request to Google while a page is built (4.3.1 sent a wp_remote_head() on every render, and used
		 * undefined variables); the script is enqueued (deferred) and the browser loads it. One Google script per
		 * page for reCAPTCHA v2 and v3 (Captcha::enqueue()). */
		if (class_exists('\\Emsfb\\Captcha')) return \Emsfb\Captcha::enqueue('recaptcha_v2', is_string($lang) ? $lang : '');
		$url = 'https://www.google.com/recaptcha/api.js?hl=' . rawurlencode((string) $lang) . '&render=explicit';
		wp_register_script('efb-recaptcha', $url, array(), null, true);
		wp_enqueue_script('efb-recaptcha');
		return true;
	}

	public function report_problem_efb($state ,$value){
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$all_plugins = get_plugins();
		$str = '<!--efb-->';
		$str .= 'State:'.$state . '<br>';
		$str .= 'PHP Version: ' . phpversion() . '<br>';
		$str .= 'WordPress Version: ' . get_bloginfo('version') . '<br>';
		$str .= 'Easy Form Builder Version' . EMSFB_PLUGIN_VERSION . '<br>';
		$str .= 'Website URL: ' . get_site_url() . '<br>';
		$str .= 'Value:'.$value . '<br><hr>';
		foreach ($all_plugins as $plugin_file => $plugin_data) {
			$str.= 'Plugin Name: ' . $plugin_data['Name'] . '<br>';
			$str .= 'Plugin URI: ' . $plugin_data['PluginURI'] . '<br>';
			$str .= 'Version: ' . $plugin_data['Version'] . '<br><br>';
		}
		$settings = get_setting_Emsfb('decoded');
		if(emsfb_is_email_sending_enabled_efb($settings)) $this->send_email_state_new('reportProblem' ,'reportProblem' ,$str,0,"reportProblem",'null','null');
		return true;
	}

	/**
	 * Farsi (fa_IR) sites: Iran's network often cannot reach the licence server, so a code is checked locally once
	 * confirmed (Emsfb\Licence_Check: a new code is asked about once; no answer is never a "no").
	 */
	public function is_farsi_offline_license_efb() {
		return get_locale() === 'fa_IR';
	}

	/**
	 * Low-volume licence log used to monitor the 4.1.x roll-out on Farsi
	 * sites (readable in wp-content/debug.log). Pass a $throttle_key to emit
	 * the message at most once every 12 hours so admin page loads are not
	 * flooded. The plugin version is included so the log can be correlated
	 * with the update.
	 */
	public function emsfb_pro_log($message, $throttle_key = '') {
		// Gated so a production site stays quiet; without a write here the
		// docblock above was false and a licence question on a Farsi site left
		// nothing to read anywhere.
		$enabled = (defined('EMSFB_ADDON_DEBUG') && EMSFB_ADDON_DEBUG)
			|| (defined('WP_DEBUG') && WP_DEBUG);
		if (!$enabled) {
			return;
		}

		if ($throttle_key !== '') {
			$tk = 'emsfb_pro_log_' . md5($throttle_key);
			if (get_transient($tk)) {
				return;
			}
			set_transient($tk, 1, 12 * HOUR_IN_SECONDS);
		}
		$version = defined('EMSFB_PLUGIN_VERSION') ? EMSFB_PLUGIN_VERSION : '?';

		$available = function_exists('emsfb_is_php_function_available_efb')
			? emsfb_is_php_function_available_efb('error_log')
			: function_exists('error_log');
		if ($available) {
			error_log('[EFB Pro ' . $version . '] ' . $message);
		}
	}

	public function make_post_request_efb( $ac) {
		$url = EMSFB_LICENSE_SERVER_URL . '/wp-json/wl/v1/pro/key';

		// Farsi (Iran) sites: the md5(domain) check first; a confirmed code stays local (see is_farsi_offline_license_efb()).
		$fa = $this->is_farsi_offline_license_efb();
		if ($fa) {
			// Matched through the shared helper rather than against
			// $_SERVER['HTTP_HOST'] directly: that header is absent under WP-CLI
			// and WP-Cron, where md5('') matches nothing and a valid code is
			// declared notExists. Revalidation now runs from the
			// emsfb_revalidate_license cron event, so on a site driven by a real
			// server cron this path is precisely where the check happens - and it
			// would have suspended Pro every week on a perfectly good licence.
			$valid = $this->activation_code_matches_domain_efb($ac);
			$this->emsfb_pro_log(
				'make_post_request_efb: farsi offline mode - local activation-code check ' . ($valid ? 'PASSED' : 'FAILED') . ' for host(s) "' . implode(', ', $this->license_domain_candidates_efb()) . '"',
				$valid ? 'farsi_local_ok' : ''
			);
			// 'local': a verdict made here (F21 keeps nothing from it). An unconfirmed code goes on to the server, without the probe.
			if (!$valid || !class_exists('\Emsfb\Licence_Check') || !\Emsfb\Licence_Check::needs_server($ac)) return $valid
				? (object) ['r' => true, 'state' => 'active', 'pakcage' => 1, 'local' => true]
				: (object) ['r' => false, 'state' => 'notExists', 'local' => true];
		}

		// Reachability probe only: a HEAD against the licence server's REST
		// index, not a POST to the home page, so a WAF rule on POSTs to the
		// front page cannot turn a reachable server into "unreachable", and
		// nothing gets rendered for a request whose body is never read.
		$connected = $fa ? true : wp_remote_head(EMSFB_LICENSE_SERVER_URL . '/wp-json/', array('timeout' => 3));
		if (is_wp_error($connected)) {
			// The server was never reached, so nothing here is authoritative. If
			// the activation code still matches this domain we keep running;
			// otherwise we report a transport error rather than inventing a
			// "notExists" verdict that would revoke a valid licence.
			if ($this->activation_code_matches_domain_efb($ac)) {
				return (object)['r' => true, 'state' => 'active', 'pakcage' => 1, 'local' => true];
			}
			return (object)['transport_error' => true, 'reason' => 'probe_failed'];
		}
		$get_list_plugins_active = json_encode(get_option('active_plugins'));
		$info = array(
			'domain' => $this->site_host_efb($ac),
			'email' => get_option('admin_email'),
			'version_efb' => EMSFB_PLUGIN_VERSION,
			'php_version' => phpversion(),
			'wp_version' => get_bloginfo('version'),
			'lang' => get_locale(),
			'plugins_active' => $get_list_plugins_active,
			'key' => $ac,
			'template_path' => get_template(),
			'plugins_cache' => get_option('emsfb_cache_plugins'),
		);
		// F21: the plugin understands the `license` field of contract v1 (expiry date, server clock, renew link).
		// Nothing personal is added; an older server ignores the key.
		$data = array('key' => $ac ,'info'=>$info, 'caps' => array('license_v1'));
		 $options = array(
			'method' => 'POST',
			'body' => json_encode($data),
			'headers' => array(
				'Content-Type' => 'application/json',
			),
		);
		if ($fa) $options['timeout'] = 5;
		$response = wp_remote_post($url, $options);
		if (is_wp_error($response)) {
			return (object)['transport_error' => true, 'reason' => 'request_failed'];
		}

		$code = (int) wp_remote_retrieve_response_code($response);
		if ($code < 200 || $code >= 300) {
			// 500/502, a maintenance page, a WAF challenge - the licence server
			// did not answer the question, so it must not be read as a "no".
			return (object)['transport_error' => true, 'reason' => 'http_' . $code];
		}

		$body = wp_remote_retrieve_body($response);
		$data = json_decode($body);

		// Not a verdict: no state in words, or a replacement code that is not one for this site (the stored code is kept).
		if (!is_object($data) || !isset($data->state) || !is_string($data->state)
			|| ('new' === $data->state && !$this->new_code_fits_efb(isset($data->key) ? $data->key : null, $ac))) {
			return (object)['transport_error' => true, 'reason' => 'unparsable_response'];
		}

		return $data;
	}

	/** Whether the replacement code of a "new" answer is a code for this site: the same domain part as $ac, or valid here. */
	private function new_code_fits_efb($key, $ac) {
		return is_string($key) && strlen($key) > 5 && '@' !== $key[0] && (explode('@', $key)[0] === explode('@', (string) $ac)[0] || $this->code_valid_here_efb($key));
	}

	/**
	 * Whether an activation code was minted for this site.
	 *
	 * The code embeds md5 of the bare domain. The host is taken from the stored
	 * site URL first: $_SERVER['HTTP_HOST'] is absent under WP-CLI and WP-Cron
	 * (making the comparison fail against md5 of an empty string, which used to
	 * switch Pro off during automated updates) and it is attacker-controlled on
	 * many stacks. HTTP_HOST is still accepted as a fallback so codes minted
	 * under a different host spelling keep validating.
	 *
	 * @param string $ac Activation code.
	 * @return bool
	 */
	public function activation_code_matches_domain_efb($ac) {
		$expected = explode('@', (string) $ac)[0];
		if ('' === $expected) {
			return false;
		}

		foreach ($this->license_domain_candidates_efb() as $host) {
			if (md5($host) === $expected) {
				return true;
			}
		}

		return false;
	}

	/**
	 * This site's own host[:port], as the licence and add-on servers are told it: the siteurl / home host the activation
	 * code was made for, else siteurl / home. The request's Host header counts only when it is one of these, when the
	 * code was made for it, or when neither address is known.
	 *
	 * @param string|null $ac Activation code; null: the stored one.
	 * @return string
	 */
	public function site_host_efb($ac = null) {
		$req = isset($_SERVER['HTTP_HOST']) ? strtolower(sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST']))) : '';
		$own = array();
		foreach (array('siteurl', 'home') as $option) {
			$u = wp_parse_url((string) get_option($option));
			if (!empty($u['host'])) $own[] = strtolower($u['host']) . (isset($u['port']) && !in_array($u['port'], array(80, 443), true) ? ':' . $u['port'] : '');
		}
		if (in_array($req, $own, true)) array_unshift($own, $req);
		$for  = explode('@', (string) (null === $ac ? get_option('emsfb_pro_activeCode', '') : $ac))[0];
		$fits = function ($h) use ($for) { return in_array($for, array(md5($h), md5(str_replace('www.', '', $h))), true); };
		foreach ($own as $h) {
			if ($fits($h) || $fits(preg_replace('/:\d+$/', '', $h))) return $h;
		}
		return $own && ('' === $req || !$fits($req)) ? $own[0] : $req;
	}

	/**
	 * The host name sent to the add-on server, derived from site_host_efb().
	 *
	 * Lower-cased, the leading "www." label dropped, and any ":port" suffix
	 * removed: the licence row on the server holds the bare host (see
	 * license_domain_candidates_efb()), and the addons-link route does not
	 * accept a colon in that segment at all, so a site served on a
	 * non-standard port used to get "No route was found" for every add-on.
	 *
	 * @param  string $http_host A host, with or without its port.
	 * @return string
	 */
	public function addon_request_host_efb( $http_host ) {
		$host = strtolower( trim( (string) $http_host ) );
		$host = preg_replace( '/:\d+$/', '', $host );
		$host = preg_replace( '/^www\./', '', $host );
		return '' === $host ? 'localhost' : $host;
	}

	/**
	 * Every spelling of this site's domain an activation code may have been
	 * minted against.
	 *
	 * @return array<int, string>
	 */
	public function license_domain_candidates_efb() {
		$hosts = array();

		foreach (array('siteurl', 'home') as $option) {
			$host = wp_parse_url((string) get_option($option), PHP_URL_HOST);
			if (is_string($host) && '' !== $host) {
				$hosts[] = $host;
			}
		}

		if (!empty($_SERVER['HTTP_HOST'])) {
			$hosts[] = sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST']));
		}

		$candidates = array();
		foreach ($hosts as $host) {
			$host = strtolower(trim($host));
			if ('' === $host) {
				continue;
			}
			$candidates[] = $host;
			$candidates[] = str_replace('www.', '', $host);
		}

		return array_values(array_unique(array_filter($candidates)));
	}

	/** Whether this request came under the siteurl or home host (www. and the port aside), from an administrator, or names no host (CLI). */
	private function is_own_host_request_efb() {
		if (function_exists('wp_get_current_user') && current_user_can('manage_options')) return true;
		$req = isset($_SERVER['HTTP_HOST']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'])) : '';
		if ('' === $req) return true;
		foreach (array('siteurl', 'home') as $option) {
			$host = wp_parse_url((string) get_option($option), PHP_URL_HOST);
			if (is_string($host) && '' !== $host && $this->addon_request_host_efb($host) === $this->addon_request_host_efb($req)) return true;
		}
		return false;
	}

	public function update_pro_status_efb($code) {
		// Whether Pro is on before this check: the outage grace period keeps an
		// active licence on, it never turns Pro on. emsfb_pro used to be set to 1
		// here, before the server was asked, so a site the server had deactivated
		// was Pro while the request ran and for up to 21 days of any later outage.
		$was_active = 1 === (int) get_option('emsfb_pro', 2);
		$this->license_no_verdict_efb = false;
		update_option('emsfb_pro_activeCode', $code);
		$json = $this->make_post_request_efb($code);
		if (class_exists('\Emsfb\Licence_Check')) $json = $this->is_farsi_offline_license_efb() ? \Emsfb\Licence_Check::verdict($json, $code) : \Emsfb\Licence_Check::heard($json, $code);

		// A response that never arrived, or one we could not parse, is not a
		// verdict. Treating it as "invalid" used to revoke Pro and erase the
		// customer's activation key on any 500, timeout, WAF challenge or
		// truncated body - permanently, from a single bad round-trip, on a check
		// that runs every week.
		if (isset($json->transport_error) && $json->transport_error) {
			return $this->handle_license_transport_failure_efb($code, isset($json->reason) ? $json->reason : 'unknown', $was_active);
		}

		// The licence server was not reached and make_post_request_efb() only
		// checked the code against this domain: not a verdict either (Farsi
		// sites excepted, where the local check is the licence by design). It
		// may keep an active licence on; it must not undo a deactivation.
		if (!empty($json->local) && !$was_active && !$this->is_farsi_offline_license_efb()) {
			return $this->handle_license_transport_failure_efb($code, 'probe_failed', false);
		}

		// Reaching the server clears any accumulated failure streak, including
		// the "suspension email already sent" marker, so a future outage is
		// announced again instead of passing silently.
		delete_option('emsfb_license_failed_since');
		delete_option('emsfb_license_fail_reason');
		delete_option('emsfb_license_suspend_notified');

		$r = isset($json->r) ? $json->r : false;
		if($r===false && !isset($json->state)) {
			// Shape we do not recognise - still not a verdict.
			return $this->handle_license_transport_failure_efb($code, 'missing_state', $was_active);
		}
		update_option('emsfb_pro_ac_date', gmdate('Y-m-d H:i:s'));
		$state = isset($json->state) ? $json->state : '';
		// F21: the expiry date the server sent with this verdict (or none: an older server, a garbled field → the
		// stored field is dropped and no reminder is shown). Never changes the verdict itself.
		if (class_exists('\Emsfb\Renewal_Reminder')) {
			\Emsfb\Renewal_Reminder::store($json, $code);
		}
		if($state=="new") {
			$activeCode = $json->key;
			update_option('emsfb_pro_activeCode', $activeCode);
			update_option('emsfb_pro_ac_date', gmdate('Y-m-d H:i:s'));
			update_option('emsfb_pro', 1);
			$st = get_setting_Emsfb();
			if(!is_object($st)){ $st = new \stdClass(); }
			$st->activeCode = $activeCode;
			$this->setting_version_efb_update($st,1);
			$this->resume_addon_downloads_efb();
			$this->license_lapse_cause_efb('');
			return true;
		}elseif($state=="active") {
			update_option('emsfb_pro', 1);
			update_option('emsfb_pro_ac_date', gmdate('Y-m-d H:i:s'));
			$this->resume_addon_downloads_efb();
			$this->license_lapse_cause_efb('');
			return true;
		}elseif ($state=="deactive") {
			update_option('emsfb_pro' , 0);
			delete_option('emsfb_pro_ac_date');
			update_option('emsfb_pro_activeCode' ,$code);
			$this->license_lapse_cause_efb('expired');
			return false;
		}elseif (in_array($state, array('notExists', 'not_exist', 'invalid_key'), true)) {
			// The current server says not_exist / invalid_key (HTTP 200): a
			// verdict, not an outage. As "unknown state" they fell into the
			// 21-day grace period, so any unregistered key got Pro for 21 days.
			update_option('emsfb_pro', 0);
			delete_option('emsfb_pro_ac_date');
			// The key is kept even here so the customer can still see it and
			// re-activate; only the server's verdict on it is recorded.
			update_option('emsfb_pro_activeCode', $code);
			// r7 A2: an fa_IR code the licence server never answered for (Licence_Check::WAIT) pauses as an outage.
			if (isset($json->cause) && 'outage' === $json->cause) $this->license_lapse_cause_efb('outage'); else $this->license_lapse_cause_efb('not_found');
			if (!empty($json->no_answer)) $this->license_no_verdict_efb = true; // r8 A3: paused, but the server said nothing now
			return false;
		}

		// Unknown state string: do not act on it.
		return $this->handle_license_transport_failure_efb($code, 'unknown_state', $was_active);
	}

	/**
	 * Decide what to do when the licence server could not give a verdict.
	 *
	 * Keeps the site licensed through outages, and never discards the stored
	 * activation code. Only after a continuous failure streak longer than the
	 * grace period does Pro switch off, and even then the key is preserved so a
	 * single successful check restores everything.
	 *
	 * The grace period is for a licence that is on: when Pro was off before
	 * this check (the server said deactive or notExists, a code of another
	 * domain, a grace period already used up, or a code never confirmed), an
	 * outage leaves it off and keeps the cause the last verdict recorded.
	 *
	 * @param string $code       Activation code.
	 * @param string $reason     Diagnostic reason.
	 * @param bool   $was_active Whether Pro was on before this check.
	 * @return bool Effective Pro state.
	 */
	private function handle_license_transport_failure_efb($code, $reason, $was_active = true) {
		$this->license_no_verdict_efb = true;
		if (!$was_active) {
			$this->emsfb_pro_log(sprintf('update_pro_status_efb: licence server gave no verdict (%s). Pro was off; it stays off.', $reason));
			update_option('emsfb_pro_activeCode', $code);
			return false;
		}
		$since = (int) get_option('emsfb_license_failed_since', 0);
		if (!$since) {
			$since = time();
			update_option('emsfb_license_failed_since', $since, false);
		}
		update_option('emsfb_license_fail_reason', (string) $reason, false);

		$grace_days = (int) apply_filters('efb_license_grace_days', 21);
		if ($grace_days < 1) {
			$grace_days = 1;
		}

		$within_grace = (time() - $since) < ($grace_days * DAY_IN_SECONDS);

		$this->emsfb_pro_log(sprintf(
			'update_pro_status_efb: licence server gave no verdict (%s). %s',
			$reason,
			$within_grace ? 'Keeping Pro active within grace period.' : 'Grace period exhausted; Pro suspended (key retained).'
		));

		// The key is never deleted on a non-authoritative outcome.
		update_option('emsfb_pro_activeCode', $code);

		if ($within_grace) {
			update_option('emsfb_pro', 1);
			// Push the next check out a little so a hard outage is not retried
			// on every single request.
			update_option('emsfb_pro_ac_date', gmdate('Y-m-d H:i:s', time() - (5 * DAY_IN_SECONDS)));
			return true;
		}

		// Until now the only sign an administrator got was Pro features quietly
		// disappearing, with nothing in the panel explaining why. Tell both
		// administrators what happened and how to get Pro back.
		$this->notify_license_suspended_efb($code, $reason, $since, $grace_days);

		update_option('emsfb_pro', 0);
		$this->license_lapse_cause_efb('outage');
		return false;
	}

	/**
	 * F21 E: why Pro is off, so the card and the add-on gate say the right thing (Bug 1: every emsfb_pro 0 used to
	 * read "Your activation code has expired!", also for a code of another domain or a long outage).
	 *
	 * @param string $cause expired | not_found | domain | outage | '' (Pro on again).
	 */
	public function license_lapse_cause_efb($cause) {
		if (class_exists('\Emsfb\Renewal_Reminder')) {
			\Emsfb\Renewal_Reminder::set_cause((string) $cause);
		}
	}

	/**
	 * Email the site administrators once when a licence outage suspends Pro.
	 *
	 * Keyed to the failure streak that caused the suspension: one email per
	 * streak, so a licence check that keeps failing every few hours cannot fill
	 * the inbox. update_pro_status_efb() drops the marker the moment the licence
	 * server answers again, which re-arms the notice for the next real outage.
	 *
	 * @param string $code       Activation code (masked before it is shown).
	 * @param string $reason     Diagnostic reason of the last failed check.
	 * @param int    $since      Timestamp of the first failed check in this streak.
	 * @param int    $grace_days Grace period that has just run out.
	 * @return bool Whether the message was handed to the mailer.
	 */
	public function notify_license_suspended_efb($code, $reason, $since, $grace_days) {
		$since = (int) $since;
		if ($since > 0 && (int) get_option('emsfb_license_suspend_notified', 0) === $since) {
			return false;
		}

		$settings = get_setting_Emsfb('decoded');
		if (!emsfb_is_email_sending_enabled_efb($settings)) {
			// The site is configured as unable to send email, so nothing would
			// arrive. The marker stays unset: the notice is still owed and goes
			// out on the next failed check once sending is switched on.
			return false;
		}

		$to = array();
		$admin_email = get_option('admin_email');
		if (is_email($admin_email)) {
			$to[] = $admin_email;
		}
		if (is_object($settings) && isset($settings->emailSupporter) && is_email($settings->emailSupporter)) {
			$to[] = $settings->emailSupporter;
		}
		// Both addresses are usually the same one; a duplicate would deliver the
		// same warning twice. Kept to two entries at most because
		// send_email_state_new() reads index 2 of the list as the From address.
		$to = array_values(array_unique($to));
		if (empty($to)) {
			return false;
		}

		update_option('emsfb_license_suspend_notified', $since, false);

		$subject = sprintf(
			/* translators: %s: site name. */
			esc_html__('Action needed: Easy Form Builder Pro is paused on %s', 'easy-form-builder'),
			wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES)
		);

		$this->emsfb_pro_log('notify_license_suspended_efb: emailing ' . implode(', ', $to) . ' (reason: ' . $reason . ')');

		return (bool) $this->send_email_state_new(
			$to,
			$subject,
			$this->license_suspended_email_body_efb($code, $reason, $since, $grace_days),
			0,
			'licenseSuspended',
			admin_url('admin.php?page=Emsfb&state=setting'),
			'null'
		);
	}

	/**
	 * Body of the "Pro features are paused" email.
	 *
	 * Written for an administrator who has never seen a licence error: what
	 * happened, what is still safe, and the three steps that bring Pro back.
	 * The support diagnostics sit at the bottom, and the activation code is
	 * masked so a forwarded copy cannot leak it.
	 *
	 * @param string $code       Activation code.
	 * @param string $reason     Diagnostic reason of the last failed check.
	 * @param int    $since      Timestamp of the first failed check in this streak.
	 * @param int    $grace_days Grace period that has just run out.
	 * @return string HTML fragment for the plugin's email template.
	 */
	private function license_suspended_email_body_efb($code, $reason, $since, $grace_days) {
		$align   = is_rtl() ? 'right' : 'left';
		$brand   = get_locale() === 'fa_IR' ? 'https://easyformbuilder.ir' : untrailingslashit(EMSFB_SERVER_URL);
		$days    = max(1, (int) floor((time() - (int) $since) / DAY_IN_SECONDS));
		$support = $brand . '/support/';
		// F21 (Bug 2): never the activation code in a link that is e-mailed (forwarded, logged).
		$renew   = class_exists('\Emsfb\Renewal_Reminder') ? \Emsfb\Renewal_Reminder::fallback_renew_url($brand) : $brand . '/checkout';

		$intro = sprintf(
			/* translators: 1: number of days, 2: site name. */
			esc_html__('Easy Form Builder could not confirm your Pro licence for %1$s days in a row, so the Pro features on %2$s are paused for now.', 'easy-form-builder'),
			'<strong>' . esc_html(number_format_i18n($days)) . '</strong>',
			'<strong>' . esc_html(wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES)) . '</strong>'
		);

		$safe_note = esc_html__('Your forms, entries and settings are untouched, every free feature keeps working, and your activation code is still stored &mdash; nothing was deleted.', 'easy-form-builder');

		$steps = array(
			sprintf(
				/* translators: 1: opening bold tag, 2: closing bold tag. */
				esc_html__('Open %1$sEasy Form Builder &rarr; Settings%2$s and press %1$sSave%2$s. That checks the licence again straight away; if the connection is back, Pro switches on within a minute.', 'easy-form-builder'),
				'<strong>',
				'</strong>'
			),
			sprintf(
				/* translators: %s: licence server address. */
				esc_html__('Still paused? Ask your hosting provider to allow outgoing HTTPS connections to %s &mdash; a firewall, proxy or regional block is the usual cause &mdash; then repeat step 1.', 'easy-form-builder'),
				'<strong>whitestudio.team</strong>'
			),
			sprintf(
				/* translators: 1: opening link tag, 2: closing link tag. */
				esc_html__('If your subscription has expired, or you moved this website to a new domain, %1$srenew or re-activate your licence%2$s and paste the new code into Settings.', 'easy-form-builder'),
				'<a href="' . esc_url($renew) . '" target="_blank" style="color:#202a8d;">',
				'</a>'
			),
		);

		$rows = array(
			esc_html__('Website', 'easy-form-builder')            => esc_html(home_url()),
			esc_html__('Reason', 'easy-form-builder')             => $this->license_failure_reason_text_efb($reason),
			esc_html__('First failed check', 'easy-form-builder') => esc_html(wp_date(get_option('date_format', 'Y-m-d'), (int) $since)),
			esc_html__('Grace period', 'easy-form-builder')       => sprintf(
				/* translators: %s: number of days. */
				esc_html__('%s days', 'easy-form-builder'),
				esc_html(number_format_i18n((int) $grace_days))
			),
			esc_html__('Activation code', 'easy-form-builder')    => esc_html($this->mask_license_code_efb($code)),
			esc_html__('Error code', 'easy-form-builder')         => esc_html((string) $reason) . ' &middot; ' . esc_html('v' . EMSFB_PLUGIN_VERSION),
		);

		$html = '<div style="text-align:' . $align . ';font-size:15px;line-height:1.9;color:#333333;">';
		$html .= '<p style="margin:0 0 14px 0;">' . $intro . '</p>';
		$html .= '<p style="margin:0 0 18px 0;padding:12px 16px;background-color:#f1f5f9;border-radius:8px;color:#334155;">' . $safe_note . '</p>';
		$html .= '<p style="margin:0 0 6px 0;font-weight:700;">' . esc_html__('How to bring Pro back', 'easy-form-builder') . '</p>';
		$html .= '<ol style="margin:0;padding-' . $align . ':20px;">';
		foreach ($steps as $step) {
			$html .= '<li style="margin:0 0 8px 0;">' . $step . '</li>';
		}
		$html .= '</ol>';

		$html .= '<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:24px auto;">
			<tr>
				<td align="center" style="background-color:#202a8d;border-radius:8px;padding:14px 28px;">
					<a href="' . esc_url(admin_url('admin.php?page=Emsfb&state=setting')) . '" target="_blank" style="color:#ffffff;text-decoration:none;font-weight:700;font-size:16px;">'
						. esc_html__('Check my licence now', 'easy-form-builder') .
					'</a>
				</td>
			</tr>
		</table>';

		$html .= '<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="border-collapse:collapse;font-size:13px;color:#4b5563;">';
		foreach ($rows as $label => $value) {
			$html .= '<tr>'
				. '<td style="padding:6px 10px 6px 0;border-bottom:1px solid #e5e7eb;text-align:' . $align . ';white-space:nowrap;">' . $label . '</td>'
				. '<td style="padding:6px 0;border-bottom:1px solid #e5e7eb;text-align:' . $align . ';">' . $value . '</td>'
				. '</tr>';
		}
		$html .= '</table>';

		$html .= '<p style="margin:16px 0 0 0;font-size:13px;color:#6b7280;">' . sprintf(
			/* translators: 1: opening link tag, 2: closing link tag. */
			esc_html__('Still stuck? Send the details above to %1$sour support team%2$s and we will take it from there.', 'easy-form-builder'),
			'<a href="' . esc_url($support) . '" target="_blank" style="color:#202a8d;">',
			'</a>'
		) . '</p>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Turn a licence failure code into a sentence an administrator can act on.
	 *
	 * Every reason here means "no verdict was received", never "your licence is
	 * invalid", so the wording must not make a customer think they were
	 * rejected.
	 *
	 * @param string $reason Diagnostic reason recorded by the failed check.
	 * @return string
	 */
	private function license_failure_reason_text_efb($reason) {
		$reason = (string) $reason;

		if (strpos($reason, 'http_') === 0) {
			return esc_html__('The licence server answered with an error and could not confirm your licence.', 'easy-form-builder');
		}

		switch ($reason) {
			case 'request_failed':
			case 'probe_failed':
				return esc_html__('Your website could not reach the licence server &mdash; almost always a network, firewall or DNS restriction on the hosting side.', 'easy-form-builder');
			case 'unparsable_response':
			case 'missing_state':
			case 'unknown_state':
				return esc_html__('The licence server&rsquo;s answer arrived damaged, usually because a security plugin, proxy or CDN changed it on the way.', 'easy-form-builder');
		}

		return esc_html__('The licence check could not be completed.', 'easy-form-builder');
	}

	/**
	 * Show enough of the activation code to identify it, never the whole key.
	 *
	 * @param string $code Activation code.
	 * @return string
	 */
	private function mask_license_code_efb($code) {
		$code = (string) $code;
		if (strlen($code) <= 12) {
			return $code === '' ? '&mdash;' : str_repeat('*', strlen($code));
		}

		return substr($code, 0, 6) . str_repeat('*', 6) . substr($code, -4);
	}

	public function weekly_check_pro_efb($activeCode) {
		$ac_date = get_option('emsfb_pro_ac_date');
		$ac_date = strtotime($ac_date);
		$now = time();
		$diff = ($now - $ac_date) / (60 * 60 * 24);
		// F21: while the end of a subscription is 8 days away or less (or past while Pro is still on), ask every day
		// instead of every week (at most once per 20 hours), so a renewal or the end is seen within a day.
		$near_end = class_exists('\Emsfb\Renewal_Reminder') && \Emsfb\Renewal_Reminder::needs_daily_check();
		if ($diff > 7 || ($near_end && $diff >= 20 / 24)) {

			// update_pro_status_efb() is now the single place that decides what a
			// given outcome means, including the grace period for outages, so its
			// verdict is taken as-is rather than being overridden here.
			return (bool) $this->update_pro_status_efb($activeCode);
		}
		return true;
	}
	private function validated_pro_efb($s) {
		if (!isset($s) || '' === (string) $s) {
			return false;
		}

		// Resolved from the stored site URL, with HTTP_HOST only as a fallback:
		// under WP-CLI and WP-Cron there is no HTTP_HOST, so this used to compare
		// against md5('') and fail, switching Pro off during automated updates.
		foreach ($this->license_domain_candidates_efb() as $host) {
			if (md5($host) === $s) {
				return true;
			}
		}

		return false;
	}
	/** Upgrade audit U1: whether an activation code (as stored, "<hash>@…") passes the local domain check of this site. */
	public function code_valid_here_efb($code) {
		$code = (string) $code;
		return strlen($code) > 5 && $this->validated_pro_efb(explode('@', $code)[0]);
	}

	/** R23: whether the stored activation code (its option or the settings row) is encrypted under other security keys. */
	public function active_code_unreadable_efb() {
		return class_exists('\\Emsfb\\Setting_Secrets') && \Emsfb\Setting_Secrets::stored_unreadable(array('emsfb_pro_activeCode', 'activeCode'));
	}

	public function is_efb_pro($s=1) {

		if ($s == 1) {
			$is_pro = (int) get_option('emsfb_pro' ,2);
			if($is_pro==3){ return true; }
			if($is_pro != 1){ return false; }

			$activeCode = get_option('emsfb_pro_activeCode');
			if (empty($activeCode)) {

				// SEC-05: the option emsfb_settings no longer holds the code; the settings row does.
				$st = get_setting_Emsfb();
				$activeCode = is_object($st) && isset($st->activeCode) ? $st->activeCode : '';

				if(strlen($activeCode)>5){
					update_option('emsfb_pro_activeCode', $activeCode);
				}elseif ($this->active_code_unreadable_efb()) {
					/* R23: a code stored encrypted under other security keys (a moved site, new salts) is unreadable, not
					 * missing: nothing is deleted; Setting_Secrets::notice() asks for the code again. Review 2 S24: the plan
					 * is kept for a grace period only (Setting_Secrets::CODE_GRACE_DAYS, the notice counts the days down);
					 * then Pro is off as for a code of another domain (the stored code is kept, the card asks for it). */
					if (\Emsfb\Setting_Secrets::code_grace_left() > 0) {
						$this->emsfb_pro_log('is_efb_pro: the stored activation code cannot be decrypted (the security keys changed); the plan is kept for the grace period', 'pro_code_unreadable');
						return true;
					}
					update_option('emsfb_pro', 0);
					$this->license_lapse_cause_efb('domain');
					$this->emsfb_pro_log('is_efb_pro: the stored activation code still cannot be decrypted after the grace period; Pro is off until the code is entered again');
					return false;
				}else{
					delete_option('emsfb_pro');
					return false;
				}
			}

			$ac = explode('@', $activeCode)[0];
			if (class_exists('\Emsfb\Licence_Check') && ($lapse = \Emsfb\Licence_Check::lapsed())) {
				update_option('emsfb_pro', 0);
				$this->license_lapse_cause_efb($lapse);
				return false;
			}
			if($this->validated_pro_efb($ac)){
				if ($this->is_farsi_offline_license_efb()) {
					// Heartbeat so a Farsi site's Pro status can be confirmed in
					// wp-content/debug.log after the update (throttled to 12h).
					$this->emsfb_pro_log('is_efb_pro: farsi site - local activation code valid, license active (offline mode)', 'farsi_is_pro_ok');
				}
				// Answer from local state only. This runs during public form
				// rendering, and it used to fire the weekly licence round-trip
				// inline - making a real visitor wait for a 2s connectivity probe
				// plus a full API call, and letting that page view revoke the
				// licence. Revalidation now happens on the emsfb_revalidate_license
				// cron event; see cron_check_pro_efb().
				return true;
			}
			// A request under a name that is not the site's own address says nothing about the licence: no Pro for it,
			// and the site's plan stays as it is.
			if (!$this->is_own_host_request_efb()) return false;
			// Local code does not match this domain: stop granting Pro, but keep
			// the key so the customer can re-activate.
			update_option('emsfb_pro', 0);
			$this->license_lapse_cause_efb('domain');
			if ($this->is_farsi_offline_license_efb()) {
				$this->emsfb_pro_log('is_efb_pro: farsi site - local activation code INVALID for current domain, pro disabled');
			}
			return false;
		} else {
			$activeCode = explode('@', $s)[0];
			if ($this->validated_pro_efb($activeCode)) {
				/* A code typed in Settings: when the server says it is not a
				 * licence (not_exist / invalid_key / deactive), the site keeps the
				 * plan it had instead of dropping to "no plan". The weekly check
				 * (cron_check_pro_efb) calls update_pro_status_efb() directly and
				 * still records a lapsed licence. */
				$previous = array();
				// F21: the expiry date the server sent for the refused code must not replace the stored one.
				foreach (array('emsfb_pro', 'emsfb_pro_activeCode', 'emsfb_pro_ac_date', 'emsfb_license_info', 'emsfb_license_lapse_cause') as $option) {
					$previous[$option] = get_option($option, null);
				}
				$granted = $this->update_pro_status_efb($s);
				if (!$granted) {
					foreach ($previous as $option => $value) {
						if (null === $value) {
							delete_option($option);
						} else {
							update_option($option, $value);
						}
					}
				}
				return $granted;
			}
			/* A code that is not for this domain is refused without touching the
			 * site's licence: a typo in Settings used to set emsfb_pro to 0 and
			 * turn a working Pro or Free Plus site's forms off. */
		}
		return false;
	}

	/**
	 * Scheduled licence revalidation (emsfb_revalidate_license).
	 *
	 * Runs the remote check that is::efb_pro() used to run inline, so no visitor
	 * ever waits for the licence server and no page view can revoke a licence.
	 *
	 * @return bool|null Effective Pro state, or null when there is nothing to check.
	 */
	public function cron_check_pro_efb() {
		$is_pro = (int) get_option('emsfb_pro', 2);
		if (3 === $is_pro) {
			return true;
		}

		$activeCode = (string) get_option('emsfb_pro_activeCode', '');
		if (strlen($activeCode) < 5) {
			return null;
		}

		$granted = class_exists('\Emsfb\Licence_Check') && \Emsfb\Licence_Check::due() ? $this->update_pro_status_efb($activeCode) : $this->weekly_check_pro_efb($activeCode);
		// F21: the e-mail owed now (once per expiry date), decided without the network.
		if (class_exists('\Emsfb\Renewal_Reminder')) {
			\Emsfb\Renewal_Reminder::tick();
		}
		return $granted;
	}

	public function render_pro_gate_efb( $addon_name = '' ) {
		$pro_status = (int) get_option( 'emsfb_pro', -1 );

		// Free Plus has its own built-in features, but Pro add-ons require an
		// active Pro package. Treating package 3 as Pro here made an installed
		// paid add-on reachable after a confirmed Pro -> Free Plus downgrade.
		if ( $pro_status === 1 ) {
			return false;
		}

		// Since 4.3.1 Stripe and PayPal belong to Free Plus too: their admin
		// pages follow the same tier the Add-ons page installs them on.
		$tier_keys = array( 'Stripe' => 'AdnSPF', 'PayPal' => 'AdnPAP' );
		if ( $pro_status === 3 && isset( $tier_keys[ $addon_name ] )
			&& 3 === $this->addon_required_package_efb( $tier_keys[ $addon_name ] ) ) {
			return false;
		}

		$is_expired = ( $pro_status === 0 );

		$buy_url    = EMSFB_SERVER_URL . '/checkout';
		$btn_attrs  = ' target="_blank" rel="noopener noreferrer"';

		if ( $is_expired && class_exists( '\Emsfb\Renewal_Reminder' ) ) {
			// F21 E (Bug 1 and 2): the words follow why Pro is off, and the link never holds the activation code.
			$lapse     = \Emsfb\Renewal_Reminder::lapse_texts( $addon_name );
			$title     = esc_html( $lapse['title'] );
			$message   = preg_replace( '/\x01(.*?)\x02/s', '<bdi>$1</bdi>', esc_html( $lapse['body'] ) );
			$btn_url   = $lapse['url'];
			$btn_text  = esc_html( $lapse['button'] );
			$btn_attrs = $lapse['external'] ? $btn_attrs : '';
			$icon      = 'bi-exclamation-triangle-fill';
			$bg_class  = 'bg-dark text-warning';
		} elseif ( $is_expired ) {
			$title    = esc_html__( 'Pro features are paused on this site', 'easy-form-builder' );
			$message  = esc_html__( 'Your Easy Form Builder Pro subscription has ended. Your forms, entries and settings are all still here. Renew and Pro comes back as soon as the renewal is confirmed — no setup needed.', 'easy-form-builder' );
			$btn_url  = $buy_url;
			$btn_text = esc_html__( 'Renew Pro', 'easy-form-builder' );
			$icon     = 'bi-exclamation-triangle-fill';
			$bg_class = 'bg-dark text-warning';
		} else {
			$title   = esc_html__( 'Pro Version Required', 'easy-form-builder' );
			$message = sprintf(
				/* translators: %s: the add-on's name */
				esc_html__( 'The %s add-on is a Pro feature. Please upgrade to Easy Form Builder Pro to access this functionality.', 'easy-form-builder' ),
				'<strong>' . esc_html( $addon_name ) . '</strong>'
			);
			$btn_url  = $buy_url;
			$btn_text = esc_html__( 'Upgrade to Pro', 'easy-form-builder' );
			$icon     = 'bi-lock-fill';
			$bg_class = 'bg-dark text-info';
		}

		?>
		<div class="wrap" id="efb-pro-gate">
			<?php /* admin-efb.js, which a gated add-on page still loads, reads a page
			 * without #alert_efb as broken by a plugin conflict and replaces it, and it removes every child of
			 * #wpbody-content whose id does not name the plugin: the id keeps this card (QA3-006). */ ?>
			<div id="alert_efb" class="efb"></div>
			<?php /* QA r8 B3: the screen's level-one heading, for screen readers (the card's title is an h2). */ ?>
			<h1 class="screen-reader-text"><?php echo esc_html( $addon_name !== '' ? $addon_name : __( 'Easy Form Builder', 'easy-form-builder' ) ); ?></h1>
			<div class="efb mx-3 mt-5 mb-3 p-4 alert alert-light <?php echo esc_attr( $bg_class ); ?>" style="border-radius:12px; max-width:700px; margin:60px auto; text-align:center;">
				<i class="efb <?php echo esc_attr( $icon ); ?>" style="font-size:48px; display:block; margin-bottom:16px;"></i>
				<?php /* QA3-004: the card's own colour; WordPress' heading colour (#1d2327) on the dark card was 1.02:1. */ ?>
				<h2 style="margin:0 0 12px; font-size:1.4em; color:inherit;"><?php echo esc_html( $title ); ?></h2>
				<p style="font-size:1.05em; line-height:1.7; margin-bottom:20px;"><?php echo wp_kses( $message, array( 'bdi' => array(), 'strong' => array() ) ); ?></p>
				<a href="<?php echo esc_url( $btn_url ); ?>"<?php echo $btn_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed attributes ?> class="efb btn btn-primary btn-lg" style="padding:10px 32px; font-size:1.1em; border-radius:8px; text-decoration:none;">
					<?php echo esc_html( $btn_text ); ?>
				</a>
			</div>
		</div>
		<?php

		return true;
	}

	/**
	 * The card on the plugin's screens when Pro is off (emsfb_pro 0), shown in place of "Get Pro".
	 *
	 * F21 E: its words follow why Pro is off (Renewal_Reminder::lapse_texts(): the subscription ended, with its date
	 * and "Check again" when the server said so; a code of another domain; a long outage), never "expired" for a
	 * valid code (Bug 1); the link is the server's renew link or one without the activation code, escaped, with
	 * rel="noopener noreferrer" (Bug 2). The callers print it with wp_json_encode().
	 *
	 * @return string HTML.
	 */
	public function noti_expire_efb() {
		if (class_exists('\Emsfb\Renewal_Reminder')) {
			return \Emsfb\Renewal_Reminder::expired_card_html();
		}
		$title = esc_html__('Pro features are paused on this site', 'easy-form-builder');
		return '<div class="efb mx-3 mt-4 mb-3 pd-5 alert alert-light buy-noti alert-dismissible bg-dark text-warning"><strong class="efb text-warning">' . $title . '</strong><br><a class="efb alert-link fw-bold text-info" href="' . esc_url(EMSFB_SERVER_URL . '/checkout') . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Renew Pro', 'easy-form-builder') . '</a><button type="button" class="efb btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
	}

	public function delete_old_rows_emsfb_stts_() {
		global $wpdb;

		$date_limit = gmdate('Y-m-d', strtotime('-8 days'));

		$table_name_stts =  $wpdb->prefix . 'emsfb_stts_';
		 $wpdb->query(
			 $wpdb->prepare(
				"DELETE FROM $table_name_stts WHERE date < %s",
				$date_limit
			)
		);

		$table_name_temp_links =  $wpdb->prefix . 'emsfb_temp_links';
		$table_exists = get_option('emsfb_temp_links_table_exists' , false);

		if ($table_exists === false) {

			$table_exists =  $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_name_temp_links)) == $table_name_temp_links;
			update_option('emsfb_temp_links_table_exists', $table_exists);
		}
		if ($table_exists) {
			 $wpdb->query(
				 $wpdb->prepare(
					"DELETE FROM $table_name_temp_links WHERE created_at < %s",
					$date_limit
				)
			);
			return true;
		}

		return false;
	}

	public function allowed_properties_thml_efb(){
		return array(

			'color', 'background', 'background-color', 'background-image', 'background-position',
			'background-repeat', 'background-size', 'background-attachment', 'background-clip', 'background-origin',
			'border-image', 'border-image-source', 'border-image-slice', 'border-image-width', 'border-image-outset', 'border-image-repeat',

			'font', 'font-family', 'font-size', 'font-style', 'font-variant', 'font-weight',
			'letter-spacing', 'line-height', 'text-align', 'text-decoration', 'text-indent',
			'text-overflow', 'text-shadow', 'text-transform', 'white-space', 'word-break', 'word-spacing',
			'direction', 'unicode-bidi', 'writing-mode', 'hyphens',

			'width', 'height', 'min-width', 'min-height', 'max-width', 'max-height',
			'margin', 'margin-top', 'margin-right', 'margin-bottom', 'margin-left',
			'padding', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left',
			'box-sizing', 'overflow', 'overflow-x', 'overflow-y', 'aspect-ratio',

			'border', 'border-width', 'border-style', 'border-color', 'border-top', 'border-right', 'border-bottom', 'border-left',
			'border-top-width', 'border-right-width', 'border-bottom-width', 'border-left-width',
			'border-radius', 'outline', 'outline-width', 'outline-style', 'outline-color',
			'border-collapse', 'border-spacing', 'border-image', 'border-image-source', 'border-image-slice', 'border-image-width', 'border-image-outset', 'border-image-repeat',

			'box-shadow', 'box-sizing', 'box-decoration-break',

			'position', 'top', 'right', 'bottom', 'left', 'z-index',
			'float', 'clear', 'vertical-align', 'clip',

			'display', 'flex', 'flex-grow', 'flex-shrink', 'flex-basis',
			'align-items', 'align-content', 'align-self', 'justify-content', 'order',
			'grid', 'grid-template-rows', 'grid-template-columns', 'grid-template-areas',
			'grid-area', 'row-gap', 'column-gap', 'gap', 'place-items', 'place-content', 'place-self',

			'animation', 'animation-name', 'animation-duration', 'animation-timing-function', 'animation-delay',
			'animation-iteration-count', 'animation-direction', 'animation-fill-mode', 'animation-play-state',
			'transition', 'transition-property', 'transition-duration', 'transition-timing-function', 'transition-delay',

			'border-collapse', 'border-spacing', 'caption-side', 'empty-cells', 'table-layout','collapse',

			'cursor', 'opacity', 'clip-path', 'filter', 'backface-visibility', 'visibility',
			'transform', 'transform-origin', 'transform-style', 'perspective', 'perspective-origin',
			'pointer-events', 'resize', 'scroll-behavior', 'user-select', 'will-change',
			'isolation', 'contain', 'mix-blend-mode', 'object-fit', 'object-position', 'overflow-wrap',
			'shape-outside', 'shape-margin', 'shape-image-threshold'
		);
	}

	public function sanitize_full_html_efb($html) {

		$global_attributes = array(
			'class' => true,
			'id' => true,
			'style' => true,
			'title' => true,
			'data-*' => true,
			'aria-*' => true,
		);

		$allowed_properties = $this->allowed_properties_thml_efb();

		$current_domain = wp_parse_url(home_url(), PHP_URL_HOST);

		$allowed_tags = array(
			'html' => array('xmlns' => true, 'lang' => true, 'dir' => true, 'xmlns:v' => true, 'xmlns:o' => true),
			'head' => array(),
			'body' => array_merge($global_attributes, array('bgcolor' => true)),
			'style' => array('type' => true, 'media' => true),
			'a' => array_merge($global_attributes, array(
				'href' => true,
				'title' => true,
				'rel' => true,
				'target' => true
			)),
			'abbr' => array_merge($global_attributes, array('title' => true)),
			'address' => $global_attributes,
			'area' => array_merge($global_attributes, array(
				'alt' => true,
				'coords' => true,
				'href' => true,
				'shape' => true,
				'target' => true,
			)),
			'article' => $global_attributes,
			'aside' => $global_attributes,
			'audio' => array_merge($global_attributes, array(
				'autoplay' => true,
				'controls' => true,
				'loop' => true,
				'muted' => true,
				'preload' => true,
				'src' => true,
			)),
			'b' => $global_attributes,
			'blockquote' => array_merge($global_attributes, array('cite' => true)),
			'br' => $global_attributes,
			'button' => array_merge($global_attributes, array(
				'disabled' => true,
				'name' => true,
				'type' => true,
				'value' => true,
			)),
			'canvas' => array_merge($global_attributes, array('height' => true, 'width' => true)),
			'caption' => $global_attributes,
			'code' => $global_attributes,
			'col' => array_merge($global_attributes, array('span' => true, 'width' => true)),
			'colgroup' => array_merge($global_attributes, array('span' => true)),
			'data' => array_merge($global_attributes, array('value' => true)),
			'datalist' => $global_attributes,
			'div' => $global_attributes,
			'em' => $global_attributes,
			'figure' => $global_attributes,
			'figcaption' => $global_attributes,
			'footer' => $global_attributes,
			'h1' => $global_attributes,
			'h2' => $global_attributes,
			'h3' => $global_attributes,
			'h4' => $global_attributes,
			'h5' => $global_attributes,
			'h6' => $global_attributes,
			'header' => $global_attributes,
			'hr' => $global_attributes,
			'i' => $global_attributes,
			'iframe' => array_merge($global_attributes, array(
				'src' => true,
				'width' => true,
				'height' => true,
				'frameborder' => true,
				'allowfullscreen' => true,
			)),
			'img' => array_merge($global_attributes, array(
				'src' => true,
				'alt' => true,
				'width' => true,
				'height' => true,
			)),
			'label' => array_merge($global_attributes, array('for' => true)),
			'li' => $global_attributes,
			'meta' => array_merge($global_attributes, array(
				'name' => true,
				'content' => true,
				'charset' => true,
				'http-equiv' => true,
			)),
			'nav' => $global_attributes,
			'ol' => array_merge($global_attributes, array('start' => true, 'type' => true)),
			'p' => $global_attributes,
			'pre' => $global_attributes,
			'section' => $global_attributes,
			'span' => $global_attributes,
			'strong' => $global_attributes,
			'sub' => $global_attributes,
			'sup' => $global_attributes,
			'table' => array_merge($global_attributes, array(
				'border' => true,
				'cellpadding' => true,
				'cellspacing' => true,
				'width' => true,
				'role' => true,
				'align' => true,
			)),
			'tbody' => $global_attributes,
			'td' => array_merge($global_attributes, array(
				'colspan' => true,
				'rowspan' => true,
				'align' => true,
				'valign' => true,
				'width' => true,
			)),
			'textarea' => array_merge($global_attributes, array(
				'name' => true,
				'rows' => true,
				'cols' => true,
				'placeholder' => true,
				'required' => true,
			)),
			'tfoot' => $global_attributes,
			'th' => array_merge($global_attributes, array('colspan' => true, 'rowspan' => true, 'scope' => true)),
			'thead' => $global_attributes,
			'tr' => $global_attributes,
			'ul' => $global_attributes,
			'video' => array_merge($global_attributes, array(
				'autoplay' => true,
				'controls' => true,
				'loop' => true,
				'muted' => true,
				'preload' => true,
				'src' => true,
				'width' => true,
				'height' => true,
			)),
			'iframe' => array_merge($global_attributes, array(
				'src' => true,
				'width' => true,
				'height' => true,
				'frameborder' => true,
				'scrolling' => true,
				'allowscriptaccess' => true,
				'allowfullscreen' => true,
			)),
		);

		return self::map_style_efb(self::kses_html_code_efb($html, $allowed_tags, array_merge(wp_allowed_protocols(), array('data'))), function ($css) {
			return esc_attr($this->sanitize_style_attribute_efb(html_entity_decode($css, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
		});
	}

	/** $html with $fn applied to the value of each tag's own style attribute (text in another attribute is not one). */
	private static function map_style_efb($html, $fn) {
		$out = preg_replace_callback('/<[a-z][^<>]*>/i', function ($tag) use ($fn) {
			return (string) preg_replace_callback('/([^\s"\'=<>\/]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/', function ($a) use ($fn) {
				return strtolower($a[1]) === 'style' ? 'style="' . $fn(isset($a[3]) ? $a[3] : $a[2]) . '"' : $a[0];
			}, $tag[0]);
		}, (string) $html);
		return is_string($out) ? $out : (string) $html;
	}

	public function send_email_noti_sid_plugins_efb($status){

		if (!class_exists('EmsfbEmailHandler')) {
			$email_handler_file = EMSFB_PLUGIN_DIRECTORY . 'includes/class-email-handler.php';
			if (file_exists($email_handler_file)) {
				require_once $email_handler_file;
			} else {
				return false;
			}
		}

		$emailHandler = new EmsfbEmailHandler();
		return $emailHandler->send_email_noti_sid_plugins_efb($status);

	}

	public function validate_url_efb($url) {
			$lower = strtolower(preg_replace('/\s+/', '', $url));
			if (strpos($lower, 'javascript:') !== false ||
			    strpos($lower, 'vbscript:') !== false ||
			    strpos($lower, 'data:text/html') !== false ||
			    strpos($lower, 'data:application') !== false) {
				return '';
			}

			return esc_url($url);
		}

	public function sanitize_style_attribute_efb($style) {
				$allowed_properties = $this->allowed_properties_thml_efb();
				$style_rules = explode(';', $style);
				$sanitized_rules = array();

				foreach ($style_rules as $rule) {
					if (strpos($rule, ':') !== false) {
						list($property, $value) = explode(':', $rule, 2);
						$property = trim($property);
						$value = trim($value);

						$lower_val = strtolower(preg_replace('/\s+/', '', $value));
						if (strpos($lower_val, 'expression(') !== false ||
						    strpos($lower_val, '-moz-binding') !== false ||
						    strpos($lower_val, 'behavior:') !== false ||
						    strpos($lower_val, 'javascript:') !== false ||
						    strpos($lower_val, 'vbscript:') !== false) {
							continue;
						}

						if ( !is_null($property) && in_array($property, $allowed_properties)) {
							if (strpos($value, 'url(') !== false) {
								preg_match('/url\(["\']?([^"\')]+)["\']?\)/i', $value, $matches);
								if (isset($matches[1]) && $this->validate_url_efb($matches[1])) {
									$sanitized_rules[] = $property . ': ' . $value;
								}
							} else {
								$sanitized_rules[] = $property . ': ' . $value;
							}
						}
					}
				}

				return implode('; ', $sanitized_rules);
	}

	function ensure_trailing_colon_efb(string $s, string $colon = ':'): string
	{

		$punctClass = '[:：\.\!\?\…‥。！？｡．؟\x{06D4}؛;;‽‼⁇⁈⁉⸮።፧။។៕։\x{0964}\x{0965}\x{0589}\x{1362}\x{104B}\x{17D4}\x{17D5}\x{05C3}]';

		if (preg_match('/' . $punctClass . '/u', $s)) {
			return $s;
		}

		$closersRe = '(?:\p{Pe}|\p{Pf}|["\'»”’）\)\]】］｝〉》」』〕〗])*';
		if (preg_match('/(?P<closers>' . $closersRe . ')(?P<spaces>[\s\x{00A0}\x{202F}]*)$/u', $s, $m)) {
			$endClosers = $m['closers'];
			$endSpaces  = $m['spaces'];

			$s = preg_replace('/' . $closersRe . '[\s\x{00A0}\x{202F}]*$/u', '', $s);
		} else {
			$endClosers = '';
			$endSpaces  = '';
		}

		if (!preg_match('/\s$/u', $s)) {
			$s .= ' ';
		}

		return $s . $colon . $endClosers . $endSpaces;
	}

	function fun_get_addons_list_efb($ac = null){

		$addons = array_fill_keys( $this->get_all_addon_keys_efb(), 0 );

		if ( is_object( $ac ) ) {
			foreach ( $addons as $addon_key => $default_value ) {
				if ( property_exists( $ac, $addon_key ) ) {
					$addons[$addon_key] = intval( $ac->{$addon_key} );
					continue;
				}

				$legacy_value = get_option( 'emsfb_addon_' . $addon_key, false );
				if ( $legacy_value !== false ) {
					$addons[$addon_key] = intval( $legacy_value );
				}
			}
		}

		return $addons;
	}

	function user_permission_efb_admin_dashboard(){

		if ( is_user_logged_in() && (current_user_can('manage_options') || current_user_can('Emsfb')) ) {
			return true;
		}
		return false;
	}

	/**
	 * QA4-002: site-wide settings, credentials, add-ons, Development Mode, the file cleanup and the plan are the
	 * administrator's (manage_options). The Emsfb capability alone keeps forms and entries only (who may do what:
	 * docs/EFB-CORE-KNOWLEDGE-BASE.en.md, "Who may do what").
	 */
	function user_permission_efb_site_settings(){
		return is_user_logged_in() && current_user_can('manage_options');
	}

	/** Whether this request holds the settings lock, and how many times over (set_setting_Emsfb(); Payments\Keys_Back around several writes). */
	private static $settings_lock_held_efb = 0;

	/** What this request wrote into the lock's row ("time.number"): it lets go only of that row. */
	private static $settings_lock_value_efb = '';

	/**
	 * The settings lock: one row in wp_options made with INSERT IGNORE (the way WordPress' own WP_Upgrader::create_lock()
	 * does it), so only one request at a time reads, merges and writes the settings row. A lock older than 15 seconds
	 * is a request that died holding it and is taken over (if it wakes after all, it leaves the new holder's row alone);
	 * then this call tries once more even without waiting. When it cannot be had within 5 seconds the write goes on
	 * without it (as before) rather than losing the save.
	 *
	 * @param bool $acquire true takes it, false lets it go.
	 * @param int  $wait    Seconds to wait for it (0: one try).
	 * @return bool Whether this request holds it (acquire) / true (release).
	 */
	public static function settings_lock_efb($acquire, $wait = 5) {
		global $wpdb;
		if (!is_object($wpdb) || empty($wpdb->options)) {
			return false;
		}
		$name = 'emsfb_setting_lock';
		if (!$acquire) {
			if (self::$settings_lock_held_efb && !--self::$settings_lock_held_efb) {
				$wpdb->query($wpdb->prepare("DELETE FROM `{$wpdb->options}` WHERE option_name = %s AND option_value = %s", $name, self::$settings_lock_value_efb));
			}
			return true;
		}
		if (self::$settings_lock_held_efb) {
			self::$settings_lock_held_efb++;
			return true;
		}
		$deadline = microtime(true) + $wait;
		$suppress = $wpdb->suppress_errors(true);
		do {
			$again = false;
			$value = time() . '.' . random_int(1, 999999999);
			$got = $wpdb->query($wpdb->prepare("INSERT IGNORE INTO `{$wpdb->options}` (`option_name`, `option_value`, `autoload`) VALUES (%s, %s, 'no') /* LOCK */", $name, $value));
			if ($got) {
				self::$settings_lock_held_efb = 1;
				self::$settings_lock_value_efb = $value;
				break;
			}
			$since = (string) $wpdb->get_var($wpdb->prepare("SELECT option_value FROM `{$wpdb->options}` WHERE option_name = %s", $name));
			if ((int) $since > 0 && (int) $since < time() - 15) {
				$again = (bool) $wpdb->query($wpdb->prepare("DELETE FROM `{$wpdb->options}` WHERE option_name = %s AND option_value = %s", $name, $since));
				continue;
			}
			usleep(25000);
		} while ($again || microtime(true) < $deadline);
		$wpdb->suppress_errors($suppress);
		return self::$settings_lock_held_efb > 0;
	}

	public static function set_setting_Emsfb ($newSettings, $email = '')
    {
        if (empty($newSettings)) {
            return false;
        }

        $json = '';
        if(is_object($newSettings) || is_array($newSettings)){
            if (is_array($newSettings) && isset($newSettings[0]) && in_array($newSettings[0], ['{', '['], true) && count($newSettings) > 20) {
                $keys = array_keys($newSettings);
                $is_char_map = true;
                $expected = 0;
                foreach ($keys as $key) {
                    if (!is_int($key) || $key !== $expected || !is_string($newSettings[$key]) || strlen($newSettings[$key]) > 8) {
                        $is_char_map = false;
                        break;
                    }
                    $expected++;
                }
                if ($is_char_map) {
                    $candidate = implode('', $newSettings);
                    $candidate_decoded = json_decode($candidate);
                    if (is_object($candidate_decoded) || is_array($candidate_decoded)) {
                        $json = $candidate;
                    }
                }
            }
            if ($json === '') {
                $json = json_encode($newSettings, JSON_UNESCAPED_UNICODE);
            }
        }else{

            $json = emsfb_json_normalize_efb($newSettings);

            if (json_decode($json) === null && json_last_error() !== JSON_ERROR_NONE) {
                return false;
            }
        }

        if ($json === false) {
            return false;
        }

        global $wpdb;
        $table_name = $wpdb->prefix . "emsfb_setting";

        /* One settings write at a time (a short lock, released on every way out): the stored row is read, merged
         * and written, and the option and transient copies are set, before the next writer reads the row. */
        self::settings_lock_efb(true);
        try {

        /* Wipe guard: version bumps and cache-heal paths sometimes rebuild the
         * settings from a stale copy that silently lost fields (payment keys,
         * SMTP, captcha...). A deliberate change always sends the property
         * (possibly empty); a property that is entirely absent from the new
         * payload but exists in the stored row means the caller never saw it —
         * keep the stored value instead of dropping it.
         *
         * Whole-row writers (read the settings, change one key, hand the whole
         * object back) race: a property the caller hands back exactly as this
         * request read it (settings_base_efb()) while another request has changed
         * it in the row since is that request's change, not this caller's, so the
         * stored value is kept (a three-way merge per property). */
        $new_decoded = json_decode($json);
        if (is_object($new_decoded)) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table_name is built from $wpdb->prefix
            $existing_raw = $wpdb->get_var("SELECT setting FROM `{$table_name}` ORDER BY id DESC LIMIT 1");
            $existing = $existing_sealed = emsfb_json_decode_efb($existing_raw);
            $secrets = class_exists('\Emsfb\Setting_Secrets');
            if ($secrets) $existing = \Emsfb\Setting_Secrets::open($existing_sealed); // SEC-05: merged in plain text
            if (is_object($existing)) {
                $base = class_exists('\Emsfb') && method_exists('\Emsfb', 'settings_base_efb') ? \Emsfb::settings_base_efb() : null;
                $same = function ($a, $b) { return wp_json_encode($a) === wp_json_encode($b); };
                $merged = false;
                foreach (get_object_vars($existing) as $k => $v) {
                    if (!property_exists($new_decoded, $k)) {
                        $new_decoded->$k = $v;
                        $merged = true;
                    } elseif (is_object($base) && property_exists($base, $k) && $same($new_decoded->$k, $base->$k) && !$same($v, $base->$k)) {
                        $new_decoded->$k = $v;
                        $merged = true;
                    }
                }
                if ($merged) {
                    $json = wp_json_encode($new_decoded, JSON_UNESCAPED_UNICODE);
                }
            }
            // SEC-05: the secrets are stored encrypted (an unchanged one keeps its stored text).
            if ($secrets) {
                $sealed = \Emsfb\Setting_Secrets::seal($new_decoded, $existing_sealed, $sealed_changed);
                if ($sealed_changed) $json = wp_json_encode($sealed, JSON_UNESCAPED_UNICODE);
            }
        }

        $count = $wpdb->get_var("SELECT COUNT(*) FROM {$table_name}");

        if ($count > 2) {

            $last_id = $wpdb->get_var("SELECT MAX(id) FROM {$table_name}");

            $written = $wpdb->update(
                $table_name,
                [
                    'setting' => $json,
                    'edit_by' => get_current_user_id(),
                    'date'    => wp_date('Y-m-d H:i:s'),
                    'email'   => $email
                ],
                ['id' => $last_id],
                ['%s', '%d', '%s', '%s'],
                ['%d']
            );
        } else {

            $written = $wpdb->insert(
                $table_name,
                [
                    'setting' => $json,
                    'edit_by' => get_current_user_id(),
                    'date'    => wp_date('Y-m-d H:i:s'),
                    'email'   => $email
                ],
                ['%s', '%d', '%s', '%s']
            );
        }

        /* The table is the source of truth. When its write fails (a lost connection, a full disk, a table that is
         * gone), the option, the transient and the caches keep what the table holds, so no screen shows settings
         * that a cache expiry would take back; the caller is told (false). 0 rows from update() is not a failure:
         * the row already held this JSON. */
        if ($written === false || (isset($wpdb->last_error) && is_string($wpdb->last_error) && $wpdb->last_error !== '')) {
            return false;
        }

        if (method_exists('Emsfb', 'settings_option_efb')) \Emsfb::settings_option_efb($json); else update_option('emsfb_settings', $json); // SEC-05
        set_transient('emsfb_settings_transient', $json, 1800);
        // What this request now holds: a later write in the same request merges against it.
        if (class_exists('\Emsfb') && method_exists('\Emsfb', 'settings_base_efb')) {
            \Emsfb::settings_base_efb($json);
        }

        } finally {
            self::settings_lock_efb(false);
        }

        $decoded_for_sync = json_decode($json);
        if ($decoded_for_sync !== null && isset($decoded_for_sync->package_type)) {
            $synced_pt = intval($decoded_for_sync->package_type);
            // Q58 (P2 close-ux): Pro only with an activation code (in the row, the option, or stored but unreadable);
            // a row that says Pro without one means Free Plus, never "Pro, no code" (every Pro and Free Plus field
            // "unavailable" for visitors). A site with a code is never changed.
            if ($synced_pt === 1 && method_exists('\Emsfb', 'has_activation_code_efb') && !\Emsfb::has_activation_code_efb($decoded_for_sync)) $synced_pt = 3;
            if (in_array($synced_pt, [0, 1, 2, 3], true)) {
                $current_pro = get_option('emsfb_pro');
                // r7 A4 (decision 23): a write never lowers a working Pro that has its code (a stale row or tab); a plan
                // change (Free, Free Plus, the code removed) sets emsfb_pro itself first.
                if ($synced_pt !== 1 && intval($current_pro) === 1 && method_exists('\Emsfb', 'has_activation_code_efb') && \Emsfb::has_activation_code_efb($decoded_for_sync)) $synced_pt = 1;
                if (intval($current_pro) !== $synced_pt) {
                    update_option('emsfb_pro', $synced_pt);
                }
            }
        }

        wp_cache_delete('settings:decoded', 'emsfb');
        wp_cache_delete('settings:pub', 'emsfb');
        wp_cache_delete('settings:raw', 'emsfb');
        /* The public submit handler caches the settings under its own key with
         * no expiry. Leaving it behind meant that on sites with a persistent
         * object cache, turning "This site can send emails" on never reached
         * form submissions - they kept reading the pre-save copy. */
        wp_cache_delete('emsfb_settings', 'emsfb');

        get_setting_Emsfb('_clear_cache');

        return true;
    }

}
