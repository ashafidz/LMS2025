<?php

namespace Tests\Feature\Assessment;

use App\Models\AssessmentItem;
use App\Services\Assessment\BundleView;
use App\Services\Assessment\Catalog;
use Tests\TestCase;

class MechanismViewContractTest extends TestCase
{
    public function test_every_editable_mechanism_renders_data_answer_and_respects_widget_invariants(): void
    {
        $seen = [];

        foreach (Catalog::all() as $row) {
            $mechanism = $row['mechanism'] ?? null;
            if (! in_array($mechanism, Catalog::EDITABLE_MECHANISMS, true) || isset($seen[$mechanism])) {
                continue;
            }
            $seen[$mechanism] = true;

            $bundle = BundleView::sample($row);
            $html = view('student.assessments.partials._bundle', [
                'bundle' => $bundle,
                'preview' => false,
                'keys' => [],
            ])->render();

            $this->assertStringContainsString(
                'data-answer',
                $html,
                "Mechanism '{$mechanism}' ({$row['key']}) must render data-answer so disablePart/markRejected and nav focus work uniformly.",
            );

            if ($mechanism === AssessmentItem::MECHANISM_LETTERS) {
                $this->assertStringContainsString('data-letter-box', $html);
                $this->assertStringNotContainsString(
                    'maxlength="1"',
                    $html,
                    'Mechanism letters must not set maxlength="1" on letter boxes so multi-character paste reaches bindLetters().',
                );
            }

            if ($mechanism === AssessmentItem::MECHANISM_ORDER) {
                $this->assertStringContainsString('data-order-item', $html);
                $this->assertMatchesRegularExpression(
                    '/class="rs-at__order-chip"[^>]*data-answer/',
                    $html,
                    'Mechanism order chips must carry data-answer so disablePart/markRejected disable them.',
                );
            }
        }

        $this->assertEqualsCanonicalizing(
            Catalog::EDITABLE_MECHANISMS,
            array_keys($seen),
            'Every editable mechanism in Catalog::EDITABLE_MECHANISMS must be covered by at least one catalog row.',
        );
    }

    public function test_audio_only_choices_render_letter_buttons_without_option_text(): void
    {
        $row = Catalog::find('toeic.listening.question_response');
        $this->assertNotNull($row);

        $bundle = BundleView::sample($row);
        $html = view('student.assessments.partials._bundle', [
            'bundle' => $bundle,
            'preview' => false,
            'keys' => [],
        ])->render();

        $this->assertStringContainsString('rs-at__audio-choices', $html);
        $this->assertStringContainsString('data-answer', $html);
        $this->assertStringContainsString('>A<', $html);
        $this->assertStringContainsString('>B<', $html);
        $this->assertStringContainsString('>C<', $html);
        $this->assertStringNotContainsString('>D<', $html);
    }
}
