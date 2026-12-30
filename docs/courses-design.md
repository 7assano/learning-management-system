# Courses Design

The agreed design for courses, their content, enrollment and progress. Quizzes, questions, grades, certificates, payments and reviews are part of the project but belong to later stages. All courses are free for now.

## Data Model

```mermaid
erDiagram
    users ||--o{ courses : "teaches"
    categories ||--o{ courses : "groups"
    courses ||--o{ sections : "contains"
    sections ||--o{ lessons : "contains"
    users ||--o{ enrollments : "has"
    courses ||--o{ enrollments : "receives"
    enrollments ||--o{ lesson_progress : "tracks"
    lessons ||--o{ lesson_progress : "completed in"
```

Every table also has `id`, `created_at` and `updated_at`. A `?` marks a column that can be `NULL`.

| Table | Columns | Unique | Other indexes |
|---|---|---|---|
| `categories` | `name`, `slug` | `name`; `slug` | |
| `courses` | `instructor_id`, `category_id`, `title`, `slug`, `description?`, `status`, `published_at?` | `slug` | `instructor_id`; `category_id`; (`status`, `published_at`) |
| `sections` | `course_id`, `title`, `position` | | (`course_id`, `position`) |
| `lessons` | `section_id`, `title`, `type`, `content?`, `video_url?`, `duration_seconds?`, `position`, `is_preview` | | (`section_id`, `position`) |
| `enrollments` | `user_id`, `course_id`, `status`, `enrolled_at`, `completed_at?` | (`user_id`, `course_id`) | `course_id` |
| `lesson_progress` | `enrollment_id`, `lesson_id`, `completed_at` | (`enrollment_id`, `lesson_id`) | `lesson_id` |

Fixed values are stored as text and defined in PHP enums:

| Enum | Values |
|---|---|
| `CourseStatus` | `draft` (default), `published`, `archived` |
| `LessonType` | `text`, `video` |
| `EnrollmentStatus` | `active` (default), `cancelled` |

### Deleting

The database enforces these rules:

| Deleting | Result |
|---|---|
| A user who teaches a course or has an enrollment | Refused |
| A category that has courses | Refused |
| A course with any enrollment, even a cancelled one | Refused. Archive it instead |
| A course without enrollments | Also deletes its sections and lessons |
| A section or lesson | Also deletes the lessons inside it and their progress. Enrollments stay |
| An enrollment with progress | Refused. Cancelling only changes `status` |

## Rules Enforced by the Application

The database does not check the rules in this section.

### Courses

- A course has one instructor, who must hold the `instructor` role when the course is assigned.
- A new course is a `draft`. The only status changes are `draft → published → archived → published`.
- Any other change returns 409 with the code `course_status_conflict`. Asking for the status the course already has returns 200 and changes nothing.
- Publishing and restoring need at least one lesson. Otherwise the response is 409 with the code `course_needs_lesson`.
- Every real status change is written to the log after it is saved: the action, who did it, the course, and the old and new status.
- `published_at` is the first time the course was published. Archiving and restoring keep it.
- The instructor writes the `slug`, in the same format as category slugs. It cannot change after the first publication, even while the course is archived. Trying to change it returns 409 with the code `course_slug_locked`. Sending the current value is fine.
- The other fields can change in any status. Changes to a published course are visible at once, without a review.
- A course can be deleted in any status when it has no enrollments. Otherwise the response is 409 with the code `course_has_enrollments`.
- `title` has up to 255 characters and `description` up to 10,000.
- An archived course leaves the public list and accepts no new or reactivated enrollments. Students with an active enrollment keep access to its content.

### Categories

- An admin writes the `slug`: lowercase English letters, digits and single hyphens, up to 255 characters. It can change later.
- `name` has up to 100 characters.
- Deleting a category that has courses returns 409 with the code `category_in_use`.

### Sections and Lessons

| `type` | `content` | `video_url` | `duration_seconds` |
|---|---|---|---|
| `text` | Required | Must be `NULL` | Must be `NULL` |
| `video` | Optional | Required | Optional |

- Editing checks these rules on the whole lesson, not only on the fields sent. Changing a video to text therefore needs `video_url` and `duration_seconds` sent as `null`.
- `content` is Markdown of up to 50,000 characters, saved exactly as written. Saving it does not make it safe: the frontend must not allow HTML in it, and must not pass it to `dangerouslySetInnerHTML` without safe processing.
- Videos are external `https` links of up to 2,048 characters, on any site. The application does not check that the video exists and does not store video files.
- `duration_seconds` is between 1 and 86,400 (24 hours). Titles have up to 255 characters.
- Lists are sorted by `position`, then `id`. `position` is not unique, because swapping two items would break a unique rule halfway through.
- The server sets `position`. New items go last, and moving or deleting an item closes the gap it leaves.
- Reordering sends every ID in the new order, such as `{"ids": [3, 1, 2]}`. If the IDs do not match the current items exactly, the response is 422 on `ids` and nothing changes.
- A lesson can move only between sections of the same course, and goes last in its new section. Any other section returns 422 on `section_id`.
- The last lesson of a published or archived course cannot be deleted, and neither can the section that holds it. The response is 409 with the code `course_needs_lesson`. A draft can lose all its lessons.
- The instructor's view of a course lists its sections and lessons, without `content` and `video_url`.

