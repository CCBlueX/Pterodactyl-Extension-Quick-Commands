<?php

declare(strict_types=1);

namespace QuickCommands\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use QuickCommands\Support\Steps;
use RuntimeException;

final class StepsTest extends TestCase
{
    /** @return array<string, array{string, int}> */
    public static function validWaits(): array
    {
        return [
            'plain integer' => ['wait 30', 30],
            'short seconds' => ['wait 30s', 30],
            'spaced short seconds' => ['wait 30 s', 30],
            'sec' => ['wait 30 sec', 30],
            'sec no space' => ['wait 30sec', 30],
            'secs' => ['wait 30 secs', 30],
            'singular second' => ['wait 1 second', 1],
            'plural seconds' => ['wait 45 seconds', 45],
            'minutes' => ['wait 2m', 120],
            'min' => ['wait 2 min', 120],
            'mins' => ['wait 2 mins', 120],
            'singular minute' => ['wait 1 minute', 60],
            'plural minutes' => ['wait 5 minutes', 300],
            'one hour' => ['wait 1h', 3600],
            'one hour word' => ['wait 1 hour', 3600],
            'compound spaced' => ['wait 1m 30s', 90],
            'compound compact' => ['wait 1m30s', 90],
            'compound words' => ['wait 1 min 30 sec', 90],
            'compound full words' => ['wait 1 minute 30 seconds', 90],
            'zero minute plus seconds' => ['wait 0m 30s', 30],
            'leading zeros' => ['wait 000030s', 30],
            'uppercase' => ['WAIT 30 SEC', 30],
            'mixed case' => ['Wait 1M 30S', 90],
            'extra spaces' => ['  wait   15   secs  ', 15],
            'delay alias' => ['delay 15s', 15],
            'delay words' => ['delay 1 min 15 sec', 75],
            'sleep alias' => ['sleep 10 sec', 10],
            'sleep minutes' => ['sleep 2m', 120],
        ];
    }

    /** @return array<string, array{string}> */
    public static function normalCommands(): array
    {
        return [
            'plain command' => ['save-all'],
            'slash command' => ['/restart'],
            'say with duration' => ['/say restart in 30 sec'],
            'say mentioning wait' => ['say wait 30 sec'],
            'slash wait' => ['/wait 30s'],
            'word starting with wait' => ['waiter bring food'],
            'sleep without number' => ['sleep'],
            'sleep with player name' => ['sleep Steve'],
            'delay with word' => ['delay reset'],
        ];
    }

    /** @return array<string, array{string}> */
    public static function invalidWaits(): array
    {
        return [
            'missing duration' => ['wait'],
            'non-numeric' => ['wait abc'],
            'placeholder in wait' => ['wait {seconds}'],
            'decimal' => ['wait 1.5s'],
            'zero plain' => ['wait 0'],
            'zero seconds' => ['wait 0s'],
            'zero compound' => ['wait 0m 0s'],
            'negative plain' => ['wait -5'],
            'negative seconds' => ['wait -5s'],
            'over an hour plain' => ['wait 3601'],
            'over an hour seconds' => ['wait 3601s'],
            'over an hour minutes' => ['wait 61m'],
            'two hours' => ['wait 2h'],
            'hour and a second' => ['wait 1h 1s'],
            'huge overflow' => ['wait 999999999999999999999s'],
            'duplicate unit' => ['wait 10s 20s'],
            'trailing text' => ['wait 30s extra'],
            'trailing bare number' => ['wait 1m 30'],
            'unknown unit' => ['wait 30ms'],
            'invalid delay unit' => ['delay 30foo'],
            'zero sleep' => ['sleep 0s'],
            'over limit sleep' => ['sleep 2h'],
        ];
    }

    #[DataProvider('validWaits')]
    public function test_parses_wait_durations(string $line, int $expected): void
    {
        $this->assertTrue(Steps::isWait($line));
        $this->assertSame($expected, Steps::waitSeconds($line));
    }

    #[DataProvider('normalCommands')]
    public function test_leaves_normal_commands_alone(string $line): void
    {
        $this->assertFalse(Steps::isWait($line));
        $this->assertNull(Steps::waitSeconds($line));
    }

    #[DataProvider('invalidWaits')]
    public function test_refuses_invalid_wait_lines(string $line): void
    {
        $this->expectException(InvalidArgumentException::class);

        Steps::waitSeconds($line);
    }

    public function test_parses_reviewer_restart_sequence(): void
    {
        $steps = Steps::parse([
            '/say restart in 30 sec',
            'wait 30 sec',
            '/restart',
        ]);

        $this->assertSame([
            ['type' => 'command', 'command' => '/say restart in 30 sec'],
            ['type' => 'wait', 'seconds' => 30],
            ['type' => 'command', 'command' => '/restart'],
        ], $steps);
        $this->assertSame(30, Steps::effectiveWait($steps));
    }

    public function test_refuses_wait_only_buttons(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Add at least one command to send.');

        Steps::parse(['wait 30s', 'wait 10s']);
    }

    public function test_refuses_empty_list(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Steps::parse([]);
    }

    public function test_refuses_empty_line(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Steps::parse(['save-all', '   ']);
    }

    public function test_refuses_more_than_max_lines(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Steps::parse(array_fill(0, Steps::MAX_LINES + 1, 'save-all'));
    }

    public function test_refuses_total_wait_over_one_hour(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Total wait time cannot be longer than 1 hour.');

        Steps::parse(['say 1', 'wait 40m', 'say 2', 'wait 30m', 'say 3']);
    }

