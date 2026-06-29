<?php
namespace membercore\cli\commands;

use membercore\courses\models\Course;
use membercore\courses\models\Section;
use membercore\courses\models\Lesson;

class Courses {


	protected $faker;

	public function __construct() {
		$this->faker = \Faker\Factory::create();
	}

	/**
	 * Create Courses
	 *
	 * @alias make-courses
	 *
	 * ## OPTIONS
	 *
	 * [--count=<count>]
	 * : How many courses.
	 * ---
	 * default: 5
	 * ---
	 */
	function create_courses( $args, $assoc_args ) {
		$count = isset( $assoc_args['count'] ) ? (int) $assoc_args['count'] : 5;

		for ( $i = 1; $i <= $count; $i++ ) {

			$post = array(
				'post_title'   => $this->faker->sentence( 5 ),
				'post_content' => $this->faker->paragraph( 4 ),
				'post_type'    => Course::$cpt,
				'post_status'  => 'publish',
			);

			// Insert the post into the database.
			wp_insert_post( $post );

		}

		// todo: create course + sections + lessons

		\WP_CLI::success( 'Courses created' );
	}

	/**
	 * Create sections.
	 *
	 * @alias make-sections
	 *
	 * <course_id>
	 * : The ID of the course.
	 *
	 * ## OPTIONS
	 *
	 * [--count=<count>]
	 * : How many courses.
	 * ---
	 * default: 5
	 *
	 * [--lessons=<lessons>]
	 * : How many lessons per course.
	 * ---
	 * default: false
	 * ---
	 */
	public function create_sections( $args, $assoc_args ) {
		list( $course_id ) = $args;
		$count             = $assoc_args['count'];
		$with_lessons      = $assoc_args['lessons'];

		if ( ! $course_id ) {
			\WP_CLI::error( 'Course ID must be provided' );
		}

		if ( ! is_numeric( $count ) || $count < 0 ) {
			\WP_CLI::error( 'Count must be greater than 0' );
		}

		// create sections + lessons
		$course = new Course( $course_id );

		if ( ! $course->ID ) {
			\WP_CLI::error( 'Course not found, please check the ID' );
		}

		// create sections
		for ( $i = 1; $i <= $count; $i++ ) {
			$section_title = $i . substr( date( 'jS', mktime( 0, 0, 0, 1, ( $i % 10 == 0 ? 9 : ( $i % 100 > 20 ? $i % 10 : $i % 100 ) ), 2000 ) ), -2 ) . ' Section';
			$sections[]    = new Section(
				array(
					'title'         => $section_title,
					'uuid'          => wp_generate_uuid4(),
					'course_id'     => $course->ID,
					'section_order' => $i - 1,
				)
			);
		}

		// maybe add lessons to sections if stated
		foreach ( $sections as $section ) {
			$section_id = $section->store();
			$section    = new Section( $section_id );

			if ( ! is_numeric( $with_lessons ) || $with_lessons < 0 ) {
				continue;
			}
			// dump($with_lessons);
			for ( $i = 1; $i <= $with_lessons; $i++ ) {

				$post = array(
					'post_title'   => $this->faker->sentence( 5 ),
					'post_content' => $this->faker->paragraph( 4 ),
					'post_type'    => Lesson::$cpt,
					'post_status'  => 'publish',
				);

				// Insert the post into the database.
				$lesson_id = wp_insert_post( $post );

				$lesson               = new Lesson( $lesson_id );
				$lesson->section_id   = $section_id;
				$lesson->lesson_order = $i - 1;

				$lesson->store();
			}
		}

		\WP_CLI::success( 'Sections created' );
	}

	/**
	 * Generate lessons.
	 *
	 * @alias make-lessons
	 *
	 * ## OPTIONS
	 *
	 * [--count=<count>]
	 * : How many courses.
	 * ---
	 * default: 5
	 * ---
	 */
	function create_lessons( $args, $assoc_args ) {
		list( $action ) = $args;

		// todo: create lessons

		\WP_CLI::success( 'Courses created' );
	}

