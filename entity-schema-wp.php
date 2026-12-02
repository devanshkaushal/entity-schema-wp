<?php
/**
 * Plugin Name:       Entity Schema (Person + sameAs)
 * Plugin URI:        https://github.com/devanshkaushal/entity-schema-wp
 * Description:       Tells Google and AI assistants who your site is about: a Person or Organization JSON-LD node with every profile in sameAs, merged into Rank Math or Yoast when they are active, plus rel="me" profile links.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Devansh Kaushal
 * Author URI:        https://devanshkaushal.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       entity-schema-wp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const ESW_OPTION = 'esw_settings';

function esw_settings() {
	$defaults = array(
		'type'        => 'Person',
		'name'        => get_bloginfo( 'name' ),
		'alternate'   => '',
		'job_title'   => '',
		'description' => get_bloginfo( 'description' ),
		'image'       => '',
		'email'       => '',
		'works_for'   => '',
		'works_url'   => '',
		'alumni_of'   => '',
		'knows_about' => '',
		'same_as'     => '',
		'about_page'  => 0,
	);
	$saved = get_option( ESW_OPTION, array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
}

/** Profile URLs, one per line, cleaned. */
function esw_profiles() {
	$lines = preg_split( '/\r\n|\r|\n/', (string) esw_settings()['same_as'] );
	$out   = array();
	foreach ( $lines as $l ) {
		$l = trim( $l );
		if ( preg_match( '#^https?://[^\s/]+\.[^\s/]+#i', $l ) ) {
			$out[] = esc_url_raw( $l );
		}
	}
	return array_values( array_unique( $out ) );
}

/** Stable @id for the entity, so every schema node can point to it. */
function esw_id() {
	return home_url( '/#' . ( 'Organization' === esw_settings()['type'] ? 'organization' : 'person' ) );
}

/** The Person or Organization node. */
function esw_node() {
	$s    = esw_settings();
	$node = array(
		'@type' => 'Organization' === $s['type'] ? 'Organization' : 'Person',
		'@id'   => esw_id(),
		'name'  => $s['name'],
		'url'   => home_url( '/' ),
	);
	if ( $s['alternate'] ) {
		$node['alternateName'] = $s['alternate'];
	}
	if ( $s['description'] ) {
		$node['description'] = $s['description'];
	}
	if ( $s['image'] ) {
		$key          = 'Organization' === $node['@type'] ? 'logo' : 'image';
		$node[ $key ] = array( '@type' => 'ImageObject', 'url' => $s['image'] );
	}
	if ( $s['email'] ) {
		$node['email'] = 'mailto:' . $s['email'];
	}
	if ( 'Person' === $node['@type'] ) {
		if ( $s['job_title'] ) {
			$node['jobTitle'] = $s['job_title'];
		}
		if ( $s['works_for'] ) {
			$node['worksFor'] = array_filter( array( '@type' => 'Organization', 'name' => $s['works_for'], 'url' => $s['works_url'] ) );
		}
		if ( $s['alumni_of'] ) {
			$node['alumniOf'] = array( '@type' => 'CollegeOrUniversity', 'name' => $s['alumni_of'] );
		}
	}
	$topics = array_filter( array_map( 'trim', explode( ',', (string) $s['knows_about'] ) ) );
	if ( $topics ) {
		$node['knowsAbout'] = array_values( $topics );
	}
	$same = esw_profiles();
	if ( $same ) {
		$node['sameAs'] = $same;
	}
	return apply_filters( 'esw_node', $node );
}

/** True when a known SEO plugin prints its own schema graph. */
function esw_seo_plugin() {
	if ( defined( 'RANK_MATH_VERSION' ) ) {
		return 'rankmath';
	}
	if ( defined( 'WPSEO_VERSION' ) ) {
		return 'yoast';
	}
	if ( defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' ) ) {
		return 'other';
	}
	return '';
}

/** Pages where the full entity node belongs: home and the chosen About page. */
function esw_is_entity_page() {
	$about = (int) esw_settings()['about_page'];
	return is_front_page() || ( $about && is_page( $about ) );
}

/* ---------- Output ---------- */

/* No SEO plugin, or one we can't merge into: print our own graph. */
add_action(
	'wp_head',
	function () {
		$seo = esw_seo_plugin();
		if ( in_array( $seo, array( 'rankmath', 'yoast' ), true ) ) {
			return;
		}
		$graph = array();
		if ( esw_is_entity_page() ) {
			$graph[] = esw_node();
			$graph[] = array(
				'@type'     => 'WebSite',
				'@id'       => home_url( '/#website' ),
				'url'       => home_url( '/' ),
				'name'      => get_bloginfo( 'name' ),
				'publisher' => array( '@id' => esw_id() ),
			);
			if ( ! is_front_page() ) {
				$graph[] = array(
					'@type'      => 'ProfilePage',
					'@id'        => get_permalink() . '#webpage',
					'url'        => get_permalink(),
					'mainEntity' => array( '@id' => esw_id() ),
				);
			}
		} elseif ( is_singular( 'post' ) && ! $seo ) {
			$graph[] = esw_node();
			$graph[] = array(
				'@type'         => 'BlogPosting',
				'@id'           => get_permalink() . '#article',
				'headline'      => wp_strip_all_tags( get_the_title() ),
				'url'           => get_permalink(),
				'datePublished' => get_the_date( 'c' ),
				'dateModified'  => get_the_modified_date( 'c' ),
				'author'        => array( '@id' => esw_id() ),
				'publisher'     => array( '@id' => esw_id() ),
			);
		}
		if ( ! $graph ) {
			return;
		}
		echo "\n<script type=\"application/ld+json\">" . wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => $graph ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput
	},
	5
);

