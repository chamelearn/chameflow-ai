=== ChameFlow AI ===
Tags: ai, lesson, quiz, tutor-lms, elearning
Requires at least: 5.8
Tested up to: 7.2
Stable tag: 1.2.1
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn educational content into interactive lessons with AI-powered summaries, explanations, concepts, questions, and quizzes.

== Description ==

ChameFlow AI helps teachers turn educational content into focused, interactive lessons and gives students a clear learning experience, inside Tutor LMS or on its own when no LMS plugin is active.

Teachers can create lessons from text or supported files, connect lessons to video content, edit generated sections, publish lessons, and track learner progress. Students can access the lessons available to them and complete the built-in interactive exercises.

The WordPress.org build is fully functional on its own. It includes Multiple Choice and True/False exercises, lesson progress, exercise results, video-linked lessons, lesson access that follows Tutor LMS course access, and a student lesson interface. Optional links to additional ChameFlow AI products are provided only where relevant; premium implementations are not bundled in this plugin.

= Core learning workflow =

* Create an interactive lesson from educational content.
* Generate Summary, Explanation, Concepts, Examples, and Questions with Google Gemini.
* Edit, reorder, show, hide, save, and publish lesson sections.
* Connect a lesson to supported video content.
* Let eligible students open the interactive lesson from the associated video.
* Track lesson progress and exercise results.

= Free exercises =

* Multiple Choice questions with four answer options.
* True/False questions.
* Configurable question count, up to ten questions per exercise.
* Immediate answer feedback.
* Exercise editing, saving, playback, and result tracking.

= What the free build includes on the student side =

* Students open a lesson from the video it is attached to, if their LMS access allows it.
* Every exercise gives immediate feedback on the answer.
* Lesson progress and exercise results are recorded and shown to the teacher.

= File processing =

Supported source files include PDF, DOC, DOCX, XLS, XLSX, PPT, PPTX, TXT, CSV, JPG, JPEG, PNG, WEBP, MP3, WAV, OGG, M4A, WEBM, FLAC, AAC, MP4, and MOV.

Files are temporarily stored on the WordPress site and sent to Google Gemini only when the user explicitly requests AI processing. ChameFlow AI does not require local PDF readers, OCR, FFmpeg, or server-side transcription utilities. Direct file processing is limited to 50MB by the plugin and is also subject to the configured Gemini model and account limits.

= LMS integration =

ChameFlow AI integrates with Tutor LMS, so lessons can be associated with course content and shown alongside it. Who can open a lesson follows the access Tutor LMS already grants: a student who cannot open the course in Tutor LMS does not see the lesson either. Adapters for other learning plugins ship with the plugin, but they have not been verified yet.

= RTL and multilingual support =

The interface is prepared for multilingual content and includes right-to-left support for languages such as Arabic.

= ChameLearn Pro =

This plugin is the free edition and works on its own. A separate paid plugin, ChameLearn Pro, adds the capabilities below. It is not bundled here, and none of it is required to use this plugin.

* The question types the free edition does not include: Word Order, Find Error and Matching.
* A timer for each exercise, an explanation after each answer, shuffled question order, and a retake option for students.
* Adding more questions to an exercise after it was created, and no ten-question cap: free exercises stop at ten questions, Pro does not.
* Mind maps generated from the lesson, and additional visual themes.
* PDF and Word export of lessons.
* Licences: Teacher for one site, School for one site with up to 25 teachers, and Agency for 25 sites.

Details and current pricing: https://chamelearn.online/

== Screenshots ==

1. The teacher dashboard on a plain WordPress with no LMS installed: students, active students, lessons and the average score, with the courses that already have lessons below.
2. The lesson editor: paste lesson text or drop a file, and the sections below are generated and stay editable.
3. A student reading a lesson section: the generated content in plain bullets, not raw formatting.
4. Exercise feedback: the chosen answer marked wrong, the correct answer named, and Continue to the next question.
5. The result at the end of a set: score, percentage, XP earned, and how many answers were right and wrong.
6. Plugin settings: the AI connection, the model and the lesson defaults, in the same design as the rest of the plugin.
7. The student lesson on a published post: the same sections by link, without changing the theme.
8. The teacher's view of student progress: lesson completion, exercise success rate, and every student on the roster including the ones not scored yet.

== Changelog ==

