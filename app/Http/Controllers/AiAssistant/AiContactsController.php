<?php

namespace App\Http\Controllers\AiAssistant;

use App\Data\AiAssistant\AiContactRowData;
use App\Enums\AiChannel;
use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Services\AiAssistant\AiContactList;
use App\Services\AiAssistant\AiThreadList;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelData\PaginatedDataCollection;

/**
 * The Contacts tab of the Chat handovers inbox. Behind `ai-assistant` and `front-desk.view`.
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
}
