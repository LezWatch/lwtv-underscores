<?php
/**
 * LWTV functions and definitions
 *
 * @package LWTV Custom Theme
 */

// Versioning for efficient developers.
if ( ! defined( 'LWTV_THEME_VERSION' ) ) {
	$versions = array();

	// Automatically updated by the build script. Update ./package.json to change this.
	$versions['lwtv-underscores'] = '8.1.5';

	// Automatically updated by the build script.
	$versions['bootstrap'] = '6.0.0-alpha.2';

	// MANUAL. Bump when you update the dark mode css.
	$versions['bootstrap_dark'] = '1.2.0';

	// Automatically updated by the build script. Update ./plugins/lwtv-plugin/php/blocks/package.json to change this.
	$versions['lwtv-blocks'] = '1.1.1';

	define( 'LWTV_THEME_VERSION', $versions );
}

/**
 * Set the content width based on the theme's design and stylesheet.
 */
if ( ! isset( $content_width ) ) {
	$content_width = 825; /* pixels */
}

/**
 * LWTV Stuff
 */

// Theme constants These will be used for server and web paths.
// so we don't have to reference functions every time.
if ( ! defined( 'LWTV_THEME_PATH' ) ) {
	define( 'LWTV_THEME_PATH', get_stylesheet_directory() );
}
if ( ! defined( 'LWTV_THEME_URL' ) ) {
	define( 'LWTV_THEME_URL', trailingslashit( get_stylesheet_directory_uri() ) );
}
// The LezWatch.TV web app (PWA), a separate site the app banner points to.
if ( ! defined( 'LWTV_APP_URL' ) ) {
	define( 'LWTV_APP_URL', 'https://pwa.lezwatchtv.com/' );
}

/**
 * Check for requirements.
 *
 * Hard-dependency gate (ACF Pro); runs before the LWTV plugin loads.
 * See inc/requirements.php and docs/dependencies.md.
 */
require_once LWTV_THEME_PATH . '/inc/requirements.php';
lwtv_theme_check_requirements();

/**
 * Get the title of the Posts page.
 */
function lwtv_theme_blog_page_title() {
	if ( get_option( 'page_for_posts' ) ) {
		return get_the_title( get_option( 'page_for_posts' ) );
	}
}

/**
 * Excerpts
 *
 * @param string $more set the more ellipsis.
 */
function lwtv_theme_excerpt_more( $more ) {
	$more = '...';
	return $more;
}
add_filter( 'excerpt_more', 'lwtv_theme_excerpt_more' );

/**
 * Filter the except length to 20 words.
 *
 * @param int $length Excerpt length.
 * @return int (Maybe) modified excerpt length.
 */
function lwtv_custom_excerpt_length( $length ) {
	$length = 20;
	return $length;
}
add_filter( 'excerpt_length', 'lwtv_custom_excerpt_length', 999 );

/**
 * Widgets
 */
require_once 'inc/widgets/calendar-widget.php';
require_once 'inc/widgets/character-widget.php';
require_once 'inc/widgets/filter-top-widget.php';
require_once 'inc/widgets/filter-bottom-widget.php';
require_once 'inc/widgets/otd-widget.php';
require_once 'inc/widgets/show-widget.php';
require_once 'inc/widgets/social-nav-widget.php';


/**
 * Images
 */

/*
 * Custom Image Sizes
 *
 * character-img   - Used on show and character pages
 * show-img        - Used as header image for shows
 * postloop-img    - Used in the post loop
 * relatedshow-img - Used in the related shows section
 * headshot-tiny   - Used on relationships lists
 * headshot-search - Used on SearchWP Live Search
 */
add_image_size( 'character-img', 350, 412, true );
add_image_size( 'show-img', 960, 400, true );
add_image_size( 'postloop-img', 525, 300, true );
add_image_size( 'relatedshow-img', 340, 150, true );
add_image_size( 'headshot-tiny', 50, 50, true );
add_image_size( 'headshot-search', 100, 100, true );

/**
 * Comments
 */
require_once 'inc/walker-comment.php';

/**
 * Archives
 *
 * @param string $title get rid of the “Category:”, “Tag:”, “Author:”, “Archives:”
 *  and “Other taxonomy name:” in the archive title.
 */
