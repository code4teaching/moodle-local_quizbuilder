# Quiz Builder (local_quizbuilder)

Web service functions that let external tools – for example an AI assistant connected through the
[MCP web service plugin](https://github.com/onbirdev/moodle-webservice_mcp) – build automatically graded
quizzes in a Moodle course.

## Why this plugin exists

Quiz Builder was developed for **[VisuDesk](https://visucode.de/visudesk/)**, a free Mac app for teachers, and for AI
assistants. We wanted teachers to write a quiz as a file on their computer – by hand or with the help of an AI – and
turn it into an automatically graded Moodle quiz with one step, revise it later and fetch it back with all question
types.

The functions are not tied to VisuDesk. Any web service client can use them, for example an AI assistant connected
through the MCP web service. Every call checks the same capabilities as the Moodle interface.

Moodle core cannot import questions or create quizzes through web services. This plugin adds:

| Function | What it does |
| --- | --- |
| `local_quizbuilder_get_rules` | Returns the rules for writing questions (`rules.md`) and their version. Call it first. |
| `local_quizbuilder_import_questions` | Imports questions in Moodle XML format into the question bank of a course. Categories given in the file (`$course$/top/…`) are created. |
| `local_quizbuilder_create_quiz` | Creates a quiz in a course section (attempts, question behaviour, shuffling, time limit, grade, open/close dates, review options). |
| `local_quizbuilder_add_quiz_questions` | Adds questions to a quiz, either by ID or all current questions of a category. |
| `local_quizbuilder_add_random_questions` | Adds random questions from a category to a quiz: every attempt draws its own questions. |
| `local_quizbuilder_replace_quiz_questions` | Replaces all questions of a quiz with fixed and/or random ones (not after attempts); deletes old questions no other quiz uses, also those of categories old random slots drew from. |
| `local_quizbuilder_export_quiz_questions` | Returns the questions of a quiz as Moodle XML (all types, quiz order) and its main settings. |
| `local_quizbuilder_set_visibility` | Shows or hides an activity, e.g. to release a quiz to the students. |
| `local_quizbuilder_create_choice` | Creates a choice activity, e.g. a poll where students show which lesson they are working on. |

## Requirements

- Moodle 5.0 or later (question banks are course activities since 5.0; tested on Moodle 5.2)
- Web services enabled

## Installation

1. Install the plugin as `local/quizbuilder` (Site administration → Plugins → Install plugins, or unzip into `local/quizbuilder`).
2. Site administration → Server → Web services → External services: open **Quiz Builder Service** and add the users who may use it.
3. Create a token for such a user and the **Quiz Builder Service**.

The functions can also be added to any custom external service.

## Permissions

Every function checks the capabilities of the token's user in the target course, as the Moodle user interface does:

- `import_questions`: `moodle/course:manageactivities` in the course and `moodle/question:add` in the question bank
- `create_quiz`: `moodle/course:manageactivities` and `mod/quiz:addinstance`
- `add_quiz_questions`: `mod/quiz:manage` and `moodle/question:useall` for every question
- `add_random_questions`: `mod/quiz:manage` and `moodle/question:useall` in the category's question bank
- `replace_quiz_questions`: `mod/quiz:manage`, `moodle/question:useall` for the new and `moodle/question:editall` (or own) for deleting the old questions
- `export_quiz_questions`: `mod/quiz:manage` and `moodle/question:viewall` (or own) for every question
- `set_visibility`: `moodle/course:activityvisibility` in the activity
- `create_choice`: `moodle/course:manageactivities` and `mod/choice:addinstance`

New activities are created hidden by default.

## Example (REST)

```
POST /webservice/rest/server.php
wstoken=…&moodlewsrestformat=json
wsfunction=local_quizbuilder_create_quiz
courseid=5&sectionnum=1&name=Quiz 1&attempts=1&grade=10
```

## Rules for AI assistants

`rules.md` says how questions should be written: language and tone, Moodle XML details and, above all,
feedback that fits each question. `get_rules` returns it together with a version (a short hash of the file).
`import_questions` requires this version as `rulesversion`, so an assistant has to fetch the rules before it can
import anything. The rules also ask the assistant to confirm them to the user before the first import.
When `rules.md` is edited, the version changes and the rules have to be read again.

## Notes on Moodle XML

Multiple choice, matching, ordering and drag-and-drop questions have combined feedback
(`correctfeedback`, `partiallycorrectfeedback`, `incorrectfeedback`). `import_questions` refuses a file
in which one of these is missing or empty and imports nothing. The error message names the questions and
fields and says what to write, so an AI assistant can fill them in for each question and send the file again.
(Without this check, missing fields end in a database error from Moodle.)

## License

GNU GPL v3 or later. © 2026 Holger Sebastião
