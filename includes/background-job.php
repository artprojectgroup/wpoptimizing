<?php
/**
 * The common piece every long process runs on: a job the server works on by itself, in slices,
 * until it is done, whatever the volume, whether the screen stays open or not.
 *
 * WHY. Long processes were loops in the browser (one AJAX request per batch) or one long request.
 * Either way they died with the tab, with a request that hit the host's time limit, or with an item
 * that took PHP down, and nothing picked them up again (a shop, 02/12/2026, images first). They
 * also ignored the server's load, which the automatic cleanup already respected.
 *
 * HOW. Same model as the analysis (scan-engine.php) and the bulk image job:
 *  - The button only launches the job. Each slice works for a few seconds and queues the next one
 *    (Action Scheduler, or WP-Cron nudged with spawn_cron).
 *  - The screen's status poll moves the job on itself when the background has gone quiet (WP-Cron
 *    blocked on the host), and a watchdog event every five minutes picks up a job whose worker died
 *    with nobody watching.
 *  - A lock with the slice's start time keeps two workers off the same job; a lock older than the
 *    type's limit belongs to a dead worker and is taken over.
 *  - Poison item: the process writes down what it is about to touch (mark_current()); if that kills
 *    PHP, the next slice finds it there, hands it to the type's 'poison' callback and goes past it.
 *  - The server's load: the same limit as the automatic cleanup (50 % of the CPU by default). Over
 *    it the job waits and goes on, by itself, once the load is under it again.
 *
 * A type registers a 'step' callback that does the work from the job's own cursor until the time
 * is up, and says whether it reached the end. Everything else lives here.
 *
 * @package WPOptimizing
 * @since   0.1.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Background jobs: registry, queue, lock, watchdog, poll.
 */
final class WPOPT_Background_Job {

	/** One slice of work; the job type travels as the argument. */
	const HOOK = 'wpoptimizing_bgjob_step';

	/** Picks up the jobs whose worker died. */
	const WATCHDOG_HOOK = 'wpoptimizing_bgjob_watchdog';

	/** Prefix of each job's option (not autoloaded). */
	const OPTION = 'wpoptimizing_bgjob_';

	/** Prefix of each job's item list (not autoloaded). */
	const ITEMS = 'wpoptimizing_bgjob_items_';

	/** Prefix of the jobs of a type waiting for the one under way (not autoloaded). */
	const QUEUE = 'wpoptimizing_bgjob_queue_';

	/** Most jobs of a type that may wait. */
	const QUEUE_MAX = 20;

	/** Prefix of each job's lock (transient holding the slice's start time). */
	const LOCK = 'wpoptimizing_bgjob_lock_';

	/**
	 * Registered types.
	 *
	 * @var array<string,array>
	 */
	private static $types = array();

	/**
	 * Register a job type.
	 *
	 * @param string $type Key (a-z, 0-9, _).
	 * @param array  $args {
	 *     @type callable $step    function( array &$job, float $until ): bool — works until $until, true when done.
	 *     @type callable $finish  Optional. function( array $job, string $how ) — $how: done|stopped.
	 *     @type callable $poison  Optional. function( array &$job, string $item ) — the item that took PHP down.
	 *     @type bool     $as_user Run each slice as the user who launched the job (capability checks inside).
	 *     @type int      $stale   Seconds after which a held lock is a dead worker's. Default 150.
	 *     @type bool     $panel   Shown, while it runs, in the plugin's common progress notice.
	 *     @type callable $light   Optional. function( array $job ): bool — what comes next hardly uses
	 *                             the server, so it does not wait for the load to go down.
	 *     @type callable $label   Optional. Returns what the notice calls it, called when it is shown. A
	 *                             label stored with the job is in the language of whoever launched
	 *                             it, and a job launched by cron is in the site's language, not the
	 *                             user's: an English line on a Spanish screen (artprojectgroup.com,
	 *                             03/12/2026). Called at display time, it speaks the viewer's language.
	 * }
	 * @return void
	 */
	public static function register( $type, array $args ) {
		$type = sanitize_key( (string) $type );
		if ( '' === $type || empty( $args['step'] ) ) {
			return;
		}
		self::$types[ $type ] = array_merge(
			array(
				'step'    => null,
				'finish'  => null,
				'poison'  => null,
				'as_user' => false,
				'stale'   => 150,
				'panel'   => false,
				'label'   => null,
				'light'   => null,
			),
			$args
		);
	}