function lwtv_archive_title( $title ) {
	if ( is_category() ) {
		$title = single_cat_title( '', false );
	} elseif ( is_tag() ) {
		$title = single_tag_title( '', false );
	} elseif ( is_author() ) {
		$title = '<span class="vcard">' . get_the_author() . '</span>';
	} elseif ( is_post_type_archive() ) {
		$title = post_type_archive_title( '', false );
	} elseif ( is_tax() ) {
		$title = single_term_title( '', false );
	}

	return $title;
}
add_filter( 'get_the_archive_title', 'lwtv_archive_title' );

/**
 * Theme Setup
 */
function lwtv_theme_add_editor_styles() {
	add_editor_style( 'style.css' );
	add_editor_style( 'custom-editor-style.css' );
}
add_action( 'admin_init', 'lwtv_theme_add_editor_styles' );

if ( ! function_exists( 'lwtv_theme_setup' ) ) {
	/**
	 * Sets up theme defaults and registers support for various WordPress features. */
	function lwtv_theme_setup() {

		/**
		 * Set up Nav menus */
		register_nav_menus(
			array(
				'primary'     => __( 'Primary Menu', 'lwtv-underscores' ),
				'social_menu' => __( 'Social Menu', 'lwtv-underscores' ),
			)
		);

		/**
		 * Let WordPress manage the document title.
		 * By adding theme support, we declare that this theme does not use a
		 * hard-coded <title> tag in the document head, and expect WordPress to
		 * provide it for us.
		 */
		add_theme_support( 'title-tag' );

		/* Add default posts and comments RSS feed links to head */
		add_theme_support( 'automatic-feed-links' );

		/* Enable support for Post Thumbnails on posts and pages */
		add_theme_support( 'post-thumbnails' );

		/* Enable support for a Theme Logo */
		add_theme_support( 'custom-logo' );

		/* Switch default core markup for search form, comment form, and comments to output valid HTML5.  */
		add_theme_support( 'html5', array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption' ) );

		// Enable shortcodes in text widgets.
		add_filter( 'widget_text', 'do_shortcode' );

		// Enable editor styles.
		add_theme_support( 'editor-styles' );
	}
}

add_action( 'after_setup_theme', 'lwtv_theme_setup' );

/**
 * Register widgetized areas and update sidebar with default widgets
 */
function lwtv_theme_widgets_init() {
	// Home Sidebar.
	register_sidebar(
		array(
			'name'          => __( 'Home Page Sidebar', 'lwtv-underscores' ),
			'id'            => 'sidebar-1',
			'description'   => 'The sidebar for the home page',
			'before_widget' => '<aside id="%1$s" class="widget %2$s">',
			'after_widget'  => '</aside>',
			'before_title'  => '<h2 class="widget-title">',
			'after_title'   => '</h2>',
		)
	);
	// Sub Page Sidebar.
	register_sidebar(
		array(
			'name'          => __( 'Sub Page Sidebar', 'lwtv-underscores' ),
			'id'            => 'sidebar-2',
			'description'   => 'The sidebar for sub pages',
			'before_widget' => '<aside id="%1$s" class="widget %2$s">',
			'after_widget'  => '</aside>',
			'before_title'  => '<h2 class="widget-title">',
			'after_title'   => '</h2>',
		)
	);
	// Footer Widget 1.
	register_sidebar(
		array(
			'name'          => __( 'Footer Widget Area One', 'lwtv-underscores' ),
			'id'            => 'footer-1',
			'description'   => 'The first footer widget area.',
			'before_widget' => '<aside id="%1$s" class="widget %2$s">',
			'after_widget'  => '</aside>',
			'before_title'  => '<h2 class="widget-title">',
			'after_title'   => '</h2>',
		)
	);
	// Footer Widget 2.
	register_sidebar(
		array(
			'name'          => __( 'Footer Widget Area Two', 'lwtv-underscores' ),
			'id'            => 'footer-2',
			'description'   => 'The second footer widget area.',
			'before_widget' => '<aside id="%1$s" class="widget %2$s">',
			'after_widget'  => '</aside>',
			'before_title'  => '<h2 class="widget-title">',
			'after_title'   => '</h2>',
		)
	);
	// Footer Widget 3.
	register_sidebar(
		array(
			'name'          => __( 'Footer Widget Area Three', 'lwtv-underscores' ),
			'id'            => 'footer-3',
			'description'   => 'The third footer widget area.',
			'before_widget' => '<aside id="%1$s" class="widget %2$s">',
			'after_widget'  => '</aside>',
			'before_title'  => '<h2 class="widget-title">',
			'after_title'   => '</h2>',
		)
	);
	// Footer Widget 4.
	register_sidebar(
		array(
			'name'          => __( 'Footer Widget Area Four', 'lwtv-underscores' ),
			'id'            => 'footer-4',
			'description'   => 'The third footer widget area.',
			'before_widget' => '<aside id="%1$s" class="widget %2$s">',
			'after_widget'  => '</aside>',
			'before_title'  => '<h2 class="widget-title">',
			'after_title'   => '</h2>',
		)
	);
	// Credits Widget.
	register_sidebar(
		array(
			'name'          => __( 'Bottom Footer Widget Area', 'lwtv-underscores' ),
			'id'            => 'subfooter-1',
			'description'   => 'The bottom footer credits area.',
			'before_widget' => '<aside id="%1$s" class="widget %2$s">',
			'after_widget'  => '</aside>',
			'before_title'  => '<h2 class="widget-title">',
			'after_title'   => '</h2>',
		)
	);
	// Sidebar for Actor Archives.
	register_sidebar(
		array(
			'name'          => esc_html__( 'Sidebar - Actor Archives', 'lwtv-underscores' ),
			'id'            => 'archive-actor-sidebar',
			'description'   => esc_html__( 'This is the sidebar for actor archives.', 'lwtv-underscores' ),
			'before_widget' => '<section id="%1$s" class="widget %2$s">',
			'after_widget'  => '</section>',
			'before_title'  => '<h2 class="widget-title">',
			'after_title'   => '</h2>',
		)
	);
	// Sidebar for Character Archives.
	register_sidebar(
		array(
			'name'          => esc_html__( 'Sidebar - Character Archives', 'lwtv-underscores' ),
			'id'            => 'archive-character-sidebar',
			'description'   => esc_html__( 'This is the sidebar for character archives.', 'lwtv-underscores' ),
			'before_widget' => '<section id="%1$s" class="widget %2$s">',
			'after_widget'  => '</section>',
			'before_title'  => '<h2 class="widget-title">',
			'after_title'   => '</h2>',
		)
	);
	// Sidebar for Show Archives.
	register_sidebar(
		array(
			'name'          => esc_html__( 'Sidebar - Show Archives', 'lwtv-underscores' ),
			'id'            => 'archive-show-sidebar',
			'description'   => esc_html__( 'This is the sidebar for show archives.', 'lwtv-underscores' ),
			'before_widget' => '<section id="%1$s" class="widget %2$s">',
			'after_widget'  => '</section>',
			'before_title'  => '<h2 class="widget-title">',
			'after_title'   => '</h2>',
		)
	);
}

add_action( 'widgets_init', 'lwtv_theme_widgets_init' );

/**
 * Bootstrap Stuff
 */
// Navigation Walker.
/**
 * Register Custom Navigation Walker
 */
function register_navwalker() {
	require_once 'inc/class-wp-bootstrap-6-navwalker.php';
}
add_action( 'after_setup_theme', 'register_navwalker' );

/*
 * WordPress's default menu markup (<ul class="menu"><li class="menu-item">)
 * collides with Bootstrap 6, where .menu is the hidden dropdown panel and
 * .menu-item its link. Rename them for every menu the Bootstrap walker
 * doesn't build (widgets, page-list fallbacks); the walker handles its own.
 */

/**
 * Swap the default `menu` container class for `wp-menu`.
 *
 * @param array $args wp_nav_menu() or wp_page_menu() arguments.
 * @return array
 */
function lwtv_menu_class_not_bootstrap( $args ) {
	$is_bootstrap = isset( $args['walker'] ) && $args['walker'] instanceof WP_Bootstrap_Navwalker;
	if ( ! $is_bootstrap && isset( $args['menu_class'] ) && 'menu' === $args['menu_class'] ) {
		$args['menu_class'] = 'wp-menu';
	}
	return $args;
}
add_filter( 'wp_nav_menu_args', 'lwtv_menu_class_not_bootstrap' );
add_filter( 'wp_page_menu_args', 'lwtv_menu_class_not_bootstrap' );

/**
 * Drop the `menu-item` class from list items outside the Bootstrap walker.
 *
 * @param string[] $classes Menu item classes.
 * @param WP_Post  $item    Menu item (unused).
 * @param stdClass $args    wp_nav_menu() arguments.
 * @return string[]
 */
function lwtv_menu_item_class_not_bootstrap( $classes, $item, $args ) {
	if ( isset( $args->walker ) && $args->walker instanceof WP_Bootstrap_Navwalker ) {
		return $classes;
	}
	return array_values( array_diff( $classes, array( 'menu-item' ) ) );
}
add_filter( 'nav_menu_css_class', 'lwtv_menu_item_class_not_bootstrap', 10, 3 );

// Bootstrap pagination: wp_bootstrap_pagination().
require_once 'inc/wp_bootstrap_pagination.php';

// Add classes to “next_post_link” and “previous_post_link”.
add_filter( 'next_post_link', 'post_link_attributes' );
add_filter( 'previous_post_link', 'post_link_attributes' );

/**
 * Pagination
 *
 *  @param string $output add classes to links.
 */
function post_link_attributes( $output ) {
	$code = 'class="page-link"';
	return str_replace( '<a href=', '<a ' . $code . ' href=', $output );
}

add_filter( 'next_posts_link_attributes', 'posts_link_attributes' );
add_filter( 'previous_posts_link_attributes', 'posts_link_attributes' );

/**
 * Pagination
 *
 *  Add classes to pagination links
 */
function posts_link_attributes() {
	return 'class="page-link"';
}

/**
 *  Scripts and styles
 */
function lwtv_theme_scripts() {

	// combined + minified.
	// navigation.js, skip-link-focus-fix.js, a11y.js, copy-post-link.js, bootstrap-color-mode etc.
	wp_enqueue_script( 'yikes-starter-navigation', get_template_directory_uri() . '/inc/js/yikes-theme-scripts.min.js', array(), LWTV_THEME_VERSION['lwtv-underscores'], true );
	wp_enqueue_script( 'lwtv-dark-mode', get_template_directory_uri() . '/inc/js/bootstrap-color-mode.min.js', array(), LWTV_THEME_VERSION['bootstrap_dark'], false );

	if ( is_singular() && comments_open() && get_option( 'thread_comments' ) ) {
		wp_enqueue_script( 'comment-reply' );
	}

	// Bootstrap
	wp_enqueue_style( 'bootstrap', get_template_directory_uri() . '/inc/bootstrap/css/bootstrap.min.css', array(), LWTV_THEME_VERSION['bootstrap'], 'all', false );
	// Bootstrap 6 is ESM-only: register it as a script module so other modules can `import { X } from 'bootstrap'`.
	wp_register_script_module( 'bootstrap', get_template_directory_uri() . '/inc/bootstrap/js/bootstrap.bundle.min.js', array(), LWTV_THEME_VERSION['bootstrap'] );
	wp_enqueue_script_module( 'lwtv-bootstrap-init', get_template_directory_uri() . '/inc/js/bootstrap-init.js', array( array( 'id' => 'bootstrap' ) ), LWTV_THEME_VERSION['lwtv-underscores'] );

	// Fonts
	wp_enqueue_style( 'open-sans', '//fonts.googleapis.com/css?family=Open+Sans:400,600,700', array(), LWTV_THEME_VERSION['lwtv-underscores'], false );
	wp_enqueue_style( 'oswald', '//fonts.googleapis.com/css?family=Oswald:400,500', array(), LWTV_THEME_VERSION['lwtv-underscores'], false );

	// This has to be at the bottom to override Bootstrap.
	wp_enqueue_style( 'yikes-starter-style', get_stylesheet_directory_uri() . '/style.min.css', array(), LWTV_THEME_VERSION['lwtv-underscores'], false );

	// Overlay JS.
	if ( get_post_type( get_the_ID() ) === 'post_type_actors' ) {
		wp_enqueue_script_module( 'lwtv-overlay', get_template_directory_uri() . '/inc/js/overlay-linkable.js', array( array( 'id' => 'bootstrap' ) ), LWTV_THEME_VERSION['lwtv-underscores'] );
	}

	// Web app banner; the markup is in template-parts/header/app-banner.php.
	if ( lwtv_show_app_banner() ) {
		wp_enqueue_script(
			'lwtv-app-banner',
			get_template_directory_uri() . '/inc/js/app-banner.min.js',
			array(),
			LWTV_THEME_VERSION['lwtv-underscores'],
			array( 'strategy' => 'defer' )
		);
	}

	// Meilisearch header search modal, behind LWTV_MEILI_MODAL.
	if ( lwtv_plugin()->meili_modal_enabled() ) {
		wp_enqueue_script_module( 'lwtv-meili-search', get_template_directory_uri() . '/inc/js/meili-search.js', array(), LWTV_THEME_VERSION['lwtv-underscores'] );
	}
}

add_action( 'wp_enqueue_scripts', 'lwtv_theme_scripts' );

/**
 * Whether to render the web app banner (issue #827) on this page.
 *
 * The web-apps page and its children already explain installing, so the
 * banner stays off there. The script decides the rest (browser, standalone
 * mode, "No thanks") on the visitor's side.
 *
 * @return bool True to render the banner and load its script.
 */
function lwtv_show_app_banner() {
	static $show = null;
	if ( null !== $show ) {
		return $show;
	}

	$show = true;

	if ( is_page() ) {
		$web_apps = get_page_by_path( 'web-apps' );
		if ( $web_apps instanceof WP_Post ) {
			$page_id = get_queried_object_id();
			if ( $page_id === $web_apps->ID || in_array( $web_apps->ID, get_post_ancestors( $page_id ), true ) ) {
				$show = false;
			}
		}
	}

	/**
	 * Filters whether the web app banner shows on this page.
	 *
	 * @param bool $show True to show it.
	 */
	$show = (bool) apply_filters( 'lwtv_show_app_banner', $show );

	return $show;
}

/**
 * Enqueue block styles in the editor.
 *
 * Hooked to enqueue_block_assets, not enqueue_block_editor_assets: since
 * WordPress 6.3 the editor canvas is an iframe, and only enqueue_block_assets
 * styles are loaded inside it. enqueue_block_editor_assets styles land in the
 * outer editor document (toolbars, sidebars) and never reach the content.
 */
function lwtv_block_editor_styles() {
	// enqueue_block_assets also fires on the frontend; these are editor-only.
	if ( ! is_admin() ) {
		return;
	}

	// The frontend loads these in lwtv_theme_scripts(); the editor canvas needs them too.
	wp_enqueue_style( 'lwtv-editor-open-sans', '//fonts.googleapis.com/css?family=Open+Sans:400,600,700', array(), LWTV_THEME_VERSION['lwtv-underscores'] );
	wp_enqueue_style( 'lwtv-editor-oswald', '//fonts.googleapis.com/css?family=Oswald:400,500', array(), LWTV_THEME_VERSION['lwtv-underscores'] );

	// The fifth argument is the media type; a bare `true` became media="1", which browsers ignore.
	wp_enqueue_style( 'lwtv-block-editor', get_stylesheet_directory_uri() . '/style-editor.min.css', array(), LWTV_THEME_VERSION['lwtv-blocks'], 'all' );
}
add_action( 'enqueue_block_assets', 'lwtv_block_editor_styles' );


/* Custom template tags for this theme. */
require get_template_directory() . '/inc/template-tags.php';

/* Custom functions that act independently of the theme templates. */
require get_template_directory() . '/inc/extras.php';

/* Customizer additions. */
require get_template_directory() . '/inc/customizer.php';


/**
 * Optional Items
 */

/* Implement the Custom Header feature. */
require get_template_directory() . '/inc/custom-header.php';

/* Remove custom background support */
remove_theme_support( 'custom-background' );

/**
 * Special Lesbian Items
 */
require get_template_directory() . '/plugins/index.php';
