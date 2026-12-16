import { Head, router, useForm } from '@inertiajs/react';
import { Play, Plus, Save } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import {
    emptyTurn,
    toForm,
    toPayload,
    withPlace,
} from '@/components/pms/ai-templates/ai-test-case-payload';
import type { TestTurn } from '@/components/pms/ai-templates/ai-test-case-payload';
import { AiTestGroupInput } from '@/components/pms/ai-templates/ai-test-group-input';
import { AiTestTurnCard } from '@/components/pms/ai-templates/ai-test-turn-card';
import { AiTestChatSheet } from '@/components/pms/ai-templates/ai-test-chat-sheet';
import { AiTestResultBadge } from '@/components/pms/ai-templates/ai-test-result-badge';
import { useStartTestRun } from '@/components/pms/ai-templates/use-start-test-run';
import { announceFormError, FormError } from '@/components/pms/form-error';
import { PageHeader } from '@/components/pms/page-header';
import { UnsavedChangesDialog } from '@/components/pms/unsaved-changes-dialog';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldGroup,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { usePollWhile } from '@/hooks/use-poll-while';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { dashboard } from '@/routes/admin';
import { index, show, testDates } from '@/routes/admin/ai-templates';
import {
    create,
    edit,
    index as tests,
    store,
    update,
} from '@/routes/admin/ai-templates/tests';

type Page = App.Data.AiAssistant.AiTestCasePageData;

/** The errors of one guest message, without the `turns.0.` in front. */
function turnErrors(errors: Record<string, string>, turn: number) {
    const prefix = `turns.${turn}.`;

    return Object.fromEntries(
        Object.entries(errors)
            .filter(([key]) => key.startsWith(prefix))
            .map(([key, message]) => [key.slice(prefix.length), message]),
    );
}

