<?php

/*
|--------------------------------------------------------------------------
| Katalog tipe soal Assessment
|--------------------------------------------------------------------------
|
| Satu-satunya sumber nama tipe soal, mekanisme, stimulus, dan instruksi bawaan.
| Isi diambil dari catatan riset vault "Riset Tipe Soal IELTS TOEFL" (sumber resmi IELTS.org,
| dibaca 2026-11-17). Nilai yang tidak disebut riset ditulis null.
|
| default_instructions: teks generik buatan sendiri (bukan kutipan resmi), keputusan user Run 3.
| Instructor dapat mengubahnya per bundle.
|
| Exam "custom" memakai semua tipe (lihat App\Services\Assessment\Catalog).
| TOEFL iBT/ITP diisi di Run 14, TOEIC di Run 15.
|
*/

$ieltsListening = 'https://ielts.org/take-a-test/test-types/ielts-academic-test/ielts-academic-format-listening';
$ieltsReadingAc = 'https://ielts.org/take-a-test/test-types/ielts-academic-test/ielts-academic-format-reading';
$ieltsWritingAc = 'https://ielts.org/take-a-test/test-types/ielts-academic-test/ielts-academic-format-writing';
$ieltsWritingGt = 'https://ielts.org/take-a-test/test-types/ielts-general-training-test/ielts-general-training-format-writing';

// Batas kata disebut per soal (mis. "NO MORE THAN TWO WORDS AND/OR A NUMBER"), tidak ada nilai bawaan.
$fillSettings = [
    'max_words' => null, // tidak disebut sumber resmi
    'answer_format' => null, // tidak disebut sumber resmi
];