= 1.2.1 =
* The first-run welcome notice can be dismissed for good. Skip and the close cross now record the choice on the teacher, so it stops coming back on the next screen and after a reload. It also no longer covers the AI Settings header, a page that already explains the same step.

= 1.2.0 =
* Fixed the lesson editor failing to open. If a lesson held a stored section whose name the editor did not recognise, the editor threw an error and stayed on Loading. It now ignores a section it does not recognise and opens the rest of the lesson. A teacher using this build's own screens cannot create such a section; the realistic way to hit it is a lesson written by another build of the plugin, or lesson data imported into the site.
* Section rows the editor does not display, such as the facts list the generator stores for its own checks, are kept and accepted instead of being refused or dropped.
* Lessons can be given to students on a site with no LMS plugin: a Share panel with a shortcode and a link, a signed-out learner who keeps their result on that device, and a panel on the teacher dashboard listing each learner with their exercises, average and XP.
* The teacher dashboard counts students from the same list it displays, so the Total students card and the students table no longer show different numbers. The same applies to each subject card: section completion and exercise success rate now include signed-out learners, instead of reading 0% next to a table where those learners had completed exercises.
* The lesson student count and the top students list only answer the lesson's own teacher or a site administrator, and the top students query now returns rows instead of always answering with an empty list.

= 1.1.1 =
* On a site with no LMS plugin, a teacher can now name their first course inside the New Lesson window and start writing lessons straight away, instead of being told to install a course plugin first.
* A course created that way shows its own name on the teacher dashboard, instead of the title of an unrelated post that happens to share its number.
* With exactly one course in the list, New Lesson now selects it automatically; before, the course stayed unselected and Create Lesson refused with a missing-course message.
* Lesson cards show their section text without the raw markdown, and body text is left aligned.
* The View Content button uses the plugin colour instead of orange.
* The settings page no longer lists text to speech, which this build does not include.
* Recent Results updates straight after an exercise attempt instead of keeping the state from before the attempt.
* The Top Students panel lists every student on the roster, including students who have not been scored yet.
* The dashboard, lesson editor and student screens fit a 390px phone width without the page scrolling sideways.

= 1.1.0 =
* Adds MasterStudy LMS, Masteriyo LMS and Academy LMS to the LMS integrations, so lessons follow course access on all three.
* Tutor LMS 4.x enrolment is read from the tutor_enrolled post Tutor actually creates, instead of the user meta the older versions read. Students enrolled in Tutor now open their lessons.
* Course completion rate on the teacher dashboard now counts every student on the roster, including those who have not started, so the number matches the students listed under it.
* The course roster a teacher sees is merged through the LMS bridge, so students enrolled by the LMS appear beside those ChameFlow knows about.
* Course categories now come from the taxonomy the active LMS actually registers, read from live installs, instead of a single assumed taxonomy.

= 1.0.30 =
* Lesson section cards now show the section content itself, instead of a View Results button that did nothing.
* Fixed text that showed doubled apostrophes and escaped quotes in lesson and exercise content.
* A section no longer counts as completed just because it was opened: text sections are marked done when the student closes them, and exercises when the set is submitted.

= 1.0.29 =
* Teacher and student dashboards now use the same design system as the full ChameFlow AI experience.
* Fixed exercise scores not being saved, so student and teacher dashboards now show results.
* Free limits (10 questions, Multiple Choice and True/False) are now enforced on generation as well as in the interface.
* Added a teacher-side list of options available in ChameLearn Pro (plain text and links, no locked features).
* The lesson editor header now reads ChameFlow AI.
* Uploaded AI source files now expire after three days and expired files are removed by a daily cleanup.
* Added uninstall cleanup and a guard against loading alongside another ChameLearn plugin.

= 1.0.28 =
* Added a WordPress.org-ready ChameFlow AI plugin icon in PNG and SVG formats.
* Added a unique plugin URI for the free WordPress.org build.
* Refined the public readme for clearer feature, privacy, and external-service documentation.
* Kept the free build independent of premium runtime code.

= 1.0.27 =
* Improved LMS enrollment and student lesson access handling.
* Improved video-linked lesson discovery and student start-lesson behavior.
* Added Dashboard, My Plan, and Settings navigation.

= 1.0.26 =
* Restored shared lesson, student, exercise, and video workflow functions from the accepted free architecture.
* Improved student lesson loading and dashboard course discovery.

= 1.0.0 =
* Initial public release with AI lesson generation, interactive exercises, LMS integration, and RTL support.