    public function test_allows_total_wait_of_exactly_one_hour(): void
    {
        $steps = Steps::parse(['say 1', 'wait 30m', 'say 2', 'wait 30m', 'say 3']);

        $this->assertSame(3600, Steps::effectiveWait($steps));
    }

    public function test_fill_replaces_placeholders_in_commands_only_and_cannot_inject_waits(): void
    {
        $steps = Steps::parse(['{cmd}', 'wait 30s', 'say {msg}']);
        $filled = Steps::fill($steps, ['cmd' => 'wait 5s', 'msg' => 'done']);

        $this->assertSame([
            ['type' => 'command', 'command' => 'wait 5s'],
            ['type' => 'wait', 'seconds' => 30],
            ['type' => 'command', 'command' => 'say done'],
        ], $filled);
    }

    public function test_runs_plain_commands_synchronously_without_queuing(): void
    {
        $steps = Steps::parse(['save-all', 'say saved']);
        $sent = [];
        $queued = [];

        $result = Steps::run(
            $steps,
            static function (string $command) use (&$sent): void {
                $sent[] = $command;
            },
            static function (array $remaining, int $delay) use (&$queued): void {
                $queued[] = [$delay, $remaining];
            },
        );

        $this->assertSame(['sent' => 2, 'queued' => 0, 'wait' => 0], $result);
        $this->assertSame(['save-all', 'say saved'], $sent);
        $this->assertSame([], $queued);
    }

    public function test_dispatches_and_chains_multi_wait_sequences(): void
    {
        $steps = Steps::parse([
            '/say restart in 30 sec',
            'wait 20s',
            '/say restart in 10 sec',
            'wait 10 sec',
            '/save-all',
            '/restart',
        ]);

        $timeline = [];
        $clock = 0;
        $next = $steps;
        $first = null;

        while ($next !== null) {
            $dispatched = null;
            $result = Steps::run(
                $next,
                static function (string $command) use (&$timeline, &$clock): void {
                    $timeline[] = [$clock, $command];
                },
                static function (array $remaining, int $delay) use (&$dispatched): void {
                    $dispatched = [$delay, $remaining];
                },
            );

            $first ??= $result;

            if ($dispatched === null) {
                $next = null;
            } else {
                [$delay, $next] = $dispatched;
                $clock += $delay;
            }
        }

        $this->assertSame(['sent' => 1, 'queued' => 3, 'wait' => 30], $first);
        $this->assertSame([
            [0, '/say restart in 30 sec'],
            [20, '/say restart in 10 sec'],
            [30, '/save-all'],
            [30, '/restart'],
        ], $timeline);
    }

    public function test_merges_consecutive_waits_into_one_delay(): void
    {
        $steps = Steps::parse(['say 1', 'wait 10s', 'wait 20s', 'say 2']);
        $sent = [];
        $queued = [];

        $result = Steps::run(
            $steps,
            static function (string $command) use (&$sent): void {
                $sent[] = $command;
            },
            static function (array $remaining, int $delay) use (&$queued): void {
                $queued[] = [$delay, $remaining];
            },
        );

        $this->assertSame(['sent' => 1, 'queued' => 1, 'wait' => 30], $result);
        $this->assertSame(['say 1'], $sent);
        $this->assertSame([[30, [['type' => 'command', 'command' => 'say 2']]]], $queued);
    }

    public function test_ignores_trailing_wait_without_queuing_an_empty_job(): void
    {
        $steps = Steps::parse(['save-all', 'wait 30s']);
        $sent = [];
        $queued = [];

        $result = Steps::run(
            $steps,
            static function (string $command) use (&$sent): void {
                $sent[] = $command;
            },
            static function (array $remaining, int $delay) use (&$queued): void {
                $queued[] = [$delay, $remaining];
            },
        );

        $this->assertSame(['sent' => 1, 'queued' => 0, 'wait' => 0], $result);
        $this->assertSame(['save-all'], $sent);
        $this->assertSame([], $queued);
    }

    public function test_handles_leading_wait(): void
    {
        $steps = Steps::parse(['wait 15s', 'say hello']);
        $sent = [];
        $queued = [];

        $result = Steps::run(
            $steps,
            static function (string $command) use (&$sent): void {
                $sent[] = $command;
            },
            static function (array $remaining, int $delay) use (&$queued): void {
                $queued[] = [$delay, $remaining];
            },
        );

        $this->assertSame(['sent' => 0, 'queued' => 1, 'wait' => 15], $result);
        $this->assertSame([], $sent);
        $this->assertSame([[15, [['type' => 'command', 'command' => 'say hello']]]], $queued);
    }

    public function test_does_not_queue_remaining_steps_when_sending_fails(): void
    {
        $steps = Steps::parse(['say restart in 30 sec', 'wait 30 sec', 'restart']);
        $queued = false;

        try {
            Steps::run(
                $steps,
                static function (): void {
                    throw new RuntimeException('offline');
                },
                static function () use (&$queued): void {
                    $queued = true;
                },
            );
            $this->fail('Expected send failure to bubble up.');
        } catch (RuntimeException) {
            $this->assertFalse($queued);
        }
    }

    public function test_effective_wait_from_lines_tolerates_malformed_lines(): void
    {
        $this->assertSame(30, Steps::effectiveWaitFromLines(['say hi', 'wait 30s', 'wait bad', 'restart', 'wait 10s']));
        $this->assertSame(0, Steps::effectiveWaitFromLines(['save-all']));
    }
}
