<?php
/**
 * Plugin Name:       Post Flow
 * Description:       Post Flow designed to transform your content strategy from static to dynamic. Post Flow intelligently schedules and republishes your posts, ensuring a continuous, vibrant stream of content that keeps your website feeling fresh and engaging for your visitors.
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Version:           1.0.0
 * Author:            Tensor Ray
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       post-flow
 */

defined('ABSPATH') or die('No direct script access allowed!');

require_once plugin_dir_path(__FILE__) . 'PostFlowSchedule.php';

define('POSTFLOW_TEXTDOMAIN', 'post-flow');
define('POSTFLOW_OPTION_NAME', 'post_flow_settings');
define('POSTFLOW_PLUGIN_FILE', __FILE__);
define('POSTFLOW_SETTING_VERSION', '1.0.0');

final class PostFlow_Manager {

    private static $instance;
	private static $DB_NAME = 'pfs_log';
    private $config;
    private $scheduler_engine;


    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

 	private function __construct() {
        register_activation_hook(POSTFLOW_PLUGIN_FILE, [$this, 'activate']);
        register_deactivation_hook(POSTFLOW_PLUGIN_FILE, [$this, 'deactivate']);

        $this->register_rest_settings();

        $this->load_config();
        $this->scheduler_engine = new PostFlowSchedule($this->config);

		add_action('init', [$this,'plugin_init']);
        add_action('admin_menu', [$this, 'init_menu']);
        add_action('admin_enqueue_scripts', [$this, 'admin_enqueue_scripts']);
        add_action('update_option_' . POSTFLOW_OPTION_NAME, [$this, 'reload_scheduler'], 10, 2);
		add_action('rest_api_init', [$this, 'register_log_endpoint']);
		add_action('postflow_log_cleanup', [$this, 'cleanup_logs']);

		add_filter('plugin_action_links_' . plugin_basename(POSTFLOW_PLUGIN_FILE), [$this, 'plugin_action_links']);
    }

	private function load_config(): void {
		$saved_config = get_option(POSTFLOW_OPTION_NAME, []);
		$this->config = wp_parse_args($saved_config, $this->get_default_settings());
	}

    public function activate(): void {
        $this->db_install();
        // 确保首次激活时选项存在
        if (false === get_option(POSTFLOW_OPTION_NAME)) {
            add_option(POSTFLOW_OPTION_NAME, $this->get_default_settings());
        }
		if (!wp_next_scheduled('postflow_log_cleanup')) {
            wp_schedule_event(time(), 'hourly', 'postflow_log_cleanup');
        }
    }

    public function deactivate(): void {
        // 清理设置和数据库表
        delete_option(POSTFLOW_OPTION_NAME);
        global $wpdb;
        $table_name = $wpdb->prefix . self::$DB_NAME;
        $wpdb->query("DROP TABLE IF EXISTS $table_name");

        wp_clear_scheduled_hook(PostFlowSchedule::$CRON_HOOK);
		wp_clear_scheduled_hook('postflow_log_cleanup');
		delete_option(PostFlowSchedule::$DAILY_COUNTER_OPTION);
		$this->scheduler_engine->unregister_runtime_hooks();
    }

	public function plugin_init(){
		load_plugin_textdomain(POSTFLOW_TEXTDOMAIN, false, dirname( plugin_basename( __FILE__ ) ) . '/languages');
	}

    public function reload_scheduler($oldConfig,$newConfig): void {
        $this->config = wp_parse_args($newConfig, $this->get_default_settings());
        $this->scheduler_engine->update_config($newConfig);
    }

    public function init_menu(): void {
        add_options_page(
            __('Post Flow', POSTFLOW_TEXTDOMAIN),
            __('Post Flow', POSTFLOW_TEXTDOMAIN),
            'manage_options',
            'postflow',
            [$this, 'admin_page']
        );
    }

