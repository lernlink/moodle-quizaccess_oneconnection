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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;

/**
 * Steps definitions for the quiz access rule 'oneconnection'.
 *
 * @package     quizaccess_oneconnection
 * @category    test
 * @copyright   2026 lern.link GmbH <team@lernlink.de>, Vadym Nersesov
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_quizaccess_oneconnection extends behat_base {
    /**
     * Checks that the current session is not allowed to continue the attempt at the given quiz.
     *
     * The access rule blocks an attempt by throwing an exception, and Behat fails every step which
     * ends on a page showing an exception. So this step opens the quiz itself, checks the message
     * and leaves the page again before it returns.
     *
     * @Then my attempt at quiz :quizname should be blocked by the one connection rule
     * @param string $quizname The name of the quiz.
     * @throws ExpectationException If the quiz page does not show the message of the access rule.
     */
    public function my_attempt_at_quiz_should_be_blocked(string $quizname): void {
        global $DB;

        $quiz = $DB->get_record('quiz', ['name' => $quizname], 'id, course', MUST_EXIST);
        $cm = get_coursemodule_from_instance('quiz', $quiz->id, $quiz->course, false, MUST_EXIST);

        $this->getSession()->visit($this->locate_path('/mod/quiz/view.php?id=' . $cm->id));
        $this->wait_for_pending_js();
        $pagetext = $this->getSession()->getPage()->getText();

        // Leave the page before any check can fail, the result is evaluated afterwards.
        $this->getSession()->visit($this->locate_path('/user/preferences.php'));
        $this->wait_for_pending_js();

        $message = get_string('anothersession', 'quizaccess_oneconnection');
        if (!str_contains($pagetext, $message)) {
            throw new ExpectationException(
                'The attempt at quiz "' . $quizname . '" is not blocked for the current session.',
                $this->getSession()
            );
        }
        if (str_contains($pagetext, get_string('continueattemptquiz', 'quiz'))) {
            throw new ExpectationException(
                'The blocked quiz page still offers to continue the attempt at quiz "' . $quizname . '".',
                $this->getSession()
            );
        }
    }
}
