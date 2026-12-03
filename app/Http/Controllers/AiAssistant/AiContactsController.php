<?php

namespace App\Http\Controllers\AiAssistant;

use App\Actions\AiAssistant\LinkAiContactToGuest;
use App\Actions\AiAssistant\UnlinkAiContact;
use App\Data\AiAssistant\AiContactData;
use App\Data\AiAssistant\AiContactRowData;
use App\Data\AiAssistant\AiThreadData;
use App\Data\AiAssistant\AiThreadRowData;
use App\Enums\AiChannel;
use App\Enums\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\AiAssistant\LinkAiContactRequest;
use App\Models\AiContact;
use App\Models\Property;
use App\Services\AiAssistant\AiContactGuestMatches;
use App\Services\AiAssistant\AiContactList;
use App\Services\AiAssistant\AiThreadList;
use App\Services\AiAssistant\AiThreads;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelData\PaginatedDataCollection;

/**
 * The Contacts tab of the Chat handovers inbox and the contact page. Behind `ai-assistant` and `front-desk.view`. Link and
 * Unlink also need `guests.manage`.
 * See docs/35-ai-assistant/06-contacts.md#contacts-tab.
 */
class AiContactsController extends Controller
{
    public function index(Request $request, Property $property, AiContactList $contacts, AiThreadList $threads): Response
    {
        $filters = array_filter([
            'channel' => $request->string('filter.channel')->toString(),
            'from' => $request->string('filter.from')->toString(),
            'to' => $request->string('filter.to')->toString(),
            'search' => $request->string('filter.search')->toString(),
        ], fn (string $value): bool => $value !== '');

        return Inertia::render('ai-chats/contacts', [
            'contacts' => AiContactRowData::collect($contacts->paginate($property, $filters), PaginatedDataCollection::class),
            'filters' => $filters,
            'channels' => AiChannel::options(),
            'handedOverCount' => $threads->handedOverCount($property),
        ]);
    }

    /**
     * Contact page, Threads tab, with the chat Sheet (`?thread={id}`).
     */
    public function show(Request $request, Property $property, int $contact, AiContactList $contacts, AiContactGuestMatches $matches, AiThreadList $list, AiThreads $messages): Response
    {
        $found = $this->contact($property, $contact, $contacts);

        return $this->page($request, $property, $found, 'threads', $matches, [
            'threads' => AiThreadRowData::collect($list->forContact($property, $found), PaginatedDataCollection::class),
            'selectedThread' => $this->selectedThread($request, $property, $found, $list, $messages),
        ]);
    }

    /**
     * Contact page, Details tab.
     */
    public function details(Request $request, Property $property, int $contact, AiContactList $contacts, AiContactGuestMatches $matches): Response
    {
        return $this->page($request, $property, $this->contact($property, $contact, $contacts), 'details', $matches);
    }

    public function link(LinkAiContactRequest $request, Property $property, int $contact, AiContactList $contacts, LinkAiContactToGuest $link): RedirectResponse
    {
        Inertia::flash('toast', $link($request->user(), $this->contact($property, $contact, $contacts), $request->integer('guest_id'))
            ? ['type' => 'success', 'message' => __('Contact linked to the guest.')]
            : ['type' => 'error', 'message' => __('This contact cannot be linked to that guest.')]);

        return back();
    }

    public function unlink(Request $request, Property $property, int $contact, AiContactList $contacts, UnlinkAiContact $unlink): RedirectResponse
    {
        Inertia::flash('toast', $unlink($request->user(), $this->contact($property, $contact, $contacts))
            ? ['type' => 'success', 'message' => __('Contact unlinked from the guest.')]
            : ['type' => 'error', 'message' => __('This contact is not linked to a guest.')]);

        return back();
    }

    /**
     * @param  array<string, mixed>  $tabProps
     */
    private function page(Request $request, Property $property, AiContact $contact, string $tab, AiContactGuestMatches $matches, array $tabProps = []): Response
    {
        $canLink = $request->user()->can(PermissionEnum::GuestsManage->value);

        return Inertia::render('ai-chats/contact', [
            'tab' => $tab,
            'contact' => AiContactData::fromModel($contact),
            'matches' => $canLink ? $matches->find($property, $contact) : [],
            'canLink' => $canLink,
            'canViewGuest' => $request->user()->can(PermissionEnum::GuestsView->value),
            ...$tabProps,
        ]);
    }

    private function contact(Property $property, int $contactId, AiContactList $contacts): AiContact
    {
        $contact = $contacts->find($property, $contactId);
        abort_if($contact === null, 404);

        return $contact;
    }

    /**
     * The thread whose Sheet is open, only this contact's.
     */
    private function selectedThread(Request $request, Property $property, AiContact $contact, AiThreadList $list, AiThreads $messages): ?AiThreadData
    {
        $thread = $list->find($property, $request->string('thread')->toString());

        if ($thread === null || $thread->ai_contact_id !== $contact->id) {
            return null;
        }

        return AiThreadData::fromModel($thread, $messages->uiMessages($thread), $request->user());
    }
}
