<?php

namespace App\Services\Assessment\Layout;

/**
 * Registri terpusat builder visual layout (K-19): satu titik tambah untuk builder baru (mis. diagram_pins di Run 9e).
 */
class LayoutBuilders
{
    /** @var array<string, class-string<LayoutBuilder>> */
    private const MAP = [
        'inline_gaps' => InlineGapsBuilder::class,
        'table' => TableBuilder::class,
        'flowchart' => FlowchartBuilder::class,
        'diagram_pins' => DiagramPinsBuilder::class,
    ];

    /** @var array<string, LayoutBuilder> */
    private static array $instances = [];

    public static function for(?string $type): ?LayoutBuilder
    {
        if ($type === null || ! isset(self::MAP[$type])) {
            return null;
        }

        $class = self::MAP[$type];

        return self::$instances[$type] ??= new $class;
    }
}
