<?php

declare(strict_types=1);

namespace QuickCommands\Support;

use InvalidArgumentException;

/**
 * Parses and advances a button's command lines, splitting pauses written as "wait 30s" into delayed batches.
 *
 * @phpstan-type Step array{type: 'command', command: string}|array{type: 'wait', seconds: int}
 */
final class Steps
{
    public const int MAX_LINES = 20;

    public const int MIN_WAIT_SECONDS = 1;

    public const int MAX_WAIT_SECONDS = 3600;

    public const int MAX_TOTAL_WAIT_SECONDS = 3600;

    private const string FORMAT_ERROR = 'Wait lines must look like "wait 30s", "wait 2m", or "wait 1m 30s".';

    private const string RANGE_ERROR = 'Each wait must be between 1 second and 1 hour.';

    public static function isWait(string $line): bool
    {
        return self::waitExpression($line) !== null;
    }

    /** Returns the pause in seconds for a wait line, or null when the line is a command. */
    public static function waitSeconds(string $line): ?int
    {
        $expression = self::waitExpression($line);

        return $expression === null ? null : self::parseDuration($expression);
    }

    /**
     * Parses and validates a button's lines into command and wait steps.
     *
     * @param  list<string>  $lines
     * @return list<Step>
     */
    public static function parse(array $lines): array
    {
        if ($lines === []) {
            throw new InvalidArgumentException('Add at least one command to send.');
        }

        if (count($lines) > self::MAX_LINES) {
            throw new InvalidArgumentException('A button can have up to '.self::MAX_LINES.' steps.');
        }

        $steps = [];
        $commands = 0;
        $totalWait = 0;

        foreach ($lines as $line) {
            $trimmed = mb_trim($line);

            if ($trimmed === '') {
                throw new InvalidArgumentException('Commands cannot be empty.');
            }

            $wait = self::waitSeconds($trimmed);

            if ($wait !== null) {
                $totalWait += $wait;
                $steps[] = ['type' => 'wait', 'seconds' => $wait];
            } else {
                $commands++;
                $steps[] = ['type' => 'command', 'command' => $trimmed];
            }
        }

        if ($commands === 0) {
            throw new InvalidArgumentException('Add at least one command to send.');
        }

        if ($totalWait > self::MAX_TOTAL_WAIT_SECONDS) {
            throw new InvalidArgumentException('Total wait time cannot be longer than 1 hour.');
        }

        return $steps;
    }

    /**
     * Fills placeholders in command steps while leaving wait steps untouched.
     *
     * @param  list<Step>  $steps
     * @param  array<string, string>  $values
     * @return list<Step>
     */
    public static function fill(array $steps, array $values): array
    {
        return array_map(
            static fn (array $step): array => $step['type'] === 'command'
                ? ['type' => 'command', 'command' => Template::fillOne($step['command'], $values)]
                : $step,
            $steps,
        );
    }

    /**
     * Splits off the leading commands to send now, the pause before the next batch, and what remains after.
     *
     * @param  list<Step>  $steps
     * @return array{commands: list<string>, delay: int|null, remaining: list<Step>}
     */
    public static function split(array $steps): array
    {
        $commands = [];
        $count = count($steps);
        $index = 0;

        while ($index < $count && $steps[$index]['type'] === 'command') {
            $commands[] = $steps[$index]['command'];
            $index++;
        }

        $delay = 0;

        while ($index < $count && $steps[$index]['type'] === 'wait') {
            $delay += $steps[$index]['seconds'];
            $index++;
        }

        $remaining = array_slice($steps, $index);

        if (! self::hasCommand($remaining)) {
            return ['commands' => $commands, 'delay' => null, 'remaining' => []];
        }

        return [
            'commands' => $commands,
            'delay' => $delay > 0 ? $delay : null,
            'remaining' => $remaining,
        ];
    }

    /**
     * Sends the leading command batch and queues the rest if any commands remain after a wait.
     *
     * @param  list<Step>  $steps
     * @param  callable(string): void  $send
     * @param  callable(list<Step>, int): void  $queue
     * @return array{sent: int, queued: int, wait: int}
     */
    public static function run(array $steps, callable $send, callable $queue): array
    {
        $batch = self::split($steps);

        foreach ($batch['commands'] as $command) {
            $send($command);
        }

        if ($batch['delay'] !== null && $batch['remaining'] !== []) {
            $queue($batch['remaining'], $batch['delay']);
        }

        return [
            'sent' => count($batch['commands']),
            'queued' => self::commandCount($batch['remaining']),
            'wait' => $batch['delay'] === null ? 0 : $batch['delay'] + self::effectiveWait($batch['remaining']),
        ];
    }

