<?php

/*
|--------------------------------------------------------------------------
| Rubrik penilaian Writing (versi v1)
|--------------------------------------------------------------------------
|
| Deskriptor ringkas per band/skor disusun dari dokumen resmi:
| - IELTS Writing Band Descriptors (Mei 2023): Task 1 (TA, CC, LR, GRA) dan Task 2 (TR, CC, LR, GRA), skala 0-9 integer.
| - ETS TOEFL iBT Writing Scoring Guide (2026): Write an Email & Academic Discussion, skala holistik 0-5 integer.
|
| Teks deskriptor dimasukkan ke prompt sistem AI (PromptBuilder). Naikkan 'version' bila deskriptor diubah
| agar audit writing_evaluations.rubric_version tetap konsisten.
|
*/

$ieltsCC = [
    'label' => 'Coherence and Cohesion',
    'descriptors' => [
        9 => 'Message can be followed effortlessly. Cohesion is rarely noticeable; lapses are minimal. Paragraphing is skilfully managed.',
        8 => 'Message can be followed with ease. Information and ideas are logically sequenced; cohesion is well managed with occasional lapses. Paragraphing is used sufficiently and appropriately.',
        7 => 'Information and ideas are logically organised with clear progression throughout. A range of cohesive devices is used flexibly, though with some inaccuracy or overuse. Paragraphing is generally effective.',
        6 => 'Information and ideas are generally arranged coherently with clear overall progression. Cohesive devices are used effectively, though cohesion within or between sentences may be faulty or mechanical. Paragraphing may not always be logical.',
        5 => 'Organisation is evident but not wholly logical, with a lack of overall progression. Cohesive devices are limited, inaccurate, or overused. Paragraphing may be inadequate or missing.',
        4 => 'Information and ideas are evident but not arranged coherently and there is no clear progression. Basic cohesive devices are used inaccurately or repetitively. Paragraphing is absent or confusing.',
        3 => 'No apparent logical organisation. Ideas are discernible but difficult to relate to each other. Minimal use of sequencers or cohesive devices.',
        2 => 'Little relevant message; little evidence of control of organisational features.',
        1 => 'Responses of 20 words or fewer are rated at Band 1. Writing fails to communicate any message.',
        0 => 'Should only be used where a candidate did not attend or attempt the question in any way, or wrote a wholly memorised response.',
    ],
];

$ieltsLR = [
    'label' => 'Lexical Resource',
    'descriptors' => [
        9 => 'Full flexibility and precise use are widely evident. A wide range of vocabulary is used accurately and appropriately with very natural and sophisticated control. Minor errors are extremely rare.',
        8 => 'A wide resource is fluently and flexibly used to convey precise meanings. Skilful use of uncommon and idiomatic items despite occasional inaccuracies in word choice and collocation. Occasional errors in spelling or word formation.',
        7 => 'The resource is sufficient to allow some flexibility and precision. Some ability to use less common and idiomatic items with awareness of style and collocation, though with occasional inappropriate choices. Few errors in spelling or word formation.',
        6 => 'Resource is generally adequate and appropriate for the task. Meaning is generally clear despite a rather restricted range or lack of precision. Some errors in spelling or word formation, but these do not impede communication.',
        5 => 'Resource is limited but minimally adequate for the task. Simple vocabulary may be used inaccurately with frequent repetition. Noticeable errors in spelling or word formation may cause some difficulty for the reader.',
        4 => 'Resource is limited and inadequate for or unrelated to the task. Vocabulary is basic and may be used repetitively. Inappropriate use of chunks or frequent errors in spelling and word formation may impede meaning.',
        3 => 'Resource is inadequate, possibly due to response length. Possible over-dependence on input material. Control of word choice and spelling is very limited; errors predominate and severely impede meaning.',
        2 => 'Resource is extremely limited with few recognisable strings, apart from memorised phrases. No apparent control of word formation or spelling.',
        1 => 'Responses of 20 words or fewer are rated at Band 1. No resource is apparent, except for a few isolated words.',
        0 => 'Should only be used where a candidate did not attend or attempt the question in any way, or wrote a wholly memorised response.',
    ],
];

