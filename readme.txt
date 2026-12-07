=== CartVai LMS ===
Contributors: cartvai
Tags: lms, courses, e-learning, quiz, certificates
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 2.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sell and teach online courses with CartVai Ecommerce: lessons, quizzes, progress tracking, drip content, certificates, Q&A and reviews.

== Description ==

CartVai LMS turns a CartVai Ecommerce store into a learning platform. Link a course to a CartVai product and students are enrolled automatically when their order reaches an access status.

**Courses & curriculum**

* Drag-and-drop curriculum builder with topics, lessons and quizzes.
* Free preview lessons, sequential learning and drip content (unlock a lesson N days after enrollment).
* Course level, duration, learning outcomes, requirements, included materials and an intro video.
* Downloadable lesson resources.

**Video player**

* Clean player for YouTube, Vimeo and self-hosted videos with custom controls, speed menu, keyboard shortcuts and resume.
* YouTube is embedded in privacy-enhanced mode (youtube-nocookie.com) with YouTube's title bar, share buttons and suggestions hidden as far as YouTube's terms allow.
* Lessons can auto-complete after a configurable share of the video has been watched.

**Quizzes**

* Single choice, multiple choice and true/false questions.
* Time limits enforced on the server, attempt limits, passing grade, question and answer shuffling.
* Choose when correct answers are revealed so students cannot retry with the answers.
* Instructors can review attempts, override grades and leave feedback.

**Students**

* Progress tracking for every lesson and quiz.
* Certificates of completion with three templates, logo, signature and a public verification page.
* Course Q&A inside lessons, ratings and reviews with optional moderation.
* Course announcements, optionally emailed in small batches.
* "My courses", quiz attempts, certificates and Q&A tabs in the CartVai account page.

**Admin**

* LMS dashboard with KPIs, an enrollment chart, top courses and recent activity.
* Students, Enrollments, Quiz Attempts, Q&A, Reviews, Announcements and Certificates screens in the CartVai admin design.
* "LMS Instructor" role: instructors only see and manage their own courses.
* Export / import of all LMS data between sites (for example local → live), with every link between courses, lessons, quizzes and students kept.
* Importer for Tutor LMS data (courses, quizzes, attempts, enrollments, ratings, Q&A, progress).
* Personal data exporter and eraser for GDPR requests.

= Shortcodes =

* `[cartvai_lms_courses limit="12" columns="3" category="slug"]` — course grid.
* `[cartvai_lms_my_courses]` — the logged-in student's courses.
* `[cartvai_lms_login]` — login / register form.
* `[cartvai_lms_instructor id="12"]` — instructor profile.
* `[cartvai_lms_certificate_verify]` — certificate verification form.
* `[cartvai_lms_video url="…"]` — stand-alone video player.

The old tags `[cartvai_courses]`, `[cartvai_my_courses]` and `[cartvai_video]` still work in post content.

= Template overrides =

Copy any file from `wp-content/plugins/cartvai-lms/templates/` to `wp-content/themes/your-theme/cartvai-lms/` and edit it there. Available templates: `archive-courses.php`, `single-course.php`, `single-lesson.php`, `single-quiz.php`, `certificate.php` and the files in `partials/`.

= Source code =

`assets/css/admin.css` is built with Tailwind CSS from the files in `assets/css/src/`. To rebuild it, run `npm install` and then `npm run build:css` in the plugin folder. All other CSS and JavaScript files are shipped unminified.

== External services ==

This plugin embeds videos from third-party services only when a course author adds a video from that service to a lesson or course. No data is sent until a student opens a page that contains such a video, and YouTube videos load only after the student presses play.

**YouTube (Google)** — used to play YouTube videos. When a student plays a YouTube video, the player is loaded from `www.youtube-nocookie.com` and the YouTube IFrame API from `www.youtube.com`, and video thumbnails are loaded from `i.ytimg.com`. YouTube receives the student's IP address, browser information and the video being watched.
Terms of service: https://www.youtube.com/t/terms — Privacy policy: https://policies.google.com/privacy

