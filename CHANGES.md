# Changes

## 0.6.0 (2026-12-21)

- New `set_visibility`: shows or hides an activity, for example to release a quiz to the students. Moodle core
  offers this only as an AJAX function (`core_course_edit_module`), which cannot be added to an external service.
  Requires `moodle/course:activityvisibility`. Returns whether the section is visible, because students cannot see
  an activity in a hidden section.

## 0.5.0 (2026-12-04)

- `replace_quiz_questions` also handles random questions: new parameter `random` (category and number) adds
  random slots after the fixed questions, so quizzes with random questions can be replaced as well. The numbers are
  checked before anything is removed. With `deleteold`, the questions of categories the old random slots drew from
  are deleted too, unless another quiz still draws from that category or uses them. `removed` now counts all slots.
- Rules (`rules.md`): new section "Every question stands alone". Quizzes shuffle their questions, so every
  question must be answerable on its own; shared texts, tables or images go into every question that needs them.
  The rules version changes, so assistants have to read the rules again.

## 0.4.1 (2026-11-19)

- `replace_quiz_questions` removes the old slots without PHP warnings (fresh quiz structure for each removal).

## 0.4.0 (2026-11-19)

- New `export_quiz_questions`: returns the questions of a quiz as Moodle XML in quiz order, with all question
  types Moodle can export (images included), and the main quiz settings. Random slots are counted, not exported.
  Lets tools fetch a quiz back into a file, edit it and replace the questions with `replace_quiz_questions`.

## 0.3.0 (2026-11-19)

- New `replace_quiz_questions`: replaces all questions of a quiz, for example after the quiz file was revised.
  Name, settings, place and visibility stay. Refused once the quiz has attempts. Old questions that no other quiz
  uses are deleted from the question bank (`deleteold`, default on). `dryrun` only checks.

## 0.2.0 (2026-11-05)

- New `add_random_questions`: adds a number of random questions from a category to a quiz. Every attempt
  draws its own questions, so students sitting next to each other get different quizzes (self-tests).
  Refuses to add more random questions than the category contains.

## 0.1.3 (2026-11-04)

- `import_questions` checks the combined feedback (correct, partially correct, incorrect) of multiple choice,
  matching, ordering and drag-and-drop questions. If one is missing or empty, nothing is imported and the
  message asks the caller to write feedback that fits each question, instead of failing with a database error.
- The function and parameter descriptions tell AI assistants about this up front.
- New `get_rules`: returns `rules.md` (how to write questions and feedback) and its version.
  `import_questions` requires this version as the new parameter `rulesversion`, so the rules have to be read
  before importing; the rules ask the assistant to confirm them to the user. Callers of 0.1.2 must add it.

## 0.1.2 (2026-10-29)

- Maturity: beta.

## 0.1.1 (2026-10-29)

- Requires Moodle 5.0 (question banks are course activities since 5.0).
- PHPUnit tests for all functions, including capability checks.
- GitHub Actions with moodle-plugin-ci (Moodle 5.0 and 5.2, PostgreSQL and MariaDB).
- Follows the Moodle coding style; no PHP warning when creating quizzes and choices.

## 0.1.0 (2026-10-29)

- First version: `import_questions`, `create_quiz`, `add_quiz_questions`, `create_choice`.
- Tested on Moodle 5.2.2: all four functions (question import, quiz creation, adding questions, choice).