$ieltsGRA = [
    'label' => 'Grammatical Range and Accuracy',
    'descriptors' => [
        9 => 'A wide range of structures is used with full flexibility and control. Punctuation and grammar are used appropriately throughout. Minor errors are extremely rare.',
        8 => 'A wide range of structures is flexibly and accurately used. The majority of sentences are error-free, and punctuation is well managed. Occasional, non-systematic errors occur.',
        7 => 'A variety of complex structures is used with some flexibility and accuracy. Grammar and punctuation are generally well controlled, and error-free sentences are frequent. A few errors persist but do not impede communication.',
        6 => 'A mix of simple and complex sentence forms is used, but flexibility is limited. Errors in grammar and punctuation occur, but rarely impede communication.',
        5 => 'Range of structures is limited and rather repetitive. Complex sentences are attempted but tend to be faulty. Grammatical errors may be frequent and cause some difficulty for the reader; punctuation may be faulty.',
        4 => 'A very limited range of structures is used. Subordinate clauses are rare and simple sentences predominate. Errors in grammar and punctuation are frequent and may impede meaning.',
        3 => 'Sentence forms are attempted, but errors in grammar and punctuation predominate and prevent most meaning from coming through. Length may be insufficient to provide evidence.',
        2 => 'There is little or no evidence of sentence forms except in memorised phrases.',
        1 => 'Responses of 20 words or fewer are rated at Band 1. No rateable language is evident.',
        0 => 'Should only be used where a candidate did not attend or attempt the question in any way, or wrote a wholly memorised response.',
    ],
];

