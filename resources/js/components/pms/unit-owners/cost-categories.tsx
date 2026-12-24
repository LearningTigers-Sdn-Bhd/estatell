import { Form, router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Tags, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { EnumOption } from '@/components/pms/enum-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import { PanelHeading } from '@/components/pms/panel-heading';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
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
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import {
    builtIn as setBuiltIn,
    destroy,
    store,
    update,
} from '@/routes/settings/unit-owners/cost-categories';

type Category = App.Data.OwnerStatements.CostCategoryRowData;

function CategoryForm({
    open,
    onOpenChange,
    category,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    category: Category | null;
}) {
    const form = useForm({ name: category?.name ?? '' });

    return (
        <FormOverlay
            variant="dialog"
            size="sm"
            open={open}
            onOpenChange={onOpenChange}
            title={category ? `Rename ${category.name}` : 'Add cost category'}
            description={
                category
                    ? 'Its costs get the new name. Issued statements keep the old one.'
                    : 'Owners see the name on their statement.'
            }
            errors={form.errors}
            processing={form.processing}
            submitLabel={category ? 'Save name' : 'Add category'}
            onSubmit={() =>
                form.submit(
                    category
                        ? update({ customCostCategory: category.id })
                        : store(),
                    {
                        preserveScroll: true,
                        onSuccess: () => onOpenChange(false),
                    },
                )
            }
        >
            <Field data-invalid={!!form.errors.name}>
                <FieldLabel htmlFor="cost-category-name">Name</FieldLabel>
                <Input
                    id="cost-category-name"
                    name="name"
                    placeholder="e.g. Pool care"
                    required
                    maxLength={60}
                    value={form.data.name}
                    aria-invalid={!!form.errors.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    autoFocus
                />
                <FieldError>{form.errors.name}</FieldError>
            </Field>
        </FormOverlay>
    );
}

/** A built-in category as a pill with its switch, which saves at once. */
function BuiltInPill({ category }: { category: EnumOption }) {
    const [saving, setSaving] = useState(false);

    const save = (active: boolean) =>
        router
            .optimistic<{ builtInCostCategories: EnumOption[] }>((props) => ({
                builtInCostCategories: props.builtInCostCategories.map((row) =>
                    row.value === category.value
                        ? { ...row, hidden: !active }
                        : row,
                ),
            }))
            .put(
                setBuiltIn.url({ category: category.value }),
                { active },
                {
                    // Async, so a quick next switch does not cancel this save.
                    async: true,
                    only: ['builtInCostCategories'],
                    preserveScroll: true,
                    preserveState: true,
                    onStart: () => setSaving(true),
                    onFinish: () => setSaving(false),
                },
            );

    return (
        <label className="flex cursor-pointer items-center gap-2 rounded-full border bg-card py-1.5 pr-2.5 pl-3 text-sm font-medium has-data-unchecked:text-muted-foreground">
            {category.label}
            <Switch
                size="sm"
                checked={!category.hidden}
                disabled={saving}
                onCheckedChange={save}
            />
        </label>
    );
}

/** One of the property's own categories as a tinted pill, with rename and delete. */
function OwnPill({
    category,
    onRename,
    onDelete,
}: {
    category: Category;
    onRename: () => void;
    onDelete: () => void;
}) {
    return (
        <div className="flex max-w-full items-center gap-1 rounded-full border border-primary/30 bg-primary/10 py-0.5 pr-1 pl-3 text-sm font-medium">
            <span className="min-w-0 truncate" title={category.name}>
                {category.name}
            </span>
            <Button
                type="button"
                variant="ghost"
                size="icon-sm"
                className="rounded-full"
                aria-label={`Rename ${category.name}`}
                onClick={onRename}
            >
                <Pencil />
            </Button>
            <Button
                type="button"
                variant="ghost"
                size="icon-sm"
                className="-ml-1 rounded-full hover:text-destructive"
                aria-label={`Delete ${category.name}`}
                onClick={onDelete}
            >
                <Trash2 />
            </Button>
        </div>
    );
}

/** The cost categories on Owners › Configuration: the property's own to add, rename and delete, the built-in ones on or off. */
export function CostCategories({
    categories,
    builtIn,
}: {
    categories: Category[];
    builtIn: EnumOption[];
}) {
    // undefined is closed, null adds one.
    const [editing, setEditing] = useState<Category | null | undefined>();
    const [deleting, setDeleting] = useState<Category | null>(null);
    const formKey = useFreshOnOpen(editing !== undefined);
    const builtInPill = (category: EnumOption) => (
        <BuiltInPill key={category.value} category={category} />
    );

    return (
        <section
            id="cost-categories"
            className="flex scroll-mt-4 flex-col gap-5"
        >
            <div className="pe-2">
                <PanelHeading
                    icon={Tags}
                    title="Cost categories"
                    description="For property costs."
                    actions={
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => setEditing(null)}
                        >
                            <Plus data-icon="inline-start" />
                            Add category
                        </Button>
                    }
                />
            </div>
            <div className="flex flex-col gap-3 px-2">
                <div className="flex flex-wrap gap-2">
                    {builtIn
                        .filter((category) => category.value !== 'other')
                        .map(builtInPill)}
                    {categories.map((category) => (
                        <OwnPill
                            key={category.id}
                            category={category}
                            onRename={() => setEditing(category)}
                            onDelete={() => setDeleting(category)}
                        />
                    ))}
                    {/* Other comes last, as in the cost form. */}
                    {builtIn
                        .filter((category) => category.value === 'other')
                        .map(builtInPill)}
                </div>
                <p className="text-sm text-muted-foreground">
                    Turn off the ones you do not use. Costs that have one keep
                    it.
                </p>
            </div>

            <CategoryForm
                key={`${formKey}-${editing?.id ?? 'new'}`}
                open={editing !== undefined}
                onOpenChange={(open) => !open && setEditing(undefined)}
                category={editing ?? null}
            />

            <AlertDialog
                open={deleting !== null}
                onOpenChange={(open) => !open && setDeleting(null)}
            >
                <AlertDialogContent>
                    {deleting && deleting.costs > 0 && (
                        <>
                            <AlertDialogHeader>
                                <AlertDialogTitle>
                                    {deleting.name} is in use
                                </AlertDialogTitle>
                                <AlertDialogDescription>
                                    {deleting.costs === 1
                                        ? '1 cost uses it. Move that cost'
                                        : `${deleting.costs} costs use it. Move them`}{' '}
                                    to another category first, then delete it.
                                </AlertDialogDescription>
                            </AlertDialogHeader>
                            <AlertDialogFooter>
                                <AlertDialogCancel>Close</AlertDialogCancel>
                            </AlertDialogFooter>
                        </>
                    )}
                    {deleting && deleting.costs === 0 && (
                        <Form
                            {...destroy.form({
                                customCostCategory: deleting.id,
                            })}
                            options={{ preserveScroll: true }}
                            onSuccess={() => setDeleting(null)}
                            onError={() => setDeleting(null)}
                        >
                            {({ processing }) => (
                                <>
                                    <AlertDialogHeader>
                                        <AlertDialogTitle>
                                            Delete {deleting.name}?
                                        </AlertDialogTitle>
                                        <AlertDialogDescription>
                                            It leaves this list and the cost
                                            form. Archived costs and issued
                                            statements keep the name.
                                        </AlertDialogDescription>
                                    </AlertDialogHeader>
                                    <AlertDialogFooter>
                                        <AlertDialogCancel>
                                            Cancel
                                        </AlertDialogCancel>
                                        <Button
                                            type="submit"
                                            variant="destructive"
                                            disabled={processing}
                                            focusableWhenDisabled
                                        >
                                            {processing && (
                                                <Spinner data-icon="inline-start" />
                                            )}
                                            Delete category
                                        </Button>
                                    </AlertDialogFooter>
                                </>
                            )}
                        </Form>
                    )}
                </AlertDialogContent>
            </AlertDialog>
        </section>
    );
}