### Enrollment

- Enrolling is idempotent:

| Existing enrollment | Published course | Archived course |
|---|---|---|
| None | A new enrollment (201) | 404 |
| `active` | The same enrollment, unchanged (200) | The same enrollment, unchanged (200) |
| `cancelled` | The same enrollment, active again with its progress (200) | 404 |

- `enrolled_at` is the first time the student enrolled. Coming back keeps it.
- Cancelling keeps the enrollment and its progress, and returns 204, also when it was already cancelled. A student who never enrolled gets 404.
- A student can cancel in an archived course, but cannot come back until the course is restored. The frontend should warn about this.
- Instructors cannot enroll in their own courses. The response is 409 with the code `own_course`.
- A draft returns 404 to everyone here.
- Students can ask whether they are enrolled in a course. A published course returns 200 with the enrollment, active or cancelled, or with `"data": null` when there is none. An archived course returns the enrollment, or 404 when there is none. A draft returns 404. Seeing a cancelled enrollment does not open its lessons.
- Students list their own enrollments: the active ones, or the cancelled ones with `status=cancelled`. The latest `enrolled_at` comes first, then the highest `id`.
- The details of an enrollment show the same course fields as the public page, plus the course `status` and each lesson's `completed_at`, without `content` and `video_url`. Cancelled enrollments and those of other students return 404.

### Progress and Completion

- A lesson can be completed only through an enrollment in its own course. `lesson_progress` cannot guarantee this by itself, so the service checks it before saving.
- Students mark lessons complete themselves. The application does not check that a video was watched.
- Completing a lesson needs an active enrollment, also for preview lessons, and works in archived courses too. Without one, the response is the same as for reading a lesson that is not a preview.
- `lesson_progress.completed_at` is when the student completed that lesson. Completing it again keeps the date. Undoing it deletes the row, and undoing it again changes nothing.
- Both requests return 200 with the lesson's `completed_at`, the enrollment's `completed_at` and the new progress.
- `enrollments.completed_at` is the first time the student completed the course. It does not mean that every current lesson is complete, and it is never cleared.
- The progress percentage is calculated from the current lessons and is not stored. Every lesson counts the same. It is rounded down, so 100 always means every lesson.
- Enrolling, the list of enrollments, also cancelled ones, and their details show `progress` with `completed_lessons`, `total_lessons` and `percentage`.
- Without lessons the percentage is 0 and the course is never complete. Only a draft can have no lessons, and drafts have no enrollments, so students should not see this.
- Deleting a lesson, or a section with its lessons, checks the active enrollments again. Those whose remaining lessons are all complete get `completed_at` if it is empty. The deletion and this check share one transaction.
- Reactivating an enrollment does the same check, because deleting a lesson skips cancelled enrollments. An empty `completed_at` then gets the date of coming back.
- None of these checks replaces a `completed_at` that is already there.

### Concurrency

These operations lock the course record first, inside a transaction: editing and deleting a course, publishing, archiving, restoring, enrolling, cancelling, completing a lesson and undoing it, and every change to a section or lesson, including reordering.

When two requests conflict, the one that finishes first wins:

| First | Second |
|---|---|
| A category is deleted | Adding a course to it returns 422 on `category_id` |
| A course is added to a category | Deleting the category returns 409 `category_in_use` |
| A student enrolls | Deleting the course returns 409 `course_has_enrollments` |
| A course is deleted or archived | Enrolling returns 404 and saves nothing |
| A student enrolls | The same student enrolling again gets the same enrollment |
| A course is published | Changing its `slug` returns 409 `course_slug_locked` |
| A course is published | Deleting its only lesson returns 409 `course_needs_lesson` |
| The only lesson of a draft is deleted | Publishing returns 409 `course_needs_lesson` |
| An admin archives a course | Publishing it as its instructor returns 409 `course_status_conflict` |
| One of the last two lessons of a published course is deleted | Deleting the other returns 409 `course_needs_lesson` |
| A lesson is added | Reordering with the old list returns 422 on `ids` |
| A lesson is completed | Completing it again keeps the first date |
| One of the last two lessons is completed | Completing the other completes the course |
| A lesson is deleted | Completing it returns 404 |
| A student completes all lessons but one | Deleting that one completes the course, also in the opposite order |
| A lesson is deleted | Reactivating an enrollment checks the remaining lessons, also in the opposite order |
| A lesson is added | Completing the last of the old lessons does not complete the course |
| A student cancels | Completing a lesson returns 403 `enrollment_required` and saves nothing |
| A section is deleted | Adding a lesson to it returns 404, and moving one there returns 422 on `section_id` |

