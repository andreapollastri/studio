<?php

namespace App\Chat;

/**
 * An edit as the chat draws it, line by line. Of one that ran, Claude Code says
 * the hunks with the file's own line numbers; of one still to be allowed (or made
 * by an agent that says less), only the text before and after is known, and the
 * lines that changed are found here.
 *
 * @phpstan-type Row array{type: 'add'|'del'|'same'|'gap', old: ?int, new: ?int, text: string}
 */
final class Diff
{
    /** Past this many lines on both sides, comparing every pair costs more than it tells. */
    private const COMPARE_LIMIT = 200_000;

    /**
     * @param  list<Row>  $rows
     */
    private function __construct(public readonly array $rows, public readonly int $added, public readonly int $removed, public readonly bool $cut = false) {}

    /**
     * The hunks kept with a tool's result (see details() in the bridge's normalize.js).
     *
     * @param  array<int, mixed>  $patch
     * @param  array{added?: int, removed?: int}|null  $lines  the whole count, when the hunks were cut
     */
    public static function fromPatch(array $patch, ?array $lines = null, bool $cut = false): self
    {
        $rows = [];
        $added = $removed = 0;

        foreach ($patch as $i => $hunk) {
            if (! is_array($hunk)) {
                continue;
            }

            $old = (int) ($hunk['old'] ?? 1);
            $new = (int) ($hunk['new'] ?? 1);

            if ($i > 0) {
                $rows[] = ['type' => 'gap', 'old' => null, 'new' => null, 'text' => ''];
            }

            foreach ((array) ($hunk['lines'] ?? []) as $line) {
                $line = (string) $line;
                $text = substr($line, 1);

                switch ($line[0] ?? ' ') {
                    case '+':
                        $rows[] = ['type' => 'add', 'old' => null, 'new' => $new++, 'text' => $text];
                        $added++;
                        break;
                    case '-':
                        $rows[] = ['type' => 'del', 'old' => $old++, 'new' => null, 'text' => $text];
                        $removed++;
                        break;
                    case '\\':
                        break; // "\ No newline at end of file"
                    default:
                        $rows[] = ['type' => 'same', 'old' => $old++, 'new' => $new++, 'text' => $text];
                }
            }
        }

        return new self($rows, $lines['added'] ?? $added, $lines['removed'] ?? $removed, $cut);
    }

    /**
     * Two texts, one replacing the other.
     *
     * @param  list<array{0: string, 1: string}>  $changes  before and after, one pair per place that changes
     */
    public static function between(array $changes, int $limit = 400): self
    {
        $rows = [];
        $added = $removed = 0;

        foreach ($changes as $i => [$before, $after]) {
            if ($i > 0) {
                $rows[] = ['type' => 'gap', 'old' => null, 'new' => null, 'text' => ''];
            }

            foreach (self::compare(self::lines($before), self::lines($after)) as [$type, $text]) {
                $rows[] = ['type' => $type, 'old' => null, 'new' => null, 'text' => $text];
                $type === 'add' ? $added++ : ($type === 'del' ? $removed++ : null);
            }
        }

        return new self(array_slice($rows, 0, $limit), $added, $removed, count($rows) > $limit);
    }

    public function isEmpty(): bool
    {
        return $this->rows === [];
    }

    /** @return list<string> */
    private static function lines(string $text): array
    {
        return $text === '' ? [] : explode("\n", str_replace("\r\n", "\n", rtrim($text, "\n")));
    }

    /**
     * @param  list<string>  $before
     * @param  list<string>  $after
     * @return list<array{0: 'add'|'del'|'same', 1: string}>
     */
    private static function compare(array $before, array $after): array
    {
        $head = $tail = [];

        while ($before !== [] && $after !== [] && $before[0] === $after[0]) {
            $head[] = ['same', array_shift($before)];
            array_shift($after);
        }

        while ($before !== [] && $after !== [] && end($before) === end($after)) {
            array_unshift($tail, ['same', array_pop($before)]);
            array_pop($after);
        }

        return [...$head, ...self::middle($before, $after), ...$tail];
    }

    /**
     * The longest run of lines both sides have in common stays; the rest came or went.
     *
     * @param  list<string>  $before
     * @param  list<string>  $after
     * @return list<array{0: 'add'|'del'|'same', 1: string}>
     */
    private static function middle(array $before, array $after): array
    {
        $n = count($before);
        $m = count($after);

        if ($n === 0 || $m === 0 || $n * $m > self::COMPARE_LIMIT) {
            return [...array_map(fn (string $line) => ['del', $line], $before), ...array_map(fn (string $line) => ['add', $line], $after)];
        }

        $common = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));

        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $common[$i][$j] = $before[$i] === $after[$j] ? $common[$i + 1][$j + 1] + 1 : max($common[$i + 1][$j], $common[$i][$j + 1]);
            }
        }

        $rows = [];
        $i = $j = 0;

        while ($i < $n || $j < $m) {
            if ($i < $n && $j < $m && $before[$i] === $after[$j]) {
                $rows[] = ['same', $before[$i++]];
                $j++;
            } elseif ($i < $n && ($j >= $m || $common[$i + 1][$j] >= $common[$i][$j + 1])) {
                $rows[] = ['del', $before[$i++]];
            } else {
                $rows[] = ['add', $after[$j++]];
            }
        }

        return $rows;
    }
}
