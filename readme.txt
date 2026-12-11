=== ChameFlow AI ===
Tags: ai, lesson, quiz, tutor-lms, elearning
Requires at least: 5.8
Tested up to: 7.1
Stable tag: 1.0.30
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn educational content into interactive lessons with AI-powered summaries, explanations, concepts, questions, and quizzes.

== Description ==

ChameFlow AI helps teachers turn educational content into focused, interactive lessons and gives students a clear learning experience, inside Tutor LMS or on its own when no LMS plugin is active.

Teachers can create lessons from text or supported files, connect lessons to video content, edit generated sections, publish lessons, and track learner progress. Students can access the lessons available to them and complete the built-in interactive exercises.

The WordPress.org build works without an LMS: teachers create, publish and edit lessons, and students open a lesson from the page or video it is attached to. It includes Multiple Choice and True/False exercises, lesson progress, exercise results, video-linked lessons, lesson access that follows Tutor LMS course access, and a student lesson interface. Optional links to additional ChameFlow AI products are provided only where relevant; premium implementations are not bundled in this plugin.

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
* Licences for 1, 10 or 25 sites (Teacher, Department and School).

Details and current pricing: https://chamelearn.online/

== Screenshots ==

1. The lesson editor: the lesson text at the top, and the generated sections below it, each one ready to open, edit or regenerate.
2. A generated section opened for review: the comprehension questions written from the lesson text, with the answer to each one.
3. A student answering a Multiple Choice question in the exercise player, question 1 of 10, with progress and score visible.
4. The result screen a student sees at the end of an exercise: correct answers, wrong answers, total, percentage and XP earned.

== External Services ==

ChameFlow AI uses the Google Gemini API for requested AI generation and file processing.

Data is sent to Google only after an authenticated user initiates an AI action. Depending on the action, the request may contain lesson text or the complete uploaded source file.

Service: https://ai.google.dev/gemini-api
Terms: https://ai.google.dev/gemini-api/terms
Privacy: https://policies.google.com/privacy

ChameFlow AI does not include third-party analytics, advertising trackers, or telemetry services.

== Privacy ==

Lesson content, exercise results, student progress, and ChameFlow AI preferences are stored in the site's WordPress database.

Uploaded AI source files are temporarily stored on the WordPress site, associated with the uploading user, and expire after three days. Files are also removed when the associated WordPress user is deleted.

When an AI action is requested, the relevant lesson text or source file is sent to Google Gemini. Site administrators should review Google's terms and privacy policy and provide any additional privacy information required for their site.

The plugin provides WordPress personal-data export and erasure integrations for supported stored data.

== Installation ==

1. Upload the `chameflow-ai` folder to `/wp-content/plugins/`, or install the ZIP from **Plugins > Add New > Upload Plugin**.
2. Activate **ChameFlow AI**.
3. Open **ChameFlow AI > Settings** and add a Google Gemini API key.
4. Create a lesson from educational text or a supported file.
5. Publish the lesson and associate it with supported LMS/video content as needed.

== Frequently Asked Questions ==

= Is ChameFlow AI free? =
Yes. The WordPress.org plugin is a complete free plugin and does not require a license key or paid activation to use its included functionality. Optional links to separate ChameFlow AI products may appear in relevant teacher/admin contexts.

= What does the Pro version add? =
ChameLearn Pro adds the question types Word Order, Find Error and Matching, timers, answer explanations, shuffled order, retakes, adding questions to an existing exercise, mind maps, additional themes, PDF and Word export, and removes the ten-question cap. The free plugin is complete on its own and needs no licence key.

= How many questions can one exercise have? =
Up to ten in this free edition. ChameLearn Pro removes that cap.

= Do I need a Google Gemini API key? =
Yes, AI generation requires a Google Gemini API key. The plugin does not provide a bundled API key.

= Is data sent to Google automatically? =
No. Google Gemini is contacted when an authenticated user explicitly requests an AI operation.

= Does the plugin track users? =
No. ChameFlow AI does not include third-party analytics, advertising trackers, or telemetry.

= Can students open every ChameFlow lesson? =
No. Lessons are only shown to students who already have access to the course in Tutor LMS, because Tutor LMS itself controls that access. A student sees and opens lessons attached to content they are allowed to open.

= Does it work with video lessons? =
Yes. ChameFlow AI can associate interactive lessons with supported YouTube, Vimeo, and local video content when the relevant video URL is available.

= Which LMS plugins does it integrate with? =
Tutor LMS is supported today. Adapters for other learning plugins ship with the plugin but have not been verified yet, so they are not supported until they are tested.

= Can I use it without an LMS? =
Yes for teachers. With no LMS plugin active you can create, publish and edit lessons, and a logged-in student can open a lesson from the page or video it is attached to. There is no native course or enrolment layer yet: the plugin does not enrol students itself, so nothing delivers a lesson to a class list the way Tutor LMS does.

== Source Code ==

The plugin source is included in the distribution. Editable JavaScript source files are included under `assets/src/js/`, alongside the deployed interface files. No external build step is required to inspect the distributed source.

== Bundled Libraries ==

Font Awesome Free 6.7.2 is bundled locally under `assets/vendor/fontawesome/` with its license information. No external icon CDN is required.

== Changelog ==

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
