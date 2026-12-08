# Issue tracker: Obsidian vault (markdown)

Specs and tickets for this repo live only in the owner's Obsidian vault, never in the repo
(no `.scratch/`, no GitHub Issues):

`~/Works/second-brain/1_Projects/LMS2025/Tasks/<feature-slug>/`

## Conventions

- One feature per directory. Each feature has a short uppercase prefix, e.g. `LMS-ASM` for assessment.
- The spec is `<PREFIX> Spec.md` inside the feature directory.
- Tickets are one file per ticket at `issues/<PREFIX>-<NN> <Title>.md`, numbered from `01`, never a single combined tickets file.
- Vault file names must be unique across the whole vault: always keep the prefix in the name.
- Frontmatter (vault rule): `tags: [project, lms2025, <feature-slug>]` plus `up: "[[LMS2025]]"` for the spec and
  `up: "[[<PREFIX> Spec]]"` for tickets. Link new specs from the project index `1_Projects/LMS2025.md`.
- Triage state is a `Status:` line near the top of each ticket (see `triage-labels.md` for the role strings; use `done` when finished).
- Blocking dependencies are a `Blocked by: <PREFIX>-NN, ...` line near the top of each ticket.
- Comments and conversation history append to the bottom of the file under a `## Comments` heading.
- Deviations found during implementation are appended to the spec's `## Penyimpangan` section.
- Finished feature directories move to `~/Works/second-brain/1_Projects/LMS2025/Tasks/_arsip/`.

## When a skill says "publish to the issue tracker"

Create or update the file under `~/Works/second-brain/1_Projects/LMS2025/Tasks/<feature-slug>/` (create directories if needed).

## When a skill says "fetch the relevant ticket"

Read the file at the referenced path, or find it by prefix/number with `grep -rl` under `~/Works/second-brain/1_Projects/LMS2025/Tasks/`.

## Wayfinding operations

Used by `/wayfinder`. The **map** is a file with one **child** file per ticket.

- **Map**: `Tasks/<effort>/<PREFIX> Map.md` (the Notes / Decisions-so-far / Fog body).
- **Child ticket**: `Tasks/<effort>/issues/<PREFIX>-NN <Title>.md`, numbered from `01`, with the question in the body. A `Type:` line records the ticket type (`research`/`prototype`/`grilling`/`task`); a `Status:` line records `claimed`/`resolved`.
- **Blocking**: a `Blocked by: <PREFIX>-NN, ...` line near the top. A ticket is unblocked when every ticket it lists is `resolved`.
- **Frontier**: scan `Tasks/<effort>/issues/` for files that are open, unblocked, and unclaimed; first by number wins.
- **Claim**: set `Status: claimed` and save before any work.
- **Resolve**: append the answer under an `## Answer` heading, set `Status: resolved`, then append a context pointer (gist + link) to the map's Decisions-so-far.
