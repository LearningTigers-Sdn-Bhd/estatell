<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Notifications\ClearMailTeamPause;
use App\Enums\MailTeam;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class MailTeamPauseController extends Controller
{
    /**
     * Clear a team's pause banner once MillionSend has reinstated the team.
     * See docs/38-guest-emails/08-deliverability.md#when-millionsend-pauses.
     */
    public function __invoke(Request $request, MailTeam $team, ClearMailTeamPause $clearMailTeamPause): RedirectResponse
    {
        $cleared = $clearMailTeamPause($request->user(), $team);

        Inertia::flash('toast', $cleared
            ? ['type' => 'success', 'message' => __(':team pause cleared.', ['team' => $team->label()])]
            : ['type' => 'error', 'message' => __(':team is not paused.', ['team' => $team->label()])]);

        return back();
    }
}