	/**
	 * Generate a full course tree from the bundled content library: courses,
	 * sections, lessons and (when the add-ons are available) quizzes with
	 * questions and assignments.
	 *
	 * Content comes from assets/courses.json, so the generated courses read as
	 * coherent, real material rather than placeholder text. Quizzes and
	 * assignments live in separate add-on plugins (membercore-course-quizzes,
	 * membercore-course-assignments); if the matching add-on is not active it
	 * is skipped, unless --activate-addons is passed, in which case it is
	 * activated and the command re-runs in a fresh process so the add-on's
	 * classes are loaded.
	 *
	 * @alias make
	 *
	 * ## OPTIONS
	 *
	 * [--courses=<courses>]
	 * : How many courses to create. Defaults to every course in the library.
	 *   If greater than the library size, courses are reused with a numbered
	 *   suffix to keep titles unique.
	 *
	 * [--status=<status>]
	 * : Post status for generated courses/lessons/quizzes/assignments.
	 * ---
	 * default: publish
	 * ---
	 *
	 * [--activate-addons]
	 * : Activate the quizzes/assignments add-ons if they are not active.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mpcs generate
	 *     wp mpcs generate --courses=5 --activate-addons
	 *     wp mpcs generate --status=draft
	 */
	public function generate( $args, $assoc_args ) {
		$status   = isset( $assoc_args['status'] ) ? $assoc_args['status'] : 'publish';
		$activate = isset( $assoc_args['activate-addons'] );

		$library = $this->load_course_library();

		if ( empty( $library ) ) {
			\WP_CLI::error( 'No course content found in assets/courses.json.' );
		}

		$requested = isset( $assoc_args['courses'] ) ? max( 1, (int) $assoc_args['courses'] ) : count( $library );

		$quizzes_enabled     = class_exists( 'membercore\\quizzes\\models\\Quiz' );
		$assignments_enabled = class_exists( 'membercore\\assignments\\models\\Assignment' );

		// Resolve add-on availability, collecting any that need activating.
		$to_activate = array();

		if ( ! $quizzes_enabled ) {
			if ( $activate ) {
				$to_activate[] = 'membercore-course-quizzes';
			} else {
				\WP_CLI::warning( 'Quizzes add-on is not active; quizzes will be skipped. Pass --activate-addons to enable it.' );
			}
		}

		if ( ! $assignments_enabled ) {
			if ( $activate ) {
				$to_activate[] = 'membercore-course-assignments';
			} else {
				\WP_CLI::warning( 'Assignments add-on is not active; assignments will be skipped. Pass --activate-addons to enable it.' );
			}
		}

		// Add-on classes can't be loaded mid-process (they boot on plugins_loaded),
		// so activate then re-run the command in a fresh process.
		if ( ! empty( $to_activate ) ) {
			foreach ( $to_activate as $plugin ) {
				\WP_CLI::log( "Activating {$plugin}..." );
				\WP_CLI::runcommand( "plugin activate {$plugin}", array( 'exit_error' => false ) );
			}

			$flags = sprintf( '--courses=%d --status=%s', $requested, escapeshellarg( $status ) );

			\WP_CLI::log( 'Re-running generation with add-ons loaded...' );
			\WP_CLI::runcommand( "mpcs generate {$flags}", array( 'exit_error' => true ) );
			return;
		}

		$total = array(
			'courses'     => 0,
			'sections'    => 0,
			'lessons'     => 0,
			'quizzes'     => 0,
			'questions'   => 0,
			'assignments' => 0,
		);

		$library_size = count( $library );

		for ( $i = 0; $i < $requested; $i++ ) {
			$course_def = $library[ $i % $library_size ];

			// Suffix the title once we start reusing courses, to keep them unique.
			$suffix = $i >= $library_size ? ' (' . ( (int) floor( $i / $library_size ) + 1 ) . ')' : '';

			$course_id = wp_insert_post(
				array(
					'post_title'   => $course_def['title'] . $suffix,
					'post_content' => isset( $course_def['description'] ) ? $course_def['description'] : '',
					'post_type'    => Course::$cpt,
					'post_status'  => $status,
				)
			);

			if ( is_wp_error( $course_id ) || ! $course_id ) {
				\WP_CLI::warning( 'Failed to create a course; skipping.' );
				continue;
			}

			$total['courses']++;

			$section_defs = isset( $course_def['sections'] ) ? $course_def['sections'] : array();

			foreach ( $section_defs as $s => $section_def ) {
				$section = new Section(
					array(
						'title'         => $section_def['title'],
						'uuid'          => wp_generate_uuid4(),
						'course_id'     => $course_id,
						'section_order' => $s,
					)
				);

				$section_id = $section->store();

				if ( is_wp_error( $section_id ) ) {
					continue;
				}

				$total['sections']++;
				$order = 0;

				$lesson_defs = isset( $section_def['lessons'] ) ? $section_def['lessons'] : array();
				foreach ( $lesson_defs as $lesson_def ) {
					$lesson_id = wp_insert_post(
						array(
							'post_title'   => $lesson_def['title'],
							'post_content' => isset( $lesson_def['content'] ) ? $lesson_def['content'] : '',
							'post_type'    => Lesson::$cpt,
							'post_status'  => $status,
						)
					);

					if ( is_wp_error( $lesson_id ) || ! $lesson_id ) {
						continue;
					}

					$lesson               = new Lesson( $lesson_id );
					$lesson->section_id   = $section_id;
					$lesson->lesson_order = $order++;
					$lesson->store();

					$total['lessons']++;
				}

				if ( $quizzes_enabled ) {
					$quiz_defs = isset( $section_def['quizzes'] ) ? $section_def['quizzes'] : array();
					foreach ( $quiz_defs as $quiz_def ) {
						$total['questions'] += $this->create_quiz( $section_id, $order++, $quiz_def, $status );
						$total['quizzes']++;
					}
				}

				if ( $assignments_enabled ) {
					$assignment_defs = isset( $section_def['assignments'] ) ? $section_def['assignments'] : array();
					foreach ( $assignment_defs as $assignment_def ) {
						$this->create_assignment( $section_id, $order++, $assignment_def, $status );
						$total['assignments']++;
					}
				}
			}
		}

		\WP_CLI::success(
			sprintf(
				'Generated %d courses, %d sections, %d lessons, %d quizzes (%d questions), %d assignments.',
				$total['courses'],
				$total['sections'],
				$total['lessons'],
				$total['quizzes'],
				$total['questions'],
				$total['assignments']
			)
		);
	}

