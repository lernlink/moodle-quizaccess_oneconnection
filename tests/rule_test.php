<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace quizaccess_oneconnection;

use mod_quiz\quiz_settings;
use quizaccess_oneconnection;
use quizaccess_oneconnection\event\attempt_blocked;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/quiz/accessrule/oneconnection/rule.php');

/**
 * Unit tests for the quizaccess_oneconnection access rule.
 *
 * @package     quizaccess_oneconnection
 * @category    test
 * @copyright   2026 lern.link GmbH <team@lernlink.de>, Vadym Nersesov
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(quizaccess_oneconnection::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(observers::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\backup_quizaccess_oneconnection_subplugin::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_quizaccess_oneconnection_subplugin::class)]
final class rule_test extends \advanced_testcase {
    /** @var \stdClass The course the quizzes are in. */
    protected \stdClass $course;

    /** @var \stdClass The student who attempts the quizzes. */
    protected \stdClass $student;

    /**
     * Create a course with an enrolled student and make the request look like it comes from a browser.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);

        $this->course = $this->getDataGenerator()->create_course();
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');

        $_SERVER['HTTP_USER_AGENT'] = 'Browser A';
        $_SERVER['REMOTE_ADDR'] = '192.0.2.10';
    }

    /**
     * Create a quiz with one question.
     *
     * @param bool $enabled Whether the access rule is enabled for the quiz.
     * @return \stdClass The quiz record as returned by the generator.
     */
    protected function create_quiz(bool $enabled): \stdClass {
        $this->setAdminUser();

        $quiz = $this->getDataGenerator()->create_module('quiz', [
            'course' => $this->course->id,
            'oneconnectionenabled' => $enabled ? 1 : 0,
        ]);

        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $questiongenerator->create_question_category();
        $question = $questiongenerator->create_question('truefalse', null, ['category' => $category->id]);
        quiz_add_quiz_question($question->id, $quiz);
        quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();

        return $quiz;
    }

    /**
     * Start an attempt for the student and return the rule as the student would get it.
     *
     * The student is the current user afterwards.
     *
     * @param \stdClass $quiz The quiz record.
     * @return array The rule instance and the ID of the attempt.
     */
    protected function start_attempt(\stdClass $quiz): array {
        // The attempt must be started by the student, as it would be a preview for the admin user.
        $this->setUser($this->student);
        $quizgenerator = $this->getDataGenerator()->get_plugin_generator('mod_quiz');
        $attempt = $quizgenerator->create_attempt($quiz->id, $this->student->id);

        $rule = quizaccess_oneconnection::make(quiz_settings::create($quiz->id, $this->student->id), time(), false);

        return [$rule, (int) $attempt->id];
    }

    /**
     * The rule is only created for quizzes which have it enabled.
     */
    public function test_make(): void {
        $enabledquiz = $this->create_quiz(true);
        $disabledquiz = $this->create_quiz(false);

        $this->assertInstanceOf(
            quizaccess_oneconnection::class,
            quizaccess_oneconnection::make(quiz_settings::create($enabledquiz->id), time(), false)
        );
        $this->assertNull(quizaccess_oneconnection::make(quiz_settings::create($disabledquiz->id), time(), false));
    }

    /**
     * The per-quiz setting is stored when a quiz is saved and removed, with all related data, when it is deleted.
     */
    public function test_save_and_delete_settings(): void {
        global $DB;

        $quiz = $this->create_quiz(true);
        $this->assertEquals(1, $DB->get_field('quizaccess_oneconnection', 'enabled', ['quizid' => $quiz->id]));

        [$rule, $attemptid] = $this->start_attempt($quiz);
        $this->assertFalse($rule->is_preflight_check_required($attemptid));
        $DB->insert_record('quizaccess_oneconnection_log', (object) [
            'quizid' => $quiz->id,
            'attemptid' => $attemptid,
            'unlockedby' => get_admin()->id,
            'timeunlocked' => time(),
        ]);
        $this->assertTrue($DB->record_exists('quizaccess_oneconnection_sess', ['quizid' => $quiz->id]));

        // Disabling the rule removes the session bindings, but keeps the audit log.
        $quiz->oneconnectionenabled = 0;
        quizaccess_oneconnection::save_settings($quiz);
        $this->assertEquals(0, $DB->get_field('quizaccess_oneconnection', 'enabled', ['quizid' => $quiz->id]));
        $this->assertFalse($DB->record_exists('quizaccess_oneconnection_sess', ['quizid' => $quiz->id]));
        $this->assertTrue($DB->record_exists('quizaccess_oneconnection_log', ['quizid' => $quiz->id]));

        quizaccess_oneconnection::delete_settings($quiz);
        $this->assertFalse($DB->record_exists('quizaccess_oneconnection', ['quizid' => $quiz->id]));
        $this->assertFalse($DB->record_exists('quizaccess_oneconnection_log', ['quizid' => $quiz->id]));
    }

    /**
     * An attempt is bound to the session it is first opened in and blocked for any other session.
     */
    public function test_attempt_is_bound_to_first_session(): void {
        global $DB;

        $quiz = $this->create_quiz(true);
        [$rule, $attemptid] = $this->start_attempt($quiz);

        // No attempt yet: nothing to check.
        $this->assertFalse($rule->is_preflight_check_required(null));
        $this->assertFalse($DB->record_exists('quizaccess_oneconnection_sess', ['attemptid' => $attemptid]));

        // The first access binds the attempt to the current session.
        $this->assertFalse($rule->is_preflight_check_required($attemptid));
        $session = $DB->get_record('quizaccess_oneconnection_sess', ['attemptid' => $attemptid], '*', MUST_EXIST);
        $this->assertEquals($quiz->id, $session->quizid);
        $this->assertStringNotContainsString('Browser A', $session->sessionhash);
        $this->assertStringNotContainsString('192.0.2.10', $session->sessionhash);

        // The same session can go on.
        $sink = $this->redirectEvents();
        $this->assertFalse($rule->is_preflight_check_required($attemptid));
        $this->assertCount(0, $sink->get_events());

        // Another browser is blocked, and the blocked access is logged.
        $_SERVER['HTTP_USER_AGENT'] = 'Browser B';
        $this->assertTrue($rule->is_preflight_check_required($attemptid));
        $events = $sink->get_events();
        $sink->close();
        $this->assertCount(1, $events);
        $event = reset($events);
        $this->assertInstanceOf(attempt_blocked::class, $event);
        $this->assertEquals($attemptid, $event->objectid);
        $this->assertEquals($this->student->id, $event->relateduserid);
        $this->assertEquals($quiz->id, $event->other['quizid']);

        // The binding itself is untouched, so the original browser still works.
        $this->assertEquals(
            $session->sessionhash,
            $DB->get_field('quizaccess_oneconnection_sess', 'sessionhash', ['attemptid' => $attemptid])
        );
        $_SERVER['HTTP_USER_AGENT'] = 'Browser A';
        $this->assertFalse($rule->is_preflight_check_required($attemptid));
    }

    /**
     * Another IP address or another Moodle session blocks the attempt as well.
     */
    public function test_attempt_is_blocked_for_other_ip_address_and_other_login(): void {
        $quiz = $this->create_quiz(true);
        [$rule, $attemptid] = $this->start_attempt($quiz);
        $this->assertFalse($rule->is_preflight_check_required($attemptid));

        $_SERVER['REMOTE_ADDR'] = '192.0.2.11';
        $this->assertTrue($rule->is_preflight_check_required($attemptid));

        $_SERVER['REMOTE_ADDR'] = '192.0.2.10';
        $this->assertFalse($rule->is_preflight_check_required($attemptid));

        // Logging in again gives the student a new session key.
        $this->setUser($this->student);
        $this->assertTrue($rule->is_preflight_check_required($attemptid));
    }

    /**
     * IP addresses in the configured networks are left out of the check.
     */
    public function test_ip_address_in_whitelisted_network_is_not_checked(): void {
        set_config('whitelist', '192.0.2.0/24', 'quizaccess_oneconnection');

        $quiz = $this->create_quiz(true);
        [$rule, $attemptid] = $this->start_attempt($quiz);
        $this->assertFalse($rule->is_preflight_check_required($attemptid));

        $_SERVER['REMOTE_ADDR'] = '192.0.2.11';
        $this->assertFalse($rule->is_preflight_check_required($attemptid));

        // The other parts of the fingerprint are still checked.
        $_SERVER['HTTP_USER_AGENT'] = 'Browser B';
        $this->assertTrue($rule->is_preflight_check_required($attemptid));
    }

    /**
     * Once the binding is removed, the next session to open the attempt becomes the allowed one.
     */
    public function test_attempt_can_be_continued_elsewhere_after_unlock(): void {
        global $DB;

        $quiz = $this->create_quiz(true);
        [$rule, $attemptid] = $this->start_attempt($quiz);
        $this->assertFalse($rule->is_preflight_check_required($attemptid));

        $_SERVER['HTTP_USER_AGENT'] = 'Browser B';
        $this->assertTrue($rule->is_preflight_check_required($attemptid));

        // This is what allowing a change in connection does.
        $DB->delete_records('quizaccess_oneconnection_sess', ['attemptid' => $attemptid]);

        $this->assertFalse($rule->is_preflight_check_required($attemptid));
        $this->assertFalse($rule->is_preflight_check_required($attemptid));

        // The attempt now belongs to the new browser, the old one is blocked.
        $_SERVER['HTTP_USER_AGENT'] = 'Browser A';
        $this->assertTrue($rule->is_preflight_check_required($attemptid));
    }

    /**
     * The per-quiz setting survives backup and restore, here in the form of duplicating the quiz.
     */
    public function test_setting_is_kept_on_backup_and_restore(): void {
        global $DB;

        foreach ([true, false] as $enabled) {
            $quiz = $this->create_quiz($enabled);
            $cm = get_coursemodule_from_instance('quiz', $quiz->id, $this->course->id, false, MUST_EXIST);

            // The function duplicate_module() is deprecated since Moodle 5.2, its replacement does not exist before.
            if (method_exists(\core_courseformat\local\cmactions::class, 'duplicate')) {
                $newcm = \core_courseformat\formatactions::cm($this->course)->duplicate($cm->id);
            } else {
                $newcm = duplicate_module($this->course, $cm);
            }

            $this->assertNotEquals($quiz->id, $newcm->instance);
            $this->assertEquals(
                $enabled ? 1 : 0,
                $DB->get_field('quizaccess_oneconnection', 'enabled', ['quizid' => $newcm->instance])
            );
            $this->assertEquals(
                $enabled,
                quizaccess_oneconnection::make(quiz_settings::create($newcm->instance), time(), false) !== null
            );
        }
    }

    /**
     * The binding is removed as soon as the attempt is submitted.
     */
    public function test_binding_is_removed_when_attempt_is_submitted(): void {
        global $DB;

        $quiz = $this->create_quiz(true);
        [$rule, $attemptid] = $this->start_attempt($quiz);
        $this->assertFalse($rule->is_preflight_check_required($attemptid));
        $this->assertTrue($DB->record_exists('quizaccess_oneconnection_sess', ['attemptid' => $attemptid]));

        $quizgenerator = $this->getDataGenerator()->get_plugin_generator('mod_quiz');
        $quizgenerator->submit_responses($attemptid, [1 => 'True'], false, true);

        $this->assertFalse($DB->record_exists('quizaccess_oneconnection_sess', ['attemptid' => $attemptid]));
    }
}
