<?php
/**
 * Plugin Name: Breathing Exercise
 * Description: Adds a 1-minute breathing exercise with user streak tracking and a leaderboard.
 * Version: 1.0.0
 * Author: Anita Aksentowicz
 * Text Domain: breathing-exercise
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Breathing_Exercise {
	const VERSION            = '1.0.0';
	const NONCE_ACTION       = '_breathing_complete';
	const STREAK_META_KEY    = '_breathing_current_streak';
	const BEST_META_KEY      = '_breathing_best_streak';
	const TOTAL_META_KEY     = '_breathing_total_sessions';
	const LAST_DATE_META_KEY = '_breathing_last_completed';

	public function __construct() {
		add_action( 'init', array( $this, 'register_shortcodes' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'wp_ajax_breathing_complete', array( $this, 'handle_complete_session' ) );
		add_action( 'wp_ajax_nopriv_breathing_complete', array( $this, 'handle_logged_out_completion' ) );
	}

	public function register_shortcodes() {
		add_shortcode( 'breathing_hub', array( $this, 'render_hub_shortcode' ) );
		add_shortcode( 'breathing_exercise', array( $this, 'render_exercise_shortcode' ) );
		add_shortcode( 'breathing_leaderboard', array( $this, 'render_leaderboard_shortcode' ) );
	}

	public function register_assets() {
		$asset_url = plugin_dir_url( __FILE__ );

		wp_register_style(
			'breathing-exercise',
			$asset_url . 'assets/css/breathing.css',
			array(),
			self::VERSION
		);

		wp_register_script(
			'breathing-exercise',
			$asset_url . 'assets/js/breathing.js',
			array(),
			self::VERSION,
			true
		);
	}

	public function render_hub_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'limit' => 10,
				'title' => __( 'Take a minute!', 'breathing-exercise' ),
			),
			$atts,
			'breathing_hub'
		);

		$exercise_markup    = $this->render_exercise_shortcode( array( 'title' => $atts['title'] ) );
		$leaderboard_markup = $this->render_leaderboard_shortcode( array( 'limit' => $atts['limit'] ) );

		return sprintf(
			'<div class="hub">%1$s%2$s</div>',
			$exercise_markup,
			$leaderboard_markup
		);
	}

	public function render_exercise_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'title'    => __( 'Take a minute!', 'breathing-exercise' ),
				'subtitle' => __( 'Breathe in calm, breathe out tension. One guided minute can reset your day.', 'breathing-exercise' ),
			),
			$atts,
			'breathing_exercise'
		);

		wp_enqueue_style( 'breathing-exercise' );
		wp_enqueue_script( 'breathing-exercise' );

		$instance_id    = wp_unique_id( 'breathing-' );
		$user_progress  = is_user_logged_in() ? $this->get_user_progress( get_current_user_id() ) : $this->get_empty_progress();
		$exercise_setup = array(
			'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
			'nonce'        => wp_create_nonce( self::NONCE_ACTION ),
			'isLoggedIn'   => is_user_logged_in(),
			'duration'     => 60,
			'phases'       => array(
				array(
					'label'    => __( 'Breathe in', 'breathing-exercise' ),
					'instruction' => __( 'Breathe in slowly through your nose.', 'breathing-exercise' ),
					'duration' => 3,
				),
				array(
					'label'    => __( 'Hold', 'breathing-exercise' ),
					'instruction' => __( 'Hold your breath gently.', 'breathing-exercise' ),
					'duration' => 3,
				),
				array(
					'label'    => __( 'Breathe out', 'breathing-exercise' ),
					'instruction' => __( 'Breathe out softly and fully.', 'breathing-exercise' ),
					'duration' => 4,
				),
			),
			'strings'      => array(
				'start'             => __( 'Start your minute', 'breathing-exercise' ),
				'inProgress'        => __( 'Keep following the circle', 'breathing-exercise' ),
				'intro'             => __( 'When you are ready, press start and match your breath to the circle.', 'breathing-exercise' ),
				'ready'             => __( 'Ready', 'breathing-exercise' ),
				'completedLabel'    => __( 'Complete', 'breathing-exercise' ),
				'complete'          => __( 'Minute complete. Beautiful work.', 'breathing-exercise' ),
				'reset'             => __( 'Start again', 'breathing-exercise' ),
				'loginPrompt'       => __( 'Log in to save your streak and join the leaderboard.', 'breathing-exercise' ),
				'alreadyCompleted'  => __( 'Your streak is already saved for today. Come back tomorrow for the next day.', 'breathing-exercise' ),
				'streakSaved'       => __( 'Your streak has been updated.', 'breathing-exercise' ),
				'requestFailed'     => __( 'The exercise completed, but the streak could not be updated right now.', 'breathing-exercise' ),
			),
			'userProgress' => $user_progress,
		);

		wp_add_inline_script(
			'breathing-exercise',
			'window.reathingData = window.reathingData || {}; window.reathingData[' . wp_json_encode( $instance_id ) . '] = ' . wp_json_encode( $exercise_setup ) . ';',
			'before'
		);

		ob_start();
		?>
		<section class="card exercise" id="<?php echo esc_attr( $instance_id ); ?>" data-breathing data-instance-id="<?php echo esc_attr( $instance_id ); ?>">
			<div class="card__glow"></div>
			<div class="card__content">
				<div class="eyebrow"><?php esc_html_e( '1-minute breathing exercise', 'breathing-exercise' ); ?></div>
				<h2 class="title"><?php echo esc_html( $atts['title'] ); ?></h2>
				<p class="copy"><?php echo esc_html( $atts['subtitle'] ); ?></p>

				<div class="stage" aria-live="polite">
					<div class="stage__halo"></div>
					<div class="stage__ring">
						<div class="stage__orb"></div>
					</div>
					<div class="stage__meta">
						<div class="stage__phase"><?php esc_html_e( 'Ready', 'breathing-exercise' ); ?></div>
						<div class="stage__timer">01:00</div>
					</div>
				</div>

				<div class="stat-row">
					<div class="stat">
						<span class="stat__label"><?php esc_html_e( 'Current streak', 'breathing-exercise' ); ?></span>
						<strong class="stat__value" data-current-streak><?php echo esc_html( (string) $user_progress['current_streak'] ); ?></strong>
					</div>
					<div class="stat">
						<span class="stat__label"><?php esc_html_e( 'Best streak', 'breathing-exercise' ); ?></span>
						<strong class="stat__value" data-best-streak><?php echo esc_html( (string) $user_progress['best_streak'] ); ?></strong>
					</div>
					<div class="stat">
						<span class="stat__label"><?php esc_html_e( 'Completed', 'breathing-exercise' ); ?></span>
						<strong class="stat__value" data-total-sessions><?php echo esc_html( (string) $user_progress['total_sessions'] ); ?></strong>
					</div>
				</div>

				<div class="actions">
					<button type="button" class="button" data-start><?php esc_html_e( 'Start your minute', 'breathing-exercise' ); ?></button>
					<button type="button" class="button button--secondary" data-reset disabled><?php esc_html_e( 'Reset', 'breathing-exercise' ); ?></button>
				</div>

				<p class="status" data-status><?php esc_html_e( 'When you are ready, press start and match your breath to the circle.', 'breathing-exercise' ); ?></p>

				<?php if ( ! is_user_logged_in() ) : ?>
					<p class="login-note"><?php esc_html_e( 'Guests can use the exercise, but streaks and leaderboard ranking are saved only for logged-in users.', 'breathing-exercise' ); ?></p>
				<?php endif; ?>
			</div>
		</section>
		<?php

		return (string) ob_get_clean();
	}

	public function render_leaderboard_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'limit' => 10,
				'title' => __( 'streak leaderboard', 'breathing-exercise' ),
			),
			$atts,
			'breathing_leaderboard'
		);

		wp_enqueue_style( 'breathing-exercise' );

		$limit       = max( 3, absint( $atts['limit'] ) );
		$leaderboard = $this->get_leaderboard( $limit );

		ob_start();
		?>
		<section class="card leaderboard">
			<div class="card__content">
				<div class="eyebrow"><?php esc_html_e( 'Community', 'breathing-exercise' ); ?></div>
				<h2 class="title"><?php echo esc_html( $atts['title'] ); ?></h2>
				<p class="copy"><?php esc_html_e( 'Celebrate consistency. Rankings are based on current day streaks, then best streak and total sessions.', 'breathing-exercise' ); ?></p>

				<?php if ( empty( $leaderboard ) ) : ?>
					<div class="empty-state">
						<?php esc_html_e( 'No streaks yet. Be the first person to complete today\'s minute.', 'breathing-exercise' ); ?>
					</div>
				<?php else : ?>
					<ol class="leaderboard__list">
						<?php foreach ( $leaderboard as $index => $entry ) : ?>
							<li class="leaderboard__item">
								<span class="leaderboard__rank"><?php echo esc_html( (string) ( $index + 1 ) ); ?></span>
								<div class="leaderboard__identity">
									<strong><?php echo esc_html( $entry['name'] ); ?></strong>
									<span><?php echo esc_html( sprintf( __( '%1$s sessions completed', 'breathing-exercise' ), $entry['total_sessions'] ) ); ?></span>
								</div>
								<div class="leaderboard__streak">
									<strong><?php echo esc_html( (string) $entry['current_streak'] ); ?></strong>
									<span><?php esc_html_e( 'days', 'breathing-exercise' ); ?></span>
								</div>
							</li>
						<?php endforeach; ?>
					</ol>
				<?php endif; ?>
			</div>
		</section>
		<?php

		return (string) ob_get_clean();
	}

	public function handle_complete_session() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error(
				array(
					'message' => __( 'Log in to save your streak.', 'breathing-exercise' ),
				),
				403
			);
		}

		$user_id  = get_current_user_id();
		$progress = $this->get_user_progress( $user_id );
		$today    = $this->get_local_date();

		if ( $progress['last_completed'] === $today ) {
			wp_send_json_success(
				array(
					'message'  => __( 'Your streak is already saved for today.', 'breathing-exercise' ),
					'progress' => $progress,
				)
			);
		}

		$yesterday = $this->get_local_date( '-1 day' );
		$streak    = ( $progress['last_completed'] === $yesterday ) ? $progress['current_streak'] + 1 : 1;
		$best      = max( $streak, $progress['best_streak'] );
		$total     = $progress['total_sessions'] + 1;

		update_user_meta( $user_id, self::STREAK_META_KEY, $streak );
		update_user_meta( $user_id, self::BEST_META_KEY, $best );
		update_user_meta( $user_id, self::TOTAL_META_KEY, $total );
		update_user_meta( $user_id, self::LAST_DATE_META_KEY, $today );

		wp_send_json_success(
			array(
				'message'  => __( 'Your streak has been updated.', 'breathing-exercise' ),
				'progress' => $this->get_user_progress( $user_id ),
			)
		);
	}

	public function handle_logged_out_completion() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		wp_send_json_error(
			array(
				'message' => __( 'Log in to save your streak and appear on the leaderboard.', 'breathing-exercise' ),
			),
			403
		);
	}

	private function get_user_progress( $user_id ) {
		$current_streak = (int) get_user_meta( $user_id, self::STREAK_META_KEY, true );
		$best_streak    = (int) get_user_meta( $user_id, self::BEST_META_KEY, true );
		$total_sessions = (int) get_user_meta( $user_id, self::TOTAL_META_KEY, true );
		$last_completed = (string) get_user_meta( $user_id, self::LAST_DATE_META_KEY, true );
		$today          = $this->get_local_date();
		$yesterday      = $this->get_local_date( '-1 day' );

		if ( $last_completed && $last_completed !== $today && $last_completed !== $yesterday ) {
			$current_streak = 0;
		}

		return array(
			'current_streak' => max( 0, $current_streak ),
			'best_streak'    => max( 0, $best_streak ),
			'total_sessions' => max( 0, $total_sessions ),
			'last_completed' => $last_completed,
		);
	}

	private function get_empty_progress() {
		return array(
			'current_streak' => 0,
			'best_streak'    => 0,
			'total_sessions' => 0,
			'last_completed' => '',
		);
	}

	private function get_local_date( $modifier = 'now' ) {
		$timezone = wp_timezone();
		$date     = new DateTimeImmutable( 'now', $timezone );

		if ( 'now' !== $modifier ) {
			$date = $date->modify( $modifier );
		}

		return $date->format( 'Y-m-d' );
	}

	private function get_leaderboard( $limit ) {
		$user_query = new WP_User_Query(
			array(
				'number'     => max( 50, $limit * 10 ),
				'meta_key'   => self::STREAK_META_KEY,
				'orderby'    => 'meta_value_num',
				'order'      => 'DESC',
				'fields'     => array( 'ID', 'display_name' ),
				'meta_query' => array(
					array(
						'key'     => self::STREAK_META_KEY,
						'value'   => 0,
						'compare' => '>',
						'type'    => 'NUMERIC',
					),
				),
			)
		);

		$results = array();
		$users   = $user_query->get_results();

		foreach ( $users as $user ) {
			$progress = $this->get_user_progress( $user->ID );

			if ( $progress['current_streak'] <= 0 ) {
				continue;
			}

			$results[] = array(
				'name'           => $user->display_name ? $user->display_name : __( 'Anonymous user', 'breathing-exercise' ),
				'current_streak' => $progress['current_streak'],
				'best_streak'    => $progress['best_streak'],
				'total_sessions' => $progress['total_sessions'],
			);
		}

		usort(
			$results,
			static function( $left, $right ) {
				if ( $left['current_streak'] !== $right['current_streak'] ) {
					return $right['current_streak'] <=> $left['current_streak'];
				}

				if ( $left['best_streak'] !== $right['best_streak'] ) {
					return $right['best_streak'] <=> $left['best_streak'];
				}

				return $right['total_sessions'] <=> $left['total_sessions'];
			}
		);

		return array_slice( $results, 0, $limit );
	}
}

new Breathing_Exercise();