export default function AiTestCasePage({ page }: { page: Page }) {
    // A refused save sends fresh props. The case as it was opened stays, so the next save is refused too.
    const [opened] = useState(page.case);
    const [initial] = useState(() => toForm(page.case));
    const form = useForm(initial);
    const { data, setData, processing } = form;
    const errors = form.errors as Record<string, string>;
    const [savedFirst, setSavedFirst] = useState<string | null>(null);
    const guard = useUnsavedChanges(form.isDirty || page.fromChat);
    const place =
        page.places.find((option) => option.value === data.place) ??
        page.places[0];
    const [viewingChat, setViewingChat] = useState(false);
    const { start, starting } = useStartTestRun(page.templateId);
    usePollWhile(page.isRunning, {
        only: ['page'],
        every: 3000,
        giveUpAfter: 30 * 60 * 1000,
    });
    const title = opened.id === null ? 'New test case' : opened.name;

    function submit(event?: FormEvent) {
        event?.preventDefault();
        form.transform((current) => toPayload(current, opened.updatedAt));

        const options = {
            preserveScroll: true,
            onError: (refused: Record<string, string>) => {
                if (refused.saved_first) {
                    setSavedFirst(refused.saved_first);
                } else {
                    announceFormError(refused);
                }
            },
        };

        if (opened.id === null) {
            form.post(store.url(page.templateId), options);
        } else {
            form.put(
                update.url({
                    aiTemplate: page.templateId,
                    testCase: opened.id,
                }),
                options,
            );
        }
    }

    function changeTurn(key: string, changes: Partial<TestTurn>) {
        setData((current) => ({
            ...current,
            turns: current.turns.map((turn) =>
                turn.key === key ? { ...turn, ...changes } : turn,
            ),
        }));
    }

    /** The errors name messages by their place, so they go when a place changes. */
    function changeTurns(change: (turns: TestTurn[]) => TestTurn[]) {
        form.clearErrors();
        setData((current) => ({ ...current, turns: change(current.turns) }));
    }

    return (
        <form
            onSubmit={submit}
            className="mx-auto flex w-full max-w-3xl flex-col gap-4 p-4"
        >
            <Head title={title} />
            <PageHeader
                back={{ href: tests(page.templateId), label: 'Test cases' }}
                title={title}
                description={
                    page.fromChat
                        ? 'Filled in from your test chat. Say what a good reply must do, then save.'
                        : 'What the guest writes, and what a good reply must do.'
                }
                actions={
                    <>
                        {opened.id !== null && (
                            <Button
                                type="button"
                                variant="outline"
                                disabled={
                                    form.isDirty ||
                                    page.isRunning ||
                                    starting ||
                                    !page.hasKey
                                }
                                focusableWhenDisabled
                                onClick={() =>
                                    start({ case: opened.id ?? undefined })
                                }
                            >
                                {starting || page.result?.isOpen ? (
                                    <Spinner data-icon="inline-start" />
                                ) : (
                                    <Play data-icon="inline-start" />
                                )}
                                Run this case
                            </Button>
                        )}
                        <Button
                            type="submit"
                            disabled={processing}
                            focusableWhenDisabled
                        >
                            {processing ? (
                                <Spinner data-icon="inline-start" />
                            ) : (
                                <Save data-icon="inline-start" />
                            )}
                            Save
                        </Button>
                    </>
                }
            />
            <FormError errors={errors} />

            {opened.id !== null && (
                <div
                    aria-live="polite"
                    className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground"
                >
                    <span>Last result:</span>
                    {page.result ? (
                        <AiTestResultBadge result={page.result} />
                    ) : (
                        <span>Not run yet.</span>
                    )}
                    {page.result && !page.result.isOpen && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => setViewingChat(true)}
                        >
                            View chat
                        </Button>
                    )}
                    {page.result?.reason && !page.result.isOutdated && (
                        <span className="min-w-0 break-words">
                            {page.result.reason}
                        </span>
                    )}
                    {!page.hasKey ? (
                        <span>
                            Set AI_EVAL_OPENAI_KEY on the server to run tests.
                        </span>
                    ) : form.isDirty ? (
                        <span>Save your changes to run this case.</span>
                    ) : (
                        page.isRunning &&
                        !page.result?.isOpen && (
                            <span>Another run is going.</span>
                        )
                    )}
                </div>
            )}

            <section
                aria-label="Test case"
                className="rounded-xl border bg-card p-4"
            >
                <FieldGroup>
                    <Field data-invalid={!!errors.name}>
                        <FieldLabel htmlFor="name">Case name</FieldLabel>
                        <Input
                            id="name"
                            value={data.name}
                            maxLength={255}
                            placeholder="e.g. Asks for a discount"
                            aria-invalid={!!errors.name}
                            onChange={(event) =>
                                setData('name', event.target.value)
                            }
                        />
                        <FieldError>{errors.name}</FieldError>
                    </Field>
                    <Field data-invalid={!!errors.group_name}>
                        <FieldLabel htmlFor="group">Group</FieldLabel>
                        <AiTestGroupInput
                            id="group"
                            value={data.group}
                            onChange={(group) => setData('group', group)}
                            groups={page.groups}
                            invalid={!!errors.group_name}
                        />
                        <FieldDescription>
                            Cases in a group run and fold together.
                        </FieldDescription>
                        <FieldError>{errors.group_name}</FieldError>
                    </Field>
                    <Field data-invalid={!!errors.place}>
                        <FieldLabel htmlFor="place">Where</FieldLabel>
                        <Select
                            items={page.places}
                            value={data.place}
                            onValueChange={(next) => {
                                const picked = page.places.find(
                                    (option) => option.value === next,
                                );

                                if (picked) {
                                    setData((current) =>
                                        withPlace(current, picked),
                                    );
                                }
                            }}
                        >
                            <SelectTrigger id="place" className="w-full">
                                <SelectValue placeholder="Choose a place" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectGroup>
                                    {page.places.map((option) => (
                                        <SelectItem
                                            key={option.value}
                                            value={option.value}
                                        >
                                            {option.label}
                                        </SelectItem>
                                    ))}
                                </SelectGroup>
                            </SelectContent>
                        </Select>
                        <FieldError>{errors.place}</FieldError>
                    </Field>
                </FieldGroup>
            </section>

            {data.turns.map((turn, at) => (
                <AiTestTurnCard
                    key={turn.key}
                    turn={turn}
                    number={at + 1}
                    tools={place.tools}
                    datesUrl={testDates.url(page.templateId)}
                    errors={turnErrors(errors, at)}
                    onChange={(changes) => changeTurn(turn.key, changes)}
                    onRemove={
                        data.turns.length > 1
                            ? () =>
                                  changeTurns((turns) =>
                                      turns.filter(
                                          (other) => other.key !== turn.key,
                                      ),
                                  )
                            : undefined
                    }
                />
            ))}
            <Button
                type="button"
                variant="outline"
                className="self-start"
                onClick={() => changeTurns((turns) => [...turns, emptyTurn()])}
            >
                <Plus data-icon="inline-start" />
                Add guest message
            </Button>

            <section
                aria-labelledby="hotel-changes"
                className="flex flex-col gap-5 rounded-xl border bg-card p-4"
            >
                <div className="flex flex-col gap-1">
                    <h2 id="hotel-changes" className="text-sm font-medium">
                        Hotel changes
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        Change the test hotel for this case only. Optional.
                    </p>
                </div>
                <FieldGroup>
                    <Field orientation="horizontal">
                        <FieldLabel htmlFor="teen-age-group">
                            Add a Teen 12 to 17 age group
                        </FieldLabel>
                        <Switch
                            id="teen-age-group"
                            checked={data.teenAgeGroup}
                            onCheckedChange={(checked) =>
                                setData('teenAgeGroup', checked)
                            }
                        />
                    </Field>
                    <Field data-invalid={!!errors.max_quote_rooms}>
                        <FieldLabel htmlFor="max-quote-rooms">
                            Max rooms in a quote
                        </FieldLabel>
                        <Input
                            id="max-quote-rooms"
                            type="number"
                            min={1}
                            max={10}
                            value={data.maxQuoteRooms}
                            placeholder="4"
                            aria-invalid={!!errors.max_quote_rooms}
                            onChange={(event) =>
                                setData('maxQuoteRooms', event.target.value)
                            }
                        />
                        <FieldDescription>
                            The most rooms in one chat quote. Empty keeps 4.
                        </FieldDescription>
                        <FieldError>{errors.max_quote_rooms}</FieldError>
                    </Field>
                </FieldGroup>
            </section>

            <AiTestChatSheet
                templateId={page.templateId}
                caseId={viewingChat ? opened.id : null}
                onClose={() => setViewingChat(false)}
            />

            <UnsavedChangesDialog
                guard={guard}
                name={data.name || 'this test case'}
                saving={processing}
                onSave={() => submit()}
            />

            <AlertDialog
                open={savedFirst !== null}
                onOpenChange={(open) => !open && setSavedFirst(null)}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Someone else saved first
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {savedFirst}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Stay here</AlertDialogCancel>
                        <Button
                            variant="destructive"
                            onClick={() =>
                                router.visit(window.location.href, {
                                    preserveState: false,
                                })
                            }
                        >
                            Reload
                        </Button>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </form>
    );
}

AiTestCasePage.layout = (props: { page: Page }) => ({
    breadcrumbs: [
        { title: 'Admin', href: dashboard() },
        { title: 'AI templates', href: index() },
        { title: props.page.templateName, href: show(props.page.templateId) },
        { title: 'Test cases', href: tests(props.page.templateId) },
        {
            title: props.page.case.id === null ? 'New' : props.page.case.name,
            href:
                props.page.case.id === null
                    ? create(props.page.templateId)
                    : edit({
                          aiTemplate: props.page.templateId,
                          testCase: props.page.case.id,
                      }),
        },
    ],
});