    public function admin_page(): void {
        printf('<div class="wrap" id="post-flow">%s</div>', esc_html__('Loading…', POSTFLOW_TEXTDOMAIN));
    }

    public function plugin_action_links($links): array {
        $settings_link = '<a href="' . admin_url('options-general.php?page=postflow') . '">'.esc_html__("Setting",POSTFLOW_TEXTDOMAIN).'</a>';
        array_unshift($links, $settings_link);
        return $links;
    }

    public function admin_enqueue_scripts($admin_page): void {
        if ('settings_page_postflow' !== $admin_page) {
            return;
        }

        $asset_file = plugin_dir_path(__FILE__) . 'build/index.asset.php';
        if (!file_exists($asset_file)) {
            return;
        }
        $asset = include $asset_file;

        wp_enqueue_script(
            'postflow-script',
            plugins_url('build/index.js', __FILE__),
            $asset['dependencies'],
            $asset['version'],
            true
        );
		wp_set_script_translations('postflow-script',POSTFLOW_TEXTDOMAIN,plugin_dir_path( __FILE__ ) . 'languages');

        wp_localize_script(
            'postflow-script',
            'postflowData',
            [
				'default_settings' => $this->get_default_settings(),
                'textdomain' => POSTFLOW_TEXTDOMAIN,
                'publish_types' => $this->get_publish_types(),
                'publish_cates' => $this->get_publish_cates(),
                'publish_status' => $this->get_publish_status(),
                'publish_authors' => $this->get_authors(),
				'time_units' => $this->time_units(),
				'schedule_options' => $this->schedule_options(),
            ]
        );

        wp_enqueue_style(
            'postflow-script-style',
            plugins_url('build/index.css', __FILE__),
            array_filter(
                $asset['dependencies'],
                fn($style) => wp_style_is($style, 'registered')
            ),
            $asset['version']
        );
    }

	private function schedule_options() {
		return array(
			'type' => array(
				'label'=> __('Type', POSTFLOW_TEXTDOMAIN),
				'options' => array(
					array(
						'label' => __('Disallow', POSTFLOW_TEXTDOMAIN),
						'value' =>false
					),
					array(
						'label' => __('Allow', POSTFLOW_TEXTDOMAIN),
						'value' => true
					),
				),
			),
			'weekday' =>array(
				'label' => __('Weekday', POSTFLOW_TEXTDOMAIN),
				'options' => array(
					array('label' => __('All Weekday', POSTFLOW_TEXTDOMAIN), 'value' => 0),
					array('label' => __('Monday', POSTFLOW_TEXTDOMAIN), 'value' => 1),
					array('label' => __('Tuesday', POSTFLOW_TEXTDOMAIN), 'value' => 2),
					array('label' => __('Wednesday', POSTFLOW_TEXTDOMAIN), 'value' => 3),
					array('label' => __('Thursday', POSTFLOW_TEXTDOMAIN), 'value' => 4),
					array('label' => __('Friday', POSTFLOW_TEXTDOMAIN), 'value' => 5),
					array('label' => __('Saturday', POSTFLOW_TEXTDOMAIN), 'value' => 6),
					array('label' => __('Sunday', POSTFLOW_TEXTDOMAIN), 'value' => 7),
				),
			),
			'timefrom' => array(
				'label' => __('Time From', POSTFLOW_TEXTDOMAIN),
				'type' => 'time',
				'placeholder' => '00:00',
			),
			'timeto' => array(
				'label' => __('Time To', POSTFLOW_TEXTDOMAIN),
				'type' => 'time',
				'placeholder' => '23:59',
			),
		);
	}
	private function time_units() {
		return array(
			array(
				'key' => 'seconds',
				'name' => __('Seconds', POSTFLOW_TEXTDOMAIN),
			),
			array(
				'key' => 'minutes',
				'name' => __('Minutes', POSTFLOW_TEXTDOMAIN),
			),
			array(
				'key' => 'hours',
				'name' => __('Hours', POSTFLOW_TEXTDOMAIN),
			),
			array(
				'key' => 'days',
				'name' => __('Days', POSTFLOW_TEXTDOMAIN),
			),
		);
	}