/* Rank Math: add sameAs and details to its Person/Organization node, or add ours. */
add_filter(
	'rank_math/json_ld',
	function ( $data ) {
		$node = esw_node();
		foreach ( $data as $k => $item ) {
			if ( isset( $item['@type'] ) && in_array( $item['@type'], array( 'Person', 'Organization' ), true ) && ( $item['@type'] === $node['@type'] ) ) {
				$data[ $k ]['sameAs'] = array_values( array_unique( array_merge( (array) ( $item['sameAs'] ?? array() ), $node['sameAs'] ?? array() ) ) );
				foreach ( array( 'jobTitle', 'worksFor', 'alumniOf', 'knowsAbout', 'description' ) as $f ) {
					if ( empty( $item[ $f ] ) && ! empty( $node[ $f ] ) ) {
						$data[ $k ][ $f ] = $node[ $f ];
					}
				}
				return $data;
			}
		}
		if ( esw_is_entity_page() ) {
			$data['esw_entity'] = $node;
		}
		return $data;
	},
	99
);

/* Yoast: enrich its Person/Organization piece. */
add_filter(
	'wpseo_schema_graph',
	function ( $graph ) {
		$node = esw_node();
		foreach ( $graph as $k => $piece ) {
			$types = (array) ( $piece['@type'] ?? array() );
			if ( in_array( $node['@type'], $types, true ) ) {
				$graph[ $k ]['sameAs'] = array_values( array_unique( array_merge( (array) ( $piece['sameAs'] ?? array() ), $node['sameAs'] ?? array() ) ) );
				foreach ( array( 'jobTitle', 'worksFor', 'alumniOf', 'knowsAbout' ) as $f ) {
					if ( empty( $piece[ $f ] ) && ! empty( $node[ $f ] ) ) {
						$graph[ $k ][ $f ] = $node[ $f ];
					}
				}
				return $graph;
			}
		}
		if ( esw_is_entity_page() ) {
			$graph[] = $node;
		}
		return $graph;
	},
	99
);

/* rel="me" in the head, so profile checks (Gravatar, Mastodon) can find them. */
add_action(
	'wp_head',
	function () {
		if ( ! is_front_page() ) {
			return;
		}
		foreach ( esw_profiles() as $u ) {
			echo '<link rel="me" href="' . esc_url( $u ) . '">' . "\n";
		}
	},
	6
);

/* [entity_profiles] shortcode: visible rel="me" links for a footer or About page. */
add_shortcode(
	'entity_profiles',
	function ( $atts ) {
		$atts  = shortcode_atts( array( 'sep' => ' · ' ), $atts );
		$links = array();
		foreach ( esw_profiles() as $u ) {
			$host    = preg_replace( '/^(www|m)\./', '', strtolower( (string) wp_parse_url( $u, PHP_URL_HOST ) ) );
			$known   = array( 'linkedin.com' => 'LinkedIn', 'github.com' => 'GitHub', 'x.com' => 'X', 'twitter.com' => 'X', 'youtube.com' => 'YouTube', 'instagram.com' => 'Instagram', 'threads.net' => 'Threads', 'gravatar.com' => 'Gravatar', 'scholar.google.com' => 'Google Scholar', 'orcid.org' => 'ORCID', 'crunchbase.com' => 'Crunchbase', 'medium.com' => 'Medium', 'dev.to' => 'DEV' );
			$label   = isset( $known[ $host ] ) ? $known[ $host ] : ucfirst( preg_replace( '/\.[a-z.]+$/', '', $host ) );
			$label   = apply_filters( 'esw_profile_label', $label, $u );
			$links[] = '<a href="' . esc_url( $u ) . '" rel="me noopener" target="_blank">' . esc_html( $label ) . '</a>';
		}
		return $links ? '<span class="entity-profiles">' . implode( esc_html( $atts['sep'] ), $links ) . '</span>' : '';
	}
);

/* ---------- Settings ---------- */

add_action(
	'admin_menu',
	function () {
		add_options_page( 'Entity schema', 'Entity schema', 'manage_options', 'entity-schema-wp', 'esw_settings_page' );
	}
);