	/**
	 * Load the bundled course content library.
	 *
	 * @return array
	 */
	private function load_course_library() {
		$json_file = plugin_dir_path( __DIR__ ) . 'assets/courses.json';

		if ( ! file_exists( $json_file ) ) {
			return array();
		}

		$data = json_decode( file_get_contents( $json_file ), true );

		return is_array( $data ) ? $data : array();
	}

	/**
	 * Create a quiz with its authored questions inside the given section.
	 *
	 * Questions are persisted as rows and referenced from the quiz content as
	 * question blocks, which is how the quiz reads its questions.
	 *
	 * @param int    $section_id The parent section ID.
	 * @param int    $order      The lesson order within the section.
	 * @param array  $quiz_def   The quiz definition from the content library.
	 * @param string $status     The post status.
	 *
	 * @return int The number of questions created.
	 */
	private function create_quiz( $section_id, $order, $quiz_def, $status ) {
		$quiz_id = wp_insert_post(
			array(
				'post_title'   => isset( $quiz_def['title'] ) ? $quiz_def['title'] : 'Quiz',
				'post_content' => '',
				'post_type'    => \membercore\quizzes\models\Quiz::$cpt,
				'post_status'  => $status,
			)
		);

		if ( is_wp_error( $quiz_id ) || ! $quiz_id ) {
			return 0;
		}

		$blocks        = array();
		$created       = 0;
		$question_no   = 1;
		$question_defs = isset( $quiz_def['questions'] ) ? $quiz_def['questions'] : array();

		foreach ( $question_defs as $question_def ) {
			$type    = isset( $question_def['type'] ) ? $question_def['type'] : 'multiple-choice';
			$options = isset( $question_def['options'] ) ? array_values( $question_def['options'] ) : array();
			$answer  = isset( $question_def['answer'] ) ? (string) (int) $question_def['answer'] : '0';

			$question = new \membercore\quizzes\models\Question(
				array(
					'quiz_id'  => $quiz_id,
					'number'   => $question_no,
					'text'     => isset( $question_def['text'] ) ? $question_def['text'] : '',
					'type'     => $type,
					'options'  => $options,
					'answer'   => $answer,
					'points'   => isset( $question_def['points'] ) ? (int) $question_def['points'] : 1,
					'required' => true,
					'feedback' => isset( $question_def['feedback'] ) ? $question_def['feedback'] : '',
				)
			);

			$question_id = $question->store();

			if ( is_wp_error( $question_id ) || ! $question_id ) {
				continue;
			}

			$blocks[] = '<!-- wp:membercore-courses/' . $type . '-question {"questionId":' . (int) $question_id . '} /-->';
			$created++;
			$question_no++;
		}

		wp_update_post(
			array(
				'ID'           => $quiz_id,
				'post_content' => implode( "\n\n", $blocks ),
			)
		);

		$quiz                        = new \membercore\quizzes\models\Quiz( $quiz_id );
		$quiz->section_id            = $section_id;
		$quiz->lesson_order          = $order;
		$quiz->require_passing_score = true;
		$quiz->passing_score         = isset( $quiz_def['passing_score'] ) ? (int) $quiz_def['passing_score'] : 70;
		$quiz->passing_score_unit    = 'percent';
		$quiz->allow_retakes         = true;
		$quiz->retake_limit          = 2;
		$quiz->store();

		return $created;
	}

	/**
	 * Create an assignment inside the given section.
	 *
	 * @param int    $section_id     The parent section ID.
	 * @param int    $order          The lesson order within the section.
	 * @param array  $assignment_def The assignment definition from the content library.
	 * @param string $status         The post status.
	 *
	 * @return void
	 */
	private function create_assignment( $section_id, $order, $assignment_def, $status ) {
		$assignment_id = wp_insert_post(
			array(
				'post_title'   => isset( $assignment_def['title'] ) ? $assignment_def['title'] : 'Assignment',
				'post_content' => isset( $assignment_def['content'] ) ? $assignment_def['content'] : '',
				'post_type'    => \membercore\assignments\models\Assignment::$cpt,
				'post_status'  => $status,
			)
		);

		if ( is_wp_error( $assignment_id ) || ! $assignment_id ) {
			return;
		}

		$assignment                  = new \membercore\assignments\models\Assignment( $assignment_id );
		$assignment->section_id      = $section_id;
		$assignment->lesson_order    = $order;
		$assignment->type            = isset( $assignment_def['type'] ) ? $assignment_def['type'] : 'upload';
		$assignment->points_possible = isset( $assignment_def['points_possible'] ) ? (int) $assignment_def['points_possible'] : 1;
		$assignment->store();
	}
}
