<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Staff\CreateStaffWithTemporaryPassword;
use App\Actions\Staff\ExportTemporaryPasswords;
use App\Actions\Staff\ResetTemporaryPassword;
use App\Data\Staff\TemporaryPasswordMessageData;
use App\Enums\TemporaryPasswordExportFormat;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\AddStaffRequest;
use App\Http\Requests\Staff\ExportTemporaryPasswordsRequest;
use App\Http\Requests\Staff\TemporaryPasswordUsersRequest;
use App\Models\Property;
use App\Models\Role;
use App\Models\User;
use App\Services\Platform\Impersonation;
use App\Services\Staff\SupportAddedStaff;
use App\Services\Staff\TemporaryPasswordFile;
use App\Services\Staff\TemporaryPasswordMessage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StaffTemporaryPasswordController extends Controller
{
    /**
     * Add one staff user with a temp password. The page then opens the copy message for them.
     */
    public function store(AddStaffRequest $request, Property $property, CreateStaffWithTemporaryPassword $createStaff): RedirectResponse
    {
        $user = $createStaff(
            $property,
            $request->user(),
            $request->validated('name'),
            $request->validated('email'),
            Role::query()->findOrFail($request->integer('role_id')),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name was added.', ['name' => $user->name])]);
        Inertia::flash('staffAddedId', $user->id);

        return to_route('settings.staff.index', $property);
    }

    /**
     * Give the chosen staff new temp passwords. Yourself, Owners and deactivated users are skipped.
     */
    public function reset(TemporaryPasswordUsersRequest $request, Property $property, ResetTemporaryPassword $resetTemporaryPassword): RedirectResponse
    {
        $actor = $request->user();
        $reset = $this->chosenUsers($request, $property)
            ->filter(fn (User $user): bool => $resetTemporaryPassword($actor, $user))
            ->count();
        $skipped = count($request->validated('user_ids')) - $reset;

        Inertia::flash('toast', match (true) {
            $reset === 0 => ['type' => 'error', 'message' => __('No temp password was reset. Owners, deactivated staff, staff who work at another property and your own account are skipped.')],
            $skipped > 0 => ['type' => 'success', 'message' => __('New temp password for :count staff. :skipped skipped.', ['count' => $reset, 'skipped' => $skipped])],
            default => ['type' => 'success', 'message' => __('New temp password for :count staff.', ['count' => $reset])],
        });

        return back(fallback: route('settings.staff.index', $property));
    }

    /**
     * The copy message for the chosen staff who have an unexpired temp password. Support reads only the passwords of staff
     * that support added.
     */
    public function message(TemporaryPasswordUsersRequest $request, Property $property, ExportTemporaryPasswords $exportTemporaryPasswords, TemporaryPasswordMessage $message, Impersonation $impersonation, SupportAddedStaff $supportAddedStaff): JsonResponse
    {
        $users = $this->chosenUsers($request, $property);

        if ($impersonation->isActive()) {
            $users = $supportAddedStaff->only($users);
        }

        $slips = $exportTemporaryPasswords($property, $request->user(), $users, TemporaryPasswordExportFormat::Message);

        return response()->json(new TemporaryPasswordMessageData(
            text: $message->for($slips),
            count: $slips->count(),
            skipped: count($request->validated('user_ids')) - $slips->count(),
        ));
    }

    /**
     * A CSV, XLSX or PDF file of the chosen staff who have an unexpired temp password. The `X-Skipped` header
     * counts the others.
     */
    public function export(ExportTemporaryPasswordsRequest $request, Property $property, ExportTemporaryPasswords $exportTemporaryPasswords, TemporaryPasswordFile $file): BinaryFileResponse
    {
        $format = $request->exportFormat();
        $slips = $exportTemporaryPasswords($property, $request->user(), $this->chosenUsers($request, $property), $format);

        if ($slips->isEmpty()) {
            throw ValidationException::withMessages([
                'user_ids' => __('None of the chosen staff has an unexpired temp password.'),
            ]);
        }

        $response = response()
            ->download($file->write($slips, $format), 'temp-passwords-'.$property->code.'.'.$format->value)
            ->deleteFileAfterSend();

        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Skipped', (string) (count($request->validated('user_ids')) - $slips->count()));

        return $response;
    }

    /**
     * @return Collection<int, User>
     */
    private function chosenUsers(TemporaryPasswordUsersRequest $request, Property $property): Collection
    {
        return $property->homeStaff()->whereKey($request->validated('user_ids'))->with('roles')->orderBy('name')->get();
    }
}
