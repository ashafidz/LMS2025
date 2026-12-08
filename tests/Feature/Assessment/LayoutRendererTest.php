<?php

namespace Tests\Feature\Assessment;

use App\Services\Assessment\BundleView;
use App\Services\Assessment\Catalog;
use App\Services\Assessment\LayoutRenderer;
use Tests\TestCase;

class LayoutRendererTest extends TestCase
{
    public function test_render_table_safely_ignores_non_scalar_cells_and_escapes_xss(): void
    {
        $bundle = [
            'layout' => [
                'type' => 'table',
                'title' => 'Safe Table',
                'has_header' => true,
                'rows' => [
                    [
                        ['nested' => 'header'],
                        (object) ['bad' => 'obj'],
                        '<b>Header</b>',
                    ],
                    [
                        ['nested' => 'body'],
                        null,
                        "<script>alert('xss')</script>\nAnswer: {{0}} (42)",
                    ],
                    [
                        123,
                        45.5,
                        true,
                    ],
                ],
            ],
            'items' => [
                [
                    'id' => 101,
                    'number' => [1, 1],
                    'mechanism' => 'fill',
                    'prompt' => '',
                    'options' => null,
                    'choose' => null,
                    'max_words' => 2,
                ],
            ],
        ];

        $html = LayoutRenderer::renderTable($bundle);

        $this->assertStringContainsString('<th></th><th></th><th>&lt;b&gt;Header&lt;/b&gt;</th>', $html);
        $this->assertStringContainsString('<td></td><td></td><td>&lt;script&gt;alert(&#039;xss&#039;)&lt;/script&gt;<br>Answer: ', $html);
        $this->assertStringContainsString('data-item-id="101"', $html);
        $this->assertStringContainsString('<td>123</td><td>45.5</td><td>1</td>', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('Array', $html);
    }

    public function test_box_class_and_render_dispatch_for_all_supported_layouts(): void
    {
        $items = [
            [
                'id' => 11,
                'number' => [1, 1],
                'mechanism' => 'fill',
                'prompt' => '',
                'options' => null,
                'choose' => null,
                'max_words' => 2,
            ],
        ];

        $this->assertSame('rs-at__box--notes', LayoutRenderer::boxClass('inline_gaps'));
        $this->assertSame('rs-at__box--table', LayoutRenderer::boxClass('table'));
        $this->assertSame('rs-at__box--flowchart', LayoutRenderer::boxClass('flowchart'));
        $this->assertNull(LayoutRenderer::boxClass(null));
        $this->assertNull(LayoutRenderer::boxClass('unknown'));

        $inlineHtml = LayoutRenderer::render([
            'layout' => ['type' => 'inline_gaps', 'body' => '<p>Note {{0}}</p>'],
            'items' => $items,
        ]);
        $this->assertStringContainsString('rs-rich rs-at__box-body', $inlineHtml);
        $this->assertStringContainsString('data-item-id="11"', $inlineHtml);

        $tableHtml = LayoutRenderer::render([
            'layout' => ['type' => 'table', 'has_header' => false, 'rows' => [['Cell {{0}}']]],
            'items' => $items,
        ]);
        $this->assertStringContainsString('rs-at__table', $tableHtml);
        $this->assertStringContainsString('data-item-id="11"', $tableHtml);

        $flowHtml = LayoutRenderer::render([
            'layout' => ['type' => 'flowchart', 'steps' => [['heading' => 'Step 1', 'body' => 'Do {{0}}']]],
            'items' => $items,
        ]);
        $this->assertStringContainsString('rs-at__flow', $flowHtml);
        $this->assertStringContainsString('data-item-id="11"', $flowHtml);

        $this->assertSame('', LayoutRenderer::render(['layout' => ['type' => 'unknown'], 'items' => $items]));
        $this->assertSame('', LayoutRenderer::render(['layout' => null, 'items' => $items]));
    }

    public function test_bundle_view_sample_shares_layout_item_and_settings_setup(): void
    {
        $cases = [
            'ielts.listening.form_completion' => ['inline_gaps', 2],
            'ielts.reading.summary_completion' => ['inline_gaps', 2],
            'ielts.listening.table_completion' => ['table', 3],
            'ielts.reading.flow_chart_completion' => ['flowchart', 3],
        ];

        foreach ($cases as $catalogKey => [$expectedType, $expectedCount]) {
            $row = Catalog::find($catalogKey);
            $this->assertNotNull($row);

            $sample = BundleView::sample($row);

            $this->assertSame($expectedType, $sample['layout']['type'] ?? null);
            $this->assertCount($expectedCount, $sample['items']);
            $this->assertSame(
                ['max_words' => 2, 'answer_format' => 'NO MORE THAN TWO WORDS'],
                $sample['settings'],
            );
            foreach ($sample['items'] as $idx => $sampleItem) {
                $this->assertSame([$idx + 1, $idx + 1], $sampleItem['number']);
                $this->assertSame(2, $sampleItem['max_words']);
            }
        }
    }
}