## Permissions

| Action | Visitor | Student | Instructor (own courses) | Admin |
|---|:---:|:---:|:---:|:---:|
| View published courses and preview lessons | ✓ | ✓ | ✓ | ✓ |
| Enroll in a published course, and cancel | – | ✓ | – | – |
| View all lessons | – | Active enrollment | ✓ | ✓ |
| Record progress | – | Active enrollment | – | – |
| Create, edit and publish a course and its content | – | – | ✓ | – |
| Delete a course without enrollments | – | – | ✓ | – |
| Archive a course | – | – | ✓ | ✓ |
| Restore an archived course | – | – | – | ✓ |
| Manage categories | – | – | – | ✓ |

- A user with several roles has the permissions of all of them. A student who is also an instructor can enroll in other instructors' courses.
- An instructor who loses the role stays the owner of their courses but can no longer change them.
- A student who loses the role keeps their enrollments but cannot use them until the role is back.
- Only admins restore courses, because the data does not say who archived them.
- Admins can restore a course whose instructor lost the role. The instructor stays its owner and still cannot change it.

### Reading a Lesson

Checked on every request:

| User | Draft | Published | Archived |
|---|:---:|:---:|:---:|
| Anyone, preview lesson | 404 | ✓ | 404 |
| Guest, other lessons | 404 | 401 | 404 |
| Signed in without an active enrollment, other lessons | 404 | 403 | 404 |
| Student with an active enrollment, any lesson | 404 | ✓ | ✓ |
| Instructor of the course, or an admin, any lesson | ✓ | ✓ | ✓ |

- The 403 response has the code `enrollment_required`.
- A cancelled enrollment counts as no enrollment.
- Lesson titles of a published course are public, so refusing one of its lessons does not hide that it exists. Lessons of other courses look missing.

## API

All paths start with `/api/v1`.

### Public

| Endpoint | Purpose |
|---|---|
| `GET /categories` | List categories |
| `GET /courses` | List published courses, newest first, with pages. `search` looks in titles and `category` takes a category slug |
| `GET /courses/{slug}` | Details of a published course with section and lesson titles, without lesson content. Other courses return 404 to everyone |
| `GET /lessons/{lesson}` | Lesson content. Open to everyone for preview lessons of published courses, otherwise needs access |

Public responses show only the name of the instructor. The list leaves out descriptions, because they can be long.

These endpoints have no request limit yet. Add one together with trusted proxies when preparing the deployment: until then, all visitors behind a proxy could share one address and one limit.

### Student

| Endpoint | Purpose |
|---|---|
| `GET /courses/{slug}/enrollment` | My enrollment in this course with progress, or `null` |
| `POST`, `DELETE /courses/{slug}/enrollment` | Enroll or reactivate, and cancel |
| `GET /me/enrollments` | My courses with progress, with pages. Active ones unless `status` says otherwise |
| `GET /me/enrollments/{enrollment}` | Course outline with my progress, for an active enrollment, also in an archived course |
| `PUT`, `DELETE /lessons/{lesson}/completion` | Mark a lesson complete, and undo |

### Instructor

| Endpoint | Purpose |
|---|---|
| `GET`, `POST /instructor/courses` | List my courses, and create one |
| `GET`, `PATCH`, `DELETE /instructor/courses/{course}` | View, edit and delete |
| `POST /instructor/courses/{course}/publish` | Publish |
| `POST /instructor/courses/{course}/archive` | Archive |
| `POST /instructor/courses/{course}/sections` | Add a section |
| `PUT /instructor/courses/{course}/sections/order` | Reorder sections |
| `PATCH`, `DELETE /instructor/sections/{section}` | Edit and delete a section |
| `POST /instructor/sections/{section}/lessons` | Add a lesson |
| `PUT /instructor/sections/{section}/lessons/order` | Reorder lessons |
| `PATCH`, `DELETE /instructor/lessons/{lesson}` | Edit or move, and delete a lesson |

### Admin

| Endpoint | Purpose |
|---|---|
| `GET /admin/courses` | List every course with its instructor, filtered by status or searched by title |
| `GET /admin/courses/{course}` | View any course and its outline, without lesson content |
| `POST /admin/courses/{course}/archive` | Archive |
| `POST /admin/courses/{course}/restore` | Publish an archived course again |
| `POST /admin/categories` | Add a category |
| `PATCH`, `DELETE /admin/categories/{category}` | Edit and delete a category |

### Errors

Responses use the existing error format.

The messages in `errors` are Arabic when `Accept-Language` prefers Arabic, and English otherwise. `message` is always English: the frontend shows its own text for each `code`. New fields need an Arabic name in `backend/lang/ar/validation.php`.

| Status | Meaning |
|---|---|
| 401 | Not signed in |
| 403 | Missing the required role or enrollment |
| 404 | Not found, or hidden from this user, such as another instructor's draft |
| 409 | Conflicts with the current data, such as publishing an empty course |
| 422 | Invalid input |