    /** @param list<Step> $steps */
    public static function commandCount(array $steps): int
    {
        $count = 0;

        foreach ($steps as $step) {
            if ($step['type'] === 'command') {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Total wait seconds that precede at least one command (trailing waits do not delay anything).
     *
     * @param  list<Step>  $steps
     */
    public static function effectiveWait(array $steps): int
    {
        $total = 0;
        $pending = 0;

        foreach ($steps as $step) {
            if ($step['type'] === 'wait') {
                $pending += $step['seconds'];
            } else {
                $total += $pending;
                $pending = 0;
            }
        }

        return $total;
    }

    /**
     * Safe summary for stored buttons when presenting them in API responses.
     *
     * @param  list<string>  $lines
     */
    public static function effectiveWaitFromLines(array $lines): int
    {
        $steps = [];

        foreach ($lines as $line) {
            $trimmed = mb_trim($line);

            if ($trimmed === '') {
                continue;
            }

            try {
                $wait = self::waitSeconds($trimmed);
            } catch (InvalidArgumentException) {
                continue;
            }

            $steps[] = $wait !== null
                ? ['type' => 'wait', 'seconds' => $wait]
                : ['type' => 'command', 'command' => $trimmed];
        }

        return self::effectiveWait($steps);
    }

    private static function waitExpression(string $line): ?string
    {
        $trimmed = mb_trim($line);

        if (preg_match('/^wait(?:\s+(.*))?$/iu', $trimmed, $match) === 1) {
            return mb_trim($match[1] ?? '');
        }

        if (preg_match('/^(?:delay|sleep)\s+([-+]?\d.*)$/iu', $trimmed, $match) === 1) {
            return mb_trim($match[1]);
        }

        return null;
    }

    private static function parseDuration(string $raw): int
    {
        if ($raw === '') {
            throw new InvalidArgumentException(self::FORMAT_ERROR);
        }

        if (preg_match('/^-\s*\d+(?:\s*(?:h|hr|hrs|hour|hours|m|min|mins|minute|minutes|s|sec|secs|second|seconds))?$/iu', $raw) === 1) {
            throw new InvalidArgumentException(self::RANGE_ERROR);
        }

        if (preg_match('/^\d+$/u', $raw) === 1) {
            $seconds = self::digitsToInt($raw);

            if ($seconds < self::MIN_WAIT_SECONDS || $seconds > self::MAX_WAIT_SECONDS) {
                throw new InvalidArgumentException(self::RANGE_ERROR);
            }

            return $seconds;
        }

        $rest = $raw;
        $total = 0;
        $seen = [];

        while ($rest !== '') {
            if (preg_match('/^\s*(\d+)\s*(h|hr|hrs|hour|hours|m|min|mins|minute|minutes|s|sec|secs|second|seconds)(?=\s|$|\d)/iu', $rest, $match) !== 1) {
                throw new InvalidArgumentException(self::FORMAT_ERROR);
            }

            $unit = mb_strtolower($match[2])[0];

            if (isset($seen[$unit])) {
                throw new InvalidArgumentException(self::FORMAT_ERROR);
            }

            $seen[$unit] = true;
            $multiplier = match ($unit) {
                'h' => 3600,
                'm' => 60,
                default => 1,
            };

            $amount = self::digitsToInt($match[1]);
            $total += $amount * $multiplier;

            if ($total > self::MAX_WAIT_SECONDS) {
                throw new InvalidArgumentException(self::RANGE_ERROR);
            }

            $rest = mb_trim(mb_substr($rest, mb_strlen($match[0])));
        }

        if ($total < self::MIN_WAIT_SECONDS) {
            throw new InvalidArgumentException(self::RANGE_ERROR);
        }

        return $total;
    }

    private static function digitsToInt(string $digits): int
    {
        $stripped = mb_ltrim($digits, '0');

        if ($stripped === '') {
            return 0;
        }

        if (mb_strlen($stripped) > 5) {
            throw new InvalidArgumentException(self::RANGE_ERROR);
        }

        return (int) $stripped;
    }

    /** @param list<Step> $steps */
    private static function hasCommand(array $steps): bool
    {
        foreach ($steps as $step) {
            if ($step['type'] === 'command') {
                return true;
            }
        }

        return false;
    }
}
