<?php
/**
 * Plugin Name:       Post Flow
 * Description:       Post Flow designed to transform your content strategy from static to dynamic. Post Flow intelligently schedules and republishes your posts, ensuring a continuous, vibrant stream of content that keeps your website feeling fresh and engaging for your visitors.
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Version:           1.0.1
 * Author:            Tensor Ray
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       post-flow
 */
namespace rayhome1987\postflow;

defined('ABSPATH') or die('No direct script access allowed!');

require_once plugin_dir_path(__FILE__) . 'PostFlowSchedule.php';


define('POSTFL_OPTION_NAME', 'postfl_settings');
define('POSTFL_PLUGIN_FILE', __FILE__);
define('POSTFL_SETTING_VERSION', '1.0.1');

final class PostFL_Manager {

    private static $instance;
	private static $DB_NAME = 'postfl_log';
    private $config;
    private $scheduler_engine;


    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

 	private function __construct() {
        register_activation_hook(POSTFL_PLUGIN_FILE, [$this, 'activate']);
        register_deactivation_hook(POSTFL_PLUGIN_FILE, [$this, 'deactivate']);

        $this->load_config();
        $this->scheduler_engine = new PostFL_Schedule($this->config);

		add_action('init', [$this,'plugin_init']);
        add_action('admin_menu', [$this, 'init_menu']);
        add_action('admin_enqueue_scripts', [$this, 'admin_enqueue_scripts']);
        add_action('update_option_' . POSTFL_OPTION_NAME, [$this, 'reload_scheduler'], 10, 2);
		add_action('rest_api_init', [$this, 'register_log_endpoint']);
		add_action('postfl_log_cleanup', [$this, 'cleanup_logs']);

		add_filter('plugin_action_links_' . plugin_basename(POSTFL_PLUGIN_FILE), [$this, 'plugin_action_links']);
    }

	private function load_config(): void {
		$saved_config = get_option(POSTFL_OPTION_NAME, []);
		$this->config = wp_parse_args($saved_config, $this->get_default_settings());
	}

    public function activate(): void {
        $this->db_install();
        if (false === get_option(POSTFL_OPTION_NAME)) {
            add_option(POSTFL_OPTION_NAME, $this->get_default_settings());
        }
		if (!wp_next_scheduled('postfl_log_cleanup')) {
            wp_schedule_event(time(), 'daily', 'postfl_log_cleanup');
        }
    }

    public function deactivate(): void {
        delete_option(POSTFL_OPTION_NAME);
        global $wpdb;
        $table_name = $wpdb->prefix . self::$DB_NAME;
        $wpdb->query("DROP TABLE IF EXISTS $table_name");

        wp_clear_scheduled_hook(PostFL_Schedule::$CRON_HOOK);
		wp_clear_scheduled_hook('postfl_log_cleanup');
		delete_option(PostFL_Schedule::$DAILY_COUNTER_OPTION);
		$this->scheduler_engine->unregister_runtime_hooks();
    }

	public function plugin_init(){
		$this->register_rest_settings();
		if (is_admin() || wp_doing_ajax() || wp_doing_cron()) {
        	$this->check_plugin_integrity();
    	}
	}

	public function check_plugin_integrity(): void {
		$current_version = $this->config['version'] ?? '';
		if (version_compare($current_version, POSTFL_SETTING_VERSION, '<')) {
			if (!$this->is_db_table_exists()) {
				$this->db_install();
			}
			if (!wp_next_scheduled('postfl_log_cleanup')) {
				wp_schedule_event(time(), 'daily', 'postfl_log_cleanup');
			}
			$this->config['version'] = POSTFL_SETTING_VERSION;
			update_option(POSTFL_OPTION_NAME, $this->config);
		}
	}
	
	private function is_db_table_exists(): bool {
		global $wpdb;
		$table_name = $wpdb->prefix . self::$DB_NAME;
    
		$result = $wpdb->get_var($wpdb->prepare(
			"SHOW TABLES LIKE %s",
			$table_name
		));
		return $result === $table_name;
	}

    public function reload_scheduler($oldConfig,$newConfig): void {
        $this->config = wp_parse_args($newConfig, $this->get_default_settings());
        $this->scheduler_engine->update_config($newConfig);
    }

    public function init_menu(): void {
        add_options_page(
            __('Post Flow', 'post-flow'),
            __('Post Flow', 'post-flow'),
            'manage_options',
            'postfl_admin_page',
            [$this, 'admin_page']
        );
    }

    public function admin_page(): void {
        printf('<div class="wrap" id="post-flow">%s</div>', esc_html__('Loading…', 'post-flow'));
    }

    public function plugin_action_links($links): array {
        $settings_link = '<a href="' . admin_url('options-general.php?page=postfl_admin_page') . '">'.esc_html__("Setting",'post-flow').'</a>';
        array_unshift($links, $settings_link);
        return $links;
    }

