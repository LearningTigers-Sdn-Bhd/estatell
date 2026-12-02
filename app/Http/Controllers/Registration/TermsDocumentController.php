<?php

namespace App\Http\Controllers\Registration;

use App\Actions\Registration\ApplyTermsPreset;
use App\Actions\Registration\CreateTermsDocument;
use App\Actions\Registration\DeleteTermsDocument;
use App\Actions\Registration\PublishRegistrationTerms;
use App\Data\Registration\TermsDocumentData;
use App\Data\Registration\TermsEditorData;
use App\Enums\Locale;
use App\Enums\PropertyType;
use App\Enums\TermsDocumentKind;
use App\Enums\TermsPreset;
use App\Http\Controllers\Controller;
use App\Http\Requests\Registration\CreateTermsDocumentRequest;
use App\Http\Requests\Registration\PublishRegistrationTermsRequest;
use App\Models\Property;
use App\Models\TermsDocument;
use App\Services\Registration\TermsRenderer;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The list and editor pages of one kind of terms document: registration terms or confirmation letters. A subclass
 * names the kind, its route names and its editor page. A document of another kind is not found here.
 */
abstract class TermsDocumentController extends Controller
{
    abstract protected function kind(): TermsDocumentKind;

    /** The name of the list route. The document routes add `.documents.*`, `.versions.store` and `.preset.apply`. */
    abstract protected function routeName(): string;

    abstract protected function editPage(): string;

    /**
     * The editor page of one document. The language is in the URL, one tab per language.
     */
    public function edit(Request $request, Property $property, TermsDocument $termsDocument, TermsRenderer $renderer): Response|RedirectResponse
    {
        if ($property->settings === null) {
            return to_route('settings.edit', $property);
        }

        $this->ensureKind($termsDocument);
        $locale = Locale::tryFrom((string) $request->query('locale')) ?? $property->settings->default_locale;
        $termsDocument->loadCount($this->kind()->roomTypesRelation().' as room_types_count')->load('versions:id,terms_document_id,locale,version,published_at');

        return Inertia::render($this->editPage(), [
            'document' => TermsDocumentData::fromModel($termsDocument),
            'editor' => $this->editor($property, $termsDocument, $locale, $renderer),
        ]);
    }

    public function storeDocument(CreateTermsDocumentRequest $request, Property $property, CreateTermsDocument $createTermsDocument): RedirectResponse
    {
        $document = $createTermsDocument($property, $request->user(), $this->kind(), $request->validated('name'), $request->preset());

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name created.', ['name' => $document->name])]);

        return $this->back($property, $document, $property->settings->default_locale ?? Locale::English);
    }

    public function destroyDocument(Request $request, Property $property, TermsDocument $termsDocument, DeleteTermsDocument $deleteTermsDocument): RedirectResponse
    {
        $this->ensureKind($termsDocument);

        if (! $deleteTermsDocument($termsDocument, $request->user())) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __(':name is the default or a room type uses it, so it cannot be deleted.', ['name' => $termsDocument->name])]);

            return $this->back($property, $termsDocument, $property->settings->default_locale ?? Locale::English);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name deleted.', ['name' => $termsDocument->name])]);

        return to_route($this->routeName(), $property);
    }

    public function storeVersion(PublishRegistrationTermsRequest $request, Property $property, TermsDocument $termsDocument, PublishRegistrationTerms $publishRegistrationTerms): RedirectResponse
    {
        $this->ensureKind($termsDocument);
        $terms = $publishRegistrationTerms($termsDocument, $request->locale(), $request->user(), $request->validated('body'));

        Inertia::flash('toast', $terms === null
            ? ['type' => 'error', 'message' => __('The text is the same as the latest version, so nothing was published.')]
            : ['type' => 'success', 'message' => __('Version :version published.', ['version' => $terms->version])]);

        return $this->back($property, $termsDocument, $request->locale());
    }

    public function applyPreset(Request $request, Property $property, TermsDocument $termsDocument, ApplyTermsPreset $applyTermsPreset): RedirectResponse
    {
        $this->ensureKind($termsDocument);
        $locale = Locale::from($request->validate(['locale' => ['required', Rule::enum(Locale::class)]])['locale']);
        $terms = $applyTermsPreset($termsDocument, $locale, $request->user());

        Inertia::flash('toast', $terms === null
            ? ['type' => 'error', 'message' => __('The latest version already has the template text.')]
            : ['type' => 'success', 'message' => __('Template applied as version :version.', ['version' => $terms->version])]);

        return $this->back($property, $termsDocument, $locale);
    }

    /**
     * The list rows: the default first, then by name.
     *
     * @return list<TermsDocumentData>
     */
    protected function documentRows(Property $property): array
    {
        /** @var Collection<int, TermsDocument> $documents */
        $documents = $property->termsDocuments()
            ->ofKind($this->kind())
            ->withCount($this->kind()->roomTypesRelation().' as room_types_count')
            ->with('versions:id,terms_document_id,locale,version,published_at')
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        return array_values($documents->map(fn (TermsDocument $document): TermsDocumentData => TermsDocumentData::fromModel($document))->all());
    }

    private function editor(Property $property, TermsDocument $document, Locale $locale, TermsRenderer $renderer): TermsEditorData
    {
        $versions = $document->versions()->with('publisher')->forLocale($locale)->orderByDesc('version')->get();
        $publishedLocales = array_values($document->versions()->distinct()->pluck('locale')->map(fn ($value): Locale => $value instanceof Locale ? $value : Locale::from($value))->all());

        return TermsEditorData::forDocument(
            $document,
            $locale,
            $versions,
            $publishedLocales,
            TermsPreset::forPropertyType($property->type ?? PropertyType::Hotel),
            $renderer->previewValuesFor($property, $document->kind, $locale),
        );
    }

    private function ensureKind(TermsDocument $document): void
    {
        abort_unless($document->kind === $this->kind(), 404);
    }

    private function back(Property $property, TermsDocument $document, Locale $locale): RedirectResponse
    {
        return to_route("{$this->routeName()}.documents.edit", [$property, $document, 'locale' => $locale->value]);
    }
}