**Vimeo** — used to play Vimeo videos. The player is loaded from `player.vimeo.com` with "Do Not Track" enabled. Vimeo receives the student's IP address, browser information and the video being watched.
Terms of service: https://vimeo.com/terms — Privacy policy: https://vimeo.com/privacy

Self-hosted videos from the WordPress media library do not contact any external service.

== Installation ==

1. Install and activate **CartVai Ecommerce**.
2. Upload `cartvai-lms` to `/wp-content/plugins/` and activate it.
3. Go to **LMS → Settings** and choose which order statuses grant course access.
4. Create a course under **LMS → Courses**, build its curriculum and, for paid courses, link a CartVai product.

== Frequently Asked Questions ==

= Can the YouTube logo be removed completely? =

No. YouTube's terms of service do not allow hiding its branding entirely. CartVai LMS hides the title bar, share buttons and end-screen suggestions and shows your own poster and controls, but a small YouTube watermark can appear briefly. For a fully unbranded player, upload videos to your media library or use a private video host.

= I used CartVai LMS 1.x. Is my data kept? =

Yes. Version 2 renames the internal post types and meta keys to the `cvlms_` prefix and migrates existing data automatically on update. Back up your database before updating.

= I'm moving from Tutor LMS. =

Go to **LMS → Settings → Tools** and run the Tutor LMS import after making a backup.

= How do I move my courses from a local site to the live site? =

On the local site go to **LMS → Settings → Tools → Export LMS data**, choose the courses and download the .zip file. On the live site, with CartVai Ecommerce and CartVai LMS active, use **Import LMS data** on the same screen. Students are matched by email address. If the file is larger than the live server's upload limit, copy it into `wp-content/uploads/cvlms-import/` by FTP and pick it from the list. Importing a newer export from the same local site later updates the courses instead of duplicating them.

= Is data deleted when I delete the plugin? =

Only if **Delete all data on uninstall** is enabled in LMS → Settings → General.

== Changelog ==

= 2.0.2 =
* Security: every database query uses wpdb::prepare() with placeholders, including one %d placeholder per ID in IN() lists and %i for table names.
* Security: list screens (enrollments, students, attempts, certificates, Q&A, reviews, announcements) no longer build WHERE clauses from joined strings.
* Security: archive imports reject files with an executable extension anywhere in the name (e.g. shell.php.jpg), hidden files and unsafe paths; imported media must match an allowed file type by content.

= 2.0.1 =
* Fix: header/footer block styles load in <head> on course, lesson and quiz pages (no flash of unstyled layout with block themes).
* Fix: course tabs no longer show a scrollbar; tabs scroll smoothly on small screens.
* Fix: reviews are responsive on mobile; long names wrap and avatars keep their size.
* Privacy: reviews never show an email address as the reviewer name.
* Security: imports use the WordPress uploader and extract only approved files from the archive.
* Translations are no longer bundled; they are delivered by translate.wordpress.org.
* New: "Show review dates" setting (LMS → Settings → General) to hide review dates on course pages.

= 2.0.0 =
* Complete rewrite following WordPress.org coding and security guidelines.
* New admin interface matching CartVai Ecommerce.
* New: LMS dashboard, Students, Enrollments, Quiz Attempts, Q&A, Reviews, Announcements and Certificates screens.
* New: drag-and-drop curriculum builder and quiz question editor.
* New: progress tracking, drip content, sequential learning, certificates, announcements.
* New: custom video player with privacy-enhanced YouTube embeds.
* New: server-side quiz timer, attempt limits and answer-reveal rules.
* New: personal data exporter and eraser.
* New: export and import LMS data between sites.
* Changed: English source strings with a Bengali (bn_BD) translation included.
* Changed: post types, meta keys and templates renamed to `cvlms_*`; existing data is migrated automatically.
* Changed: shortcodes renamed to `cartvai_lms_*`; the old tags keep working.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 2.0.0 =
Major update. Back up your database first. Data from 1.x is migrated automatically. Custom theme templates must be moved to `your-theme/cartvai-lms/` and updated to the new template names.
