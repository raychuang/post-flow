<?php
class PostFlowSchedule {

    public static $DAILY_COUNTER_OPTION = 'pfs_daily_counter';

    /**
     * The custom cron hook name.
     * @var string
     */
    public static $CRON_HOOK = 'pfs_auto_post_hook';

    /**
     * The custom cron schedule name.
     * @var string
     */
    private static  $CRON_SCHEDULE = 'pfs_schedule';

    /**
     * The plugin configuration array.
     * @var array
     */
    private array $config;

    /**
     * The transient key for the job lock.
     * @var string
     */
    private static $JOB_LOCK_KEY = 'pfs_job_lock';

	/**
     * The duration in seconds for the job lock to prevent race conditions.
     * This should be longer than the maximum expected job execution time.
     * @var int
     */
    private static $JOB_LOCK_DURATION = 5 * MINUTE_IN_SECONDS; // 5 minutes

    /**
     * A flag to prevent recursive hook execution within a single request.
     * This is still useful for intra-request logic.
     * @var bool
     */
    private static bool $is_self_update = false;


	public function __construct(array $config) {
        $this->config = $config;
        if ($this->config['enable']) {
            $this->register_runtime_hooks();
        }
    }

	public function update_config(array $new_config): void {
		$this->write_log("Config updated", 'info');

		$old_config = $this->config;
		$this->config = $new_config;
		if($old_config['enable']!== $new_config['enable']) {
			if($new_config['enable']) {
				$this->register_runtime_hooks();
				$this->schedule_event(true);
			} else {
				$this->unregister_runtime_hooks();
				wp_clear_scheduled_hook(self::$CRON_HOOK);
			}
		}

		if ($new_config['enable']){
			if(
				$old_config['trigger']['value'] !== $new_config['trigger']['value'] ||
				$old_config['trigger']['unit'] !== $new_config['trigger']['unit']
			) {
				$this->schedule_event(true);
			}
		}

	}

	/**
     * Registers the core hooks needed for the plugin to run.
     */
    public function register_runtime_hooks(): void {
        // Core scheduling hooks
        add_action(self::$CRON_HOOK, [$this, 'auto_post']);
        add_filter('cron_schedules', [$this, 'set_next_schedule'], 99);

        // Reliability hooks
        add_action('wp_head', [$this, 'heartbeat']);

        // Feature hooks
        if (!empty($this->config['restart_on_manual'])) {
            add_action('publish_post', [$this, 'check_for_restart'], 10, 2);
        }
    }

	public function unregister_runtime_hooks(): void {
		remove_action(self::$CRON_HOOK, [$this, 'auto_post']);
		remove_filter('cron_schedules', [$this, 'set_next_schedule'], 99);
		remove_action('wp_head', [$this, 'heartbeat']);
		if (!empty($this->config['restart_on_manual'])) {
			remove_action('publish_post', [$this, 'check_for_restart'], 10);
		}
	}

    /*
     * Schedules the main cron event.
     *
     * @param bool $restart If true, resets the schedule timer.
     * @return string|null Message on success or failure.
     */
    public function schedule_event(bool $restart = false): ?string {
        if (!$this->config['enable']) {
            return null;
        }

        wp_clear_scheduled_hook(self::$CRON_HOOK);

        $delay_seconds = $restart ? $this->time_to_seconds($this->config['trigger']['value'], $this->config['trigger']['unit']) : 0;
        $timestamp = time() + $delay_seconds;

        $schedules = wp_get_schedules();

        if (!isset($schedules[self::$CRON_SCHEDULE])) {
            $message = __("Could not find schedule entry. Another plugin might be interfering.", 'POSTFLOW_TEXTDOMAIN');
        } elseif (wp_schedule_event($timestamp, self::$CRON_SCHEDULE, self::$CRON_HOOK) !== false) {
            $message = $restart ? null : __("Post Flow Scheduler Enabled!", POSTFLOW_TEXTDOMAIN);
        } else {
            $message = __("wp_schedule_event() failed. Another plugin might be interfering.", POSTFLOW_TEXTDOMAIN);
        }

        if ($message) {
            $this->write_log($message);
        }

        if ($this->config['debug_mode']) {
            $scheduled_time = wp_next_scheduled(self::$CRON_HOOK);
            $formatted_time = date("Y-m-d H:i:s", $scheduled_time + (get_option('gmt_offset') * HOUR_IN_SECONDS));
            $this->write_log(sprintf(__("DEBUG: Next run scheduled for %s.", POSTFLOW_TEXTDOMAIN), $formatted_time));
        }

        return $message;
    }