    public function admin_enqueue_scripts($admin_page): void {
        if ('settings_page_postfl_admin_page' !== $admin_page) {
            return;
        }

        $asset_file = plugin_dir_path(__FILE__) . 'build/index.asset.php';
        if (!file_exists($asset_file)) {
            return;
        }
        $asset = include $asset_file;

        wp_enqueue_script(
            'postfl-script',
            plugins_url('build/index.js', __FILE__),
            $asset['dependencies'],
            $asset['version'],
            true
        );
		wp_set_script_translations('postfl-script','post-flow',plugin_dir_path( __FILE__ ) . 'languages');

        wp_localize_script(
            'postfl-script',
            'postfl_data',
            [
				'default_settings' => $this->get_default_settings(),
                'textdomain' => 'post-flow',
                'publish_types' => $this->get_publish_types(),
                'publish_cates' => $this->get_publish_cates(),
                'publish_status' => $this->get_publish_status(),
                'publish_authors' => $this->get_authors(),
				'time_units' => $this->time_units(),
				'schedule_options' => $this->schedule_options(),
            ]
        );

        wp_enqueue_style(
            'postfl-script-style',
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
				'label'=> __('Type', 'post-flow'),
				'options' => array(
					array(
						'label' => __('Disallow', 'post-flow'),
						'value' =>false
					),
					array(
						'label' => __('Allow', 'post-flow'),
						'value' => true
					),
				),
			),
			'weekday' =>array(
				'label' => __('Weekday', 'post-flow'),
				'options' => array(
					array('label' => __('All Weekday', 'post-flow'), 'value' => 0),
					array('label' => __('Monday', 'post-flow'), 'value' => 1),
					array('label' => __('Tuesday', 'post-flow'), 'value' => 2),
					array('label' => __('Wednesday', 'post-flow'), 'value' => 3),
					array('label' => __('Thursday', 'post-flow'), 'value' => 4),
					array('label' => __('Friday', 'post-flow'), 'value' => 5),
					array('label' => __('Saturday', 'post-flow'), 'value' => 6),
					array('label' => __('Sunday', 'post-flow'), 'value' => 7),
				),
			),
			'timefrom' => array(
				'label' => __('Time From', 'post-flow'),
				'type' => 'time',
				'placeholder' => '00:00',
			),
			'timeto' => array(
				'label' => __('Time To', 'post-flow'),
				'type' => 'time',
				'placeholder' => '23:59',
			),
		);
	}
	private function time_units() {
		return array(
			array(
				'key' => 'seconds',
				'name' => __('Seconds', 'post-flow'),
			),
			array(
				'key' => 'minutes',
				'name' => __('Minutes', 'post-flow'),
			),
			array(
				'key' => 'hours',
				'name' => __('Hours', 'post-flow'),
			),
			array(
				'key' => 'days',
				'name' => __('Days', 'post-flow'),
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
        if (false === get_option(POSTFL_OPTION_NAME)) {
            add_option(POSTFL_OPTION_NAME, $this->get_default_settings());
            $this->load_config();
        }
        register_setting(
            'options',
            POSTFL_OPTION_NAME,
            [
                'type' => 'object',
                'default' => $this->get_default_settings(),
                'sanitize_callback' => [$this, 'sanitize_settings'],
                'show_in_rest' => [
                    'schema' => $this->get_settings_schema(),
                ],
            ]
        );
    }

    public function sanitize_settings($input) {
        $sanitized = [];
        $defaults = $this->get_default_settings();
        
        // 验证并清理版本号
        $sanitized['version'] = sanitize_text_field($input['version'] ?? $defaults['version']);
        
        $sanitized['enable'] = isset($input['enable']) ? (bool) $input['enable'] : $defaults['enable'];
        $sanitized['random_mode'] = isset($input['random_mode']) ? (bool) $input['random_mode'] : $defaults['random_mode'];
        $sanitized['restart_on_manual'] = isset($input['restart_on_manual']) ? (bool) $input['restart_on_manual'] : $defaults['restart_on_manual'];
        $sanitized['debug_mode'] = isset($input['debug_mode']) ? (bool) $input['debug_mode'] : $defaults['debug_mode'];
        
        $sanitized['trigger'] = [
            'value' => isset($input['trigger']['value']) ? max(1, intval($input['trigger']['value'])) : $defaults['trigger']['value'],
            'unit' => in_array($input['trigger']['unit'] ?? '', ['seconds', 'minutes', 'hours', 'days']) 
                ? $input['trigger']['unit'] 
                : $defaults['trigger']['unit']
        ];
        
        $sanitized['publish_count'] = isset($input['publish_count']) ? max(1, intval($input['publish_count'])) : $defaults['publish_count'];
        $sanitized['daily_limit'] = isset($input['daily_limit']) ? max(0, intval($input['daily_limit'])) : $defaults['daily_limit'];
        
        $sanitized['recycle'] = [
            'enable' => isset($input['recycle']['enable']) ? (bool) $input['recycle']['enable'] : $defaults['recycle']['enable'],
            'as_new' => isset($input['recycle']['as_new']) ? (bool) $input['recycle']['as_new'] : $defaults['recycle']['as_new'],
            'history_day' => isset($input['recycle']['history_day']) ? (bool) $input['recycle']['history_day'] : $defaults['recycle']['history_day'],
            'min_age' => [
                'value' => isset($input['recycle']['min_age']['value']) ? max(0, intval($input['recycle']['min_age']['value'])) : $defaults['recycle']['min_age']['value'],
                'unit' => in_array($input['recycle']['min_age']['unit'] ?? '', ['seconds', 'minutes', 'hours', 'days']) 
                    ? $input['recycle']['min_age']['unit'] 
                    : $defaults['recycle']['min_age']['unit']
            ]
        ];
        
        $sanitized['schedule'] = [];
        if (isset($input['schedule']) && is_array($input['schedule'])) {
            foreach ($input['schedule'] as $schedule_item) {
                if (is_array($schedule_item)) {
                    $item = [
                        'type' => isset($schedule_item['type']) ? (bool) $schedule_item['type'] : false,
                        'weekday' => isset($schedule_item['weekday']) && in_array($schedule_item['weekday'], range(0, 7)) 
                            ? intval($schedule_item['weekday']) 
                            : 0,
                        'timefrom' => isset($schedule_item['timefrom']) && preg_match('/^(0[0-9]|1[0-9]|2[0-3]):[0-5][0-9]$/', $schedule_item['timefrom']) 
                            ? $schedule_item['timefrom'] 
                            : '00:00',
                        'timeto' => isset($schedule_item['timeto']) && preg_match('/^(0[0-9]|1[0-9]|2[0-3]):[0-5][0-9]$/', $schedule_item['timeto']) 
                            ? $schedule_item['timeto'] 
                            : '23:59'
                    ];
                    $sanitized['schedule'][] = $item;
                }
            }
        }
        
        $valid_post_types = get_post_types(['public' => true], 'names');
        $sanitized['publish_type'] = [];
        if (isset($input['publish_type']) && is_array($input['publish_type'])) {
            foreach ($input['publish_type'] as $type) {
                if (in_array($type, $valid_post_types)) {
                    $sanitized['publish_type'][] = sanitize_text_field($type);
                }
            }
        }
        if (empty($sanitized['publish_type'])) {
            $sanitized['publish_type'] = $defaults['publish_type'];
        }
        
        $sanitized['publish_cate'] = [];
        if (isset($input['publish_cate']) && is_array($input['publish_cate'])) {
            foreach ($input['publish_cate'] as $cate_id) {
                $cate_id = intval($cate_id);
                if ($cate_id > 0 && term_exists($cate_id, 'category')) {
                    $sanitized['publish_cate'][] = $cate_id;
                }
            }
        }
        
        $valid_statuses = array_keys(get_post_statuses());
        $sanitized['publish_status'] = [];
        if (isset($input['publish_status']) && is_array($input['publish_status'])) {
            foreach ($input['publish_status'] as $status) {
                if (in_array($status, $valid_statuses)) {
                    $sanitized['publish_status'][] = sanitize_text_field($status);
                }
            }
        }
        if (empty($sanitized['publish_status'])) {
            $sanitized['publish_status'] = $defaults['publish_status'];
        }
        
        $sanitized['publish_author'] = [];
        if (isset($input['publish_author']) && is_array($input['publish_author'])) {
            foreach ($input['publish_author'] as $author_id) {
                $author_id = intval($author_id);
                if ($author_id > 0 && get_user_by('id', $author_id)) {
                    $sanitized['publish_author'][] = $author_id;
                }
            }
        }
        return $sanitized;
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
			'version' => POSTFL_SETTING_VERSION,
			'enable' => false,
			'trigger' => array(
				'value' => 1,
				'unit' => 'hours',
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

        if ($log_count >= 1000) {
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
	public function get_logs_callback($request) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::$DB_NAME;
        $limit = $request->get_param('limit') ? (int) $request->get_param('limit') : 100;

        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM $table_name ORDER BY id DESC LIMIT %d",
                $limit
            )
        );

        return new \WP_REST_Response($results, 200);
    }

	public function clear_logs_callback(\WP_REST_Request $request) {
        global $wpdb;
        $table_name = $wpdb->prefix . self::$DB_NAME;
        $wpdb->query("TRUNCATE TABLE $table_name");
        return new \WP_REST_Response(['message' => __('All logs cleared.', 'post-flow')], 200);
    }

}

PostFL_Manager::get_instance();
