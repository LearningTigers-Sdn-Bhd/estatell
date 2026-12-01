import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button, buttonVariants } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { logout } from '@/routes';
import { destroy as removeTerminal } from '@/routes/terminal-device';

type Props = {
    leaveTerminalUrl?: string | null;
    terminalName: string | null;
    canRemove: boolean;
};

export default function TerminalLocked({
    leaveTerminalUrl,
    terminalName,
    canRemove,
}: Props) {
    const [removing, setRemoving] = useState(false);
    const form = useForm({ password: '' });

    return (
        <>
            <Head title="POS terminal" />

            <main className="flex min-h-svh flex-col items-center justify-center gap-8 bg-background px-6 py-12 text-center font-sans text-foreground">
                <span
                    role="img"
                    aria-label="Estatell"
                    className="h-6 w-28 shrink-0 bg-contain bg-center bg-no-repeat"
                    style={{ backgroundImage: 'var(--error-wordmark)' }}
                />

                <img
                    src="/images/errors/403.webp"
                    alt=""
                    width={600}
                    height={450}
                    className="h-48 w-64 max-w-full object-contain"
                />

                <div className="flex w-full max-w-sm flex-col items-center gap-3">
                    <h1 className="font-heading text-xl font-semibold tracking-tight">
                        This browser is a POS terminal
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Office pages are locked on this browser.
                        {terminalName !== null && ` Terminal: ${terminalName}.`}
                    </p>

                    {leaveTerminalUrl && (
                        <Link
                            href={leaveTerminalUrl}
                            className={buttonVariants({ className: 'mt-3' })}
                        >
                            Open POS
                        </Link>
                    )}

                    {canRemove ? (
                        <div className="mt-3 flex w-full flex-col items-center gap-3 border-t pt-4">
                            <p className="text-sm text-muted-foreground">
                                No longer using this browser for POS?
                            </p>
                            {removing ? (
                                <form
                                    className="flex w-full flex-col gap-3 text-left"
                                    onSubmit={(event) => {
                                        event.preventDefault();
                                        form.delete(removeTerminal.url(), {
                                            onError: () =>
                                                form.reset('password'),
                                        });
                                    }}
                                >
                                    <Label htmlFor="password">
                                        Your password
                                    </Label>
                                    <PasswordInput
                                        id="password"
                                        autoComplete="current-password"
                                        autoFocus
                                        required
                                        value={form.data.password}
                                        onChange={(event) =>
                                            form.setData(
                                                'password',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={form.errors.password}
                                    />
                                    <Button
                                        type="submit"
                                        variant="destructive"
                                        disabled={form.processing}
                                    >
                                        Remove this terminal
                                    </Button>
                                </form>
                            ) : (
                                <Button
                                    variant="outline"
                                    onClick={() => setRemoving(true)}
                                >
                                    Remove this terminal
                                </Button>
                            )}
                        </div>
                    ) : (
                        terminalName !== null && (
                            <p className="text-sm text-muted-foreground">
                                No longer using this browser for POS? Ask a
                                manager to remove this terminal.
                            </p>
                        )
                    )}

                    <Link
                        href={logout()}
                        as="button"
                        className={buttonVariants({
                            variant: 'ghost',
                            className: 'mt-3',
                        })}
                    >
                        Log out
                    </Link>
                </div>
            </main>
        </>
    );
}
