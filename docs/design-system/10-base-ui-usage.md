# Design system: Base UI usage

Part of the [design system](../design-system.md). Short contract: [DESIGN.md](../../DESIGN.md).

## Link buttons

Base UI docs: links should not be rendered as buttons through `render`.

| Case                              | Use                                                                       |
| --------------------------------- | ------------------------------------------------------------------------- |
| Navigates to a page               | Inertia `<Link>` with `buttonVariants()`                                  |
| Performs an action (POST, DELETE) | `<Button>`, or `<Link as="button" method="post">` with `buttonVariants()` |
| Trigger for an overlay or menu    | `render={<Button />}` on the trigger                                      |

```tsx
<Link href={reservations.create()} className={buttonVariants({ size: 'sm' })}>
  <PlusIcon data-icon="inline-start" />
  New reservation
</Link>

<Button onClick={checkIn}>Check in</Button>

<DialogTrigger render={<Button variant="outline" />}>Add payment</DialogTrigger>
```

Add `nativeButton={false}` only when a trigger renders an element that is not a button. Never use `Button render={<a />}` for navigation.

## Button labels

- Icon-only buttons need an `aria-label`, usually with a `Tooltip`.

    ```tsx
    <Button size="icon" variant="ghost" aria-label="Print folio">
        <PrinterIcon />
    </Button>
    ```

- Loading buttons keep their label and use `Spinner` + `disabled` + `focusableWhenDisabled`. With `focusableWhenDisabled`, Base UI sets `aria-disabled`, not the `disabled` attribute, so `Button` dims on both `disabled:` and `aria-disabled:`.

    ```tsx
    <Button disabled={processing} focusableWhenDisabled>
        {processing && <Spinner data-icon="inline-start" />}
        Save
    </Button>
    ```

- Do not rely on label changes ("Save" → "Saving…"). Some screen readers do not announce changes to a focused button's text. Report results with a `toast`.
- Labels are a verb and object: "Check in", "Post charge", "Record payment".
- Icons in buttons use `data-icon="inline-start"` or `"inline-end"`, with no sizing classes.

## Progress toasts

A task that takes more than a few seconds or sends many requests shows one progress toast, not one toast per request.

| Use                                     | How                                                                                                                                                 |
| --------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------- |
| File uploads                            | `uploadWithToast({ url, files, field, asArray, oneByOne, noun })` from `lib/upload-with-toast.ts`                                                   |
| Form that sends files with other fields | `uploadToastCallbacks(title)` from `lib/upload-with-toast.ts`. Create it once with `useMemo` and spread it into the visit options or `<Form>` props |
| Other slow tasks                        | `toastProgress(title)` from `lib/toast-progress.ts`: `progress(text, percent)`, `processing(text)`, `succeed`, `fail`                               |
| Many requests in one task               | `holdFlashToasts()` stops server flash toasts until released. `uploadWithToast` does this for you                                                   |

- Text: "Uploading 3 of 8 · 45%", then "Processing…". The result uses the server's message ("Photos uploaded.").
- On a refusal, the error toast names the reason and, below it, how many files were saved.
- `oneByOne` needs an endpoint that accepts a single file. Album uploads use it, so each request carries one photo.
- The button keeps its `Spinner` and `disabled` state while the toast runs.
- `uploadToastCallbacks` opens the toast only for uploads of 512 KB or more, and closes it when the request ends. The server's flash toast then shows the result. Used by guest ID scans (concierge and the guest document sheet) and payment proofs (portal and staff).

## Select

Base UI renders the **raw value** in the trigger unless the root has `items`. Without `items`, a selected `per_guest` shows as `per_guest` instead of "Per guest".

```tsx
<Select name="pricing_basis" items={pricingBasisOptions}>
    <SelectTrigger>
        <SelectValue placeholder="Choose pricing" />
    </SelectTrigger>
    <SelectContent alignItemWithTrigger={false}>
        <SelectGroup>
            {pricingBasisOptions.map((option) => (
                <SelectItem key={option.value} value={option.value}>
                    {option.label}
                </SelectItem>
            ))}
        </SelectGroup>
    </SelectContent>
</Select>
```

