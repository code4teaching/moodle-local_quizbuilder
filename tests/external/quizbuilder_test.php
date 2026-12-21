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

/**
 * Tests for the Quiz Builder web service functions.
 *
 * @package    local_quizbuilder
 * @category   test
 * @copyright  2026 Holger Sebastião
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(get_rules::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(import_questions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(create_quiz::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(add_quiz_questions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(add_random_questions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(create_choice::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(replace_quiz_questions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(export_quiz_questions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(set_visibility::class)]
final class quizbuilder_test extends \advanced_testcase {
    /**
     * Imports the fixture questions into a new course.
     *
     * @param \stdClass $course
     * @return array cleaned return value of import_questions
     */
    private function import_fixture(\stdClass $course): array {
        $xml = file_get_contents(__DIR__ . '/../fixtures/questions.xml');
        $result = import_questions::execute($course->id, get_rules::version(), $xml);
        return external_api::clean_returnvalue(import_questions::execute_returns(), $result);
    }

    /**
     * Questions from Moodle XML land in a new category of the course question bank.
     */
    public function test_import_questions(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();

        $result = $this->import_fixture($course);

        $this->assertSame(3, $result['count']);
        $this->assertCount(3, $result['questionids']);
        $category = $DB->get_record('question_categories', ['id' => $result['categoryid']], '*', MUST_EXIST);
        $this->assertSame('Quiz Builder test', $category->name);
        $this->assertSame('ordering', $DB->get_field('question', 'qtype', ['id' => $result['questionids'][2]]));
    }

    /**
     * A quiz is created hidden with the requested settings.
     */
    public function test_create_quiz(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['numsections' => 3]);

        $result = create_quiz::execute($course->id, 2, 'Quiz 2', '<p>Intro</p>', 0, 1, 'deferredfeedback', 1, 600, 16);
        $result = external_api::clean_returnvalue(create_quiz::execute_returns(), $result);

        $quiz = $DB->get_record('quiz', ['id' => $result['quizid']], '*', MUST_EXIST);
        $this->assertSame('Quiz 2', $quiz->name);
        $this->assertEquals(1, $quiz->attempts);
        $this->assertEquals(600, $quiz->timelimit);
        $this->assertEquals(16, $quiz->grade);
        $this->assertSame('deferredfeedback', $quiz->preferredbehaviour);

        $cm = get_coursemodule_from_id('quiz', $result['cmid'], 0, true, MUST_EXIST);
        $this->assertEquals(0, $cm->visible);
        $this->assertEquals(2, $cm->sectionnum);
    }

    /**
     * An unknown question behaviour is rejected.
     */
    public function test_create_quiz_invalid_behaviour(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();

        $this->expectException(\invalid_parameter_exception::class);
        create_quiz::execute($course->id, 1, 'Quiz', '', 0, 1, 'adaptive');
    }

    /**
     * All questions of a category are added to a quiz, in shuffled order.
     */
    public function test_add_quiz_questions_by_category(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $import = $this->import_fixture($course);
        $quiz = external_api::clean_returnvalue(
            create_quiz::execute_returns(),
            create_quiz::execute($course->id, 1, 'Quiz', '', 0)
        );

        $result = add_quiz_questions::execute($quiz['cmid'], [], $import['categoryid']);
        $result = external_api::clean_returnvalue(add_quiz_questions::execute_returns(), $result);

        $this->assertSame(3, $result['count']);
        $this->assertEquals(4, $result['sumgrades']);
        $this->assertSame(3, $DB->count_records('quiz_slots', ['quizid' => $quiz['quizid']]));
        $this->assertEquals(1, $DB->get_field('quiz_sections', 'shufflequestions', ['quizid' => $quiz['quizid']]));
    }

    /**
     * Questions given by id get the requested mark.
     */
    public function test_add_quiz_questions_by_id_with_mark(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $import = $this->import_fixture($course);
        $quiz = external_api::clean_returnvalue(
            create_quiz::execute_returns(),
            create_quiz::execute($course->id, 1, 'Quiz', '', 0)
        );

        $result = add_quiz_questions::execute($quiz['cmid'], $import['questionids'], 0, 1, 0);
        $result = external_api::clean_returnvalue(add_quiz_questions::execute_returns(), $result);

        $this->assertSame(3, $result['count']);
        $this->assertEquals(3, $result['sumgrades']);
    }

    /**
     * Random questions are added as random slots that draw from the category.
     */
    public function test_add_random_questions(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $import = $this->import_fixture($course);
        $quiz = external_api::clean_returnvalue(
            create_quiz::execute_returns(),
            create_quiz::execute($course->id, 1, 'Quiz', '', 0)
        );

        $result = add_random_questions::execute($quiz['cmid'], $import['categoryid'], 2);
        $result = external_api::clean_returnvalue(add_random_questions::execute_returns(), $result);

        $this->assertSame(2, $result['count']);
        $this->assertSame(3, $result['available']);
        $this->assertEquals(2, $result['sumgrades']);
        $this->assertSame(2, $DB->count_records('quiz_slots', ['quizid' => $quiz['quizid']]));
        $this->assertSame(2, $DB->count_records('question_set_references', [
            'component' => 'mod_quiz',
            'questionarea' => 'slot',
        ]));
    }

    /**
     * More random questions than the category holds are refused.
     */
    public function test_add_random_questions_too_many(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $import = $this->import_fixture($course);
        $quiz = external_api::clean_returnvalue(
            create_quiz::execute_returns(),
            create_quiz::execute($course->id, 1, 'Quiz', '', 0)
        );

        $this->expectException(\moodle_exception::class);
        add_random_questions::execute($quiz['cmid'], $import['categoryid'], 4);
    }

    /**
     * Without questions the function refuses to run.
     */
    public function test_add_quiz_questions_none(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $quiz = external_api::clean_returnvalue(
            create_quiz::execute_returns(),
            create_quiz::execute($course->id, 1, 'Quiz', '', 0)
        );

        $this->expectException(\moodle_exception::class);
        add_quiz_questions::execute($quiz['cmid']);
    }

    /**
     * A choice is created with one option per entry and names shown to everyone.
     */
    public function test_create_choice(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();

        $result = create_choice::execute($course->id, 0, 'Where are you?', '', ['Lesson 1', 'Lesson 2', 'Lesson 3']);
        $result = external_api::clean_returnvalue(create_choice::execute_returns(), $result);

        $choice = $DB->get_record('choice', ['id' => $result['choiceid']], '*', MUST_EXIST);
        $this->assertEquals(CHOICE_PUBLISH_NAMES, $choice->publish);
        $this->assertEquals(1, $choice->allowupdate);
        $this->assertSame(3, $DB->count_records('choice_options', ['choiceid' => $choice->id]));
    }

    /**
     * Students cannot create quizzes.
     */
    public function test_create_quiz_requires_capability(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);

        $this->expectException(\required_capability_exception::class);
        create_quiz::execute($course->id, 1, 'Quiz', '', 0);
    }

    /**
     * Students cannot import questions.
     */
    public function test_import_questions_requires_capability(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);

        $this->expectException(\required_capability_exception::class);
        import_questions::execute($course->id, get_rules::version(), '<?xml version="1.0"?><quiz></quiz>');
    }

    /**
     * Questions without written combined feedback are refused before anything is imported.
     */
    public function test_import_questions_missing_feedback(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $before = $DB->count_records('question');

        $xml = '<?xml version="1.0" encoding="UTF-8"?><quiz>
            <question type="ordering"><name><text>Steps</text></name>
            <questiontext format="html"><text>Order</text></questiontext>
            <correctfeedback format="html"><text>Right order.</text></correctfeedback>
            <incorrectfeedback format="html"><text>Start with planning.</text></incorrectfeedback>
            <answer fraction="1" format="html"><text>Plan</text></answer>
            <answer fraction="2" format="html"><text>Code</text></answer></question>
            <question type="truefalse"><name><text>No combined feedback needed</text></name>
            <questiontext format="html"><text>True?</text></questiontext>
            <answer fraction="100"><text>true</text></answer><answer fraction="0"><text>false</text></answer></question>
            <question type="matching"><name><text>Pairs</text></name>
            <questiontext format="html"><text>Match</text></questiontext>
            <correctfeedback format="html"><text><![CDATA[<p>&nbsp;</p>]]></text></correctfeedback>
            <partiallycorrectfeedback format="html"><text>Check the types.</text></partiallycorrectfeedback>
            <incorrectfeedback format="html"><text>int holds whole numbers.</text></incorrectfeedback></question>
            </quiz>';

        try {
            import_questions::execute($course->id, get_rules::version(), $xml);
            $this->fail('Expected missingfeedback');
        } catch (\moodle_exception $e) {
            $this->assertSame('missingfeedback', $e->errorcode);
            $this->assertStringContainsString('"Steps" (ordering): partiallycorrectfeedback', $e->getMessage());
            $this->assertStringContainsString('"Pairs" (matching): correctfeedback', $e->getMessage());
            $this->assertStringNotContainsString('No combined feedback needed', $e->getMessage());
        }
        $this->assertSame($before, $DB->count_records('question'));
    }

    /**
     * get_rules returns rules.md and a version that import_questions accepts.
     */
    public function test_get_rules(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $result = external_api::clean_returnvalue(get_rules::execute_returns(), get_rules::execute());

        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}$/', $result['version']);
        $this->assertStringContainsString('correctfeedback', $result['rules']);
        $this->assertSame(get_rules::version(), $result['version']);
    }

    /**
     * Without the current rules version nothing is imported.
     */
    public function test_import_questions_rules_not_read(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $before = $DB->count_records('question');
        $xml = file_get_contents(__DIR__ . '/../fixtures/questions.xml');

        try {
            import_questions::execute($course->id, 'outdated', $xml);
            $this->fail('Expected rulesnotread');
        } catch (\moodle_exception $e) {
            $this->assertSame('rulesnotread', $e->errorcode);
        }
        $this->assertSame($before, $DB->count_records('question'));
    }

    /**
     * Replacing the questions keeps the quiz and deletes the old questions no other quiz uses.
     */
    public function test_replace_quiz_questions(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $first = $this->import_fixture($course);
        $quiz = external_api::clean_returnvalue(
            create_quiz::execute_returns(),
            create_quiz::execute($course->id, 1, 'Quiz', '', 0)
        );
        add_quiz_questions::execute($quiz['cmid'], $first['questionids'], 0, 0, 0);

        $check = external_api::clean_returnvalue(
            replace_quiz_questions::execute_returns(),
            replace_quiz_questions::execute($quiz['cmid'], [], 1, 1)
        );
        $this->assertSame(3, $check['removed']);
        $this->assertSame(3, $DB->count_records('quiz_slots', ['quizid' => $quiz['quizid']]));

        $second = $this->import_fixture($course);
        $result = external_api::clean_returnvalue(
            replace_quiz_questions::execute_returns(),
            replace_quiz_questions::execute($quiz['cmid'], array_slice($second['questionids'], 0, 2))
        );
        $this->assertSame(2, $result['count']);
        $this->assertSame(3, $result['removed']);
        $this->assertSame(3, $result['deleted']);
        $this->assertSame(2, $DB->count_records('quiz_slots', ['quizid' => $quiz['quizid']]));
        foreach ($first['questionids'] as $id) {
            $this->assertFalse($DB->record_exists('question', ['id' => $id]));
        }
        $this->assertTrue($DB->record_exists('question', ['id' => $second['questionids'][0]]));
    }

    /**
     * A quiz with random questions can be replaced: new fixed and random questions, the old random questions
     * (their category is no longer used) are deleted.
     */
    public function test_replace_quiz_questions_random(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $first = $this->import_fixture($course);
        $quiz = external_api::clean_returnvalue(
            create_quiz::execute_returns(),
            create_quiz::execute($course->id, 1, 'Quiz', '', 0)
        );
        add_random_questions::execute($quiz['cmid'], $first['categoryid'], 2);
        $this->assertSame([(int)$first['categoryid']], replace_quiz_questions::random_categories($quiz['quizid']));

        $second = $this->import_fixture($course);
        $result = external_api::clean_returnvalue(
            replace_quiz_questions::execute_returns(),
            replace_quiz_questions::execute(
                $quiz['cmid'],
                [$second['questionids'][0]],
                1,
                0,
                [['categoryid' => $second['categoryid'], 'number' => 1]]
            )
        );
        $this->assertSame(2, $result['count']);
        $this->assertSame(2, $result['removed']);
        $this->assertSame(2, $DB->count_records('quiz_slots', ['quizid' => $quiz['quizid']]));
        $this->assertSame([(int)$second['categoryid']], replace_quiz_questions::random_categories($quiz['quizid']));
        if ((int)$first['categoryid'] !== (int)$second['categoryid']) {
            foreach ($first['questionids'] as $id) {
                $this->assertFalse($DB->record_exists('question', ['id' => $id]));
            }
        }
        $this->assertTrue($DB->record_exists('question', ['id' => $second['questionids'][0]]));
    }

    /**
     * More random questions than the category holds: refused before anything is removed.
     */
    public function test_replace_quiz_questions_random_too_many(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $import = $this->import_fixture($course);
        $quiz = create_quiz::execute($course->id, 1, 'Quiz', '', 0);
        add_quiz_questions::execute($quiz['cmid'], $import['questionids'], 0, 0, 0);
        try {
            replace_quiz_questions::execute($quiz['cmid'], [], 1, 0, [['categoryid' => $import['categoryid'], 'number' => 9]]);
            $this->fail('accepted');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidrandomnumber', $e->errorcode);
        }
        $this->assertSame(3, $DB->count_records('quiz_slots', ['quizid' => $quiz['quizid']]));
    }

    /**
     * Without new questions nothing changes.
     */
    public function test_replace_quiz_questions_none(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $quiz = create_quiz::execute($course->id, 1, 'Quiz', '', 0);

        $this->expectException(\moodle_exception::class);
        replace_quiz_questions::execute($quiz['cmid'], []);
    }

    /**
     * The questions of a quiz come back as Moodle XML in quiz order, together with the settings.
     */
    public function test_export_quiz_questions(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $imported = $this->import_fixture($course);
        $quiz = external_api::clean_returnvalue(
            create_quiz::execute_returns(),
            create_quiz::execute($course->id, 1, 'Quiz', '', 0)
        );
        add_quiz_questions::execute($quiz['cmid'], array_reverse($imported['questionids']), 0, 0, 0);

        $result = external_api::clean_returnvalue(
            export_quiz_questions::execute_returns(),
            export_quiz_questions::execute($quiz['cmid'])
        );
        $this->assertSame(3, $result['count']);
        $this->assertSame(0, $result['randomcount']);
        $this->assertSame('Quiz', $result['name']);
        $xml = new \SimpleXMLElement($result['xml']);
        $types = [];
        foreach ($xml->question as $question) {
            $types[] = (string)$question['type'];
        }
        $this->assertCount(3, $types);
        $this->assertSame('ordering', $types[0]); // Quiz order: the last imported question comes first.
    }

    /**
     * Without mod/quiz:manage nothing is exported.
     */
    public function test_export_quiz_questions_requires_capability(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $quiz = create_quiz::execute($course->id, 1, 'Quiz', '', 0);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);

        // The quiz is hidden, so a student is stopped before the capability check; either way nothing is exported.
        $this->expectException(\moodle_exception::class);
        export_quiz_questions::execute($quiz['cmid']);
    }

    /**
     * A hidden quiz can be shown and hidden again.
     */
    public function test_set_visibility(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $quiz = external_api::clean_returnvalue(
            create_quiz::execute_returns(),
            create_quiz::execute($course->id, 1, 'Quiz', '', 0)
        );
        $this->assertSame(0, (int)get_fast_modinfo($course->id)->get_cm($quiz['cmid'])->visible);

        $result = set_visibility::execute($quiz['cmid'], 1);
        $result = external_api::clean_returnvalue(set_visibility::execute_returns(), $result);
        $this->assertSame(1, $result['visible']);
        $this->assertSame(1, $result['sectionvisible']);
        $this->assertSame(1, (int)get_fast_modinfo($course->id)->get_cm($quiz['cmid'])->visible);

        $result = external_api::clean_returnvalue(set_visibility::execute_returns(), set_visibility::execute($quiz['cmid'], 0));
        $this->assertSame(0, $result['visible']);
    }

    /**
     * Students cannot show activities.
     */
    public function test_set_visibility_requires_capability(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $quiz = create_quiz::execute($course->id, 1, 'Quiz', '', 0);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);

        $this->expectException(\moodle_exception::class);
        set_visibility::execute($quiz['cmid'], 1);
    }
}
