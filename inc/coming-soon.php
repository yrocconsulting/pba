<?php
/**
 * Branded "Coming soon" screen.
 *
 * While pba_coming_soon is on, visitors who are not logged in get a standalone
 * coming-soon page with HTTP 503 + Retry-After (search engines treat it as
 * temporary and keep their index). Logged-in users see the real site.
 * Anyone with the preview link (?pba_preview=<pba_preview_key>) gets a cookie
 * and sees the real site too.
 *
 * WP Admin, login, the REST API, admin-post (booking form) and cron are never
 * blocked.
 *
 * @package prestige-bass
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	function () {
		register_setting(
			'general',
			'pba_coming_soon',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => 'rest_sanitize_boolean',
				'show_in_rest'      => true,
				'default'           => false,
			)
		);
		register_setting(
			'general',
			'pba_preview_key',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_key',
				'show_in_rest'      => true,
				'default'           => '',
			)
		);
	}
);

add_action(
	'admin_init',
	function () {
		add_settings_field(
			'pba_coming_soon',
			'Coming soon mode',
			function () {
				$key  = get_option( 'pba_preview_key', '' );
				$link = $key ? home_url( '/?pba_preview=' . $key ) : '';
				printf(
					'<label><input type="checkbox" name="pba_coming_soon" value="1" %s> Show the coming-soon screen to visitors who are not logged in</label>%s',
					checked( (bool) get_option( 'pba_coming_soon', false ), true, false ),
					$link ? '<p class="description">Private preview link: <code>' . esc_html( $link ) . '</code></p>' : ''
				);
			},
			'general'
		);
	}
);

/**
 * Whether the current visitor may see the real site.
 */
function pba_can_bypass_coming_soon() {
	if ( is_user_logged_in() ) {
		return true;
	}
	$key = (string) get_option( 'pba_preview_key', '' );
	if ( '' === $key ) {
		return false;
	}
	// phpcs:disable WordPress.Security.NonceVerification
	if ( isset( $_GET['pba_preview'] ) && hash_equals( $key, sanitize_key( wp_unslash( $_GET['pba_preview'] ) ) ) ) {
		// EasyWP's page cache strips Set-Cookie headers, so the browser sets the
		// remember-me cookie itself (see the wp_head hook below).
		$GLOBALS['pba_set_preview_cookie'] = hash_hmac( 'sha256', $key, wp_salt() );
		return true;
	}
	if ( isset( $_COOKIE['pba_preview'] ) && hash_equals( hash_hmac( 'sha256', $key, wp_salt() ), (string) $_COOKIE['pba_preview'] ) ) {
		return true;
	}
	// phpcs:enable
	return false;
}

add_action(
	'template_redirect',
	function () {
		if ( ! get_option( 'pba_coming_soon', false ) ) {
			return;
		}
		if ( pba_can_bypass_coming_soon() ) {
			// Never let the page cache keep a copy of the real site while it is hidden.
			nocache_headers();
			header( 'Cache-Control: private, no-cache, no-store, must-revalidate' );
			return;
		}
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		pba_render_coming_soon();
		exit;
	},
	0
);

add_action(
	'wp_head',
	function () {
		if ( empty( $GLOBALS['pba_set_preview_cookie'] ) ) {
			return;
		}
		printf(
			"<script>document.cookie='pba_preview=%s; path=/; max-age=%d; secure; samesite=lax';</script>\n",
			esc_js( $GLOBALS['pba_set_preview_cookie'] ),
			30 * DAY_IN_SECONDS
		);
	},
	1
);

/**
 * Output the standalone coming-soon page.
 */
