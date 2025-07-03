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
require_once plugin_dir_path(__FILE__) . 'PostFlowSchedule.php';
define('POSTFLOW_TEXTDOMAIN', 'postflow');
define('POSTFLOW_SETTING_VERSION', '1.0');

register_activation_hook(__FILE__, 'postflow_activate');
register_deactivation_hook(__FILE__, 'postflow_deactivate');

function postflow_activate() {
	db_install();
}

function postflow_deactivate() {
	delete_option('post_flow_settings');
	global $wpdb;
	$table_name = $wpdb->prefix . 'pfs_log';
	$wpdb->query("DROP TABLE IF EXISTS $table_name");
}

function db_install(){
	global $wpdb;
	$table_name = $wpdb->prefix . 'pfs_log';

	require_once(ABSPATH . 'wp-admin/includes/upgrade.php');

	$charset_collate = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE $table_name (
		id INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
		date DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL,
		msg TEXT NOT NULL,
		level TINYINT(2) UNSIGNED NOT NULL,
		PRIMARY KEY (id)
	) $charset_collate;";

	dbDelta($sql);
}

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

add_filter('plugin_action_links', 'postflow_plugin_action_links', 10, 2);

function postflow_plugin_action_links($links, $file) {
    static $this_plugin;

    if (!$this_plugin) {
        $this_plugin = plugin_basename(__FILE__);
    }

    if ($file == $this_plugin) {
        $settings_link = '<a href="' . get_admin_url() . 'options-general.php?page=postflow">Settings</a>';
        array_unshift($links, $settings_link);
    }

    return $links;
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
	$publishTypes=array();
	$publishCates=array();
	$publishStatus=array();
	$publishAuthors=array();
	foreach(get_post_types( array( 'public' => true ), 'objects' ) as $post_type) {
		$publishTypes[] = array(
			'value' => $post_type->name,
			'label' => $post_type->label,
		);
	}
	foreach(get_categories( array( 'hide_empty' => false ) ) as $category) {
		$publishCates[] = array(
			'value' => $category->term_id,
			'label' => $category->name,
		);
	}
	foreach(get_post_statuses() as $name=>$label) {
		$publishStatus[] = array(
			'value' => $name,
			'label' => $label,
		);
	}
	wp_enqueue_script(
		'postflow-script-settings',
		plugins_url( 'build/settings.js', __FILE__ ),
		array_merge( $asset['dependencies'], array( 'postflow-script' ) ),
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
			'publish_types' =>$publishTypes ,
			'publish_cates' => $publishCates,
			'publish_status' => $publishStatus,
			'publish_authors' => postflow_get_authors(),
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

function postflow_get_authors() {
	$roles = array( 'publish_posts' );
	foreach( wp_roles()->roles as $role_slug => $role ) {
		if( ! empty( $role['capabilities']['publish_posts'] ) ) {
			$roles[] = $role_slug;
		}
	}
	$authors = get_users( array(
		'role__in' => $roles,
		'fields' => array( 'ID', 'display_name' ),
	));
	$author_list = array();
	foreach ( $authors as $author ) {
		$author_list[] = array(
			'value' => $author->ID,
			'label' => $author->display_name,
		);
	}
	return $author_list;
}

function postflow_default_settings() {
	return array(
		'version' => POSTFLOW_SETTING_VERSION,
		'enable' => true,
		'trigger' => array(
			'value' => 1,
			'unit' => 'hours',
		),
		'publish_count' => 1,
		'max_count' => 24,
		'random_mode' => false,
		'restart_on_manual' => true,
		'debug_mode' => false,
		'recycle' => array(
			'enable' => false,
			'as_new' => false,
			'history_day' => false,
			'min_age' => array(
				'value' => 0,
				'unit' => 'days',
			),
		),
		'publish_type' => array( 'post'),
		'publish_cate' => array(),
		'publish_status' =>array('pending'),
		'publish_author' => array(),
		'schedule'=>array()
	);
}


function post_flow_settings() {
    // 检查设置是否存在，不存在则写入默认值
    $current_settings = get_option('post_flow_settings');
    if ($current_settings === false) {
        add_option('post_flow_settings', postflow_default_settings());
    } else {
        // 这里可以做结构迁移等逻辑，例如：
        // if (empty($current_settings['某新字段'])) { ... }
        // 也可以做版本号判断升级
    }

    $schema  = array(
        'type'       => 'object',
        'properties' => array(
			'version' => array(
				'type' => 'string',
			),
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
			'restart_on_manual'=>array(
				'type' => 'boolean',
			),
			'debug_mode'=>array(
				'type' => 'boolean',
			),
			'recycle'=>array(
				'type'=>'object',
				'properties' => array(
					'enable' => array(
						'type' => 'boolean',
					),
					'as_new' => array(
						'type' => 'boolean',
					),
					'history_day'=>array(
						'type' => 'boolean',
					),
					'min_age'=>array(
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
					)
				),
			),
			'schedule' => array(
				'type' => 'array',
				'items' => array(
					'type' => 'object',
					'properties' => array(
						'type' => array(
							'type' => 'boolean',
						),
						'weekday' => array(
							'type' => 'integer',
							'enum' => range(0, 7),
						),
						'timefrom' => array(
							'type' => 'string',
							'pattern' => '^(0[0-9]|1[0-9]|2[0-3]):[0-5][0-9]$',
						),
						'timeto' => array(
							'type' => 'string',
							'pattern' => '^(0[0-9]|1[0-9]|2[0-3]):[0-5][0-9]$',
						),
					),
				),
			),
			'publish_type' => array(
				'type' => 'array',
				'items' => array(
					'type' => 'string',
					'enum' => get_post_types( array( 'public' => true ), 'names' ),
				)
			),
			'publish_cate' => array(
				'type' => 'array',
				'items' => array(
					'type' => 'integer',
				)
			),
			'publish_status' => array(
				'type' => 'array',
				'items' => array(
					'type' => 'string',
					'enum' => array_keys( get_post_statuses()),
				)
			),
			'publish_author' => array(
				'type' => 'array',
				'items' => array(
					'type' => 'integer',
				)
			),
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
add_action( 'admin_init', 'post_flow_settings' );


function pfs_initialize_plugin() {
    new PostFlowSchedule();
}
add_action('plugins_loaded', 'pfs_initialize_plugin');
