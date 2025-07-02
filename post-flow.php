<?php
/**
 * Plugin Name:       Post Flow
 * Description:       publish posts in a flow.
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Version:           0.1.0
 * Author:            Tensor Ray
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       postflow
 */

define('POSTFLOW_TEXTDOMAIN', 'postflow');

add_action( 'admin_menu', 'postflow_init_menu' );

/**
 * Init Admin Menu.
 *
 * @return void
 */
function postflow_init_menu() {
	add_options_page(
        __( 'Post Flow', POSTFLOW_TEXTDOMAIN ),
      	__( 'Post Flow', POSTFLOW_TEXTDOMAIN ),
        'manage_options',
        'postflow',
        'postflow_admin_page'
    );
}

/**
 * Init Admin Page.
 *
 * @return void
 */
function postflow_admin_page() {
	printf(
        '<div class="wrap" id="post-flow">%s</div>',
        esc_html__( 'Loading…',POSTFLOW_TEXTDOMAIN )
    );
}

add_action( 'admin_enqueue_scripts', 'postflow_admin_enqueue_scripts' );

function postflow_admin_enqueue_scripts($admin_page) {
	if ( 'settings_page_postflow' !== $admin_page ) {
        return;
    }

    $asset_file = plugin_dir_path( __FILE__ ) . 'build/index.asset.php';

    if ( ! file_exists( $asset_file ) ) {
        return;
    }

    $asset = include $asset_file;

    wp_enqueue_script(
        'postflow-script',
        plugins_url( 'build/index.js', __FILE__ ),
        $asset['dependencies'],
        $asset['version'],
        array(
            'in_footer' => true,
        )
    );
	wp_localize_script(
        'postflow-script',
        'postflowData',
        array(
			'default_settings' => postflow_default_settings(),
            'textdomain' => POSTFLOW_TEXTDOMAIN,
        )
    );
	wp_enqueue_style(
        'postflow-script-style',
        plugins_url( 'build/index.css', __FILE__ ),
        array_filter(
            $asset['dependencies'],
            function ( $style ) {
                return wp_style_is( $style, 'registered' );
            }
        ),
        $asset['version'],
    );
}

function postflow_default_settings() {
	return array(
		'enable' => true,
		'trigger' => array(
			'value' => 1,
			'unit' => 'hours',
		),
		'publish_count' => 1,
		'max_count' => 24,
		'random_mode' => false,
		'recycle_mode' => false,
	);
}


function post_flow_settings() {
    $schema  = array(
        'type'       => 'object',
        'properties' => array(
			'enable'=>array(
				'type' => 'boolean',
			),
			'trigger'=> array(
				'type' => 'object',
				'properties' => array(
					'value' => array(
						'type' => 'integer',
					),
					'unit' => array(
						'type' => 'string',
						'enum' => array(
							'seconds',
							'minutes',
							'hours',
							'days',
						),
					),
				),
			),
			'publish_count' => array(
				'type' => 'integer',
			),
			'max_count' => array(
				'type' => 'integer',
			),
			'random_mode'=>array(
				'type' => 'boolean',
			),
			'recycle_mode'=>array(
				'type'=>'boolean',
			)
        ),
    );

    register_setting(
        'options',
        'post_flow_settings',
        array(
            'type'         => 'object',
            'default'      => postflow_default_settings(),
            'show_in_rest' => array(
                'schema' => $schema,
            ),
        )
    );
}
add_action( 'init', 'post_flow_settings' );