    private function get_publish_types() {
		$array=array();
        foreach(get_post_types( array( 'public' => true ), 'objects' ) as $post_type) {
			$array[] = array(
				'value' => $post_type->name,
				'label' => $post_type->label,
			);
		}
		return $array;
    }

    private function get_publish_cates() {
		$array=array();
      	foreach(get_categories( array( 'hide_empty' => false ) ) as $category) {
			$array[] = array(
				'value' => $category->term_id,
				'label' => $category->name,
			);
		}
		return $array;
    }

    private function get_publish_status() {
         $statuses = [];
         foreach(get_post_statuses() as $name => $label) {
             $statuses[] = ['value' => $name, 'label' => $label];
         }
         return $statuses;
    }

    private function get_authors() {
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

    public function register_rest_settings(): void {
		if (false === get_option(POSTFLOW_OPTION_NAME)) {
			add_option(POSTFLOW_OPTION_NAME, $this->get_default_settings());
			$this->load_config();
		}
        register_setting(
            'options',
            POSTFLOW_OPTION_NAME,
            [
                'type' => 'object',
                'default' => $this->get_default_settings(),
                'show_in_rest' => [
                    'schema' => $this->get_settings_schema(),
                ],
            ]
        );
    }

    private function get_settings_schema(): array {
        return array(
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
				'daily_limit' => array(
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
    }

    private function db_install(): void {
		global $wpdb;
		$table_name = $wpdb->prefix . self::$DB_NAME;
		require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
		$charset_collate = $wpdb->get_charset_collate();
		$sql = "CREATE TABLE $table_name (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			log_time DATETIME NOT NULL,
			msg TEXT,
			level TINYINT(4) NOT NULL DEFAULT 0,
			PRIMARY KEY (id)
		) $charset_collate;";
		dbDelta($sql);
	}

    private function get_default_settings(): array {
        return array(
			'version' => POSTFLOW_SETTING_VERSION,
			'enable' => false,
			'trigger' => array(
				'value' => 60,
				'unit' => 'seconds',
			),
			'publish_count' => 1,
			'daily_limit' => 0,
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

	public function cleanup_logs(): void {
        global $wpdb;
        $table_name = $wpdb->prefix . self::$DB_NAME;
        $log_count = (int) $wpdb->get_var("SELECT COUNT(id) FROM {$table_name}");

        if ($log_count >= 100) {
            $wpdb->query("DELETE FROM {$table_name} ORDER BY id ASC LIMIT 500");
        }
    }

	public function register_log_endpoint(): void {
        register_rest_route('postflow/v1', '/log', [
            'methods' => 'GET',
            'callback' => [$this, 'get_logs_callback'],
            'permission_callback' => function () {
                return current_user_can('manage_options');
            }
        ]);

		register_rest_route('postflow/v1', '/log', [
            'methods' => 'DELETE',
            'callback' => [$this, 'clear_logs_callback'],
            'permission_callback' => function () {
                return current_user_can('manage_options');
            }
        ]);
    }
	public function get_logs_callback(WP_REST_Request $request) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::$DB_NAME;
        $limit = $request->get_param('limit') ? (int) $request->get_param('limit') : 100;

        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM $table_name ORDER BY id DESC LIMIT %d",
                $limit
            )
        );

        return new WP_REST_Response($results, 200);
    }

	public function clear_logs_callback(WP_REST_Request $request) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::$DB_NAME;
        $wpdb->query("TRUNCATE TABLE $table_name");
        return new WP_REST_Response(['message' => __('All logs cleared.', POSTFLOW_TEXTDOMAIN)], 200);
    }

}

PostFlow_Manager::get_instance();
