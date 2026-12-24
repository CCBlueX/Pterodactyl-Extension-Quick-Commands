import type { RunResult } from '../api';

export const MAX_STEPS = 20;
export const MIN_WAIT_SECONDS = 1;
export const MAX_WAIT_SECONDS = 3600;
export const MAX_TOTAL_WAIT_SECONDS = 3600;

export type Step = { type: 'command'; command: string } | { type: 'wait'; seconds: number };

export type LineCheck =
    | { kind: 'empty' }
    | { kind: 'command'; command: string }
    | { kind: 'wait'; seconds: number }
    | { kind: 'invalid'; message: string };

export interface ValidationResult {
    steps: Step[];
    commandCount: number;
    totalWait: number;
    effectiveWait: number;
    error: string | null;
}

const FORMAT_ERROR = 'Wait lines must look like "wait 30s", "wait 2m", or "wait 1m 30s".';
const RANGE_ERROR = 'Each wait must be between 1 second and 1 hour.';

const WAIT_DIRECTIVE = /^wait(?:\s+(.*))?$/i;
const ALIAS_DIRECTIVE = /^(?:delay|sleep)\s+([-+]?\d.*)$/i;
const NEGATIVE_DURATION = /^-\s*\d+(?:\s*(?:h|hr|hrs|hour|hours|m|min|mins|minute|minutes|s|sec|secs|second|seconds))?$/i;
const PLAIN_DIGITS = /^\d+$/;
const UNIT_PART = /^\s*(\d+)\s*(h|hr|hrs|hour|hours|m|min|mins|minute|minutes|s|sec|secs|second|seconds)(?=\s|$|\d)/i;

function waitExpression(line: string): string | null {
    const trimmed = line.trim();
    const waitMatch = WAIT_DIRECTIVE.exec(trimmed);

    if (waitMatch) {
        return (waitMatch[1] ?? '').trim();
    }

    const aliasMatch = ALIAS_DIRECTIVE.exec(trimmed);

    if (aliasMatch) {
        return aliasMatch[1].trim();
    }

    return null;
}

function digitsToInt(digits: string): number | null {
    const stripped = digits.replace(/^0+/, '');

    if (stripped === '') {
        return 0;
    }

    if (stripped.length > 5) {
        return null;
    }

    return Number(stripped);
}

function parseDuration(raw: string): { seconds: number } | { error: string } {
    if (raw === '') {
        return { error: FORMAT_ERROR };
    }

    if (NEGATIVE_DURATION.test(raw)) {
        return { error: RANGE_ERROR };
    }

    if (PLAIN_DIGITS.test(raw)) {
        const seconds = digitsToInt(raw);

        if (seconds === null || seconds < MIN_WAIT_SECONDS || seconds > MAX_WAIT_SECONDS) {
            return { error: RANGE_ERROR };
        }

        return { seconds };
    }

    let rest = raw;
    let total = 0;
    const seen = new Set<string>();

    while (rest !== '') {
        const match = UNIT_PART.exec(rest);

        if (!match) {
            return { error: FORMAT_ERROR };
        }

        const unit = match[2][0].toLowerCase();

        if (seen.has(unit)) {
            return { error: FORMAT_ERROR };
        }

        seen.add(unit);
        const amount = digitsToInt(match[1]);

        if (amount === null) {
            return { error: RANGE_ERROR };
        }

        const multiplier = unit === 'h' ? 3600 : unit === 'm' ? 60 : 1;
        total += amount * multiplier;

        if (total > MAX_WAIT_SECONDS) {
            return { error: RANGE_ERROR };
        }

        rest = rest.slice(match[0].length).trim();
    }

    if (total < MIN_WAIT_SECONDS) {
        return { error: RANGE_ERROR };
    }

    return { seconds: total };
}

