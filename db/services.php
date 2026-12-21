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

/**
 * Webservice functions.
 *
 * @package    local_quizbuilder
 * @copyright  2026 Holger Sebastião
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_quizbuilder_get_rules' => [
        'classname'    => 'local_quizbuilder\external\get_rules',
        'description'  => 'Call this first: returns the rules for writing questions (Markdown) and their version. ' .
            'Read the rules, confirm them to the user and pass the version to import_questions.',
        'type'         => 'read',
    ],
    'local_quizbuilder_import_questions' => [
        'classname'    => 'local_quizbuilder\external\import_questions',
        'description'  => 'Imports questions from Moodle XML into the default question bank of a course. ' .
            'Requires the rulesversion from local_quizbuilder_get_rules. ' .
            'Multiple choice, matching, ordering and drag-and-drop questions must include correctfeedback, ' .
            'partiallycorrectfeedback and incorrectfeedback written for each question; otherwise nothing is imported.',
        'type'         => 'write',
        'capabilities' => 'moodle/question:add',
    ],
    'local_quizbuilder_create_quiz' => [
        'classname'    => 'local_quizbuilder\external\create_quiz',
        'description'  => 'Creates a quiz in a course section.',
        'type'         => 'write',
        'capabilities' => 'mod/quiz:addinstance',
    ],
    'local_quizbuilder_add_quiz_questions' => [
        'classname'    => 'local_quizbuilder\external\add_quiz_questions',
        'description'  => 'Adds questions (by id or a whole category) to a quiz.',
        'type'         => 'write',
        'capabilities' => 'mod/quiz:manage',
    ],
    'local_quizbuilder_replace_quiz_questions' => [
        'classname'    => 'local_quizbuilder\external\replace_quiz_questions',
        'description'  => 'Replaces all questions of a quiz (for example after the quiz file was revised), with fixed ' .
            'and/or random questions. Settings stay; refused once the quiz has attempts. Old questions no other quiz ' .
            'uses are deleted.',
        'type'         => 'write',
        'capabilities' => 'mod/quiz:manage',
    ],
    'local_quizbuilder_export_quiz_questions' => [
        'classname'    => 'local_quizbuilder\external\export_quiz_questions',
        'description'  => 'Returns the questions of a quiz as Moodle XML (all question types, in quiz order) ' .
            'and its main settings, for example to edit the quiz in a file and replace the questions later.',
        'type'         => 'read',
        'capabilities' => 'mod/quiz:manage',
    ],
    'local_quizbuilder_add_random_questions' => [
        'classname'    => 'local_quizbuilder\external\add_random_questions',
        'description'  => 'Adds random questions from a category to a quiz. Each attempt draws its own questions, ' .
            'so students next to each other get different quizzes.',
        'type'         => 'write',
        'capabilities' => 'mod/quiz:manage',
    ],
    'local_quizbuilder_set_visibility' => [
        'classname'    => 'local_quizbuilder\external\set_visibility',
        'description'  => 'Shows or hides an activity, for example to release a quiz to the students.',
        'type'         => 'write',
        'capabilities' => 'moodle/course:activityvisibility',
    ],
    'local_quizbuilder_create_choice' => [
        'classname'    => 'local_quizbuilder\external\create_choice',
        'description'  => 'Creates a choice (poll) in a course section.',
        'type'         => 'write',
        'capabilities' => 'mod/choice:addinstance',
    ],
];

$services = [
    'Quiz Builder Service' => [
        'functions'       => array_keys($functions),
        'shortname'       => 'local_quizbuilder',
        'restrictedusers' => 1,
        'enabled'         => 1,
    ],
];