    /**
     * Main worker function triggered by the cron hook.
     */
    public function auto_post(): void {
        if (get_transient(self::$JOB_LOCK_KEY)) {
            if ($this->config['debug_mode']) {
                $this->write_log('DEBUG: Job lock is active. Another process is likely running. Aborting.');
            }
            return;
        }
        set_transient(self::$JOB_LOCK_KEY, time(), self::$JOB_LOCK_DURATION);

		try{
			if (!$this->config['enable']) return;
			if (!$this->verify_cron_event()) return;
			if (!$this->time_check()) return;

			if ($this->config['debug_mode']) {
				$this->write_log(__("DEBUG: Cron hook triggered, looking for eligible posts...", POSTFLOW_TEXTDOMAIN));
			}

			// Check daily limit
			$daily_counter = get_option(self::$DAILY_COUNTER_OPTION, ['day' => 0, 'count' => 0]);
			$today = (int) current_time('z'); // Day of the year

			if ($daily_counter['day'] !== $today) {
				$daily_counter = ['day' => $today, 'count' => 0];
			}

			if ($this->config['daily_limit'] > 0 && $daily_counter['count'] >= $this->config['daily_limit']) {
				if ($this->config['debug_mode']) {
					$this->write_log(sprintf(__("DEBUG: Daily limit of %d reached.", POSTFLOW_TEXTDOMAIN), $this->config['daily_limit']));
				}
				return;
			}

			// Build query arguments for eligible posts
			$args = [
				'posts_per_page'      => $this->config['publish_count'],
				'post_type'           => $this->config['publish_type'],
				'post_status'         => $this->config['publish_status'],
				'category__in'        => $this->config['publish_cate'],
				'author__in'          => $this->config['publish_author'],
				'orderby'             => $this->config['random_mode'] ? 'rand' : 'date',
				'order'               => 'ASC',
				'ignore_sticky_posts' => true,
			];

			$args = apply_filters('pfs_eligible_query', $args);
			$results = new WP_Query($args);

			// If no eligible posts, try to recycle
			if (!$results->have_posts() && $this->config['recycle']['enable']) {
				if ($this->config['debug_mode']) {
					$this->write_log(__('DEBUG: No eligible posts found, entering Recycle Mode.', POSTFLOW_TEXTDOMAIN));
				}
				$results = $this->get_recyclable_posts();
			}

			if ($results && $results->have_posts()) {
				$published_count = 0;
				while ($results->have_posts() && $published_count < $this->config['publish_count']) {
					$results->the_post();
					$post_id = get_the_ID();
					$post_title = get_the_title();
					$current_status = get_post_status($post_id);

					$update_data = [
						'ID'            => $post_id,
						'post_status'   => 'publish',
						'post_date'     => current_time('mysql'),
						'post_date_gmt' => current_time('mysql', 1),
					];

					if ($current_status === 'publish') { // This is a recycled post
						if ($this->config['recycle']['as_new']) {
							// Temporarily set to draft to regenerate slugs, etc.
							wp_update_post(['ID' => $post_id, 'post_status' => 'draft']);
						}
						$update_data = apply_filters('pfs_recycle_post', $update_data);
						$log_message = sprintf(__("POST RECYCLED: '%s' (ID: %d)", POSTFLOW_TEXTDOMAIN), $post_title, $post_id);
					} else {
						$update_data = apply_filters('pfs_publish_post', $update_data);
						$log_message = sprintf(__("POST PUBLISHED: '%s' (ID: %d) from status '%s'", POSTFLOW_TEXTDOMAIN), $post_title, $post_id, $current_status);
					}

					self::$is_self_update = true;
					kses_remove_filters();
					$return = wp_update_post($update_data, true);
					kses_init_filters();
					self::$is_self_update = false;

					if (is_wp_error($return)) {
						$this->write_log(sprintf(__("ERROR: Failed to update post %d. Reason: %s", POSTFLOW_TEXTDOMAIN), $post_id, $return->get_error_message()), 'error');
					} else {
						$this->write_log($log_message);
						$published_count++;
						$daily_counter['count']++;
					}

					if ($this->config['daily_limit'] > 0 && $daily_counter['count'] >= $this->config['daily_limit']) {
						break;
					}
				}
				wp_reset_postdata();

				// Update daily counter
				update_option(self::$DAILY_COUNTER_OPTION, $daily_counter);

			} else {
				$this->write_log(__("Unable to find any eligible posts to publish or recycle.", POSTFLOW_TEXTDOMAIN));
			}
		} finally {
            delete_transient(self::$JOB_LOCK_KEY);
        }
		if($this->config['debug_mode']) {
			$scheduledTime = wp_next_scheduled(self::$CRON_HOOK);
			$formatTime = date("Y-m-d H:i:s", $scheduledTime + (get_option( 'gmt_offset' ) * HOUR_IN_SECONDS )) . " " . get_option('timezone_string');
			$this->write_log(sprintf(__("DEBUG: Next run scheduled for %s.", POSTFLOW_TEXTDOMAIN), $formatTime));
		}
    }