Rules:

- `items` is required on every Select and Combobox. The same array renders the options and the trigger label.
- Placeholder: `<SelectValue placeholder="…" />`. Add a `{ value: null, label: '…' }` item to allow clearing.
- Set `name` on the root in forms. Base UI renders a hidden input, so Inertia `<Form>` submits it.
- Object values use `{ value, label }`, or `itemToStringLabel` (display) and `itemToStringValue` (submission).
- Use `alignItemWithTrigger={false}` for dropdown-style positioning.
- `EnumSelect` options can carry an `icon` (shown in the menu and in the trigger) and a `description`. `menuClassName` sets the menu width, for example `w-80`. `variant="rich"` makes the trigger as tall as a menu row, with the picked option's icon, label and description, and opens the menu below it, as wide as the trigger. Its rows are highlighted in light grey (`bg-muted`), not the green `accent`, so each icon keeps its colour and the description stays muted. `placeholderIcon` and `placeholderDescription` fill it while nothing is picked. First used by the AI template tool picker.
- The guest search (`GuestAutocompleteField`) and `GuestPicker` highlight rows in `bg-muted` too, so the VIP and Blacklisted badges keep their colours.
- Items always sit inside their group (`SelectItem` in `SelectGroup`).

## Multiple values

- `Select multiple` and `Combobox multiple` return arrays. Set `name` on the root.
- Confirm the submitted key format (`tags` or `tags[]`) when the first multi-value field is built.
- The Form Request validates the value as `array` with `Rule::in(...)` or `exists`.

## Enum options

- Backed enums provide `label()`, `tone()` and `options()`.
- Select and Combobox `items` for enum fields always come from `options()`, never hand-written arrays.
- Enum values are displayed through `label()` or `StatusBadge`, never raw.

## Radix to Base UI differences

| Radix (do not use)                                      | Base UI (use)                                          |
| ------------------------------------------------------- | ------------------------------------------------------ |
| `asChild`                                               | `render={<Component />}`                               |
| ToggleGroup `type="single" defaultValue="a"`            | `defaultValue={['a']}`                                 |
| ToggleGroup `type="multiple"`                           | `multiple`                                             |
| Controlled single toggle `value={v}`                    | `value={[v]} onValueChange={(v) => set(v[0])}`         |
| Accordion `type="single" collapsible`                   | `defaultValue={['item']}`, `multiple` for several open |
| Slider `defaultValue={[50]}`                            | `defaultValue={50}`                                    |
| `toast()` from sonner                                   | Base UI `toast` component                              |
| `<DropdownMenuItem asChild><Link /></DropdownMenuItem>` | `<DropdownMenuItem render={<Link href={…} />}>`        |
| SelectContent `position="popper"`                       | `alignItemWithTrigger={false}`                         |

## Other shadcn composition rules

- Dialog, Sheet and Drawer always have a Title (use `sr-only` if hidden).
- Use full Card composition: `CardHeader`, `CardTitle`, `CardDescription`, `CardContent`, `CardFooter`.
- `TabsTrigger` always sits inside `TabsList`.
- `Avatar` always has `AvatarFallback`.
- Use `Alert` for callouts, `Empty` for empty states, `Separator` instead of `<hr>`, `Skeleton` for loading, `Badge` instead of styled spans.
- Forms use `FieldGroup` + `Field`. Related checkboxes and radios use `FieldSet` + `FieldLegend`. Inputs with add-ons use `InputGroup`.

## Merge checklist

- [ ] Every Select and Combobox has `items`, and `name` inside forms.
- [ ] Navigation uses `Link` + `buttonVariants()`.
- [ ] Every icon-only button has an `aria-label`.
- [ ] Loading buttons use `Spinner` + `disabled` + `focusableWhenDisabled`.
- [ ] No `asChild` and no `sonner` imports.
- [ ] Enum values are shown through `label()` or `StatusBadge`.
- [ ] Filtering and sorting on bounded data make no request.
- [ ] The form container matches the field count and the override rules.
- [ ] Semantic tokens only; no palette classes, manual `dark:` or arbitrary values.
- [ ] Checked on the real page in light and dark mode, with keyboard only.