export function inspectLine(line: string): LineCheck {
    const trimmed = line.trim();

    if (trimmed === '') {
        return { kind: 'empty' };
    }

    const expression = waitExpression(trimmed);

    if (expression === null) {
        return { kind: 'command', command: trimmed };
    }

    const parsed = parseDuration(expression);

    if ('error' in parsed) {
        return { kind: 'invalid', message: parsed.error };
    }

    return { kind: 'wait', seconds: parsed.seconds };
}

export function effectiveWait(steps: Step[]): number {
    let total = 0;
    let pending = 0;

    for (const step of steps) {
        if (step.type === 'wait') {
            pending += step.seconds;
        } else {
            total += pending;
            pending = 0;
        }
    }

    return total;
}

export function validateLines(lines: string[]): ValidationResult {
    if (lines.length === 0) {
        return { steps: [], commandCount: 0, totalWait: 0, effectiveWait: 0, error: 'Add at least one command to send.' };
    }

    if (lines.length > MAX_STEPS) {
        return { steps: [], commandCount: 0, totalWait: 0, effectiveWait: 0, error: `A button can have up to ${MAX_STEPS} steps.` };
    }

    const steps: Step[] = [];
    let commandCount = 0;
    let totalWait = 0;

    for (const line of lines) {
        const checked = inspectLine(line);

        if (checked.kind === 'empty') {
            return { steps: [], commandCount: 0, totalWait: 0, effectiveWait: 0, error: 'Commands cannot be empty.' };
        }

        if (checked.kind === 'invalid') {
            return { steps: [], commandCount: 0, totalWait: 0, effectiveWait: 0, error: checked.message };
        }

        if (checked.kind === 'wait') {
            totalWait += checked.seconds;
            steps.push({ type: 'wait', seconds: checked.seconds });
        } else {
            commandCount += 1;
            steps.push({ type: 'command', command: checked.command });
        }
    }

    if (commandCount === 0) {
        return { steps, commandCount: 0, totalWait, effectiveWait: 0, error: 'Add at least one command to send.' };
    }

    if (totalWait > MAX_TOTAL_WAIT_SECONDS) {
        return { steps, commandCount, totalWait, effectiveWait: effectiveWait(steps), error: 'Total wait time cannot be longer than 1 hour.' };
    }

    return { steps, commandCount, totalWait, effectiveWait: effectiveWait(steps), error: null };
}

export function buttonWaitSummary(commands: string[]): { commandCount: number; waitSeconds: number; hasWaits: boolean } {
    const steps: Step[] = [];
    let commandCount = 0;

    for (const line of commands) {
        const checked = inspectLine(line);

        if (checked.kind === 'wait') {
            steps.push({ type: 'wait', seconds: checked.seconds });
        } else if (checked.kind === 'command') {
            commandCount += 1;
            steps.push({ type: 'command', command: checked.command });
        }
    }

    const waitSeconds = effectiveWait(steps);

    return { commandCount, waitSeconds, hasWaits: waitSeconds > 0 };
}

export function formatDuration(seconds: number): string {
    const clamped = Math.max(0, Math.floor(seconds));
    const hours = Math.floor(clamped / 3600);
    const minutes = Math.floor((clamped % 3600) / 60);
    const secs = clamped % 60;
    const parts: string[] = [];

    if (hours > 0) {
        parts.push(`${hours}h`);
    }

    if (minutes > 0) {
        parts.push(`${minutes}m`);
    }

    if (secs > 0 || parts.length === 0) {
        parts.push(`${secs}s`);
    }

    return parts.join(' ');
}

export function formatRunToast(label: string, result: RunResult): string {
    const queued = result.queued ?? 0;

    if (queued <= 0) {
        return `${label}: sent ${result.sent === 1 ? 'the command' : `${result.sent} commands`}.`;
    }

    const wait = formatDuration(result.wait ?? 0);

    if (result.sent === 0) {
        return `${label}: queued ${queued === 1 ? '1 command' : `${queued} commands`} ${queued === 1 ? 'in' : 'over'} ${wait}.`;
    }

    return `${label}: sent ${result.sent === 1 ? '1 command' : `${result.sent} commands`}. ${queued} more queued over ${wait}.`;
}