	/**
	 * The registered types.
	 *
	 * @return string[]
	 */
	public static function types() {
		return array_keys( self::$types );
	}

	/**
	 * Whether a type is registered.
	 *
	 * @param string $type Type.
	 * @return bool
	 */
	public static function has_type( $type ) {
		return isset( self::$types[ (string) $type ] );
	}

	/**
	 * The job of a type as stored, or null.
	 *
	 * @param string $type Type.
	 * @return array|null
	 */
	public static function get( $type ) {
		$job = get_option( self::OPTION . $type, null );
		return is_array( $job ) && isset( $job['status'] ) ? $job : null;
	}

	/**
	 * Save a job.
	 *
	 * @param string $type Type.
	 * @param array  $job  Job.
	 * @return void
	 */
	public static function put( $type, array $job ) {
		update_option( self::OPTION . $type, $job, false );
	}

	/**
	 * The job's item list (what a list-driven job works through).
	 *
	 * The list is deleted and created again with each job, and with a persistent object cache
	 * another process can write back a "this option does not exist" from before: the worker then got
	 * an empty list and the job ended as done without touching anything (a shop, 26/12/2026). So a
	 * list that is not as long as the job says is read from the database itself.
	 *
	 * @param string $type Type.
	 * @return array
	 */
	public static function items( $type ) {
		$items = (array) get_option( self::ITEMS . $type, array() );
		$job   = self::get( $type );
		if ( null === $job || count( $items ) === (int) ( $job['total'] ?? 0 ) ) {
			return $items;
		}
		global $wpdb;
		$raw    = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::ITEMS . $type ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The cached copy is the one in doubt.
		$stored = null === $raw ? null : maybe_unserialize( $raw );
		return is_array( $stored ) ? $stored : $items;
	}

	/**
	 * Whether a job is under way (working or waiting for the server). Pure.
	 *
	 * @param array|null $job Job.
	 * @return bool
	 */
	public static function is_active( $job ) {
		return is_array( $job ) && in_array( (string) ( $job['status'] ?? '' ), array( 'running', 'waiting', 'stopping' ), true );
	}

	/**
	 * Launch a job. Refused while another job of the same type is under way.
	 *
	 * @param string     $type  Type.
	 * @param array      $data  What the type needs to know (kept in the job).
	 * @param array|null $items The list it works through, if any.
	 * @return array|WP_Error The job.
	 */
	public static function launch( $type, array $data = array(), $items = null ) {
		if ( ! self::has_type( $type ) ) {
			return new WP_Error( 'wpoptimizing_bgjob_type', 'unknown job type' );
		}
		if ( self::is_active( self::get( $type ) ) ) {
			return new WP_Error( 'wpoptimizing_bgjob_busy', __( 'The previous run of this action is still working. Wait for it to finish, or stop it.', 'wpoptimizing' ) );
		}
		if ( is_array( $items ) ) {
			update_option( self::ITEMS . $type, array_values( $items ), false );
		} else {
			delete_option( self::ITEMS . $type );
		}
		$job = array_merge(
			array(
				'total'  => is_array( $items ) ? count( $items ) : 0,
				'pos'    => 0,
				'failed' => 0,
			),
			$data,
			array(
				'type'      => (string) $type,
				'status'    => 'running',
				'user'      => (int) ( $data['user'] ?? get_current_user_id() ),
				'started'   => time(),
				'heartbeat' => time(),
				'finished'  => 0,
				'current'   => '',
			)
		);
		self::put( $type, $job );
		delete_transient( self::LOCK . $type );
		self::arm_watchdog();
		self::enqueue( $type );
		return $job;
	}

