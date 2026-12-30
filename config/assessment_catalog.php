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
$toeflIbtOverview = 'https://www.ets.org/pdfs/toefl/toefl-ibt-test-overview.pdf';
$toeflIbtWriting = 'https://www.ets.org/content/dam/ets-org/pdfs/toefl/writing-rubrics.pdf';
$toeflItpContent = 'https://www.ets.org/toefl/itp/test-content.html';
$toeflItpListening = 'https://toefl-samples.ets-rschtech-prod.c.ets.org/toefl_www/toefl_itp/test_preparation/sample_questions/level1_section1_listening_comprehension.html';
$toeflItpStructure = 'https://toefl-samples.ets-rschtech-prod.c.ets.org/toefl_www/toefl_itp/test_preparation/sample_questions/level1_section2_structure_written_expression.html';
$toeicHandbook = 'https://www.ets.org/content/dam/ets-india/pdfs/toeic/toeic-listening-reading-test-examinee-handbook.pdf';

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
        'mechanism' => 'match', 'stimulus' => 'audio_image',
        'description' => 'Peserta mencocokkan butir bernomor dengan daftar opsi berhuruf berdasarkan rekaman (mendukung gambar opsional).',
        'default_instructions' => 'Choose the correct letter from the list for each question.', // bukan kutipan resmi
        'default_settings' => [
            'options_reusable' => null, // tidak disebut sumber resmi
        ],
        'source_url' => $ieltsListening,
    ],

    'ielts.listening.plan_map_diagram_labelling' => [
        'exam' => 'ielts', 'sections' => ['listening'], 'name' => 'Plan, Map, Diagram Labelling',
        'mechanism' => 'match', 'stimulus' => 'audio_image',
        'description' => 'Peserta melabeli denah, peta, atau diagram yang sudah berhuruf (A-H) dengan memilih huruf jawaban.',
        'default_instructions' => 'Label the plan below. Choose the correct letter for each question.', // bukan kutipan resmi
        'default_settings' => [
            'options_reusable' => null, // tidak disebut sumber resmi
            'pool_mode' => 'letters',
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

    'ielts.reading.matching' => [
        'exam' => 'ielts', 'sections' => ['reading'], 'name' => 'Matching',
        'mechanism' => 'match', 'stimulus' => 'passage',
        'description' => 'Peserta mencocokkan pernyataan atau butir soal dengan huruf paragraf (A-G) atau daftar pilihan (judul, ciri, akhir kalimat).',
        'default_instructions' => 'Match each question with the correct letter from the passage or list below.', // bukan kutipan resmi
        'default_settings' => ['options_reusable' => false],
        'source_url' => $ieltsReadingAc,
        'variants' => ['academic', 'general'],
    ],

    'ielts.reading.matching_information' => [
        'exam' => 'ielts', 'sections' => ['reading'], 'name' => 'Matching Information',
        'mechanism' => 'match', 'stimulus' => 'passage', 'picker_hidden' => true,
        'description' => 'Peserta mencari paragraf yang memuat informasi tertentu; sebagian opsi tidak terpakai.',
        'default_instructions' => 'Which paragraph contains the following information? Choose the correct letter.', // bukan kutipan resmi
        // Opsi boleh dipakai ulang hanya bila instruksi menyebut.
        'default_settings' => ['options_reusable' => false],
        'source_url' => $ieltsReadingAc,
        'variants' => ['academic', 'general'],
    ],

    'ielts.reading.matching_headings' => [
        'exam' => 'ielts', 'sections' => ['reading'], 'name' => 'Matching Headings',
        'mechanism' => 'match', 'stimulus' => 'passage', 'picker_hidden' => true,
        'description' => 'Peserta memilih judul yang tepat untuk tiap paragraf; jumlah judul selalu lebih banyak dari paragraf.',
        'default_instructions' => 'Choose the correct heading for each paragraph from the list of headings below.', // bukan kutipan resmi
        // Heading tidak pernah dipakai dua kali.
        'default_settings' => ['options_reusable' => false],
        'source_url' => $ieltsReadingAc,
        'variants' => ['academic', 'general'],
    ],

    'ielts.reading.matching_features' => [
        'exam' => 'ielts', 'sections' => ['reading'], 'name' => 'Matching Features',
        'mechanism' => 'match', 'stimulus' => 'passage', 'picker_hidden' => true,
        'description' => 'Peserta mencocokkan pernyataan dengan daftar ciri (mis. nama orang); opsi boleh tidak terpakai.',
        'default_instructions' => 'Match each statement with the correct option from the list. Choose the correct letter.', // bukan kutipan resmi
        // Opsi boleh dipakai ulang hanya bila instruksi menyebut.
        'default_settings' => ['options_reusable' => false],
        'source_url' => $ieltsReadingAc,
        'variants' => ['academic', 'general'],
    ],

    'ielts.reading.matching_sentence_endings' => [
        'exam' => 'ielts', 'sections' => ['reading'], 'name' => 'Matching Sentence Endings',
        'mechanism' => 'match', 'stimulus' => 'passage', 'picker_hidden' => true,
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

    // ---------------------------------------------------------------
    // TOEFL iBT (format baru, berlaku sejak 21 Januari 2026)
    // ---------------------------------------------------------------

    'toefl_ibt.reading.complete_the_words' => [
        'exam' => 'toefl_ibt', 'sections' => ['reading'], 'name' => 'Complete the Words',
        'mechanism' => 'letters', 'stimulus' => 'passage',
        'description' => 'Paragraf akademik 70-100 kata; peserta melengkapi huruf yang hilang pada setiap kata yang ditandai.',
        'default_instructions' => 'Complete the missing letters to form the correct word for each item.', // bukan kutipan resmi
        'default_settings' => ['prompt_optional' => true],
        'source_url' => $toeflIbtOverview,
    ],

    'toefl_ibt.reading.read_daily_life' => [
        'exam' => 'toefl_ibt', 'sections' => ['reading'], 'name' => 'Read in Daily Life',
        'mechanism' => 'choice', 'stimulus' => 'passage',
        'description' => 'Teks non-akademik 15-150 kata (poster, menu, email, chat, jadwal, kuitansi) diikuti 2-3 soal pilihan ganda.',
        'default_instructions' => 'Read the text and choose the best answer for each question.', // bukan kutipan resmi
        'default_settings' => [],
        'source_url' => $toeflIbtOverview,
    ],

    'toefl_ibt.reading.academic_passage' => [
        'exam' => 'toefl_ibt', 'sections' => ['reading'], 'name' => 'Read an Academic Passage',
        'mechanism' => 'choice', 'stimulus' => 'passage',
        'description' => 'Teks akademik sekitar 200 kata diikuti 5 soal pilihan ganda.',
        'default_instructions' => 'Read the passage and choose the best answer for each question.', // bukan kutipan resmi
        'default_settings' => [],
        'source_url' => $toeflIbtOverview,
    ],

    'toefl_ibt.listening.choose_response' => [
        'exam' => 'toefl_ibt', 'sections' => ['listening'], 'name' => 'Listen and Choose a Response',
        'mechanism' => 'choice', 'stimulus' => 'audio',
        'description' => 'Pertanyaan atau pernyataan hanya didengar dari audio tanpa teks soal; peserta memilih respons terbaik dari 4 opsi.',
        'default_instructions' => 'Listen to the recording and choose the best response.', // bukan kutipan resmi
        'default_settings' => ['prompt_optional' => true],
        'source_url' => $toeflIbtOverview,
    ],

    'toefl_ibt.listening.conversation' => [
        'exam' => 'toefl_ibt', 'sections' => ['listening'], 'name' => 'Listen to a Conversation',
        'mechanism' => 'choice', 'stimulus' => 'audio',
        'description' => 'Percakapan pendek dua orang diikuti 2 soal pilihan ganda.',
        'default_instructions' => 'Listen to the conversation and choose the best answer for each question.', // bukan kutipan resmi
        'default_settings' => [],
        'source_url' => $toeflIbtOverview,
    ],

    'toefl_ibt.listening.announcement' => [
        'exam' => 'toefl_ibt', 'sections' => ['listening'], 'name' => 'Listen to an Announcement',
        'mechanism' => 'choice', 'stimulus' => 'audio',
        'description' => 'Pengumuman pendek 40-85 kata diikuti soal pilihan ganda.',
        'default_instructions' => 'Listen to the announcement and choose the best answer for each question.', // bukan kutipan resmi
        'default_settings' => [],
        'source_url' => $toeflIbtOverview,
    ],

    'toefl_ibt.listening.academic_talk' => [
        'exam' => 'toefl_ibt', 'sections' => ['listening'], 'name' => 'Listen to an Academic Talk',
        'mechanism' => 'choice', 'stimulus' => 'audio',
        'description' => 'Ceramah akademik 100-250 kata diikuti 4 soal pilihan ganda.',
        'default_instructions' => 'Listen to the talk and choose the best answer for each question.', // bukan kutipan resmi
        'default_settings' => [],
        'source_url' => $toeflIbtOverview,
    ],

    'toefl_ibt.writing.build_a_sentence' => [
        'exam' => 'toefl_ibt', 'sections' => ['writing'], 'name' => 'Build a Sentence',
        'mechanism' => 'order', 'stimulus' => 'none',
        'description' => 'Peserta menyusun potongan kata acak (termasuk pengecoh bila ada) menjadi kalimat balasan yang gramatikal.',
        'default_instructions' => 'Arrange the words in the correct order to form a grammatical sentence.', // bukan kutipan resmi
        'default_settings' => [],
        'source_url' => $toeflIbtOverview,
    ],

    'toefl_ibt.writing.email' => [
        'exam' => 'toefl_ibt', 'sections' => ['writing'], 'name' => 'Write an Email',
        'mechanism' => 'writing', 'stimulus' => 'none',
        'description' => 'Skenario akademik atau sosial; peserta menulis email yang mencakup 3 butir wajib, sekitar 7 menit, skor 0-5.',
        'default_instructions' => 'Read the scenario and write an email that addresses all required points.', // bukan kutipan resmi
        'default_settings' => ['task_kind' => 'toefl_email', 'min_words' => null, 'suggested_minutes' => 7, 'required_points' => []],
        'source_url' => $toeflIbtWriting,
    ],

    'toefl_ibt.writing.academic_discussion' => [
        'exam' => 'toefl_ibt', 'sections' => ['writing'], 'name' => 'Write for an Academic Discussion',
        'mechanism' => 'writing', 'stimulus' => 'none',
        'description' => 'Forum kelas berisi pertanyaan dosen dan dua tanggapan mahasiswa; peserta menulis posisinya, sekitar 10 menit, skor 0-5.',
        'default_instructions' => 'Read the discussion and write a post expressing and supporting your opinion.', // bukan kutipan resmi
        'default_settings' => ['task_kind' => 'toefl_discussion', 'min_words' => null, 'suggested_minutes' => 10],
        'source_url' => $toeflIbtWriting,
    ],

    // ---------------------------------------------------------------
    // TOEFL ITP (Level 1 dan Level 2; semua soal pilihan ganda 4 opsi A-D)
    // ---------------------------------------------------------------

    'toefl_itp.listening.part_a' => [
        'exam' => 'toefl_itp', 'sections' => ['listening'], 'name' => 'Listening Part A (Short Conversations)',
        'mechanism' => 'choice', 'stimulus' => 'audio',
        'description' => 'Percakapan pendek dua pembicara diikuti 1 pertanyaan yang hanya didengar; 4 pilihan dibaca di layar.',
        'default_instructions' => 'Listen to the short conversation and question, then choose the best answer (A, B, C, or D).', // bukan kutipan resmi
        'default_settings' => ['expected_options' => 4, 'prompt_optional' => true],
        'source_url' => $toeflItpListening,
    ],

    'toefl_itp.listening.part_b' => [
        'exam' => 'toefl_itp', 'sections' => ['listening'], 'name' => 'Listening Part B (Longer Conversations)',
        'mechanism' => 'choice', 'stimulus' => 'audio',
        'description' => 'Percakapan lebih panjang diikuti beberapa pertanyaan yang didengar; 4 pilihan dibaca di layar.',
        'default_instructions' => 'Listen to the conversation and questions, then choose the best answer (A, B, C, or D).', // bukan kutipan resmi
        'default_settings' => ['expected_options' => 4, 'prompt_optional' => true],
        'source_url' => $toeflItpListening,
    ],

    'toefl_itp.listening.part_c' => [
        'exam' => 'toefl_itp', 'sections' => ['listening'], 'name' => 'Listening Part C (Talks)',
        'mechanism' => 'choice', 'stimulus' => 'audio',
        'description' => 'Monolog atau ceramah pendek diikuti beberapa pertanyaan yang didengar; 4 pilihan dibaca di layar.',
        'default_instructions' => 'Listen to the talk and questions, then choose the best answer (A, B, C, or D).', // bukan kutipan resmi
        'default_settings' => ['expected_options' => 4, 'prompt_optional' => true],
        'source_url' => $toeflItpListening,
    ],

    'toefl_itp.structure.structure' => [
        'exam' => 'toefl_itp', 'sections' => ['structure'], 'name' => 'Structure',
        'mechanism' => 'choice', 'stimulus' => 'none',
        'description' => 'Kalimat rumpang; peserta memilih 1 dari 4 kata atau frasa (A-D) yang paling tepat melengkapi kalimat.',
        'default_instructions' => 'Choose the one word or phrase (A, B, C, or D) that best completes the sentence.', // bukan kutipan resmi
        'default_settings' => ['expected_options' => 4],
        'source_url' => $toeflItpStructure,
    ],

    'toefl_itp.structure.written_expression' => [
        'exam' => 'toefl_itp', 'sections' => ['structure'], 'name' => 'Written Expression',
        'mechanism' => 'choice', 'stimulus' => 'none',
        'description' => 'Kalimat dengan 4 segmen bergaris bawah berhuruf A-D; peserta memilih bagian yang harus diubah agar kalimat benar.',
        'default_instructions' => 'Identify the one underlined word or phrase (A, B, C, or D) that must be changed for the sentence to be correct.', // bukan kutipan resmi
        'default_settings' => ['highlight_segments' => true, 'expected_options' => 4],
        'source_url' => $toeflItpStructure,
    ],

    'toefl_itp.reading.reading' => [
        'exam' => 'toefl_itp', 'sections' => ['reading'], 'name' => 'Reading Comprehension',
        'mechanism' => 'choice', 'stimulus' => 'passage',
        'description' => 'Teks bacaan diikuti soal pilihan ganda dengan 4 pilihan jawaban (A-D).',
        'default_instructions' => 'Read the passage and choose the best answer (A, B, C, or D) for each question.', // bukan kutipan resmi
        'default_settings' => ['expected_options' => 4],
        'source_url' => $toeflItpContent,
    ],

    // ---------------------------------------------------------------
    // TOEIC Listening & Reading (Part 1-7; semua pilihan ganda)
    // ---------------------------------------------------------------

    'toeic.listening.photographs' => [
        'exam' => 'toeic', 'sections' => ['listening'], 'name' => 'Part 1: Photographs',
        'mechanism' => 'choice', 'stimulus' => 'audio_image',
        'description' => 'Foto ditampilkan di layar; 4 pernyataan hanya didengar dari audio tanpa dicetak, peserta memilih huruf yang sesuai.',
        'default_instructions' => 'Look at the photograph and listen to the four statements. Choose the letter (A, B, C, or D) that best describes the picture.', // bukan kutipan resmi
        'default_settings' => ['options_audio_only' => true, 'expected_options' => 4, 'prompt_optional' => true],
        'source_url' => $toeicHandbook,
    ],

    'toeic.listening.question_response' => [
        'exam' => 'toeic', 'sections' => ['listening'], 'name' => 'Part 2: Question-Response',
        'mechanism' => 'choice', 'stimulus' => 'audio',
        'description' => 'Pertanyaan atau pernyataan dan 3 respons hanya didengar dari audio; peserta memilih huruf respons terbaik (A-C).',
        'default_instructions' => 'Listen to the question and the three responses. Choose the best response (A, B, or C).', // bukan kutipan resmi
        'default_settings' => ['options_audio_only' => true, 'expected_options' => 3, 'prompt_optional' => true],
        'source_url' => $toeicHandbook,
    ],

    'toeic.listening.conversations' => [
        'exam' => 'toeic', 'sections' => ['listening'], 'name' => 'Part 3: Conversations',
        'mechanism' => 'choice', 'stimulus' => 'audio_image',
        'description' => 'Percakapan dua atau lebih pembicara (dengan gambar/grafik opsional) diikuti soal pilihan ganda 4 opsi (A-D).',
        'default_instructions' => 'Listen to the conversation and choose the best answer (A, B, C, or D) for each question.', // bukan kutipan resmi
        'default_settings' => ['expected_options' => 4],
        'source_url' => $toeicHandbook,
    ],

    'toeic.listening.talks' => [
        'exam' => 'toeic', 'sections' => ['listening'], 'name' => 'Part 4: Talks',
        'mechanism' => 'choice', 'stimulus' => 'audio_image',
        'description' => 'Monolog atau pengumuman satu pembicara (dengan gambar/grafik opsional) diikuti soal pilihan ganda 4 opsi (A-D).',
        'default_instructions' => 'Listen to the talk and choose the best answer (A, B, C, or D) for each question.', // bukan kutipan resmi
        'default_settings' => ['expected_options' => 4],
        'source_url' => $toeicHandbook,
    ],

    'toeic.reading.incomplete_sentences' => [
        'exam' => 'toeic', 'sections' => ['reading'], 'name' => 'Part 5: Incomplete Sentences',
        'mechanism' => 'choice', 'stimulus' => 'none',
        'description' => 'Kalimat rumpang; peserta memilih 1 dari 4 kata atau frasa (A-D) yang paling tepat melengkapi kalimat.',
        'default_instructions' => 'Choose the word or phrase (A, B, C, or D) that best completes each sentence.', // bukan kutipan resmi
        'default_settings' => ['expected_options' => 4],
        'source_url' => $toeicHandbook,
    ],

    'toeic.reading.text_completion' => [
        'exam' => 'toeic', 'sections' => ['reading'], 'name' => 'Part 6: Text Completion',
        'mechanism' => 'choice', 'stimulus' => 'passage',
        'description' => 'Teks pendek (email, memo, artikel) dengan beberapa bagian rumpang; peserta memilih 1 dari 4 pilihan (A-D) tiap nomor.',
        'default_instructions' => 'Read the text and choose the best word, phrase, or sentence (A, B, C, or D) for each blank.', // bukan kutipan resmi
        'default_settings' => ['expected_options' => 4],
        'source_url' => $toeicHandbook,
    ],

    'toeic.reading.reading_comprehension' => [
        'exam' => 'toeic', 'sections' => ['reading'], 'name' => 'Part 7: Reading Comprehension',
        'mechanism' => 'choice', 'stimulus' => 'passage',
        'description' => 'Satu atau beberapa teks (single/multiple passages) diikuti soal pilihan ganda 4 opsi (A-D).',
        'default_instructions' => 'Read the passage(s) and choose the best answer (A, B, C, or D) for each question.', // bukan kutipan resmi
        'default_settings' => ['expected_options' => 4],
        'source_url' => $toeicHandbook,
    ],

];
