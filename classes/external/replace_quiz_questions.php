<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_quizbuilder\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Replaces all questions of a quiz with new ones, for example after the teacher revised the quiz file.
 * The new quiz may hold fixed questions, random questions from categories, or both.
 * Name, settings, place and visibility of the quiz stay. Refused once someone has attempted the quiz,
 * because Moodle does not allow changing the questions then.
 *
 * @package    local_quizbuilder
 * @copyright  2026 Holger Sebastião
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class replace_quiz_questions extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module ID of the quiz'),
            'questionids' => new external_multiple_structure(
                new external_value(PARAM_INT, 'Question ID'),
                'The new questions, in order',
                VALUE_DEFAULT,
                []
            ),
            'deleteold' => new external_value(
                PARAM_INT,
                'Delete the old questions from the question bank if no other quiz uses them (0/1)',
                VALUE_DEFAULT,
                1
            ),
            'random' => new external_multiple_structure(
                new external_single_structure([
                    'categoryid' => new external_value(PARAM_INT, 'Question category to draw from'),
                    'number' => new external_value(PARAM_INT, 'Number of random questions'),
                ]),
                'Random questions to add after the fixed ones; each attempt draws its own',
                VALUE_DEFAULT,
                []
            ),
            'dryrun' => new external_value(
                PARAM_INT,
                '1 = only check that the questions could be replaced (quiz exists, no attempts, capability)',
                VALUE_DEFAULT,
                0
            ),
        ]);
    }

    /**
     * Replaces the questions.
     *
     * @param int $cmid
     * @param array $questionids
     * @param int $deleteold
     * @param int $dryrun
     * @param array $random random questions to add after the fixed ones (categoryid, number)
     * @return array
     */
    public static function execute(
        int $cmid,
        array $questionids = [],
        int $deleteold = 1,
        int $dryrun = 0,
        array $random = []
    ): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        require_once($CFG->libdir . '/questionlib.php');

        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid, 'questionids' => $questionids, 'deleteold' => $deleteold, 'dryrun' => $dryrun,
            'random' => $random,
        ]);

        $cm = get_coursemodule_from_id('quiz', $params['cmid'], 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/quiz:manage', $context);
        $quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);

        if (quiz_has_attempts($quiz->id)) {
            throw new \moodle_exception('quizhasattempts', 'local_quizbuilder');
        }
        $old = self::question_bank_entries($quiz->id);
        $oldcategories = self::random_categories($quiz->id);
        $slots = $DB->count_records('quiz_slots', ['quizid' => $quiz->id]);
        if ($params['dryrun']) {
            return ['count' => 0, 'removed' => $slots, 'deleted' => 0,
                'sumgrades' => (float)$quiz->sumgrades];
        }
        if (!$params['questionids'] && !$params['random']) {
            throw new \moodle_exception('noquestions', 'local_quizbuilder');
        }
        // Check the random parts before anything is removed.
        foreach ($params['random'] as $part) {
            $category = $DB->get_record('question_categories', ['id' => $part['categoryid']], '*', MUST_EXIST);
            require_capability('moodle/question:useall', \context::instance_by_id($category->contextid));
            $available = count(add_quiz_questions::questions_in_category($category->id));
            if ($part['number'] < 1 || $part['number'] > $available) {
                throw new \moodle_exception('invalidrandomnumber', 'local_quizbuilder', '', (object)[
                    'number' => $part['number'], 'available' => $available,
                ]);
            }
        }

        // Keep the setting "shuffle questions" of the quiz.
        $shuffle = (int)$DB->get_field('quiz_sections', 'shufflequestions', ['quizid' => $quiz->id, 'firstslot' => 1]);

        // Remove from the last slot on, with a fresh structure each time: the structure caches its slots and
        // pages, and after a removal that cache no longer matches the database.
        $count = $DB->count_records('quiz_slots', ['quizid' => $quiz->id]);
        for ($slotnumber = $count; $slotnumber >= 1; $slotnumber--) {
            \mod_quiz\quiz_settings::create($quiz->id)->get_structure()->remove_slot($slotnumber);
        }

        $count = 0;
        if ($params['questionids']) {
            $count += add_quiz_questions::execute($cm->id, $params['questionids'], 0, 0, $shuffle)['count'];
        }
        foreach ($params['random'] as $part) {
            $count += add_random_questions::execute($cm->id, $part['categoryid'], $part['number'], 0, $shuffle)['count'];
        }

        $deleted = 0;
        if ($params['deleteold']) {
            foreach ($old as $entryid) {
                if ($DB->record_exists('question_references', ['questionbankentryid' => $entryid])) {
                    continue; // Another quiz still uses it.
                }
                $versions = $DB->get_fieldset_select('question_versions', 'questionid', 'questionbankentryid = ?', [$entryid]);
                foreach ($versions as $questionid) {
                    question_require_capability_on($questionid, 'edit');
                    question_delete_question($questionid);
                }
                $deleted++;
            }
            // Questions of the categories the old random slots drew from, unless something still uses them.
            foreach ($oldcategories as $categoryid) {
                $stillused = in_array($categoryid, array_column($params['random'], 'categoryid'));
                if ($stillused || self::category_in_use($categoryid)) {
                    continue;
                }
                foreach (add_quiz_questions::questions_in_category($categoryid) as $questionid) {
                    $entryid = $DB->get_field('question_versions', 'questionbankentryid', ['questionid' => $questionid]);
                    if (!$entryid || $DB->record_exists('question_references', ['questionbankentryid' => $entryid])) {
                        continue;
                    }
                    $versions = $DB->get_fieldset_select(
                        'question_versions',
                        'questionid',
                        'questionbankentryid = ?',
                        [$entryid]
                    );
                    foreach ($versions as $versionid) {
                        question_require_capability_on($versionid, 'edit');
                        question_delete_question($versionid);
                    }
                    $deleted++;
                }
            }
        }

        return ['count' => $count, 'removed' => $slots, 'deleted' => $deleted,
            'sumgrades' => (float)$DB->get_field('quiz', 'sumgrades', ['id' => $quiz->id])];
    }

    /**
     * Categories the random slots of a quiz draw from.
     *
     * @param int $quizid
     * @return int[]
     */
    public static function random_categories(int $quizid): array {
        global $DB;
        $sql = "SELECT qsr.filtercondition
                  FROM {quiz_slots} s
                  JOIN {question_set_references} qsr ON qsr.itemid = s.id
                                                   AND qsr.component = 'mod_quiz'
                                                   AND qsr.questionarea = 'slot'
                 WHERE s.quizid = ?";
        $ids = [];
        foreach ($DB->get_fieldset_sql($sql, [$quizid]) as $json) {
            $ids = array_merge($ids, self::categories_of($json));
        }
        return array_values(array_unique($ids));
    }

    /**
     * Category ids in a filter condition of a random slot.
     *
     * @param string|null $json
     * @return int[]
     */
    protected static function categories_of(?string $json): array {
        $condition = json_decode((string)$json, true);
        $values = $condition['filter']['category']['values'] ?? [];
        if (!$values && !empty($condition['questioncategoryid'])) {
            $values = [$condition['questioncategoryid']];
        }
        return array_map('intval', (array)$values);
    }

    /**
     * Does any random slot (of any quiz) still draw from this category?
     *
     * @param int $categoryid
     * @return bool
     */
    protected static function category_in_use(int $categoryid): bool {
        global $DB;
        $records = $DB->get_recordset(
            'question_set_references',
            ['component' => 'mod_quiz', 'questionarea' => 'slot'],
            '',
            'id, filtercondition'
        );
        $used = false;
        foreach ($records as $record) {
            if (in_array($categoryid, self::categories_of($record->filtercondition), true)) {
                $used = true;
                break;
            }
        }
        $records->close();
        return $used;
    }

    /**
     * Question bank entries used by the fixed slots of a quiz.
     *
     * @param int $quizid
     * @return int[]
     */
    public static function question_bank_entries(int $quizid): array {
        global $DB;
        $sql = "SELECT DISTINCT qr.questionbankentryid
                  FROM {quiz_slots} s
                  JOIN {question_references} qr ON qr.itemid = s.id
                                               AND qr.component = 'mod_quiz'
                                               AND qr.questionarea = 'slot'
                 WHERE s.quizid = ?";
        return array_map('intval', $DB->get_fieldset_sql($sql, [$quizid]));
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'count' => new external_value(PARAM_INT, 'Number of questions now in the quiz'),
            'removed' => new external_value(PARAM_INT, 'Number of slots taken out of the quiz (fixed and random)'),
            'deleted' => new external_value(PARAM_INT, 'Number of old questions deleted from the question bank'),
            'sumgrades' => new external_value(PARAM_FLOAT, 'Total marks of the quiz'),
        ]);
    }
}