return [

    // ---------------------------------------------------------------
    // IELTS Listening (Academic dan General Training sama)
    // ---------------------------------------------------------------

    'ielts.listening.multiple_choice' => [
        'exam' => 'ielts', 'sections' => ['listening'], 'name' => 'Multiple Choice',
        'mechanism' => 'choice', 'stimulus' => 'audio',
        'description' => 'Peserta mendengar rekaman lalu memilih satu jawaban dari tiga pilihan.',
        'default_instructions' => 'Choose the correct letter, A, B or C.', // bukan kutipan resmi
        'default_settings' => [],
        'source_url' => $ieltsListening,
    ],

    'ielts.listening.multiple_choice_multi' => [
        'exam' => 'ielts', 'sections' => ['listening'], 'name' => 'Multiple Choice (more than one answer)',
        'mechanism' => 'multi_pick', 'stimulus' => 'audio',
        'description' => 'Peserta memilih lebih dari satu jawaban dari daftar yang lebih panjang; jumlahnya disebut di soal.',
        'default_instructions' => 'Choose the correct letters from the list below.', // bukan kutipan resmi
        'default_settings' => [
            'choose' => null, // tidak disebut sumber resmi (jumlah disebut per soal)
        ],
        'source_url' => $ieltsListening,
    ],

    'ielts.listening.matching' => [
        'exam' => 'ielts', 'sections' => ['listening'], 'name' => 'Matching',
        'mechanism' => 'match', 'stimulus' => 'audio',
        'description' => 'Peserta mencocokkan butir bernomor dengan daftar opsi berhuruf berdasarkan rekaman.',
        'default_instructions' => 'Choose the correct letter from the list for each question.', // bukan kutipan resmi
        'default_settings' => [
            'options_reusable' => null, // tidak disebut sumber resmi
        ],
        'source_url' => $ieltsListening,
    ],

    'ielts.listening.plan_map_diagram_labelling' => [
        'exam' => 'ielts', 'sections' => ['listening'], 'name' => 'Plan, Map, Diagram Labelling',
        'mechanism' => 'match', 'stimulus' => 'audio_image', 'builder' => 'diagram_pins',
        'description' => 'Peserta melabeli denah, peta, atau diagram dengan memilih jawaban dari daftar.',
        'default_instructions' => 'Label the plan below. Choose the correct letter for each question.', // bukan kutipan resmi
        'default_settings' => [
            'options_reusable' => null, // tidak disebut sumber resmi
        ],
        'source_url' => $ieltsListening,
    ],

    'ielts.listening.form_completion' => [
        'exam' => 'ielts', 'sections' => ['listening'], 'name' => 'Form Completion',
        'mechanism' => 'fill', 'stimulus' => 'audio', 'builder' => 'inline_gaps',
        'description' => 'Peserta melengkapi celah pada formulir dengan kata dari rekaman.',
        'default_instructions' => 'Complete the form below. Write your answers in the gaps.', // bukan kutipan resmi
        'default_settings' => $fillSettings,
        'source_url' => $ieltsListening,
    ],

    'ielts.listening.note_completion' => [
        'exam' => 'ielts', 'sections' => ['listening'], 'name' => 'Note Completion',
        'mechanism' => 'fill', 'stimulus' => 'audio', 'builder' => 'inline_gaps',
        'description' => 'Peserta melengkapi celah pada catatan dengan kata dari rekaman.',
        'default_instructions' => 'Complete the notes below. Write your answers in the gaps.', // bukan kutipan resmi
        'default_settings' => $fillSettings,
        'source_url' => $ieltsListening,
    ],

    'ielts.listening.table_completion' => [
        'exam' => 'ielts', 'sections' => ['listening'], 'name' => 'Table Completion',
        'mechanism' => 'fill', 'stimulus' => 'audio', 'builder' => 'table',
        'description' => 'Peserta melengkapi celah pada tabel dengan kata dari rekaman.',
        'default_instructions' => 'Complete the table below. Write your answers in the gaps.', // bukan kutipan resmi
        'default_settings' => $fillSettings,
        'source_url' => $ieltsListening,
    ],

    'ielts.listening.flow_chart_completion' => [
        'exam' => 'ielts', 'sections' => ['listening'], 'name' => 'Flow-chart Completion',
        'mechanism' => 'fill', 'stimulus' => 'audio', 'builder' => 'flowchart',
        'description' => 'Peserta melengkapi celah pada diagram alur dengan kata dari rekaman.',
        'default_instructions' => 'Complete the flow-chart below. Write your answers in the gaps.', // bukan kutipan resmi
        'default_settings' => $fillSettings,
        'source_url' => $ieltsListening,
    ],

    'ielts.listening.sentence_completion' => [
        'exam' => 'ielts', 'sections' => ['listening'], 'name' => 'Sentence Completion',
        'mechanism' => 'fill', 'stimulus' => 'audio',
        'description' => 'Peserta menulis kata yang melengkapi kalimat berdasarkan rekaman.',
        'default_instructions' => 'Complete the sentences below. Write your answers in the gaps.', // bukan kutipan resmi
        'default_settings' => $fillSettings,
        'source_url' => $ieltsListening,
    ],

    'ielts.listening.short_answer' => [
        'exam' => 'ielts', 'sections' => ['listening'], 'name' => 'Short-answer Questions',
        'mechanism' => 'fill', 'stimulus' => 'audio',
        'description' => 'Peserta mengetik jawaban singkat; sebagian soal meminta dua atau tiga jawaban.',
        'default_instructions' => 'Answer the questions below. Write your answers in the spaces.', // bukan kutipan resmi
        'default_settings' => $fillSettings,
        'source_url' => $ieltsListening,
    ],

    // ---------------------------------------------------------------
    // IELTS Reading (Academic; General Training tanpa YNNG dan matching sentence endings)
    // ---------------------------------------------------------------

    'ielts.reading.multiple_choice' => [
        'exam' => 'ielts', 'sections' => ['reading'], 'name' => 'Multiple Choice',
        'mechanism' => 'choice', 'stimulus' => 'passage',
        'description' => 'Peserta memilih satu jawaban dari empat pilihan berdasarkan teks bacaan.',
        'default_instructions' => 'Choose the correct letter, A, B, C or D.', // bukan kutipan resmi
        'default_settings' => [],
        'source_url' => $ieltsReadingAc,
        'variants' => ['academic', 'general'],
    ],

    'ielts.reading.multiple_choice_multi' => [
        'exam' => 'ielts', 'sections' => ['reading'], 'name' => 'Multiple Choice (more than one answer)',
        'mechanism' => 'multi_pick', 'stimulus' => 'passage',
        'description' => 'Peserta memilih lebih dari satu jawaban dari daftar yang lebih panjang; jumlahnya disebut di soal.',
        'default_instructions' => 'Choose the correct letters from the list below.', // bukan kutipan resmi
        'default_settings' => [
            'choose' => null, // tidak disebut sumber resmi (jumlah disebut per soal)
        ],
        'source_url' => $ieltsReadingAc,
        'variants' => ['academic', 'general'],
    ],

    'ielts.reading.true_false_not_given' => [
        'exam' => 'ielts', 'sections' => ['reading'], 'name' => 'True / False / Not Given',
        'mechanism' => 'choice', 'stimulus' => 'passage',
        'description' => 'Peserta menilai pernyataan: TRUE sesuai teks, FALSE bertentangan dengan teks, NOT GIVEN tidak disebut.',
        'default_instructions' => 'Do the following statements agree with the information in the passage? Write TRUE, FALSE or NOT GIVEN.', // bukan kutipan resmi
        'default_settings' => ['preset' => 'tfng'],
        'source_url' => $ieltsReadingAc,
        'variants' => ['academic', 'general'],
    ],

    'ielts.reading.yes_no_not_given' => [
        'exam' => 'ielts', 'sections' => ['reading'], 'name' => 'Yes / No / Not Given',
        'mechanism' => 'choice', 'stimulus' => 'passage',
        'description' => 'Peserta menilai apakah pernyataan sesuai pandangan penulis: YES, NO, atau NOT GIVEN.',
        'default_instructions' => 'Do the following statements agree with the views of the writer? Write YES, NO or NOT GIVEN.', // bukan kutipan resmi
        'default_settings' => ['preset' => 'ynng'],
        'source_url' => $ieltsReadingAc,
        'variants' => ['academic'],
    ],

    'ielts.reading.matching_information' => [
        'exam' => 'ielts', 'sections' => ['reading'], 'name' => 'Matching Information',
        'mechanism' => 'match', 'stimulus' => 'passage',
        'description' => 'Peserta mencari paragraf yang memuat informasi tertentu; sebagian opsi tidak terpakai.',
        'default_instructions' => 'Which paragraph contains the following information? Choose the correct letter.', // bukan kutipan resmi
        // Opsi boleh dipakai ulang hanya bila instruksi menyebut.
        'default_settings' => ['options_reusable' => false],
        'source_url' => $ieltsReadingAc,
        'variants' => ['academic', 'general'],
    ],

    'ielts.reading.matching_headings' => [
        'exam' => 'ielts', 'sections' => ['reading'], 'name' => 'Matching Headings',
        'mechanism' => 'match', 'stimulus' => 'passage',
        'description' => 'Peserta memilih judul yang tepat untuk tiap paragraf; jumlah judul selalu lebih banyak dari paragraf.',
        'default_instructions' => 'Choose the correct heading for each paragraph from the list of headings below.', // bukan kutipan resmi
        // Heading tidak pernah dipakai dua kali.
        'default_settings' => ['options_reusable' => false],
        'source_url' => $ieltsReadingAc,
        'variants' => ['academic', 'general'],
    ],

    'ielts.reading.matching_features' => [
        'exam' => 'ielts', 'sections' => ['reading'], 'name' => 'Matching Features',
        'mechanism' => 'match', 'stimulus' => 'passage',
        'description' => 'Peserta mencocokkan pernyataan dengan daftar ciri (mis. nama orang); opsi boleh tidak terpakai.',
        'default_instructions' => 'Match each statement with the correct option from the list. Choose the correct letter.', // bukan kutipan resmi
        // Opsi boleh dipakai ulang hanya bila instruksi menyebut.
        'default_settings' => ['options_reusable' => false],
        'source_url' => $ieltsReadingAc,
        'variants' => ['academic', 'general'],
    ],

    'ielts.reading.matching_sentence_endings' => [
        'exam' => 'ielts', 'sections' => ['reading'], 'name' => 'Matching Sentence Endings',
        'mechanism' => 'match', 'stimulus' => 'passage',
        'description' => 'Peserta memilih akhir kalimat yang tepat; pilihan akhir kalimat lebih banyak dari awal kalimat.',
        'default_instructions' => 'Complete each sentence with the correct ending from the list below.', // bukan kutipan resmi
        'default_settings' => ['options_reusable' => false],
        'source_url' => $ieltsReadingAc,
        'variants' => ['academic'],
    ],

    'ielts.reading.sentence_completion' => [
        'exam' => 'ielts', 'sections' => ['reading'], 'name' => 'Sentence Completion',
        'mechanism' => 'fill', 'stimulus' => 'passage',
        'description' => 'Peserta melengkapi kalimat dengan kata dari teks bacaan.',
        'default_instructions' => 'Complete the sentences below. Write your answers in the gaps.', // bukan kutipan resmi
        'default_settings' => $fillSettings,
        'source_url' => $ieltsReadingAc,
        'variants' => ['academic', 'general'],
    ],

    'ielts.reading.summary_completion' => [
        'exam' => 'ielts', 'sections' => ['reading'], 'name' => 'Summary Completion',
        'mechanism' => 'fill', 'stimulus' => 'passage', 'builder' => 'inline_gaps',
        'description' => 'Peserta melengkapi ringkasan dengan kata dari teks bacaan.',
        'default_instructions' => 'Complete the summary below. Write your answers in the gaps.', // bukan kutipan resmi
        'default_settings' => $fillSettings,
        'source_url' => $ieltsReadingAc,
        'variants' => ['academic', 'general'],
    ],

    'ielts.reading.note_completion' => [
        'exam' => 'ielts', 'sections' => ['reading'], 'name' => 'Note Completion',
        'mechanism' => 'fill', 'stimulus' => 'passage', 'builder' => 'inline_gaps',
        'description' => 'Peserta melengkapi catatan dengan kata dari teks bacaan.',
        'default_instructions' => 'Complete the notes below. Write your answers in the gaps.', // bukan kutipan resmi
        'default_settings' => $fillSettings,
        'source_url' => $ieltsReadingAc,
        'variants' => ['academic', 'general'],
    ],

    'ielts.reading.table_completion' => [
        'exam' => 'ielts', 'sections' => ['reading'], 'name' => 'Table Completion',
        'mechanism' => 'fill', 'stimulus' => 'passage', 'builder' => 'table',
        'description' => 'Peserta melengkapi tabel dengan kata dari teks bacaan.',
        'default_instructions' => 'Complete the table below. Write your answers in the gaps.', // bukan kutipan resmi
        'default_settings' => $fillSettings,
        'source_url' => $ieltsReadingAc,
        'variants' => ['academic', 'general'],
    ],

    'ielts.reading.flow_chart_completion' => [
        'exam' => 'ielts', 'sections' => ['reading'], 'name' => 'Flow-chart Completion',
        'mechanism' => 'fill', 'stimulus' => 'passage', 'builder' => 'flowchart',
        'description' => 'Peserta melengkapi diagram alur dengan kata dari teks bacaan.',
        'default_instructions' => 'Complete the flow-chart below. Write your answers in the gaps.', // bukan kutipan resmi
        'default_settings' => $fillSettings,
        'source_url' => $ieltsReadingAc,
        'variants' => ['academic', 'general'],
    ],

    'ielts.reading.diagram_label_completion' => [
        'exam' => 'ielts', 'sections' => ['reading'], 'name' => 'Diagram Label Completion',
        'mechanism' => 'fill', 'stimulus' => 'passage_image', 'builder' => 'diagram_pins',
        'description' => 'Peserta melengkapi label diagram dengan kata dari teks bacaan.',
        'default_instructions' => 'Label the diagram below. Write your answers in the gaps.', // bukan kutipan resmi
        'default_settings' => $fillSettings,
        'source_url' => $ieltsReadingAc,
        'variants' => ['academic', 'general'],
    ],

    'ielts.reading.short_answer' => [
        'exam' => 'ielts', 'sections' => ['reading'], 'name' => 'Short-answer Questions',
        'mechanism' => 'fill', 'stimulus' => 'passage',
        'description' => 'Peserta menjawab pertanyaan singkat dengan kata dari teks; urutan jawaban mengikuti teks.',
        'default_instructions' => 'Answer the questions below. Write your answers in the spaces.', // bukan kutipan resmi
        'default_settings' => $fillSettings,
        'source_url' => $ieltsReadingAc,
        'variants' => ['academic', 'general'],
    ],

    // ---------------------------------------------------------------
    // IELTS Writing (dinilai rubrik di Run 10)
    // ---------------------------------------------------------------

    'ielts.writing.task1_academic' => [
        'exam' => 'ielts', 'sections' => ['writing'], 'name' => 'Writing Task 1 (Academic)',
        'mechanism' => 'writing', 'stimulus' => 'image',
        'description' => 'Peserta mendeskripsikan grafik, tabel, diagram, atau proses dalam minimal 150 kata.',
        'default_instructions' => 'Summarise the information by selecting and reporting the main features, and make comparisons where relevant. Write at least 150 words.', // bukan kutipan resmi
        'default_settings' => ['task_kind' => 'task1_academic', 'min_words' => 150, 'suggested_minutes' => 20],
        'source_url' => $ieltsWritingAc,
        'variants' => ['academic'],
    ],

    'ielts.writing.task1_general' => [
        'exam' => 'ielts', 'sections' => ['writing'], 'name' => 'Writing Task 1 (General Training)',
        'mechanism' => 'writing', 'stimulus' => 'none',
        'description' => 'Peserta menulis surat personal, semi-formal, atau formal berdasarkan tiga butir instruksi, minimal 150 kata.',
        'default_instructions' => 'Write a letter that covers all three points below. Write at least 150 words.', // bukan kutipan resmi
        'default_settings' => ['task_kind' => 'task1_general', 'min_words' => 150, 'suggested_minutes' => 20],
        'source_url' => $ieltsWritingGt,
        'variants' => ['general'],
    ],

    'ielts.writing.task2' => [
        'exam' => 'ielts', 'sections' => ['writing'], 'name' => 'Writing Task 2',
        'mechanism' => 'writing', 'stimulus' => 'none',
        'description' => 'Peserta menulis esai opini, argumen, atau masalah dalam minimal 250 kata; bobotnya dua kali Task 1.',
        'default_instructions' => 'Give reasons for your answer and include any relevant examples from your own knowledge or experience. Write at least 250 words.', // bukan kutipan resmi
        'default_settings' => ['task_kind' => 'task2', 'min_words' => 250, 'suggested_minutes' => 40],
        'source_url' => $ieltsWritingAc,
        'variants' => ['academic', 'general'],
    ],

];
