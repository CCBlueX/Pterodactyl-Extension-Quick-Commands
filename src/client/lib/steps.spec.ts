import { expect, test } from 'vitest';
import { buttonWaitSummary, formatDuration, formatRunToast, inspectLine, validateLines } from './steps';

test('parses valid wait formats and leaves regular commands untouched', () => {
    expect(inspectLine('wait 30 sec')).toEqual({ kind: 'wait', seconds: 30 });
    expect(inspectLine('wait 30s')).toEqual({ kind: 'wait', seconds: 30 });
    expect(inspectLine('wait 30')).toEqual({ kind: 'wait', seconds: 30 });
    expect(inspectLine('wait 2m')).toEqual({ kind: 'wait', seconds: 120 });
    expect(inspectLine('wait 1m 30s')).toEqual({ kind: 'wait', seconds: 90 });
    expect(inspectLine('wait 1m30s')).toEqual({ kind: 'wait', seconds: 90 });
    expect(inspectLine('DELAY 15s')).toEqual({ kind: 'wait', seconds: 15 });
    expect(inspectLine('sleep 10 sec')).toEqual({ kind: 'wait', seconds: 10 });

    expect(inspectLine('/say restart in 30 sec')).toEqual({ kind: 'command', command: '/say restart in 30 sec' });
    expect(inspectLine('/restart')).toEqual({ kind: 'command', command: '/restart' });
    expect(inspectLine('sleep Steve')).toEqual({ kind: 'command', command: 'sleep Steve' });
    expect(inspectLine('/wait 30s')).toEqual({ kind: 'command', command: '/wait 30s' });
});

test('formats durations and run toasts cleanly', () => {
    expect(formatDuration(30)).toBe('30s');
    expect(formatDuration(90)).toBe('1m 30s');
    expect(formatDuration(3600)).toBe('1h');
    expect(formatRunToast('Save', { sent: 1 })).toBe('Save: sent the command.');
    expect(formatRunToast('Save', { sent: 2 })).toBe('Save: sent 2 commands.');
    expect(formatRunToast('Restart', { sent: 1, queued: 1, wait: 30 })).toBe('Restart: sent 1 command. 1 more queued over 30s.');
    expect(formatRunToast('Delayed', { sent: 0, queued: 1, wait: 15 })).toBe('Delayed: queued 1 command in 15s.');
    expect(formatRunToast('Countdown', { sent: 0, queued: 2, wait: 45 })).toBe('Countdown: queued 2 commands over 45s.');
});

test('computes effective wait summary ignoring trailing waits', () => {
    expect(buttonWaitSummary(['/say restart in 30 sec', 'wait 30 sec', '/restart'])).toEqual({ commandCount: 2, waitSeconds: 30, hasWaits: true });
    expect(buttonWaitSummary(['save-all', 'wait 30s'])).toEqual({ commandCount: 1, waitSeconds: 0, hasWaits: false });
    expect(validateLines(['wait 30s']).error).toBe('Add at least one command to send.');
});