    /**
     * Gets a WP_Query object for posts eligible for recycling.
     */
    private function get_recyclable_posts(): ?WP_Query {
        $recycle_conf = $this->config['recycle'];

        $args = [
            'posts_per_page'      => $this->config['publish_count'],
            'post_type'           => $this->config['publish_type'],
            'post_status'         => 'publish',
            'category__in'        => $this->config['publish_cate'],
            'author__in'          => $this->config['publish_author'],
            'orderby'             => $this->config['random_mode'] ? 'rand' : 'date',
            'order'               => 'ASC',
            'ignore_sticky_posts' => true,
            'date_query'          => [
                'relation' => 'AND',
            ],
        ];



        if ($recycle_conf['history_day']) {
            $today = current_time('timestamp');
            $args['date_query'][] = [
                'month' => date('n', $today),
                'day'   => date('j', $today),
				'before'=>'today'
			];
        }else{
			if ($recycle_conf['min_age']['value'] > 0) {
				$seconds = self::time_to_seconds($recycle_conf['min_age']['value'], $recycle_conf['min_age']['unit']);
				$before_time = date('Y-m-d H:i:s', current_time('timestamp') - $seconds);
				$args['date_query'][] = [
					'before' => $before_time,
					'inclusive' => false,
				];
			}
		}

        $args = apply_filters('pfs_recycle_query', $args);

        return new WP_Query($args);
    }

    /**
     * Reliability check: Ensures the cron event is not lost.
     */
    public function heartbeat(): void {
        if ($this->config['enable'] && !wp_next_scheduled(self::$CRON_HOOK)) {
            $this->write_log("Notice! Cron hook was missing. Resetting...", 'critical');
            $this->schedule_event();
        }
    }

    /**
     * Reliability check: Ensures no duplicate cron events exist.
     */
    private function verify_cron_event(): bool {
        $crons = get_option('cron');
        $event_count = 0;
        if (!is_array($crons)) return true;

        foreach ($crons as $timestamp => $cron) {
            if (isset($cron[self::$CRON_HOOK])) {
                $event_count++;
            }
        }

        if ($event_count > 1) {
            wp_clear_scheduled_hook(self::$CRON_HOOK);
            $this->schedule_event(); // Reschedule a single, clean event
            $this->write_log("CRON: Found {$event_count} duplicate events. Cleared and reset.", 'error');
            return false; // Stop this execution
        }
        return true;
    }

    /**
     * Adds a custom cron schedule based on plugin settings.
     */
    public function set_next_schedule(array $schedules): array {
        if ($this->config['enable']) {
            $schedules[self::$CRON_SCHEDULE] = [
                'interval' => $this->time_to_seconds($this->config['trigger']['value'], $this->config['trigger']['unit']),
                'display'  => __('Post Flow Scheduler Interval', POSTFLOW_TEXTDOMAIN)
            ];
        }
        return $schedules;
    }

    /**
     * Checks if the current time is within the allowed schedule.
     */
	private function time_check(): bool {
        if (empty($this->config['schedule']) || !is_array($this->config['schedule'])) {
            return true;
        }

        $now = current_time('timestamp');
        $current_weekday = (int)date('N', $now); // 1 (Mon) - 7 (Sun)
        $current_time = date('H:i', $now);

        $has_allow = false;
        $allow_matched = false;
        $deny_matched = false;

        foreach ($this->config['schedule'] as $row) {
            if (!isset($row['type'], $row['weekday'], $row['timefrom'], $row['timeto'])) {
                continue;
            }
            $is_allow = (bool)$row['type'];
            if ($is_allow) {
                $has_allow = true;
            }

            // 0 代表全周，1-7为周一到周日
            $weekday_match = ($row['weekday'] == 0) || ($row['weekday'] == $current_weekday);

            // 时间段判断
            $from = $row['timefrom'];
            $to = $row['timeto'];

			$time_match = false;
            if ($from <= $to) {
                $time_match = ($current_time >= $from && $current_time <= $to);
            }

            if ($weekday_match && $time_match) {
                if ($is_allow) {
                    $allow_matched = true;
                } else {
                    $deny_matched = true;
                }
            }
        }

        if ($has_allow) {

            return $allow_matched && !$deny_matched;
        } else {
            // 黑名单模式：只要命中deny就拒绝
            return !$deny_matched;
        }
    }

    /**
     * Restarts the schedule timer if a post is manually published.
     */
    public function check_for_restart($post_id, $post): void {
		if (self::$is_self_update) {return;}
        if (!$this->config['enable'] || !$this->config['restart_on_manual']) return;
        if ($post->post_date !== $post->post_modified) return; // Ignore updates to old posts

        $this->schedule_event(true);
        if ($this->config['debug_mode']) {
            $this->write_log(sprintf(__("DEBUG: Manual publish of post %d triggered a schedule restart.", POSTFLOW_TEXTDOMAIN), $post_id));
        }
    }


    public static function time_to_seconds($value, string $unit): int {
        $multipliers = ['hours' => HOUR_IN_SECONDS,'minutes'=>60, 'days' => DAY_IN_SECONDS, 'seconds' => 1];
        $multiplier = $multipliers[$unit] ?? HOUR_IN_SECONDS;
        return (int)$value * $multiplier;
    }

    /**
     * Writes a message to the plugin's log table.
     */
    private function write_log(string $msg, string $level_str = 'info'): void {
        global $wpdb;
        $table_name = $wpdb->prefix . 'pfs_log';

        $levels = ['error' => 0, 'critical' => 1, 'info' => 2];
        $level = $levels[$level_str] ?? 2;

        $wpdb->insert($table_name, [
            'log_time'  => date('Y-m-d H:i:s'),
            'msg'   => $msg,
            'level' => $level,
        ]);
    }
}