	/**
	 * Launch a list job, or leave it waiting for the one of its type under way.
	 *
	 * Refusing it made people wait on the screen between one deletion and the next, and a job
	 * waiting for the CPU could hold the door for minutes (a shop, 26/12/2026). The same list
	 * asked for twice (the answer to the first try got lost) is not queued again.
	 *
	 * @since 0.1.14
	 * @param string $type  Type.
	 * @param array  $data  What the type needs to know.
	 * @param array  $items The list it works through.
	 * @return array|WP_Error The job under way.
	 */
	public static function launch_or_queue( $type, array $data, array $items ) {
		$items  = array_values( $items );
		$active = self::get( $type );
		if ( ! self::is_active( $active ) ) {
			return self::launch( $type, $data, $items );
		}
		$same  = static function ( array $a, array $list ) use ( $data, $items ) {
			return $list === $items && ( $a['scope'] ?? '' ) === ( $data['scope'] ?? '' ) && ! empty( $a['destructive'] ) === ! empty( $data['destructive'] );
		};
		$queue = self::queue( $type );
		if ( 'stopping' !== $active['status'] && $same( $active, self::items( $type ) ) ) {
			return $active;
		}
		foreach ( $queue as $entry ) {
			if ( $same( $entry['data'], $entry['items'] ) ) {
				return $active;
			}
		}
		if ( count( $queue ) >= self::QUEUE_MAX ) {
			return self::launch( $type, $data, $items ); // Says that one is still working.
		}
		$data['user'] = get_current_user_id();
		$queue[]      = array(
			'data'  => $data,
			'items' => $items,
		);
		update_option( self::QUEUE . $type, $queue, false );
		// The one under way may have ended while this one was being written down.
		if ( ! self::is_active( self::get( $type ) ) ) {
			self::launch_next( $type );
		}
		return (array) self::get( $type );
	}

	/**
	 * The jobs of a type that wait for the one under way.
	 *
	 * @param string $type Type.
	 * @return array<int,array{data:array,items:array}>
	 */
	public static function queue( $type ) {
		$queue = get_option( self::QUEUE . $type, array() );
		return is_array( $queue ) ? array_values( $queue ) : array();
	}

	/**
	 * Launch the first job that waits, if none is under way.
	 *
	 * @param string $type Type.
	 * @return bool Whether one was launched.
	 */
	private static function launch_next( $type ) {
		$queue = self::queue( $type );
		if ( empty( $queue ) || self::is_active( self::get( $type ) ) ) {
			return false;
		}
		$next = array_shift( $queue );
		update_option( self::QUEUE . $type, $queue, false ); // Emptied, never deleted: a deleted option can come back from a stale cache.
		return ! is_wp_error( self::launch( $type, $next['data'], $next['items'] ) );
	}

	/**
	 * Forget the jobs that wait: whoever stops the one under way wants no more of it.
	 *
	 * @param string $type Type.
	 * @return void
	 */
	private static function clear_queue( $type ) {
		if ( self::queue( $type ) ) {
			update_option( self::QUEUE . $type, array(), false );
		}
	}

	/**
	 * Stop a job where it is. What it did stays done; the type closes it ('finish' with 'stopped').
	 *
	 * @param string $type Type.
	 * @return void
	 */
	public static function stop( $type ) {
		$job = self::get( $type );
		if ( ! self::is_active( $job ) ) {
			return;
		}
		self::clear_queue( $type );
		self::unschedule( $type );
		$held  = get_transient( self::LOCK . $type );
		$stale = (int) ( self::$types[ $type ]['stale'] ?? 150 );
		if ( $held && ! self::lock_is_stale( $held, time(), $stale ) ) {
			// A slice is working right now: it closes the job when it ends, with its own items counted.
			$job['status'] = 'stopping';
			self::put( $type, $job );
			return;
		}
		$job['status']   = 'stopped';
		$job['finished'] = time();
		self::put( $type, $job );
		self::close( $type, $job, 'stopped' );
	}