return [
    'version' => 'v1',

    'rubrics' => [
        'ielts_task1_academic' => [
            'exam' => 'ielts',
            'label' => 'IELTS Academic Writing Task 1',
            'scale' => ['min' => 0, 'max' => 9],
            'criteria' => [
                'TA' => [
                    'label' => 'Task Achievement',
                    'descriptors' => [
                        9 => 'All requirements of the task are fully and appropriately satisfied. There may be extremely rare lapses in content.',
                        8 => 'Covers all requirements of the task appropriately, relevantly and sufficiently. Key features are skilfully selected and clearly presented, highlighted and illustrated. Occasional omissions or lapses may occur.',
                        7 => 'Covers the requirements of the task. Content is relevant and accurate with a few omissions or lapses. Presents a clear overview of main trends, differences or stages, and clearly highlights key features.',
                        6 => 'Focuses on the requirements of the task and an appropriate format is used. Key features are adequately highlighted. A relevant overview is attempted. Some information may be inaccurate, inappropriate or irrelevant.',
                        5 => 'Generally addresses the requirements of the task; format may be inappropriate in places. Key features are not adequately covered; there may be a tendency to focus on details without a clear overview. Some data may be inaccurate.',
                        4 => 'Attempts to address the task, but does not cover all key features. Format may be inappropriate. Key features selected may be irrelevant, repetitive or inaccurate.',
                        3 => 'Fails to address the task, possibly due to misunderstanding the data. Limited ideas that may be largely irrelevant or repetitive.',
                        2 => 'Content barely relates to the task.',
                        1 => 'Responses of 20 words or fewer are rated at Band 1. Content is wholly unrelated to the task.',
                        0 => 'Should only be used where a candidate did not attend or attempt the question in any way, or wrote a wholly memorised response.',
                    ],
                ],
                'CC' => $ieltsCC,
                'LR' => $ieltsLR,
                'GRA' => $ieltsGRA,
            ],
        ],

        'ielts_task1_general' => [
            'exam' => 'ielts',
            'label' => 'IELTS General Training Writing Task 1',
            'scale' => ['min' => 0, 'max' => 9],
            'criteria' => [
                'TA' => [
                    'label' => 'Task Achievement',
                    'descriptors' => [
                        9 => 'All requirements of the task are fully and appropriately satisfied. Purpose of the letter is completely clear; tone is consistently appropriate; all bullet points are fully developed.',
                        8 => 'Covers all requirements of the task appropriately, relevantly and sufficiently. Purpose is clear, tone is appropriate and consistent, and all bullet points are clearly extended.',
                        7 => 'Covers the requirements of the task. Presents a clear purpose with tone consistent and appropriate. Clearly presents and highlights all bullet points, though some could be more fully extended.',
                        6 => 'Addresses the requirements of the task and uses an appropriate letter format. Purpose is generally clear; tone may be variable. Covers all bullet points, though some detail may be missing or uneven.',
                        5 => 'Generally addresses the task; format or tone may be inappropriate in places. Purpose is not always clear; one or more bullet points may be inadequately covered or omitted.',
                        4 => 'Attempts to address the task, but does not cover all bullet points. Purpose is unclear and tone may be inappropriate. Format may be inappropriate.',
                        3 => 'Fails to address the task, possibly due to misunderstanding the prompt. Limited ideas that may be largely irrelevant or repetitive.',
                        2 => 'Content barely relates to the task.',
                        1 => 'Responses of 20 words or fewer are rated at Band 1. Content is wholly unrelated to the task.',
                        0 => 'Should only be used where a candidate did not attend or attempt the question in any way, or wrote a wholly memorised response.',
                    ],
                ],
                'CC' => $ieltsCC,
                'LR' => $ieltsLR,
                'GRA' => $ieltsGRA,
            ],
        ],

        'ielts_task2' => [
            'exam' => 'ielts',
            'label' => 'IELTS Writing Task 2',
            'scale' => ['min' => 0, 'max' => 9],
            'criteria' => [
                'TR' => [
                    'label' => 'Task Response',
                    'descriptors' => [
                        9 => 'Prompt is appropriately addressed and explored in depth. A clear and fully developed position is presented which directly answers the question. Ideas are relevant, fully extended and well supported.',
                        8 => 'Prompt is appropriately and sufficiently addressed. A clear and well-developed position is presented in response to the question. Ideas are relevant, well extended and supported; occasional omissions may occur.',
                        7 => 'Main parts of the prompt are appropriately addressed. A clear and developed position is presented. Main ideas are extended and supported, though there may be a tendency to over-generalise or lack focus in supporting material.',
                        6 => 'Main parts of the prompt are addressed, though some may be more fully covered than others. A position is presented directly relevant to the prompt, though conclusions may be unclear or repetitive. Main ideas are relevant, but some may be insufficiently developed.',
                        5 => 'Main parts of the prompt are incompletely addressed. Expresses a position, but development is not always clear. Main ideas are limited and not sufficiently developed; there may be irrelevant detail.',
                        4 => 'Prompt is tackled in a minimal way, or answer is tangential. A position is discernible, but reader has to read carefully to find it. Main ideas are difficult to identify and lack relevance, clarity or support.',
                        3 => 'No part of the prompt is adequately addressed, or prompt has been misunderstood. No relevant position can be identified. Few ideas, largely undeveloped or irrelevant.',
                        2 => 'Content is barely related to the prompt. No position can be identified.',
                        1 => 'Responses of 20 words or fewer are rated at Band 1. Content is wholly unrelated to the prompt.',
                        0 => 'Should only be used where a candidate did not attend or attempt the question in any way, or wrote a wholly memorised response.',
                    ],
                ],
                'CC' => $ieltsCC,
                'LR' => $ieltsLR,
                'GRA' => $ieltsGRA,
            ],
        ],

        'toefl_email' => [
            'exam' => 'toefl_ibt',
            'label' => 'TOEFL iBT Write an Email',
            'scale' => ['min' => 0, 'max' => 5],
            'criteria' => [
                'holistic' => [
                    'label' => 'Holistic Score',
                    'descriptors' => [
                        5 => 'A fully successful response. Effectively accomplishes the communicative purpose and addresses all required points clearly with appropriate tone and email conventions. Ideas are well organized and elaborated. Displays consistent facility in language use with varied structures and precise vocabulary; only minor lexical or grammatical errors.',
                        4 => 'A generally successful response. Accomplishes the communicative purpose and addresses the required points with mostly appropriate tone. Ideas are adequately organized and developed. Good control of grammar and vocabulary, with occasional errors that do not obscure meaning.',
                        3 => 'A partially successful response. Partially accomplishes the purpose; one required point may be missing or underdeveloped, or tone may be inconsistent. Organization is adequate but connections may be uneven. Noticeable grammatical or lexical errors occur and occasionally obscure meaning.',
                        2 => 'A mostly unsuccessful response. Limited accomplishment of the communicative purpose; required points are largely missing or poorly developed. Weak organization and frequent grammatical or vocabulary errors that often obscure meaning.',
                        1 => 'An unsuccessful response. Minimal relevant content, severely limited language control, and pervasive errors that prevent comprehension.',
                        0 => 'Blank, refusal to answer, not written in English, copied entirely from the prompt, completely off-topic, or random keystrokes.',
                    ],
                ],
            ],
        ],

        'toefl_discussion' => [
            'exam' => 'toefl_ibt',
            'label' => 'TOEFL iBT Write for an Academic Discussion',
            'scale' => ['min' => 0, 'max' => 5],
            'criteria' => [
                'holistic' => [
                    'label' => 'Holistic Score',
                    'descriptors' => [
                        5 => 'A fully successful response. Makes a relevant, very clearly expressed contribution to the online discussion with well-elaborated explanations, examples, or details. Displays consistent facility in the use of language with syntactic variety and appropriate word choice; almost no errors.',
                        4 => 'A generally successful response. Makes a relevant and adequately elaborated contribution to the discussion. Ideas are easily understood, with a variety of grammatical structures and appropriate vocabulary; occasional minor errors do not affect clarity.',
                        3 => 'A partially successful response. Makes a mostly relevant contribution, though some ideas may be partially elaborated or slightly unclear. Demonstrates a modest range of structures and vocabulary; noticeable errors in grammar, word choice, or mechanics may occasionally obscure meaning.',
                        2 => 'A mostly unsuccessful response. Reflects an attempt to contribute, but ideas are poorly elaborated, repetitive, or hard to follow. Limited range of structures and vocabulary with frequent errors that obscure meaning.',
                        1 => 'An unsuccessful response. Few coherent ideas, severely limited language control, and pervasive errors that make the contribution largely incomprehensible.',
                        0 => 'Blank, refusal to answer, not written in English, copied entirely from the prompt, completely off-topic, or random keystrokes.',
                    ],
                ],
            ],
        ],
    ],
];
