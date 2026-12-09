<?php

/*
|--------------------------------------------------------------------------
| Profil ujian Assessment
|--------------------------------------------------------------------------
|
| Struktur part (section, menit, jumlah soal) dan skala skor per profil. Angka dari catatan riset vault
| "Riset Tipe Soal IELTS TOEFL" (sumber resmi IELTS.org, dibaca 2026-11-17). Yang tidak disebut riset = null.
|
| "custom": tanpa part bawaan dan tanpa skala; hasil hanya skor mentah.
| TOEFL iBT/ITP diisi di Run 14, TOEIC dan Tes Awal di Run 15.
|
*/

$ieltsScore = ['type' => 'band', 'min' => 0, 'max' => 9, 'step' => 0.5, 'overall' => 'ielts_average'];

return [

    'ielts_academic' => [
        'label' => 'IELTS Academic', 'exam' => 'ielts', 'variant' => 'academic',
        'parts' => [
            ['section' => 'listening', 'title' => 'Listening', 'minutes' => 30, 'questions' => 40],
            ['section' => 'reading', 'title' => 'Reading', 'minutes' => 60, 'questions' => 40],
            // Dua task: Task 1 sekitar 20 menit, Task 2 sekitar 40 menit.
            ['section' => 'writing', 'title' => 'Writing', 'minutes' => 60, 'questions' => 2],
        ],
        'score' => $ieltsScore,
        'writing_rubric' => 'ielts',
    ],

    'ielts_general' => [
        'label' => 'IELTS General Training', 'exam' => 'ielts', 'variant' => 'general',
        'parts' => [
            // Versi kertas menambah 10 menit memindahkan jawaban; tidak dipakai di tes online.
            ['section' => 'listening', 'title' => 'Listening', 'minutes' => 30, 'questions' => 40],
            ['section' => 'reading', 'title' => 'Reading', 'minutes' => 60, 'questions' => 40],
            ['section' => 'writing', 'title' => 'Writing', 'minutes' => 60, 'questions' => 2],
        ],
        'score' => $ieltsScore,
        'writing_rubric' => 'ielts',
    ],

    'toefl_ibt' => [
        'label' => 'TOEFL iBT', 'exam' => 'toefl_ibt', 'variant' => null,
        'parts' => [
            // Format baru 21 Januari 2026 (tanpa Speaking; urutan soal tetap, non-adaptive).
            ['section' => 'reading', 'title' => 'Reading', 'minutes' => 30, 'questions' => 50],
            ['section' => 'listening', 'title' => 'Listening', 'minutes' => 29, 'questions' => 47],
            ['section' => 'writing', 'title' => 'Writing', 'minutes' => 23, 'questions' => 12],
        ],
        'score' => ['type' => 'band', 'min' => 1, 'max' => 6, 'step' => 0.5, 'overall' => 'ielts_average'],
        'writing_rubric' => 'toefl_ibt',
    ],

    'toefl_itp_l1' => [
        'label' => 'TOEFL ITP Level 1', 'exam' => 'toefl_itp', 'variant' => null,
        'parts' => [
            ['section' => 'listening', 'title' => 'Listening Comprehension', 'minutes' => 35, 'questions' => 50],
            ['section' => 'structure', 'title' => 'Structure and Written Expression', 'minutes' => 25, 'questions' => 40],
            ['section' => 'reading', 'title' => 'Reading Comprehension', 'minutes' => 55, 'questions' => 50],
        ],
        'score' => [
            'type' => 'score', 'min' => 31, 'max' => 68, 'step' => 1, 'overall' => null,
            'section_ranges' => [
                'listening' => ['min' => 31, 'max' => 68],
                'structure' => ['min' => 31, 'max' => 68],
                'reading' => ['min' => 31, 'max' => 67],
            ],
        ],
        'writing_rubric' => null,
    ],

    'toefl_itp_l2' => [
        'label' => 'TOEFL ITP Level 2', 'exam' => 'toefl_itp', 'variant' => null,
        'parts' => [
            ['section' => 'listening', 'title' => 'Listening Comprehension', 'minutes' => 22, 'questions' => 30],
            ['section' => 'structure', 'title' => 'Structure and Written Expression', 'minutes' => 17, 'questions' => 25],
            ['section' => 'reading', 'title' => 'Reading and Vocabulary', 'minutes' => 31, 'questions' => 40],
        ],
        'score' => ['type' => 'score', 'min' => 20, 'max' => 50, 'step' => 1, 'overall' => null],
        'writing_rubric' => null,
    ],

    'toeic_lr' => [
        'label' => 'TOEIC Listening & Reading', 'exam' => 'toeic', 'variant' => null,
        'parts' => [
            ['section' => 'listening', 'title' => 'Listening', 'minutes' => 45, 'questions' => 100],
            ['section' => 'reading', 'title' => 'Reading', 'minutes' => 75, 'questions' => 100],
        ],
        'score' => ['type' => 'score', 'min' => 5, 'max' => 495, 'step' => 5, 'overall' => 'sum'],
        'writing_rubric' => null,
    ],

    'custom' => [
        'label' => 'Custom', 'exam' => 'custom', 'variant' => null,
        'parts' => [],
        'score' => null,
        'writing_rubric' => null,
    ],

];
