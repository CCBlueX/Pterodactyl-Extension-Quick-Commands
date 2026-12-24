import { afterEach, expect, test, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { createExtensionTestHost } from '@pterodactyl/sdk/testing';
import ButtonDialog from './ButtonDialog';

let host: ReturnType<typeof createExtensionTestHost> | undefined;

afterEach(() => {
    cleanup();
    host?.dispose();
    host = undefined;
});

function renderDialog(props: Partial<Parameters<typeof ButtonDialog>[0]> = {}) {
    const onSave = vi.fn();
    const onClose = vi.fn();
    host = createExtensionTestHost({ extensionId: 'quick-commands', prefix: 'qcmd' });
    render(<ButtonDialog button={null} pending={false} onClose={onClose} onSave={onSave} {...props} />, { wrapper: host.Wrapper });

    return { onSave, onClose };
}

test('inserts a wait step, shows the sequence summary, and saves the reviewer restart sequence', async () => {
    const { onSave } = renderDialog();

    const label = await screen.findByLabelText('Label');
    expect(screen.getByText(/to pause between commands/i)).toBeTruthy();

    fireEvent.change(label, { target: { value: 'Restart' } });
    fireEvent.change(screen.getByLabelText('Command 1'), { target: { value: '/say restart in 30 sec' } });
    fireEvent.click(screen.getByRole('button', { name: 'Add wait' }));
    expect((screen.getByLabelText('Command 2') as HTMLInputElement).value).toBe('wait 30s');

    fireEvent.change(screen.getByLabelText('Command 2'), { target: { value: 'wait 30 sec' } });
    fireEvent.click(screen.getByRole('button', { name: 'Add command' }));
    fireEvent.change(screen.getByLabelText('Command 3'), { target: { value: '/restart' } });

    expect(screen.getByText('30s')).toBeTruthy();
    expect(screen.getByText('2 commands over 30s')).toBeTruthy();

    const save = screen.getByRole('button', { name: 'Save' }) as HTMLButtonElement;
    expect(save.disabled).toBe(false);
    fireEvent.click(save);

    expect(onSave).toHaveBeenCalledWith({
        label: 'Restart',
        color: 'grey',
        icon: null,
        commands: ['/say restart in 30 sec', 'wait 30 sec', '/restart'],
        confirm: false,
        eggs: null,
    });
});

test('refuses wait-only buttons and disables Save', async () => {
    renderDialog();

    fireEvent.change(await screen.findByLabelText('Label'), { target: { value: 'Pause' } });
    fireEvent.change(screen.getByLabelText('Command 1'), { target: { value: 'wait 30s' } });

    expect(screen.getByRole('alert').textContent).toBe('Add at least one command to send.');
    expect((screen.getByRole('button', { name: 'Save' }) as HTMLButtonElement).disabled).toBe(true);
});

test('refuses invalid wait syntax and out-of-range waits', async () => {
    renderDialog();

    fireEvent.change(await screen.findByLabelText('Label'), { target: { value: 'Restart' } });
    fireEvent.change(screen.getByLabelText('Command 1'), { target: { value: 'say hi' } });
    fireEvent.click(screen.getByRole('button', { name: 'Add wait' }));
    fireEvent.click(screen.getByRole('button', { name: 'Add command' }));
    fireEvent.change(screen.getByLabelText('Command 3'), { target: { value: 'restart' } });

    fireEvent.change(screen.getByLabelText('Command 2'), { target: { value: 'wait abc' } });
    expect(screen.getByRole('alert').textContent).toMatch(/^Wait lines must look like/);
    expect((screen.getByRole('button', { name: 'Save' }) as HTMLButtonElement).disabled).toBe(true);

    fireEvent.change(screen.getByLabelText('Command 2'), { target: { value: 'wait 0s' } });
    expect(screen.getByRole('alert').textContent).toBe('Each wait must be between 1 second and 1 hour.');
    expect((screen.getByRole('button', { name: 'Save' }) as HTMLButtonElement).disabled).toBe(true);

    fireEvent.change(screen.getByLabelText('Command 2'), { target: { value: 'wait 1m 30s' } });
    expect(screen.queryByRole('alert')).toBeNull();
    expect(screen.getByText('1m 30s')).toBeTruthy();
    expect(screen.getByText('2 commands over 1m 30s')).toBeTruthy();
    expect((screen.getByRole('button', { name: 'Save' }) as HTMLButtonElement).disabled).toBe(false);
});

test('refuses total wait longer than one hour across multiple waits', async () => {
    renderDialog();

    fireEvent.change(await screen.findByLabelText('Label'), { target: { value: 'Long restart' } });
    fireEvent.change(screen.getByLabelText('Command 1'), { target: { value: 'say 1' } });
    fireEvent.click(screen.getByRole('button', { name: 'Add wait' }));
    fireEvent.change(screen.getByLabelText('Command 2'), { target: { value: 'wait 40m' } });
    fireEvent.click(screen.getByRole('button', { name: 'Add command' }));
    fireEvent.change(screen.getByLabelText('Command 3'), { target: { value: 'say 2' } });
    fireEvent.click(screen.getByRole('button', { name: 'Add wait' }));
    fireEvent.change(screen.getByLabelText('Command 4'), { target: { value: 'wait 30m' } });
    fireEvent.click(screen.getByRole('button', { name: 'Add command' }));
    fireEvent.change(screen.getByLabelText('Command 5'), { target: { value: 'restart' } });

    expect(screen.getByRole('alert').textContent).toBe('Total wait time cannot be longer than 1 hour.');
    expect((screen.getByRole('button', { name: 'Save' }) as HTMLButtonElement).disabled).toBe(true);
});