	/**
	 * Write down the item a process is about to touch, so a slice that dies on it does not try
	 * it again. Saves the job at once.
	 *
	 * @param array  $job  Job (updated).
	 * @param string $item Item key.
	 * @return void
	 */
	public static function mark_current( array &$job, $item ) {
		// A stop asked for from the screen meanwhile must not be written over by this save.
		$stored = self::get( (string) $job['type'] );
		if ( 'stopping' === ( $stored['status'] ?? '' ) ) {
			$job['status'] = 'stopping';
		}
		$job['current'] = (string) $item;
		self::put( (string) $job['type'], $job );
	}

	/**
	 * Whether the screen asked the job to stop (seen by the last mark_current()). Pure.
	 *
	 * @param array $job Job.
	 * @return bool
	 */
	public static function stop_requested( array $job ) {
		return 'stopping' === ( $job['status'] ?? '' );
	}

	/**
	 * Clear the item written down with mark_current() (it went through).
	 *
	 * @param array $job Job (updated).
	 * @return void
	 */
	public static function clear_current( array &$job ) {
		$job['current'] = '';
	}

	/**
	 * The load check a process makes while it works, every few seconds: true when the server is
	 * over the limit and the slice should stop (the job is then left waiting).
	 *
	 * @param array $job   Job (updated).
	 * @param float $check Microtime of the last check (updated).
	 * @return bool
	 */
	public static function should_yield( array &$job, &$check ) {
		if ( microtime( true ) - (float) $check < 5 ) {
			return false;
		}
		$check = microtime( true );
		$pct   = self::load_pct();
		if ( null !== $pct && WPOPT_General_Cleanup::load_blocks( $pct, WPOPT_General_Cleanup::max_load(), false ) ) {
			$job['status'] = 'waiting';
			$job['load']   = (int) round( (float) $pct );
			return true;
		}
		return false;
	}

	/**
	 * The server's load in percent, or null where it cannot be read or there is no limit code.
	 *
	 * @return float|null
	 */
	private static function load_pct() {
		if ( ! class_exists( 'WPOPT_General_Cleanup' ) ) {
			return null;
		}
		$pct = WPOPT_General_Cleanup::server_load_pct();
		return null === $pct ? null : (float) $pct;
	}

