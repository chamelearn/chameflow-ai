# ChameFlow AI

<img src="assets/icon-256x256.png" alt="ChameFlow AI icon" width="128">

ChameFlow AI is a free WordPress plugin for teachers. It takes the text of a lesson, or a file you upload, and writes the parts of an interactive lesson from it: a summary, an explanation, key concepts, examples and a set of questions. The teacher reviews and edits what was generated, publishes the lesson, and students open it from the page or the video it belongs to.

The generation calls the Google Gemini API with an API key the site owner adds in the plugin settings. No key is bundled, and there is no account or subscription with us.

This repository is the source of the free build published on WordPress.org: <https://wordpress.org/plugins/chameflow-ai/>

## Quick answers

- **What does it cost?** The plugin is free and needs no licence key. You supply your own Google Gemini API key, so generation is billed to your Google account. There is no account or subscription with us.
- **Will it work with my LMS?** Tutor LMS (including Tutor 4.x), MasterStudy, Masteriyo and Academy LMS are integrated, so lesson access follows the course. Adapters for Sensei, LifterLMS and LearnPress ship in the plugin but are not verified, so treat those three as unsupported until they are.
- **Do I have to rewrite everything it writes?** No, but you should read it. Every generated section and every question can be edited in place before you publish, and nothing reaches students until you publish the lesson.
- **Can I use it without an LMS?** Yes. A Share panel gives you a shortcode or a link for a lesson; a learner who is not logged in can take it and their result stays on that device; and the teacher dashboard lists each learner with their exercises, average and XP. What it does not give you is a class list or enrolment: sharing is one lesson at a time.
- **Where does my content go?** Lesson content and results stay in your site's database. Lesson text or an uploaded file is sent to Google Gemini only when someone on the site asks for an AI action. Uploaded files expire after three days, and the plugin has no analytics or telemetry.

## What it does

- Create a lesson from typed text or an uploaded file (PDF, DOC/DOCX, XLS/XLSX, PPT/PPTX, TXT, CSV, images, audio and video files).
- Generate with Gemini: summary, explanation, key concepts, examples and questions.
- Edit, reorder, show, hide or delete any generated section before publishing.
- Attach a lesson to a video (YouTube, Vimeo or a local file) so students start it from the video.
- Multiple choice (four options) and true/false exercises, ten questions by default and no more than ten per exercise in this build.
- Students answer in the lesson player and get feedback on each answer. Progress, exercise results and XP are stored and shown to the student and to the teacher.
- With Tutor LMS, MasterStudy, Masteriyo or Academy LMS active, lesson access follows the course: a student who cannot open the course does not see its lessons.
- On a site with no LMS, the Share panel gives a lesson its own link and shortcode, and learners without an account can still be tracked on the teacher dashboard.
- Interface strings are translatable, and the interface supports right-to-left languages.

## Requirements

- WordPress 5.8 or newer (tested up to 7.2)
- PHP 7.4 or newer
- A Google Gemini API key from Google AI Studio: <https://aistudio.google.com/apikey>
- Optional: a supported LMS plugin

## Install

From the WordPress admin: Plugins > Add New > Upload Plugin, choose the ZIP from the WordPress.org page, install and activate.

From the command line:

```
cd wp-content/plugins
git clone https://github.com/chamelearn/chameflow-ai.git
wp plugin activate chameflow-ai
```

Then open ChameFlow AI > Settings and paste your Gemini API key.

## What it does not do

- This build has two question types: multiple choice and true/false. Word order, find-the-error and matching questions, timers, per-answer explanations, shuffled order, retakes, adding questions to an exercise later, mind maps, extra themes and PDF/Word export are in the paid plugin.
- One exercise stops at ten questions here.
- Sensei, LifterLMS and LearnPress adapters ship in the code but are unverified. Do not rely on them yet.
- There is no course or enrolment layer of its own: without an LMS you share a lesson by link or shortcode, you do not assign it to a class.
- It does not provide an AI key or proxy your Gemini calls. When the key's quota runs out, generation stops until you add a working key.
- Generated content is only as good as the source text and the model. Read the output before you publish it to students.
- It does not translate lesson content for you.

## Data and privacy

Lesson content, exercise results, student progress and plugin settings are stored in the site's WordPress database. Uploaded source files are stored temporarily on the site, expire after three days, and are removed when the uploading user is deleted. Lesson text or the uploaded file is sent to Google Gemini only when a user asks for an AI action.

On a site with no LMS, the plugin keeps a learner record so results can be shown on the teacher dashboard: an optional display name and a hashed device token, nothing else.

The plugin ships no analytics, trackers or telemetry, and it registers WordPress personal-data export and erasure hooks for the data it stores.

## The paid plugin

ChameLearn Pro is a separate plugin, sold at <https://chamelearn.online/>. It adds the question types listed above, timers, explanations, retakes, mind maps, themes and PDF/Word export, and removes the ten-question cap. Licences are Teacher (one site), School (one site with up to 25 teachers) and Agency (25 sites). No Pro code is in this repository, and the free plugin runs without a licence key.

## Licence

GPL v2 or later. The full text is in [LICENSE](LICENSE).

Bundled third-party assets keep their own licences:

- Font Awesome Free, `assets/vendor/fontawesome/` (see its `LICENSE.txt`)
- Cairo variable font, `assets/fonts/` (SIL Open Font License, see `OFL-Cairo.txt`)
- Baloo Bhaijaan 2 and Nunito, `assets/clds/fonts/` (SIL Open Font License, see the `OFL-*.txt` files beside them)

## Repository layout

- `chamelearn.php` - plugin header and bootstrap
- `includes/` - lesson generation, dashboards, LMS bridge, standalone sharing, student progress, file uploads
- `templates/` - admin and profile templates
- `assets/` - CSS, JavaScript, the `clds/` design system with its fonts, icons, Font Awesome
- `languages/` - translation template
- `readme.txt` - the WordPress.org readme