function pba_render_coming_soon() {
	status_header( 503 );
	header( 'Retry-After: 86400' );
	header( 'Cache-Control: no-cache, no-store, must-revalidate' );
	nocache_headers();

	$name  = get_bloginfo( 'name' );
	$uri   = get_template_directory_uri();
	$icon  = get_site_icon_url( 192 );
	$share = function_exists( 'pba_share_image' ) ? pba_share_image() : null;
	$desc  = 'Guided bass fishing on Percy Priest Lake near Nashville, TN. New website coming soon.';
	?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<meta name="theme-color" content="#070707">
<title><?php echo esc_html( $name ); ?> | Coming Soon</title>
<meta name="description" content="<?php echo esc_attr( $desc ); ?>">
<meta property="og:title" content="<?php echo esc_attr( $name ); ?> | Coming Soon">
<meta property="og:description" content="<?php echo esc_attr( $desc ); ?>">
<meta property="og:url" content="<?php echo esc_url( home_url( '/' ) ); ?>">
<meta property="og:type" content="website">
<?php if ( $share ) : ?>
<meta property="og:image" content="<?php echo esc_url( $share[0] ); ?>">
<meta name="twitter:card" content="summary_large_image">
<?php endif; ?>
<?php if ( $icon ) : ?>
<link rel="icon" href="<?php echo esc_url( $icon ); ?>">
<link rel="apple-touch-icon" href="<?php echo esc_url( $icon ); ?>">
<?php endif; ?>
<link rel="preload" href="<?php echo esc_url( $uri . '/assets/fonts/big-shoulders-display.woff2' ); ?>" as="font" type="font/woff2" crossorigin>
<style>
@font-face{font-family:"BSD";font-weight:500 900;font-display:swap;src:url(<?php echo esc_url( $uri . '/assets/fonts/big-shoulders-display.woff2' ); ?>) format("woff2")}
@font-face{font-family:"BC";font-weight:600;font-display:swap;src:url(<?php echo esc_url( $uri . '/assets/fonts/barlow-condensed-600.woff2' ); ?>) format("woff2")}
:root{--ink:#070707;--bone:#f3efe6;--gold:#d4af37;--gl:#f2d675;--foil:linear-gradient(115deg,#9c7a1c 0%,#f2d675 42%,#d4af37 58%,#9c7a1c 100%)}
*{box-sizing:border-box}
html,body{margin:0;height:100%;background:var(--ink);color:var(--bone);font-family:"BC",system-ui,sans-serif}
body{min-height:100svh;display:grid;place-items:center;overflow:hidden;position:relative;
 background:radial-gradient(ellipse 60% 55% at 50% 45%,rgba(212,175,55,.14),transparent 70%),radial-gradient(ellipse 120% 90% at 50% 50%,transparent 55%,rgba(0,0,0,.7) 100%),var(--ink)}
.topo{position:fixed;inset:-10%;background:url(<?php echo esc_url( $uri . '/assets/img/contours.svg' ); ?>) center/cover no-repeat;opacity:.13;
 -webkit-mask:radial-gradient(ellipse 70% 70% at 50% 50%,#000 20%,transparent 75%);mask:radial-gradient(ellipse 70% 70% at 50% 50%,#000 20%,transparent 75%);pointer-events:none}
.sonar{position:fixed;left:50%;top:50%;width:150vmax;aspect-ratio:1;transform:translate(-50%,-50%);pointer-events:none;
 -webkit-mask:radial-gradient(circle,#000 0,transparent 55%);mask:radial-gradient(circle,#000 0,transparent 55%)}
.sonar span{position:absolute;inset:0;margin:auto;width:16%;aspect-ratio:1;border-radius:50%;border:1px solid var(--gold);opacity:0;animation:ping 6s cubic-bezier(.2,.6,.3,1) infinite}
.sonar span:nth-child(2){animation-delay:2s}.sonar span:nth-child(3){animation-delay:4s}
.sweep{position:absolute;inset:0;border-radius:50%;background:conic-gradient(from 0deg,transparent 0 290deg,rgba(212,175,55,.05) 320deg,rgba(212,175,55,.12) 357deg,rgba(242,214,117,.28) 360deg);animation:spin 9s linear infinite}
@keyframes ping{0%{transform:scale(.2);opacity:.9}100%{transform:scale(5.5);opacity:0}}
@keyframes spin{to{transform:rotate(360deg)}}
main{position:relative;z-index:1;text-align:center;padding:2rem 1.25rem;max-width:860px}
.mark{width:84px;height:84px;margin:0 auto 2.25rem;position:relative}
.mark i{position:absolute;inset:0;border:2px solid var(--gold);transform:rotate(45deg)}
.mark b{position:absolute;inset:14px;transform:rotate(45deg);background:var(--foil)}
.mark em{position:absolute;inset:0;display:grid;place-items:center;font:normal 900 19px "BSD",Impact,sans-serif;color:var(--ink)}
.eyebrow{display:inline-flex;align-items:center;gap:.8rem;color:var(--gold);text-transform:uppercase;letter-spacing:.32em;font-size:.8rem;margin:0 0 1.1rem}
.eyebrow:before,.eyebrow:after{content:"";width:2rem;height:1px;background:var(--gold)}
h1{margin:0;font:900 clamp(3.6rem,13vw,9.5rem)/.86 "BSD",Impact,sans-serif;text-transform:uppercase;letter-spacing:-.005em}
h1 span{display:block;background:var(--foil);background-size:200% 100%;-webkit-background-clip:text;background-clip:text;color:transparent;animation:shim 7s ease-in-out infinite}
@keyframes shim{0%,100%{background-position:0 0}50%{background-position:100% 0}}
.brand{margin:1.4rem 0 .4rem;font:800 clamp(1.3rem,3.2vw,2rem)/1 "BSD",Impact,sans-serif;text-transform:uppercase;letter-spacing:.08em}
.sub{margin:0;color:#bdb6a6;text-transform:uppercase;letter-spacing:.2em;font-size:clamp(.72rem,1.6vw,.9rem)}
.credit{position:fixed;left:0;right:0;bottom:1.25rem;text-align:center;font-size:.72rem;letter-spacing:.12em;color:#7a7a7a;text-transform:uppercase;z-index:1}
.credit b{color:var(--gold);font-weight:600}
@media (prefers-reduced-motion:reduce){.sonar span,.sweep,h1 span{animation:none}.sonar span{opacity:.25}}
</style>
</head>
<body>
<div class="topo" aria-hidden="true"></div>
<div class="sonar" aria-hidden="true"><div class="sweep"></div><span></span><span></span><span></span></div>
<main>
	<div class="mark" aria-hidden="true"><i></i><b></b><em>PBA</em></div>
	<p class="eyebrow">Percy Priest Lake &middot; Nashville, TN</p>
	<h1>Coming <span>soon.</span></h1>
	<p class="brand"><?php echo esc_html( $name ); ?></p>
	<p class="sub">Guided bass fishing &middot; Live forward-facing sonar</p>
</main>
<p class="credit">Produced and Powered by <b>PMC</b></p>
</body>
</html>
	<?php
}