add_action(
	'admin_init',
	function () {
		register_setting(
			'esw',
			ESW_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => function ( $in ) {
					$in  = is_array( $in ) ? $in : array();
					$txt = function ( $k ) use ( $in ) {
						return sanitize_text_field( $in[ $k ] ?? '' );
					};
					return array(
						'type'        => 'Organization' === ( $in['type'] ?? '' ) ? 'Organization' : 'Person',
						'name'        => $txt( 'name' ),
						'alternate'   => $txt( 'alternate' ),
						'job_title'   => $txt( 'job_title' ),
						'description' => sanitize_textarea_field( $in['description'] ?? '' ),
						'image'       => esc_url_raw( $in['image'] ?? '' ),
						'email'       => sanitize_email( $in['email'] ?? '' ),
						'works_for'   => $txt( 'works_for' ),
						'works_url'   => esc_url_raw( $in['works_url'] ?? '' ),
						'alumni_of'   => $txt( 'alumni_of' ),
						'knows_about' => $txt( 'knows_about' ),
						'same_as'     => sanitize_textarea_field( $in['same_as'] ?? '' ),
						'about_page'  => absint( $in['about_page'] ?? 0 ),
					);
				},
			)
		);
	}
);

function esw_settings_page() {
	$s = esw_settings();
	$f = function ( $key, $label, $help = '', $type = 'text' ) use ( $s ) {
		printf( '<tr><th scope="row"><label for="esw-%1$s">%2$s</label></th><td>', esc_attr( $key ), esc_html( $label ) );
		if ( 'textarea' === $type ) {
			printf( '<textarea id="esw-%1$s" name="%2$s[%1$s]" rows="5" class="large-text">%3$s</textarea>', esc_attr( $key ), esc_attr( ESW_OPTION ), esc_textarea( $s[ $key ] ) );
		} else {
			printf( '<input id="esw-%1$s" type="%4$s" name="%2$s[%1$s]" value="%3$s" class="regular-text">', esc_attr( $key ), esc_attr( ESW_OPTION ), esc_attr( $s[ $key ] ), esc_attr( $type ) );
		}
		if ( $help ) {
			echo '<p class="description">' . wp_kses_post( $help ) . '</p>';
		}
		echo '</td></tr>';
	};
	?>
	<div class="wrap">
		<h1>Entity schema</h1>
		<p>Describe who this site is about. The same facts should appear on your LinkedIn, GitHub and other profiles. <?php echo esw_seo_plugin() ? '<strong>An SEO plugin is active: these details are merged into its schema.</strong>' : ''; ?></p>
		<form method="post" action="options.php">
			<?php settings_fields( 'esw' ); ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row">This site is about</th><td>
					<label><input type="radio" name="<?php echo esc_attr( ESW_OPTION ); ?>[type]" value="Person" <?php checked( $s['type'], 'Person' ); ?>> A person</label>
					<label style="margin-left:1em"><input type="radio" name="<?php echo esc_attr( ESW_OPTION ); ?>[type]" value="Organization" <?php checked( $s['type'], 'Organization' ); ?>> An organization</label>
				</td></tr>
				<?php
				$f( 'name', 'Name', 'Exactly as on your profiles.' );
				$f( 'alternate', 'Other name', 'Optional: a nickname or brand name.' );
				$f( 'job_title', 'Job title', 'People only. For example: Founder, Acme · Search strategist' );
				$f( 'description', 'Description', 'One or two sentences: who you are and what you do.', 'textarea' );
				$f( 'image', 'Photo or logo URL', 'Copy the URL from your Media Library.', 'url' );
				$f( 'email', 'Public email', 'Optional.', 'email' );
				$f( 'works_for', 'Works for', 'People only: company or project name.' );
				$f( 'works_url', 'Its website', '', 'url' );
				$f( 'alumni_of', 'University', 'People only.' );
				$f( 'knows_about', 'Topics', 'Comma-separated. For example: SEO, IoT, audience growth' );
				$f( 'same_as', 'Profiles', 'One URL per line: LinkedIn, GitHub, X, Instagram, YouTube, Crunchbase, Google Scholar… Only list profiles that link back to this site. Show them on the site with the <code>[entity_profiles]</code> shortcode.', 'textarea' );
				?>
				<tr><th scope="row"><label for="esw-about">About page</label></th><td>
					<?php
					wp_dropdown_pages(
						array(
							'name'              => esc_attr( ESW_OPTION ) . '[about_page]',
							'id'                => 'esw-about',
							'selected'          => (int) $s['about_page'],
							'show_option_none'  => '— None —',
							'option_none_value' => '0',
						)
					);
					?>
					<p class="description">Marked up as a profile page about you.</p>
				</td></tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<p>Test your homepage in Google's <a href="https://search.google.com/test/rich-results?url=<?php echo rawurlencode( home_url( '/' ) ); ?>" target="_blank" rel="noopener">Rich Results Test</a> or the <a href="https://validator.schema.org/#url=<?php echo rawurlencode( home_url( '/' ) ); ?>" target="_blank" rel="noopener">Schema Markup Validator</a>.</p>
	</div>
	<?php
}

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=entity-schema-wp' ) ) . '">Settings</a>' );
		return $links;
	}
);