	/**
	 * Queue the next slice: Action Scheduler when there is one, else WP-Cron nudged now.
	 *
	 * @param string $type  Type.
	 * @param int    $delay Seconds to wait (a busy server); 0 runs it as soon as possible.
	 * @return void
	 */
	public static function enqueue( $type, $delay = 0 ) {
		$delay = max( 0, (int) $delay );
		$args  = array( (string) $type );
		// Waiting for the server replaces whatever was queued to run right away.
		if ( $delay > 0 ) {
			wp_clear_scheduled_hook( self::HOOK, $args );
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( self::HOOK, $args, 'wpoptimizing' );
			}
		}
		if ( function_exists( 'as_enqueue_async_action' ) && function_exists( 'as_schedule_single_action' ) ) {
			if ( self::is_queued( self::HOOK, $args ) ) {
				return;
			}
			if ( $delay > 0 ) {
				as_schedule_single_action( time() + $delay, self::HOOK, $args, 'wpoptimizing' );
			} else {
				as_enqueue_async_action( self::HOOK, $args, 'wpoptimizing' );
				self::tick();
			}
			return;
		}
		if ( ! wp_next_scheduled( self::HOOK, $args ) ) {
			wp_schedule_single_event( time() + max( 1, $delay ), self::HOOK, $args );
		}
		if ( 0 === $delay ) {
			self::tick();
		}
	}

	/**
	 * Have WP-Cron run what has just been queued: now, or as soon as this cron run ends. A site
	 * with no visits has nobody to ask for the next run, and spawn_cron() does nothing inside one,
	 * so every slice waited for the next visitor.
	 *
	 * @since 0.5.2
	 * @return void
	 */
	public static function tick() {
		if ( ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) || ! function_exists( 'spawn_cron' ) ) {
			return;
		}
		// Action Scheduler looks at its queue once a minute, and only if somebody visits the site.
		if ( function_exists( 'as_enqueue_async_action' ) && ! wp_next_scheduled( 'action_scheduler_run_queue', array( 'WPOptimizing' ) ) ) {
			wp_schedule_single_event( time() + 1, 'action_scheduler_run_queue', array( 'WPOptimizing' ) );
		}
		if ( ! wp_doing_cron() ) {
			spawn_cron( time() );
		} elseif ( 'cli' !== PHP_SAPI && ! has_action( 'shutdown', array( __CLASS__, 'chain' ) ) ) {
			add_action( 'shutdown', array( __CLASS__, 'chain' ), PHP_INT_MAX );
		}
	}

	/**
	 * Ask for the next cron run, when this one has ended.
	 *
	 * @since 0.5.2
	 * @return void
	 */
	public static function chain() {
		sleep( 1 ); // The slice is due a second after it was queued.
		wp_remote_post(
			site_url( 'wp-cron.php' ),
			array(
				'timeout'   => 0.01,
				'blocking'  => false,
				/** This filter is documented in wp-includes/class-wp-http-streams.php */
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter for loopback requests.
			)
		);
	}

	/**
	 * Take a waiting job up again now: what it was waiting for has ended.
	 *
	 * @since 0.5.2
	 * @param string $type Type.
	 * @return void
	 */
	public static function wake( $type ) {
		$job = self::get( $type );
		if ( ! self::is_active( $job ) || 'waiting' !== $job['status'] || get_transient( self::LOCK . $type ) ) {
			return;
		}
		$job['status']    = 'running';
		$job['started']   = time(); // As just launched: the screen's poll steps in within seconds.
		$job['heartbeat'] = time();
		self::put( $type, $job );
		self::unschedule( $type );
		self::enqueue( $type );
	}

	/**
	 * Whether Action Scheduler already has this slice waiting. Only PENDING counts:
	 * as_has_scheduled_action() counts the RUNNING one too, which is the slice asking, so no slice
	 * ever queued the next one and, with WooCommerce, each waited for the watchdog, five to ten
	 * minutes later (artprojectgroup.es, 24/12/2026).
	 *
	 * @since 0.1.8
	 * @param string $hook Hook.
	 * @param array  $args Arguments.
	 * @return bool
	 */
	public static function is_queued( $hook, array $args = array() ) {
		return function_exists( 'as_get_scheduled_actions' ) && (bool) as_get_scheduled_actions(
			array(
				'hook'     => (string) $hook,
				'args'     => $args,
				'group'    => 'wpoptimizing',
				'status'   => 'pending',
				'per_page' => 1,
			),
			'ids'
		);
	}

	/**
	 * The watchdog: every five minutes while some job is under way.
	 *
	 * @return void
	 */
	public static function arm_watchdog() {
		if ( ! wp_next_scheduled( self::WATCHDOG_HOOK ) ) {
			wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, self::WATCHDOG_HOOK );
		}
	}

	/**
	 * Take a type's queued slices off.
	 *
	 * @param string $type Type.
	 * @return void
	 */
	public static function unschedule( $type ) {
		$args = array( (string) $type );
		wp_clear_scheduled_hook( self::HOOK, $args );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK, $args, 'wpoptimizing' );
		}
	}

	/**
	 * Whether a held lock is from a worker that died. Pure.
	 *
	 * @param mixed $held  Lock value (start time).
	 * @param int   $now   Now.
	 * @param int   $stale Seconds after which it is a dead worker's.
	 * @return bool
	 */
	public static function lock_is_stale( $held, $now, $stale = 150 ) {
		return (int) $held > 0 && ( (int) $now - (int) $held ) > max( 30, (int) $stale );
	}

	/**
	 * Seconds one slice may work: longer from a real cron (no web server to time out), never near
	 * PHP's own limit.
	 *
	 * @param string $type Type.
	 * @return float
	 */
	public static function budget( $type ) {
		$budget = ( 'cli' === PHP_SAPI ) ? 50 : 20;
		$max    = (int) ini_get( 'max_execution_time' );
		if ( $max > 0 ) {
			$budget = min( $budget, max( 5, $max - 10 ) );
		}
		/**
		 * Filters how many seconds one slice of a background job may work.
		 *
		 * @since 0.1.0
		 * @param int    $budget Seconds.
		 * @param string $type   Job type.
		 */
		return (float) max( 3, (int) apply_filters( 'wpoptimizing_background_job_budget', $budget, (string) $type ) );
	}

	/**
	 * One slice of work. Hooked to HOOK; the status poll calls it too when the background has gone
	 * quiet.
	 *
	 * @param string $type Type.
	 * @return void
	 */
	public static function step( $type ) {
		$type = (string) $type;
		$job  = self::get( $type );
		if ( ! self::has_type( $type ) || ! self::is_active( $job ) ) {
			return;
		}
		$cfg  = self::$types[ $type ];
		$lock = self::LOCK . $type;
		$held = get_transient( $lock );
		if ( $held && ! self::lock_is_stale( $held, time(), (int) $cfg['stale'] ) ) {
			return; // Another worker has it.
		}
		if ( 'stopping' === $job['status'] ) {
			// Stopped while a slice worked, and that slice never came back to close it.
			$job['status']   = 'stopped';
			$job['finished'] = time();
			self::put( $type, $job );
			self::unschedule( $type );
			self::close( $type, $job, 'stopped' );
			delete_transient( $lock );
			return;
		}
		set_transient( $lock, time(), DAY_IN_SECONDS );
		self::arm_watchdog();

		// The server is busy: wait, and go on once it is under the limit again.
		$light = is_callable( $cfg['light'] ) && call_user_func( $cfg['light'], $job );
		$pct   = $light ? null : self::load_pct();
		if ( null !== $pct && WPOPT_General_Cleanup::load_blocks( $pct, WPOPT_General_Cleanup::max_load(), 'waiting' === $job['status'] ) ) {
			$job['status']    = 'waiting';
			$job['heartbeat'] = time();
			$job['load']      = (int) round( $pct );
			self::put( $type, $job );
			delete_transient( $lock );
			self::enqueue( $type, MINUTE_IN_SECONDS );
			return;
		}
		$job['status'] = 'running';
		unset( $job['load'] );

		if ( function_exists( 'ignore_user_abort' ) ) {
			ignore_user_abort( true );
		}

		// The capability checks inside the process see the person who launched it, not "nobody".
		$prev_user = get_current_user_id();
		if ( $cfg['as_user'] && (int) $job['user'] > 0 && (int) $job['user'] !== $prev_user ) {
			wp_set_current_user( (int) $job['user'] );
		}
		// And in the language of whoever manages the plugin: what it writes is read on their screen.
		$switched = function_exists( 'wpoptimizing_switch_to_admin_locale' ) && wpoptimizing_switch_to_admin_locale();

		// The last slice died on this item: it does not get a second chance to take PHP down.
		if ( '' !== (string) $job['current'] ) {
			$item           = (string) $job['current'];
			$job['current'] = '';
			++$job['failed'];
			if ( is_callable( $cfg['poison'] ) ) {
				call_user_func_array( $cfg['poison'], array( &$job, $item ) );
			}
			self::put( $type, $job );
		}

		$next  = null;
		$until = microtime( true ) + self::budget( $type );
		$done  = (bool) call_user_func_array( $cfg['step'], array( &$job, $until ) );

		$job['heartbeat'] = time();
		$job['current']   = '';
		$stored           = self::get( $type );
		if ( 'stopping' === ( $stored['status'] ?? '' ) ) {
			// Stopped from the screen while this slice worked: what it did stays, nothing more is queued.
			$job['status']   = 'stopped';
			$job['finished'] = time();
			self::put( $type, $job );
			self::unschedule( $type );
			self::close( $type, $job, 'stopped' );
		} elseif ( $done ) {
			$job['status']   = 'done';
			$job['finished'] = time();
			self::put( $type, $job );
			self::unschedule( $type );
			self::close( $type, $job, 'done' );
		} else {
			self::put( $type, $job );
			$next = 'waiting' === $job['status'] ? MINUTE_IN_SECONDS : 0;
		}
		if ( $switched ) {
			restore_previous_locale();
		}
		if ( $cfg['as_user'] && get_current_user_id() !== $prev_user ) {
			wp_set_current_user( $prev_user );
		}
		delete_transient( $lock );
		if ( null !== $next ) {
			// After letting go of the lock: a worker that took the next slice before would drop it.
			self::enqueue( $type, $next );
		} else {
			self::launch_next( $type );
		}
	}

	/**
	 * Close a job that ended (done or stopped): the type's 'finish', then the item list goes.
	 *
	 * @param string $type Type.
	 * @param array  $job  Job.
	 * @param string $how  done|stopped.
	 * @return void
	 */
	private static function close( $type, array $job, $how ) {
		$cfg = self::$types[ $type ] ?? array();
		if ( ! empty( $cfg['finish'] ) && is_callable( $cfg['finish'] ) ) {
			$prev_user = get_current_user_id();
			if ( ! empty( $cfg['as_user'] ) && (int) $job['user'] > 0 && (int) $job['user'] !== $prev_user ) {
				wp_set_current_user( (int) $job['user'] );
			}
			call_user_func( $cfg['finish'], $job, $how );
			if ( get_current_user_id() !== $prev_user ) {
				wp_set_current_user( $prev_user );
			}
		}
		delete_option( self::ITEMS . $type );
	}

	/**
	 * Hook target for HOOK.
	 *
	 * @param string $type Type.
	 * @return void
	 */
	public static function run_hook( $type = '' ) {
		self::step( (string) $type );
	}

	/**
	 * The watchdog: every job under way whose worker went quiet gets a new slice queued.
	 *
	 * @return void
	 */
	public static function watchdog() {
		$any = false;
		foreach ( array_keys( self::$types ) as $type ) {
			$job = self::get( $type );
			if ( ! self::is_active( $job ) ) {
				$any = self::launch_next( $type ) || $any;
				continue;
			}
			$any = true;
			if ( time() - (int) $job['heartbeat'] > 3 * MINUTE_IN_SECONDS ) {
				$held = get_transient( self::LOCK . $type );
				if ( $held && self::lock_is_stale( $held, time(), (int) self::$types[ $type ]['stale'] ) ) {
					delete_transient( self::LOCK . $type );
				}
				self::enqueue( $type );
			}
		}
		if ( $any ) {
			self::arm_watchdog();
		}
	}

	/**
	 * What the screen shows of a job. Pure.
	 *
	 * @param array|null $job Job.
	 * @return array
	 */
	public static function public_view( $job ) {
		if ( ! is_array( $job ) ) {
			return array( 'status' => 'none' );
		}
		// A job that measures its progress in its own unit (bytes of a file…) shows a percentage only.
		$own = isset( $job['progress_total'] );
		return array(
			'type'    => (string) ( $job['type'] ?? '' ),
			'status'  => (string) $job['status'],
			'done'    => $own ? (int) ( $job['progress'] ?? 0 ) : (int) ( $job['pos'] ?? 0 ),
			'total'   => $own ? (int) $job['progress_total'] : (int) ( $job['total'] ?? 0 ),
			'pct'     => $own,
			'failed'  => (int) ( $job['failed'] ?? 0 ),
			'load'    => (int) ( $job['load'] ?? 0 ),
			'label'   => self::label_of( (string) ( $job['type'] ?? '' ), $job ),
			'started' => (int) ( $job['started'] ?? 0 ),
		);
	}

	/**
	 * What a job is called on the screen, in the language of the person looking at it.
	 *
	 * @param string $type Type.
	 * @param array  $job  Job.
	 * @return string
	 */
	private static function label_of( $type, array $job ) {
		if ( isset( self::$types[ $type ] ) && is_callable( self::$types[ $type ]['label'] ) ) {
			$own = (string) call_user_func( self::$types[ $type ]['label'] );
			if ( '' !== $own ) {
				return $own;
			}
		}
		return (string) ( $job['label'] ?? '' );
	}

	/**
	 * The screen's status poll: report, and move the job on when the background has gone quiet.
	 *
	 * @param string $type Type.
	 * @return array
	 */
	public static function poll( $type ) {
		$job = self::get( $type );
		// A job waiting for the CPU is looked at again by its own minute-long schedule: the screen
		// polls every three seconds, and stepping it from here every 30 seconds put the work back
		// on a busy server from the very page that was watching it wait.
		$quiet = 'waiting' === ( $job['status'] ?? '' ) ? 2 * MINUTE_IN_SECONDS : 30;
		// Not one slice yet: Action Scheduler may take a minute to look at its queue, and somebody is
		// watching a bar at zero.
		if ( 'running' === ( $job['status'] ?? '' ) && (int) $job['heartbeat'] <= (int) ( $job['started'] ?? 0 ) ) {
			$quiet = 5;
		}
		if ( self::has_type( $type ) && self::is_active( $job ) && time() - (int) $job['heartbeat'] > $quiet ) {
			$held = get_transient( self::LOCK . $type );
			if ( ! $held || self::lock_is_stale( $held, time(), (int) self::$types[ $type ]['stale'] ) ) {
				self::step( $type );
				$job = self::get( $type );
			}
		}
		return self::public_view( $job );
	}

	/**
	 * AJAX: how a job goes (and move it on). Nonce 'wpoptimizing_bgjob'.
	 *
	 * @return void
	 */
	public static function ajax_status() {
		self::ajax_guard();
		$type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in the guard.
		if ( ! self::has_type( $type ) ) {
			wp_send_json_error( array( 'message' => 'unknown' ), 400 );
		}
		$view           = self::poll( $type );
		$view['queued'] = count( self::queue( $type ) );
		wp_send_json_success( $view );
	}

	/**
	 * AJAX: stop a job.
	 *
	 * @return void
	 */
	public static function ajax_stop() {
		self::ajax_guard();
		$type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in the guard.
		if ( ! self::has_type( $type ) ) {
			wp_send_json_error( array( 'message' => 'unknown' ), 400 );
		}
		self::stop( $type );
		wp_send_json_success( self::public_view( self::get( $type ) ) );
	}

	/**
	 * The common progress notice at the top of the plugin's screens. It is now the notice of every
	 * background task, these jobs among them (wpoptimizing_tasks_render_notice()).
	 *
	 * @return void
	 */
	public static function render_panel() {
		if ( function_exists( 'wpoptimizing_tasks_render_notice' ) ) {
			wpoptimizing_tasks_render_notice();
		}
	}

	/**
	 * Capability and nonce of the status and stop calls.
	 *
	 * @return void
	 */
	private static function ajax_guard() {
		if ( ! current_user_can( wpoptimizing_cap() ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		check_ajax_referer( 'wpoptimizing_bgjob', 'nonce' );
	}
}

add_action( WPOPT_Background_Job::HOOK, array( 'WPOPT_Background_Job', 'run_hook' ) );
add_action( WPOPT_Background_Job::WATCHDOG_HOOK, array( 'WPOPT_Background_Job', 'watchdog' ) );
add_action( 'wpoptimizing_unified_daily', array( 'WPOPT_Background_Job', 'watchdog' ) ); // Its own event may have been lost.
add_action( 'wp_ajax_wpoptimizing_bgjob_status', array( 'WPOPT_Background_Job', 'ajax_status' ) );
add_action( 'wp_ajax_wpoptimizing_bgjob_stop', array( 'WPOPT_Background_Job', 'ajax_stop' ) );
