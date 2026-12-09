# ADR-018: Assessment (IELTS-style tests) as a separate lessonable with its own bank, grader and server timer

- **Status**: Accepted
- **Date**: 2026-12-02
- **Deciders**: Project owner, client

---

## Context and Problem Statement
Clients want IELTS-style tests in a course: Listening with audio, Reading with long passages, many question types (gap fill,
choose N, matching headings, labelling), a timer per part and an estimated band. The existing quiz cannot carry this:

- `student_answers` stores one option and right/wrong. It cannot hold a typed answer with several accepted keys, N letters,
  a letter from a shared pool, or an essay.
- `questions.question_type` is a MySQL ENUM. A new type means `ALTER TABLE` on a production table, and every quiz query
  (bank, quiz questions, lock checks, search) would need a filter so test items do not leak into quizzes.
- The quiz timer runs in the browser, and audio would be a plain file anyone can replay or download.

## Decision
- **Separate at the data level (K-9).** New lessonable `Assessment` with its own `assessment_attempts` and
  `assessment_answers` (JSON response, decimal points). The quiz, `checkAnswer()`, `quiz_attempts` and `student_answers`
  are unchanged. Two grading paths are maintained on purpose.
- **Own tables for the content (K-17).** Items live in `assessment_bundles` (one stimulus: audio, passage, image) and
  `assessment_items`. Only `question_topics` is shared, split by the `bank` column (`quiz` / `assessment`). An assessment
  has ordered `assessment_parts`; `assessment_part_bundles` points at bank bundles (the same bundle, never a copy).
  A bundle used by an active assessment is locked; editing means duplicating it.
- **Question types are data.** `App\Services\Assessment\Catalog` lists types per exam and section with the official source;
  each type maps to one of a few mechanisms: `fill`, `choice` (with presets such as TRUE/FALSE/NOT GIVEN), `multi_pick`,
  `match` (shared letter pool), `writing` (graded later, Run 10). `letters` and `order` are reserved (Run 14).
  `Profiles` holds exam profiles (parts, minutes, score scale); `ScoreEstimator` maps raw scores with the instructor's
  conversion table and always labels the result as an estimate.
- **One `Grader`** grades every mechanism (normalised keys, number words, word limits, partial points for `multi_pick`).
  The student result and the instructor preview call the same code.
- **The server owns time.** Each part gets a deadline when it is first entered (`part_deadlines`). Answers after the
  deadline plus 30 seconds are rejected. `assessments:close-expired` (every minute) submits attempts whose time is over.
  Autosave sends small batches; the browser keeps unsaved answers in localStorage and sends a beacon when the page hides.
- **Exam mode has no break between parts (chained deadlines, Run 8b).** A part not yet entered is treated as starting at
  the previous part's deadline: deadline N+1 = deadline N + minutes of N+1. Entering late keeps that chained deadline, so an
  abandoned exam is still closed by the timer after the total time. Practice mode is not chained.
- **Audio gate.** Audio files are private (`local` disk). In exam mode `POST audio.start` writes one
  `assessment_audio_plays` row per attempt and bundle and returns a temporary signed URL valid for the audio duration
  plus 120 seconds; a second start is refused. The take page plays it once without controls. Practice mode uses normal
  controls.
- **Preview uses the student partial (Run 9b).** `student/assessments/partials/_bundle.blade.php` renders a bundle for the
  take page and for every instructor preview (bundle list modal, editor tab with unsaved form data, whole assessment from
  Kelola Soal). Preview answers are graded by `Grader` and never stored. Answer keys appear only in instructor responses.
- **Visual layout builders on `assessment_bundles.layout` (K-19, Run 9c-9e).** Four visual builders (`inline_gaps` for
  Form/Note/Summary Completion, `table` for Table Completion, `flowchart` for Flow-chart Completion, and `diagram_pins`
  for Diagram Label Completion and Plan/Map/Diagram Labelling) store their structure in the nullable JSON column
  `assessment_bundles.layout` (`null` falls back to the classic item cards). Each inline gap token (`{{0}}..{{N-1}}`) or
  image pin coordinate (`x%`, `y%`) maps 1-to-1 to ordered `assessment_items` rows, so `Grader`, `Numbering`,
  `AttemptService`, and the answer schema remain unchanged. Stimulus `passage_image` combines a reading passage with a
  diagram image so split-screen reading works alongside pins; in the editor draft preview, a newly selected local diagram
  image is injected via `URL.createObjectURL` so pin placement is visible before saving.
- **Integration with the course.** Submitting (by the student or the timer) marks the lesson complete and gives
  `points_for_assessment` once per lesson through `PointService` (the ledger of ADR-016), which also queues badge
  evaluation. No score threshold, and no wait for Writing. Tab switches are counted when `tab_detection` is on.
  Course clone copies parts, bundle order and the conversion table, never attempts.

## Limits
- **The audio gate is not DRM.** The signed URL can be replayed or downloaded while it is valid (duration + 120 s).
  "Plays once" is enforced by the take page and the single `assessment_audio_plays` row, which stops a new URL from being
  issued. A determined student with developer tools can record or replay the audio inside that window.
- Grading is automatic only for the closed mechanisms. Writing needs a human or the AI flow of Run 10-13.
- Band and score estimates depend on the conversion table each instructor enters; they are not official scores.

## Consequences
- Two answer stores and two graders to maintain (quiz and assessment).
- Bank queries must keep filtering on `question_topics.bank`; a new bank screen must not mix the two banks.
- A shared-hosting deploy needs the scheduler running every minute for `assessments:close-expired`.
- New mechanisms (Run 14) need a `Grader` branch, a partial branch in `_bundle.blade.php`, and editor support.
- Route naming convention in `routes/web.php`: student routes use singular `student.assessment.*` (and `student.assessment-attempts.*`), while instructor routes use plural `instructor.assessments.*`.
