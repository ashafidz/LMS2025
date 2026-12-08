<?php

namespace Tests\Feature\Ui;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Guards against copy-paste errors that leave duplicate @elseif(...) branches
 * inside the same @if...@endif chain (silently compiled by Blade as dead code).
 */
class BladeBranchHygieneTest extends TestCase
{
    /** Unused legacy views skipped consistently with NoNativeDialogsTest. */
    private const SKIP = [
        'student/quizzes/takeStable.blade.php',
        'instructor/question_bank/questions/indexStable.blade.php',
    ];

    public function test_no_blade_view_has_duplicate_elseif_conditions_in_same_chain(): void
    {
        $duplicates = [];

        foreach (File::allFiles(resource_path('views')) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            $relative = str_replace('\\', '/', $file->getPathname());
            foreach (self::SKIP as $skip) {
                if (str_ends_with($relative, $skip)) {
                    continue 2;
                }
            }

            $code = File::get($file->getPathname());
            // Preserve newlines while removing Blade comments and @verbatim blocks.
            $code = preg_replace_callback('/\{\{--.*?--\}\}/s', fn ($m) => str_repeat("\n", substr_count($m[0], "\n")), $code);
            $code = preg_replace_callback('/@verbatim.*?@endverbatim/s', fn ($m) => str_repeat("\n", substr_count($m[0], "\n")), $code);

            $stack = [];
            $offset = 0;
            $len = strlen($code);

            while (preg_match('/(?<![\w@])@(if|elseif|endif)\b/', $code, $m, PREG_OFFSET_CAPTURE, $offset)) {
                $directive = $m[1][0];
                $pos = $m[0][1];
                $after = $pos + strlen($m[0][0]);

                if ($directive === 'endif') {
                    if ($stack !== []) {
                        array_pop($stack);
                    }
                    $offset = $after;

                    continue;
                }

                // Extract balanced (...) condition for @if / @elseif.
                $cursor = $after;
                while ($cursor < $len && ctype_space($code[$cursor])) {
                    $cursor++;
                }

                if ($cursor >= $len || $code[$cursor] !== '(') {
                    $offset = $after;

                    continue;
                }

                $depth = 0;
                $start = $cursor + 1;
                $inSingle = false;
                $inDouble = false;
                $escaped = false;

                while ($cursor < $len) {
                    $ch = $code[$cursor];
                    if ($escaped) {
                        $escaped = false;
                    } elseif ($ch === '\\' && ($inSingle || $inDouble)) {
                        $escaped = true;
                    } elseif ($ch === "'" && ! $inDouble) {
                        $inSingle = ! $inSingle;
                    } elseif ($ch === '"' && ! $inSingle) {
                        $inDouble = ! $inDouble;
                    } elseif (! $inSingle && ! $inDouble) {
                        if ($ch === '(') {
                            $depth++;
                        } elseif ($ch === ')') {
                            $depth--;
                            if ($depth === 0) {
                                break;
                            }
                        }
                    }
                    $cursor++;
                }

                $expr = preg_replace('/\s+/', ' ', trim(substr($code, $start, $cursor - $start)));
                $line = substr_count(substr($code, 0, $pos), "\n") + 1;

                if ($directive === 'if') {
                    $stack[] = [$expr => $line];
                } elseif ($directive === 'elseif' && $stack !== []) {
                    $topIndex = count($stack) - 1;
                    if (isset($stack[$topIndex][$expr])) {
                        $shortPath = str_replace(base_path().'/', '', $relative);
                        $duplicates[] = sprintf(
                            '%s:%d duplicates condition (%s) from line %d',
                            $shortPath,
                            $line,
                            $expr,
                            $stack[$topIndex][$expr]
                        );
                    } else {
                        $stack[$topIndex][$expr] = $line;
                    }
                }

                $offset = $cursor + 1;
            }
        }

        $this->assertSame([], $duplicates, "Duplicate @elseif branch found:\n".implode("\n", $duplicates));
    }
}
