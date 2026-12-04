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

use Behat\Gherkin\Node\TableNode;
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

    /**
     * Downloads the list of attempts with the download form of the current page and checks the downloaded file.
     *
     * The core step 'following "Download" "button" should download a file that:' cannot be used for this.
     * Before Moodle 5.2 it joins the parameters of a form which is submitted with GET by '&amp;' instead of '&'
     * and so requests a URL which does not exist.
     *
     * @Then the :button button of the list of attempts should download a file that:
     * @param string $button The label of the button which submits the download form.
     * @param TableNode $table The checks, each row is 'Contains text' or 'Contains file in zip' and the value to look for.
     * @throws ExpectationException If the file cannot be downloaded or does not pass one of the checks.
     */
    public function the_button_of_the_list_of_attempts_should_download_a_file_that(string $button, TableNode $table): void {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $form = $this->find_button($button)->find('xpath', '/ancestor::form[1]');
        if (!$form) {
            throw new ExpectationException('The button "' . $button . '" does not submit a form.', $this->getSession());
        }

        // Request what the browser would request on submitting the form with its current values.
        $query = [];
        foreach ($form->findAll('css', 'input[type="hidden"][name], select[name]') as $field) {
            $query[] = rawurlencode($field->getAttribute('name')) . '=' . rawurlencode((string) $field->getValue());
        }
        $url = (new moodle_url($form->getAttribute('action')))->out_omit_querystring() . '?' . implode('&', $query);
        $headers = ['Cookie' => 'MoodleSession=' . $this->getSession()->getCookie('MoodleSession')];
        $content = download_file_content($url, $headers);
        if ($content === false) {
            throw new ExpectationException('Failed to download the file from ' . $url, $this->getSession());
        }

        foreach ($table->getRows() as [$check, $expected]) {
            switch ($check) {
                case 'Contains text':
                    $passed = str_contains($content, $expected);
                    break;
                case 'Contains file in zip':
                    $zipfile = make_request_directory() . '/download.zip';
                    file_put_contents($zipfile, $content);
                    $zip = new ZipArchive();
                    $passed = $zip->open($zipfile) === true && $zip->locateName($expected) !== false;
                    break;
                default:
                    throw new ExpectationException('Unknown check "' . $check . '".', $this->getSession());
            }
            if (!$passed) {
                throw new ExpectationException(
                    'The downloaded file does not pass the check "' . $check . '" for "' . $expected . '".',
                    $this->getSession()
                );
            }
        }
    }
}
